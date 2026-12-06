#!/usr/bin/env python3
"""Build a signed agent package. Keep the signing key outside the web server."""
import argparse
import base64
import hashlib
import json
from pathlib import Path
import re
import subprocess
import tempfile

FILES = ("agent.py", "tls.py", "host_probes.py", "certificate_archive.py", "manage.sh", "upgrade.py",
         "framework-monitor-agent.service", "framework-monitor-probes.service", "framework-monitor-probes.timer",
         "framework-monitor-update.service", "framework-monitor-update.timer", "version.txt")


def encoded(data):
    return base64.b64encode(data).decode("ascii")


def build(key, output):
    source = Path(__file__).resolve().parents[1] / "integrations" / "monitor-agent"
    version = (source / "version.txt").read_text().strip()
    if not re.fullmatch(r"(?:0|[1-9][0-9]{0,5})(?:\.(?:0|[1-9][0-9]{0,5})){2}", version):
        raise SystemExit("Ungültige Agentenversion in version.txt.")
    files = {path: encoded((source / path).read_bytes()) for path in FILES}
    payload = json.dumps({"component": "framework-monitor-agent", "version": version, "files": files},
                         separators=(",", ":"), sort_keys=True).encode()
    public = subprocess.check_output(["openssl", "pkey", "-in", str(key), "-pubout"])
    signature = subprocess.check_output(["openssl", "dgst", "-sha256", "-sign", str(key)], input=payload)
    document = json.dumps({"public_key": public.decode("ascii"), "payload": encoded(payload),
                           "signature": encoded(signature)}, separators=(",", ":")).encode()
    if len(document) > 512_000:
        raise SystemExit("Agentenpaket zu groß.")
    with tempfile.NamedTemporaryFile(dir=output.parent, delete=False) as handle:
        temporary = Path(handle.name)
        handle.write(document)
    try:
        temporary.chmod(0o644)
        temporary.replace(output)
    finally:
        temporary.unlink(missing_ok=True)
    print(f"Agent {version} · Signaturschlüssel SHA-256 {hashlib.sha256(public).hexdigest()}")


if __name__ == "__main__":
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--key", required=True, type=Path)
    parser.add_argument("--output", required=True, type=Path)
    args = parser.parse_args()
    build(args.key, args.output)
