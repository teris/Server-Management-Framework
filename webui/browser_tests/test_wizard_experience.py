import http.server
import json
import os
import sys
import threading
import unittest
from pathlib import Path

from playwright.sync_api import expect, sync_playwright

sys.path.append(str(Path(__file__).resolve().parents[1] / "tests"))
from test_hosting_cloud_http import HostingCloudApi
from workspace_fixture import PASSWORD, Harness


class WizardExperienceBrowserTests(unittest.TestCase):
    def test_common_hosting_review_success_and_cached_website_search(self):
        api = http.server.ThreadingHTTPServer(("127.0.0.1", 0), HostingCloudApi)
        self.addCleanup(api.server_close)
        self.addCleanup(api.shutdown)
        threading.Thread(target=api.serve_forever, daemon=True).start()
        with Harness() as app, sync_playwright() as pw:
            for provider, path in [("ispconfig", "isp"), ("nextcloud", "cloud")]:
                app.config["providers"][provider] = {
                    "enabled": True,
                    "endpoint": f"http://127.0.0.1:{api.server_port}/{path}",
                    "auth": {"username": "fixture", "password": "fixture-password"},
                }
            app.config_path.write_text(json.dumps(app.config))
            browser = pw.chromium.launch(
                channel=os.environ.get("SMF_BROWSER_CHANNEL") or None,
                headless=True,
                args=["--no-proxy-server"],
            )
            page = browser.new_page(viewport={"width": 1440, "height": 1000})
            errors = []
            page.on("pageerror", lambda error: errors.append(str(error)))
            page.goto(app.base, wait_until="networkidle")
            page.locator("[name=username]").fill("admin")
            page.locator("[name=password]").fill(PASSWORD)
            with page.expect_navigation(wait_until="networkidle"):
                page.locator('form[action="?route=login"] button').click()
            page.goto(
                app.base + "/?route=nextcloud&view=wizard&kind=user",
                wait_until="networkidle",
            )
            for name, value in [
                ("userid", "browser-user"),
                ("display_name", "Browser User"),
                ("email", "browser@example.test"),
                ("password", "fixture-browser-user-password"),
                ("quota_gib", "5"),
            ]:
                page.locator("[name=" + name + "]").fill(value)
            page.locator("[name=groupid]").select_option("team")
            with page.expect_navigation(wait_until="networkidle"):
                page.get_by_role("button", name="Entwurf prüfen", exact=False).click()
            expect(page.locator("main h2")).to_have_text("Zusammenfassung prüfen")
            self.assertNotIn("fixture-browser-user-password", page.content())
            expect(page.locator("[aria-current=step]")).to_have_text(
                "Zusammenfassung prüfen"
            )
            page.set_viewport_size({"width": 390, "height": 844})
            self.assertTrue(
                page.evaluate("document.documentElement.scrollWidth <= innerWidth")
            )
            page.locator("[name=confirm]").check()
            with page.expect_navigation(wait_until="networkidle"):
                page.get_by_role(
                    "button", name="Ressource erstellen", exact=True
                ).click()
            expect(page.locator("[data-wizard-success]")).to_be_visible()
            expect(page.locator("[data-wizard-next]")).to_have_count(3)
            user = page.get_by_role("link", name="Benutzer ansehen", exact=True)
            self.assertIn("id=browser-user", user.get_attribute("href"))
            self.assertNotIn("fixture-browser-user-password", page.content())
            page.goto(app.base + "/?route=nextcloud", wait_until="networkidle")
            expect(page.locator("[data-wizard-success]")).to_have_count(0)
            page.goto(app.base + "/?route=ispconfig", wait_until="networkidle")
            before = len(HostingCloudApi.calls)
            page.keyboard.press("Control+k")
            page.locator("#command-palette input").fill("fixture.example.test")
            option = page.locator("#command-results [role=option]").first
            expect(option).to_contain_text("fixture.example.test")
            self.assertIn("entity=websites", option.get_attribute("href"))
            self.assertIn("id=7", option.get_attribute("href"))
            self.assertEqual(len(HostingCloudApi.calls), before)
            self.assertEqual(errors, [])
            browser.close()


if __name__ == "__main__":
    unittest.main()
