import json
import unittest

from workspace_fixture import CONTAINER_ID, Browser, Harness, hidden


class ReadCacheTests(unittest.TestCase):
    def test_admin_can_clear_provider_cache_without_touching_ui_state(self):
        with Harness() as app:
            admin = Browser(app.base)
            admin.login()
            endpoint = "route=inventory&provider=proxmox"
            admin.request(endpoint)
            count = len(app.fixture.requests)
            admin.request(endpoint)
            self.assertEqual(len(app.fixture.requests), count)
            _, settings = admin.request("route=settings")
            admin.request(
                "route=settings",
                {
                    "csrf": hidden(settings, "csrf"),
                    "action": "cache_clear",
                    "provider": "proxmox",
                    "confirm": "1",
                },
            )
            admin.request(endpoint)
            self.assertGreater(len(app.fixture.requests), count)
            # Preferences / UI-state remain available after SDK cache clear.
            status, body = admin.request("route=ui-state")
            self.assertEqual(status, 200)
            self.assertTrue(json.loads(body)["success"])

    def test_health_is_local_json_without_provider_secrets(self):
        with Harness() as app:
            status, body = Browser(app.base).request("route=health")
            # Harness reaches PHP via loopback; remote non-local access is covered in PHP contracts.
            self.assertEqual(status, 200)
            payload = json.loads(body)
            self.assertTrue(payload["success"])
            self.assertEqual(payload["data"]["access"], "local-only")
            self.assertNotIn("fixture-secret", body)
            self.assertNotIn("providers", payload["data"])

    def test_dashboard_never_blocks_on_providers_and_cache_is_shared(self):
        with Harness() as app:
            anonymous = Browser(app.base)
            self.assertEqual(
                anonymous.request("route=inventory&provider=proxmox")[0], 401
            )
            admin = Browser(app.base)
            admin.login()
            self.assertEqual(app.fixture.requests, [])
            endpoint = "route=inventory&provider=proxmox"
            status, body = admin.request(endpoint)
            self.assertEqual(status, 200)
            self.assertEqual(json.loads(body)["metrics"]["guests"], 2)
            self.assertNotIn("fixture-secret", body)
            count = len(app.fixture.requests)
            admin.request(endpoint)
            admin.request("route=proxmox")
            second = Browser(app.base)
            second.login("viewer")
            second.request(endpoint)
            self.assertEqual(len(app.fixture.requests), count)
            admin.request(endpoint + "&refresh=1")
            self.assertGreater(len(app.fixture.requests), count)
            count = len(app.fixture.requests)
            self.assertEqual(
                admin.request("route=inventory&provider=nextcloud")[0], 404
            )
            self.assertEqual(len(app.fixture.requests), count)
            # A different configuration revision cannot reuse old provider results.
            app.config["providers"]["proxmox"]["auth"]["token_secret"] = "updated"
            app.config_path.write_text(json.dumps(app.config))
            admin.request(endpoint)
            self.assertGreater(len(app.fixture.requests), count)

    def test_container_lists_are_cached_and_mutation_invalidates_them(self):
        with Harness() as app:
            admin = Browser(app.base)
            admin.login()
            admin.request("route=portainer")
            count = len(app.fixture.requests)
            admin.request("route=portainer")
            self.assertEqual(len(app.fixture.requests), count)
            route = "route=proxmox&view=action&action=shutdown&kind=qemu&node=node-a&id=9010"
            _, page = admin.request(route)
            admin.request(
                route,
                {
                    "csrf": hidden(page, "csrf"),
                    "intent_token": hidden(page, "intent_token"),
                    "confirm": "1",
                },
            )
            count = len(app.fixture.requests)
            admin.request("route=portainer")
            self.assertGreater(len(app.fixture.requests), count)
            self.assertEqual(len(app.writes()), 1)

    def test_portainer_container_mutation_invalidates_environment_cache(self):
        with Harness() as app:
            admin = Browser(app.base)
            admin.login()

            def lists():
                return [
                    row
                    for row in app.fixture.requests
                    if row["path"].startswith(
                        "/portainer/endpoints/1/docker/containers/json"
                    )
                ]

            admin.request("route=portainer&environment=1")
            self.assertEqual(len(lists()), 1)
            admin.request("route=portainer&environment=1")
            self.assertEqual(len(lists()), 1)
            route = (
                "route=portainer&view=action&action=shutdown&environment=1&id="
                + CONTAINER_ID
            )
            _, page = admin.request(route)
            admin.request(
                route,
                {
                    "csrf": hidden(page, "csrf"),
                    "intent_token": hidden(page, "intent_token"),
                    "confirm": "1",
                },
            )
            self.assertTrue(
                any(
                    row["method"] == "POST"
                    and row["path"].endswith("/containers/" + CONTAINER_ID + "/stop")
                    for row in app.writes()
                )
            )
            # Confirm redirect follows into a fresh list load after ReadCache::clear().
            self.assertGreaterEqual(len(lists()), 2)
            warmed = len(lists())
            admin.request("route=portainer&environment=1")
            self.assertEqual(len(lists()), warmed)

    def test_docker_container_mutation_invalidates_docker_cache(self):
        with Harness(with_docker=True) as app:
            admin = Browser(app.base)
            admin.login()

            def lists():
                return [
                    row
                    for row in app.fixture.requests
                    if row["path"].startswith("/docker/containers/json")
                ]

            status, body = admin.request("route=docker")
            self.assertEqual(status, 200)
            self.assertIn("edge-api", body)
            self.assertIn("container-table", body)
            self.assertEqual(len(lists()), 1)
            admin.request("route=docker")
            self.assertEqual(len(lists()), 1)
            route = "route=docker&view=action&action=shutdown&id=" + CONTAINER_ID
            _, page = admin.request(route)
            admin.request(
                route,
                {
                    "csrf": hidden(page, "csrf"),
                    "intent_token": hidden(page, "intent_token"),
                    "confirm": "1",
                },
            )
            self.assertTrue(
                any(
                    row["method"] == "POST"
                    and row["path"].endswith("/containers/" + CONTAINER_ID + "/stop")
                    for row in app.writes()
                )
            )
            self.assertGreaterEqual(len(lists()), 2)
            warmed = len(lists())
            admin.request("route=docker")
            self.assertEqual(len(lists()), warmed)


if __name__ == "__main__":
    unittest.main()
