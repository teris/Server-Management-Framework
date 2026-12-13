import os
import sys
import time
import unittest
from pathlib import Path

from playwright.sync_api import expect, sync_playwright

sys.path.append(str(Path(__file__).resolve().parents[1] / "tests"))
from test_management import pve_fixture
from workspace_fixture import PASSWORD, Harness


class ShellDashboardBrowserTests(unittest.TestCase):
    def open(self, pw, app):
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
        return browser, page, errors

    def test_context_recent_history_keyboard_mobile_and_themes(self):
        with Harness() as app, sync_playwright() as pw:
            pve_fixture(app)
            browser, page, errors = self.open(pw, app)
            detail = (
                app.base
                + "/?route=proxmox&view=detail&node=node-a&kind=qemu&id=9010&tab=resources"
            )
            page.goto(detail, wait_until="networkidle")
            self.assertIn("VM 9010", page.locator(".topbar-title").inner_text())
            self.assertIn("Ressourcen", page.title())
            expect(page.locator(".breadcrumbs [aria-current=page]")).to_have_text(
                "Ressourcen"
            )
            page.goto(app.base + "/?route=settings", wait_until="networkidle")
            opener = page.locator(".topbar [data-command-open]")
            opener.click()
            recent = page.get_by_role("group", name="Zuletzt besucht", exact=True)
            expect(recent).to_contain_text("VM 9010")
            page.keyboard.press("ArrowDown")
            expect(page.locator("#command-palette [aria-selected=true]")).to_have_count(
                1
            )
            self.assertTrue(
                page.locator("#command-palette input").get_attribute(
                    "aria-activedescendant"
                )
            )
            with page.expect_navigation(wait_until="networkidle"):
                page.keyboard.press("Enter")
            self.assertIn("view=detail", page.url)
            page.goto(detail + "&token=never-persist-fixture", wait_until="networkidle")
            history = page.evaluate(
                "Object.keys(sessionStorage).filter(key=>key.startsWith('smf.recent.')).map(key=>sessionStorage.getItem(key))"
            )
            self.assertNotIn("never-persist-fixture", str(history))
            page.goto(app.base + "/?route=settings", wait_until="networkidle")
            opener = page.locator(".topbar [data-command-open]")
            opener.click()
            page.locator("#command-palette input").fill("no-such-fixture-entry")
            expect(page.locator(".command-results")).to_contain_text("Keine passenden")
            page.keyboard.press("ArrowDown")
            page.keyboard.press("Escape")
            expect(page.locator("#command-palette")).not_to_be_visible()
            expect(opener).to_be_focused()
            with page.expect_navigation(wait_until="networkidle"):
                page.locator("button[name=language][value=en]").click()
            page.keyboard.press("Control+k")
            expect(
                page.get_by_role("group", name="Recently visited", exact=True)
            ).to_contain_text("9010")
            page.keyboard.press("Escape")
            page.locator("[data-theme-toggle]").click()
            expect(page.locator("[data-theme-toggle]")).to_have_attribute(
                "aria-pressed", "true"
            )
            self.assertEqual(page.locator("html").get_attribute("data-theme"), "light")
            contrast = page.evaluate("""() => {
                const css=getComputedStyle(document.documentElement);
                function luminance(hex){hex=hex.trim().slice(1);if(hex.length===3)hex=hex.split('').map(x=>x+x).join('');const rgb=hex.match(/../g).map(x=>parseInt(x,16)/255).map(x=>x<=.04045?x/12.92:((x+.055)/1.055)**2.4);return .2126*rgb[0]+.7152*rgb[1]+.0722*rgb[2];}
                const a=luminance(css.getPropertyValue('--muted')),b=luminance(css.getPropertyValue('--surface'));return (Math.max(a,b)+.05)/(Math.min(a,b)+.05);
            }""")
            self.assertGreaterEqual(contrast, 4.5)
            page.set_viewport_size({"width": 390, "height": 844})
            expect(page.locator("#main-sidebar")).to_have_attribute("inert", "")
            drawer = page.locator("[data-sidebar-open]")
            drawer.click()
            expect(drawer).to_have_attribute("aria-expanded", "true")
            expect(page.locator("#main-sidebar")).to_have_attribute("role", "dialog")
            self.assertTrue(page.locator(".app-shell").evaluate("el=>el.inert"))
            page.locator(".sidebar-footer a").focus()
            page.keyboard.press("Tab")
            expect(page.locator(".sidebar-brand .brand")).to_be_focused()
            page.keyboard.press("Escape")
            expect(drawer).to_be_focused()
            expect(drawer).to_have_attribute("aria-expanded", "false")
            self.assertFalse(page.locator(".app-shell").evaluate("el=>el.inert"))
            self.assertTrue(
                page.evaluate("document.documentElement.scrollWidth <= innerWidth")
            )
            drawer.click()
            page.locator(".sidebar-search").click()
            expect(page.locator("#command-palette")).to_be_visible()
            page.keyboard.press("Escape")
            expect(drawer).to_be_focused()
            with page.expect_navigation(wait_until="networkidle"):
                page.locator('form[action="?route=logout"] button').click()
            self.assertEqual(
                page.evaluate(
                    "Object.keys(sessionStorage).filter(k=>k.startsWith('smf.recent.')).length"
                ),
                0,
            )
            self.assertEqual(errors, [])
            self.assertEqual(app.writes(), [])
            browser.close()

    def test_problem_filter_alert_links_pause_and_stale_series(self):
        with Harness() as app, sync_playwright() as pw:
            browser, page, errors = self.open(pw, app)
            page.wait_for_function(
                "() => Chart.getChart(document.querySelector('[data-metric-chart=cpu]'))?.data.datasets.length > 0"
            )
            page.wait_for_function(
                "() => !document.querySelector('[data-dashboard-refresh]').disabled"
            )
            check = page.locator(
                ".grid-stack-item[gs-id=providers] [data-problems-only]"
            )
            check.check()
            expect(page.locator("[data-provider-id=proxmox]")).not_to_be_visible()
            expect(page.locator("[data-provider-id=portainer]")).to_be_visible()
            expect(
                page.locator(".grid-stack-item[gs-id=issues] [data-problems-only]")
            ).to_be_checked()
            page.evaluate("() => Smf.savePreferences({cpu_alert:1})")
            page.locator("[data-dashboard-refresh]").click()
            expect(page.locator("[data-threshold-alerts] a").first).to_have_attribute(
                "href", "?route=proxmox"
            )
            expect(page.locator("[data-provider-id=proxmox]")).to_be_visible()
            page.wait_for_function(
                "() => !document.querySelector('[data-dashboard-refresh]').disabled"
            )
            before = len(app.fixture.requests)
            page.evaluate(
                "Object.defineProperty(document,'hidden',{configurable:true,value:true});document.dispatchEvent(new Event('visibilitychange'))"
            )
            expect(page.locator("[data-dashboard-refresh-status]")).to_have_attribute(
                "data-refresh-state", "hidden"
            )
            page.wait_for_timeout(5200)
            self.assertEqual(len(app.fixture.requests), before)
            page.evaluate(
                "Object.defineProperty(document,'hidden',{configurable:true,value:false});document.dispatchEvent(new Event('visibilitychange'))"
            )
            page.wait_for_function(
                "() => !document.querySelector('[data-dashboard-refresh]').disabled"
            )
            page.locator("[data-widget-edit]").click()
            expect(page.locator("[data-dashboard-refresh-status]")).to_have_attribute(
                "data-refresh-state", "editing"
            )
            page.locator("[data-widget-cancel]").click()
            page.locator("[data-dashboard-auto]").click()
            expect(page.locator("[data-dashboard-refresh-status]")).to_have_attribute(
                "data-refresh-state", "off"
            )
            page.route(
                "**/?route=metrics*",
                lambda route: route.fulfill(
                    status=503, json={"success": False, "error": "Fixture unavailable"}
                ),
            )
            page.locator("[data-dashboard-refresh]").click()
            expect(
                page.locator(".grid-stack-item[gs-id=cpu] [data-metric-coverage]")
            ).to_contain_text("zuletzt geladene Historie")
            self.assertTrue(
                page.evaluate(
                    "Chart.getChart(document.querySelector('[data-metric-chart=cpu]')).data.datasets.length > 0"
                )
            )
            page.unroute("**/?route=metrics*")
            payload = {
                "success": True,
                "data": {
                    "series": [],
                    "from": int(time.time()) - 3600,
                    "to": int(time.time()),
                    "coverage": {
                        "proxmox": {"partial": True, "sampled": 0, "total": 1}
                    },
                    "alerts": [],
                },
            }
            page.route("**/?route=metrics*", lambda route: route.fulfill(json=payload))
            page.locator("[data-dashboard-refresh]").click()
            expect(
                page.locator(".grid-stack-item[gs-id=cpu] [data-chart-empty]")
            ).to_contain_text("Abfragen sind unvollständig")
            expect(
                page.locator(".grid-stack-item[gs-id=cpu] [data-metric-coverage]")
            ).to_contain_text("Teilweise Abdeckung")
            page.unroute("**/?route=metrics*")
            page.route(
                "**/?route=inventory&provider=proxmox*",
                lambda route: route.fulfill(status=503, json={"error": "fixture"}),
            )
            page.locator("[data-dashboard-refresh]").click()
            expect(
                page.locator("[data-provider-id=proxmox] [data-provider-read-error]")
            ).to_be_visible()
            self.assertEqual(errors, [])
            self.assertEqual(app.writes(), [])
            browser.close()
