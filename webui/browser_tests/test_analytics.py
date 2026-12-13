import os
import sys
import unittest
from pathlib import Path

from playwright.sync_api import sync_playwright

sys.path.append(str(Path(__file__).resolve().parents[1] / "tests"))
from analytics_fixture import enable_analytics
from workspace_fixture import PASSWORD, Harness


class AnalyticsBrowserTests(unittest.TestCase):
    def test_widgets_modals_layout_filters_charts_and_mobile(self):
        with Harness() as app, sync_playwright() as pw:
            enable_analytics(app)
            browser = pw.chromium.launch(
                channel=os.environ.get("SMF_BROWSER_CHANNEL") or None,
                headless=True,
                args=["--no-proxy-server"],
            )
            page = browser.new_page(viewport={"width": 1440, "height": 1000})
            errors = []
            page.on("pageerror", lambda error: errors.append(str(error)))
            page.goto(app.base)
            page.locator("[name=username]").fill("admin")
            page.locator("[name=password]").fill(PASSWORD)
            with page.expect_navigation(wait_until="networkidle"):
                page.get_by_role("button", name="Anmelden", exact=False).click()
            page.goto(app.base + "/?route=opensearch")
            page.wait_for_selector(".analytics-widget")
            page.wait_for_function(
                "() => document.querySelector('[data-widget=order_kpis] .analytics-kpi strong')?.textContent.includes('150')"
            )
            self.assertEqual(page.locator(".analytics-widget").count(), 10)
            self.assertGreater(page.locator(".analytics-widget canvas").count(), 0)
            page.locator("[data-analytics-customize]").click()
            manager = page.locator("#analytics-manager")
            manager.locator("input[type=checkbox]").first.uncheck()
            manager.locator("select").nth(1).select_option("12")
            manager.locator("[data-manager-save]").click()
            page.wait_for_function(
                "() => document.querySelectorAll('.analytics-widget').length===9"
            )
            page.reload()
            page.wait_for_selector(".analytics-widget")
            self.assertEqual(page.locator(".analytics-widget").count(), 9)
            page.locator("[name=sku]").fill("SKU-A")
            page.locator("#analytics-filters button").click()
            page.wait_for_function(
                "() => document.querySelector('[data-widget=order_kpis] .analytics-kpi strong')?.textContent.includes('100')"
            )
            page.locator("[data-settings=order_kpis]").click()
            self.assertEqual(
                page.locator("#analytics-settings [name=chart]").count(), 0
            )
            page.locator("#analytics-settings [data-dialog-close]").click()
            page.locator("[data-settings=recent_price_changes]").click()
            page.locator("#analytics-settings [name=chart]").select_option("bar")
            page.locator("[data-settings-form] button").click()
            page.wait_for_function(
                "() => !!document.querySelector('[data-widget=recent_price_changes] canvas')"
            )
            page.locator("[data-settings=stock_demand_alerts]").click()
            page.locator("#analytics-settings [name=chart]").select_option("bar")
            page.locator("#analytics-settings [name=minimum_sales]").fill("1")
            page.locator("[data-settings-form] button").click()
            page.wait_for_function(
                "() => !!document.querySelector('[data-widget=stock_demand_alerts] canvas')"
            )
            page.locator("[data-settings=price_history]").click()
            page.locator("[name=skus]").fill("SKU-A")
            page.locator("[data-settings-form] button").click()
            page.wait_for_function(
                "() => !!document.querySelector('[data-widget=price_history] canvas')"
            )
            page.locator("[data-detail=catalog_distribution]").click()
            page.wait_for_selector("#analytics-detail tbody tr")
            self.assertEqual(page.locator("#analytics-detail tbody tr").count(), 100)
            page.locator("[data-detail-next]").click()
            page.wait_for_function(
                "() => document.querySelector('[data-detail-page]').textContent.endsWith('2')"
            )
            page.locator("[data-detail-search]").fill("c204")
            page.wait_for_function(
                "() => document.querySelectorAll('#analytics-detail tbody tr').length===1 && document.querySelector('#analytics-detail tbody').textContent.includes('c204')"
            )
            page.locator("#analytics-detail [data-dialog-close]").click()
            page.set_viewport_size({"width": 390, "height": 844})
            page.wait_for_timeout(250)
            self.assertTrue(
                page.evaluate("document.documentElement.scrollWidth <= innerWidth"),
                page.evaluate(
                    "() => [...document.querySelectorAll('main *')].filter(e => e.getBoundingClientRect().right > innerWidth).slice(0,12).map(e => [e.tagName,e.className,e.getBoundingClientRect().right])"
                ),
            )
            page.locator("button[name=language][value=en]").click()
            page.wait_for_load_state("networkidle")
            page.goto(app.base + "/?route=opensearch")
            page.wait_for_selector(".analytics-widget")
            self.assertTrue(
                page.get_by_role(
                    "heading", name="Analytics dashboard", exact=True
                ).is_visible()
            )
            self.assertNotIn("analytics_error_", page.locator("main").inner_text())
            self.assertEqual(errors, [])
            self.assertTrue(
                all(
                    r["method"] == "GET"
                    or r["path"].endswith(("/_search", "/_search/point_in_time"))
                    for r in app.fixture.requests
                    if r["path"].startswith("/search/")
                )
            )
            browser.close()


if __name__ == "__main__":
    unittest.main()
