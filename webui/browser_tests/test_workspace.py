import os
import sys
import unittest
from pathlib import Path

from playwright.sync_api import sync_playwright

sys.path.append(str(Path(__file__).resolve().parents[1] / "tests"))
from workspace_fixture import PASSWORD, Harness


class WorkspaceBrowserTests(unittest.TestCase):
    def test_connections_check_duplicate_export_and_individual_session(self):
        with Harness() as app, sync_playwright() as playwright:
            browser = self.browser(playwright)
            context = browser.new_context(viewport={"width": 1440, "height": 1000})
            page = context.new_page()
            errors = []
            page.on("pageerror", lambda error: errors.append(str(error)))
            self.login(page, app)
            page.goto(app.base + "/?route=connections", wait_until="networkidle")
            card = page.locator('[data-connection="proxmox:default"]')
            with page.expect_navigation(wait_until="networkidle"):
                card.get_by_role("button", name="Verbindung prüfen", exact=True).click()
            self.assertIn(
                "HTTP 200", card.locator("[data-connection-health]").inner_text()
            )
            duplicate = card.locator(".connection-duplicate-form")
            duplicate.locator("..").locator("summary").click()
            duplicate.locator("[name=confirm]").check()
            with page.expect_navigation(wait_until="networkidle"):
                duplicate.get_by_role(
                    "button", name="Als Entwurf duplizieren", exact=True
                ).click()
            self.assertEqual(page.locator("[name=auth_token_secret]").input_value(), "")
            self.assertEqual(page.locator("[name=auth_token_id]").input_value(), "")
            self.assertNotIn("fixture-secret", page.content())
            page.goto(app.base + "/?route=connections", wait_until="networkidle")
            export = page.locator('form[action*="download=1"]')
            export.locator("..").locator("summary").click()
            export.locator("[name=confirm]").check()
            with page.expect_download() as downloaded:
                export.get_by_role(
                    "button", name="Maskierte Konfiguration herunterladen"
                ).click()
            self.assertEqual(
                downloaded.value.suggested_filename, "smf-providers-redacted.json"
            )
            text = Path(downloaded.value.path()).read_text()
            self.assertNotIn("fixture-secret", text)
            self.assertIn("***REDACTED***", text)
            other_context = browser.new_context()
            other = other_context.new_page()
            self.login(other, app)
            page.goto(app.base + "/?route=profile", wait_until="networkidle")
            row = page.locator("#active-sessions [data-session-current=false]")
            self.assertEqual(row.count(), 1)
            row.locator("[name=confirm]").check()
            with page.expect_navigation(wait_until="networkidle"):
                row.get_by_role("button", name="Sitzung beenden", exact=True).click()
            self.assertEqual(page.locator("#active-sessions tbody tr").count(), 1)
            other.goto(app.base + "/?route=profile", wait_until="networkidle")
            self.assertEqual(other.locator(".sidebar").count(), 0)
            page.set_viewport_size({"width": 390, "height": 844})
            for route in ["profile", "connections", "setup&provider=proxmox", "config"]:
                page.goto(app.base + "/?route=" + route, wait_until="networkidle")
                self.assertTrue(
                    page.evaluate("document.documentElement.scrollWidth <= innerWidth")
                )
            self.assertEqual(errors, [])
            self.assertEqual(app.writes(), [])
            browser.close()

    def test_account_management_and_personal_profile(self):
        with Harness() as app, sync_playwright() as playwright:
            browser = self.browser(playwright)
            page = browser.new_page(viewport={"width": 1440, "height": 1000})
            errors = []
            page.on("pageerror", lambda error: errors.append(str(error)))
            self.login(page, app)
            page.get_by_role(
                "link", name="Benutzerverwaltung", exact=False
            ).first.click()
            matrix = page.locator("#permissions-matrix")
            self.assertEqual(matrix.locator("thead th").count(), 5)
            self.assertEqual(matrix.locator("tbody tr").count(), 6)
            self.assertIn("Nicht erlaubt", matrix.inner_text())
            page.get_by_role("link", name="Benutzer anlegen", exact=False).click()
            page.locator('[name="username"]').fill("browser-user")
            page.locator('[name="display_name"]').fill("Browser Test")
            page.locator('[name="email"]').fill("browser@example.test")
            page.locator('[name="role"]').select_option("operator")
            page.locator('[name="password"]').fill("browser-only-password")
            page.locator('[name="password_confirm"]').fill("browser-only-password")
            page.locator('[name="confirm"]').check()
            with page.expect_navigation(wait_until="networkidle"):
                page.get_by_role(
                    "button", name="Benutzer speichern", exact=True
                ).click()
            self.assertIn("browser-user", page.locator("#users-table").inner_text())
            self.assertNotIn("browser-only-password", page.content())
            page.goto(app.base + "/?route=profile", wait_until="networkidle")
            page.locator('#profile-form [name="display_name"]').fill("Test Admin")
            page.locator('#profile-form [name="email"]').fill("admin@example.test")
            page.locator('#profile-form [name="timezone"]').select_option(
                "America/New_York"
            )
            page.locator('#profile-form [name="language"]').select_option("en")
            with page.expect_navigation(wait_until="networkidle"):
                page.get_by_role("button", name="Profil speichern", exact=True).click()
            self.assertEqual(page.locator("h1").inner_text(), "My profile")
            self.assertEqual(
                page.locator("html").get_attribute("data-timezone"), "America/New_York"
            )
            self.assertIn("Test Admin", page.locator(".sidebar-footer").inner_text())
            other_context = browser.new_context()
            other = other_context.new_page()
            self.login(other, app)
            page.locator('#sessions-form [name="confirm"]').check()
            with page.expect_navigation(wait_until="networkidle"):
                page.get_by_role(
                    "button", name="End all other sessions", exact=True
                ).click()
            self.assertIn("This session remains signed in", page.inner_text("main"))
            self.assertEqual(page.locator(".sidebar").count(), 1)
            other.goto(app.base + "/?route=profile", wait_until="networkidle")
            self.assertEqual(other.locator(".sidebar").count(), 0)
            self.assertEqual(other.locator('[name="username"]').count(), 1)
            other_context.close()
            page.set_viewport_size({"width": 390, "height": 844})
            for route in (
                "profile",
                "users",
                "users&view=create",
                "users&view=edit&user=browser-user",
            ):
                page.goto(app.base + "/?route=" + route, wait_until="networkidle")
                self.assertTrue(
                    page.evaluate("document.documentElement.scrollWidth <= innerWidth")
                )
            output = os.environ.get("SMF_BROWSER_OUTPUT")
            if output:
                page.screenshot(
                    path=str(Path(output) / "user-management-mobile.png"),
                    full_page=True,
                )
                page.goto(app.base + "/?route=profile", wait_until="networkidle")
                page.screenshot(
                    path=str(Path(output) / "profile-mobile.png"), full_page=True
                )
            self.assertEqual(errors, [])
            self.assertEqual(app.writes(), [])
            browser.close()

    def login(self, page, app):
        page.goto(app.base, wait_until="networkidle")
        page.locator('[name="username"]').fill("admin")
        page.locator('[name="password"]').fill(PASSWORD)
        with page.expect_navigation(wait_until="networkidle"):
            page.get_by_role("button", name="Anmelden", exact=False).click()

    def browser(self, playwright):
        return playwright.chromium.launch(
            channel=os.environ.get("SMF_BROWSER_CHANNEL") or None,
            headless=True,
            args=["--no-proxy-server"],
        )

    def test_inventory_connection_and_resource_wizards(self):
        with Harness() as app, sync_playwright() as playwright:
            browser = self.browser(playwright)
            page = browser.new_page(viewport={"width": 1440, "height": 1000})
            errors = []
            page.on("pageerror", lambda error: errors.append(str(error)))
            self.login(page, app)
            self.assertIn("Deine Infrastruktur", page.locator("h1").text_content())
            output = os.environ.get("SMF_BROWSER_OUTPUT")
            if output:
                Path(output).mkdir(parents=True, exist_ok=True)
                page.screenshot(
                    path=str(Path(output) / "workspace-desktop.png"), full_page=True
                )
            page.goto(app.base + "/?route=proxmox", wait_until="networkidle")
            self.assertEqual(
                page.locator("#guest-table [data-resource-row]").count(), 2
            )
            search = page.locator('[data-resource-search="guest-table"]')
            search.fill("web-vm")
            self.assertEqual(
                page.locator("#guest-table [data-resource-row]:visible").count(), 1
            )
            search.fill("")
            page.locator(
                '[data-resource-filters="guest-table"] [data-kind="lxc"]'
            ).click()
            self.assertEqual(
                page.locator("#guest-table [data-resource-row]:visible").count(), 1
            )
            page.goto(
                app.base + "/?route=proxmox&view=create&kind=vm",
                wait_until="networkidle",
            )
            page.locator('[name="target"]').select_option("node-a")
            with page.expect_navigation(wait_until="networkidle"):
                page.get_by_role("button", name="Weiter", exact=False).click()
            page.locator('[name="name"]').fill("browser-vm")
            page.locator('[name="vmid"]').fill("9020")
            page.locator('[name="storage"]').select_option("local-lvm")
            page.locator('[name="bridge"]').select_option("vmbr0")
            page.locator('[name="iso"]').select_option("local:iso/debian.iso")
            with page.expect_navigation(wait_until="networkidle"):
                page.get_by_role("button", name="Entwurf prüfen", exact=False).click()
            self.assertEqual(app.writes(), [])
            page.locator('[name="confirm"]').check()
            with page.expect_navigation(wait_until="networkidle"):
                page.get_by_role(
                    "button", name="Ressource erstellen", exact=True
                ).click()
            self.assertEqual(len(app.writes()), 1)
            self.assertIn(
                "angenommen", page.locator("[data-wizard-success]").text_content()
            )
            self.assertEqual(page.locator("[data-wizard-next]").count(), 3)
            self.assertTrue(page.locator("[data-wizard-success]").is_visible())

            page.goto(app.base + "/?route=portainer", wait_until="networkidle")
            self.assertEqual(
                page.locator("#container-table [data-resource-row]").count(), 1
            )
            page.keyboard.press("Control+k")
            page.locator("#command-palette input").fill("api-web")
            page.wait_for_function(
                "() => document.querySelector('#command-results')?.textContent.includes('api-web')"
            )
            self.assertIn(
                "Bestand aus Cache", page.locator("#command-results").inner_text()
            )
            self.assertIn(
                "view=detail",
                page.locator("#command-results [role=option]").first.get_attribute(
                    "href"
                ),
            )
            page.keyboard.press("Escape")
            self.assertIn("web-stack", page.content())
            page.goto(
                app.base + "/?route=setup&provider=proxmox", wait_until="networkidle"
            )
            self.assertNotIn("fixture-secret", page.content())
            with page.expect_navigation(wait_until="networkidle"):
                page.get_by_role(
                    "button", name="Verbindung prüfen", exact=False
                ).click()
            self.assertIn(
                "Verbindung geprüft",
                page.get_by_role(
                    "heading", name="Verbindung geprüft", exact=False
                ).text_content(),
            )
            page.locator('[name="confirm"]').check()
            with page.expect_navigation(wait_until="networkidle"):
                page.get_by_role(
                    "button", name="Verbindung speichern", exact=True
                ).click()
            self.assertIn(
                "Verbindung gespeichert",
                page.locator('main .alert.success[role="status"]').text_content(),
            )
            with page.expect_navigation(wait_until="networkidle"):
                page.locator('button[name="language"][value="en"]').click()
            self.assertEqual(page.locator("html").get_attribute("lang"), "en")
            self.assertIn("Your infrastructure", page.locator("h1").text_content())
            self.assertEqual(errors, [])
            browser.close()

    def test_mobile_layout_and_read_only_controls(self):
        with Harness(read_only=True) as app, sync_playwright() as playwright:
            browser = self.browser(playwright)
            page = browser.new_page(viewport={"width": 390, "height": 844})
            self.login(page, app)
            for route in (
                "",
                "route=proxmox",
                "route=portainer",
                "route=setup",
                "route=settings",
            ):
                page.goto(app.base + "/?" + route, wait_until="networkidle")
                self.assertTrue(
                    page.evaluate(
                        "document.documentElement.scrollWidth <= window.innerWidth"
                    )
                )
            page.goto(
                app.base + "/?route=proxmox&view=detail&kind=qemu&node=node-a&id=9010",
                wait_until="networkidle",
            )
            self.assertTrue(
                page.get_by_role("button", name="Starten", exact=True).is_disabled()
            )
            self.assertTrue(
                page.get_by_role("button", name="Löschen", exact=True).is_disabled()
            )
            page.goto(app.base + "/?route=raw", wait_until="networkidle")
            page.locator("#raw-method").select_option("DELETE")
            self.assertTrue(
                page.locator("#raw-form")
                .get_by_role("button", name="Anfrage senden")
                .is_disabled()
            )
            self.assertEqual(app.writes(), [])
            output = os.environ.get("SMF_BROWSER_OUTPUT")
            if output:
                page.goto(app.base, wait_until="networkidle")
                page.screenshot(
                    path=str(Path(output) / "workspace-mobile.png"), full_page=True
                )
            browser.close()


if __name__ == "__main__":
    unittest.main()
