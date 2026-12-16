import os
import sys
import unittest
from pathlib import Path

from playwright.sync_api import expect, sync_playwright

sys.path.append(str(Path(__file__).resolve().parents[1] / "tests"))
from test_management_details import detail_fixture
from workspace_fixture import PASSWORD, Harness


class GuestOverviewBrowserTests(unittest.TestCase):
    def test_cards_manual_refresh_hidden_pause_and_toggle(self):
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
            page.goto(
                app.base
                + "/?route=proxmox&view=detail&node=node-a&kind=qemu&id=9010&tab=overview"
            )
            overview = page.locator("[data-guest-overview]")
            expect(overview).to_be_visible()
            # primary + disk/network/uptime secondary cards
            expect(page.locator("[data-guest-card]")).to_have_count(4)
            expect(page.locator('[data-guest-metric="cpu"]')).to_contain_text("12,5%")
            page.locator(".guest-runtime-extra > summary").click()
            expect(page.locator("[data-guest-history-empty]")).to_be_visible()
            page.locator("[data-guest-refresh]").click()
            page.wait_for_function(
                "() => document.querySelector('[data-guest-last]')?.getAttribute('datetime')"
            )
            expect(page.locator("[data-guest-refresh-status]")).to_have_attribute(
                "data-refresh-state", "active"
            )
            before = len(app.fixture.requests)
            page.evaluate(
                """() => {
                    Object.defineProperty(document, 'hidden', {configurable: true, get: () => true});
                    document.dispatchEvent(new Event('visibilitychange'));
                }"""
            )
            expect(page.locator("[data-guest-refresh-status]")).to_have_attribute(
                "data-refresh-state", "hidden"
            )
            page.wait_for_timeout(5200)
            self.assertEqual(len(app.fixture.requests), before)
            page.evaluate(
                """() => {
                    Object.defineProperty(document, 'hidden', {configurable: true, get: () => false});
                    document.dispatchEvent(new Event('visibilitychange'));
                }"""
            )
            page.wait_for_function(
                "() => document.querySelector('[data-guest-refresh-status]')?.dataset.refreshState !== 'hidden'"
            )
            page.locator("[data-guest-auto]").click()
            expect(page.locator("[data-guest-refresh-status]")).to_have_attribute(
                "data-refresh-state", "off"
            )
            page.set_viewport_size({"width": 390, "height": 844})
            self.assertTrue(
                page.evaluate("document.documentElement.scrollWidth <= innerWidth")
            )
            self.assertEqual(errors, [])
            self.assertEqual(app.writes(), [])
            browser.close()


if __name__ == "__main__":
    unittest.main()
