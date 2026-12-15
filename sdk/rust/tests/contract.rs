use serde_json::{json, Value};
use sha1::{Digest, Sha1};
use smf_sdk::{BlockingRegistry, Headers, Parameters, ProviderRegistry, PROVIDER_IDS};
use std::io::{BufRead, BufReader, Read, Write};
use std::net::{TcpListener, TcpStream};
use std::thread::{self, JoinHandle};
use std::time::Duration;

struct Request {
    head: String,
    headers: Headers,
    body: String,
}

fn handle(stream: &mut TcpStream, responder: impl FnOnce(Request) -> (u16, String)) {
    stream.set_nonblocking(false).unwrap();
    stream
        .set_read_timeout(Some(Duration::from_secs(5)))
        .unwrap();
    let mut reader = BufReader::new(&mut *stream);
    let mut first = String::new();
    reader.read_line(&mut first).unwrap();
    let mut headers = Headers::new();
    loop {
        let mut line = String::new();
        if reader.read_line(&mut line).unwrap() == 0 || line == "\r\n" {
            break;
        }
        let (key, value) = line.split_once(':').unwrap();
        headers.insert(key.to_ascii_lowercase(), value.trim().into());
    }
    let size = headers
        .get("content-length")
        .map_or(0, |size| size.parse().unwrap());
    let mut bytes = vec![0; size];
    reader.read_exact(&mut bytes).unwrap();
    let (status, body) = responder(Request {
        head: first.trim_end().into(),
        headers,
        body: String::from_utf8(bytes).unwrap(),
    });
    write!(
        stream,
        "HTTP/1.1 {status} Fixture\r\nContent-Type: application/json\r\nContent-Length: {}\r\nConnection: close\r\n\r\n{body}",
        body.len()
    )
    .unwrap();
}

fn server(
    count: usize,
    responder: impl Fn(usize, Request, &str) -> (u16, String) + Send + 'static,
) -> (String, JoinHandle<()>) {
    let listener = TcpListener::bind("127.0.0.1:0").unwrap();
    listener.set_nonblocking(true).unwrap();
    let endpoint = format!("http://{}", listener.local_addr().unwrap());
    let base = endpoint.clone();
    let thread = thread::spawn(move || {
        for index in 0..count {
            let at = std::time::Instant::now();
            let mut connection = loop {
                match listener.accept() {
                    Ok((socket, _)) => break socket,
                    Err(error) if error.kind() == std::io::ErrorKind::WouldBlock => {
                        assert!(at.elapsed() < Duration::from_secs(5), "no fixture request");
                        thread::sleep(Duration::from_millis(5));
                    }
                    Err(error) => panic!("fixture error: {error}"),
                }
            };
            handle(&mut connection, |request| responder(index, request, &base));
        }
    });
    (endpoint, thread)
}

#[test]
fn disabled_providers_do_not_resolve_credentials() {
    let disabled = Parameters::from_iter(PROVIDER_IDS.map(|id| {
        (
            id.to_owned(),
            json!({"enabled":false,"auth":{"token":"${SMF_UNSET_TEST_TOKEN}"}}),
        )
    }));
    let config = json!({"providers":disabled});
    assert_eq!(disabled.len(), 9);
    assert_eq!(ProviderRegistry::new(&config).unwrap().all().count(), 0);
}

#[test]
fn five_http_methods_through_blocking_registry() {
    let verbs = ["GET", "POST", "PUT", "PATCH", "DELETE"];
    let (endpoint, fixture) = server(verbs.len(), move |index, request, _| {
        assert_eq!(
            request.head,
            format!("{} /fixture?q=a%20b HTTP/1.1", verbs[index])
        );
        assert_eq!(request.headers["x-test"], "ok");
        assert_eq!(request.body, "raw body");
        (
            if index == 4 { 404 } else { 200 },
            "{\"fixture\":true}".into(),
        )
    });
    let registry = BlockingRegistry::new(
        &json!({"providers":{"docker":{"enabled":true,"endpoint":endpoint}}}),
    )
    .unwrap();
    let headers = Headers::from([("X-Test".into(), "ok".into())]);
    let query = Parameters::from_iter([("q".into(), json!("a b"))]);
    for method in verbs {
        let result = registry.request(
            "docker",
            method,
            "/fixture",
            Some(json!("raw body")),
            Some(&query),
            Some(&headers),
        );
        assert_eq!(result.data["fixture"], true);
        assert_eq!(result.success, method != "DELETE");
    }
    assert_eq!(
        registry
            .request("docker", "GET", "//foreign.test", None, None, None)
            .status_code,
        0
    );
    fixture.join().unwrap();
}

#[tokio::test]
async fn ovh_signs_the_exact_wire_url_and_body() {
    let (endpoint, fixture) = server(2, |index, request, origin| {
        if index == 0 {
            assert_eq!(request.head, "GET /1.0/auth/time HTTP/1.1");
            return (200, "1700000000".into());
        }
        let target = request.head.split_whitespace().nth(1).unwrap();
        let fingerprint = format!(
            "secret+consumer+PATCH+{origin}{target}+{}+1700000000",
            request.body
        );
        let expected = format!("$1${:x}", Sha1::digest(fingerprint));
        assert_eq!(request.headers["x-ovh-signature"], expected);
        (200, "{}".into())
    });
    let registry = ProviderRegistry::new(&json!({"providers":{"ovh":{
        "enabled":true,"endpoint":format!("{endpoint}/1.0"),
        "auth":{"application_key":"app","application_secret":"secret","consumer_key":"consumer"}
    }}}))
    .unwrap();
    let query = Parameters::from_iter([("id".into(), json!("a b"))]);
    let reply = registry
        .ovh()
        .unwrap()
        .request(
            "PATCH",
            "/service",
            Some(json!({"name":"new"})),
            Some(&query),
            None,
        )
        .await;
    assert!(reply.success);
    fixture.join().unwrap();
}

#[tokio::test]
async fn ispconfig_json_and_soap_sessions() {
    for protocol in ["json", "soap"] {
        let (endpoint, fixture) = server(3, move |index, request, _| {
            let operation = ["login", "client_get", "logout"][index];
            let value = ["session", "client", "done"][index];
            if protocol == "json" {
                assert_eq!(request.head, format!("POST /remote?{operation} HTTP/1.1"));
                if index > 0 {
                    let body: Value = serde_json::from_str(&request.body).unwrap();
                    assert_eq!(body["session_id"], "session");
                }
                (200, json!({"code":"ok","response":value}).to_string())
            } else {
                assert_eq!(
                    request.headers["soapaction"],
                    format!("\"urn:ISPConfig#{operation}\"")
                );
                assert!(request.body.contains(operation));
                if index > 0 {
                    assert!(request.body.contains(">session<"));
                }
                (
                    200,
                    format!(
                        r#"<s:Envelope xmlns:s="http://schemas.xmlsoap.org/soap/envelope/" xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance" xmlns:xsd="http://www.w3.org/2001/XMLSchema"><s:Body><{operation}Response><return xsi:type="xsd:string">{value}</return></{operation}Response></s:Body></s:Envelope>"#
                    ),
                )
            }
        });
        let registry = ProviderRegistry::new(&json!({"providers":{"ispconfig":{
            "enabled":true,"endpoint":format!("{endpoint}/remote"),"protocol":protocol,
            "auth":{"username":"u","password":"p"}
        }}}))
        .unwrap();
        let params = Parameters::from_iter([
            ("client_id".into(), json!(42)),
            ("session_id".into(), json!("override")),
        ]);
        let result = registry.ispconfig().unwrap().get_client(params).await;
        assert!(result.success, "{protocol}: {result:?}");
        assert_eq!(result.data, "client");
        fixture.join().unwrap();
    }
}

#[tokio::test]
async fn portainer_environment_uses_multipart() {
    let (endpoint, fixture) = server(1, |_, request, _| {
        assert_eq!(request.head, "POST /api/endpoints HTTP/1.1");
        assert_eq!(request.headers["x-api-key"], "key");
        assert!(request.headers["content-type"].starts_with("multipart/form-data; boundary="));
        assert!(request.body.contains("name=\"Name\"\r\n\r\ndemo"));
        (200, json!({"Id":1}).to_string())
    });
    let config = json!({"providers":{"portainer":{
        "enabled":true,"endpoint":format!("{endpoint}/api"),"auth":{"api_key":"key"}
    }}});
    let registry = ProviderRegistry::new(&config).unwrap();
    let result = registry
        .portainer()
        .unwrap()
        .create_environments(
            Parameters::from_iter([
                ("Name".into(), json!("demo")),
                ("EndpointCreationType".into(), json!(1)),
            ]),
            None,
        )
        .await;
    assert_eq!(result.data["Id"], 1);
    fixture.join().unwrap();
}

#[tokio::test]
async fn ogp_rpc_overrides_caller_credentials() {
    let (endpoint, fixture) = server(1, |_, request, _| {
        assert_eq!(
            request.head,
            "POST /smf_ogp_bridge.php?bridge/status HTTP/1.1"
        );
        assert!(
            request.body.contains("token=configured") && request.body.contains("bridge_key=key")
        );
        assert!(!request.body.contains("override"));
        (200, json!({"status":"200","message":[42]}).to_string())
    });
    let registry = ProviderRegistry::new(&json!({"providers":{"opengamepanel":{
        "enabled":true,"endpoint":endpoint,
        "auth":{"username":"ogp","password":"secret","token":"configured","bridge_key":"key"}
    }}}))
    .unwrap();
    let reply = registry
        .opengamepanel()
        .unwrap()
        .game_server_status(Parameters::from_iter([
            ("token".into(), json!("override")),
            ("home".into(), json!(42)),
        ]))
        .await;
    assert_eq!(reply.data, json!([42]));
    fixture.join().unwrap();
}

#[tokio::test]
async fn local_certbot_archives_only_the_public_chain() {
    let temp = tempfile::tempdir().unwrap();
    let lineage = temp.path().join("live/example.test");
    let archive = temp.path().join("snapshots");
    std::fs::create_dir_all(&lineage).unwrap();
    std::fs::write(lineage.join("fullchain.pem"), "public").unwrap();
    std::fs::write(lineage.join("privkey.pem"), "private").unwrap();
    let registry = ProviderRegistry::new(&json!({"providers":{"letsencrypt":{
        "enabled":true,"protocol":"certbot","config_dir":temp.path(),"archive_dir":archive
    }}}))
    .unwrap();
    let provider = registry.letsencrypt().unwrap();
    let reply = provider.archive_certificate("example.test", None).await;
    assert_eq!(reply.status_code, 201);
    let file = reply.data["file"].as_str().unwrap();
    assert_eq!(
        provider.list_archived_certificates(None).await.data,
        json!([file])
    );
    assert_eq!(
        std::fs::read_to_string(archive.join(file)).unwrap(),
        "public"
    );
}
