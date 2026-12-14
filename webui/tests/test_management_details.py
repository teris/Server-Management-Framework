"""Guest detail HTML contracts using only the public SDK and fixture APIs."""

import re
import subprocess
import unittest
import urllib.parse
import xml.etree.ElementTree as ET

from test_management import pve_fixture
from workspace_fixture import PHP, ROOT, Browser, FixtureHandler, Harness, hidden


class DetailHandler(FixtureHandler):
    def answer(self):
        path = urllib.parse.urlsplit(self.path).path
        if self.command == "GET" and path in getattr(self.server, "denied", []):
            self.server.requests.append({"method": "GET", "path": path, "body": ""})
            self.send_error(403, "fixture-private-error-must-not-leak")
            return
        super().answer()

    do_GET = answer


def detail_fixture(app):
    pve_fixture(app)
    responses = app.fixture.responses
    base = "/pve/nodes/node-a/"
    responses[base + "qemu/9010/config"].update(
        sockets=2,
        cores=4,
        balloon=1024,
        ide0="local:cloudinit,media=cdrom",
        ide2="local:iso/debian.iso,media=cdrom",
        sata0="local-lvm:vm-9010-disk-1,size=32G",
        virtio0="local-lvm:vm-9010-disk-2,size=64G",
        efidisk0="local-lvm:vm-9010-disk-3,efitype=4m,pre-enrolled-keys=1",
        tpmstate0="local-lvm:vm-9010-disk-4,version=v2.0",
        agent="enabled=1,fstrim_cloned_disks=1",
        bios="ovmf",
        machine="q35",
        boot="order=scsi0;ide2;net0",
        ciuser="cloud-admin",
        ipconfig0="ip=192.0.2.10/24,gw=192.0.2.1",
        onboot=1,
        protection=1,
        startup="order=20,up=30,down=60",
        description='<script>alert("fixture-xss")</script>',
        sshkeys="fixture-private-ssh-must-not-leak",
        private_key="fixture-private-key-must-not-leak",
        args="fixture-private-args-must-not-leak",
        cicustom="fixture-private-cloud-must-not-leak",
        future_api_option="raw-preserved-fixture",
    )
    responses[base + "lxc/9011/config"].update(
        unprivileged=1,
        features="nesting=1,keyctl=1,fuse=1",
        mp0="local-lvm:vm-9011-disk-1,mp=/srv/data,size=24G,backup=1",
        mp10="/mnt/shared,mp=/srv/shared,ro=1",
        net0="name=eth0,bridge=vmbr1,tag=77,ip=192.0.2.11/24,gw=192.0.2.1",
        ostype="debian",
        arch="amd64",
        swap=512,
        protection=1,
        onboot=0,
        startup="order=10,up=15,down=45",
    )
    for kind, vmid, state in [("qemu", 9010, "running"), ("lxc", 9011, "stopped")]:
        responses[f"{base}{kind}/{vmid}/status/current"] = {
            "status": state,
            "cpu": 0.125,
            "cpus": 8,
            "mem": 1024**3,
            "maxmem": 2 * 1024**3,
            "disk": 3 * 1024**3,
            "maxdisk": 16 * 1024**3,
            "diskread": 4 * 1024**2,
            "diskwrite": 2 * 1024**2,
            "netin": 1024**2,
            "netout": 2 * 1024**2,
            "uptime": 90061,
        }


class ManagementDetailsTests(unittest.TestCase):
    def test_grouped_qemu_and_lxc_html_both_tabs_and_cache(self):
        with Harness() as app:
            detail_fixture(app)
            client = Browser(app.base)
            client.login("viewer")
            for kind, vmid, required in [
                (
                    "qemu",
                    9010,
                    [
                        "sockets",
                        "cores",
                        "cpu",
                        "memory",
                        "balloon",
                        "scsi0",
                        "ide0",
                        "ide2",
                        "sata0",
                        "virtio0",
                        "efidisk0",
                        "tpmstate0",
                        "agent",
                        "bios",
                        "machine",
                        "boot",
                        "ciuser",
                        "ipconfig0",
                        "net0",
                        "onboot",
                        "startup",
                        "protection",
                    ],
                ),
                (
                    "lxc",
                    9011,
                    [
                        "unprivileged",
                        "features",
                        "rootfs",
                        "mp0",
                        "mp10",
                        "net0",
                        "ostype",
                        "arch",
                        "swap",
                        "protection",
                        "onboot",
                        "startup",
                    ],
                ),
            ]:
                for tab in ["overview", "resources"]:
                    status, page = client.request(
                        f"route=proxmox&view=detail&node=node-a&kind={kind}&id={vmid}&tab={tab}"
                    )
                    self.assertEqual(status, 200)
                    for group in [
                        "identity",
                        "compute",
                        "disks",
                        "network",
                        "features",
                        "options",
                    ]:
                        self.assertIn(f'data-pve-group="{group}"', page)
                    for key in required:
                        self.assertIn(f'data-pve-key="{key}"', page)
                    for key in [
                        "cpu",
                        "mem",
                        "maxmem",
                        "disk",
                        "maxdisk",
                        "diskread",
                        "diskwrite",
                        "netin",
                        "netout",
                        "uptime",
                    ]:
                        self.assertIn(f'data-pve-live="{key}"', page)
                    self.assertIn("12,5%", page)
                    self.assertIn("1 T 1 Std 1 Min 1 Sek", page)
                    self.assertIn("1,0 GiB", page)
                    self.assertNotIn("pve_detail_", page)
                    self.assertNotIn("data-management-modal", page)
                    if kind == "qemu":
                        self.assertIn("raw-preserved-fixture", page)
                        self.assertRegex(
                            page,
                            r'data-pve-key="description"[^>]*>.*?<dd>alert\(&quot;fixture-xss&quot;\)</dd>',
                        )
                        self.assertNotIn('<script>alert("fixture-xss")</script>', page)
                        # Raw JSON may keep escaped markup; the identity field must not.
                        identity = page.split('data-pve-group="identity"', 1)[1].split(
                            "data-pve-group=", 1
                        )[0]
                        self.assertNotIn("&lt;script&gt;", identity)
                        self.assertNotIn("<script>", identity)
                        self.assertIn("Vertraulich – ausgeblendet", page)
                        for secret in [
                            "never-show-secret",
                            "another-secret",
                            "fixture-private-",
                        ]:
                            self.assertNotIn(secret, page)
            paths = [r["path"] for r in app.fixture.requests]
            for kind, vmid in [("qemu", 9010), ("lxc", 9011)]:
                for endpoint in ["config", "status/current"]:
                    self.assertEqual(
                        paths.count(f"/pve/nodes/node-a/{kind}/{vmid}/{endpoint}"), 1
                    )
            self.assertEqual(app.writes(), [])

    def test_independent_permission_failures_never_become_zero_or_stopped(self):
        for endpoint in ["config", "status/current"]:
            with Harness(handler=DetailHandler) as app:
                detail_fixture(app)
                app.fixture.denied = ["/pve/nodes/node-a/qemu/9010/" + endpoint]
                client = Browser(app.base)
                client.login("viewer")
                status, page = client.request(
                    "route=proxmox&view=detail&node=node-a&kind=qemu&id=9010"
                )
                self.assertEqual(status, 200)
                self.assertIn("VM.Audit", page)
                self.assertNotIn("fixture-private-", page)
                if endpoint == "config":
                    self.assertIn("12,5%", page)
                    self.assertNotIn('data-pve-key="memory"', page)
                else:
                    self.assertIn('data-pve-key="memory"', page)
                    self.assertRegex(
                        page,
                        r'data-pve-live="status"[^>]*>.*?<dd[^>]*>Unbekannt / nicht geliefert</dd>',
                    )
                    self.assertNotIn("12,5%", page)
                self.assertEqual(app.writes(), [])

    def test_missing_and_zero_metrics_english_readonly_and_post_guard(self):
        with Harness(read_only=True) as app:
            detail_fixture(app)
            app.fixture.responses["/pve/nodes/node-a/qemu/9010/status/current"] = {
                "status": "paused",
                "cpu": 0,
                "mem": 0,
                "maxmem": -1,
                "uptime": 0,
            }
            client = Browser(app.base)
            client.login()
            _, page = client.request("route=profile")
            client.request(
                "route=language",
                {"csrf": hidden(page, "csrf"), "action": "language", "language": "en"},
            )
            route = (
                "route=proxmox&view=detail&node=node-a&kind=qemu&id=9010&tab=resources"
            )
            status, page = client.request(route)
            self.assertEqual(status, 200)
            self.assertIn("CPU &amp; memory · configured", page)
            self.assertIn("Paused", page)
            self.assertIn("0.0%", page)
            self.assertIn("0 d 0 h 0 m 0 s", page)
            self.assertIn("Sensitive – hidden", page)
            for key, expected in [
                ("mem", "0 B"),
                ("maxmem", "Unknown / not supplied"),
                ("maxdisk", "Unknown / not supplied"),
                ("netin", "Unknown / not supplied"),
            ]:
                self.assertRegex(
                    page,
                    f'data-pve-live="{key}"[^>]*>.*?<dd>{re.escape(expected)}</dd>',
                )
            self.assertNotIn("pve_detail_", page)
            self.assertEqual(
                client.request(route, {"csrf": hidden(page, "csrf")})[0], 405
            )
            self.assertEqual(client.request(route, {"csrf": "invalid"})[0], 403)
            self.assertEqual(app.writes(), [])

    def test_projection_contract_and_translation_parity(self):
        result = subprocess.run(
            [PHP, "webui/tests/management_details_contract.php"],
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
                if node.tag.startswith("pve_detail_") and node.text
            }
            for dictionary in dictionaries
        ]
        self.assertEqual(sets[0], sets[1])
