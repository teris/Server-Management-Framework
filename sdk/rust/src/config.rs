use crate::error::ConfigError;
use reqwest::Url;
use serde::Deserialize;
use serde_json::Value;
use std::{collections::BTreeMap, fs, path::Path};

pub const PROVIDER_IDS: [&str; 9] = [
    "proxmox",
    "ispconfig",
    "opengamepanel",
    "ovh",
    "opensearch",
    "nextcloud",
    "docker",
    "portainer",
    "letsencrypt",
];

#[derive(Clone, Deserialize)]
pub(crate) struct ProviderConfig {
    pub endpoint: Option<String>,
    #[serde(default)]
    pub auth: BTreeMap<String, String>,
    #[serde(default)]
    pub headers: BTreeMap<String, String>,
    #[serde(default)]
    pub tls: TlsConfig,
    #[serde(default = "default_timeout")]
    pub timeout: u64,
    pub socket: Option<String>,
    pub protocol: Option<String>,
    pub soap_uri: Option<String>,
    pub rpc_path: Option<String>,
    pub bridge_path: Option<String>,
    pub config_dir: Option<String>,
    pub archive_dir: Option<String>,
}

#[derive(Clone, Deserialize)]
pub(crate) struct TlsConfig {
    #[serde(default = "verify")]
    pub verify_ssl: bool,
    pub ca_bundle: Option<String>,
    pub client_cert: Option<String>,
    pub client_key: Option<String>,
}

fn verify() -> bool {
    true
}

fn default_timeout() -> u64 {
    30
}

impl Default for TlsConfig {
    fn default() -> Self {
        Self {
            verify_ssl: true,
            ca_bundle: None,
            client_cert: None,
            client_key: None,
        }
    }
}

pub struct ConfigLoader;

impl ConfigLoader {
    pub fn read(path: impl AsRef<Path>) -> Result<Value, ConfigError> {
        let source = fs::read_to_string(path).map_err(|error| ConfigError(error.to_string()))?;
        serde_json::from_str(&source).map_err(|error| ConfigError(error.to_string()))
    }

    pub(crate) fn enabled(source: &Value) -> Result<BTreeMap<String, ProviderConfig>, ConfigError> {
        let entries = source
            .get("providers")
            .and_then(Value::as_object)
            .ok_or_else(|| ConfigError("providers must be an object".into()))?;
        let mut providers = BTreeMap::new();
        for (id, value) in entries {
            if !PROVIDER_IDS.contains(&id.as_str()) || !value["enabled"].is_boolean() {
                return Err(ConfigError(format!("Invalid provider entry: {id}")));
            }
            if value["enabled"] == true {
                providers.insert(
                    id.clone(),
                    Self::validate(id, value.clone())
                        .map_err(|error| ConfigError(format!("{id}: {error}")))?,
                );
            }
        }
        Ok(providers)
    }

    fn validate(id: &str, mut value: Value) -> Result<ProviderConfig, ConfigError> {
        Self::resolve(&mut value)?;
        let config: ProviderConfig = serde_json::from_value(value)
            .map_err(|_| ConfigError("Invalid provider configuration types".into()))?;
        let protocol = config.protocol.as_deref().unwrap_or(match id {
            "ispconfig" => "json",
            "letsencrypt" => "sentry",
            _ => "",
        });
        if !matches!(
            (id, protocol),
            ("ispconfig", "json" | "soap") | ("letsencrypt", "sentry" | "certbot") | (_, "")
        ) {
            return Err(ConfigError("Unsupported protocol".into()));
        }
        let local = protocol == "certbot";
        if local {
            for (name, value) in [
                ("config_dir", &config.config_dir),
                ("archive_dir", &config.archive_dir),
            ] {
                if !value.as_deref().is_some_and(|path| path.starts_with('/')) {
                    return Err(ConfigError(format!("{name} must be an absolute path")));
                }
            }
        } else {
            let endpoint = config.endpoint.as_deref().unwrap_or("");
            let url =
                Url::parse(endpoint).map_err(|_| ConfigError("Invalid HTTP endpoint".into()))?;
            if !(endpoint.starts_with("http://") || endpoint.starts_with("https://"))
                || url.host().is_none()
                || !url.username().is_empty()
                || url.password().is_some()
                || endpoint
                    .bytes()
                    .any(|byte| matches!(byte, 0..=32 | 127 | b'\\' | b'?' | b'#'))
            {
                return Err(ConfigError("Invalid HTTP endpoint".into()));
            }
        }
        let required: &[&str] = match id {
            "proxmox" => &["token_id", "token_secret"],
            "ispconfig" | "nextcloud" => &["username", "password"],
            "opengamepanel" => &["token"],
            "ovh" => &["application_key", "application_secret", "consumer_key"],
            "portainer" => &["api_key"],
            "letsencrypt" if !local => &["inventory_token"],
            _ => &[],
        };
        for field in required {
            if !config.auth.contains_key(*field) {
                return Err(ConfigError(format!("Missing auth.{field}")));
            }
        }
        if config.auth.values().any(String::is_empty) {
            return Err(ConfigError("Invalid auth values".into()));
        }
        if config.auth.contains_key("username") != config.auth.contains_key("password") {
            return Err(ConfigError(
                "Both username and password are required".into(),
            ));
        }
        if config.tls.client_key.is_some() && config.tls.client_cert.is_none() {
            return Err(ConfigError("Invalid TLS options".into()));
        }
        if !(1..=300).contains(&config.timeout) {
            return Err(ConfigError("Invalid timeout".into()));
        }
        if config
            .socket
            .as_ref()
            .is_some_and(|path| id != "docker" || !path.starts_with('/'))
        {
            return Err(ConfigError("Invalid Docker socket path".into()));
        }
        for path in [&config.rpc_path, &config.bridge_path]
            .into_iter()
            .flatten()
        {
            if !path.starts_with('/')
                || !path.strip_suffix(".php").is_some_and(|prefix| {
                    prefix
                        .bytes()
                        .all(|c| c.is_ascii_alphanumeric() || matches!(c, b'/' | b'-' | b'_'))
                })
            {
                return Err(ConfigError("Invalid OGP script path".into()));
            }
        }
        Ok(config)
    }

    fn resolve(value: &mut Value) -> Result<(), ConfigError> {
        match value {
            Value::Object(object) => object.values_mut().try_for_each(Self::resolve)?,
            Value::Array(values) => values.iter_mut().try_for_each(Self::resolve)?,
            Value::String(text) => {
                if let Some(key) = text
                    .strip_prefix("${")
                    .and_then(|inner| inner.strip_suffix('}'))
                {
                    if key
                        .bytes()
                        .next()
                        .is_some_and(|byte| byte.is_ascii_uppercase() || byte == b'_')
                        && key.bytes().all(|byte| {
                            byte.is_ascii_uppercase() || byte == b'_' || byte.is_ascii_digit()
                        })
                    {
                        *text = std::env::var(key)
                            .ok()
                            .filter(|value| !value.is_empty())
                            .ok_or_else(|| {
                                ConfigError(format!("Missing environment variable {key}"))
                            })?;
                    }
                }
            }
            _ => {}
        }
        Ok(())
    }
}
