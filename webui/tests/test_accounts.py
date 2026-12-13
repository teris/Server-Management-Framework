import json
import sqlite3
import subprocess
import unittest
from contextlib import closing

from workspace_fixture import PASSWORD, PHP, ROOT, Browser, Harness, hidden


class AccountTests(unittest.TestCase):
    def test_account_contract(self):
        subprocess.run(
            [PHP, "webui/tests/accounts_contract.php"],
            cwd=ROOT,
            check=True,
            capture_output=True,
        )

    def fields(self, page, action, **changes):
        return {
            "csrf": hidden(page, "csrf"),
            "revision": hidden(page, "revision"),
            "action": action,
            "display_name": "Test Person",
            "email": "person@example.test",
            "timezone": "Europe/Berlin",
            "role": "operator",
            "enabled": "1",
            "password": "",
            "password_confirm": "",
            "confirm": "1",
        } | changes

    def test_administrator_account_lifecycle_and_session_revocation(self):
        with Harness() as app:
            admin = Browser(app.base)
            admin.login()
            _, page = admin.request("route=users&view=create")
            form = self.fields(
                page,
                "create",
                username="sam",
                password=PASSWORD,
                password_confirm=PASSWORD,
            )
            status, _ = admin.request("route=users&view=create", form | {"confirm": ""})
            self.assertEqual(status, 200)
            users_path = app.directory / "users.json"
            self.assertNotIn("sam", json.loads(users_path.read_text()))
            status, page = admin.request("route=users&view=create", form)
            self.assertEqual(status, 200)
            self.assertIn("Benutzer gespeichert", page)
            self.assertNotIn(PASSWORD, page)
            users = json.loads(users_path.read_text())
            self.assertNotEqual(users["sam"]["password_hash"], PASSWORD)
            self.assertTrue(users["sam"]["enabled"])
            sam = Browser(app.base)
            self.assertEqual(sam.login("sam")[0], 200)
            self.assertEqual(sam.request("route=users")[0], 403)
            edit = "route=users&view=edit&user=sam"
            _, page = admin.request(edit)
            stale = self.fields(page, "update", role="viewer")
            admin.request(edit, stale)
            self.assertNotIn('class="sidebar"', sam.request()[1])
            self.assertEqual(sam.login("sam")[0], 200)
            _, page = admin.request(edit)
            admin.request(edit, self.fields(page, "update", role="viewer", enabled=""))
            self.assertEqual(sam.login("sam")[0], 401)
            _, page = admin.request(edit)
            admin.request(edit, self.fields(page, "update", role="viewer"))
            self.assertNotIn('class="sidebar"', sam.request()[1])
            self.assertEqual(sam.login("sam")[0], 200)
            _, denied = admin.request(edit, stale)
            self.assertIn("zwischenzeitlich geändert", denied)
            _, page = admin.request(edit)
            admin.request(
                edit,
                self.fields(
                    page,
                    "update",
                    role="viewer",
                    password="another-fixture-password",
                    password_confirm="another-fixture-password",
                ),
            )
            self.assertNotIn('class="sidebar"', sam.request()[1])
            delete = "route=users&view=delete&user=sam"
            _, page = admin.request(delete)
            admin.request(delete, self.fields(page, "delete", target_name="wrong"))
            self.assertIn("sam", json.loads(users_path.read_text()))
            _, page = admin.request(delete)
            admin.request(delete, self.fields(page, "delete", target_name="sam"))
            self.assertNotIn("sam", json.loads(users_path.read_text()))
            with closing(
                sqlite3.connect(app.directory / "webui.sqlite3")
            ) as connection:
                events = connection.execute(
                    "SELECT actor,provider,action,target,status FROM webui_activity WHERE target='sam' ORDER BY created_at,id"
                ).fetchall()
            self.assertCountEqual(
                [event[2] for event in events],
                [
                    "user_create",
                    "user_update",
                    "user_disable",
                    "user_enable",
                    "user_update",
                    "user_delete",
                ],
            )
            self.assertTrue(
                all(event[0] == "admin" and event[1] == "" for event in events)
            )
            self.assertEqual(app.writes(), [])

    def test_own_profile_password_and_cross_account_guards(self):
        with Harness(read_only=True) as app:
            user = Browser(app.base)
            other_session = Browser(app.base)
            user.login("viewer")
            other_session.login("viewer")
            _, page = user.request("route=profile")
            status, _ = user.request(
                "route=profile",
                self.fields(page, "profile", csrf="invalid", language="de"),
            )
            self.assertEqual(status, 403)
            _, page = user.request("route=profile")
            status, page = user.request(
                "route=profile&user=admin",
                self.fields(
                    page,
                    "profile",
                    display_name="Viewer <script>!",
                    language="en",
                    timezone="America/New_York",
                    role="admin",
                ),
            )
            self.assertEqual(status, 200)
            self.assertIn('data-timezone="America/New_York"', page)
            self.assertIn("Viewer &lt;script&gt;!", page)
            accounts = json.loads((app.directory / "users.json").read_text())
            self.assertEqual(accounts["viewer"]["role"], "viewer")
            self.assertNotIn("display_name", accounts["admin"])
            _, page = user.request("route=profile")
            status, denied = user.request(
                "route=profile",
                self.fields(
                    page,
                    "password",
                    current_password="incorrect",
                    password="new-fixture-password",
                    password_confirm="new-fixture-password",
                ),
            )
            self.assertIn("current password is incorrect", denied)
            _, page = user.request("route=profile")
            status, page = user.request(
                "route=profile",
                self.fields(
                    page,
                    "password",
                    current_password=PASSWORD,
                    password="new-fixture-password",
                    password_confirm="new-fixture-password",
                ),
            )
            self.assertEqual(status, 200)
            self.assertIn('class="sidebar"', page)
            self.assertNotIn("new-fixture-password", page)
            self.assertNotIn('class="sidebar"', other_session.request()[1])
            self.assertEqual(other_session.login("viewer")[0], 401)
            self.assertEqual(app.fixture.requests, [])

    def test_self_protection_validation_and_roles(self):
        with Harness() as app:
            admin = Browser(app.base)
            admin.login()
            route = "route=users&view=edit&user=admin"
            _, page = admin.request(route)
            before = (app.directory / "users.json").read_bytes()
            admin.request(route, self.fields(page, "update", role="viewer"))
            self.assertEqual(before, (app.directory / "users.json").read_bytes())
            _, page = admin.request("route=users&view=delete&user=admin")
            admin.request(
                "route=users&view=delete&user=admin",
                self.fields(page, "delete", target_name="admin"),
            )
            self.assertEqual(before, (app.directory / "users.json").read_bytes())
            _, page = admin.request("route=profile")
            admin.request(
                "route=profile",
                self.fields(page, "profile", email="invalid", language="de"),
            )
            self.assertEqual(before, (app.directory / "users.json").read_bytes())
            operator = Browser(app.base)
            operator.login("operator")
            self.assertEqual(operator.request("route=users")[0], 403)
            self.assertEqual(operator.request("route=profile")[0], 200)

    def test_revoke_other_sessions_preserves_actor_password_and_other_accounts(self):
        with Harness(read_only=True) as app:
            actor, other, admin = [Browser(app.base) for _ in range(3)]
            actor.login("viewer")
            other.login("viewer")
            admin.login()
            path = app.directory / "users.json"
            before = path.read_bytes()
            _, page = actor.request("route=profile")
            self.assertIn('id="sessions-form"', page)
            form = self.fields(page, "revoke_sessions")
            self.assertEqual(
                actor.request("route=profile", form | {"csrf": "bad"})[0], 403
            )
            actor.request("route=profile", form | {"confirm": ""})
            self.assertEqual(path.read_bytes(), before)
            self.assertIn('class="sidebar"', other.request("route=profile")[1])
            status, page = actor.request("route=profile&user=admin", form)
            self.assertEqual(status, 200)
            self.assertIn("Diese Sitzung bleibt angemeldet", page)
            self.assertIn('class="sidebar"', page)
            accounts, original = json.loads(path.read_text()), json.loads(before)
            self.assertNotEqual(
                accounts["viewer"]["session_version"],
                original["viewer"]["session_version"],
            )
            self.assertEqual(
                accounts["viewer"]["password_hash"], original["viewer"]["password_hash"]
            )
            self.assertEqual(accounts["admin"], original["admin"])
            self.assertNotIn('class="sidebar"', other.request("route=profile")[1])
            self.assertIn('class="sidebar"', admin.request("route=profile")[1])
            after = path.read_bytes()
            _, denied = actor.request("route=profile", form)
            self.assertIn("zwischenzeitlich geändert", denied)
            self.assertEqual(path.read_bytes(), after)
            self.assertEqual(other.login("viewer")[0], 200)
            self.assertIn('class="sidebar"', actor.request("route=profile")[1])
            with closing(
                sqlite3.connect(app.directory / "webui.sqlite3")
            ) as connection:
                events = connection.execute(
                    "SELECT actor,provider,action,target FROM webui_activity WHERE action='sessions_revoked'"
                ).fetchall()
            self.assertEqual(events, [("viewer", "", "sessions_revoked", "viewer")])
            self.assertEqual(app.fixture.requests, [])

    def test_configured_byte_policy_all_password_paths_and_existing_login(self):
        with Harness(server_env={"SMF_WEBUI_PASSWORD_MIN_LENGTH": "30"}) as app:
            admin = Browser(app.base)
            self.assertEqual(
                admin.login()[0], 200
            )  # Existing password is shorter than 30 bytes.
            _, page = admin.request("route=users&view=create")
            self.assertIn("30–72 Bytes", page)
            short = "x" * 29
            data = self.fields(
                page,
                "create",
                username="policy-user",
                password=short,
                password_confirm=short,
            )
            _, denied = admin.request("route=users&view=create", data)
            self.assertIn("30–72 Bytes", denied)
            path = app.directory / "users.json"
            self.assertNotIn("policy-user", json.loads(path.read_text()))
            unicode_password = "ä" * 15  # 15 characters, 30 UTF-8 bytes.
            admin.request(
                "route=users&view=create",
                data
                | {"password": unicode_password, "password_confirm": unicode_password},
            )
            self.assertIn("policy-user", json.loads(path.read_text()))
            _, page = admin.request("route=users&view=edit&user=viewer")
            old = path.read_bytes()
            admin.request(
                "route=users&view=edit&user=viewer",
                self.fields(
                    page,
                    "update",
                    role="viewer",
                    password=short,
                    password_confirm=short,
                ),
            )
            self.assertEqual(old, path.read_bytes())
            _, page = admin.request("route=profile")
            admin.request(
                "route=profile",
                self.fields(
                    page,
                    "password",
                    current_password=PASSWORD,
                    password=short,
                    password_confirm=short,
                ),
            )
            self.assertEqual(old, path.read_bytes())
            # CLI shares the same policy and does not change the file on failure.
            result = subprocess.run(
                [PHP, "webui/setup/create-user.php", "cli-user", "viewer"],
                cwd=ROOT,
                env=app.env,
                input=short.encode(),
                capture_output=True,
            )
            self.assertNotEqual(result.returncode, 0)
            self.assertEqual(old, path.read_bytes())
            result = subprocess.run(
                [PHP, "webui/setup/create-user.php", "cli-user", "viewer"],
                cwd=ROOT,
                env=app.env,
                input=unicode_password.encode(),
                capture_output=True,
            )
            self.assertEqual(result.returncode, 0, result.stderr)
            _, page = admin.request("route=profile")
            admin.request(
                "route=profile",
                self.fields(
                    page,
                    "password",
                    current_password=PASSWORD,
                    password=unicode_password,
                    password_confirm=unicode_password,
                ),
            )
            self.assertIn('class="sidebar"', admin.request("route=profile")[1])
            self.assertNotIn(unicode_password, page)
            self.assertEqual(app.writes(), [])

    def test_invalid_policy_keeps_recovery_and_cli_last_admin_protection(self):
        with Harness(server_env={"SMF_WEBUI_PASSWORD_MIN_LENGTH": "bad"}) as app:
            admin = Browser(app.base)
            self.assertEqual(admin.login()[0], 200)
            _, page = admin.request("route=profile")
            self.assertIn("ungültig konfiguriert", page)
            self.assertIn('id="sessions-form"', page)
            before = (app.directory / "users.json").read_bytes()
            admin.request(
                "route=profile",
                self.fields(
                    page,
                    "password",
                    current_password=PASSWORD,
                    password=PASSWORD,
                    password_confirm=PASSWORD,
                ),
            )
            self.assertEqual(before, (app.directory / "users.json").read_bytes())
            _, page = admin.request("route=profile")
            admin.request("route=profile", self.fields(page, "revoke_sessions"))
            self.assertIn('class="sidebar"', admin.request("route=profile")[1])
            before = (app.directory / "users.json").read_bytes()
            result = subprocess.run(
                [PHP, "webui/setup/create-user.php", "admin", "viewer"],
                cwd=ROOT,
                env=app.env | {"SMF_WEBUI_PASSWORD_MIN_LENGTH": "12"},
                input=PASSWORD.encode(),
                capture_output=True,
            )
            self.assertNotEqual(result.returncode, 0)
            self.assertIn(b"enabled administrator", result.stderr)
            self.assertEqual(before, (app.directory / "users.json").read_bytes())
            self.assertEqual(app.fixture.requests, [])


if __name__ == "__main__":
    unittest.main()
