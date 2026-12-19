from __future__ import annotations

import base64
import hashlib
import json
import os
import re
import ssl
from dataclasses import dataclass, replace
from pathlib import Path
from typing import Any, ClassVar
from urllib.parse import parse_qsl, quote, urlencode, urlsplit
from uuid import uuid4

import httpx

from . import soap
from .certbot import run_certbot, run_certbot_ssh
from .docker_ssh import run_docker_ssh

REQUIRED_AUTH: dict[str, tuple[str, ...]] = {
    "proxmox": ("token_id", "token_secret"),
    "ispconfig": ("username", "password"),
    "opengamepanel": ("username", "password"),
    "ovh": ("application_key", "application_secret", "consumer_key"),
    "opensearch": (),
    "nextcloud": ("username", "password"),
    "docker": (),
    "portainer": ("api_key",),
    "letsencrypt": (),  # protocol-dependent; see validate()
}
FORM_PROVIDERS = {"proxmox", "nextcloud"}


@dataclass(frozen=True, slots=True)
class Response:
    success: bool
    status_code: int
    data: Any = None
    error: str | None = None
    raw: str = ""

    @classmethod
    def failure(cls, error: str) -> Response:
        return cls(False, 0, error=error)


class ConfigLoader:
    INSTANCE_ID_PATTERN = re.compile(r"^[a-z][a-z0-9-]{0,31}$")

    @staticmethod
    def read(path: str | Path) -> dict[str, Any]:
        document = json.loads(Path(path).read_text(encoding="utf-8"))
        if not isinstance(document, dict) or not isinstance(
            document.get("providers"), dict
        ):
            raise TypeError("providers must be an object")
        return document

    @classmethod
    def is_instance_id(cls, value: str) -> bool:
        return bool(cls.INSTANCE_ID_PATTERN.fullmatch(value))

    @staticmethod
    def runtime_key(provider_type: str, instance: str) -> str:
        return f"{provider_type}:{instance}"

    @classmethod
    def split_runtime_key(cls, key: str) -> tuple[str, str] | None:
        if ":" not in key:
            return None
        provider_type, instance = key.split(":", 1)
        if provider_type not in REQUIRED_AUTH or not cls.is_instance_id(instance):
            return None
        return provider_type, instance

    @classmethod
    def provider_type(cls, key: str) -> str:
        split = cls.split_runtime_key(key)
        return split[0] if split else key

    @classmethod
    def instance_id(cls, key: str) -> str:
        split = cls.split_runtime_key(key)
        return split[1] if split else "default"

    @staticmethod
    def default_display_name(provider_type: str) -> str:
        return {
            "proxmox": "Proxmox",
            "ispconfig": "ISPConfig",
            "opengamepanel": "OpenGamePanel",
            "ovh": "OVH",
            "opensearch": "OpenSearch",
            "nextcloud": "Nextcloud",
            "docker": "Docker",
            "portainer": "Portainer",
            "letsencrypt": "Let's Encrypt",
        }.get(provider_type, provider_type)

    @classmethod
    def normalize(cls, config: dict[str, Any]) -> dict[str, Any]:
        providers = config.get("providers")
        if not isinstance(providers, dict):
            raise TypeError("providers must be an object")
        normalized: dict[str, Any] = {"providers": {}}
        for key, entry in providers.items():
            if key not in REQUIRED_AUTH or not isinstance(entry, dict):
                raise ValueError(f"Invalid provider entry: {key}")
            if isinstance(entry.get("instances"), dict):
                normalized["providers"][key] = entry
                continue
            if type(entry.get("enabled")) is not bool:
                raise ValueError(f"Invalid provider entry: {key}")
            instance = dict(entry)
            display = instance.get("display_name")
            if not isinstance(display, str) or display == "":
                instance["display_name"] = "default"
            normalized["providers"][key] = {"instances": {"default": instance}}
        return normalized

    @classmethod
    def enabled(cls, config: dict[str, Any]) -> dict[str, dict[str, Any]]:
        config = cls.normalize(config)
        enabled: dict[str, dict[str, Any]] = {}
        providers = config.get("providers", {})
        if not isinstance(providers, dict):
            raise TypeError("providers must be an object")
        for key, wrapper in providers.items():
            if (
                key not in REQUIRED_AUTH
                or not isinstance(wrapper, dict)
                or not isinstance(wrapper.get("instances"), dict)
                or wrapper["instances"] == {}
            ):
                raise ValueError(f"Invalid provider entry: {key}")
            for instance_id, entry in wrapper["instances"].items():
                if not isinstance(instance_id, str) or not cls.is_instance_id(
                    instance_id
                ):
                    raise ValueError(f"Invalid instance id: {key}/{instance_id}")
                if (
                    not isinstance(entry, dict)
                    or type(entry.get("enabled")) is not bool
                ):
                    raise ValueError(f"Invalid provider entry: {key}:{instance_id}")
                if not entry["enabled"]:
                    continue
                display = entry.get("display_name")
                if not isinstance(display, str) or display == "":
                    display = instance_id
                if len(display) > 64:
                    raise ValueError(
                        f"{key}:{instance_id}: display_name is required (max 64 characters)"
                    )
                try:
                    validated = cls.validate(key, entry)
                except (TypeError, ValueError, OSError) as exc:
                    raise ValueError(f"{key}:{instance_id}: {exc}") from exc
                validated["display_name"] = display
                validated["_provider_type"] = key
                validated["_instance_id"] = instance_id
                enabled[cls.runtime_key(key, instance_id)] = validated
        return enabled

    @classmethod
    def validate(cls, key: str, entry: dict[str, Any]) -> dict[str, Any]:
        entry = cls.resolve(entry)
        default, allowed = {
            "ispconfig": ("json", ("json", "soap")),
            "letsencrypt": ("sentry", ("sentry", "certbot", "ssh")),
            "docker": ("", ("", "socket", "tcp", "ssh")),
        }.get(key, ("", ("",)))
        protocol = entry.get("protocol", default)
        if key == "docker" and protocol == "":
            host = (urlsplit(str(entry.get("endpoint", ""))).hostname or "").lower()
            local_host = host in {"", "localhost", "127.0.0.1", "::1"}
            auth_preview = entry.get("auth", {}) if isinstance(entry.get("auth"), dict) else {}
            if all(auth_preview.get(k) for k in ("host", "fingerprint", "username")):
                protocol = "ssh"
            elif "socket" in entry and local_host:
                protocol = "socket"
            else:
                protocol = "tcp"
            entry["protocol"] = protocol
        if protocol not in allowed:
            raise ValueError("Unsupported protocol")
        le_local = key == "letsencrypt" and protocol in {"certbot", "ssh"}
        docker_local = key == "docker" and protocol in {"socket", "ssh"}
        if le_local:
            for field in ("config_dir", "archive_dir"):
                value = entry.get(field)
                if not isinstance(value, str) or not cls._absolute_path(
                    value, unix_only=protocol == "ssh"
                ):
                    raise ValueError(f"{field} must be an absolute path")
        elif docker_local:
            if protocol == "socket":
                if not isinstance(entry.get("endpoint"), str) or not entry.get("endpoint"):
                    entry["endpoint"] = "http://localhost"
            else:
                entry["endpoint"] = "https://unused.invalid"
                if not isinstance(entry.get("socket"), str) or not entry.get("socket"):
                    entry["socket"] = "/var/run/docker.sock"
        else:
            if key == "docker" and protocol == "tcp":
                entry.pop("socket", None)
            endpoint = entry.get("endpoint", "")
            if not isinstance(endpoint, str) or re.search(
                r"[\x00-\x20\x7f\\?#]", endpoint
            ):
                raise ValueError("Invalid HTTP endpoint")
            url = urlsplit(endpoint)
            if (
                url.scheme not in ("http", "https")
                or not url.hostname
                or url.username is not None
            ):
                raise ValueError("Invalid HTTP endpoint")
            _ = url.port

        auth = entry.get("auth", {})
        if not isinstance(auth, dict) or any(
            not isinstance(value, str) or not value for value in auth.values()
        ):
            raise ValueError("Invalid auth values")
        required = list(REQUIRED_AUTH[key])
        if key == "letsencrypt":
            required = {
                "certbot": [],
                "ssh": ["host", "username", "fingerprint"],
            }.get(protocol, ["inventory_token"])
        elif key == "docker":
            required = ["host", "username", "fingerprint"] if protocol == "ssh" else []
        for field in required:
            if field not in auth:
                raise ValueError(f"Missing auth.{field}")
        ssh_auth = key in {"letsencrypt", "docker"} and protocol == "ssh"
        if ssh_auth:
            if "password" not in auth and "private_key" not in auth:
                raise ValueError("Missing auth.password or auth.private_key")
            if "port" in auth and (
                not auth["port"].isdigit() or not 1 <= int(auth["port"]) <= 65535
            ):
                raise ValueError("Invalid SSH port")
        elif ("username" in auth) != ("password" in auth):
            raise ValueError("Both username and password are required")
        if key == "docker" and protocol in {"socket", ""}:
            socket = entry.get("socket")
            if not isinstance(socket, str) or not socket.startswith("/"):
                raise ValueError("Invalid Docker socket path")
        headers = entry.get("headers", {})
        if not isinstance(headers, dict) or any(
            not isinstance(value, str) for value in headers.values()
        ):
            raise ValueError("Invalid HTTP header values")
        tls = entry.get("tls", {})
        if (
            not isinstance(tls, dict)
            or type(tls.get("verify_ssl", True)) is not bool
            or ("client_key" in tls and "client_cert" not in tls)
        ):
            raise ValueError("Invalid TLS options")
        for field in ("ca_bundle", "client_cert", "client_key"):
            if field in tls and (
                not isinstance(tls[field], str)
                or not Path(tls[field]).is_file()
                or not os.access(tls[field], os.R_OK)
            ):
                raise ValueError(f"Cannot read tls.{field}")
        timeout = entry.get("timeout", 30)
        if type(timeout) is not int or not 1 <= timeout <= 300:
            raise ValueError("Invalid timeout")
        if "socket" in entry and (
            key != "docker"
            or not isinstance(entry["socket"], str)
            or not entry["socket"].startswith("/")
        ):
            raise ValueError("Invalid Docker socket path")
        for field in ("rpc_path", "bridge_path"):
            if field in entry and (
                not isinstance(entry[field], str)
                or not re.fullmatch(r"/[a-zA-Z0-9_/-]+\.php", entry[field])
            ):
                raise ValueError(f"Invalid {field}")
        return entry

    @staticmethod
    def _absolute_path(path: str, *, unix_only: bool) -> bool:
        if path.startswith("/"):
            return True
        if unix_only:
            return False
        return bool(re.match(r"^[A-Za-z]:[\\\\/]", path))

    @classmethod
    def resolve(cls, value: Any) -> Any:
        if isinstance(value, dict):
            return {key: cls.resolve(item) for key, item in value.items()}
        if isinstance(value, list):
            return [cls.resolve(item) for item in value]
        if isinstance(value, str) and (
            match := re.fullmatch(r"\$\{([A-Z_][A-Z0-9_]*)\}", value)
        ):
            result = os.environ.get(match[1])
            if not result:
                raise ValueError(f"Missing environment variable {match[1]}")
            return result
        return value


def form(data: dict[str, Any]) -> str:
    fields: list[tuple[str, str]] = []

    def append(key: str, value: Any) -> None:
        if isinstance(value, (dict, list)):
            items = value.items() if isinstance(value, dict) else enumerate(value)
            for index, item in items:
                append(f"{key}[{index}]", item)
        elif value is not None:
            fields.append(
                (key, str(int(value)) if isinstance(value, bool) else str(value))
            )

    for key, value in data.items():
        append(key, value)
    return urlencode(fields, quote_via=quote)


def multipart(fields: dict[str, Any]) -> tuple[str, str]:
    boundary = f"smf-{uuid4().hex}"
    parts = []
    for name, value in fields.items():
        if not re.fullmatch(r"[a-zA-Z0-9_-]+", name):
            raise ValueError("Invalid multipart field name")
        wire = value if isinstance(value, str) else json.dumps(value, allow_nan=False)
        parts.append(
            f'--{boundary}\r\nContent-Disposition: form-data; name="{name}"\r\n\r\n{wire}\r\n'
        )
    return "".join(
        parts
    ) + f"--{boundary}--\r\n", f"multipart/form-data; boundary={boundary}"


def _unix_socket(config: dict[str, Any]) -> str | None:
    socket = config.get("socket")
    if not isinstance(socket, str) or not socket:
        return None
    protocol = config.get("protocol") or ""
    if protocol in {"tcp", "ssh"}:
        return None
    if protocol == "socket":
        return socket
    host = (urlsplit(str(config.get("endpoint", ""))).hostname or "").lower()
    if host in {"", "localhost", "127.0.0.1", "::1"}:
        return socket
    return None


class UnifiedRestClient:
    def __init__(
        self, config: dict[str, Any], transport: httpx.BaseTransport | None = None
    ) -> None:
        tls = config.get("tls", {})
        if transport is None:
            context = ssl.create_default_context(cafile=tls.get("ca_bundle"))
            if not tls.get("verify_ssl", True):
                context.check_hostname = False
                context.verify_mode = ssl.CERT_NONE
            if "client_cert" in tls:
                context.load_cert_chain(tls["client_cert"], tls.get("client_key"))
            transport = httpx.HTTPTransport(
                verify=context, uds=_unix_socket(config), trust_env=False
            )
        self.client = httpx.Client(
            transport=transport,
            timeout=config.get("timeout", 30),
            follow_redirects=False,
            trust_env=False,
        )

    def close(self) -> None:
        self.client.close()

    def send(
        self, method: str, url: str, body: str | bytes | None, headers: dict[str, str]
    ) -> Response:
        for key, value in headers.items():
            if (
                not re.fullmatch(r"[a-zA-Z0-9!#$%&'*+.^_`|~-]+", key)
                or key.lower()
                in {
                    "host",
                    "content-length",
                    "transfer-encoding",
                }
                or not isinstance(value, str)
                or re.search(r"[\x00-\x1f\x7f]", value)
            ):
                return Response.failure("Invalid or reserved HTTP header")
        try:
            content = bytearray()
            with self.client.stream(
                method, url, content=body, headers=headers
            ) as reply:
                for chunk in reply.iter_bytes():
                    if len(content) + len(chunk) > 16 * 1024 * 1024:
                        return Response.failure("Response exceeds size limit")
                    content.extend(chunk)
                raw = content.decode("utf-8", errors="replace")
                status = reply.status_code
        except (httpx.HTTPError, httpx.InvalidURL, ValueError) as exc:
            return Response.failure(f"HTTP transport failed ({type(exc).__name__})")
        try:
            data = json.loads(raw) if raw else None
        except ValueError:
            data = raw
        success = 200 <= status < 300
        return Response(
            success, status, data, None if success else f"HTTP {status}", raw
        )


class Provider:
    id: ClassVar[str]

    def __init__(
        self, config: dict[str, Any], transport: httpx.BaseTransport | None = None
    ) -> None:
        self.config = ConfigLoader.validate(self.id, config)
        self.transport = UnifiedRestClient(self.config, transport)
        self._ogp_token: str | None = None

    def close(self) -> None:
        self.transport.close()

    @staticmethod
    def segment(value: str) -> str:
        return quote(value, safe="")

    def headers(self, headers: dict[str, str] | None = None) -> dict[str, str]:
        result = {"accept": "application/json"}
        result.update({k.lower(): v for k, v in self.config.get("headers", {}).items()})
        result.update({k.lower(): v for k, v in (headers or {}).items()})
        return result

    def request(
        self,
        method: str,
        endpoint: str,
        payload: Any = None,
        query: dict[str, Any] | None = None,
        headers: dict[str, str] | None = None,
    ) -> Response:
        method = method.upper()
        if method not in {"GET", "POST", "PUT", "PATCH", "DELETE"} or not re.fullmatch(
            r"/(?!/)[^\x00-\x20\x7f#\\]*",
            endpoint,
        ):
            return Response.failure(
                "Expected a supported HTTP method and an origin-relative endpoint"
            )
        if self.id == "letsencrypt" and self.config.get("protocol") == "certbot":
            return Response(
                *run_certbot(self.config, method, endpoint.split("?", 1)[0], payload)
            )
        if self.id == "letsencrypt" and self.config.get("protocol") == "ssh":
            return Response(
                *run_certbot_ssh(
                    self.config, method, endpoint.split("?", 1)[0], payload
                )
            )
        if self.id == "docker" and self.config.get("protocol") == "ssh":
            return Response(
                *run_docker_ssh(self.config, method, endpoint, payload, query, headers)
            )
        base = self.config["endpoint"].rstrip("/")
        url = base + endpoint
        query = dict(query or {})
        outbound = self.headers(headers)
        if (
            self.id == "portainer"
            and method == "POST"
            and endpoint.split("?", 1)[0] == "/endpoints"
            and "content-type" not in outbound
            and isinstance(payload, dict)
        ):
            try:
                payload, outbound["content-type"] = multipart(payload)
            except (TypeError, ValueError):
                return Response.failure("Invalid multipart payload")
        outbound.setdefault(
            "content-type",
            "application/x-www-form-urlencoded"
            if self.id in FORM_PROVIDERS
            else "application/json",
        )
        if (
            self.id == "nextcloud"
            and endpoint.startswith("/ocs/")
            and "format"
            not in dict(parse_qsl(urlsplit(endpoint).query, keep_blank_values=True))
        ):
            query.setdefault("format", "json")
        if query:
            url += ("&" if "?" in url else "?") + form(query)
        try:
            body: str | bytes | None
            if payload is None or isinstance(payload, (str, bytes)):
                body = payload
            elif (
                outbound["content-type"].split(";", 1)[0]
                == "application/x-www-form-urlencoded"
            ):
                if not isinstance(payload, dict):
                    return Response.failure("Form payload must be an object")
                body = form(payload)
            else:
                body = json.dumps(
                    payload, ensure_ascii=False, separators=(",", ":"), allow_nan=False
                )
        except (TypeError, ValueError):
            return Response.failure("Invalid request payload")

        auth = self.config.get("auth", {})
        if self.id == "proxmox":
            outbound["authorization"] = (
                f"PVEAPIToken={auth['token_id']}={auth['token_secret']}"
            )
        elif self.id == "opensearch" and "token" in auth:
            outbound["authorization"] = f"Bearer {auth['token']}"
        elif self.id in ("nextcloud", "opensearch") and "username" in auth:
            credentials = f"{auth['username']}:{auth['password']}".encode()
            outbound["authorization"] = "Basic " + base64.b64encode(credentials).decode(
                "ascii"
            )
        if self.id == "nextcloud":
            outbound["ocs-apirequest"] = "true"
        elif self.id == "portainer":
            outbound["x-api-key"] = auth["api_key"]
        elif self.id == "letsencrypt":
            control = method != "GET" or endpoint.split("?", 1)[0].endswith("/renewal")
            token = auth.get("control_token" if control else "inventory_token")
            if not token:
                return Response.failure("Certbot control token is required")
            outbound["authorization"] = f"Bearer {token}"
        elif self.id == "ovh":
            time = self.transport.send("GET", base + "/auth/time", None, {})
            timestamp = str(time.data)
            if not time.success or not timestamp.isascii() or not timestamp.isdecimal():
                return Response.failure("Cannot obtain OVH API time")
            try:
                url = str(httpx.URL(url))
            except httpx.InvalidURL:
                return Response.failure("Invalid OVH request URL")
            prefix = "+".join(
                (auth["application_secret"], auth["consumer_key"], method, url)
            ).encode()
            body_bytes = body if isinstance(body, bytes) else (body or "").encode()
            signature = hashlib.sha1(
                prefix + b"+" + body_bytes + b"+" + timestamp.encode()
            ).hexdigest()
            outbound.update(
                {
                    "x-ovh-application": auth["application_key"],
                    "x-ovh-consumer": auth["consumer_key"],
                    "x-ovh-timestamp": timestamp,
                    "x-ovh-signature": f"$1${signature}",
                }
            )
        response = self.transport.send(method, url, body, outbound)
        if self.id == "nextcloud" and isinstance(response.data, dict):
            ocs = response.data.get("ocs")
            if isinstance(ocs, dict) and isinstance(ocs.get("meta"), dict):
                meta = ocs["meta"]
                success = response.success and meta.get("status") == "ok"
                return replace(
                    response,
                    success=success,
                    data=ocs.get("data"),
                    error=None
                    if success
                    else f"OCS error {meta.get('statuscode', '')}",
                )
        return response

    def rpc(self, operation: str, parameters: dict[str, Any] | None = None) -> Response:
        parameters = dict(parameters or {})
        base = self.config.get("endpoint", "").rstrip("/")
        auth = self.config.get("auth", {})
        if self.id == "opengamepanel" and re.fullmatch(
            r"[a-zA-Z0-9_]+/[a-zA-Z0-9_]+", operation
        ):
            bridge = operation.startswith("bridge/")
            if bridge and "bridge_key" not in auth:
                return Response.failure("OGP bridge is not configured")
            for key in ("token", "bridge_key", "user", "password", "username"):
                parameters.pop(key, None)
            script = (
                self.config.get("bridge_path", "/smf_ogp_bridge.php")
                if bridge
                else self.config.get("rpc_path", "/ogp_api.php")
            )
            headers = self.headers(
                {"content-type": "application/x-www-form-urlencoded"}
            )
            if operation == "token/create":
                if "username" not in auth or "password" not in auth:
                    return Response.failure("OGP username and password are required")
                parameters = {
                    "user": auth["username"],
                    "password": auth["password"],
                    **parameters,
                }
                created = self.unwrap(
                    self.transport.send(
                        "POST",
                        f"{base}{script}?token/create",
                        form(parameters),
                        headers,
                    ),
                    "status",
                    "200",
                    "message",
                    "OGP",
                )
                if (
                    created.success
                    and isinstance(created.data, str)
                    and re.fullmatch(r"[a-f0-9]{64}", created.data)
                ):
                    self._ogp_token = created.data
                    return created
                self._ogp_token = None
                return replace(
                    created,
                    success=False,
                    error="OGP authentication failed",
                )
            token = self._ogp_session_token()
            if token is None:
                return Response.failure("OGP authentication failed")
            parameters["token"] = token
            if bridge:
                parameters["bridge_key"] = auth["bridge_key"]
            response = self.transport.send(
                "POST",
                f"{base}{script}?{operation}",
                form(parameters),
                headers,
            )
            if (
                operation == "setting/get"
                and response.success
                and isinstance(response.data, (str, int, float))
            ):
                return (
                    replace(response, success=False, error="OGP operation failed")
                    if str(response.data) == "-1"
                    else response
                )
            return self.unwrap(response, "status", "200", "message", "OGP")
        if self.id != "ispconfig" or not re.fullmatch(
            r"[a-zA-Z_][a-zA-Z0-9_]*", operation
        ):
            return Response.failure("Unsupported RPC operation")
        login = self._ispconfig(
            "login", {"username": auth["username"], "password": auth["password"]}
        )
        if not login.success:
            return login
        if not isinstance(login.data, str) or not login.data:
            return Response.failure("Invalid ISPConfig session")
        parameters.pop("session_id", None)
        try:
            return self._ispconfig(operation, {"session_id": login.data, **parameters})
        finally:
            self._ispconfig("logout", {"session_id": login.data})

    def _ogp_session_token(self) -> str | None:
        if self._ogp_token is not None:
            return self._ogp_token
        auth = self.config.get("auth", {})
        configured = auth.get("token")
        if isinstance(configured, str) and configured:
            self._ogp_token = configured
            return configured
        created = self.rpc("token/create")
        return (
            created.data if created.success and isinstance(created.data, str) else None
        )

    def _ispconfig(self, operation: str, parameters: dict[str, Any]) -> Response:
        endpoint = self.config["endpoint"].rstrip("/")
        if self.config.get("protocol") == "soap":
            uri = self.config.get("soap_uri", "urn:ISPConfig")
            try:
                body = soap.encode(uri, operation, parameters)
            except ValueError:
                return Response.failure("Invalid ISPConfig SOAP payload")
            response = self.transport.send(
                "POST",
                endpoint,
                body,
                self.headers(
                    {
                        "content-type": "text/xml; charset=utf-8",
                        "soapaction": f'"{uri}#{operation}"',
                    }
                ),
            )
            if response.success:
                try:
                    return replace(response, data=soap.decode(response.raw))
                except (ValueError, SyntaxError):
                    return replace(
                        response, success=False, error="ISPConfig SOAP request failed"
                    )
            return response
        try:
            json_body = json.dumps(parameters, ensure_ascii=False, allow_nan=False)
        except (TypeError, ValueError):
            return Response.failure("Invalid ISPConfig RPC payload")
        response = self.transport.send(
            "POST",
            endpoint + "?" + operation,
            json_body,
            self.headers({"content-type": "application/json"}),
        )
        return self.unwrap(response, "code", "ok", "response", "ISPConfig")

    @staticmethod
    def unwrap(
        response: Response, field: str, expected: str, data_field: str, label: str
    ) -> Response:
        if not response.success:
            return response
        if (
            isinstance(response.data, dict)
            and str(response.data.get(field)) == expected
        ):
            return replace(response, data=response.data.get(data_field))
        return replace(response, success=False, error=f"{label} operation failed")
