import os
import sys
import unittest
from pathlib import Path

from playwright.sync_api import expect, sync_playwright

sys.path.append(str(Path(__file__).resolve().parents[1] / "tests"))
from nextcloud_fixture import NextcloudHarness
from workspace_fixture import PASSWORD


class NextcloudBrowserTests(unittest.TestCase):
    def launch(self, pw):
        return pw.chromium.launch(
            channel=os.environ.get("SMF_BROWSER_CHANNEL") or None,
            headless=True,
            args=["--no-proxy-server"],
        )

    def login(self, page, app, role="admin"):
        page.goto(app.base)
        page.locator("[name=username]").fill(role)
        page.locator("[name=password]").fill(PASSWORD)
        with page.expect_navigation(wait_until="domcontentloaded"):
            page.get_by_role("button", name="Anmelden", exact=False).click()

    def test_dashboard_tabs_search_user_group_details_mobile_and_english(self):
        with NextcloudHarness() as app, sync_playwright() as pw:
            app.fixture.users = [f"user-{i:03}" for i in range(35)]
            browser = self.launch(pw)
            page = browser.new_page(viewport={"width": 1440, "height": 1000})
            errors = []
            page.on("pageerror", lambda e: errors.append(str(e)))
            self.login(page, app)
            expect(
                page.locator("[data-provider-id=nextcloud] .provider-card-footer a")
            ).to_have_attribute("href", "?route=nextcloud&view=users")
            page.locator("[data-provider-id=nextcloud] .provider-card-footer a").click()
            expect(page.locator(".tabs [aria-current=page]")).to_have_text("Benutzer")
            page.locator("a[rel=next]").click()
            expect(page.locator("[data-nextcloud-list=users] table")).to_contain_text(
                "user-025"
            )
            page.locator("[name=search]").fill("user-034")
            page.locator("main form button").click()
            expect(page.locator("[data-nextcloud-list=users] table")).to_contain_text(
                "user-034"
            )
            page.locator("[data-nextcloud-list=users] a.table-link").click()
            expect(page.locator("[data-nextcloud-user]")).to_contain_text(
                "Display user-034"
            )
            page.locator('[data-nextcloud-user] a[href*="view=group"]').click()
            expect(page.locator("[data-nextcloud-list=group]")).to_contain_text(
                "Mitglieder von team"
            )
            page.locator('.tabs a[href*="view=groups"]').click()
            expect(page.locator(".tabs [aria-current=page]")).to_have_text("Gruppen")
            page.locator('[data-nextcloud-list=groups] a[href*="id=empty"]').click()
            expect(page.locator("[data-nextcloud-empty]")).to_contain_text(
                "keine Mitglieder"
            )
            page.set_viewport_size({"width": 390, "height": 844})
            self.assertTrue(
                page.evaluate("document.documentElement.scrollWidth <= innerWidth")
            )
            page.set_viewport_size({"width": 1440, "height": 1000})
            with page.expect_navigation(wait_until="domcontentloaded"):
                page.locator("button[name=language][value=en]").click()
            page.goto(app.base + "/?route=nextcloud&view=users")
            expect(page.locator(".tabs [aria-current=page]")).to_have_text("Users")
            self.assertNotIn("never-show-secret", page.content())
            self.assertEqual(errors, [])
            self.assertEqual(app.writes(), [])
            browser.close()

    def test_scope_error_does_not_hide_groups_and_writes_require_review_confirm(self):
        with NextcloudHarness() as app, sync_playwright() as pw:
            app.fixture.failures = {"/ocs/v2.php/cloud/users": (200, 998)}
            browser = self.launch(pw)
            page = browser.new_page(viewport={"width": 1440, "height": 1000})
            self.login(page, app, "operator")
            page.goto(app.base + "/?route=nextcloud&view=users")
            expect(page.locator("main [role=alert]")).to_contain_text(
                "Rechte zum Auflisten von Benutzern"
            )
            expect(page.locator("[data-nextcloud-empty]")).to_have_count(0)
            page.locator('.tabs a[href*="view=groups"]').click()
            expect(page.locator("[data-nextcloud-list=groups]")).to_contain_text("team")
            page.get_by_role("link", name="Gruppe anlegen", exact=True).click()
            page.locator("[name=groupid]").fill("browser-team")
            page.get_by_role("button", name="Entwurf prüfen", exact=False).click()
            expect(page.locator("[name=draft_token]")).to_be_attached()
            self.assertEqual(app.writes(), [])
            page.locator("main [name=confirm]").check()
            page.get_by_role("button", name="Ressource erstellen", exact=True).click()
            expect(page.locator("[data-wizard-success]")).to_be_visible()
            self.assertEqual(len(app.writes()), 1)
            page.locator('[data-wizard-success] a[href*="view=groups"]').click()
            expect(page.locator(".tabs [aria-current=page]")).to_have_text("Gruppen")
            browser.close()
