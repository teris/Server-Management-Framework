import json
import subprocess
import unittest

from workspace_fixture import PHP, ROOT, Browser, Harness, hidden


class SecurityTests(unittest.TestCase):
    def test_security_contract(self):
        subprocess.run(
            [PHP, "webui/tests/security_contract.php"],
            cwd=ROOT,
            check=True,
            capture_output=True,
        )

    def test_csrf_json_read_only_banner_and_login_throttle(self):
        with Harness() as app:
            guest = Browser(app.base)
            status, body = guest.request(
                "route=ui-state",
                {"action": "preferences", "preferences": "{}", "csrf": "bad"},
            )
            self.assertEqual(status, 401)
            payload = json.loads(body)
            self.assertFalse(payload["success"])
            self.assertEqual(payload["code"], "login_required")

            admin = Browser(app.base)
            _, page = admin.login()
            status, body = admin.request(
                "route=ui-state",
                {
                    "action": "preferences",
                    "preferences": json.dumps({"theme": "light"}),
                    "csrf": "bad",
                },
            )
            self.assertEqual(status, 403)
            payload = json.loads(body)
            self.assertFalse(payload["success"])
            self.assertEqual(payload["code"], "csrf_failed")
            self.assertIn("error", payload)

            status, body = admin.request(
                "route=opensearch&view=analytics-api",
                {"csrf": "bad", "payload": json.dumps({"action": "bootstrap"})},
            )
            self.assertEqual(status, 403)
            analytics = json.loads(body)
            self.assertFalse(analytics["success"])
            self.assertEqual(analytics["code"], "csrf_failed")

            status, body = admin.request(
                "route=proxmox&view=community-api",
                {"csrf": "bad", "payload": json.dumps({"action": "catalogue"})},
            )
            self.assertEqual(status, 403)
            community = json.loads(body)
            self.assertFalse(community["success"])
            self.assertEqual(community["code"], "csrf_failed")

            self.assertIn('meta name="csp-nonce"', page)
            self.assertRegex(page, r'nonce="[^"]+"')

        with Harness(read_only=True) as app:
            admin = Browser(app.base)
            _, page = admin.login()
            self.assertIn("data-read-only-banner", page)
            _, connections = admin.request("route=connections")
            form = {
                "csrf": hidden(connections, "csrf"),
                "action": "toggle",
                "provider": "proxmox",
                "enabled": "0",
                "revision": hidden(connections, "revision"),
                "confirm": "1",
            }
            before = app.config_path.read_bytes()
            status, blocked = admin.request("route=connections", form)
            self.assertEqual(status, 200)
            self.assertTrue(
                "read_only" in blocked.lower()
                or "lesemodus" in blocked.lower()
                or "read-only" in blocked.lower()
                or "gesperrt" in blocked.lower()
            )
            self.assertEqual(app.config_path.read_bytes(), before)
            self.assertEqual(app.writes(), [])

        with Harness() as app:
            attacker = Browser(app.base)
            _, login_page = attacker.request("route=login")
            csrf = hidden(login_page, "csrf")
            last_status = 401
            body = ""
            for _ in range(11):
                last_status, body = attacker.request(
                    "route=login",
                    {
                        "csrf": csrf,
                        "username": "admin",
                        "password": "wrong-password",
                    },
                )
                _, login_page = attacker.request("route=login")
                csrf = hidden(login_page, "csrf")
            self.assertEqual(last_status, 429)
            self.assertTrue(
                "throttl" in body.lower()
                or "zu viele" in body.lower()
                or "five minutes" in body.lower()
                or "fünf" in body.lower()
            )


if __name__ == "__main__":
    unittest.main()
