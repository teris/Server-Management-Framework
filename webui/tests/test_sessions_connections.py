import json
import sqlite3
import subprocess
import time
import unittest
from contextlib import closing

from workspace_fixture import PHP, ROOT, Browser, Harness, hidden


class SessionsConnectionsTests(unittest.TestCase):
    def rows(self, app, query, parameters=()):
        with closing(sqlite3.connect(app.directory / "webui.sqlite3")) as db:
            return db.execute(query, parameters).fetchall()

    def test_contract(self):
        subprocess.run(
            [PHP, "webui/tests/sessions_connections_contract.php"],
            cwd=ROOT,
            check=True,
            capture_output=True,
        )

    def test_owned_session_revoke_expiry_logout_and_forgery(self):
        with Harness(read_only=True) as app:
            actor, target, kept, outsider = [Browser(app.base) for _ in range(4)]
            actor.login("viewer")
            own = self.rows(
                app, "SELECT id FROM webui_sessions WHERE username='viewer'"
            )[0][0]
            target.login("viewer")
            target_id = next(
                row[0]
                for row in self.rows(
                    app, "SELECT id FROM webui_sessions WHERE username='viewer'"
                )
                if row[0] != own
            )
            kept.login("viewer")
            outsider.login("operator")
            foreign = self.rows(
                app, "SELECT id FROM webui_sessions WHERE username='operator'"
            )[0][0]
            _, page = actor.request("route=profile")
            self.assertEqual(page.count('data-session-current="false"'), 2)
            self.assertIn('data-session-current="true"', page)
            form = {
                "csrf": hidden(page, "csrf"),
                "action": "revoke_session",
                "session_key": target_id,
                "confirm": "1",
            }
            self.assertEqual(
                actor.request("route=profile", form | {"csrf": "bad"})[0], 403
            )
            actor.request("route=profile", form | {"confirm": ""})
            self.assertIn('class="sidebar"', target.request("route=profile")[1])
            self.assertIn(
                "gehört nicht",
                actor.request("route=profile", form | {"session_key": foreign})[1],
            )
            self.assertIn(
                "Abmelden",
                actor.request("route=profile", form | {"session_key": own})[1],
            )
            _, page = actor.request("route=profile&user=operator", form)
            self.assertIn("ausgewählte Sitzung", page)
            self.assertNotIn('class="sidebar"', target.request("route=profile")[1])
            self.assertIn('class="sidebar"', kept.request("route=profile")[1])
            self.assertIn('class="sidebar"', outsider.request("route=profile")[1])
            self.assertEqual(
                self.rows(
                    app,
                    "SELECT actor,action,target FROM webui_activity WHERE action='session_revoked'",
                ),
                [("viewer", "session_revoked", "viewer")],
            )
            self.assertIn("nicht mehr aktiv", actor.request("route=profile", form)[1])
            with closing(sqlite3.connect(app.directory / "webui.sqlite3")) as db:
                db.execute(
                    "UPDATE webui_sessions SET last_seen=? WHERE username='viewer' AND id<>?",
                    (int(time.time()) - 1801, own),
                )
                db.commit()
            self.assertNotIn('class="sidebar"', kept.request("route=profile")[1])
            _, page = actor.request("route=profile")
            actor.request("route=logout", {"csrf": hidden(page, "csrf")})
            self.assertEqual(
                self.rows(app, "SELECT id FROM webui_sessions WHERE id=?", (own,)), []
            )
            self.assertEqual(app.fixture.requests, [])

    def test_check_card_persistence_toggle_disabled_and_conflict(self):
        with Harness() as app:
            admin = Browser(app.base)
            admin.login()
            _, page = admin.request("route=connections")
            form = {
                "csrf": hidden(page, "csrf"),
                "action": "test",
                "provider": "proxmox",
                "instance": "default",
                "revision": hidden(page, "revision"),
            }
            before = len(app.fixture.requests)
            self.assertEqual(
                admin.request("route=connections", form | {"csrf": "bad"})[0], 403
            )
            self.assertEqual(len(app.fixture.requests), before)
            _, page = admin.request("route=connections", form)
            self.assertIn("Antwortzeit", page)
            self.assertIn("HTTP 200", page)
            self.assertIn("HTTP 200", admin.request("route=connections")[1])
            saved = self.rows(
                app,
                "SELECT setting_value FROM webui_settings WHERE setting_key='connection-check:proxmox:default'",
            )[0][0]
            self.assertNotIn("fixture-secret", saved)
            original = app.config_path.read_bytes()
            toggle = form | {
                "action": "toggle",
                "enabled": "0",
                "instance": "default",
            }
            admin.request("route=connections", toggle)
            self.assertEqual(app.config_path.read_bytes(), original)
            admin.request("route=connections", toggle | {"confirm": "1"})
            self.assertEqual(
                admin.request("route=proxmox")[0], 200
            )  # Empty-state route only.
            before = len(app.fixture.requests)
            _, page = admin.request("route=connections")
            disabled = form | {
                "revision": hidden(page, "revision"),
                "instance": "default",
            }
            self.assertIn(
                "deaktiviert", admin.request("route=connections", disabled)[1]
            )
            self.assertEqual(len(app.fixture.requests), before)
            self.assertIn("Prüfung veraltet", page)
            self.assertIn(
                "zwischenzeitlich",
                admin.request("route=connections", toggle | {"confirm": "1"})[1],
            )
            proxmox = json.loads(app.config_path.read_text())["providers"]["proxmox"]
            self.assertFalse(proxmox["instances"]["default"]["enabled"])

    def test_redacted_export_editor_syntax_and_mask_retention(self):
        with Harness() as app:
            admin = Browser(app.base)
            admin.login()
            viewer = Browser(app.base)
            viewer.login("viewer")
            _, page = admin.request("route=config")
            self.assertNotIn("fixture-secret", page)
            self.assertNotIn("fixture-api-key", page)
            export = "route=config&download=1"
            self.assertEqual(admin.request(export)[0], 405)
            _, other = viewer.request("route=profile")
            self.assertEqual(
                viewer.request(export, {"csrf": hidden(other, "csrf"), "confirm": "1"})[
                    0
                ],
                403,
            )
            self.assertEqual(
                admin.request(export, {"csrf": "bad", "confirm": "1"})[0], 403
            )
            self.assertEqual(
                admin.request(export, {"csrf": hidden(page, "csrf")})[0], 400
            )
            _, download = admin.request(
                export, {"csrf": hidden(page, "csrf"), "confirm": "1"}
            )
            masked = json.loads(download)
            self.assertEqual(
                masked["providers"]["proxmox"]["instances"]["default"]["auth"][
                    "token_secret"
                ],
                "***REDACTED***",
            )
            self.assertNotIn("fixture-secret", download)
            original = app.config_path.read_bytes()
            form = {
                "csrf": hidden(page, "csrf"),
                "revision": hidden(page, "revision"),
                "confirm": "1",
                "configuration": '{\n "providers": {\n "proxmox": invalid-secret-value\n}}',
            }
            _, denied = admin.request("route=config", form)
            self.assertIn("Zeile 3", denied)
            self.assertNotIn("invalid-secret-value", denied)
            self.assertEqual(app.config_path.read_bytes(), original)
            form["configuration"] = download
            _, preview = admin.request("route=config", form)
            self.assertIn('name="diff_ack"', preview)
            _, saved = admin.request(
                "route=config",
                {
                    "csrf": hidden(preview, "csrf"),
                    "revision": hidden(preview, "revision"),
                    "confirm": "1",
                    "diff_ack": "1",
                    "configuration": download,
                },
            )
            self.assertIn("Konfiguration gespeichert", saved)
            self.assertEqual(
                json.loads(app.config_path.read_text())["providers"]["proxmox"][
                    "instances"
                ]["default"]["auth"]["token_secret"],
                "fixture-secret",
            )
            self.assertNotIn("fixture-secret", saved)

    def test_duplicate_requires_new_credentials_review_confirmation_and_no_replay(self):
        with Harness() as app:
            app.config["providers"]["proxmox"].update(
                timeout=17,
                headers={"Authorization": "fixture-header-secret"},
                tls={"verify_ssl": False},
            )
            app.config_path.write_text(json.dumps(app.config))
            admin = Browser(app.base)
            admin.login()
            _, page = admin.request("route=connections")
            original = app.config_path.read_bytes()
            duplicate = {
                "csrf": hidden(page, "csrf"),
                "revision": hidden(page, "revision"),
                "provider": "proxmox",
                "instance": "default",
                "action": "duplicate",
            }
            admin.request("route=connections", duplicate)
            self.assertEqual(app.config_path.read_bytes(), original)
            _, draft = admin.request("route=connections", duplicate | {"confirm": "1"})
            self.assertIn('value="17"', draft)
            self.assertIn("zusätzliche Instanz", draft)
            for secret in [
                "fixture-secret",
                "fixture@pve!api",
                "fixture-header-secret",
            ]:
                self.assertNotIn(secret, draft)
            route = "route=setup&provider=proxmox"
            test = {
                "csrf": hidden(draft, "csrf"),
                "revision": hidden(draft, "revision"),
                "action": "test",
                "endpoint": app.config["providers"]["proxmox"]["endpoint"],
                "timeout": "17",
            }
            before = len(app.fixture.requests)
            admin.request(route, test)
            self.assertEqual(len(app.fixture.requests), before)
            _, review = admin.request(
                route,
                test
                | {
                    "auth_token_id": "new-fixture-id",
                    "auth_token_secret": "new-fixture-secret",
                },
            )
            self.assertIn("Verbindung geprüft", review)
            self.assertNotIn("new-fixture-secret", review)
            save = {
                "csrf": hidden(review, "csrf"),
                "action": "save",
                "draft_token": hidden(review, "draft_token"),
                "enabled": "1",
            }
            admin.request(route, save)
            self.assertEqual(app.config_path.read_bytes(), original)
            _, saved = admin.request(route, save | {"confirm": "1"})
            self.assertIn("Verbindung gespeichert", saved)
            instances = json.loads(app.config_path.read_text())["providers"]["proxmox"][
                "instances"
            ]
            created = [
                entry
                for entry in instances.values()
                if (entry.get("auth") or {}).get("token_secret") == "new-fixture-secret"
            ]
            self.assertEqual(len(created), 1)
            self.assertNotIn("headers", created[0])
            after = app.config_path.read_bytes()
            admin.request(route, save | {"confirm": "1"})
            self.assertEqual(app.config_path.read_bytes(), after)
            # A checked draft cannot overwrite an intervening configuration save.
            _, page = admin.request(route)
            _, review = admin.request(
                route, test | {"revision": hidden(page, "revision")}
            )
            stale = save | {
                "draft_token": hidden(review, "draft_token"),
                "confirm": "1",
            }
            current = json.loads(app.config_path.read_text())
            current["providers"]["portainer"]["timeout"] = 19
            app.config_path.write_text(json.dumps(current))
            before = app.config_path.read_bytes()
            self.assertIn("zwischenzeitlich", admin.request(route, stale)[1])
            self.assertEqual(app.config_path.read_bytes(), before)
            self.assertEqual(app.writes(), [])


if __name__ == "__main__":
    unittest.main()
