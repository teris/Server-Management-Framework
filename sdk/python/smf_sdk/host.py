"""Optional Proxmox SSH jobs; importing the SDK does not require Paramiko."""

import json
import os
import subprocess
import sys
from pathlib import Path
from typing import Any


def _runner_path() -> Path | None:
    here = Path(__file__).with_name("_host_runner.py")
    if here.is_file():
        return here
    meipass = getattr(sys, "_MEIPASS", None)
    if isinstance(meipass, str):
        bundled = Path(meipass) / "smf_sdk" / "_host_runner.py"
        if bundled.is_file():
            return bundled
    return None


def _in_process(action: str, options: dict[str, Any]) -> dict[str, Any] | None:
    """Run the host helper inside this interpreter (frozen EXE / missing script)."""
    try:
        from . import _host_runner
    except ImportError:
        return None
    try:
        result = _host_runner.main({"action": action, "options": options})
    except ModuleNotFoundError:
        return {
            "success": False,
            "status_code": 503,
            "data": None,
            "error": "ssh_dependency_missing",
            "raw": "",
        }
    except Exception as exc:  # noqa: BLE001 — surface as SSH failure to callers
        message = str(exc)
        code = (
            message
            if isinstance(exc, ValueError) and message.startswith("ssh_")
            else "ssh_runtime_failed"
        )
        return {
            "success": False,
            "status_code": 0,
            "data": {"detail": type(exc).__name__},
            "error": code,
            "raw": "",
        }
    if isinstance(result, dict):
        return result
    return None


def host_request(action: str, options: dict[str, Any]) -> dict[str, Any]:
    failure = {
        "success": False,
        "status_code": 0,
        "data": None,
        "error": "ssh_runtime_failed",
        "raw": "",
    }
    if action not in ("probe", "certbot", "docker", "start", "status", "input", "cancel"):
        return failure | {"error": "ssh_invalid"}

    # Frozen desktop apps: sys.executable is the GUI binary, not a Python that can
    # run _host_runner.py as a script. Prefer in-process execution.
    if getattr(sys, "frozen", False):
        reply = _in_process(action, options)
        return reply if reply is not None else failure

    try:
        payload = json.dumps({"action": action, "options": options})
        if len(payload.encode()) > 2097152:
            return failure | {"error": "ssh_invalid"}
        wait = (
            min(300, max(45, int(options.get("timeout", 120))))
            if action in {"certbot", "docker"}
            else 30
        )
        runner = _runner_path()
        if runner is None:
            reply = _in_process(action, options)
            return reply if reply is not None else failure
        process = subprocess.run(
            [
                os.environ.get("SMF_SSH_PYTHON") or sys.executable,
                str(runner),
            ],
            input=payload,
            capture_output=True,
            text=True,
            timeout=wait,
            check=False,
        )
        data = json.loads(process.stdout)
        if (
            process.returncode
            or not isinstance(data, dict)
            or not isinstance(data.get("success"), bool)
            or not isinstance(data.get("status_code"), int)
        ):
            # Subprocess protocol failed — last chance in-process (e.g. wrong python).
            reply = _in_process(action, options)
            return reply if reply is not None else (failure | {"error": "ssh_protocol_error"})
        return data
    except (OSError, ValueError, subprocess.SubprocessError):
        reply = _in_process(action, options)
        return reply if reply is not None else failure
