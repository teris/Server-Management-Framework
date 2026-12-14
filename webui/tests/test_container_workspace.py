import unittest

from workspace_fixture import CONTAINER_ID, Browser, Harness, hidden


class ContainerWorkspaceTests(unittest.TestCase):
    def test_portainer_environment_switch_persists_and_lists_containers(self):
        with Harness() as app:
            admin = Browser(app.base)
            admin.login()
            status, body = admin.request("route=portainer&environment=1")
            self.assertEqual(status, 200)
            self.assertIn("environment-grid", body)
            self.assertIn("api-web", body)
            self.assertIn("web-stack", body)
            self.assertIn("kind=stack", body)
            status, again = admin.request("route=portainer")
            self.assertEqual(status, 200)
            self.assertIn("api-web", again)
            self.assertIn("environment=1", again)
            detail = "route=portainer&view=detail&environment=1&id=" + CONTAINER_ID
            status, page = admin.request(detail)
            self.assertEqual(status, 200)
            self.assertIn("fixture-log", page)
            self.assertIn("Container-Protokolle", page)
            self.assertIn("Herunterfahren", page)

    def test_docker_list_detail_logs_and_read_only_blocks_actions(self):
        with Harness(with_docker=True, read_only=True) as app:
            admin = Browser(app.base)
            admin.login()
            status, body = admin.request("route=docker")
            self.assertEqual(status, 200)
            self.assertIn("edge-api", body)
            status, detail = admin.request(
                "route=docker&view=detail&id=" + CONTAINER_ID
            )
            self.assertEqual(status, 200)
            self.assertIn("fixture-log", detail)
            self.assertIn("disabled", detail)
            route = "route=docker&view=action&action=shutdown&id=" + CONTAINER_ID
            status, page = admin.request(route)
            self.assertEqual(status, 200)
            status, blocked = admin.request(
                route,
                {
                    "csrf": hidden(page, "csrf"),
                    "intent_token": hidden(page, "intent_token"),
                    "confirm": "1",
                },
            )
            self.assertEqual(status, 200)
            self.assertEqual(app.writes(), [])
            self.assertIn("Lesemodus", blocked)

    def test_portainer_stack_create_links_resource_wizard(self):
        with Harness() as app:
            admin = Browser(app.base)
            admin.login()
            _, body = admin.request("route=portainer&environment=1")
            self.assertIn("view=create&amp;kind=stack&amp;target=1", body)
            status, wizard = admin.request(
                "route=portainer&view=create&kind=stack&target=1"
            )
            self.assertEqual(status, 200)
            self.assertIn('name="name"', wizard)


if __name__ == "__main__":
    unittest.main()
