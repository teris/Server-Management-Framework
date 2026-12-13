import json
import subprocess
import unittest

from workspace_fixture import PHP, ROOT, Browser, Harness, hidden


class DashboardTests(unittest.TestCase):
    def test_database_query_and_export_contracts(self):
        subprocess.run(
            [PHP, "webui/tests/dashboard_contract.php"], cwd=ROOT, check=True
        )

    def test_user_state_csrf_disabled_metrics_and_connection_toggle(self):
        with Harness() as app:
            admin = Browser(app.base)
            _, page = admin.login()
            viewer = Browser(app.base)
            viewer.login("viewer")
            fields = {
                "action": "preferences",
                "preferences": json.dumps({"theme": "light"}),
            }
            self.assertEqual(
                admin.request("route=ui-state", fields | {"csrf": "bad"})[0], 403
            )
            status, state = admin.request(
                "route=ui-state", fields | {"csrf": hidden(page, "csrf")}
            )
            self.assertEqual(status, 200)
            self.assertEqual(json.loads(state)["data"]["preferences"]["theme"], "light")
            self.assertEqual(
                json.loads(viewer.request("route=ui-state")[1])["data"]["preferences"][
                    "theme"
                ],
                "dark",
            )
            _, inventory = admin.request("route=inventory&provider=proxmox")
            self.assertEqual(json.loads(inventory)["healthState"], "healthy")
            status, metrics = admin.request("route=metrics&timeframe=15m")
            self.assertEqual(status, 200)
            self.assertTrue(json.loads(metrics)["data"]["series"])
            self.assertEqual(admin.request("route=metrics&timeframe=forever")[0], 400)
            self.assertEqual(
                viewer.request("route=connections", {"csrf": hidden(page, "csrf")})[0],
                403,
            )
            _, connections = admin.request("route=connections")
            form = {
                "csrf": hidden(connections, "csrf"),
                "action": "toggle",
                "provider": "proxmox",
                "enabled": "0",
                "revision": hidden(connections, "revision"),
                "confirm": "1",
            }
            self.assertEqual(admin.request("route=connections", form)[0], 200)
            self.assertFalse(
                json.loads(app.config_path.read_text())["providers"]["proxmox"][
                    "enabled"
                ]
            )
            self.assertEqual(admin.request("route=inventory&provider=proxmox")[0], 404)
            self.assertNotIn("fixture-secret", connections)
            subprocess.run(
                [PHP, "webui/bin/collect-metrics.php"],
                cwd=ROOT,
                env=app.env,
                check=True,
                stdout=subprocess.DEVNULL,
            )
            self.assertEqual(app.writes(), [])

    def test_query_review_execute_replay_snippet_and_raw_history(self):
        with Harness(read_only=True) as app:
            admin = Browser(app.base)
            admin.login()
            route = "route=raw&tab=query"
            _, page = admin.request(route)
            plan = {
                "steps": [
                    {
                        "id": "nodes",
                        "provider": "proxmox",
                        "operation": "list_nodes",
                        "filters": [{"field": "cpu", "operator": "gt", "value": 0.1}],
                    }
                ]
            }
            fields = {
                "csrf": hidden(page, "csrf"),
                "action": "preview",
                "plan": json.dumps(plan),
            }
            before = len(app.fixture.requests)
            status, review = admin.request(route, fields)
            self.assertEqual(status, 200)
            self.assertEqual(len(app.fixture.requests), before)
            token = hidden(review, "draft_token")
            execute = {
                "csrf": hidden(review, "csrf"),
                "action": "execute",
                "draft_token": token,
                "confirm": "1",
            }
            status, result = admin.request(route, execute)
            self.assertEqual(status, 200)
            self.assertIn('id="query-result-json"', result)
            self.assertIn("node-a", result)
            after = len(app.fixture.requests)
            admin.request(route, execute)
            self.assertEqual(len(app.fixture.requests), after)
            admin.request(
                route, fields | {"action": "save_snippet", "title": "Owned runbook"}
            )
            self.assertIn("Owned runbook", admin.request(route)[1])
            viewer = Browser(app.base)
            viewer.login("viewer")
            self.assertEqual(viewer.request(route)[0], 404)
            self.assertNotIn("Owned runbook", viewer.request("route=navigation")[1])
            denied = {
                "steps": [
                    {"id": "write", "provider": "proxmox", "operation": "create_qemu"}
                ]
            }
            _, rejected = admin.request(route, fields | {"plan": json.dumps(denied)})
            self.assertNotIn('name="draft_token"', rejected)
            self.assertEqual(len(app.fixture.requests), after)
            _, raw = admin.request("route=raw")
            status, raw = admin.request(
                "route=raw",
                {
                    "csrf": hidden(raw, "csrf"),
                    "provider": "proxmox",
                    "method": "GET",
                    "endpoint": "/nodes",
                    "query": "{}",
                    "headers": "{}",
                },
            )
            self.assertEqual(status, 200)
            self.assertIn("ProviderRegistry::fromFile", raw)
            self.assertIn("curl --request GET", raw)
            self.assertNotIn("fixture-secret", raw)
            self.assertEqual(app.writes(), [])


if __name__ == "__main__":
    unittest.main()
