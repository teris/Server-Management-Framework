import os
import sys
import unittest
from pathlib import Path

from playwright.sync_api import expect, sync_playwright

sys.path.append(str(Path(__file__).resolve().parents[1] / "tests"))
from test_management_details import detail_fixture
from workspace_fixture import PASSWORD, Harness


class GuestDetailBrowserTests(unittest.TestCase):
    def test_grouped_details_raw_keyboard_mobile_and_themes(self):
        with Harness(read_only=True) as app, sync_playwright() as pw:
            detail_fixture(app)
            browser = pw.chromium.launch(
                channel=os.environ.get("SMF_BROWSER_CHANNEL") or None,
                headless=True,
                args=["--no-proxy-server"],
            )
            page = browser.new_page(viewport={"width": 1440, "height": 1000})
            errors = []
            page.on("pageerror", lambda error: errors.append(str(error)))
            page.goto(app.base)
            page.locator('[name="username"]').fill("viewer")
            page.locator('[name="password"]').fill(PASSWORD)
            with page.expect_navigation(wait_until="domcontentloaded"):
                page.locator('form[action="?route=login"] button').click()
            for kind, vmid, key in [("qemu", 9010, "tpmstate0"), ("lxc", 9011, "mp10")]:
                page.goto(
                    app.base
                    + f"/?route=proxmox&view=detail&node=node-a&kind={kind}&id={vmid}"
                )
                expect(page.locator("[data-pve-group]")).to_have_count(6)
                expect(page.locator(f'[data-pve-key="{key}"]')).to_be_visible()
                expect(page.locator('[data-pve-live="uptime"]')).to_contain_text(
                    "1 T 1 Std 1 Min 1 Sek"
                )
                raw = page.locator(".pve-detail-raw")
                self.assertIsNone(raw.get_attribute("open"))
                raw.locator("summary").focus()
                page.keyboard.press("Enter")
                expect(raw.locator("pre").first).to_be_visible()
                self.assertNotIn("fixture-private-", page.content())
                self.assertEqual(page.locator("script:not([src])").count(), 0)
                page.locator('.tabs a[href*="tab=resources"]').click()
                expect(page.locator(f'[data-pve-key="{key}"]')).to_be_visible()
                for theme in ["light", "dark"]:
                    page.evaluate(
                        "theme => document.documentElement.dataset.theme = theme", theme
                    )
                    page.set_viewport_size({"width": 390, "height": 844})
                    self.assertTrue(
                        page.evaluate(
                            "document.documentElement.scrollWidth <= innerWidth"
                        )
                    )
                    page.locator(".pve-detail-raw summary").click()
                    self.assertTrue(
                        page.evaluate(
                            "document.documentElement.scrollWidth <= innerWidth"
                        )
                    )
                    page.set_viewport_size({"width": 1440, "height": 1000})
            self.assertEqual(errors, [])
            self.assertEqual(app.writes(), [])
            browser.close()
