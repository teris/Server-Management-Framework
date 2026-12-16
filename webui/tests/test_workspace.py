import json
import unittest
import urllib.parse

from workspace_fixture import Browser, Harness, hidden


class WorkspaceTests(unittest.TestCase):
    def test_permission_filtered_proxmox_inventory_is_explained(self):
        with Harness(limited_proxmox=True) as app:
            admin = Browser(app.base)
            status, dashboard = admin.login()
            self.assertEqual(status, 200)
            admin.request("route=inventory&provider=proxmox")
            _, dashboard = admin.request()
            self.assertIn("Eingeschränkter Zugriff", dashboard)
            _, workspace = admin.request("route=proxmox")
            for privilege in ("VM.Audit", "Sys.Audit", "Datastore.Audit"):
                self.assertIn(privilege, workspace)
            _, wizard = admin.request("route=proxmox&view=create&kind=vm&target=node-a")
            self.assertIn("fehlen notwendige", wizard)
            self.assertRegex(wizard, r"<button disabled>Entwurf prüfen")
            self.assertEqual(app.writes(), [])

    def test_lxc_and_confirmed_lifecycle_requests(self):
        with Harness() as app:
            admin = Browser(app.base)
            admin.login()
            route = "route=proxmox&view=create&kind=lxc&target=node-a"
            _, page = admin.request(route)
            _, review = admin.request(
                route,
                {
                    "csrf": hidden(page, "csrf"),
                    "action": "review",
                    "name": "new-lxc",
                    "vmid": "9022",
                    "cores": "2",
                    "memory": "1024",
                    "disk": "8",
                    "storage": "local-lvm",
                    "bridge": "vmbr0",
                    "template": "local:vztmpl/debian.tar.zst",
                    "ssh_public_key": "ssh-ed25519 AAAAC3NzaC1lZDI1NTE5AAAAIFixturePublicKey fixture",
                },
            )
            status, _ = admin.request(
                route,
                {
                    "csrf": hidden(review, "csrf"),
                    "action": "create",
                    "draft_token": hidden(review, "draft_token"),
                    "confirm": "1",
                },
            )
            self.assertEqual(status, 200)
            request = app.writes()[-1]
            self.assertEqual(request["path"], "/pve/nodes/node-a/lxc")
            fields = urllib.parse.parse_qs(request["body"])
            self.assertEqual(fields["unprivileged"], ["1"])
            self.assertEqual(fields["net0"], ["name=eth0,bridge=vmbr0,ip=dhcp"])
            action = "route=proxmox&view=action&action=shutdown&kind=qemu&node=node-a&id=9010"
            _, page = admin.request(action)
            status, _ = admin.request(
                action,
                {
                    "csrf": hidden(page, "csrf"),
                    "intent_token": hidden(page, "intent_token"),
                    "confirm": "1",
                },
            )
            self.assertEqual(status, 200)
            self.assertEqual(
                app.writes()[-1]["path"], "/pve/nodes/node-a/qemu/9010/status/shutdown"
            )
            delete = (
                "route=proxmox&view=action&action=delete&kind=lxc&node=node-a&id=9011"
            )
            _, page = admin.request(delete)
            before = len(app.writes())
            _, denied = admin.request(
                delete,
                {
                    "csrf": hidden(page, "csrf"),
                    "intent_token": hidden(page, "intent_token"),
                    "confirm": "1",
                    "target_name": "wrong",
                },
            )
            self.assertEqual(len(app.writes()), before)
            status, _ = admin.request(
                delete,
                {
                    "csrf": hidden(denied, "csrf"),
                    "intent_token": hidden(denied, "intent_token"),
                    "confirm": "1",
                    "target_name": "database-lxc",
                },
            )
            self.assertEqual(status, 200)
            self.assertEqual(app.writes()[-1]["method"], "DELETE")
            self.assertEqual(app.writes()[-1]["path"], "/pve/nodes/node-a/lxc/9011")

    def test_proxmox_guest_summary_cards(self):
        with Harness() as app:
            admin = Browser(app.base)
            admin.login()
            status, page = admin.request("route=proxmox")
            self.assertEqual(status, 200)
            self.assertIn('id="guest-table"', page)
            self.assertIn("guest-grid", page)
            self.assertIn("guest-card", page)
            self.assertIn("guest-card-metrics", page)
            self.assertIn("web-vm", page)
            self.assertIn("database-lxc", page)
            self.assertIn("<progress", page)
            self.assertNotIn("<thead>", page.split('id="guest-table"', 1)[1][:2000])
            self.assertIn("VM oder LXC erstellen", page)
            self.assertRegex(
                page, r"heading-actions[\s\S]{0,400}?view=create(?!&amp;kind=)"
            )
            self.assertEqual(app.writes(), [])

    def test_proxmox_create_chooses_kind_after_node(self):
        with Harness() as app:
            admin = Browser(app.base)
            admin.login()
            status, start = admin.request("route=proxmox&view=create")
            self.assertEqual(status, 200)
            self.assertIn('name="target"', start)
            self.assertNotIn('name="kind"', start)
            self.assertIn("Ressourcentyp", start)
            status, kind = admin.request("route=proxmox&view=create&target=node-a")
            self.assertEqual(status, 200)
            self.assertIn('name="kind"', kind)
            self.assertIn('value="vm"', kind)
            self.assertIn('value="lxc"', kind)
            self.assertIn("Virtuelle Maschine (QEMU/KVM)", kind)
            self.assertIn("LXC-Container", kind)
            status, basics = admin.request(
                "route=proxmox&view=create&target=node-a&kind=vm"
            )
            self.assertEqual(status, 200)
            self.assertIn('name="vmid"', basics)
            self.assertIn('aria-current="step"', basics)
            self.assertEqual(app.writes(), [])

    def test_inventory_language_and_viewer_permissions(self):
        with Harness() as app:
            admin = Browser(app.base)
            status, page = admin.login()
            self.assertEqual(status, 200)
            self.assertIn("web-vm", admin.request("route=proxmox")[1])
            self.assertIn("api-web", admin.request("route=portainer")[1])
            self.assertNotIn("fixture-secret", page)
            status, empty = admin.request("route=nextcloud")
            self.assertEqual(status, 200)
            self.assertIn("?route=connections", empty)
            self.assertEqual(
                admin.request("route=inventory&provider=nextcloud")[0], 404
            )
            status, page = admin.request(
                "route=language",
                {"csrf": hidden(page, "csrf"), "action": "language", "language": "en"},
            )
            self.assertEqual(status, 200)
            self.assertIn('<html lang="en"', page)
            self.assertIn("Your infrastructure at a glance", page)
            viewer = Browser(app.base)
            self.assertEqual(viewer.login("viewer")[0], 200)
            self.assertNotIn("view=create", viewer.request("route=proxmox")[1])
            self.assertEqual(viewer.request("route=connections")[0], 404)
            self.assertIn("Deine Rolle", viewer.request("route=proxmox&view=create")[1])

    def test_connection_wizard_checks_before_committing_and_retains_credentials(self):
        with Harness() as app:
            admin = Browser(app.base)
            admin.login()
            route = "route=setup&provider=proxmox"
            original = app.config_path.read_bytes()
            _, page = admin.request(route)
            self.assertNotIn("fixture-secret", page)
            status, review = admin.request(
                route,
                {
                    "csrf": hidden(page, "csrf"),
                    "action": "test",
                    "revision": hidden(page, "revision"),
                    "endpoint": app.config["providers"]["proxmox"]["endpoint"],
                    "verify_ssl": "1",
                },
            )
            self.assertEqual(status, 200)
            self.assertIn("Verbindung geprüft", review)
            self.assertEqual(app.config_path.read_bytes(), original)
            status, saved = admin.request(
                route,
                {
                    "csrf": hidden(review, "csrf"),
                    "action": "save",
                    "draft_token": hidden(review, "draft_token"),
                    "enabled": "1",
                    "confirm": "1",
                },
            )
            self.assertEqual(status, 200)
            self.assertIn("Verbindung gespeichert", saved)
            current = json.loads(app.config_path.read_text())
            proxmox = current["providers"]["proxmox"]
            auth = proxmox.get("auth") or proxmox["instances"]["default"]["auth"]
            self.assertEqual(auth["token_secret"], "fixture-secret")
            self.assertEqual(app.writes(), [])

    def vm_review(self, admin):
        route = "route=proxmox&view=create&kind=vm&target=node-a"
        _, page = admin.request(route)
        form = {
            "csrf": hidden(page, "csrf"),
            "action": "review",
            "name": "new-vm",
            "vmid": "9020",
            "cores": "2",
            "memory": "2048",
            "disk": "16",
            "storage": "local-lvm",
            "bridge": "vmbr0",
            "iso": "local:iso/debian.iso",
        }
        status, review = admin.request(route, form)
        self.assertEqual(status, 200)
        self.assertIn('name="draft_token"', review)
        return route, review

    def test_vm_wizard_requires_confirmation_and_consumes_draft_once(self):
        with Harness() as app:
            admin = Browser(app.base)
            admin.login()
            route, review = self.vm_review(admin)
            token = hidden(review, "draft_token")
            _, denied = admin.request(
                route,
                {
                    "csrf": hidden(review, "csrf"),
                    "action": "create",
                    "draft_token": token,
                },
            )
            self.assertIn("bestätige", denied)
            self.assertEqual(app.writes(), [])
            status, result = admin.request(
                route,
                {
                    "csrf": hidden(review, "csrf"),
                    "action": "create",
                    "draft_token": token,
                    "confirm": "1",
                },
            )
            self.assertEqual(status, 200)
            self.assertIn("angenommen", result)
            self.assertIn("data-wizard-success", result)
            self.assertGreaterEqual(result.count("data-wizard-next"), 1)
            self.assertLessEqual(result.count("data-wizard-next"), 3)
            self.assertNotIn("data-wizard-success", admin.request("route=proxmox")[1])
            writes = app.writes()
            self.assertEqual(len(writes), 1)
            self.assertEqual(writes[0]["path"], "/pve/nodes/node-a/qemu")
            values = urllib.parse.parse_qs(writes[0]["body"])
            self.assertEqual(values["scsi0"], ["local-lvm:16"])
            self.assertEqual(values["ide2"], ["local:iso/debian.iso,media=cdrom"])
            admin.request(
                route,
                {
                    "csrf": hidden(review, "csrf"),
                    "action": "create",
                    "draft_token": token,
                    "confirm": "1",
                },
            )
            self.assertEqual(len(app.writes()), 1)

    def test_read_only_enforced_for_wizards_actions_and_raw_requests(self):
        with Harness(read_only=True) as app:
            admin = Browser(app.base)
            admin.login()
            route, review = self.vm_review(admin)
            status, denied = admin.request(
                route,
                {
                    "csrf": hidden(review, "csrf"),
                    "action": "create",
                    "draft_token": hidden(review, "draft_token"),
                    "confirm": "1",
                },
            )
            self.assertEqual(status, 200)
            self.assertIn("Lesemodus", denied)
            _, raw = admin.request("route=raw")
            status, _ = admin.request(
                "route=raw",
                {
                    "csrf": hidden(raw, "csrf"),
                    "provider": "proxmox",
                    "method": "DELETE",
                    "endpoint": "/nodes/node-a/qemu/9010",
                    "confirm": "1",
                },
            )
            self.assertEqual(status, 400)
            action = "route=proxmox&view=action&action=shutdown&kind=qemu&node=node-a&id=9010"
            _, page = admin.request(action)
            admin.request(
                action,
                {
                    "csrf": hidden(page, "csrf"),
                    "intent_token": hidden(page, "intent_token"),
                    "confirm": "1",
                },
            )
            self.assertEqual(app.writes(), [])

    def test_container_and_stack_wizards_send_typed_payloads(self):
        with Harness() as app:
            admin = Browser(app.base)
            admin.login()
            for kind, fields, endpoint in [
                (
                    "container",
                    {
                        "name": "new-container",
                        "image": "nginx:stable",
                        "host_port": "8088",
                        "container_port": "80",
                        "restart": "no",
                    },
                    "/portainer/endpoints/1/docker/containers/create?name=new-container",
                ),
                (
                    "stack",
                    {
                        "name": "new-stack",
                        "compose": "services:\n  web:\n    image: nginx:stable\n",
                    },
                    "/portainer/stacks/create/standalone/string?endpointId=1",
                ),
            ]:
                route = "route=portainer&view=create&kind=" + kind + "&target=1"
                _, page = admin.request(route)
                status, review = admin.request(
                    route, {"csrf": hidden(page, "csrf"), "action": "review"} | fields
                )
                self.assertEqual(status, 200)
                status, result = admin.request(
                    route,
                    {
                        "csrf": hidden(review, "csrf"),
                        "action": "create",
                        "draft_token": hidden(review, "draft_token"),
                        "confirm": "1",
                    },
                )
                self.assertEqual(status, 200)
                self.assertIn("angenommen", result)
                self.assertIn("data-wizard-success", result)
                self.assertGreaterEqual(result.count("data-wizard-next"), 1)
                self.assertLessEqual(result.count("data-wizard-next"), 3)
                self.assertEqual(app.writes()[-1]["path"], endpoint)
            self.assertEqual(len(app.writes()), 2)

    def test_consumed_failed_draft_has_no_retry_button_or_success_links(self):
        with Harness() as app:
            admin = Browser(app.base)
            admin.login()
            route, review = self.vm_review(admin)
            app.fixture.fail_writes = True
            data = {
                "csrf": hidden(review, "csrf"),
                "action": "create",
                "draft_token": hidden(review, "draft_token"),
                "confirm": "1",
            }
            _, failed = admin.request(route, data)
            self.assertIn("bereits verwendet", failed)
            self.assertRegex(failed, r"<button disabled>Ressource erstellen")
            self.assertNotIn("data-wizard-success", failed)
            self.assertEqual(len(app.writes()), 1)
            admin.request(route, data)
            self.assertEqual(len(app.writes()), 1)

    def test_cached_inventory_search_is_read_only_scoped_and_translated(self):
        with Harness() as app:
            admin = Browser(app.base)
            admin.login()
            self.assertFalse(
                any(
                    row.get("inventory")
                    for row in json.loads(
                        admin.request("route=navigation&q=web-vm")[1]
                    )["data"]
                )
            )
            admin.request("route=proxmox")
            admin.request("route=portainer")
            before = len(app.fixture.requests)
            for name, provider in [("web-vm", "proxmox"), ("api-web", "portainer")]:
                rows = json.loads(admin.request("route=navigation&q=" + name)[1])[
                    "data"
                ]
                matches = [row for row in rows if row.get("inventory")]
                self.assertEqual(len(matches), 1)
                self.assertIn("Bestand aus Cache", matches[0]["group"])
                self.assertIn("route=" + provider, matches[0]["url"])
                self.assertIn("view=detail", matches[0]["url"])
            self.assertEqual(len(app.fixture.requests), before)
            _, page = admin.request("route=profile")
            admin.request(
                "route=language",
                {"csrf": hidden(page, "csrf"), "action": "language", "language": "en"},
            )
            self.assertIn(
                "Cached inventory", admin.request("route=navigation&q=web-vm")[1]
            )
            original = json.loads(app.config_path.read_text())
            original["providers"]["proxmox"]["enabled"] = False
            app.config_path.write_text(json.dumps(original))
            self.assertEqual(
                json.loads(admin.request("route=navigation&q=web-vm")[1])["data"], []
            )
            self.assertEqual(len(app.fixture.requests), before)


if __name__ == "__main__":
    unittest.main()
