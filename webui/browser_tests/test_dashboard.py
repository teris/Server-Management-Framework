import json
import os
import sys
import unittest
from pathlib import Path

from playwright.sync_api import sync_playwright

sys.path.append(str(Path(__file__).resolve().parents[1] / "tests"))
from workspace_fixture import PASSWORD, Harness


class DashboardBrowserTests(unittest.TestCase):
    def open(self, playwright, app):
        browser = playwright.chromium.launch(
            channel=os.environ.get("SMF_BROWSER_CHANNEL") or None,
            headless=True,
            args=["--no-proxy-server"],
        )
        page = browser.new_page(viewport={"width": 1440, "height": 1100})
        errors = []
        page.on("pageerror", lambda error: errors.append(str(error)))
        page.on(
            "console",
            lambda message: (
                errors.append(message.text) if message.type == "error" else None
            ),
        )
        page.goto(app.base)
        page.locator('[name="username"]').fill("admin")
        page.locator('[name="password"]').fill(PASSWORD)
        page.get_by_role("button", name="Anmelden", exact=False).click()
        page.wait_for_load_state("networkidle")
        return page, errors

    def test_widget_edit_drag_resize_persistence_theme_search_and_mobile(self):
        with Harness() as app, sync_playwright() as playwright:
            page, errors = self.open(playwright, app)
            page.wait_for_function(
                "() => typeof Chart !== 'undefined' && Chart.getChart(document.querySelector('[data-metric-chart=cpu]'))?.data.datasets.length > 0"
            )
            self.assertTrue(
                page.locator('[data-provider-health="proxmox"]').inner_text()
            )
            page.locator("[data-widget-edit]").click()
            widget = page.locator('.grid-stack-item[gs-id="cpu"]')
            old_x = widget.get_attribute("gs-x")
            handle = widget.locator(".widget-handle").bounding_box()
            page.mouse.move(handle["x"] + 50, handle["y"] + 8)
            page.mouse.down()
            page.wait_for_timeout(200)
            page.mouse.move(handle["x"] + 570, handle["y"] + 8, steps=25)
            page.wait_for_timeout(300)
            page.mouse.up()
            page.wait_for_function(
                "old => document.querySelector('.grid-stack-item[gs-id=cpu]').getAttribute('gs-x') !== old",
                arg=old_x,
            )
            self.assertNotEqual(widget.get_attribute("gs-x"), old_x)
            widget.hover()
            resize = widget.locator(".ui-resizable-se").bounding_box()
            old_h = widget.get_attribute("gs-h")
            page.mouse.move(resize["x"] + 8, resize["y"] + 8)
            page.mouse.down()
            page.wait_for_timeout(200)
            page.mouse.move(resize["x"] + 8, resize["y"] + 145, steps=15)
            page.mouse.up()
            self.assertNotEqual(widget.get_attribute("gs-h"), old_h)
            page.locator(
                '.grid-stack-item[gs-id="network"] [data-widget-remove]'
            ).click()
            page.locator("[data-widget-library]").select_option("latency")
            page.locator("[data-widget-add]").click()
            page.locator("[data-widget-save]").click()
            page.wait_for_function(
                "() => !document.querySelector('#dashboard-root').classList.contains('is-editing')"
            )
            saved = page.evaluate("async () => (await Smf.api('ui-state')).layout")
            self.assertIn("latency", [item["id"] for item in saved])
            self.assertNotIn("network", [item["id"] for item in saved])
            page.reload(wait_until="networkidle")
            self.assertEqual(
                page.locator('.grid-stack-item[gs-id="latency"]').count(), 1
            )
            page.locator("[data-theme-toggle]").click()
            page.wait_for_function(
                "() => document.documentElement.dataset.theme === 'light'"
            )
            page.reload(wait_until="networkidle")
            self.assertEqual(page.locator("html").get_attribute("data-theme"), "light")
            page.keyboard.press("Control+k")
            page.locator("#command-palette input").fill("web-vm")
            page.locator(".command-results a").first.wait_for()
            self.assertIn("web-vm", page.locator(".command-results").inner_text())
            page.keyboard.press("Escape")
            output = os.environ.get("SMF_BROWSER_OUTPUT")
            if output:
                Path(output).mkdir(parents=True, exist_ok=True)
                page.screenshot(
                    path=str(Path(output) / "dashboard-light.png"), full_page=True
                )
            page.set_viewport_size({"width": 390, "height": 844})
            self.assertTrue(
                page.evaluate("document.documentElement.scrollWidth <= innerWidth")
            )
            page.locator("[data-widget-edit]").click()
            page.locator("[data-widget-save]").click()
            page.wait_for_function(
                "() => !document.querySelector('#dashboard-root').classList.contains('is-editing')"
            )
            mobile_saved = page.evaluate(
                "async () => (await Smf.api('ui-state')).layout"
            )
            self.assertEqual(
                sorted(saved, key=lambda x: x["id"]),
                sorted(mobile_saved, key=lambda x: x["id"]),
            )
            self.assertEqual(errors, [])
            self.assertEqual(app.writes(), [])

    def test_visual_query_preview_execution_snippets_and_raw_exports(self):
        with Harness(read_only=True) as app, sync_playwright() as playwright:
            page, errors = self.open(playwright, app)
            page.goto(app.base + "/?route=raw&tab=query", wait_until="networkidle")
            page.locator("[data-step-provider]").select_option("proxmox")
            page.locator("[data-step-operation]").select_option("list_nodes")
            page.locator("[data-step-id]").fill("nodes")
            page.get_by_role("button", name="Filter hinzufügen", exact=True).click()
            page.locator("[data-filter-field]").fill("cpu")
            page.locator("[data-filter-operator]").select_option("gt")
            page.locator("[data-filter-value]").fill("0.1")
            plan = json.loads(page.locator("#query-plan").input_value())
            self.assertEqual(plan["steps"][0]["filters"][0]["value"], 0.1)
            with page.expect_navigation(wait_until="networkidle"):
                page.locator("#query-builder > button").click()
            self.assertEqual(page.locator('[name="draft_token"]').count(), 1)
            execute = page.locator('form:has([name="draft_token"])')
            execute.locator('[name="confirm"]').check()
            with page.expect_navigation(wait_until="networkidle"):
                execute.locator("button").click()
            self.assertIn("node-a", page.locator("[data-query-results]").inner_text())
            page.locator("[data-query-filter]").fill("missing-node")
            self.assertEqual(page.locator("[data-query-results] tr:visible").count(), 0)
            page.locator('[name="title"]').fill("Browser runbook")
            with page.expect_navigation(wait_until="networkidle"):
                page.locator('form:has([name="title"]) button').click()
            self.assertTrue(
                page.get_by_role("link", name="Browser runbook").is_visible()
            )
            page.goto(app.base + "/?route=raw", wait_until="networkidle")
            page.locator('[name="provider"]').select_option("proxmox")
            page.locator('[name="method"]').select_option("GET")
            page.locator('[name="endpoint"]').fill("/nodes")
            with page.expect_navigation(wait_until="networkidle"):
                page.get_by_role("button", name="Anfrage senden").click()
            self.assertIn("ProviderRegistry::fromFile", page.content())
            self.assertTrue(page.locator(".syntax-key").count())
            self.assertNotIn("fixture-secret", page.content())
            page.set_viewport_size({"width": 390, "height": 844})
            self.assertTrue(
                page.evaluate("document.documentElement.scrollWidth <= innerWidth")
            )
            self.assertEqual(errors, [])
            self.assertEqual(app.writes(), [])


if __name__ == "__main__":
    unittest.main()
