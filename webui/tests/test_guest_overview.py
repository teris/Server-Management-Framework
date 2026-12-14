"""Guest overview polling contracts: JSON fields, cache, auth and translations."""

from __future__ import annotations

import json
import subprocess
import unittest
import xml.etree.ElementTree as ET

from test_management_details import detail_fixture
from workspace_fixture import PHP, ROOT, Browser, Harness, hidden


class GuestOverviewTests(unittest.TestCase):
    def test_overview_markup_and_guest_api_fields(self):
        with Harness() as app:
            detail_fixture(app)
            client = Browser(app.base)
            client.login("viewer")
            status, page = client.request(
                "route=proxmox&view=detail&node=node-a&kind=qemu&id=9010&tab=overview"
            )
            self.assertEqual(status, 200)
            self.assertIn("data-guest-overview", page)
            self.assertIn("view=guest-api", page)
            self.assertIn("/ui/guest-overview.js", page)
            for card in ["primary", "disk", "network", "uptime"]:
                self.assertIn(f'data-guest-card="{card}"', page)
            self.assertIn("guest-live-primary", page)
            self.assertIn('data-guest-progress="cpu"', page)
            self.assertIn('data-guest-progress="mem"', page)
            for key in [
                "status",
                "cpu",
                "mem",
                "maxmem",
                "disk",
                "maxdisk",
                "netin",
                "netout",
                "uptime",
            ]:
                self.assertIn(f'data-guest-metric="{key}"', page)
            self.assertIn("Zeitreihen", page)
            self.assertIn("MetricStore", page)
            self.assertNotRegex(page, r">pve_guest_[a-z_]+<")

            before = len(app.fixture.requests)
            code, body = client.request(
                "route=proxmox&view=guest-api&node=node-a&kind=qemu&id=9010"
            )
            self.assertEqual(code, 200)
            payload = json.loads(body)
            self.assertTrue(payload["success"])
            self.assertEqual(payload["data"]["history"], {"available": False})
            self.assertIsInstance(payload["data"]["fetched_at"], str)
            self.assertIn("status", payload["data"]["fields"])
            self.assertEqual(payload["data"]["fields"]["status"]["value"], "running")
            self.assertEqual(payload["data"]["fields"]["cpu"]["value"], 0.125)
            self.assertIn("text", payload["data"]["fields"]["cpu"])
            self.assertIn("label", payload["data"]["fields"]["mem"])
            self.assertNotIn("fixture-private", body)
            status_paths = [
                item["path"]
                for item in app.fixture.requests[before:]
                if item["path"].endswith("/qemu/9010/status/current")
            ]
            self.assertEqual(len(status_paths), 1)
            config_paths = [
                item["path"]
                for item in app.fixture.requests[before:]
                if item["path"].endswith("/qemu/9010/config")
            ]
            self.assertEqual(config_paths, [])
            self.assertEqual(app.writes(), [])

    def test_guest_api_guards_roles_methods_and_targets(self):
        with Harness(read_only=True) as app:
            detail_fixture(app)
            anon = Browser(app.base)
            self.assertEqual(
                anon.request(
                    "route=proxmox&view=guest-api&node=node-a&kind=qemu&id=9010"
                )[0],
                401,
            )
            client = Browser(app.base)
            client.login("viewer")
            ok, body = client.request(
                "route=proxmox&view=guest-api&node=node-a&kind=lxc&id=9011"
            )
            self.assertEqual(ok, 200)
            self.assertTrue(json.loads(body)["success"])
            _, profile = client.request("route=profile")
            self.assertEqual(
                client.request(
                    "route=proxmox&view=guest-api&node=node-a&kind=qemu&id=9010",
                    {"csrf": hidden(profile, "csrf")},
                )[0],
                405,
            )
            self.assertEqual(
                client.request(
                    "route=proxmox&view=guest-api&node=node-a&kind=qemu&id=9010",
                    {"csrf": "unused"},
                )[0],
                403,
            )
            bad, err = client.request(
                "route=proxmox&view=guest-api&node=missing&kind=qemu&id=9010"
            )
            self.assertEqual(bad, 400)
            self.assertFalse(json.loads(err)["success"])
            bad_kind, _ = client.request(
                "route=proxmox&view=guest-api&node=node-a&kind=storage&id=9010"
            )
            self.assertEqual(bad_kind, 400)
            self.assertEqual(app.writes(), [])

    def test_second_poll_refreshes_status_without_clearing_inventory_cache(self):
        with Harness() as app:
            detail_fixture(app)
            client = Browser(app.base)
            client.login("viewer")
            client.request(
                "route=proxmox&view=detail&node=node-a&kind=qemu&id=9010&tab=overview"
            )
            app.fixture.responses["/pve/nodes/node-a/qemu/9010/status/current"] = {
                "status": "running",
                "cpu": 0.5,
                "mem": 1024**3,
                "maxmem": 2 * 1024**3,
                "disk": 1024**3,
                "maxdisk": 8 * 1024**3,
                "netin": 10,
                "netout": 20,
                "uptime": 120,
            }
            cluster_before = sum(
                1
                for item in app.fixture.requests
                if item["path"].endswith("/cluster/resources")
            )
            first = json.loads(
                client.request(
                    "route=proxmox&view=guest-api&node=node-a&kind=qemu&id=9010"
                )[1]
            )
            second = json.loads(
                client.request(
                    "route=proxmox&view=guest-api&node=node-a&kind=qemu&id=9010"
                )[1]
            )
            self.assertEqual(first["data"]["fields"]["cpu"]["value"], 0.5)
            self.assertEqual(second["data"]["fields"]["cpu"]["value"], 0.5)
            status_hits = sum(
                1
                for item in app.fixture.requests
                if item["path"].endswith("/qemu/9010/status/current")
            )
            self.assertGreaterEqual(status_hits, 3)
            cluster_after = sum(
                1
                for item in app.fixture.requests
                if item["path"].endswith("/cluster/resources")
            )
            self.assertEqual(cluster_before, cluster_after)
            self.assertEqual(app.writes(), [])

    def test_english_labels_and_php_contract(self):
        with Harness() as app:
            detail_fixture(app)
            client = Browser(app.base)
            client.login()
            _, profile = client.request("route=profile")
            client.request(
                "route=language",
                {
                    "csrf": hidden(profile, "csrf"),
                    "action": "language",
                    "language": "en",
                },
            )
            code, body = client.request(
                "route=proxmox&view=guest-api&node=node-a&kind=qemu&id=9010"
            )
            self.assertEqual(code, 200)
            label = json.loads(body)["data"]["fields"]["cpu"]["label"]
            self.assertNotEqual(label, "pve_detail_live_cpu")
            self.assertTrue(label)
            _, page = client.request(
                "route=proxmox&view=detail&node=node-a&kind=qemu&id=9010&tab=overview"
            )
            self.assertIn("Live overview for this guest", page)
            self.assertIn("MetricStore does not currently store", page)

        result = subprocess.run(
            [PHP, "webui/tests/guest_overview_contract.php"],
            cwd=ROOT,
            capture_output=True,
            text=True,
            encoding="utf-8",
        )
        self.assertEqual(result.returncode, 0, result.stdout + result.stderr)
        dictionaries = [
            ET.parse(ROOT / f"webui/src/Modules/proxmox/lang/{lang}.xml").getroot()
            for lang in ["de", "en"]
        ]
        sets = [
            {
                node.tag
                for node in dictionary
                if node.tag.startswith("pve_guest_") and (node.text or "").strip()
            }
            for dictionary in dictionaries
        ]
        self.assertEqual(sets[0], sets[1])
        self.assertGreaterEqual(len(sets[0]), 20)


if __name__ == "__main__":
    unittest.main()
