import json
import unittest

from workspace_fixture import Browser, Harness, hidden


def enable_opensearch(app):
    app.config["providers"]["opensearch"] = {
        "enabled": True,
        "endpoint": f"http://127.0.0.1:{app.fixture.server_port}/search",
    }
    app.config_path.write_text(json.dumps(app.config))


class AnalyticsPreviewTests(unittest.TestCase):
    def test_preview_documents_api_access_and_disabled_provider(self):
        with Harness() as app:
            enable_opensearch(app)
            anonymous = Browser(app.base)
            _, page = anonymous.request(
                "route=opensearch&view=analytics-document&document=source"
            )
            self.assertNotIn("REPLACE_WITH_VERIFIED_TENANT_ID", page)
            self.assertIn('action="?route=login"', page)
            admin = Browser(app.base)
            admin.login()
            before = len(app.fixture.requests)
            for view in ("&view=design",):
                status, page = admin.request("route=opensearch" + view)
                self.assertEqual(status, 200)
                self.assertIn('id="analytics-schema"', page)
                self.assertEqual(page.count("analytics-preview-widget"), 10)
                self.assertIn("Archivierter Architekturentwurf", page)
                self.assertNotIn('id="operation"', page)
            for document in ("source", "schema", "database", "layout"):
                status, response = admin.request(
                    "route=opensearch&view=analytics-document&document=" + document
                )
                self.assertEqual(status, 200)
                self.assertIsInstance(json.loads(response), dict)
            self.assertEqual(len(app.fixture.requests), before)
            self.assertEqual(
                admin.request(
                    "route=opensearch&view=analytics-document&document=../providers.json"
                )[0],
                404,
            )
            self.assertEqual(
                admin.request(
                    "route=opensearch&view=design", {"csrf": hidden(page, "csrf")}
                )[0],
                405,
            )
            self.assertEqual(admin.request("route=opensearch", {"csrf": "bad"})[0], 403)
            status, api = admin.request("route=opensearch&view=api")
            self.assertEqual(status, 200)
            self.assertIn('id="operation"', api)
            app.config["providers"]["opensearch"]["enabled"] = False
            app.config_path.write_text(json.dumps(app.config))
            _, disabled = admin.request("route=opensearch&view=analytics")
            self.assertNotIn('id="analytics-schema"', disabled)
            self.assertEqual(app.writes(), [])


if __name__ == "__main__":
    unittest.main()
