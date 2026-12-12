use crate::{config::ProviderConfig, error::Response};
use reqwest::Method;
use serde_json::{json, Value};
use std::{
    fs,
    io::{Read, Seek, Write},
    path::Path,
    process::Stdio,
    time::Duration,
};
use tokio::{process::Command, time::timeout};

pub(super) async fn run(
    config: &ProviderConfig,
    method: Method,
    path: &str,
    payload: Option<Value>,
) -> Response {
    let payload = payload.unwrap_or(Value::Null);
    let mut name = payload["certificateId"].as_str();
    let mut certificate_path = false;
    let mut archive = false;
    if let Some(tail) = path
        .strip_prefix("/certificates/")
        .filter(|tail| *tail != "archive")
    {
        let candidate = tail.strip_suffix("/archive").unwrap_or(tail);
        name = Some(candidate);
        certificate_path = true;
        archive = candidate != tail;
    }
    if name.is_some_and(|value| {
        value.len() > 100
            || !value
                .as_bytes()
                .first()
                .is_some_and(u8::is_ascii_alphanumeric)
            || !value
                .bytes()
                .all(|byte| byte.is_ascii_alphanumeric() || matches!(byte, b'-' | b'_' | b'.'))
    }) {
        return Response::failure("Invalid certificate name");
    }

    let archive_dir = Path::new(
        config
            .archive_dir
            .as_deref()
            .expect("validated archive directory"),
    );
    let config_dir = config
        .config_dir
        .as_deref()
        .expect("validated Certbot directory");
    if method == Method::GET && path == "/certificates/archive" {
        return match archive_dir.read_dir() {
            Ok(entries) => {
                let mut files: Vec<_> = entries
                    .flatten()
                    .map(|entry| entry.file_name().to_string_lossy().into_owned())
                    .filter(|file| file.ends_with(".pem"))
                    .collect();
                files.sort_unstable();
                local_result(200, json!(files))
            }
            Err(error) if error.kind() == std::io::ErrorKind::NotFound => {
                local_result(200, json!([]))
            }
            Err(_) => Response::failure("Cannot read the certificate archive"),
        };
    }
    if method == Method::POST && archive {
        let name = name.expect("validated archive name");
        let source = Path::new(config_dir)
            .join("live")
            .join(name)
            .join("fullchain.pem");
        let result = (|| {
            let chain = fs::read(source)?;
            fs::create_dir_all(archive_dir)?;
            let mut output = tempfile::Builder::new()
                .prefix(&format!(".{name}-"))
                .tempfile_in(archive_dir)?;
            output.write_all(&chain)?;
            let filename = output
                .path()
                .file_name()
                .unwrap_or_default()
                .to_string_lossy();
            let path = archive_dir.join(format!("{}.pem", filename.trim_start_matches('.')));
            output.persist_noclobber(&path)?;
            Ok::<_, std::io::Error>(
                path.file_name()
                    .unwrap_or_default()
                    .to_string_lossy()
                    .into_owned(),
            )
        })();
        return match result {
            Ok(file) => local_result(201, json!({"file": file})),
            Err(_) => Response::failure("Cannot archive the public certificate chain"),
        };
    }
    let mut args = Vec::<&str>::new();
    if method == Method::GET
        && (path == "/api/public/sentry/inventory" || (certificate_path && !archive))
    {
        args.push("certificates");
    } else if method == Method::POST && path == "/api/public/sentry/renewal" && name.is_some() {
        args.push("renew");
        if payload["dryRun"] == true {
            args.push("--dry-run");
        }
    } else if method == Method::DELETE && certificate_path && !archive {
        args.push("delete");
    } else if method == Method::POST && path == "/certificates" && name.is_some() {
        let domains = payload["domains"]
            .as_array()
            .filter(|domains| !domains.is_empty());
        let email = payload["email"].as_str().filter(|email| {
            !email.bytes().any(|byte| byte.is_ascii_whitespace())
                && email.split_once('@').is_some_and(|(local, host)| {
                    !local.is_empty() && !host.contains('@') && valid_domain(host)
                })
        });
        let (Some(domains), Some(email), true) = (domains, email, payload["agreeTos"] == true)
        else {
            return Response::failure(
                "Issuance requires domains, email and agreement to the terms",
            );
        };
        args.extend(["certonly", "--standalone", "--agree-tos", "--email", email]);
        for domain in domains {
            let Some(domain) = domain.as_str().filter(|domain| valid_domain(domain)) else {
                return Response::failure("Invalid certificate domain");
            };
            args.extend(["-d", domain]);
        }
    } else {
        return Response::failure("Unsupported local Certbot operation");
    }
    if let Some(name) = name {
        args.extend(["--cert-name", name]);
    }
    args.extend(["--non-interactive", "--config-dir", config_dir]);
    execute(config, args).await
}

fn valid_domain(domain: &str) -> bool {
    domain.contains('.')
        && domain.split('.').all(|label| {
            label.len() <= 63
                && label
                    .as_bytes()
                    .first()
                    .is_some_and(u8::is_ascii_alphanumeric)
                && label
                    .as_bytes()
                    .last()
                    .is_some_and(u8::is_ascii_alphanumeric)
                && label
                    .bytes()
                    .all(|byte| byte.is_ascii_alphanumeric() || byte == b'-')
        })
}

fn local_result(status_code: u16, data: Value) -> Response {
    Response {
        success: true,
        status_code,
        data,
        error: None,
        raw: String::new(),
    }
}

async fn execute(config: &ProviderConfig, args: Vec<&str>) -> Response {
    let output = (|| {
        let file = tempfile::tempfile()?;
        Ok::<_, std::io::Error>((file.try_clone()?, file.try_clone()?, file))
    })();
    let Ok((stdout, stderr, mut output)) = output else {
        return Response::failure("Cannot capture Certbot output");
    };
    let process = Command::new("certbot")
        .args(args)
        .stdin(Stdio::null())
        .stdout(stdout)
        .stderr(stderr)
        .kill_on_drop(true)
        .spawn();
    let Ok(mut process) = process else {
        return Response::failure("Cannot start Certbot");
    };
    let status = match timeout(Duration::from_secs(config.timeout), process.wait()).await {
        Ok(Ok(status)) => status,
        Ok(Err(_)) => return Response::failure("Cannot obtain Certbot exit status"),
        Err(_) => {
            let _ = process.kill().await;
            return Response::failure("Certbot process timed out");
        }
    };
    let mut bytes = Vec::new();
    if output
        .rewind()
        .and_then(|_| output.take(1024 * 1024).read_to_end(&mut bytes))
        .is_err()
    {
        return Response::failure("Cannot read Certbot output");
    }
    let raw = String::from_utf8_lossy(&bytes).into_owned();
    Response {
        success: status.success(),
        status_code: if status.success() { 200 } else { 0 },
        data: json!(raw),
        error: (!status.success()).then(|| format!("Certbot exited with {status}")),
        raw,
    }
}
