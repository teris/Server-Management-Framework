import json
import unittest
from pathlib import Path

from workspace_fixture import ROOT, Browser, Harness


class RouterCharacterizationTests(unittest.TestCase):
    """HTTP characterizations for FrontController routes; must stay green across extraction."""

    def test_anonymous_and_authenticated_route_matrix(self):
        with Harness() as app:
            guest = Browser(app.base)
            self.assertEqual(guest.request("route=inventory&provider=proxmox")[0], 401)
            self.assertEqual(guest.request("route=ui-state")[0], 401)
            status, health = guest.request("route=health")
            self.assertEqual(status, 200)
            payload = json.loads(health)
            self.assertTrue(payload["success"])
            self.assertEqual(payload["data"]["access"], "local-only")

            admin = Browser(app.base)
            admin.login()
            status, body = admin.request()
            self.assertEqual(status, 200)
            self.assertIn("app-footer", body)
            status, settings = admin.request("route=settings")
            self.assertEqual(status, 200)
            self.assertIn('name="action" value="ui_preferences"', settings)
            status, raw = admin.request("route=raw")
            self.assertEqual(status, 200)
            self.assertIn('id="raw-form"', raw)
            # Single-instance types keep the stable type id as card/API key.
            status, inv = admin.request("route=inventory&provider=proxmox")
            self.assertEqual(status, 200)
            self.assertEqual(json.loads(inv)["provider"], "proxmox")
            status, runtime = admin.request("route=inventory&provider=proxmox:default")
            self.assertEqual(status, 200)
            self.assertEqual(json.loads(runtime)["provider"], "proxmox")
            status, missing = admin.request("route=does-not-exist")
            self.assertEqual(status, 404)

            viewer = Browser(app.base)
            viewer.login("viewer")
            self.assertEqual(viewer.request("route=raw")[0], 404)
            self.assertEqual(viewer.request("route=settings")[0], 200)

    def test_front_controller_entrypoint_exists(self):
        index = (Path(ROOT) / "webui/public/index.php").read_text(encoding="utf-8")
        self.assertTrue(
            "FrontController::run" in index
            or "route=health" in index
            or "WebUiHealth" in index,
            "entrypoint must keep health routing via FrontController or index",
        )
        if "FrontController::run" in index:
            self.assertIn("bootstrap.php", index)
            self.assertLess(len(index.splitlines()), 20)
            controller = (Path(ROOT) / "webui/src/Core/FrontController.php").read_text(
                encoding="utf-8"
            )
            self.assertIn("routeId === 'health'", controller)
            self.assertIn("routeId === 'inventory'", controller)


if __name__ == "__main__":
    unittest.main()
