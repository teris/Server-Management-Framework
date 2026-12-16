"""Optional Playwright smoke: open fixture-enabled provider homes."""

from __future__ import annotations

import os
import sys
import unittest
from pathlib import Path

from playwright.sync_api import sync_playwright

sys.path.append(str(Path(__file__).resolve().parents[1] / "tests"))
from workspace_fixture import PASSWORD, Harness

PROVIDER_HOMES = ("proxmox", "portainer")


class ProviderHomesBrowserSmoke(unittest.TestCase):
    def test_provider_homes_open_without_page_errors(self):
        with Harness() as app, sync_playwright() as playwright:
            browser = playwright.chromium.launch(
                channel=os.environ.get("SMF_BROWSER_CHANNEL") or None,
                headless=True,
                args=["--no-proxy-server"],
            )
            page = browser.new_page(viewport={"width": 1280, "height": 900})
            errors: list[str] = []
            page.on("pageerror", lambda error: errors.append(str(error)))
            page.goto(app.base)
            page.locator('[name="username"]').fill("admin")
            page.locator('[name="password"]').fill(PASSWORD)
            page.get_by_role("button", name="Anmelden", exact=False).click()
            page.wait_for_load_state("networkidle")
            for route in PROVIDER_HOMES:
                page.goto(f"{app.base}/?route={route}")
                page.wait_for_load_state("networkidle")
                self.assertEqual(
                    page.locator("body").get_attribute("data-route"), route
                )
                self.assertTrue(page.locator(".app-footer").count() >= 1)
            browser.close()
            self.assertEqual(errors, [])


if __name__ == "__main__":
    unittest.main()
