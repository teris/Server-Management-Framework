import os
import sys
import unittest
from pathlib import Path

from playwright.sync_api import expect, sync_playwright

sys.path.append(str(Path(__file__).resolve().parents[1] / "tests"))
from ispconfig_dns_fixture import IspDnsHarness
from workspace_fixture import PASSWORD


class IspconfigUxBrowserTests(unittest.TestCase):
    def launch(self, pw):
        return pw.chromium.launch(
            channel=os.environ.get("SMF_BROWSER_CHANNEL") or None,
            headless=True,
            args=["--no-proxy-server"],
        )

    def login(self, page, app):
        page.goto(app.base)
        page.locator("[name=username]").fill("admin")
        page.locator("[name=password]").fill(PASSWORD)
        with page.expect_navigation(wait_until="domcontentloaded"):
            page.get_by_role("button", name="Anmelden", exact=False).click()

    def test_global_search_related_pagination_scoped_links_and_mobile(self):
        with IspDnsHarness() as app, sync_playwright() as pw:
            app.fixture.clients = [
                {
                    "client_id": i + 1,
                    "company_name": f"Customer {i + 1:03}",
                    "contact_name": f"Contact {i + 1:03}",
                }
                for i in range(72)
            ]
            app.fixture.datasets = {
                "sites_ftp_user_get": [
                    {
                        "ftp_user_id": i + 1,
                        "username": f"ftp-{i + 1:03}",
                        "sys_groupid": 42,
                        "parent_domain_id": 11,
                    }
                    for i in range(72)
                ]
            }
            browser = self.launch(pw)
            page = browser.new_page(viewport={"width": 1440, "height": 1000})
            errors = []
            page.on("pageerror", lambda e: errors.append(str(e)))
            self.login(page, app)
            page.goto(app.base + "/?route=ispconfig&view=resources&entity=clients")
            search = page.locator("[data-isp-list-search]")
            search.locator("[name=search]").fill("Contact 071")
            search.get_by_role("button").click()
            expect(page.locator("#ispconfig-resources")).to_contain_text("Customer 071")
            expect(page.locator("[data-isp-pagination]")).to_contain_text("1 Treffer")
            page.goto(app.base + "/?route=ispconfig&view=detail&entity=clients&id=7")
            related = page.locator("#related-ftp")
            related.get_by_role("link", name="Weiter", exact=True).click()
            expect(related.locator("table")).to_contain_text("ftp-026")
            related.locator("[name=related_search]").fill("ftp-071")
            related.locator("form button").click()
            expect(related.locator("table")).to_contain_text("ftp-071")
            related.get_by_role(
                "link", name="Zugeordnete Ressourcenliste öffnen"
            ).click()
            page.wait_for_url("**related_from=clients**")
            expect(page.locator("main")).to_contain_text(
                "Zugeordnet zu Fixture customer"
            )
            page.set_viewport_size({"width": 390, "height": 844})
            self.assertTrue(
                page.evaluate("document.documentElement.scrollWidth <= innerWidth")
            )
            self.assertEqual(errors, [])
            self.assertEqual(app.writes(), [])
            browser.close()

    def test_dirty_modal_escape_close_review_and_full_page_navigation(self):
        with IspDnsHarness() as app, sync_playwright() as pw:
            browser = self.launch(pw)
            page = browser.new_page(viewport={"width": 1440, "height": 1000})
            errors = []
            page.on("pageerror", lambda e: errors.append(str(e)))
            self.login(page, app)
            page.goto(app.base + "/?route=ispconfig&view=detail&entity=clients&id=7")
            page.get_by_role("link", name="Bearbeiten", exact=True).first.click()
            modal = page.locator("dialog.management-dialog[open]")
            modal.locator("[name=contact_name]").fill("Changed fixture")
            expect(modal.locator("[data-unsaved-notice]")).to_be_visible()
            messages = []

            def dismiss(dialog):
                messages.append(dialog.message)
                dialog.dismiss()

            page.once("dialog", dismiss)
            modal.locator(".management-close").click()
            expect(modal).to_be_visible()
            page.once("dialog", dismiss)
            page.keyboard.press("Escape")
            expect(modal).to_be_visible()
            expect(modal.locator("[name=contact_name]")).to_have_value(
                "Changed fixture"
            )
            self.assertTrue(
                all("Ungespeicherte Änderungen" in text for text in messages)
            )
            modal.get_by_role("button", name="Änderungen prüfen", exact=True).click()
            expect(modal.locator("[name=draft_token]")).to_be_attached()
            modal.locator(".management-close").click()
            expect(modal).not_to_be_visible()
            self.assertEqual(len(messages), 2)
            page.goto(
                app.base
                + "/?route=ispconfig&view=manage&operation=edit&entity=clients&id=7"
            )
            page.locator("[name=contact_name]").fill("Another fixture")
            expect(page.locator("[data-unsaved-notice]")).to_be_visible()
            page.once("dialog", lambda dialog: dialog.accept())
            page.locator("[data-management-form] a").first.click()
            page.wait_for_url("**view=detail**")
            self.assertEqual(app.writes(), [])
            self.assertEqual(errors, [])
            browser.close()

    def test_create_domain_selected_ovh_review_confirm_and_english(self):
        with IspDnsHarness() as app, sync_playwright() as pw:
            browser = self.launch(pw)
            page = browser.new_page(viewport={"width": 1440, "height": 1000})
            errors = []
            page.on("pageerror", lambda e: errors.append(str(e)))
            self.login(page, app)
            page.goto(app.base + "/?route=ispconfig&view=resources&entity=domains")
            page.locator(
                'a[data-management-modal][href*="operation=add"][href*="entity=domains"]'
            ).click()
            modal = page.locator("dialog.management-dialog[open]")
            modal.locator("[name=domain]").fill("new.fixture.example.test")
            modal.locator("[name=dns_provider]").select_option("ovh")
            modal.get_by_role("button", name="Änderungen prüfen", exact=True).click()
            expect(modal.locator("[name=draft_token]")).to_be_attached()
            modal.locator("[name=confirm]").check()
            modal.get_by_role("button", name="Bestätigt ausführen").click()
            page.wait_for_url("**view=dns-setup**")
            expect(page.locator("[name=target]")).to_have_value("ovh")
            page.locator("[name=ipv4]").fill("192.0.2.45")
            page.locator("[name=ipv6]").fill("2001:db8::45")
            page.locator("[name=www]").check()
            page.locator("form:has([name=action][value=review]) button").click()
            expect(page.locator("[data-dns-followup] table")).to_contain_text("CNAME")
            self.assertEqual(len(app.writes()), 1)
            page.locator("main [name=confirm]").check()
            page.locator("main form button").click()
            expect(page.locator("[data-dns-followup]")).to_contain_text("DNS-Anfragen")
            self.assertTrue(
                all(r["operation"].startswith("ovh:POST:") for r in app.writes()[1:])
            )
            with page.expect_navigation(wait_until="domcontentloaded"):
                page.locator("button[name=language][value=en]").click()
            page.goto(app.base + "/?route=ispconfig&view=resources&entity=clients")
            expect(page.locator("[data-isp-pagination]")).to_contain_text("Page 1")
            self.assertEqual(errors, [])
            browser.close()
