"""Check real CI inputs so removed legacy test runners cannot return unnoticed."""

import hashlib
import json
import re
import shlex
import unittest
from html.parser import HTMLParser
from pathlib import Path
from urllib.parse import unquote, urlsplit
from xml.etree import ElementTree

import jsonschema
import yaml

ROOT = Path(__file__).resolve().parents[1]


def missing_workflow_inputs(root, workflow):
    missing = set()
    for job in workflow["jobs"].values():
        for step in job["steps"]:
            for line in step.get("run", "").splitlines():
                for token in shlex.split(line):
                    path = token.removeprefix("--working-dir=")
                    path = re.sub(r"\[[a-zA-Z0-9_,.-]+\]$", "", path)
                    path = path.removeprefix("./")
                    if "$" in path or "*" in path:
                        continue
                    local = (
                        path.startswith(("sdk/", "webui/", "tests/", "bin/"))
                        or path == "tests"
                    )
                    if local and not (root / path).exists():
                        missing.add(path)
    return missing


class Links(HTMLParser):
    def __init__(self):
        super().__init__()
        self.links = []
        self.ids = set()

    def handle_starttag(self, tag, attrs):
        attributes = dict(attrs)
        if "id" in attributes:
            self.ids.add(attributes["id"])
        if tag in {"a", "link"} and "href" in attributes:
            self.links.append(attributes["href"])


class RepositoryTests(unittest.TestCase):
    def test_management_dictionary_and_host_schema_are_synchronized(self):
        dictionary = json.loads(
            (ROOT / "webui/src/Modules/ispconfig/fields.json").read_text(
                encoding="utf-8"
            )
        )
        self.assertTrue(
            {
                "clients",
                "websites",
                "ftp",
                "ssh",
                "databases",
                "database_users",
                "mail_domains",
                "mailboxes",
                "forwards",
                "zones",
                "dns_records",
            }.issubset(dictionary["entities"])
        )
        self.assertTrue(
            dictionary["entities"]["database_users"]["database_password"]["secret"]
        )
        self.assertFalse(
            dictionary["entities"]["clients"]["limit_web_domain"]["readonly"]
        )
        for language in ("de", "en"):
            strings = {
                e.tag
                for e in ElementTree.parse(
                    ROOT / f"webui/src/Modules/ispconfig/lang/{language}.xml"
                ).getroot()
            }
            for fields in dictionary["entities"].values():
                for field in fields.values():
                    for kind in ("label", "help"):
                        self.assertIn(field[kind], strings)
                    for option in field.get("options", {}).values():
                        if not option.startswith("@"):
                            self.assertIn(option, strings)
        schema = json.loads((ROOT / "sdk/spec/host-execution.schema.json").read_text())
        jsonschema.Draft202012Validator.check_schema(schema)
        jsonschema.validate(
            {"action": "probe", "options": {"host": "127.0.0.1", "port": 22}}, schema
        )
        self.assertTrue(
            list(
                jsonschema.Draft202012Validator(schema).iter_errors(
                    {"action": "start", "options": {}}
                )
            )
        )
        workflow = {
            "jobs": {
                "sdk": {
                    "steps": [
                        {"run": "python -m pip install -e './sdk/python[dev,ssh]'"}
                    ]
                }
            }
        }
        self.assertEqual(missing_workflow_inputs(ROOT, workflow), set())

    def test_vendored_dashboard_assets_match_integrity_manifest(self):
        directory = ROOT / "webui/public/vendor"
        manifest = json.loads((directory / "manifest.json").read_text())
        self.assertIn("chart.min.js", manifest)
        self.assertIn("gridstack.min.js", manifest)
        for name, metadata in manifest.items():
            self.assertEqual(
                hashlib.sha256((directory / name).read_bytes()).hexdigest(),
                metadata["sha256"],
            )
            self.assertEqual(metadata["license"], "MIT")

    def test_endpoint_schema_supports_environment_reference(self):
        schema = json.loads((ROOT / "sdk/spec/providers.schema.json").read_text())
        config = {
            "providers": {
                "docker": {"enabled": True, "endpoint": "${SMF_DOCKER_ENDPOINT}"}
            }
        }
        jsonschema.Draft202012Validator(schema).validate(config)
        for invalid in (
            "${INVALID-NAME}",
            "https://user:pass@example.test",
            "file:///etc/passwd",
        ):
            config["providers"]["docker"]["endpoint"] = invalid
            self.assertTrue(
                list(jsonschema.Draft202012Validator(schema).iter_errors(config))
            )

    def test_local_user_schema_accepts_legacy_and_profile_records(self):
        schema = json.loads((ROOT / "config/webui-users.schema.json").read_text())
        validator = jsonschema.Draft202012Validator(
            schema, format_checker=jsonschema.FormatChecker()
        )
        validator.check_schema(schema)
        record = {"role": "admin", "password_hash": "$2y$12$" + "a" * 53}
        validator.validate({"admin": record})
        validator.validate(
            {
                "admin": record
                | {
                    "enabled": True,
                    "session_version": "a" * 32,
                    "display_name": "Test",
                    "email": "test@example.test",
                    "timezone": "Europe/Berlin",
                }
            }
        )
        for invalid in ({"role": "root"}, {"enabled": "true"}, {"email": "invalid"}):
            self.assertTrue(list(validator.iter_errors({"admin": record | invalid})))

    def test_xml_language_pairs_have_matching_nonempty_keys(self):
        language_directories = [ROOT / "webui/lang"] + list(
            (ROOT / "webui/src/Modules").glob("*/lang")
        )
        for directory in language_directories:
            pairs = []
            for language in ("de", "en"):
                path = directory / (language + ".xml")
                document = ElementTree.parse(path).getroot()
                values = {node.tag: (node.text or "").strip() for node in document}
                self.assertEqual(len(values), len(document), path)
                self.assertTrue(all(values.values()), path)
                pairs.append(set(values))
            self.assertEqual(pairs[0], pairs[1], directory)

    def test_database_schema_matches_all_sql_dialects(self):
        schema = json.loads((ROOT / "database/schema.json").read_text(encoding="utf-8"))
        for dialect in ("sqlite", "mysql", "postgresql"):
            source = (ROOT / "database" / ("framework-" + dialect + ".sql")).read_text(
                encoding="utf-8"
            )
            for table, definition in schema["tables"].items():
                match = re.search(
                    r"CREATE TABLE IF NOT EXISTS "
                    + re.escape(table)
                    + r"\s*\((.*?)\)\s*(?:ENGINE.*?)?;",
                    source,
                    re.DOTALL,
                )
                self.assertIsNotNone(match, (dialect, table))
                columns = set(
                    re.findall(
                        r"^\s*(\w+)\s+(?:VARCHAR|TEXT|INTEGER|BIGINT|DOUBLE)",
                        match[1],
                        re.MULTILINE,
                    )
                )
                self.assertEqual(columns, set(definition["columns"]), (dialect, table))

    def test_workflow_inputs_exist(self):
        workflows = list((ROOT / ".github/workflows").glob("*.yml"))
        self.assertTrue(workflows, "No CI workflows found")
        for path in workflows:
            workflow = yaml.load(
                path.read_text(encoding="utf-8"), Loader=yaml.BaseLoader
            )
            self.assertEqual(missing_workflow_inputs(ROOT, workflow), set(), path.name)

    def test_removed_legacy_runners_are_reported(self):
        paths = {
            "tests/run_all.py",
            "tests/test_database_engines.py",
            "tests/test_browser_stability.py",
            "bin/build-release.py",
        }
        # A missing non-test entry point must be caught as well.
        workflow = {
            "jobs": {
                "regression": {
                    "steps": [{"run": "\n".join(f"python3 {p}" for p in paths)}]
                }
            }
        }
        missing = missing_workflow_inputs(ROOT, workflow)
        self.assertEqual(missing, paths)

    def test_provider_modules_match_configuration(self):
        config = json.loads(
            (ROOT / "config/providers.example.json").read_text(encoding="utf-8")
        )
        catalog = json.loads(
            (ROOT / "sdk/spec/operations.json").read_text(encoding="utf-8")
        )
        manifests = []
        for path in (ROOT / "webui/src/Modules").glob("*/module.json"):
            manifest = json.loads(path.read_text(encoding="utf-8"))
            manifests.append(manifest)
            for name in ("routes.php", "controller.php", "view.php"):
                self.assertTrue((path.parent / name).is_file(), path.parent / name)
        providers = [m["provider"] for m in manifests if "provider" in m]
        self.assertCountEqual(providers, config["providers"])
        self.assertEqual(set(providers), set(catalog))
        self.assertTrue(
            all(p["enabled"] is False for p in config["providers"].values())
        )

    def test_analytics_catalog_schema_and_bilingual_widgets(self):
        import xml.etree.ElementTree as ET

        schema = json.loads((ROOT / "config/analytics.systems.schema.json").read_text())
        catalog = json.loads(
            (ROOT / "config/analytics.systems.example.json").read_text()
        )
        jsonschema.Draft202012Validator(schema).validate(catalog)
        for system in catalog["systems"].values():
            source = system["source_defaults"]
            self.assertEqual(len(source["widgets"]), 10)
            for language in ("de", "en"):
                keys = {
                    item.tag
                    for item in ET.parse(
                        ROOT / f"webui/src/Modules/opensearch/lang/{language}.xml"
                    ).getroot()
                }
                for widget in source["widgets"].values():
                    self.assertIn(widget["dataset"], source["datasets"])
                    self.assertIn(widget["title_key"], keys)
            self.assertEqual(
                source["datasets"]["products"]["preferred_alias"], "sw_product"
            )

    def test_bilingual_html_links(self):
        pages = list((ROOT / "docs").glob("*/*.html"))
        self.assertTrue(any(p.parent.name == "de" for p in pages))
        self.assertTrue(any(p.parent.name == "en" for p in pages))
        for page in pages:
            parsed = Links()
            parsed.feed(page.read_text(encoding="utf-8"))
            for link in parsed.links:
                url = urlsplit(link)
                if url.scheme or url.netloc:
                    continue
                target = page.parent / unquote(url.path) if url.path else page
                self.assertTrue(target.is_file(), f"{page.name}: {link}")
                if url.fragment:
                    document = Links()
                    document.feed(target.read_text(encoding="utf-8"))
                    self.assertIn(unquote(url.fragment), document.ids, link)


if __name__ == "__main__":
    unittest.main()
