use crate::{
    config::ProviderConfig,
    error::{ConfigError, Response},
};
use percent_encoding::{utf8_percent_encode, AsciiSet, NON_ALPHANUMERIC};
use reqwest::{Client, Method, Url};
use serde_json::{Map, Value};
use std::{collections::BTreeMap, fs, time::Duration};

pub type Parameters = Map<String, Value>;
pub type Headers = BTreeMap<String, String>;
const UNRESERVED: &AsciiSet = &NON_ALPHANUMERIC
    .remove(b'-')
    .remove(b'.')
    .remove(b'_')
    .remove(b'~');

pub(crate) fn segment(value: &str) -> String {
    utf8_percent_encode(value, UNRESERVED).to_string()
}

fn use_unix_socket(config: &ProviderConfig) -> Option<String> {
    let socket = config.socket.clone()?;
    match config.protocol.as_deref() {
        Some("tcp") | Some("ssh") => None,
        Some("socket") => Some(socket),
        _ => {
            let host = Url::parse(config.endpoint.as_deref().unwrap_or(""))
                .ok()
                .and_then(|url| url.host_str().map(str::to_ascii_lowercase))
                .unwrap_or_default();
            if host.is_empty() || matches!(host.as_str(), "localhost" | "127.0.0.1" | "::1") {
                Some(socket)
            } else {
                None
            }
        }
    }
}

pub(crate) fn form(parameters: &Parameters) -> String {
    fn append(fields: &mut Vec<String>, key: &str, value: &Value) {
        match value {
            Value::Object(items) => {
                for (index, item) in items {
                    append(fields, &format!("{key}[{index}]"), item);
                }
            }
            Value::Array(items) => {
                for (index, item) in items.iter().enumerate() {
                    append(fields, &format!("{key}[{index}]"), item);
                }
            }
            Value::Null => {}
            _ => {
                let value = match value {
                    Value::String(value) => value.clone(),
                    Value::Bool(value) => u8::from(*value).to_string(),
                    _ => value.to_string(),
                };
                fields.push(format!("{}={}", segment(key), segment(&value)));
            }
        }
    }
    let mut fields = Vec::new();
    for (key, value) in parameters {
        append(&mut fields, key, value);
    }
    fields.join("&")
}

pub struct UnifiedRestClient(Client);

fn read(path: &str, label: &str) -> Result<Vec<u8>, ConfigError> {
    fs::read(path).map_err(|_| ConfigError(format!("Cannot read tls.{label}")))
}

impl UnifiedRestClient {
    pub(crate) fn new(config: &ProviderConfig) -> Result<Self, ConfigError> {
        let mut builder = Client::builder()
            .no_proxy()
            .redirect(reqwest::redirect::Policy::none())
            .timeout(Duration::from_secs(config.timeout))
            .danger_accept_invalid_certs(!config.tls.verify_ssl);
        if let Some(path) = &config.tls.ca_bundle {
            let pem = read(path, "ca_bundle")?;
            let certificates = reqwest::Certificate::from_pem_bundle(&pem)
                .map_err(|_| ConfigError("Invalid CA bundle".into()))?;
            if certificates.is_empty() {
                return Err(ConfigError("Empty CA bundle".into()));
            }
            for certificate in certificates {
                builder = builder.add_root_certificate(certificate);
            }
        }
        if let Some(path) = &config.tls.client_cert {
            let mut identity = read(path, "client_cert")?;
            if let Some(key) = &config.tls.client_key {
                identity.push(b'\n');
                identity.extend(read(key, "client_key")?);
            }
            builder = builder.identity(
                reqwest::Identity::from_pem(&identity)
                    .map_err(|_| ConfigError("Invalid TLS client identity".into()))?,
            );
        }
        if let Some(socket) = use_unix_socket(config) {
            #[cfg(unix)]
            {
                builder = builder.unix_socket(socket);
            }
            #[cfg(not(unix))]
            return Err(ConfigError(format!("Unix socket unsupported: {socket}")));
        }
        builder
            .build()
            .map(Self)
            .map_err(|_| ConfigError("Cannot initialize HTTP transport".into()))
    }

    pub async fn send(
        &self,
        method: Method,
        url: Url,
        body: Option<Vec<u8>>,
        headers: Headers,
    ) -> Response {
        let mut request = self.0.request(method, url);
        for (key, value) in headers {
            if matches!(
                key.as_str(),
                "host" | "transfer-encoding" | "content-length"
            ) || value.bytes().any(|byte| byte < 32 || byte == 127)
            {
                return Response::failure("Invalid or reserved HTTP header");
            }
            request = request.header(key, value);
        }
        if let Some(body) = body {
            request = request.body(body);
        }
        let Ok(mut response) = request.send().await else {
            return Response::failure("HTTP transport failed");
        };
        let status = response.status().as_u16();
        let mut body = Vec::new();
        loop {
            match response.chunk().await {
                Ok(Some(chunk)) if body.len() + chunk.len() <= 16 * 1024 * 1024 => {
                    body.extend_from_slice(&chunk);
                }
                Ok(Some(_)) => return Response::failure("Response exceeds size limit"),
                Ok(None) => break,
                Err(_) => return Response::failure("Cannot read HTTP response"),
            }
        }
        Response::http(status, String::from_utf8_lossy(&body).into_owned())
    }
}
