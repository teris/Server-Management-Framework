use crate::{config::ProviderConfig, error::Response, host};
use reqwest::Method;
use serde_json::{json, Value};

pub(super) async fn run(
    config: &ProviderConfig,
    method: Method,
    path: &str,
    payload: Option<Value>,
    query: Option<&crate::transport::Parameters>,
    headers: Option<&crate::transport::Headers>,
) -> Response {
    let mut api_path = path.split('?').next().unwrap_or(path).to_string();
    if let Some(query) = query {
        if !query.is_empty() {
            let suffix = crate::transport::form(query);
            api_path.push(if api_path.contains('?') { '&' } else { '?' });
            api_path.push_str(&suffix);
        }
    }
    if api_path.is_empty()
        || !api_path.starts_with('/')
        || api_path.contains("..")
        || api_path.len() > 1024
        || api_path.bytes().any(|b| matches!(b, 0..=31 | 127))
    {
        return Response::failure("Invalid Docker API path");
    }
    let auth = &config.auth;
    let (Some(host), Some(username), Some(fingerprint)) =
        (auth.get("host"), auth.get("username"), auth.get("fingerprint"))
    else {
        return Response::failure("SSH host, username and fingerprint are required");
    };
    let port = auth
        .get("port")
        .map(|value| value.parse::<u16>())
        .transpose()
        .ok()
        .flatten()
        .unwrap_or(22);
    if !(auth.contains_key("password") || auth.contains_key("private_key")) {
        return Response::failure("SSH password or private key is required");
    }
    let socket = config
        .socket
        .as_deref()
        .unwrap_or("/var/run/docker.sock");
    if !socket.starts_with('/') || socket.contains("..") {
        return Response::failure("Invalid Docker socket path");
    }
    let body = match payload {
        None => None,
        Some(Value::Null) => None,
        Some(Value::String(text)) => Some(text),
        Some(value) => match serde_json::to_string(&value) {
            Ok(text) if text.len() <= 1_048_576 => Some(text),
            Ok(_) => return Response::failure("Request body too large"),
            Err(_) => return Response::failure("Invalid request payload"),
        },
    };
    let mut header_list = Vec::new();
    if let Some(headers) = headers {
        for (key, value) in headers {
            if key.bytes().any(|b| matches!(b, 0..=31 | 127))
                || value.bytes().any(|b| matches!(b, 0..=31 | 127))
            {
                return Response::failure("Invalid or reserved HTTP header");
            }
            if matches!(
                key.to_ascii_lowercase().as_str(),
                "host" | "content-length" | "transfer-encoding"
            ) {
                continue;
            }
            header_list.push(format!("{key}: {value}"));
        }
    }
    if body.is_some()
        && !header_list
            .iter()
            .any(|line| line.to_ascii_lowercase().starts_with("content-type:"))
    {
        header_list.push("Content-Type: application/json".into());
    }
    let mut options = json!({
        "host": host,
        "port": port,
        "username": username,
        "fingerprint": fingerprint,
        "socket": socket,
        "method": method.as_str(),
        "path": api_path,
        "headers": header_list,
        "body": body,
        "timeout": config.timeout.max(15),
    });
    if let Some(key) = auth.get("private_key") {
        options["private_key"] = json!(key);
        if let Some(passphrase) = auth.get("passphrase") {
            options["passphrase"] = json!(passphrase);
        }
    } else if let Some(password) = auth.get("password") {
        options["password"] = json!(password);
    }
    let reply = host::request("docker", &options).await;
    if !reply.success {
        return reply;
    }
    let status = reply.data["http_status"].as_u64().unwrap_or(0) as u16;
    let raw = reply.data["output"].as_str().unwrap_or("").to_owned();
    Response::http(if status == 0 { 502 } else { status }, raw)
}
