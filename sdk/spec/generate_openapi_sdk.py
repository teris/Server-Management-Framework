#!/usr/bin/env python3
"""Generate docs/openapi-sdk-v1.yaml from sdk/spec/operations.json.

Documents typed SDK operations for PHP (camelCase), Python and Rust (snake_case),
plus raw request() access. Upstream HTTP paths are the OpenAPI paths (prefixed by provider).

Usage:
  python sdk/spec/generate_openapi_sdk.py
  python sdk/spec/generate_openapi_sdk.py --check   # exit 1 if drift
"""

from __future__ import annotations

import argparse
import json
import re
import sys
from pathlib import Path

try:
    import yaml  # type: ignore
except ImportError:  # pragma: no cover - fallback writer without PyYAML
    yaml = None

ROOT = Path(__file__).resolve().parents[2]
CATALOG = ROOT / "sdk/spec/operations.json"
OUT = ROOT / "docs/openapi-sdk-v1.yaml"

PROVIDER_CLASS = {
    "proxmox": {
        "php": "Smf\\Sdk\\Providers\\Proxmox",
        "python": "smf_sdk.providers.proxmox.Proxmox",
        "rust": "smf_sdk::providers::proxmox::Proxmox",
        "file": {"php": "Proxmox.php", "python": "proxmox.py", "rust": "proxmox.rs"},
    },
    "ispconfig": {
        "php": "Smf\\Sdk\\Providers\\ISPConfig3",
        "python": "smf_sdk.providers.ispconfig.ISPConfig3",
        "rust": "smf_sdk::providers::ispconfig::IspConfig3",
        "file": {"php": "ISPConfig3.php", "python": "ispconfig.py", "rust": "ispconfig.rs"},
    },
    "opengamepanel": {
        "php": "Smf\\Sdk\\Providers\\OpenGamePanel",
        "python": "smf_sdk.providers.opengamepanel.OpenGamePanel",
        "rust": "smf_sdk::providers::opengamepanel::OpenGamePanel",
        "file": {"php": "OpenGamePanel.php", "python": "opengamepanel.py", "rust": "opengamepanel.rs"},
    },
    "ovh": {
        "php": "Smf\\Sdk\\Providers\\OVH",
        "python": "smf_sdk.providers.ovh.OVH",
        "rust": "smf_sdk::providers::ovh::Ovh",
        "file": {"php": "OVH.php", "python": "ovh.py", "rust": "ovh.rs"},
    },
    "opensearch": {
        "php": "Smf\\Sdk\\Providers\\OpenSearch",
        "python": "smf_sdk.providers.opensearch.OpenSearch",
        "rust": "smf_sdk::providers::opensearch::OpenSearch",
        "file": {"php": "OpenSearch.php", "python": "opensearch.py", "rust": "opensearch.rs"},
    },
    "nextcloud": {
        "php": "Smf\\Sdk\\Providers\\Nextcloud",
        "python": "smf_sdk.providers.nextcloud.Nextcloud",
        "rust": "smf_sdk::providers::nextcloud::Nextcloud",
        "file": {"php": "Nextcloud.php", "python": "nextcloud.py", "rust": "nextcloud.rs"},
    },
    "docker": {
        "php": "Smf\\Sdk\\Providers\\Docker",
        "python": "smf_sdk.providers.docker.Docker",
        "rust": "smf_sdk::providers::docker::Docker",
        "file": {"php": "Docker.php", "python": "docker.py", "rust": "docker.rs"},
    },
    "portainer": {
        "php": "Smf\\Sdk\\Providers\\Portainer",
        "python": "smf_sdk.providers.portainer.Portainer",
        "rust": "smf_sdk::providers::portainer::Portainer",
        "file": {"php": "Portainer.php", "python": "portainer.py", "rust": "portainer.rs"},
    },
    "letsencrypt": {
        "php": "Smf\\Sdk\\Providers\\LetsEncrypt",
        "python": "smf_sdk.providers.letsencrypt.LetsEncrypt",
        "rust": "smf_sdk::providers::letsencrypt::LetsEncrypt",
        "file": {"php": "LetsEncrypt.php", "python": "letsencrypt.py", "rust": "letsencrypt.rs"},
    },
}


def snake_to_camel(name: str) -> str:
    parts = name.split("_")
    return parts[0] + "".join(p[:1].upper() + p[1:] for p in parts[1:])


def path_params(path: str) -> list[str]:
    return re.findall(r"\{([A-Za-z_][A-Za-z0-9_]*)\}", path)


def dump_yaml(data: dict) -> str:
    if yaml is not None:
        return yaml.dump(
            data,
            sort_keys=False,
            allow_unicode=True,
            default_flow_style=False,
            width=120,
        )
    # Minimal YAML emitter for our structure (no anchors).
    return _emit(data, 0)


def _emit(value, indent: int) -> str:
    sp = "  " * indent
    if isinstance(value, dict):
        if not value:
            return "{}\n"
        lines = []
        for key, item in value.items():
            key_s = str(key)
            if isinstance(item, (dict, list)):
                lines.append(f"{sp}{key_s}:")
                nested = _emit(item, indent + 1).rstrip("\n")
                lines.append(nested if nested else f"{sp}  {{}}")
            else:
                lines.append(f"{sp}{key_s}: {_scalar(item)}")
        return "\n".join(lines) + "\n"
    if isinstance(value, list):
        if not value:
            return f"{sp}[]\n"
        lines = []
        for item in value:
            if isinstance(item, (dict, list)):
                lines.append(f"{sp}-")
                nested = _emit(item, indent + 1).rstrip("\n")
                # indent nested under list item
                adj = "\n".join(
                    ("  " + line if line else line) for line in nested.splitlines()
                )
                lines.append(adj)
            else:
                lines.append(f"{sp}- {_scalar(item)}")
        return "\n".join(lines) + "\n"
    return f"{sp}{_scalar(value)}\n"


def _scalar(value) -> str:
    if value is None:
        return "null"
    if isinstance(value, bool):
        return "true" if value else "false"
    if isinstance(value, (int, float)):
        return str(value)
    text = str(value)
    if text == "" or any(c in text for c in ":#{}[],&*!|>%@`'\"\n\\") or text.strip() != text:
        return json.dumps(text, ensure_ascii=False)
    return text


def build(catalog: dict) -> dict:
    paths: dict = {}
    tags = [
        {
            "name": "SDK Core",
            "description": (
                "Shared classes: ProviderRegistry / ConfigLoader, unified response "
                "(success, status_code, data, error, raw). Raw access via request()."
            ),
        }
    ]

    # Core synthetic endpoints for documentation
    paths["/_sdk/core/registry"] = {
        "get": {
            "tags": ["SDK Core"],
            "summary": "ProviderRegistry — load providers from config",
            "operationId": "sdk.core.registry",
            "description": (
                "PHP: `Smf\\Sdk\\Registry\\ProviderRegistry::fromFile()` / `get($id)`.\n"
                "Python: `smf_sdk.ProviderRegistry`.\n"
                "Rust: `smf_sdk::registry::ProviderRegistry`.\n"
                "Config: `config/providers.json` (see providers.example.json)."
            ),
            "responses": {
                "200": {
                    "description": "Registry holds enabled provider clients",
                    "content": {
                        "application/json": {
                            "schema": {"$ref": "#/components/schemas/SdkResponse"}
                        }
                    },
                }
            },
        }
    }
    paths["/_sdk/core/request"] = {
        "post": {
            "tags": ["SDK Core"],
            "summary": "Raw provider.request(method, endpoint, …) — full API access",
            "operationId": "sdk.core.raw_request",
            "description": (
                "Every provider exposes `request($method, $endpoint, $payload, $query, $headers)` "
                "(PHP) / `request(...)` (Python/Rust) for GET/POST/PUT/PATCH/DELETE beyond typed methods."
            ),
            "requestBody": {
                "required": True,
                "content": {
                    "application/json": {
                        "schema": {
                            "type": "object",
                            "required": ["method", "endpoint"],
                            "properties": {
                                "method": {
                                    "type": "string",
                                    "enum": ["GET", "POST", "PUT", "PATCH", "DELETE"],
                                },
                                "endpoint": {"type": "string"},
                                "payload": {"type": "object", "additionalProperties": True},
                                "query": {"type": "object", "additionalProperties": True},
                                "headers": {
                                    "type": "object",
                                    "additionalProperties": {"type": "string"},
                                },
                            },
                        }
                    }
                },
            },
            "responses": {
                "200": {
                    "description": "Unified SDK response",
                    "content": {
                        "application/json": {
                            "schema": {"$ref": "#/components/schemas/SdkResponse"}
                        }
                    },
                }
            },
        }
    }

    for provider, meta in catalog.items():
        label = meta.get("label") or provider
        classes = PROVIDER_CLASS.get(provider, {})
        tags.append(
            {
                "name": provider,
                "description": (
                    f"{label} typed SDK methods.\n"
                    f"- PHP class: `{classes.get('php', '')}`\n"
                    f"- Python class: `{classes.get('python', '')}`\n"
                    f"- Rust type: `{classes.get('rust', '')}`"
                ),
            }
        )
        for op_id, op in (meta.get("operations") or {}).items():
            method = str(op.get("method") or "GET").upper()
            upstream = str(op.get("path") or "/")
            if not upstream.startswith("/"):
                upstream = "/" + upstream
            doc_path = f"/{provider}{upstream}"
            params = []
            for name in path_params(upstream):
                params.append(
                    {
                        "name": name,
                        "in": "path",
                        "required": True,
                        "schema": {"type": "string"},
                    }
                )
            php_name = snake_to_camel(op_id)
            operation = {
                "tags": [provider],
                "summary": op_id.replace("_", " "),
                "operationId": f"{provider}.{op_id}",
                "description": (
                    f"Typed SDK operation `{op_id}`.\n\n"
                    f"| Language | Symbol |\n| --- | --- |\n"
                    f"| PHP | `{classes.get('php', '')}::{php_name}()` |\n"
                    f"| Python | `{classes.get('python', '')}.{op_id}()` |\n"
                    f"| Rust | `{classes.get('rust', '')}::{op_id}()` |\n\n"
                    f"Upstream: `{method} {upstream}`"
                ),
                "x-smf-sdk": {
                    "provider": provider,
                    "operation": op_id,
                    "php_method": php_name,
                    "python_method": op_id,
                    "rust_method": op_id,
                    "php_class": classes.get("php"),
                    "python_class": classes.get("python"),
                    "rust_type": classes.get("rust"),
                    "body": bool(op.get("body")),
                },
                "responses": {
                    "200": {
                        "description": "Unified SDK response envelope",
                        "content": {
                            "application/json": {
                                "schema": {"$ref": "#/components/schemas/SdkResponse"}
                            }
                        },
                    }
                },
            }
            if params:
                operation["parameters"] = params
            if op.get("body") or method in {"POST", "PUT", "PATCH"}:
                operation["requestBody"] = {
                    "required": bool(op.get("body")),
                    "content": {
                        "application/json": {
                            "schema": {"type": "object", "additionalProperties": True}
                        }
                    },
                }
            paths.setdefault(doc_path, {})[method.lower()] = operation

    return {
        "openapi": "3.0.3",
        "info": {
            "title": "SMF Headless SDK — Provider Operations",
            "version": "1.0.0",
            "description": (
                "Generated from `sdk/spec/operations.json`. Documents typed methods and raw "
                "`request()` for PHP, Python and Rust. Paths are **documentation URLs** "
                "`/{provider}{upstream_path}` — call them through the SDK, not as a single HTTP gateway.\n\n"
                "Parity: `python sdk/spec/check_parity.py --strict`.\n"
                "Regenerate: `python sdk/spec/generate_openapi_sdk.py`."
            ),
        },
        "servers": [
            {
                "url": "/",
                "description": "Documentation only — invoke via PHP/Python/Rust SDK classes (not a shared HTTP gateway)",
            }
        ],
        "tags": tags,
        "paths": paths,
        "components": {
            "schemas": {
                "SdkResponse": {
                    "type": "object",
                    "description": "Unified result object in all three SDKs",
                    "required": ["success", "status_code"],
                    "properties": {
                        "success": {"type": "boolean"},
                        "status_code": {"type": "integer"},
                        "data": {},
                        "error": {"type": ["string", "null"]},
                        "raw": {},
                    },
                }
            }
        },
    }


def main() -> int:
    parser = argparse.ArgumentParser()
    parser.add_argument("--check", action="store_true", help="Fail if OUT differs")
    args = parser.parse_args()
    catalog = json.loads(CATALOG.read_text(encoding="utf-8"))
    doc = build(catalog)
    text = (
        "# Generated by sdk/spec/generate_openapi_sdk.py — do not edit by hand.\n"
        + dump_yaml(doc)
    )
    if args.check:
        if not OUT.is_file():
            print(f"missing {OUT}", file=sys.stderr)
            return 1
        current = OUT.read_text(encoding="utf-8")
        if current != text:
            print(f"drift: {OUT} is out of date; run generate_openapi_sdk.py", file=sys.stderr)
            return 1
        print(f"openapi-sdk-v1.yaml up to date ({OUT.stat().st_size} bytes)")
        return 0
    OUT.parent.mkdir(parents=True, exist_ok=True)
    OUT.write_text(text, encoding="utf-8")
    ops = sum(len(v.get("operations") or {}) for v in catalog.values())
    print(f"Wrote {OUT} ({len(catalog)} providers, {ops} operations)")
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
