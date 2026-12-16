import json
import subprocess
import unittest
import urllib.parse

from test_management import pve_fixture
from workspace_fixture import PHP, ROOT, Browser, Harness, hidden


class ShellDashboardTests(unittest.TestCase):
    def test_route_contract(self):
        subprocess.run(
            [PHP, "webui/tests/shell_contract.php"],
            cwd=ROOT,
            check=True,
            capture_output=True,
        )

    def test_recent_navigation_is_translated_authorized_and_local(self):
        with Harness() as app:
            pve_fixture(app)
            client = Browser(app.base)
            client.login()
            route = (
                "route=proxmox&view=detail&node=node-a&kind=qemu&id=9010&tab=resources"
            )
            status, page = client.request(route)
            self.assertEqual(status, 200)
            self.assertIn('aria-label="Navigationspfad"', page)
            self.assertIn("VM 9010", page)
            self.assertRegex(page, r"\b4\.\d+\.\d+\b")
            recent = [
                "?" + route,
                "?route=nextcloud",
                "?route=proxmox&view=manage&operation=stop",
                "?route=profile&token=never-persist",
                "https://evil.test/?route=users",
            ]
            before = len(app.fixture.requests)
            query = urllib.parse.urlencode(
                {"route": "navigation", "q": "", "recent": json.dumps(recent)}
            )
            status, data = client.request(query)
            self.assertEqual(status, 200)
            items = [row for row in json.loads(data)["data"] if row.get("recent")]
            self.assertEqual(len(items), 1)
            self.assertIn("9010", items[0]["title"])
            self.assertNotIn("never-persist", data)
            self.assertEqual(
                len(app.fixture.requests), before, "navigation must not fetch providers"
            )
            client.request(
                "route=language",
                {"csrf": hidden(page, "csrf"), "action": "language", "language": "en"},
            )
            items = json.loads(client.request(query)[1])["data"]
            self.assertEqual(
                next(row["group"] for row in items if row.get("recent")),
                "Recently visited",
            )
            app.config["providers"]["proxmox"]["enabled"] = False
            app.config_path.write_text(json.dumps(app.config))
            items = json.loads(client.request(query)[1])["data"]
            self.assertFalse(any(row.get("recent") for row in items))
            self.assertEqual(app.writes(), [])

    def test_metric_alert_links_and_ui_security_remain_intact(self):
        with Harness() as app:
            client = Browser(app.base)
            _, page = client.login()
            client.request("route=inventory&provider=proxmox")
            client.request(
                "route=ui-state",
                {
                    "csrf": hidden(page, "csrf"),
                    "action": "preferences",
                    "preferences": json.dumps({"cpu_alert": 1}),
                },
            )
            status, data = client.request("route=metrics&timeframe=15m")
            self.assertEqual(status, 200)
            alerts = json.loads(data)["data"]["alerts"]
            self.assertTrue(any(row["url"] == "?route=proxmox" for row in alerts))
            self.assertEqual(
                client.request(
                    "route=ui-state",
                    {"csrf": "bad", "action": "preferences", "preferences": "{}"},
                )[0],
                403,
            )
            self.assertEqual(client.request("route=navigation&recent=not-json")[0], 400)
            self.assertEqual(app.writes(), [])
