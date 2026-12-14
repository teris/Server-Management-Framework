import json
import sqlite3
import subprocess
import unittest
from contextlib import closing

from analytics_fixture import enable_analytics
from workspace_fixture import PHP, ROOT, Browser, Harness, hidden


class AnalyticsTests(unittest.TestCase):
    def setUp(self):
        self.app = Harness()
        self.config = enable_analytics(self.app)
        self.browser = Browser(self.app.base)
        _, page = self.browser.login()
        self.csrf = hidden(page, "csrf")

    def tearDown(self):
        self.app.__exit__()

    def api(self, action, **data):
        status, response = self.browser.request(
            "route=opensearch&view=analytics-api",
            {
                "csrf": self.csrf,
                "payload": json.dumps(
                    {
                        "action": action,
                        "tenant_id": "main",
                        "source_id": "shopware-main",
                        **data,
                    }
                ),
            },
        )
        return status, json.loads(response)

    def widget(self, widget, parameters=None, **data):
        status, result = self.api(
            "widget",
            widget=widget,
            filters=data.pop("filters", {}),
            parameters={} if parameters is None else parameters,
            **data,
        )
        self.assertEqual(status, 200, result)
        return result["data"]

    def test_ten_widgets_filters_and_real_empty_states(self):
        search = self.widget("search_kpis")
        self.assertEqual([x["value"] for x in search["kpis"]], [4, 50])
        orders = self.widget("order_kpis")
        self.assertEqual([x["value"] for x in orders["kpis"]], [150, 1, 150])
        status, selected = self.api(
            "widget", widget="order_kpis", filters={"sku": "SKU-A"}, parameters={}
        )
        self.assertEqual(status, 200, selected)
        self.assertEqual([x["value"] for x in selected["data"]["kpis"]], [100, 1, 100])
        for widget in [
            "top_search_terms",
            "zero_result_searches",
            "revenue_trend",
            "top_products",
            "recent_price_changes",
            "catalog_distribution",
        ]:
            self.assertTrue(self.widget(widget)["rows"], widget)
        compared = self.widget("revenue_trend", parameters={"compare_previous": True})
        self.assertEqual(len(compared["series"]), 2, compared)
        self.assertEqual(compared["series"][0]["name"], "analytics_series_current")
        self.assertEqual(compared["series"][1]["name"], "analytics_series_previous")
        self.assertTrue(compared["meta"].get("compare_previous"))
        self.assertEqual(self.widget("price_history")["message"], "sku_required")
        self.assertEqual(self.widget("stock_demand_alerts")["rows"], [])
        self.assertEqual(
            self.widget("catalog_distribution")["meta"]["total_products"], 205
        )
        self.assertNotIn("private", json.dumps(self.widget("catalog_distribution")))
        self.app.fixture.missing_datasets.add("prices")
        # A new source revision also invalidates cached metadata.
        with closing(sqlite3.connect(self.app.directory / "webui.sqlite3")) as db, db:
            db.execute("UPDATE webui_analytics_sources SET revision=revision+1")
        self.assertEqual(self.widget("recent_price_changes")["state"], "empty")
        self.app.fixture.search_forbidden = True
        with closing(sqlite3.connect(self.app.directory / "webui.sqlite3")) as db, db:
            db.execute("UPDATE webui_analytics_sources SET revision=revision+1")
        self.assertEqual(
            self.api("widget", widget="search_kpis", filters={}, parameters={})[0], 403
        )

    def test_state_conflicts_memberships_cursor_and_role_isolation(self):
        status, data = self.api("bootstrap")
        self.assertEqual(status, 200, data)
        state = data["data"]["state"]
        state["layout"][0]["enabled"] = False
        self.assertEqual(
            self.api("state_save", revision=0, layout=state["layout"], filters={})[0],
            200,
        )
        self.assertEqual(
            self.api("state_save", revision=0, layout=state["layout"], filters={})[0],
            409,
        )
        self.assertFalse(
            self.api("bootstrap")[1]["data"]["state"]["layout"][0]["enabled"]
        )
        self.assertEqual(self.api("bootstrap", tenant_id="other")[0], 403)
        self.assertEqual(self.api("source_save", source={}, confirm=False)[0], 400)
        status, page = self.api(
            "detail", widget="catalog_distribution", filters={}, parameters={}
        )
        self.assertEqual(status, 200, page)
        token = page["data"]["next"]
        self.assertTrue(token)
        self.assertNotIn("scroll", token)
        self.assertEqual(
            self.api(
                "detail",
                widget="catalog_distribution",
                filters={"sku": "X"},
                parameters={},
                cursor=token,
            )[0],
            409,
        )
        self.assertEqual(
            self.api(
                "detail",
                widget="catalog_distribution",
                filters={},
                parameters={},
                cursor=token + "x",
            )[0],
            409,
        )
        subprocess.run(
            [PHP, "webui/setup/create-user.php", "tenant", "analytics"],
            cwd=ROOT,
            env=self.app.env,
            input=b"workspace-fixture-password",
            check=True,
            capture_output=True,
        )
        self.assertEqual(
            self.api("membership_save", username="tenant", role="viewer", confirm=True)[
                0
            ],
            200,
        )
        browser = Browser(self.app.base)
        _, page = browser.login("tenant")
        csrf = hidden(page, "csrf")
        self.assertIn('id="analytics-app"', page)
        self.assertIn("role-analytics", page)
        self.assertNotIn("mode-badge", page)
        self.assertNotIn('href="?route=proxmox"', page)
        self.assertIn("?route=opensearch", page)
        for route in ["route=opensearch&view=api", "route=metrics"]:
            self.assertEqual(browser.request(route)[0], 403)
        _, settings = browser.request("route=settings")
        self.assertNotIn("Messwerterfassung", settings)
        self.assertNotIn('name="poll_interval" type="number"', settings)
        self.assertIn('type="hidden" name="poll_interval"', settings)
        _, nav = browser.request("route=navigation")
        self.assertNotIn("proxmox", nav)
        payload = {
            "action": "export_create",
            "tenant_id": "main",
            "source_id": "shopware-main",
            "widget": "catalog_distribution",
            "filters": {},
            "parameters": {},
        }
        self.assertEqual(
            browser.request(
                "route=opensearch&view=analytics-api",
                {"csrf": csrf, "payload": json.dumps(payload)},
            )[0],
            403,
        )
        self.assertEqual(
            self.api("membership_save", username="tenant", role="remove", confirm=True)[
                0
            ],
            200,
        )
        payload["action"] = "bootstrap"
        self.assertEqual(
            browser.request(
                "route=opensearch&view=analytics-api",
                {"csrf": csrf, "payload": json.dumps(payload)},
            )[0],
            403,
        )

    def test_complete_background_export_and_revocation(self):
        status, result = self.api(
            "export_create", widget="catalog_distribution", filters={}, parameters={}
        )
        self.assertEqual(status, 200, result)
        job = result["data"]["id"]
        self.assertEqual(
            self.browser.request("route=opensearch&view=analytics-export&id=" + job)[0],
            409,
        )
        subprocess.run(
            [PHP, "webui/bin/analytics-export.php"],
            cwd=ROOT,
            env=self.app.env,
            check=True,
            capture_output=True,
        )
        status, result = self.api("export_status", id=job)
        self.assertEqual(result["data"]["state"], "ready", result)
        self.assertEqual(result["data"]["rows_written"], 205)
        self.assertIsNone(result["data"]["error"])
        self.assertNotIn("private", json.dumps(result))
        status, csv = self.browser.request(
            "route=opensearch&view=analytics-export&id=" + job
        )
        self.assertEqual(status, 200)
        self.assertEqual(len(csv.splitlines()), 206)
        self.assertNotIn("private", csv)
        status, result = self.api(
            "export_create", widget="recent_price_changes", filters={}, parameters={}
        )
        job = result["data"]["id"]
        subprocess.run(
            [PHP, "webui/bin/analytics-export.php"],
            cwd=ROOT,
            env=self.app.env,
            check=True,
            capture_output=True,
        )
        _, csv = self.browser.request(
            "route=opensearch&view=analytics-export&id=" + job
        )
        self.assertIn("'=FORMULA", csv)
        self.api("membership_save", username="admin", role="remove", confirm=True)
        self.assertEqual(self.api("export_status", id=job)[0], 404)
        self.assertEqual(
            self.browser.request("route=opensearch&view=analytics-export&id=" + job)[0],
            404,
        )
        self.assertTrue(
            all(
                r["method"] == "GET"
                or r["path"].endswith(("/_search", "/_search/point_in_time"))
                for r in self.app.fixture.requests
                if r["path"].startswith("/search/")
            )
        )

    def test_csrf_disabled_and_anonymous_api(self):
        self.assertEqual(
            self.browser.request(
                "route=opensearch&view=analytics-api",
                {"csrf": "wrong", "payload": "{}"},
            )[0],
            403,
        )
        self.assertEqual(
            Browser(self.app.base).request(
                "route=opensearch&view=analytics-api",
                {"csrf": self.csrf, "payload": "{}"},
            )[0],
            401,
        )
        self.app.config["providers"]["opensearch"]["enabled"] = False
        self.app.config_path.write_text(json.dumps(self.app.config))
        self.assertEqual(self.api("bootstrap")[0], 404)

    def test_pit_replay_money_scaling_and_interrupted_export(self):
        original = self.app.fixture.search_docs["prices"][0]
        self.app.fixture.search_docs["prices"] = [
            original | {"event_id": str(i), "old_price": 0, "new_price": 5000}
            for i in range(205)
        ]
        self.config["amount_scale"] = 0.01
        with closing(sqlite3.connect(self.app.directory / "webui.sqlite3")) as db, db:
            db.execute(
                "UPDATE webui_analytics_sources SET config_json=?,revision=revision+1",
                [json.dumps(self.config)],
            )
        self.assertEqual(self.widget("order_kpis")["kpis"][0]["value"], 1.5)
        result = self.widget("recent_price_changes")
        self.assertEqual(result["rows"][0]["new_price"], 50)
        self.assertIsNone(result["rows"][0]["difference"])
        _, first = self.api(
            "detail", widget="recent_price_changes", filters={}, parameters={}
        )
        cursor = first["data"]["next"]
        _, second = self.api(
            "detail",
            widget="recent_price_changes",
            filters={},
            parameters={},
            cursor=cursor,
        )
        _, replay = self.api(
            "detail",
            widget="recent_price_changes",
            filters={},
            parameters={},
            cursor=cursor,
        )
        self.assertEqual(second["data"]["rows"], replay["data"]["rows"])
        _, job = self.api(
            "export_create", widget="recent_price_changes", filters={}, parameters={}
        )
        with closing(sqlite3.connect(self.app.directory / "webui.sqlite3")) as db, db:
            db.execute(
                "UPDATE webui_analytics_exports SET state='running' WHERE id=?",
                [job["data"]["id"]],
            )
        subprocess.run(
            [PHP, "webui/bin/analytics-export.php"],
            cwd=ROOT,
            env=self.app.env,
            check=True,
            capture_output=True,
        )
        _, status = self.api("export_status", id=job["data"]["id"])
        self.assertEqual(status["data"]["state"], "ready", status)
        self.assertEqual(status["data"]["rows_written"], 205)
        self.assertIsNone(status["data"]["error"])

    def test_failed_export_status_exposes_safe_reason_only(self):
        _, job = self.api(
            "export_create", widget="catalog_distribution", filters={}, parameters={}
        )
        with closing(sqlite3.connect(self.app.directory / "webui.sqlite3")) as db, db:
            db.execute(
                "UPDATE webui_analytics_exports SET state='failed',cursor_json=? WHERE id=?",
                [
                    json.dumps({"error": "/var/lib/smf/secret-path", "trace": "x"}),
                    job["data"]["id"],
                ],
            )
        status, result = self.api("export_status", id=job["data"]["id"])
        self.assertEqual(status, 200, result)
        self.assertEqual(result["data"]["state"], "failed")
        self.assertEqual(result["data"]["error"], "export_failed")
        self.assertNotIn("secret-path", json.dumps(result))
        self.assertNotIn("trace", json.dumps(result["data"]))


class AnalyticsContractTests(unittest.TestCase):
    def test_portable_database_and_validation_contracts(self):
        subprocess.run(
            [PHP, "webui/tests/analytics_contract.php"], cwd=ROOT, check=True
        )


if __name__ == "__main__":
    unittest.main()
