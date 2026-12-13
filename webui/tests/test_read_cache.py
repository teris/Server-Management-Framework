import json
import unittest

from workspace_fixture import Browser, Harness, hidden


class ReadCacheTests(unittest.TestCase):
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


if __name__ == "__main__":
    unittest.main()
