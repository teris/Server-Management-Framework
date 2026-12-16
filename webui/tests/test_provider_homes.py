"""HTTP smoke matrix for enabled provider home routes (fixture)."""

from __future__ import annotations

import unittest

from workspace_fixture import Browser, Harness

# Homes available when the matching provider is enabled in the harness config.
FIXTURE_HOMES = ("proxmox", "portainer")
OPTIONAL_DOCKER_HOME = "docker"


class ProviderHomeSmokeTests(unittest.TestCase):
    def test_enabled_provider_homes_render(self):
        with Harness(with_docker=True) as app:
            admin = Browser(app.base)
            admin.login()
            for route in (*FIXTURE_HOMES, OPTIONAL_DOCKER_HOME):
                status, body = admin.request(f"route={route}")
                self.assertEqual(status, 200, route)
                self.assertIn("app-footer", body)
                self.assertIn(f'data-route="{route}"', body)

            # Unconfigured providers render a disabled empty-state (no API calls).
            status, disabled = admin.request("route=ovh")
            self.assertEqual(status, 200)
            self.assertIn('data-disabled-provider="ovh"', disabled)

            guest = Browser(app.base)
            status, guest_page = guest.request("route=proxmox")
            self.assertEqual(status, 200)
            self.assertIn('name="username"', guest_page)
            self.assertEqual(
                guest.request("route=inventory&provider=proxmox:default")[0], 401
            )

    def test_manifest_and_scaffold_files_present(self):
        from pathlib import Path

        root = Path(__file__).resolve().parents[1]
        template = root / "src" / "Modules" / "_template"
        for relative in (
            "module.json",
            "routes.php",
            "controller.php",
            "view.php",
            "lang/de.xml",
            "lang/en.xml",
        ):
            self.assertTrue((template / relative).is_file(), relative)
        self.assertTrue((root / "bin" / "create-module.php").is_file())
        self.assertTrue((root / "src" / "Core" / "FrontController.php").is_file())


if __name__ == "__main__":
    unittest.main()
