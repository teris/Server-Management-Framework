import os
import re
import sys
import unittest
from pathlib import Path

from playwright.sync_api import expect, sync_playwright

sys.path.append(str(Path(__file__).resolve().parents[1] / "tests"))
from workspace_fixture import PASSWORD, Harness


class CommandPaletteBrowserTests(unittest.TestCase):
    def test_keyboard_mobile_and_theme(self):
        with Harness() as app, sync_playwright() as pw:
            browser = pw.chromium.launch(
                channel=os.environ.get("SMF_BROWSER_CHANNEL") or None,
                headless=True,
                args=["--no-proxy-server"],
            )
            page = browser.new_page(viewport={"width": 1280, "height": 800})
            errors = []
            page.on("pageerror", lambda error: errors.append(str(error)))
            page.goto(app.base)
            page.locator("[name=username]").fill("admin")
            page.locator("[name=password]").fill(PASSWORD)
            with page.expect_navigation(wait_until="networkidle"):
                page.get_by_role("button", name="Anmelden", exact=False).click()
            page.keyboard.press("Control+k")
            dialog = page.locator("#command-palette")
            expect(dialog).to_be_visible()
            page.keyboard.press("Escape")
            expect(dialog).to_be_hidden()
            page.locator("[data-help-open]").first.click()
            help_dialog = page.locator("#keyboard-help")
            expect(help_dialog).to_be_visible()
            page.keyboard.press("Escape")
            expect(help_dialog).to_be_hidden()
            expect(page.locator("[data-provider-status]").first).to_be_attached()
            page.set_viewport_size({"width": 390, "height": 844})
            page.locator("[data-sidebar-open]").click()
            expect(page.locator("body.sidebar-open")).to_be_visible()
            page.locator(".sidebar [data-command-open]").click()
            expect(dialog).to_be_visible()
            page.keyboard.press("Escape")
            page.locator(".topbar [data-theme-toggle]").click()
            expect(page.locator("html")).to_have_attribute("data-theme", "light")
            self.assertEqual(errors, [])
            browser.close()

    def test_actions_open_confirmation_pages_without_executing(self):
        with Harness() as app, sync_playwright() as pw:
            browser = pw.chromium.launch(
                channel=os.environ.get("SMF_BROWSER_CHANNEL") or None,
                headless=True,
                args=["--no-proxy-server"],
            )
            page = browser.new_page(viewport={"width": 1280, "height": 800})
            errors = []
            page.on("pageerror", lambda error: errors.append(str(error)))
            page.goto(app.base)
            page.locator("[name=username]").fill("admin")
            page.locator("[name=password]").fill(PASSWORD)
            with page.expect_navigation(wait_until="networkidle"):
                page.get_by_role("button", name="Anmelden", exact=False).click()
            writes = len(app.writes())
            page.keyboard.press("Control+k")
            dialog = page.locator("#command-palette")
            expect(dialog).to_be_visible()
            page.locator("#command-palette input").fill("cache")
            action = dialog.locator("a[data-kind=action]")
            expect(action).to_have_count(1)
            expect(action.locator(".command-action-badge")).to_have_text("Aktion")
            expect(action).to_have_attribute(
                "href", re.compile(r"route=settings.*tab=data.*#cache-settings")
            )
            expect(dialog.locator("[role=group][aria-label=Aktionen]")).to_have_count(1)
            page.keyboard.press("Enter")
            page.wait_for_url(re.compile(r"route=settings.*tab=data"))
            expect(page.locator("#cache-settings")).to_be_visible()
            self.assertEqual(len(app.writes()), writes)
            self.assertEqual(errors, [])
            browser.close()


if __name__ == "__main__":
    unittest.main()
