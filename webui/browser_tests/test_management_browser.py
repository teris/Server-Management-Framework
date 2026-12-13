import os
import sys
import unittest
from pathlib import Path

from playwright.sync_api import sync_playwright

sys.path.append(str(Path(__file__).resolve().parents[1] / "tests"))
from ispconfig_fixture import IspconfigHarness
from test_community import seed_catalogue
from test_management import pve_fixture
from workspace_fixture import PASSWORD, Harness


class ManagementBrowserTests(unittest.TestCase):
    def browser(self, pw):
        return pw.chromium.launch(
            channel=os.environ.get("SMF_BROWSER_CHANNEL") or None,
            headless=True,
            args=["--no-proxy-server"],
        )

    def login(self, page, app):
        page.goto(app.base)
        page.locator('[name="username"]').fill("admin")
        page.locator('[name="password"]').fill(PASSWORD)
        with page.expect_navigation(wait_until="networkidle"):
            page.get_by_role("button", name="Anmelden", exact=False).click()

    def test_proxmox_modals_dynamic_network_and_review(self):
        with Harness() as app, sync_playwright() as pw:
            pve_fixture(app)
            browser = self.browser(pw)
            page = browser.new_page(viewport={"width": 1440, "height": 1000})
            errors = []
            page.on("pageerror", lambda e: errors.append(str(e)))
            self.login(page, app)
            page.goto(
                app.base
                + "/?route=proxmox&view=detail&node=node-a&kind=qemu&id=9010&tab=network"
            )
            page.locator("a[data-management-modal]").last.click()
            modal = page.locator("dialog.management-dialog[open]")
            modal.wait_for()
            modal.locator('[name="bridge"]').select_option("vmbr1")
            modal.locator('[name="vlan"]').fill("123")
            modal.get_by_role("button", name="Änderungen prüfen").click()
            modal.locator('[name="draft_token"]').wait_for(state="attached")
            self.assertIn("vmbr1", modal.inner_text())
            self.assertIn("123", modal.inner_text())
            self.assertEqual(app.writes(), [])
            modal.locator(".management-close").click()
            page.goto(app.base + "/?route=proxmox&view=create&kind=vm&target=node-a")
            self.assertIn("vmbr1", page.locator('select[name="bridge"]').inner_text())
            for name in (
                "iso",
                "cpu_type",
                "boot_order",
                "cloud_init",
                "ci_user",
                "ssh_public_key",
            ):
                self.assertEqual(
                    page.locator(f'[name="{name}"]:not([type="hidden"])').count(), 1
                )
            page.set_viewport_size({"width": 390, "height": 844})
            self.assertTrue(
                page.evaluate("document.documentElement.scrollWidth <= innerWidth")
            )
            self.assertEqual(errors, [])
            browser.close()

    def test_ispconfig_human_fields_and_mutation_modal(self):
        with IspconfigHarness() as app, sync_playwright() as pw:
            browser = self.browser(pw)
            page = browser.new_page(viewport={"width": 1440, "height": 1000})
            errors = []
            page.on("pageerror", lambda e: errors.append(str(e)))
            self.login(page, app)
            page.goto(app.base + "/?route=ispconfig&view=detail&entity=clients&id=7")
            self.assertIn("Max. Websites / Domains", page.locator("main").inner_text())
            self.assertNotIn("limit_web_domain", page.locator("main").inner_text())
            page.get_by_role("link", name="Bearbeiten", exact=True).first.click()
            modal = page.locator("dialog.management-dialog[open]")
            modal.locator('[name="limit_web_domain"]').fill("25")
            modal.get_by_role("button", name="Änderungen prüfen", exact=True).click()
            modal.locator('[name="draft_token"]').wait_for(state="attached")
            self.assertIn("25", modal.inner_text())
            modal.locator('[name="confirm"]').check()
            modal.get_by_role("button", name="Bestätigt ausführen").click()
            page.wait_for_url("**view=detail**")
            page.wait_for_selector(
                "dialog.management-dialog:not([open])", state="attached"
            )
            self.assertEqual(app.writes()[-1]["operation"], "client_update")
            self.assertEqual(
                app.writes()[-1]["payload"]["params"], {"limit_web_domain": 25}
            )
            page.set_viewport_size({"width": 390, "height": 844})
            page.get_by_role("link", name="Bearbeiten", exact=True).first.click()
            modal = page.locator("dialog.management-dialog[open]")
            modal.wait_for()
            self.assertTrue(
                page.evaluate("document.documentElement.scrollWidth <= innerWidth")
            )
            self.assertFalse(modal.locator('[name="password"]').input_value())
            self.assertEqual(errors, [])
            browser.close()

    def test_community_catalogue_and_ephemeral_access_form(self):
        with Harness() as app, sync_playwright() as pw:
            pve_fixture(app)
            seed_catalogue(app)
            browser = self.browser(pw)
            page = browser.new_page(viewport={"width": 1440, "height": 1000})
            errors = []
            page.on("pageerror", lambda e: errors.append(str(e)))
            self.login(page, app)
            page.goto(app.base + "/?route=proxmox&view=community")
            page.locator("[data-community-list] article").wait_for()
            page.get_by_role(
                "button", name="Erweitert installieren", exact=True
            ).click()
            page.locator('[data-community-fields] [name="bridge"]').select_option(
                "vmbr1"
            )
            page.locator('[data-community-fields] [name="password"]').fill(
                "transient-fixture-secret"
            )
            page.get_by_role("button", name="Änderungen prüfen", exact=True).click()
            page.locator("[data-community-plan]:not([hidden])").wait_for()
            self.assertIn("vmbr1", page.locator("[data-community-plan]").inner_text())
            self.assertNotIn(
                "transient-fixture-secret",
                page.locator("[data-community-plan]").inner_text(),
            )
            page.locator('[name="ssh_password"]').fill("transient-host-secret")
            page.locator("#community-install [data-community-close]").click()
            self.assertEqual(page.locator('[name="ssh_password"]').input_value(), "")
            page.set_viewport_size({"width": 390, "height": 844})
            self.assertTrue(
                page.evaluate("document.documentElement.scrollWidth <= innerWidth")
            )
            self.assertEqual(app.writes(), [])
            self.assertEqual(errors, [])
            browser.close()
