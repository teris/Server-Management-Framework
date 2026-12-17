#!/usr/bin/env python3
"""Fail CI when operations.json methods are missing from PHP, Python or Rust SDKs.

Usage:
  python sdk/spec/check_parity.py --strict
  python sdk/spec/check_parity.py --stubs   # print stub suggestions for gaps (exit 0)
"""

from __future__ import annotations

import argparse
import json
import re
import sys
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
CATALOG = ROOT / "sdk/spec/operations.json"

PROVIDER_FILES = {
    "proxmox": "Proxmox",
    "ispconfig": "ISPConfig3",
    "opengamepanel": "OpenGamePanel",
    "ovh": "OVH",
    "opensearch": "OpenSearch",
    "nextcloud": "Nextcloud",
    "docker": "Docker",
    "portainer": "Portainer",
    "letsencrypt": "LetsEncrypt",
}


def snake_to_camel(name: str) -> str:
    parts = name.split("_")
    return parts[0] + "".join(p[:1].upper() + p[1:] for p in parts[1:])


def php_methods(provider: str) -> set[str]:
    path = ROOT / "sdk/php/src/Providers" / f"{PROVIDER_FILES[provider]}.php"
    text = path.read_text(encoding="utf-8")
    return set(re.findall(r"public\s+function\s+([A-Za-z_][A-Za-z0-9_]*)\s*\(", text))


def python_methods(provider: str) -> set[str]:
    # File names are lowercase provider module names.
    module_map = {
        "proxmox": "proxmox",
        "ispconfig": "ispconfig",
        "opengamepanel": "opengamepanel",
        "ovh": "ovh",
        "opensearch": "opensearch",
        "nextcloud": "nextcloud",
        "docker": "docker",
        "portainer": "portainer",
        "letsencrypt": "letsencrypt",
    }
    path = ROOT / "sdk/python/smf_sdk/providers" / f"{module_map[provider]}.py"
    text = path.read_text(encoding="utf-8")
    return set(re.findall(r"^\s+def\s+([A-Za-z_][A-Za-z0-9_]*)\s*\(", text, re.M))


def rust_methods(provider: str) -> set[str]:
    path = ROOT / "sdk/rust/src/providers" / f"{provider}.rs"
    if provider == "letsencrypt":
        # Certbot lives in certbot.rs; LetsEncrypt wraps protocols.
        names: set[str] = set()
        for candidate in (path, ROOT / "sdk/rust/src/providers/certbot.rs"):
            if candidate.is_file():
                text = candidate.read_text(encoding="utf-8")
                names |= set(
                    re.findall(r"pub\s+(?:async\s+)?fn\s+([A-Za-z_][A-Za-z0-9_]*)\s*\(", text)
                )
        return names
    text = path.read_text(encoding="utf-8")
    return set(re.findall(r"pub\s+(?:async\s+)?fn\s+([A-Za-z_][A-Za-z0-9_]*)\s*\(", text))


def stub_lines(provider: str, op: str, method: str, path: str) -> list[str]:
    camel = snake_to_camel(op)
    return [
        f"# {provider}/{op} ({method} {path})",
        f"# PHP:    public function {camel}(/* params */): Response {{ ... }}",
        f"# Python: def {op}(self, ...): ...",
        f"# Rust:   pub async fn {op}(&self, ...) -> Response {{ ... }}",
        "",
    ]


def main() -> int:
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--strict", action="store_true", help="exit 1 when gaps exist")
    parser.add_argument("--stubs", action="store_true", help="print stub hints for gaps")
    args = parser.parse_args()

    catalog = json.loads(CATALOG.read_text(encoding="utf-8"))
    if set(catalog) != set(PROVIDER_FILES):
        missing = set(PROVIDER_FILES) - set(catalog)
        extra = set(catalog) - set(PROVIDER_FILES)
        print(f"ERROR: catalog/provider map mismatch missing={sorted(missing)} extra={sorted(extra)}")
        return 1

    gaps: list[tuple[str, str, str, str, str]] = []
    total = 0
    for provider, group in sorted(catalog.items()):
        ops = group.get("operations") or {}
        php = php_methods(provider)
        py = python_methods(provider)
        rs = rust_methods(provider)
        for op, meta in sorted(ops.items()):
            total += 1
            http = str(meta.get("method", "?"))
            path = str(meta.get("path", "?"))
            camel = snake_to_camel(op)
            if camel not in php and op not in php:
                gaps.append((provider, op, "php", http, path))
            if op not in py:
                gaps.append((provider, op, "python", http, path))
            if op not in rs:
                gaps.append((provider, op, "rust", http, path))

    if not gaps:
        print(f"SDK parity OK: {total} operations × 3 languages")
        return 0

    print(f"SDK parity gaps: {len(gaps)} (catalog operations={total})")
    for provider, op, lang, http, path in gaps:
        print(f"  MISSING {lang}: {provider}/{op}  ({http} {path})")

    if args.stubs:
        print("\n# Stub hints")
        seen: set[tuple[str, str]] = set()
        for provider, op, _lang, http, path in gaps:
            key = (provider, op)
            if key in seen:
                continue
            seen.add(key)
            sys.stdout.write("\n".join(stub_lines(provider, op, http, path)))

    if args.strict:
        return 1
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
