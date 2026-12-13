import hashlib
import json
import subprocess
import time
import unittest

from test_management import pve_fixture
from workspace_fixture import PHP, ROOT, Browser, Harness, hidden


def seed_catalogue(app):
    cache = app.directory / "state/community-cache"
    cache.mkdir(parents=True, exist_ok=True)
    script = {
        "slug": "fixture",
        "name": "Fixture installer",
        "type": "lxc",
        "description": "Fixture only",
        "categories": ["test"],
        "is_dev": False,
    }
    source = "#!/bin/bash\nsource build.func\n"
    url = "https://raw.githubusercontent.com/community-scripts/ProxmoxVE/main/ct/fixture.sh"
    entries = {
        "catalogue-v1": {
            "categories": [{"id": "test", "name": "Test"}],
            "scripts": [script],
        },
        "script-v1:fixture": {
            "slug": "fixture",
            "execute_in": ["pve"],
            "install_methods": [
                {"type": "default", "resources": {"cpu": 2, "ram": 2048, "hdd": 8}}
            ],
        },
        "source:" + url: {
            "url": url,
            "sha256": hashlib.sha256(source.encode()).hexdigest(),
            "code": source,
        },
    }
    for key, data in entries.items():
        (cache / (hashlib.sha256(key.encode()).hexdigest() + ".json")).write_text(
            json.dumps({"fetched_at": int(time.time()), "data": data})
        )


class CommunityTests(unittest.TestCase):
    def test_parser_variables_and_url_contract(self):
        subprocess.run(
            [PHP, "webui/tests/community_contract.php"],
            cwd=ROOT,
            check=True,
            capture_output=True,
        )
        subprocess.run(
            [PHP, "webui/tests/host_jobs_contract.php"],
            cwd=ROOT,
            check=True,
            capture_output=True,
        )

    def test_http_catalogue_prepare_secrets_roles_and_csrf(self):
        with Harness() as app:
            pve_fixture(app)
            seed_catalogue(app)
            client = Browser(app.base)
            _, page = client.login()
            csrf = hidden(page, "csrf")
            route = "route=proxmox&view=community-api"

            def api(action, **data):
                status, body = client.request(
                    route,
                    {"csrf": csrf, "payload": json.dumps({"action": action, **data})},
                )
                return status, json.loads(body)

            status, body = api("catalogue")
            self.assertEqual(status, 200)
            self.assertEqual(body["data"]["data"]["scripts"][0]["slug"], "fixture")
            _, body = api("detail", slug="fixture", node="node-a")
            definition = body["data"]["parameters"]
            parameters = {k: str(v["default"]) for k, v in definition["fields"].items()}
            parameters["password"] = "never-persist-community-secret"
            status, preview = api(
                "prepare",
                slug="fixture",
                node="node-a",
                mode="advanced",
                parameters=parameters,
            )
            self.assertEqual(status, 200)
            self.assertTrue(preview["success"])
            self.assertNotIn("never-persist-community-secret", json.dumps(preview))
            token = preview["data"]["token"]
            status, denied = api(
                "start",
                slug="fixture",
                node="node-a",
                mode="advanced",
                parameters=parameters,
                token=token,
                connection={},
            )
            self.assertEqual(status, 400)
            self.assertFalse(denied["success"])
            self.assertEqual(api("status", id="a" * 32)[0], 404)
            self.assertEqual(
                api(
                    "start",
                    slug="fixture",
                    node="invalid",
                    mode="standard",
                    parameters={},
                )[0],
                400,
            )
            status, body = client.request(
                route, {"csrf": "bad", "payload": '{"action":"catalogue"}'}
            )
            self.assertEqual(status, 403)
            self.assertFalse(json.loads(body)["success"])
            viewer = Browser(app.base)
            _, page = viewer.login("viewer")
            status, body = viewer.request(
                route,
                {
                    "csrf": hidden(page, "csrf"),
                    "payload": json.dumps(
                        {
                            "action": "prepare",
                            "slug": "fixture",
                            "node": "node-a",
                            "parameters": {},
                        }
                    ),
                },
            )
            self.assertEqual(status, 403)
            self.assertFalse(json.loads(body)["success"])
            _, page = client.request("route=proxmox&view=community")
            self.assertIn("/ui/community.js", page)
            self.assertIn('name="private_key"', page)
            self.assertEqual(app.writes(), [])
