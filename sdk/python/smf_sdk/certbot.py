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
        try:
            chain = (
                Path(config["config_dir"]) / "live" / str(name) / "fullchain.pem"
            ).read_bytes()
            directory.mkdir(mode=0o700, parents=True, exist_ok=True)
            file = f"{name}-{datetime.now(UTC):%Y%m%d%H%M%S}-{uuid4().hex}.pem"
            with tempfile.NamedTemporaryFile(dir=directory, delete=False) as output:
                temporary = Path(output.name)
                try:
                    output.write(chain)
                    output.flush()
                    temporary.replace(directory / file)
                finally:
                    temporary.unlink(missing_ok=True)
            return True, 201, {"file": file}, None, ""
        except OSError:
            return failure("Cannot archive the public certificate chain")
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
