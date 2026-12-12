use serde::{Deserialize, Serialize};
use serde_json::Value;

#[derive(Debug, thiserror::Error)]
#[error("{0}")]
pub struct ConfigError(pub String);

#[derive(Clone, Debug, Deserialize, Serialize)]
pub struct Response {
    pub success: bool,
    pub status_code: u16,
    pub data: Value,
    pub error: Option<String>,
    pub raw: String,
}

impl Response {
    pub fn failure(message: impl Into<String>) -> Self {
        Self {
            success: false,
            status_code: 0,
            data: Value::Null,
            error: Some(message.into()),
            raw: String::new(),
        }
    }

    pub(crate) fn http(status_code: u16, raw: String) -> Self {
        let data = if raw.is_empty() {
            Value::Null
        } else {
            serde_json::from_str(&raw).unwrap_or_else(|_| Value::String(raw.clone()))
        };
        let success = (200..300).contains(&status_code);
        Self {
            success,
            status_code,
            data,
            error: (!success).then(|| format!("HTTP {status_code}")),
            raw,
        }
    }

    pub(crate) fn reject(mut self, message: impl Into<String>) -> Self {
        self.success = false;
        self.error = Some(message.into());
        self
    }
}
