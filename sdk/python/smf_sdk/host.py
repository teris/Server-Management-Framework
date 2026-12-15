"""Optional Proxmox SSH jobs; importing the SDK does not require Paramiko."""

import json
import os
import subprocess
import sys
from pathlib import Path
from typing import Any


def host_request(action: str, options: dict[str, Any]) -> dict[str, Any]:
    failure = {
        "success": False,
        "status_code": 0,
        "data": None,
        "error": "ssh_runtime_failed",
        "raw": "",
    }
    if action not in ("probe", "certbot", "start", "status", "input", "cancel"):
        return failure | {"error": "ssh_invalid"}
    try:
        payload = json.dumps({"action": action, "options": options})
        if len(payload.encode()) > 2097152:
            return failure | {"error": "ssh_invalid"}
        wait = (
            min(300, max(45, int(options.get("timeout", 120))))
            if action == "certbot"
            else 30
        )
        process = subprocess.run(
            [
                os.environ.get("SMF_SSH_PYTHON") or sys.executable,
                str(Path(__file__).with_name("_host_runner.py")),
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
            return failure | {"error": "ssh_protocol_error"}
        return data
    except (OSError, ValueError, subprocess.SubprocessError):
        return failure
