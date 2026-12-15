import json
import unittest

from workspace_fixture import Browser, Harness, hidden


class AuditTests(unittest.TestCase):
    def test_admin_audit_filters_export_and_redaction(self):
        with Harness() as app:
            admin = Browser(app.base)
            admin.login()
            status, page = admin.request("route=audit")
            self.assertEqual(status, 200)
            self.assertTrue("Audit" in page or "audit" in page.lower())
            self.assertTrue("Job" in page or "job" in page.lower())
            # Write a redacted audit row via cache clear (admin mutate).
            _, settings = admin.request("route=settings")
            admin.request(
                "route=settings",
                {
                    "csrf": hidden(settings, "csrf"),
                    "action": "cache_clear",
                    "provider": "all",
                    "confirm": "1",
                },
            )
            status, audit = admin.request("route=audit&provider=")
            self.assertEqual(status, 200)
            self.assertNotIn("fixture-secret", audit)
            status, csv = admin.request("route=audit&export=csv")
            self.assertEqual(status, 200)
            self.assertIn("actor", csv)
            self.assertNotIn("fixture-secret", csv)
            status, payload = admin.request("route=audit&export=json")
            self.assertEqual(status, 200)
            data = json.loads(payload)
            self.assertIsInstance(data, list)
            viewer = Browser(app.base)
            viewer.login("viewer")
            self.assertEqual(viewer.request("route=audit")[0], 403)

    def test_favorites_pin_in_navigation(self):
        with Harness() as app:
            admin = Browser(app.base)
            admin.login()
            _, page = admin.request()
            csrf = hidden(page, "csrf")
            status, body = admin.request(
                "route=ui-state",
                {
                    "csrf": csrf,
                    "action": "favorite_pin",
                    "provider": "proxmox",
                    "label": "Pinned VM",
                    "url": "?route=proxmox&view=detail&node=node-a&kind=qemu&id=9010",
                },
            )
            self.assertEqual(status, 200, body)
            status, nav = admin.request("route=navigation&q=Pinned")
            self.assertEqual(status, 200)
            payload = json.loads(nav)
            self.assertTrue(payload["success"])
            titles = [row["title"] for row in payload["data"]]
            self.assertIn("Pinned VM", titles)


if __name__ == "__main__":
    unittest.main()
