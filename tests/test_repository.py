"""Check real CI inputs so removed legacy test runners cannot return unnoticed."""

import json
import shlex
import unittest
from html.parser import HTMLParser
from pathlib import Path
from urllib.parse import unquote, urlsplit

import yaml

ROOT = Path(__file__).resolve().parents[1]


def missing_workflow_inputs(root, workflow):
    missing = set()
    for job in workflow["jobs"].values():
        for step in job["steps"]:
            for line in step.get("run", "").splitlines():
                for token in shlex.split(line):
                    path = token.removeprefix("--working-dir=")
                    path = path.removesuffix("[dev]")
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
