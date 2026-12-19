use crate::Response;
use serde_json::Value;
use std::io::Write;
use std::process::Stdio;
use tokio::io::AsyncWriteExt;

pub(crate) async fn request(action: &str, options: &Value) -> Response {
    if !["probe", "certbot", "docker", "start", "status", "input", "cancel"].contains(&action) {
        return Response::failure("ssh_invalid");
    }
    let payload = serde_json::json!({"action": action, "options": options}).to_string();
    if payload.len() > 2_097_152 {
        return Response::failure("ssh_invalid");
    }
    let wait = if matches!(action, "certbot" | "docker") {
        options
            .get("timeout")
            .and_then(Value::as_u64)
            .unwrap_or(120)
            .clamp(45, 300)
    } else {
        30
    };
    let result = async {
        let mut helper = tempfile::Builder::new().suffix(".py").tempfile()?;
        helper.write_all(include_bytes!("host_runner.py"))?;
        helper.flush()?;
        let python = std::env::var("SMF_SSH_PYTHON").unwrap_or_else(|_| {
            if cfg!(windows) {
                "python".into()
            } else {
                "python3".into()
            }
        });
        let mut child = tokio::process::Command::new(python)
        .arg(helper.path())
        .stdin(Stdio::piped())
        .stdout(Stdio::piped())
        .stderr(Stdio::null())
        .spawn()?;
        let mut input = child
            .stdin
            .take()
            .ok_or_else(|| std::io::Error::other("stdin"))?;
        input.write_all(payload.as_bytes()).await?;
        drop(input);
        let output = child.wait_with_output().await?;
        if !output.status.success() {
            return Err(std::io::Error::other("helper"));
        }
        serde_json::from_slice::<Response>(&output.stdout)
            .map_err(|_| std::io::Error::other("protocol"))
    };
    match tokio::time::timeout(std::time::Duration::from_secs(wait), result).await {
        Ok(Ok(response)) => response,
        _ => Response::failure("ssh_runtime_failed"),
    }
}

#[cfg(test)]
mod tests {
    #[tokio::test]
    async fn unknown_action_is_rejected_without_runtime() {
        let response = super::request("arbitrary", &serde_json::json!({})).await;
        assert!(!response.success);
        assert_eq!(response.error.as_deref(), Some("ssh_invalid"));
    }
}
