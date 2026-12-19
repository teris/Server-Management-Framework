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
    #[serde(default)]
    pub display_name: Option<String>,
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

    pub fn is_instance_id(value: &str) -> bool {
        let mut chars = value.chars();
        matches!(chars.next(), Some('a'..='z'))
            && chars.all(|c| c.is_ascii_lowercase() || c.is_ascii_digit() || c == '-')
            && value.len() <= 32
    }

    pub fn runtime_key(provider_type: &str, instance: &str) -> String {
        format!("{provider_type}:{instance}")
    }

    pub fn provider_type(key: &str) -> &str {
        key.split_once(':').map(|(ty, _)| ty).unwrap_or(key)
    }

    pub fn instance_id(key: &str) -> &str {
        key.split_once(':').map(|(_, id)| id).unwrap_or("default")
    }

    pub fn default_display_name(provider_type: &str) -> &'static str {
        match provider_type {
            "proxmox" => "Proxmox",
            "ispconfig" => "ISPConfig",
            "opengamepanel" => "OpenGamePanel",
            "ovh" => "OVH",
            "opensearch" => "OpenSearch",
            "nextcloud" => "Nextcloud",
            "docker" => "Docker",
            "portainer" => "Portainer",
            "letsencrypt" => "Let's Encrypt",
            _ => "Provider",
        }
    }

    fn normalize_entry(id: &str, value: Value) -> Result<BTreeMap<String, Value>, ConfigError> {
        if let Some(instances) = value.get("instances").and_then(Value::as_object) {
            if instances.is_empty() {
                return Err(ConfigError(format!("Invalid provider entry: {id}")));
            }
            return Ok(instances
                .iter()
                .map(|(k, v)| (k.clone(), v.clone()))
                .collect());
        }
        if !value["enabled"].is_boolean() {
            return Err(ConfigError(format!("Invalid provider entry: {id}")));
        }
        let mut instance = value;
        if instance
            .get("display_name")
            .and_then(Value::as_str)
            .filter(|name| !name.is_empty())
            .is_none()
        {
            instance
                .as_object_mut()
                .ok_or_else(|| ConfigError(format!("Invalid provider entry: {id}")))?
                .insert(
                    "display_name".into(),
                    Value::String("default".into()),
                );
        }
        Ok(BTreeMap::from([("default".into(), instance)]))
    }

    pub(crate) fn enabled(source: &Value) -> Result<BTreeMap<String, ProviderConfig>, ConfigError> {
        let entries = source
            .get("providers")
            .and_then(Value::as_object)
            .ok_or_else(|| ConfigError("providers must be an object".into()))?;
        let mut providers = BTreeMap::new();
        for (id, value) in entries {
            if !PROVIDER_IDS.contains(&id.as_str()) {
                return Err(ConfigError(format!("Invalid provider entry: {id}")));
            }
            let instances = Self::normalize_entry(id, value.clone())?;
            for (instance_id, entry) in instances {
                if !Self::is_instance_id(&instance_id) {
                    return Err(ConfigError(format!(
                        "Invalid instance id: {id}/{instance_id}"
                    )));
                }
                if !entry["enabled"].is_boolean() {
                    return Err(ConfigError(format!(
                        "Invalid provider entry: {id}:{instance_id}"
                    )));
                }
                if entry["enabled"] != true {
                    continue;
                }
                let display = entry
                    .get("display_name")
                    .and_then(Value::as_str)
                    .filter(|name| !name.is_empty())
                    .unwrap_or(instance_id.as_str());
                if display.chars().count() > 64 {
                    return Err(ConfigError(format!(
                        "{id}:{instance_id}: display_name is required (max 64 characters)"
                    )));
                }
                let mut validated = Self::validate(id, entry.clone())
                    .map_err(|error| ConfigError(format!("{id}:{instance_id}: {error}")))?;
                validated.display_name = Some(display.to_string());
                providers.insert(Self::runtime_key(id, &instance_id), validated);
            }
        }
        Ok(providers)
    }

    fn validate(id: &str, mut value: Value) -> Result<ProviderConfig, ConfigError> {
        Self::resolve(&mut value)?;
        let mut config: ProviderConfig = serde_json::from_value(value)
            .map_err(|_| ConfigError("Invalid provider configuration types".into()))?;
        let mut protocol = config.protocol.clone().unwrap_or_else(|| {
            match id {
                "ispconfig" => "json".into(),
                "letsencrypt" => "sentry".into(),
                _ => String::new(),
            }
        });
        if id == "docker" && protocol.is_empty() {
            let host = config
                .endpoint
                .as_deref()
                .and_then(|endpoint| Url::parse(endpoint).ok())
                .and_then(|url| url.host_str().map(str::to_ascii_lowercase))
                .unwrap_or_default();
            let local_host = host.is_empty() || matches!(host.as_str(), "localhost" | "127.0.0.1" | "::1");
            protocol = if ["host", "fingerprint", "username"]
                .iter()
                .all(|key| config.auth.contains_key(*key))
            {
                "ssh".into()
            } else if config.socket.is_some() && local_host {
                "socket".into()
            } else {
                "tcp".into()
            };
            config.protocol = Some(protocol.clone());
        }
        if !matches!(
            (id, protocol.as_str()),
            ("ispconfig", "json" | "soap")
                | ("letsencrypt", "sentry" | "certbot" | "ssh")
                | ("docker", "" | "socket" | "tcp" | "ssh")
                | (_, "")
        ) {
            return Err(ConfigError("Unsupported protocol".into()));
        }
        let le_local = id == "letsencrypt" && matches!(protocol.as_str(), "certbot" | "ssh");
        let docker_local = id == "docker" && matches!(protocol.as_str(), "socket" | "ssh");
        if le_local {
            let unix_only = protocol == "ssh";
            for (name, value) in [
                ("config_dir", &config.config_dir),
                ("archive_dir", &config.archive_dir),
            ] {
                if !value
                    .as_deref()
                    .is_some_and(|path| absolute_path(path, unix_only))
                {
                    return Err(ConfigError(format!("{name} must be an absolute path")));
                }
            }
        } else if docker_local {
            if protocol == "socket" {
                if config.endpoint.as_deref().unwrap_or("").is_empty() {
                    config.endpoint = Some("http://localhost".into());
                }
            } else {
                config.endpoint = Some("https://unused.invalid".into());
                if config.socket.as_deref().unwrap_or("").is_empty() {
                    config.socket = Some("/var/run/docker.sock".into());
                }
            }
        } else {
            if id == "docker" && protocol == "tcp" {
                config.socket = None;
            }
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
            "opengamepanel" => &["username", "password"],
            "ovh" => &["application_key", "application_secret", "consumer_key"],
            "portainer" => &["api_key"],
            "letsencrypt" if protocol == "ssh" => &["host", "username", "fingerprint"],
            "letsencrypt" if !le_local => &["inventory_token"],
            "docker" if protocol == "ssh" => &["host", "username", "fingerprint"],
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
        let ssh_auth = (id == "letsencrypt" || id == "docker") && protocol == "ssh";
        if ssh_auth {
            if !(config.auth.contains_key("password") || config.auth.contains_key("private_key")) {
                return Err(ConfigError(
                    "Missing auth.password or auth.private_key".into(),
                ));
            }
            if let Some(port) = config.auth.get("port") {
                if port.parse::<u16>().ok().filter(|p| *p > 0).is_none() {
                    return Err(ConfigError("Invalid SSH port".into()));
                }
            }
        } else if config.auth.contains_key("username") != config.auth.contains_key("password") {
            return Err(ConfigError(
                "Both username and password are required".into(),
            ));
        }
        if id == "docker" && matches!(protocol.as_str(), "socket" | "") {
            if !config
                .socket
                .as_deref()
                .is_some_and(|path| path.starts_with('/'))
            {
                return Err(ConfigError("Invalid Docker socket path".into()));
            }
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

fn absolute_path(path: &str, unix_only: bool) -> bool {
    if path.starts_with('/') {
        return true;
    }
    if unix_only {
        return false;
    }
    let mut chars = path.chars();
    matches!(chars.next(), Some('A'..='Z' | 'a'..='z'))
        && matches!(chars.next(), Some(':'))
        && matches!(chars.next(), Some('\\' | '/'))
}
