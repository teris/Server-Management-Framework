use crate::transport::Parameters;
use roxmltree::{Document, Node};
use serde_json::{json, Map, Value};
use std::fmt::Write as _;

const ENVELOPE: &str = "http://schemas.xmlsoap.org/soap/envelope/";
const ENCODING: &str = "http://schemas.xmlsoap.org/soap/encoding/";
const XSI: &str = "http://www.w3.org/2001/XMLSchema-instance";

fn xml(value: &str) -> String {
    value
        .replace('&', "&amp;")
        .replace('<', "&lt;")
        .replace('>', "&gt;")
        .replace('"', "&quot;")
        .replace('\'', "&apos;")
}

pub(super) fn encode(uri: &str, operation: &str, parameters: &Parameters) -> Option<String> {
    let uri = xml(uri);
    let mut body = format!(
        r#"<env:Envelope xmlns:env="{ENVELOPE}" xmlns:xsi="{XSI}" xmlns:xsd="http://www.w3.org/2001/XMLSchema" xmlns:enc="{ENCODING}" xmlns:map="http://xml.apache.org/xml-soap"><env:Body><rpc:{operation} xmlns:rpc="{uri}" env:encodingStyle="{ENCODING}">"#
    );
    for (name, value) in parameters {
        if !identifier(name) {
            return None;
        }
        encode_value(&mut body, name, value);
    }
    write!(body, "</rpc:{operation}></env:Body></env:Envelope>").ok()?;
    Some(body)
}

pub(super) fn identifier(name: &str) -> bool {
    name.bytes()
        .next()
        .is_some_and(|byte| byte.is_ascii_alphabetic() || byte == b'_')
        && name
            .bytes()
            .all(|byte| byte.is_ascii_alphanumeric() || byte == b'_')
}

fn encode_value(body: &mut String, tag: &str, value: &Value) {
    match value {
        Value::Null => {
            let _ = write!(body, r#"<{tag} xsi:nil="true"/>"#);
        }
        Value::Object(map) => {
            let _ = write!(body, r#"<{tag} xsi:type="map:Map">"#);
            for (key, value) in map {
                body.push_str("<item>");
                encode_value(body, "key", &json!(key));
                encode_value(body, "value", value);
                body.push_str("</item>");
            }
            let _ = write!(body, "</{tag}>");
        }
        Value::Array(values) => {
            let _ = write!(
                body,
                r#"<{tag} xsi:type="enc:Array" enc:arrayType="xsd:anyType[{}]">"#,
                values.len()
            );
            for value in values {
                encode_value(body, "item", value);
            }
            let _ = write!(body, "</{tag}>");
        }
        _ => {
            let (kind, text) = match value {
                Value::String(value) => ("string", xml(value)),
                Value::Bool(value) => ("boolean", value.to_string()),
                Value::Number(value) if value.is_i64() || value.is_u64() => {
                    ("long", value.to_string())
                }
                _ => ("double", value.to_string()),
            };
            let _ = write!(body, r#"<{tag} xsi:type="xsd:{kind}">{text}</{tag}>"#);
        }
    }
}

pub(super) fn decode(raw: &str) -> Option<Value> {
    let doc = Document::parse(raw).ok()?;
    let body = doc
        .root_element()
        .children()
        .find(|node| node.has_tag_name((ENVELOPE, "Body")))?;
    let response = body.first_element_child()?;
    if response.tag_name().name() == "Fault" {
        return None;
    }
    response
        .first_element_child()
        .map_or(Some(Value::Null), decode_value)
}

fn decode_value(node: Node<'_, '_>) -> Option<Value> {
    if matches!(node.attribute((XSI, "nil")), Some("1" | "true")) {
        return Some(Value::Null);
    }
    let kind = node
        .attribute((XSI, "type"))
        .unwrap_or("")
        .rsplit(':')
        .next()?;
    let text = node.text().unwrap_or("");
    match kind {
        "Map" => {
            let mut map = Map::new();
            for entry in node.children().filter(Node::is_element) {
                let key = decode_value(entry.first_element_child()?)?;
                let key = key.as_str().map_or_else(|| key.to_string(), str::to_owned);
                map.insert(key, decode_value(entry.last_element_child()?)?);
            }
            Some(Value::Object(map))
        }
        "Array" => node
            .children()
            .filter(Node::is_element)
            .map(decode_value)
            .collect::<Option<Vec<_>>>()
            .map(Value::Array),
        "boolean" => Some(json!(matches!(text, "1" | "true"))),
        "int" | "integer" | "long" | "short" => {
            text.parse::<i64>().ok().map(|number| json!(number))
        }
        "double" | "float" | "decimal" => text.parse::<f64>().ok().map(|number| json!(number)),
        _ if node.first_element_child().is_some() => node
            .children()
            .filter(Node::is_element)
            .map(|child| Some((child.tag_name().name().into(), decode_value(child)?)))
            .collect::<Option<Map<_, _>>>()
            .map(Value::Object),
        _ => Some(json!(text)),
    }
}
