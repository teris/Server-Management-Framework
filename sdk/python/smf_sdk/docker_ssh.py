"""Remote Docker Engine API over SSH (curl --unix-socket on the target)."""

from __future__ import annotations

import json
import re
from typing import Any
from urllib.parse import urlencode

from .certbot import Result, failure
from .host import host_request


def run_docker_ssh(
    config: dict[str, Any],
    method: str,
    endpoint: str,
    payload: Any,
    query: dict[str, Any] | None = None,
    headers: dict[str, str] | None = None,
) -> Result:
    path = endpoint.split("?", 1)[0]
    if query:
        path += ("&" if "?" in path else "?") + urlencode(query, doseq=True)
    if not re.fullmatch(r"/[A-Za-z0-9._~!$&'()*+,;=:@%/?=-]{0,1023}", path) or ".." in path:
        return failure("Invalid Docker API path")
    auth = config.get("auth", {})
    try:
        port = int(auth.get("port", "22"))
    except (TypeError, ValueError):
        return failure("SSH host, username and fingerprint are required")
    if not all(auth.get(key) for key in ("host", "username", "fingerprint")):
        return failure("SSH host, username and fingerprint are required")
    if not auth.get("password") and not auth.get("private_key"):
        return failure("SSH password or private key is required")
    socket = config.get("socket") or "/var/run/docker.sock"
    if not isinstance(socket, str) or not socket.startswith("/") or ".." in socket:
        return failure("Invalid Docker socket path")
    body = None
    if payload is not None:
        try:
            body = payload if isinstance(payload, str) else json.dumps(payload, allow_nan=False)
        except (TypeError, ValueError):
            return failure("Invalid request payload")
        if len(body.encode()) > 1_048_576:
            return failure("Request body too large")
    header_list: list[str] = []
    for key, value in (headers or {}).items():
        if (
            not re.fullmatch(r"[A-Za-z0-9!#$%&'*+.^_`|~-]+", key)
            or re.search(r"[\x00-\x1f\x7f]", value)
        ):
            return failure("Invalid or reserved HTTP header")
        if key.lower() in {"host", "content-length", "transfer-encoding"}:
            continue
        header_list.append(f"{key}: {value}")
    if body is not None and not any(h.lower().startswith("content-type:") for h in header_list):
        header_list.append("Content-Type: application/json")
    options: dict[str, Any] = {
        "host": auth["host"],
        "port": port,
        "username": auth["username"],
        "fingerprint": auth["fingerprint"],
        "socket": socket,
        "method": method.upper(),
        "path": path,
        "headers": header_list,
        "body": body,
        "timeout": int(config.get("timeout", 60)),
    }
    if auth.get("private_key"):
        options["private_key"] = auth["private_key"]
        if auth.get("passphrase"):
            options["passphrase"] = auth["passphrase"]
    else:
        options["password"] = auth["password"]
    reply = host_request("docker", options)
    if not reply.get("success"):
        return (
            False,
            int(reply.get("status_code") or 0),
            reply.get("data"),
            reply.get("error") or "ssh_failed",
            "",
        )
    data = reply.get("data") if isinstance(reply.get("data"), dict) else {}
    status = int(data.get("http_status") or 0)
    raw = str(data.get("output") or "")
    parsed: Any = raw
    if raw:
        try:
            parsed = json.loads(raw)
        except json.JSONDecodeError:
            parsed = raw
    ok = 200 <= status < 300
    return ok, status if status else 502, parsed, None if ok else f"HTTP {status}", raw
