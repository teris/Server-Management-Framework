import os
import sys
import unittest
from pathlib import Path

from playwright.sync_api import sync_playwright

sys.path.append(str(Path(__file__).resolve().parents[1] / "tests"))
from ispconfig_fixture import IspconfigHarness
from workspace_fixture import PASSWORD


class IspconfigBrowserTests(unittest.TestCase):
    def test_customer_domain_service_drilldown_and_mobile(self):
        with IspconfigHarness() as app, sync_playwright() as pw:
            browser = pw.chromium.launch(
                channel=os.environ.get("SMF_BROWSER_CHANNEL") or None,
                headless=True,
                args=["--no-proxy-server"],
            )
            page = browser.new_page(viewport={"width": 1440, "height": 1000})
            errors = []
            page.on("pageerror", lambda error: errors.append(str(error)))
            page.goto(app.base)
            page.locator('[name="username"]').fill("admin")
            page.locator('[name="password"]').fill(PASSWORD)
            with page.expect_navigation(wait_until="networkidle"):
                page.get_by_role("button", name="Anmelden", exact=False).click()
            self.assertIn("5 s", page.locator("[data-dashboard-auto]").inner_text())
            page.goto(
                app.base + "/?route=ispconfig&view=resources&entity=websites",
                wait_until="networkidle",
            )
            with page.expect_navigation(wait_until="networkidle"):
                page.locator("#hosting-websites a").first.click()
            self.assertIn("PHP / SSI", page.locator("main").inner_text())
            self.assertIn("Let’s Encrypt", page.locator("main").inner_text())
            self.assertIn("PHP 8.3", page.locator("main").inner_text())
            with page.expect_navigation(wait_until="networkidle"):
                page.locator("#isp-related-ftp a").first.click()
            self.assertIn("fixture-ftp", page.locator("h2").first.inner_text())
            self.assertIn(
                "/var/www/clients/client7/web11", page.locator("main").inner_text()
            )
            page.goto(
                app.base + "/?route=ispconfig&view=resources&entity=clients",
                wait_until="networkidle",
            )
            self.assertNotIn(
                "Gesperrt / beendet", page.locator("#ispconfig-resources").inner_text()
            )
            with page.expect_navigation(wait_until="networkidle"):
                page.get_by_role("link", name="Fixture customer", exact=True).click()
            self.assertIn("fixture_db", page.locator("main").inner_text())
            self.assertIn(
                "mail@fixture.example.test", page.locator("main").inner_text()
            )
            self.assertNotIn("never-show-secret", page.content())
            self.assertNotIn("never-show-finance", page.content())
            output = os.environ.get("SMF_BROWSER_OUTPUT")
            if output:
                Path(output).mkdir(parents=True, exist_ok=True)
                page.screenshot(
                    path=str(Path(output) / "ispconfig-customer-details.png"),
                    full_page=True,
                )
            page.set_viewport_size({"width": 390, "height": 844})
            for entity, identifier in (
                ("clients", 7),
                ("websites", 11),
                ("mailboxes", 81),
                ("zones", 201),
            ):
                page.goto(
                    app.base
                    + f"/?route=ispconfig&view=detail&entity={entity}&id={identifier}",
                    wait_until="networkidle",
                )
                self.assertTrue(
                    page.evaluate("document.documentElement.scrollWidth <= innerWidth")
                )
            with page.expect_navigation(wait_until="networkidle"):
                page.locator('button[name="language"][value="en"]').click()
            page.goto(
                app.base + "/?route=ispconfig&view=detail&entity=websites&id=11",
                wait_until="networkidle",
            )
            self.assertIn("PHP / SSI / runtime", page.locator("main").inner_text())
            self.assertIn(
                "Credentials, private keys", page.locator("main").inner_text()
            )
            self.assertEqual(errors, [])
            self.assertEqual(app.writes(), [])
            browser.close()


if __name__ == "__main__":
    unittest.main()
