"""Exercise the real front controller, reviews and SDK payloads against fixtures."""

import re
import unittest
import urllib.parse
from html.parser import HTMLParser

from ispconfig_fixture import IspconfigHarness
from workspace_fixture import Browser, Harness, hidden


class Form(HTMLParser):
    def __init__(self, page):
        super().__init__(convert_charrefs=True)
        self.values = {}
        self.active = False
        self.select = None
        self.textarea = None
        self.feed(page)

    def handle_starttag(self, tag, attrs):
        a = dict(attrs)
        if tag == "form":
            self.active = a.get("method") == "post" and "revision" not in self.values
        if not self.active:
            return
        name = a.get("name")
        if tag == "input" and name and a.get("type") != "submit":
            if a.get("type") not in ("checkbox", "radio") or "checked" in a:
                self.values[name] = a.get("value", "")
        if tag == "select" and name:
            self.select = name
        if tag == "option" and self.select:
            if self.select not in self.values or "selected" in a:
                self.values[self.select] = a.get("value", "")
        if tag == "textarea" and name:
            self.textarea = name
            self.values[name] = ""

    def handle_endtag(self, tag):
        if tag == "form":
            self.active = False
        if tag == "select":
            self.select = None
        if tag == "textarea":
            self.textarea = None

    def handle_data(self, data):
        if self.active and self.textarea:
            self.values[self.textarea] += data


def reviewed(client, route, changes):
    status, page = client.request(route)
    assert status == 200, (route, status)
    form = Form(page).values
    form.update(changes)
    form.update(action="review", csrf=hidden(page, "csrf"))
    status, review = client.request(route, form)
    assert status == 200 and 'name="draft_token"' in review, (
        route,
        status,
        re.findall(r'role="alert"[^>]*>(.*?)</p>', review),
    )
    return review


def commit(client, route, review):
    return client.request(
        route,
        {
            "action": "commit",
            "csrf": hidden(review, "csrf"),
            "draft_token": hidden(review, "draft_token"),
            "confirm": "1",
        },
    )


def pve_fixture(app):
    app.fixture.responses = {
        "/pve/nodes/node-a/capabilities/qemu/cpu": [{"name": "host"}],
        "/pve/nodes/node-a/network": [
            {"iface": "vmbr0", "type": "bridge", "cidr": "192.0.2.1/24"},
            {"iface": "vmbr1", "type": "OVSBridge", "bridge_vlan_aware": 1},
            {"iface": "eno1", "type": "eth"},
            {"iface": "eno1.20", "type": "vlan", "vlan-id": 20},
        ],
        "/pve/nodes/node-a/storage": [
            {"storage": "local-lvm", "active": 1, "content": "images,rootdir"},
            {"storage": "local", "active": 1, "content": "iso,vztmpl,backup"},
        ],
        "/pve/nodes/node-a/qemu/9010/config": {
            "name": "web-vm",
            "cores": 2,
            "memory": 2048,
            "cpu": "host",
            "scsi0": "local-lvm:vm-9010-disk-0,size=16G",
            "net0": "virtio=AA:BB:CC:DD:EE:FF,bridge=vmbr0,rate=10",
            "digest": "fixture-digest",
            "cipassword": "never-show-secret",
        },
        "/pve/nodes/node-a/lxc/9011/config": {
            "hostname": "database-lxc",
            "cores": 1,
            "memory": 1024,
            "rootfs": "local-lvm:vm-9011-disk-0,size=8G",
            "digest": "fixture-lxc",
        },
        "/pve/nodes/node-a/qemu/9010/status/current": {"status": "running"},
        "/pve/nodes/node-a/lxc/9011/status/current": {"status": "stopped"},
        "/pve/nodes/node-a/qemu/9010/pending": [
            {
                "key": "cipassword",
                "value": "never-show-secret",
                "pending": "another-secret",
            },
            {
                "key": "cores",
                "value": "2",
                "pending": "8",
            },
        ],
        "/pve/nodes/node-a/qemu/9010/snapshot": [{"name": "before-update"}],
        "/pve/nodes/node-a/network/vmbr1": {
            "iface": "vmbr1",
            "type": "bridge",
            "cidr": "192.0.2.1/24",
            "bridge_ports": "eno1",
        },
    }


class ProxmoxManagementTests(unittest.TestCase):
    def test_node_network_staging_and_empty_optional_values(self):
        with Harness() as app:
            pve_fixture(app)
            client = Browser(app.base)
            client.login()
            base = "route=proxmox&view=node&node=node-a&operation="
            for operation, changes, method, suffix in [
                (
                    "network_add",
                    {"iface": "vmbr2", "bridge_ports": "eno1"},
                    "POST",
                    "/network",
                ),
                (
                    "network_edit&interface=vmbr1",
                    {"cidr": "", "comments": "fixture edit"},
                    "PUT",
                    "/network/vmbr1",
                ),
                ("network_delete&interface=vmbr1", {}, "DELETE", "/network/vmbr1"),
                ("network_apply", {}, "PUT", "/network"),
                ("network_revert", {}, "DELETE", "/network"),
            ]:
                preview = reviewed(client, base + operation, changes)
                self.assertEqual(commit(client, base + operation, preview)[0], 200)
                request = app.writes()[-1]
                self.assertEqual(request["method"], method)
                self.assertTrue(request["path"].endswith(suffix))
                if operation.startswith("network_edit"):
                    payload = urllib.parse.parse_qs(
                        request["body"], keep_blank_values=True
                    )
                    self.assertEqual(payload["delete"], ["cidr"])
                    self.assertNotIn("mtu", payload)
                    self.assertNotIn("vlan-id", payload)

    def test_guest_operations_and_dynamic_choices(self):
        with Harness() as app:
            pve_fixture(app)
            client = Browser(app.base)
            client.login()
            base = "route=proxmox&view=manage&node=node-a&kind=qemu&id=9010&operation="
            cases = [
                (
                    "config",
                    {
                        "cores": "4",
                        "memory": "4096",
                        "ci_password": "unique-secret-1234",
                    },
                    "PUT",
                    "/config",
                ),
                (
                    "network&interface=net0",
                    {"bridge": "vmbr1", "vlan": "20"},
                    "PUT",
                    "/config",
                ),
                ("resize", {"grow_gib": "5"}, "PUT", "/resize"),
                ("snapshot_add", {"snapname": "before-test"}, "POST", "/snapshot"),
                (
                    "snapshot_rollback&snapshot=before-update",
                    {},
                    "POST",
                    "/snapshot/before-update/rollback",
                ),
                (
                    "snapshot_delete&snapshot=before-update",
                    {},
                    "DELETE",
                    "/snapshot/before-update",
                ),
                ("clone", {"newid": "9030", "name": "cloned-vm"}, "POST", "/clone"),
                ("backup", {}, "POST", "/vzdump"),
                ("stop", {}, "POST", "/status/stop"),
            ]
            for operation, changes, method, suffix in cases:
                before = len(app.writes())
                review = reviewed(client, base + operation, changes)
                self.assertNotIn("unique-secret-1234", review)
                if operation == "config":
                    self.assertIn('data-apply="shutdown_required"', review)
                    self.assertIn("data-apply-summary", review)
                    self.assertIn("Herunterfahren", review)
                self.assertEqual(len(app.writes()), before)
                code, saved = commit(client, base + operation, review)
                self.assertEqual(code, 200)
                self.assertEqual(len(app.writes()), before + 1)
                if operation == "config":
                    self.assertIn("herunterfahren", saved.lower())
                    self.assertNotIn("automatisches herunterfahren ohne", saved.lower())
                request = app.writes()[-1]
                self.assertEqual(request["method"], method)
                self.assertTrue(request["path"].endswith(suffix))
                if operation.startswith("network"):
                    payload = urllib.parse.parse_qs(request["body"])
                    self.assertIn("bridge=vmbr1", payload["net0"][0])
                    self.assertIn("tag=20", payload["net0"][0])
                    self.assertIn("rate=10", payload["net0"][0])
                commit(client, base + operation, review)
                self.assertEqual(len(app.writes()), before + 1, "nonce replay")
            self.assertEqual(client.request(base + "template")[0], 400)
            route = base.replace("qemu&id=9010", "lxc&id=9011") + "template"
            self.assertEqual(commit(client, route, reviewed(client, route, {}))[0], 200)
            status, details = client.request(
                "route=proxmox&view=detail&node=node-a&kind=qemu&id=9010&tab=resources"
            )
            self.assertEqual(status, 200)
            self.assertNotIn("never-show-secret", details)
            self.assertNotIn("another-secret", details)
            self.assertIn("Wirksam nach", details)
            self.assertIn('data-apply="shutdown_required"', details)
            self.assertIn('data-apply="reboot_ok"', details)
            self.assertIn("view=action&amp;action=shutdown", details)
            _, network = client.request("route=proxmox&view=node&node=node-a")
            self.assertIn("eno1.20", network)
            self.assertIn("vmbr1", network)

    def test_qemu_cloudinit_and_vlan_creation(self):
        with Harness() as app:
            pve_fixture(app)
            client = Browser(app.base)
            client.login()
            route = "route=proxmox&view=create&kind=vm&target=node-a"
            _, page = client.request(route)
            form = Form(page).values
            form.update(
                action="review",
                csrf=hidden(page, "csrf"),
                name="new-vm",
                vmid="9031",
                cores="4",
                memory="4096",
                disk="20",
                storage="local-lvm",
                bridge="vmbr1",
                iso="local:iso/debian.iso",
                cpu_type="host",
                vlan="30",
                cloud_init="1",
                ci_user="root",
                ci_password="hidden-cloud-secret",
                boot_order="cdrom",
                ip4="192.0.2.10/24",
                gateway4="192.0.2.1",
            )
            _, review = client.request(route, form)
            self.assertNotIn("hidden-cloud-secret", review)
            self.assertEqual(
                client.request(
                    route,
                    {
                        "action": "create",
                        "csrf": hidden(review, "csrf"),
                        "draft_token": hidden(review, "draft_token"),
                        "confirm": "1",
                    },
                )[0],
                200,
            )
            payload = urllib.parse.parse_qs(app.writes()[-1]["body"])
            self.assertEqual(payload["cpu"], ["host"])
            self.assertEqual(payload["ide0"], ["local-lvm:cloudinit"])
            self.assertEqual(payload["boot"], ["order=ide2;scsi0;net0"])
            self.assertIn("bridge=vmbr1", payload["net0"][0])
            self.assertIn("tag=30", payload["net0"][0])
            self.assertIn("gw=192.0.2.1", payload["ipconfig0"][0])

    def test_role_csrf_confirmation_and_stale_record(self):
        with Harness(read_only=True) as app:
            pve_fixture(app)
            client = Browser(app.base)
            client.login()
            route = "route=proxmox&view=manage&node=node-a&kind=qemu&id=9010&operation=config"
            review = reviewed(client, route, {"cores": "4"})
            self.assertEqual(commit(client, route, review)[0], 400)
            self.assertEqual(client.request(route, {"csrf": "bad"})[0], 403)
            viewer = Browser(app.base)
            viewer.login("viewer")
            self.assertEqual(viewer.request(route)[0], 403)
            operator = Browser(app.base)
            operator.login("operator")
            self.assertEqual(
                operator.request(
                    "route=proxmox&view=node&node=node-a&operation=network_apply"
                )[0],
                403,
            )
            self.assertEqual(app.writes(), [])
        with Harness() as app:
            pve_fixture(app)
            client = Browser(app.base)
            client.login()
            review = reviewed(client, route, {"cores": "4"})
            app.fixture.responses["/pve/nodes/node-a/qemu/9010/config"]["digest"] = (
                "changed"
            )
            self.assertEqual(commit(client, route, review)[0], 409)
            self.assertEqual(app.writes(), [])


class IspconfigManagementTests(unittest.TestCase):
    def test_create_and_delete_for_each_resource_type(self):
        cases = [
            (
                "clients",
                7,
                {
                    "username": "new-client",
                    "contact_name": "New Client",
                    "password": "new-client-secret-123",
                },
                "client",
            ),
            ("websites", 11, {"domain": "new.example.test"}, "sites_web_domain"),
            ("domains", 101, {"domain": "new.example.test"}, "domains_domain"),
            (
                "ftp",
                31,
                {
                    "parent_domain_id": "11",
                    "username": "new-ftp",
                    "password": "new-ftp-secret-123",
                },
                "sites_ftp_user",
            ),
            (
                "ssh",
                41,
                {
                    "parent_domain_id": "11",
                    "username": "new-shell",
                    "password": "new-shell-secret-123",
                },
                "sites_shell_user",
            ),
            (
                "database_users",
                61,
                {
                    "database_user": "new_database_user",
                    "database_password": "new-db-secret-123",
                },
                "sites_database_user",
            ),
            (
                "databases",
                51,
                {
                    "parent_domain_id": "11",
                    "database_user_id": "61",
                    "database_name": "new_database",
                },
                "sites_database",
            ),
            ("mail_domains", 71, {"domain": "new.example.test"}, "mail_domain"),
            (
                "mailboxes",
                81,
                {
                    "email": "new@fixture.example.test",
                    "login": "new@fixture.example.test",
                    "password": "new-mail-secret-123",
                },
                "mail_user",
            ),
            (
                "forwards",
                91,
                {
                    "source": "new@fixture.example.test",
                    "destination": "target@example.test",
                },
                "mail_forward",
            ),
            (
                "zones",
                201,
                {
                    "origin": "new.example.test",
                    "ns": "ns.example.test.",
                    "mbox": "hostmaster@example.test",
                },
                "dns_zone",
            ),
            (
                "dns_records",
                301,
                {"zone": "201", "name": "new", "data": "192.0.2.20"},
                "dns_a",
            ),
        ]
        with IspconfigHarness() as app:
            client = Browser(app.base)
            client.login()
            for entity, identifier, values, prefix in cases:
                route = f"route=ispconfig&view=manage&operation=add&entity={entity}"
                if entity != "clients":
                    values = {"client_id": "7"} | values
                preview = reviewed(client, route, values)
                self.assertEqual(commit(client, route, preview)[0], 200, entity)
                self.assertEqual(app.writes()[-1]["operation"], prefix + "_add")
                payload = app.writes()[-1]["payload"]
                if entity == "clients":
                    self.assertEqual(payload["params"]["limit_client"], 0)
                if entity == "websites":
                    self.assertEqual(payload["params"]["type"], "vhost")
                route = f"route=ispconfig&view=manage&operation=delete&entity={entity}&id={identifier}"
                preview = reviewed(client, route, {})
                self.assertEqual(commit(client, route, preview)[0], 200, entity)
                self.assertEqual(app.writes()[-1]["operation"], prefix + "_delete")

    def test_all_editors_delta_updates_and_ownership(self):
        cases = [
            ("clients", 7, {"limit_web_domain": "20"}, "client_update"),
            ("websites", 11, {"ssi": "n"}, "sites_web_domain_update"),
            (
                "domains",
                101,
                {"domain": "changed.example.test"},
                "domains_domain_update",
            ),
            ("ftp", 31, {"quota_size": "2048"}, "sites_ftp_user_update"),
            ("ssh", 41, {"shell": "/bin/sh"}, "sites_shell_user_update"),
            ("databases", 51, {"database_name": "changed_db"}, "sites_database_update"),
            (
                "database_users",
                61,
                {"database_password": "new-database-secret"},
                "sites_database_user_update",
            ),
            ("mail_domains", 71, {"active": "n"}, "mail_domain_update"),
            (
                "mailboxes",
                81,
                {"quota": "2147483648", "login": "mail@fixture.example.test"},
                "mail_user_update",
            ),
            (
                "forwards",
                91,
                {"destination": "new@example.test"},
                "mail_forward_update",
            ),
            ("zones", 201, {"ttl": "1800"}, "dns_zone_update"),
            ("dns_records", 301, {"data": "192.0.2.20"}, "dns_a_update"),
        ]
        with IspconfigHarness() as app:
            client = Browser(app.base)
            client.login()
            for entity, identifier, changes, method in cases:
                route = f"route=ispconfig&view=manage&entity={entity}&id={identifier}&operation=edit"
                _, page = client.request(route)
                if entity == "clients":
                    self.assertIn("Max. Websites / Domains", page)
                    self.assertNotIn(">limit_web_domain<", page)
                review = reviewed(client, route, changes)
                self.assertNotIn("new-database-secret", review)
                self.assertNotIn("never-show-secret", review)
                self.assertEqual(commit(client, route, review)[0], 200, entity)
                request = app.writes()[-1]
                self.assertEqual(request["operation"], method)
                payload = request["payload"]
                self.assertEqual(
                    payload["params"],
                    {
                        k: int(v)
                        if k in ("limit_web_domain", "quota_size", "quota", "ttl")
                        else v
                        for k, v in changes.items()
                    },
                )
                self.assertEqual(payload["client_id"], 7)
                if entity == "clients":
                    self.assertEqual(payload["reseller_id"], 0)
                if entity == "dns_records":
                    self.assertTrue(payload["update_serial"])

    def test_create_related_ftp_delete_and_guard(self):
        with IspconfigHarness() as app:
            client = Browser(app.base)
            client.login()
            route = "route=ispconfig&view=manage&entity=ftp&operation=add&website=11&return_client=7"
            review = reviewed(
                client,
                route,
                {"username": "new-ftp", "password": "new-ftp-secret-1234"},
            )
            self.assertNotIn("new-ftp-secret-1234", review)
            self.assertEqual(commit(client, route, review)[0], 200)
            payload = app.writes()[-1]["payload"]
            self.assertEqual(payload["client_id"], 7)
            self.assertEqual(payload["params"]["uid"], "web11")
            self.assertEqual(payload["params"]["gid"], "client7")
            self.assertEqual(payload["params"]["dir"], "/var/www/clients/client7/web11")
            route = "route=ispconfig&view=manage&entity=ftp&operation=delete&id=31"
            self.assertEqual(commit(client, route, reviewed(client, route, {}))[0], 200)
            self.assertEqual(app.writes()[-1]["operation"], "sites_ftp_user_delete")
            self.assertEqual(app.writes()[-1]["payload"]["primary_id"], 31)
            before = len(app.writes())
            operator = Browser(app.base)
            operator.login("operator")
            self.assertEqual(
                operator.request(
                    "route=ispconfig&view=manage&entity=clients&operation=edit&id=7"
                )[0],
                403,
            )
            self.assertEqual(len(app.writes()), before)
