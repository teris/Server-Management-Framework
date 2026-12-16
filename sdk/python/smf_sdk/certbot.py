import re
import subprocess
import tempfile
from datetime import UTC, datetime
from pathlib import Path
from typing import Any
from uuid import uuid4

Result = tuple[bool, int, Any, str | None, str]


def failure(message: str) -> Result:
    return False, 0, None, message, ""


def run_certbot(config: dict[str, Any], method: str, path: str, payload: Any) -> Result:
    parameters = payload if isinstance(payload, dict) else {}
    match = re.fullmatch(r"/certificates/([a-zA-Z0-9][a-zA-Z0-9_.-]*)(/archive)?", path)
    if path == "/certificates/archive":
        match = None
    name = match[1] if match else parameters.get("certificateId")
    if name is not None and (
        not isinstance(name, str)
        or not re.fullmatch(r"[a-zA-Z0-9][a-zA-Z0-9_.-]{0,99}", name)
    ):
        return failure("Invalid certificate name")

    directory = Path(config["archive_dir"])
    if method == "GET" and path == "/certificates/archive":
        try:
            return (
                True,
                200,
                sorted(p.name for p in directory.glob("*.pem") if p.is_file()),
                None,
                "",
            )
        except OSError:
            return failure("Cannot read the certificate archive")
    if method == "POST" and match and match[2]:
        temporary: Path | None = None
        try:
            chain = (
                Path(config["config_dir"]) / "live" / str(name) / "fullchain.pem"
            ).read_bytes()
            directory.mkdir(mode=0o700, parents=True, exist_ok=True)
            file = f"{name}-{datetime.now(UTC):%Y%m%d%H%M%S}-{uuid4().hex}.pem"
            temporary = directory / f".chain-{uuid4().hex}.tmp"
            temporary.write_bytes(chain)
            temporary.replace(directory / file)
            temporary = None
            return True, 201, {"file": file}, None, ""
        except OSError:
            return failure("Cannot archive the public certificate chain")
        finally:
            if temporary is not None:
                temporary.unlink(missing_ok=True)
    if method == "GET" and (
        path == "/api/public/sentry/inventory" or (match is not None and not match[2])
    ):
        success, status, data, error, raw = _execute(config, ["certificates"])
        if not success:
            return success, status, data, error, raw
        text = data if isinstance(data, str) else raw
        return True, 200, {"certificates": inventory(text)}, None, text
    elif method == "POST" and path == "/api/public/sentry/renewal" and name is not None:
        args = ["renew", "--dry-run"] if parameters.get("dryRun") is True else ["renew"]
    elif method == "DELETE" and match and not match[2]:
        args = ["delete"]
    elif method == "POST" and path == "/certificates" and name is not None:
        domains, email = parameters.get("domains"), parameters.get("email")
        if (
            not isinstance(domains, list)
            or not domains
            or not isinstance(email, str)
            or not re.fullmatch(r"[^\s@]+@[^\s@]+\.[^\s@]+", email)
            or parameters.get("agreeTos") is not True
        ):
            return failure(
                "Issuance requires domains, email and agreement to the terms"
            )
        args = ["certonly", "--standalone", "--agree-tos", "--email", email]
        for domain in domains:
            if not isinstance(domain, str) or not re.fullmatch(
                r"(?:[a-zA-Z0-9](?:[a-zA-Z0-9-]{0,61}[a-zA-Z0-9])?\.)+[a-zA-Z0-9](?:[a-zA-Z0-9-]{0,61}[a-zA-Z0-9])?",
                domain,
            ):
                return failure("Invalid certificate domain")
            args.extend(["-d", domain])
    else:
        return failure("Unsupported local Certbot operation")
    if name is not None:
        args.extend(["--cert-name", name])
    return _execute(config, args)


def _execute(config: dict[str, Any], args: list[str]) -> Result:
    try:
        with tempfile.TemporaryFile() as output:
            result = subprocess.run(
                [
                    "certbot",
                    *args,
                    "--non-interactive",
                    "--config-dir",
                    config["config_dir"],
                ],
                stdin=subprocess.DEVNULL,
                stdout=output,
                stderr=output,
                timeout=config.get("timeout", 30),
                check=False,
            )
            output.seek(0)
            raw = output.read(1024 * 1024).decode("utf-8", errors="replace")
        success = result.returncode == 0
        return (
            success,
            200 if success else 0,
            raw,
            None if success else f"Certbot exited with {result.returncode}",
            raw,
        )
    except subprocess.TimeoutExpired:
        return failure("Certbot process timed out")
    except (OSError, ValueError):
        return failure("Cannot start Certbot")


def run_certbot_ssh(
    config: dict[str, Any], method: str, path: str, payload: Any
) -> Result:
    from .host import host_request

    parameters = payload if isinstance(payload, dict) else {}
    match = re.fullmatch(r"/certificates/([a-zA-Z0-9][a-zA-Z0-9_.-]*)(/archive)?", path)
    if path == "/certificates/archive":
        match = None
    name = match[1] if match else parameters.get("certificateId")
    if name is not None and (
        not isinstance(name, str)
        or not re.fullmatch(r"[a-zA-Z0-9][a-zA-Z0-9_.-]{0,99}", name)
    ):
        return failure("Invalid certificate name")
    if method == "GET" and path == "/certificates/archive":
        return failure(
            "Remote archive listing requires local archive_dir on the SMF host"
        )
    if method == "POST" and match and match[2]:
        return failure("Remote archive copy is not supported over SSH")
    if method == "GET" and (
        path == "/api/public/sentry/inventory" or (match is not None and not match[2])
    ):
        args = ["certificates"]
    elif method == "POST" and path == "/api/public/sentry/renewal" and name is not None:
        args = ["renew", "--dry-run"] if parameters.get("dryRun") is True else ["renew"]
    elif method == "DELETE" and match and not match[2]:
        args = ["delete"]
    elif method == "POST" and path == "/certificates" and name is not None:
        domains, email = parameters.get("domains"), parameters.get("email")
        if (
            not isinstance(domains, list)
            or not domains
            or not isinstance(email, str)
            or not re.fullmatch(r"[^\s@]+@[^\s@]+\.[^\s@]+", email)
            or parameters.get("agreeTos") is not True
        ):
            return failure(
                "Issuance requires domains, email and agreement to the terms"
            )
        args = ["certonly", "--standalone", "--agree-tos", "--email", email]
        for domain in domains:
            if not isinstance(domain, str) or "." not in domain:
                return failure("Invalid certificate domain")
            args.extend(["-d", domain])
    else:
        return failure("Unsupported remote Certbot operation")
    if name is not None:
        args.extend(["--cert-name", name])
    auth = config.get("auth", {})
    try:
        port = int(auth.get("port", "22"))
    except (TypeError, ValueError):
        return failure("SSH host, username and fingerprint are required")
    if not all(auth.get(key) for key in ("host", "username", "fingerprint")):
        return failure("SSH host, username and fingerprint are required")
    if not auth.get("password") and not auth.get("private_key"):
        return failure("SSH password or private key is required")
    options: dict[str, Any] = {
        "host": auth["host"],
        "port": port,
        "username": auth["username"],
        "fingerprint": auth["fingerprint"],
        "config_dir": config["config_dir"],
        "args": args,
        "timeout": int(config.get("timeout", 120)),
    }
    if auth.get("private_key"):
        options["private_key"] = auth["private_key"]
        if auth.get("passphrase"):
            options["passphrase"] = auth["passphrase"]
    else:
        options["password"] = auth["password"]
    reply = host_request("certbot", options)
    if not reply.get("success"):
        return (
            False,
            int(reply.get("status_code") or 0),
            reply.get("data"),
            reply.get("error") or "ssh_failed",
            "",
        )
    output = ""
    if isinstance(reply.get("data"), dict):
        output = str(reply["data"].get("output") or "")
    if args[0] == "certificates":
        return True, 200, {"certificates": inventory(output)}, None, output
    return True, 200, output, None, output


def inventory(output: str) -> list[dict[str, Any]]:
    certificates: dict[str, dict[str, Any]] = {}
    for block in re.split(r"(?=^\s*Certificate Name:\s*)", output, flags=re.M):
        name_match = re.search(r"(?m)^\s*Certificate Name:\s*(\S+)\s*$", block)
        if not name_match:
            continue
        name = name_match[1]
        expires_at = None
        days_left = None
        expiry_match = re.search(r"Expiry Date:\s*([^\n(]+)", block)
        if expiry_match:
            try:
                raw = expiry_match[1].strip().replace(" ", "T", 1)
                stamp = datetime.fromisoformat(raw)
                if stamp.tzinfo is None:
                    stamp = stamp.replace(tzinfo=UTC)
                expires_at = stamp.astimezone(UTC).isoformat()
                days_left = int(
                    (stamp.timestamp() - datetime.now(UTC).timestamp()) // 86400
                )
            except ValueError:
                pass
        certificates[name] = {
            "name": name,
            "expires_at": expires_at,
            "days_left": days_left,
        }
    return list(certificates.values())
