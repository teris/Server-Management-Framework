import html
import json
import subprocess
import unittest

from nextcloud_fixture import NextcloudHarness
from workspace_fixture import PHP, ROOT, Browser, hidden


class NextcloudWorkspaceTests(unittest.TestCase):
    def test_native_scope_projection_links_and_cache_contract(self):
        subprocess.run(
            [PHP, "webui/tests/nextcloud_contract.php"],
            cwd=ROOT,
            check=True,
            capture_output=True,
        )

    def test_tabs_scope_isolation_search_paging_and_detail_links(self):
        with NextcloudHarness() as app:
            app.fixture.users = [f"user-{i:03}" for i in range(56)]
            app.fixture.groups = [f"team-{i:03}" for i in range(35)]
            user = Browser(app.base)
            user.login("viewer")
            for kind in ["users", "groups"]:
                before = len(app.fixture.requests)
                status, page = user.request("route=nextcloud&view=" + kind)
                self.assertEqual(status, 200)
                self.assertIn('aria-current="page"', page)
                self.assertIn('rel="next"', page)
                calls = app.fixture.requests[before:]
                self.assertEqual(len(calls), 1)
                self.assertEqual(calls[0]["path"], "/ocs/v2.php/cloud/" + kind)
                self.assertEqual(calls[0]["query"]["limit"], ["26"])
                self.assertNotIn("view=wizard", page)
                _, next_page = user.request(
                    "route=nextcloud&view=" + kind + "&offset=25"
                )
                self.assertIn(
                    ("user" if kind == "users" else "team") + "-025", next_page
                )
                _, filtered = user.request(
                    "route=nextcloud&view=" + kind + "&search=034"
                )
                self.assertIn(
                    ("user" if kind == "users" else "team") + "-034", filtered
                )
                self.assertNotIn('rel="next"', filtered)
                self.assertIn('value="034"', filtered)
            before = len(app.fixture.requests)
            _, page = user.request("route=nextcloud&view=user&id=alice")
            self.assertIn("Display alice", page)
            self.assertIn("view=group", html.unescape(page))
            self.assertNotIn("never-show-secret", page)
            self.assertEqual(len(app.fixture.requests) - before, 1)
            _, group = user.request("route=nextcloud&view=group&id=team")
            self.assertIn("Mitglieder von team", group)
            self.assertIn("view=user", html.unescape(group))
            self.assertEqual(app.writes(), [])

    def test_empty_malformed_http_ocs_scope_errors_and_independent_overview(self):
        with NextcloudHarness() as app:
            user = Browser(app.base)
            user.login()
            app.fixture.users = []
            app.fixture.groups = []
            for view in ["users", "groups", "group&id=empty"]:
                _, page = user.request("route=nextcloud&view=" + view + "&refresh=1")
                self.assertIn("data-nextcloud-empty", page)
                self.assertNotIn('role="alert"', page)
            _, page = user.request("route=nextcloud&view=users&search=missing")
            self.assertIn("Keine Treffer", page)
            app.fixture.failures = {"/ocs/v2.php/cloud/users": (200, 998)}
            _, page = user.request("route=nextcloud&view=users&refresh=1")
            self.assertIn("fehlen die Rechte zum Auflisten von Benutzern", page)
            self.assertNotIn("data-nextcloud-empty", page)
            self.assertNotIn("never-show-server-secret", page)
            app.fixture.groups = ["team"]
            _, page = user.request("route=nextcloud&view=groups&refresh=1")
            self.assertIn("team", page)
            self.assertNotIn('role="alert"', page)
            _, page = user.request("route=nextcloud&refresh=1")
            self.assertIn("31.0.8", page)
            self.assertIn("team", page)
            self.assertIn("fehlen die Rechte zum Auflisten von Benutzern", page)
            app.fixture.failures = {"/ocs/v2.php/cloud/groups": (403, 403)}
            _, page = user.request("route=nextcloud&view=groups&refresh=1")
            self.assertIn("fehlen die Rechte zum Auflisten von Gruppen", page)
            app.fixture.failures = {}
            app.fixture.malformed = True
            _, page = user.request("route=nextcloud&view=users&refresh=1")
            self.assertIn("unerwartetes Datenformat", page)
            self.assertNotIn("data-nextcloud-empty", page)

    def test_readonly_wizard_confirm_csrf_replay_and_disabled_module(self):
        for read_only in [False, True]:
            with NextcloudHarness(read_only=read_only) as app:
                user = Browser(app.base)
                user.login("operator")
                route = "route=nextcloud&view=wizard&kind=group"
                _, page = user.request(route)
                _, review = user.request(
                    route,
                    {
                        "csrf": hidden(page, "csrf"),
                        "action": "review",
                        "groupid": "new-team",
                    },
                )
                self.assertEqual(app.writes(), [])
                data = {
                    "csrf": hidden(review, "csrf"),
                    "action": "commit",
                    "draft_token": hidden(review, "draft_token"),
                }
                user.request(route, data)
                self.assertEqual(app.writes(), [])
                self.assertEqual(
                    user.request(route, data | {"confirm": "1", "csrf": "bad"})[0], 403
                )
                _, page = user.request(route, data | {"confirm": "1"})
                self.assertEqual(len(app.writes()), 0 if read_only else 1)
                if not read_only:
                    self.assertIn("view=groups", html.unescape(page))
                    user.request(route, data | {"confirm": "1"})
                    self.assertEqual(len(app.writes()), 1)
                viewer = Browser(app.base)
                viewer.login("viewer")
                self.assertEqual(viewer.request(route)[0], 403)
                _, page = user.request("route=nextcloud&view=users")
                self.assertEqual(
                    user.request(
                        "route=nextcloud&view=users", {"csrf": hidden(page, "csrf")}
                    )[0],
                    405,
                )
                self.assertEqual(
                    user.request("route=nextcloud&view=user&id=../")[0], 400
                )
                app.config["providers"]["nextcloud"]["enabled"] = False
                app.config_path.write_text(json.dumps(app.config), encoding="utf-8")
                self.assertEqual(user.request("route=nextcloud&view=users")[0], 404)
                self.assertNotIn(
                    'href="?route=nextcloud"', user.request("route=profile")[1]
                )

    def test_dashboard_card_and_health_matrix_link_to_users(self):
        with NextcloudHarness() as app:
            user = Browser(app.base)
            user.login()
            status, body = user.request("route=inventory&provider=nextcloud")
            self.assertEqual(status, 200)
            data = json.loads(body)
            for part in ["card", "health", "issues"]:
                if data.get(part):
                    self.assertIn("view=users", html.unescape(data[part]))
            self.assertEqual(app.writes(), [])
