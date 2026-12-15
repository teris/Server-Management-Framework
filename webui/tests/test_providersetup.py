import json
import subprocess
import unittest

from workspace_fixture import PASSWORD, PHP, ROOT, Browser, Harness


class ProviderSetupTests(unittest.TestCase):
    def test_contract(self):
        subprocess.run(
            [PHP, "webui/tests/providersetup_contract.php"],
            cwd=ROOT,
            check=True,
            capture_output=True,
        )

    def test_catalog_auto_vs_manual(self):
        with Harness() as app:
            admin = Browser(app.base)
            admin.login()
            _, page = admin.request("route=providersetup")
            self.assertIn("data-provider-setup=", page)
            self.assertIn('data-automation="ready"', page)
            self.assertIn("opensearch", page)
            self.assertIn("docker", page)
            _, open_page = admin.request("route=providersetup&provider=opensearch")
            self.assertIn('data-setup-auto="1"', open_page)
            _, ovh_page = admin.request("route=providersetup&provider=ovh")
            self.assertIn("data-setup-auto-blocked", ovh_page)
            _, le_pick = admin.request(
                "route=providersetup&provider=letsencrypt&path=manual"
            )
            self.assertIn("data-setup-variant=", le_pick)
            self.assertIn("certbot", le_pick.lower())
            self.assertIn("ssh", le_pick.lower())
            self.assertIn("sentry", le_pick.lower())
            _, le_page = admin.request(
                "route=providersetup&provider=letsencrypt&path=manual&variant=certbot_local"
            )
            self.assertIn("apt-get install", le_page)
            self.assertIn("certbot", le_page.lower())
            self.assertIn("winget install", le_page)
            _, docker_pick = admin.request(
                "route=providersetup&provider=docker&path=manual"
            )
            self.assertIn("data-setup-variant=", docker_pick)
            _, docker_manual = admin.request(
                "route=providersetup&provider=docker&path=manual&variant=tcp_tls"
            )
            self.assertIn("2376", docker_manual)
            _, le_provider = admin.request("route=providersetup&provider=letsencrypt")
            self.assertIn("data-setup-variant=", le_provider)
            _, bind_page = admin.request(
                "route=providersetup&provider=proxmox&path=bind"
            )
            self.assertIn(
                "route=setup",
                bind_page + admin.request("route=setup&provider=proxmox")[1],
            )

        with Harness() as app:
            app.config["providers"]["proxmox"]["enabled"] = False
            app.config_path.write_text(json.dumps(app.config))
            admin = Browser(app.base)
            admin.login()
            _, page = admin.request("route=providersetup&provider=opensearch")
            self.assertIn("data-setup-auto-blocked", page)
            self.assertNotIn('data-setup-auto="1"', page)
            _, auto = admin.request(
                "route=providersetup&provider=opensearch&path=automate"
            )
            self.assertIn("data-setup-auto-blocked", auto)

        with Harness(read_only=True) as app:
            admin = Browser(app.base)
            admin.login()
            _, catalog = admin.request("route=providersetup")
            self.assertIn("data-provider-setup", catalog)
            _, form_page = admin.request(
                "route=providersetup&provider=opensearch&path=automate"
            )
            self.assertIn("data-setup-auto", form_page)

    def test_browser_smoke_catalog(self):
        try:
            from playwright.sync_api import sync_playwright
        except ImportError:
            self.skipTest("playwright not installed")
        with Harness() as app:
            with sync_playwright() as pw:
                browser = pw.chromium.launch(headless=True)
                page = browser.new_page()
                page.goto(app.base)
                page.locator("[name=username]").fill("admin")
                page.locator("[name=password]").fill(PASSWORD)
                page.locator('form[action="?route=login"] button').click()
                page.goto(app.base + "/?route=providersetup")
                page.wait_for_selector("[data-provider-setup]")
                self.assertGreaterEqual(
                    page.locator("[data-provider-setup]").count(), 9
                )
                browser.close()


if __name__ == "__main__":
    unittest.main()
