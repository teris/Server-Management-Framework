import re
from typing import Any
from xml.etree import ElementTree as ET

from defusedxml.common import DefusedXmlException
from defusedxml.ElementTree import fromstring

ENVELOPE = "http://schemas.xmlsoap.org/soap/envelope/"
ENCODING = "http://schemas.xmlsoap.org/soap/encoding/"
XSI = "http://www.w3.org/2001/XMLSchema-instance"

ET.register_namespace("SOAP-ENV", ENVELOPE)
ET.register_namespace("xsi", XSI)


def encode(uri: str, operation: str, parameters: dict[str, Any]) -> bytes:
    root = ET.Element(
        f"{{{ENVELOPE}}}Envelope",
        {
            "xmlns:xsd": "http://www.w3.org/2001/XMLSchema",
            "xmlns:SOAP-ENC": ENCODING,
            "xmlns:map": "http://xml.apache.org/xml-soap",
        },
    )
    body = ET.SubElement(root, f"{{{ENVELOPE}}}Body")
    method = ET.SubElement(
        body, f"{{{uri}}}{operation}", {f"{{{ENVELOPE}}}encodingStyle": ENCODING}
    )
    for key, value in parameters.items():
        if not re.fullmatch(r"[a-zA-Z_][a-zA-Z0-9_]*", key):
            raise ValueError("Invalid SOAP argument")
        _value(ET.SubElement(method, key), value)
    return ET.tostring(root, encoding="utf-8", xml_declaration=True)


def _value(node: ET.Element, value: Any) -> None:
    if value is None:
        node.set(f"{{{XSI}}}nil", "true")
        return
    if isinstance(value, dict):
        kind = "map:Map"
        for key, item in value.items():
            entry = ET.SubElement(node, "item")
            _value(ET.SubElement(entry, "key"), key)
            _value(ET.SubElement(entry, "value"), item)
    elif isinstance(value, list):
        kind = "SOAP-ENC:Array"
        node.set("SOAP-ENC:arrayType", f"xsd:anyType[{len(value)}]")
        for item in value:
            _value(ET.SubElement(node, "item"), item)
    else:
        kinds = {str: "string", bool: "boolean", int: "int", float: "double"}
        if type(value) not in kinds:
            raise ValueError("Unsupported SOAP argument")
        kind = f"xsd:{kinds[type(value)]}"
        node.text = str(value).lower() if isinstance(value, bool) else str(value)
    node.set(f"{{{XSI}}}type", kind)


def decode(raw: str) -> Any:
    try:
        root = fromstring(raw)
    except DefusedXmlException as exc:
        raise ValueError("Invalid SOAP XML") from exc
    body = root.find(f"{{{ENVELOPE}}}Body")
    if body is None or not len(body) or body[0].tag.endswith("}Fault"):
        raise ValueError("Invalid SOAP body")
    return _decode(body[0][0]) if len(body[0]) else None


def _decode(node: ET.Element) -> Any:
    kind = node.get(f"{{{XSI}}}type", "").split(":")[-1]
    if node.get(f"{{{XSI}}}nil") in {"1", "true"}:
        return None
    if kind == "Map":
        return {
            str(_decode(item[0])): _decode(item[1]) for item in node if len(item) == 2
        }
    if kind == "Array":
        return [_decode(item) for item in node]
    if len(node):
        return {child.tag.split("}")[-1]: _decode(child) for child in node}
    text = node.text or ""
    if kind == "boolean":
        return text in {"1", "true"}
    if kind in {"int", "integer", "long", "short"}:
        return int(text)
    if kind in {"float", "double", "decimal"}:
        return float(text)
    return text
