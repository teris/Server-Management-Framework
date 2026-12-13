import os
import sys
import unittest
from pathlib import Path

from playwright.sync_api import sync_playwright

sys.path.append(str(Path(__file__).resolve().parents[1] / "tests"))
from workspace_fixture import PASSWORD, Harness


class AnalyticsPreviewBrowserTests(unittest.TestCase):
    def test_visible_preview_downloads_english_and_mobile(self):
        with Harness() as app, sync_playwright() as pw:
            app.config["providers"]["opensearch"] = {
                "enabled": True,
                "endpoint": f"http://127.0.0.1:{app.fixture.server_port}/search",
            }
            import json

            app.config_path.write_text(json.dumps(app.config))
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
            page.goto(
                app.base + "/?route=opensearch&view=design", wait_until="networkidle"
            )
            self.assertEqual(page.locator(".analytics-preview-widget").count(), 10)
            self.assertTrue(
                page.get_by_text("Entwurf / Vorschau", exact=True).first.is_visible()
            )
            page.locator("#analytics-schema details summary").first.click()
            self.assertIn("VARCHAR(64)", page.locator("#analytics-schema").inner_text())
            with page.expect_download() as downloaded:
                page.get_by_role("link", name="Datenbankmodell", exact=False).click()
            self.assertEqual(
                downloaded.value.suggested_filename, "analytics-database.proposed.json"
            )
            page.set_viewport_size({"width": 390, "height": 844})
            self.assertTrue(
                page.evaluate("document.documentElement.scrollWidth <= innerWidth")
            )
            with page.expect_navigation(wait_until="networkidle"):
                page.locator('button[name="language"][value="en"]').click()
            page.goto(
                app.base + "/?route=opensearch&view=design", wait_until="networkidle"
            )
            self.assertTrue(
                page.get_by_text("Design / preview", exact=True).first.is_visible()
            )
            self.assertIn(
                "Archived architecture proposal", page.locator("main").inner_text()
            )
            self.assertEqual(errors, [])
            self.assertEqual(app.writes(), [])
            browser.close()


if __name__ == "__main__":
    unittest.main()
