use crate::{
    config::ProviderConfig,
    error::{ConfigError, Response},
    transport::{form, Headers, Parameters, UnifiedRestClient},
};
use base64::{engine::general_purpose::STANDARD, Engine};
use reqwest::{Method, Url};
use serde_json::{json, Value};
use sha1::{Digest, Sha1};

mod certbot;
mod docker_ssh;
mod soap;

pub mod docker;
pub mod ispconfig;
pub mod letsencrypt;
pub mod nextcloud;
pub mod opengamepanel;
pub mod opensearch;
pub mod ovh;
pub mod portainer;
pub mod proxmox;

pub struct Provider {
    id: String,
    config: ProviderConfig,
    transport: Option<UnifiedRestClient>,
    ogp_token: std::sync::Mutex<Option<String>>,
}

impl Provider {
    pub(crate) fn new(id: String, config: ProviderConfig) -> Result<Self, ConfigError> {
        let transport = if (id == "letsencrypt"
            && matches!(config.protocol.as_deref(), Some("certbot" | "ssh")))
            || (id == "docker" && config.protocol.as_deref() == Some("ssh"))
        {
            None
        } else {
            Some(UnifiedRestClient::new(&config)?)
        };
        Ok(Self {
            id,
            config,
            transport,
            ogp_token: std::sync::Mutex::new(None),
        })
    }

    pub fn id(&self) -> &str {
        &self.id
    }

    fn base(&self) -> &str {
        self.config
            .endpoint
            .as_deref()
            .unwrap_or("")
            .trim_end_matches('/')
    }

    fn headers(&self, headers: Option<&Headers>) -> Headers {
        let mut outbound = Headers::from([("accept".into(), "application/json".into())]);
        for (key, value) in self
            .config
            .headers
            .iter()
            .chain(headers.into_iter().flatten())
        {
            outbound.insert(key.to_ascii_lowercase(), value.clone());
        }
        outbound
    }

    pub async fn request(
        &self,
        method: &str,
        endpoint: &str,
        payload: Option<Value>,
        query: Option<&Parameters>,
        headers: Option<&Headers>,
    ) -> Response {
        self.request_inner(method, endpoint, payload, None, query, headers)
            .await
    }

    /// Sends an opaque body, such as a tar archive or a multipart request.
    pub async fn request_bytes(
        &self,
        method: &str,
        endpoint: &str,
        body: Vec<u8>,
        query: Option<&Parameters>,
        headers: Option<&Headers>,
    ) -> Response {
        self.request_inner(method, endpoint, None, Some(body), query, headers)
            .await
    }

    async fn request_inner(
        &self,
        method: &str,
        endpoint: &str,
        payload: Option<Value>,
        bytes: Option<Vec<u8>>,
        query: Option<&Parameters>,
        headers: Option<&Headers>,
    ) -> Response {
        let method = match method.to_ascii_uppercase().as_str() {
            "GET" => Method::GET,
            "POST" => Method::POST,
            "PUT" => Method::PUT,
            "PATCH" => Method::PATCH,
            "DELETE" => Method::DELETE,
            _ => return Response::failure("Unsupported HTTP method"),
        };
        if !endpoint.starts_with('/')
            || endpoint.starts_with("//")
            || endpoint
                .bytes()
                .any(|byte| matches!(byte, 0..=32 | 127 | b'#' | b'\\'))
        {
            return Response::failure("Expected an origin-relative endpoint");
        }
        let Some(transport) = &self.transport else {
            let path = endpoint.split('?').next().unwrap_or("");
            return if self.id == "docker" && self.config.protocol.as_deref() == Some("ssh") {
                docker_ssh::run(&self.config, method, path, payload, query, headers).await
            } else if self.config.protocol.as_deref() == Some("ssh") {
                certbot::run_ssh(&self.config, method, path, payload).await
            } else {
                certbot::run(&self.config, method, path, payload).await
            };
        };
        let url = format!("{}{endpoint}", self.base());
        let Some(mut url) = Url::parse(&url).ok() else {
            return Response::failure("Invalid request URL");
        };
        let mut query = query.cloned().unwrap_or_default();
        if self.id == "nextcloud"
            && endpoint.starts_with("/ocs/")
            && !url.query_pairs().any(|(key, _)| key == "format")
        {
            query.entry("format").or_insert(json!("json"));
        }
        if !query.is_empty() {
            let suffix = form(&query);
            if let Some(existing) = url.query() {
                let combined = format!("{existing}&{suffix}");
                url.set_query(Some(&combined));
            } else {
                url.set_query(Some(&suffix));
            }
        }
        let mut headers = self.headers(headers);
        let mut bytes = bytes;
        if self.id == "portainer"
            && method == Method::POST
            && endpoint.split('?').next() == Some("/endpoints")
            && !headers.contains_key("content-type")
            && bytes.is_none()
        {
            if let Some(fields) = payload.as_ref().and_then(Value::as_object) {
                let Some((body, content_type)) = multipart(fields) else {
                    return Response::failure("Invalid multipart payload");
                };
                bytes = Some(body.into_bytes());
                headers.insert("content-type".into(), content_type);
            }
        }
        let content_type = headers.entry("content-type".into()).or_insert_with(|| {
            if matches!(self.id.as_str(), "proxmox" | "nextcloud") {
                "application/x-www-form-urlencoded".into()
            } else {
                "application/json".into()
            }
        });
        let body = match (bytes, payload) {
            (Some(body), _) => Some(body),
            (_, Some(Value::String(body))) => Some(body.into_bytes()),
            (_, Some(value))
                if content_type.split(';').next() == Some("application/x-www-form-urlencoded") =>
            {
                let Some(fields) = value.as_object() else {
                    return Response::failure("Form payload must be an object");
                };
                Some(form(fields).into_bytes())
            }
            (_, Some(value)) => Some(value.to_string().into_bytes()),
            _ => None,
        };
        let auth = &self.config.auth;
        match self.id.as_str() {
            "proxmox" => {
                headers.insert(
                    "authorization".into(),
                    format!("PVEAPIToken={}={}", auth["token_id"], auth["token_secret"]),
                );
            }
            "nextcloud" | "opensearch" => {
                if self.id == "nextcloud" {
                    headers.insert("ocs-apirequest".into(), "true".into());
                }
                if let Some(token) = auth.get("token").filter(|_| self.id == "opensearch") {
                    headers.insert("authorization".into(), format!("Bearer {token}"));
                } else if let Some(user) = auth.get("username") {
                    let basic = STANDARD.encode(format!("{user}:{}", auth["password"]));
                    headers.insert("authorization".into(), format!("Basic {basic}"));
                }
            }
            "portainer" => {
                headers.insert("x-api-key".into(), auth["api_key"].clone());
            }
            "letsencrypt" => {
                let control = method != Method::GET || url.path().ends_with("/renewal");
                let Some(token) = auth.get(if control {
                    "control_token"
                } else {
                    "inventory_token"
                }) else {
                    return Response::failure("Certbot control token is required");
                };
                headers.insert("authorization".into(), format!("Bearer {token}"));
            }
            "ovh" => {
                let clock_url =
                    Url::parse(&format!("{}/auth/time", self.base())).expect("validated origin");
                let time = transport
                    .send(Method::GET, clock_url, None, Headers::new())
                    .await;
                let timestamp = time
                    .data
                    .as_str()
                    .map_or_else(|| time.data.to_string(), str::to_owned);
                if !time.success
                    || timestamp.is_empty()
                    || !timestamp.bytes().all(|byte| byte.is_ascii_digit())
                {
                    return Response::failure("Cannot obtain OVH API time");
                }
                let mut hash = Sha1::new();
                hash.update(format!(
                    "{}+{}+{method}+{url}+",
                    auth["application_secret"], auth["consumer_key"]
                ));
                hash.update(body.as_deref().unwrap_or_default());
                hash.update(format!("+{timestamp}"));
                headers.extend([
                    ("x-ovh-application".into(), auth["application_key"].clone()),
                    ("x-ovh-consumer".into(), auth["consumer_key"].clone()),
                    ("x-ovh-timestamp".into(), timestamp),
                    (
                        "x-ovh-signature".into(),
                        format!("$1${:x}", hash.finalize()),
                    ),
                ]);
            }
            _ => {}
        }
        let mut response = transport.send(method, url, body, headers).await;
        if self.id == "nextcloud" && response.data["ocs"]["meta"].is_object() {
            let ocs = &response.data["ocs"];
            if !response.success || ocs["meta"]["status"] != "ok" {
                let error = format!("OCS error {}", ocs["meta"]["statuscode"]);
                response.data = ocs["data"].clone();
                return response.reject(error);
            }
            response.data = ocs["data"].clone();
        }
        response
    }

    pub async fn rpc(&self, operation: &str, mut parameters: Parameters) -> Response {
        let auth = &self.config.auth;
        if self.id == "opengamepanel"
            && operation
                .split_once('/')
                .is_some_and(|(group, action)| soap::identifier(group) && soap::identifier(action))
        {
            let bridge = operation.starts_with("bridge/");
            let path = if bridge {
                if !auth.contains_key("bridge_key") {
                    return Response::failure("OGP bridge is not configured");
                }
                self.config
                    .bridge_path
                    .as_deref()
                    .unwrap_or("/smf_ogp_bridge.php")
            } else {
                self.config.rpc_path.as_deref().unwrap_or("/ogp_api.php")
            };
            for key in ["token", "bridge_key", "user", "password", "username"] {
                parameters.remove(key);
            }
            let headers = self.headers(Some(&Headers::from([(
                "content-type".into(),
                "application/x-www-form-urlencoded".into(),
            )])));
            let transport = self.transport.as_ref().expect("OGP transport");
            if operation == "token/create" {
                return self.ogp_create_token().await;
            }
            let Some(token) = self.ogp_session_token().await else {
                return Response::failure("OGP authentication failed");
            };
            parameters.insert("token".into(), json!(token));
            if bridge {
                parameters.insert("bridge_key".into(), json!(auth["bridge_key"]));
            }
            let url = Url::parse(&format!("{}{path}?{operation}", self.base()))
                .expect("validated origin");
            let response = transport
                .send(
                    Method::POST,
                    url,
                    Some(form(&parameters).into_bytes()),
                    headers,
                )
                .await;
            if operation == "setting/get"
                && response.success
                && (response.data.is_string()
                    || response.data.is_number()
                    || response.data.is_boolean())
            {
                return if response.data == -1 || response.data == "-1" {
                    response.reject("OGP operation failed")
                } else {
                    response
                };
            }
            return unwrap(response, "status", "200", "message", "OGP");
        }
        if self.id != "ispconfig" || !soap::identifier(operation) {
            return Response::failure("Unsupported RPC operation");
        }
        let login = self
            .ispconfig(
                "login",
                &Parameters::from_iter([
                    ("username".into(), json!(auth["username"])),
                    ("password".into(), json!(auth["password"])),
                ]),
            )
            .await;
        if !login.success {
            return login;
        }
        let Some(session) = login.data.as_str().filter(|value| !value.is_empty()) else {
            return Response::failure("Invalid ISPConfig session");
        };
        let session = Parameters::from_iter([("session_id".into(), json!(session))]);
        parameters.shift_remove("session_id");
        let arguments = session.clone().into_iter().chain(parameters).collect();
        let response = self.ispconfig(operation, &arguments).await;
        self.ispconfig("logout", &session).await;
        response
    }

    async fn ogp_session_token(&self) -> Option<String> {
        if let Some(token) = self.ogp_token.lock().expect("ogp token").clone() {
            return Some(token);
        }
        if let Some(token) = self
            .config
            .auth
            .get("token")
            .filter(|value| !value.is_empty())
        {
            *self.ogp_token.lock().expect("ogp token") = Some(token.clone());
            return Some(token.clone());
        }
        let created = self.ogp_create_token().await;
        if created.success {
            if let Some(token) = created.data.as_str() {
                return Some(token.to_owned());
            }
        }
        None
    }

    async fn ogp_create_token(&self) -> Response {
        let auth = &self.config.auth;
        let (Some(user), Some(password)) = (auth.get("username"), auth.get("password")) else {
            return Response::failure("OGP username and password are required");
        };
        let path = self.config.rpc_path.as_deref().unwrap_or("/ogp_api.php");
        let parameters = Parameters::from_iter([
            ("user".into(), json!(user)),
            ("password".into(), json!(password)),
        ]);
        let headers = self.headers(Some(&Headers::from([(
            "content-type".into(),
            "application/x-www-form-urlencoded".into(),
        )])));
        let url =
            Url::parse(&format!("{}{path}?token/create", self.base())).expect("validated origin");
        let created = unwrap(
            self.transport
                .as_ref()
                .expect("OGP transport")
                .send(
                    Method::POST,
                    url,
                    Some(form(&parameters).into_bytes()),
                    headers,
                )
                .await,
            "status",
            "200",
            "message",
            "OGP",
        );
        if created.success {
            if let Some(token) = created.data.as_str() {
                if token.len() == 64 && token.bytes().all(|b| b.is_ascii_hexdigit()) {
                    *self.ogp_token.lock().expect("ogp token") = Some(token.to_owned());
                    return created;
                }
            }
        }
        *self.ogp_token.lock().expect("ogp token") = None;
        created.reject("OGP authentication failed")
    }

    async fn ispconfig(&self, operation: &str, parameters: &Parameters) -> Response {
        let transport = self.transport.as_ref().expect("ISPConfig transport");
        if self.config.protocol.as_deref() == Some("soap") {
            let uri = self.config.soap_uri.as_deref().unwrap_or("urn:ISPConfig");
            let Some(body) = soap::encode(uri, operation, parameters) else {
                return Response::failure("Invalid ISPConfig SOAP payload");
            };
            let headers = self.headers(Some(&Headers::from([
                ("content-type".into(), "text/xml; charset=utf-8".into()),
                ("soapaction".into(), format!("\"{uri}#{operation}\"")),
            ])));
            let url = Url::parse(self.base()).expect("validated origin");
            let mut response = transport
                .send(Method::POST, url, Some(body.into_bytes()), headers)
                .await;
            if response.success {
                let Some(data) = soap::decode(&response.raw) else {
                    return response.reject("ISPConfig SOAP request failed");
                };
                response.data = data;
            }
            return response;
        }
        let url = Url::parse(&format!("{}?{operation}", self.base())).expect("validated origin");
        let headers = self.headers(Some(&Headers::from([(
            "content-type".into(),
            "application/json".into(),
        )])));
        let response = transport
            .send(
                Method::POST,
                url,
                Some(Value::Object(parameters.clone()).to_string().into_bytes()),
                headers,
            )
            .await;
        unwrap(response, "code", "ok", "response", "ISPConfig")
    }
}

fn multipart(fields: &Parameters) -> Option<(String, String)> {
    let source = Value::Object(fields.clone()).to_string();
    let mut boundary = format!("smf-{:x}", Sha1::digest(source.as_bytes()));
    let values: Vec<_> = fields
        .iter()
        .map(|(key, value)| {
            (
                key,
                value
                    .as_str()
                    .map_or_else(|| value.to_string(), str::to_owned),
            )
        })
        .collect();
    while values.iter().any(|(_, value)| value.contains(&boundary)) {
        boundary.push('x');
    }
    let mut parts = String::new();
    for (name, value) in values {
        if name.is_empty()
            || !name
                .bytes()
                .all(|byte| byte.is_ascii_alphanumeric() || matches!(byte, b'-' | b'_'))
        {
            return None;
        }
        parts.push_str(&format!(
            "--{boundary}\r\nContent-Disposition: form-data; name=\"{name}\"\r\n\r\n{value}\r\n"
        ));
    }
    parts.push_str(&format!("--{boundary}--\r\n"));
    Some((parts, format!("multipart/form-data; boundary={boundary}")))
}

fn unwrap(
    mut response: Response,
    field: &str,
    expected: &str,
    data: &str,
    label: &str,
) -> Response {
    if !response.success {
        return response;
    }
    let status = &response.data[field];
    if status
        .as_str()
        .map_or_else(|| status.to_string(), str::to_owned)
        == expected
    {
        response.data = response.data[data].clone();
        response
    } else {
        response.reject(format!("{label} operation failed"))
    }
}
