import json
import sqlite3
import subprocess
import unittest
from contextlib import closing

from playbook_fixture import configured, enable, mutations, plan_form
from workspace_fixture import PHP, ROOT, Browser, Harness, hidden


class PlaybookTests(unittest.TestCase):
    def test_native_contract(self):
        subprocess.run(
            [PHP, "webui/tests/playbooks_contract.php"],
            cwd=ROOT,
            check=True,
            capture_output=True,
        )

    def test_module_opt_in_permissions_missing_providers_and_no_navigation(self):
        with Harness() as app:
            admin = Browser(app.base)
            admin.login()
            self.assertEqual(admin.request("route=playbooks")[0], 404)
            self.assertNotIn(
                'href="?route=playbooks"', admin.request("route=profile")[1]
            )
            self.assertEqual(
                json.loads(admin.request("route=navigation&q=Playbooks")[1])["data"], []
            )
            _, settings = admin.request("route=settings")
            form = {
                "csrf": hidden(settings, "csrf"),
                "action": "module_toggle",
                "module": "playbooks",
                "enabled": "1",
            }
            admin.request("route=settings", form)
            self.assertEqual(admin.request("route=playbooks")[0], 404)
            self.assertEqual(
                admin.request("route=settings", form | {"confirm": "1", "csrf": "bad"})[
                    0
                ],
                403,
            )
            operator = Browser(app.base)
            operator.login("operator")
            _, page = operator.request("route=settings")
            self.assertEqual(
                operator.request(
                    "route=settings",
                    form | {"csrf": hidden(page, "csrf"), "confirm": "1"},
                )[0],
                403,
            )
            enable(admin)
            status, page = admin.request("route=playbooks")
            self.assertEqual(status, 200)
            self.assertIn("data-playbook-template", page)
            self.assertIn("data-playbook-blocked", page)
            self.assertIn('href="?route=playbooks"', page)
            _, settings = admin.request("route=settings")
            admin.request(
                "route=settings",
                form
                | {"csrf": hidden(settings, "csrf"), "confirm": "1", "enabled": "0"},
            )
            self.assertEqual(admin.request("route=playbooks")[0], 404)
            self.assertEqual(app.writes(), [])

    def run_flow(self, dns):
        with configured(dns=dns) as app:
            admin = Browser(app.base)
            admin.login()
            enable(admin)
            base = "route=playbooks&template=lxc-dns&node=node-a&dns=" + dns
            _, page = admin.request(base)
            _, review = admin.request(base, plan_form(page, dns))
            self.assertIn("data-playbook-review", review)
            self.assertEqual(mutations(app), [])
            data = {
                "csrf": hidden(review, "csrf"),
                "action": "start",
                "draft_token": hidden(review, "draft_token"),
                "confirm": "1",
            }
            self.assertEqual(admin.request(base, data | {"csrf": "bad"})[0], 403)
            admin.request(base, data | {"confirm": ""})
            self.assertEqual(mutations(app), [])
            _, page = admin.request(base, data)
            self.assertIn("data-playbook-run", page)
            with closing(sqlite3.connect(app.directory / "webui.sqlite3")) as db:
                run_id = db.execute("SELECT id FROM webui_playbook_runs").fetchone()[0]
            route = "route=playbooks&run=" + run_id

            def execute(page, revision=None, confirm="1"):
                return admin.request(
                    route,
                    {
                        "csrf": hidden(page, "csrf"),
                        "action": "step",
                        "revision": revision or hidden(page, "revision"),
                        "confirm": confirm,
                    },
                )

            self.assertEqual(mutations(app), [])
            original_revision = hidden(page, "revision")
            self.assertEqual(execute(page, confirm="")[0], 400)
            app.fixture.task_running = True
            _, page = execute(page)
            self.assertIn("Wartet auf Proxmox", page)
            self.assertEqual(len(mutations(app)), 1)
            admin.request(
                route,
                {
                    "csrf": hidden(page, "csrf"),
                    "action": "step",
                    "revision": original_revision,
                    "confirm": "1",
                },
            )
            self.assertEqual(len(mutations(app)), 1)
            _, page = admin.request(
                route, {"csrf": hidden(page, "csrf"), "action": "poll"}
            )
            self.assertIn("Wartet auf Proxmox", page)
            app.fixture.task_running = False
            _, page = admin.request(
                route, {"csrf": hidden(page, "csrf"), "action": "poll"}
            )
            self.assertIn("DNS-A-Eintrag anlegen", page)
            other = Browser(app.base)
            other.login("operator")
            self.assertEqual(other.request(route)[0], 404)
            _, page = execute(page)
            self.assertIn("Zertifikatsbestand abfragen", page)
            self.assertEqual(len(mutations(app)), 2 if dns == "ispconfig" else 3)
            _, page = execute(page)
            self.assertIn("bestätigten Schritte sind abgeschlossen", page)
            for secret in ["provider-secret", "provider-inventory-secret"]:
                self.assertNotIn(secret, page)
            with closing(sqlite3.connect(app.directory / "webui.sqlite3")) as db:
                events = db.execute(
                    "SELECT target FROM webui_activity WHERE action LIKE 'playbook_%'"
                ).fetchall()
            self.assertTrue(
                all(
                    "secret" not in row[0] and "ssh-ed25519" not in row[0]
                    for row in events
                )
            )
            self.assertTrue(
                all(
                    request["method"] == "GET"
                    for request in app.fixture.requests
                    if request["path"].startswith("/cert/")
                )
            )

    def test_ispconfig_step_flow(self):
        self.run_flow("ispconfig")

    def test_ovh_step_flow(self):
        self.run_flow("ovh")

    def test_failed_connection_and_readonly_block_start(self):
        with configured(read_only=True) as app:
            admin = Browser(app.base)
            admin.login()
            enable(admin)
            route = "route=playbooks&template=lxc-dns&node=node-a&dns=ispconfig"
            _, page = admin.request(route)
            app.fixture.fail_health = True
            status, failed = admin.request(route, plan_form(page))
            self.assertEqual(status, 400)
            self.assertIn("Nicht alle benötigten Provider", failed)
            app.fixture.fail_health = False
            _, page = admin.request(route)
            _, review = admin.request(route, plan_form(page))
            self.assertIn("data-playbook-review", review)
            admin.request(
                route,
                {
                    "csrf": hidden(review, "csrf"),
                    "action": "start",
                    "draft_token": hidden(review, "draft_token"),
                    "confirm": "1",
                },
            )
            self.assertEqual(mutations(app), [])
            with closing(sqlite3.connect(app.directory / "webui.sqlite3")) as db:
                self.assertEqual(
                    db.execute("SELECT COUNT(*) FROM webui_playbook_runs").fetchone()[
                        0
                    ],
                    0,
                )

    def test_partial_failure_keeps_prior_steps_visible(self):
        with configured(dns="ispconfig") as app:
            admin = Browser(app.base)
            admin.login()
            enable(admin)
            base = "route=playbooks&template=lxc-dns&node=node-a&dns=ispconfig"
            _, page = admin.request(base)
            _, review = admin.request(base, plan_form(page))
            _, page = admin.request(
                base,
                {
                    "csrf": hidden(review, "csrf"),
                    "action": "start",
                    "draft_token": hidden(review, "draft_token"),
                    "confirm": "1",
                },
            )
            with closing(sqlite3.connect(app.directory / "webui.sqlite3")) as db:
                run_id = db.execute("SELECT id FROM webui_playbook_runs").fetchone()[0]
            route = "route=playbooks&run=" + run_id
            app.fixture.task_running = False
            _, page = admin.request(
                route,
                {
                    "csrf": hidden(page, "csrf"),
                    "action": "step",
                    "revision": hidden(page, "revision"),
                    "confirm": "1",
                },
            )
            _, page = admin.request(
                route, {"csrf": hidden(page, "csrf"), "action": "poll"}
            )
            self.assertIn("DNS-A-Eintrag anlegen", page)
            self.assertIn('data-step-state="done"', page)
            app.fixture.fail_dns_write = True
            status, failed = admin.request(
                route,
                {
                    "csrf": hidden(page, "csrf"),
                    "action": "step",
                    "revision": hidden(page, "revision"),
                    "confirm": "1",
                },
            )
            self.assertEqual(status, 400)
            self.assertIn("data-playbook-partial", failed)
            self.assertIn('data-step-state="failed"', failed)
            self.assertIn('data-step-state="done"', failed)
            self.assertIn('data-step-state="aborted"', failed)
            self.assertEqual(len(mutations(app)), 1)


if __name__ == "__main__":
    unittest.main()
