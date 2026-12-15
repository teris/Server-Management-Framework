import json
import os
import sys
import unittest
from pathlib import Path

from playwright.sync_api import expect, sync_playwright

sys.path.append(str(Path(__file__).resolve().parents[1] / "tests"))
from playbook_fixture import UPID, configured
from test_community import seed_catalogue
from test_management import pve_fixture
from workspace_fixture import PASSWORD, Harness


class PlaybookProxmoxBrowserTests(unittest.TestCase):
    def launch(self, pw):
        return pw.chromium.launch(
            channel=os.environ.get("SMF_BROWSER_CHANNEL") or None,
            headless=True,
            args=["--no-proxy-server"],
        )

    def login(self, page, app):
        page.goto(app.base)
        page.locator("[name=username]").fill("admin")
        page.locator("[name=password]").fill(PASSWORD)
        with page.expect_navigation(wait_until="domcontentloaded"):
            page.get_by_role("button", name="Anmelden", exact=False).click()

    def test_optional_playbook_real_browser_step_flow(self):
        with configured() as app, sync_playwright() as pw:
            browser = self.launch(pw)
            page = browser.new_page(viewport={"width": 1440, "height": 1000})
            errors = []
            page.on("pageerror", lambda e: errors.append(str(e)))
            self.login(page, app)
            expect(page.locator('.sidebar a[href="?route=playbooks"]')).to_have_count(0)
            page.goto(app.base + "/?route=settings")
            toggle = page.locator("form:has([name=module])")
            toggle.locator("[name=confirm]").check()
            with page.expect_navigation(wait_until="domcontentloaded"):
                toggle.get_by_role("button").click()
            page.goto(app.base + "/?route=playbooks")
            expect(page.locator('.sidebar a[href="?route=playbooks"]')).to_be_visible()
            page.locator('[data-playbook-template="lxc-dns"] a.button').click()
            page.locator("[name=node]").select_option("node-a")
            page.locator("[name=dns]").select_option("ispconfig")
            page.locator("form[method=get] button").click()
            for name, value in {
                "domain": "new.example.test",
                "name": "browser-lxc",
                "vmid": "9033",
                "cores": "2",
                "memory": "512",
                "disk": "8",
                "ip4": "192.0.2.33/24",
                "gateway4": "192.0.2.1",
                "ssh_public_key": "ssh-ed25519 QUJDREVGR0g= fixture",
            }.items():
                page.locator(f"[name={name}]").fill(value)
            page.locator("[name=bridge]").select_option("vmbr1")
            page.locator("[name=action][value=prepare]").locator("..").get_by_role(
                "button"
            ).click()
            review = page.locator("[data-playbook-review]")
            expect(review).to_be_visible()
            self.assertEqual(
                [r for r in app.writes() if r["path"].startswith("/pve/")], []
            )
            review.locator("[name=confirm]").check()
            review.get_by_role("button").click()
            run = page.locator("[data-playbook-run]")
            run.locator("[name=confirm]").check()
            run.get_by_role("button").click()
            expect(run).to_contain_text("Wartet auf Proxmox")
            run.get_by_role("button").click()
            expect(run).to_contain_text("DNS-A-Eintrag anlegen")
            run.locator("[name=confirm]").check()
            run.get_by_role("button").click()
            expect(run).to_contain_text("bestätigten Schritte sind abgeschlossen")
            page.set_viewport_size({"width": 390, "height": 844})
            self.assertTrue(
                page.evaluate("document.documentElement.scrollWidth <= innerWidth")
            )
            self.assertEqual(errors, [])
            browser.close()

    def test_bulk_filtered_review_and_task_terminal_polling(self):
        with configured() as app, sync_playwright() as pw:
            browser = self.launch(pw)
            page = browser.new_page(viewport={"width": 1440, "height": 1000})
            errors = []
            page.on("pageerror", lambda e: errors.append(str(e)))
            self.login(page, app)
            page.goto(app.base + "/?route=proxmox")
            page.locator('[data-resource-search="guest-table"]').fill("database")
            page.locator("[data-bulk-select]").click()
            expect(page.locator("[data-bulk-count]")).to_contain_text("1 sichtbare")
            page.locator("[data-bulk-review]").click()
            expect(page.locator("main")).to_contain_text("database-lxc")
            self.assertNotIn("web-vm", page.locator("main").inner_text())
            self.assertEqual(
                [r for r in app.writes() if r["path"].startswith("/pve/")], []
            )
            page.locator("main [name=confirm]").check()
            page.locator("main form button").click()
            expect(page.locator("main")).to_contain_text("Vom Provider angenommen")
            self.assertEqual(
                len([r for r in app.writes() if r["path"].startswith("/pve/")]), 1
            )
            upid = UPID.replace("vzcreate:9033", "qmstart:9010")
            app.fixture.task_running = True
            page.goto(
                app.base
                + "/?route=proxmox&view=manage&operation=task_log&node=node-a&kind=qemu&id=9010&upid="
                + upid
            )
            expect(page.locator("[data-task-state]")).to_contain_text("läuft")
            app.fixture.task_running = False
            page.locator("[data-task-refresh]").click()
            expect(page.locator("[data-task-state]")).to_contain_text(
                "erfolgreich abgeschlossen"
            )
            expect(page.locator("[data-task-poll-state]")).to_contain_text(
                "Abfragen beendet"
            )
            count = len(app.fixture.requests)
            page.wait_for_timeout(5400)
            self.assertEqual(len(app.fixture.requests), count)
            self.assertNotIn(
                "never-show-password", page.locator("[data-task-output]").inner_text()
            )
            page.set_viewport_size({"width": 390, "height": 844})
            self.assertTrue(
                page.evaluate("document.documentElement.scrollWidth <= innerWidth")
            )
            self.assertEqual(errors, [])
            browser.close()

    def test_failed_community_retry_opens_fresh_review_without_secrets(self):
        with Harness() as app, sync_playwright() as pw:
            pve_fixture(app)
            seed_catalogue(app)
            browser = self.launch(pw)
            page = browser.new_page(viewport={"width": 1440, "height": 1000})
            errors = []
            page.on("pageerror", lambda e: errors.append(str(e)))
            self.login(page, app)
            actions = []

            def intercept(route):
                from urllib.parse import parse_qs

                form = parse_qs(route.request.post_data)
                payload = json.loads(form["payload"][0])
                action = payload["action"]
                if action not in ["jobs", "retry"]:
                    return route.continue_()
                actions.append(payload)
                result = (
                    [
                        {
                            "id": "a" * 32,
                            "script_name": "Fixture installer",
                            "script_slug": "fixture",
                            "node": "node-a",
                            "state": "failed",
                        }
                    ]
                    if action == "jobs"
                    else {
                        "slug": "fixture",
                        "node": "node-a",
                        "mode": "advanced",
                        "parameters": {"ctid": "9034", "bridge": "vmbr1"},
                        "retry_of": "a" * 32,
                    }
                )
                route.fulfill(json={"success": True, "data": result})

            page.route("**view=community-api", intercept)
            page.goto(app.base + "/?route=proxmox&view=community")
            page.locator("[data-community-jobs]").get_by_role(
                "button", name="Erneut vorbereiten"
            ).click()
            modal = page.locator("#community-retry")
            expect(modal).to_be_visible()
            self.assertFalse(any(x["action"] == "retry" for x in actions))
            modal.locator("[name=confirm]").check()
            modal.get_by_role("button", name="Neuen Review öffnen").click()
            expect(page.locator("[data-community-fields] [name=ctid]")).to_have_value(
                "9034"
            )
            expect(page.locator("[data-community-fields] [name=bridge]")).to_have_value(
                "vmbr1"
            )
            for name in ["ssh_password", "private_key", "passphrase"]:
                expect(page.locator(f"#community-install [name={name}]")).to_have_value(
                    ""
                )
            expect(page.locator("[data-community-start]")).to_be_disabled()
            self.assertEqual(app.writes(), [])
            self.assertEqual(errors, [])
            browser.close()
