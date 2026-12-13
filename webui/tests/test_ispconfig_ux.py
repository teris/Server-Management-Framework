import html
import subprocess
import unittest

from ispconfig_dns_fixture import IspDnsHarness
from ispconfig_fixture import IspconfigHarness
from test_management import commit, reviewed
from workspace_fixture import PHP, ROOT, Browser, hidden


class IspconfigUxTests(unittest.TestCase):
    def test_native_dictionary_pagination_dns_and_handoff_contracts(self):
        subprocess.run(
            [PHP, "webui/tests/ispconfig_ux_contract.php"],
            cwd=ROOT,
            check=True,
            capture_output=True,
        )

    def test_global_client_search_pagination_and_related_scoping_call_budget(self):
        with IspconfigHarness() as app:
            app.fixture.clients = [
                {
                    "client_id": i + 1,
                    "company_name": f"Customer {i + 1:03}",
                    "contact_name": f"Contact {i + 1:03}",
                    "password": "never-show-secret",
                }
                for i in range(73)
            ]
            app.fixture.datasets = {
                "sites_ftp_user_get": [
                    {
                        "ftp_user_id": i + 1,
                        "username": f"ftp-{i + 1:03}",
                        "sys_groupid": 42 if i < 62 else 99,
                        "parent_domain_id": 11,
                    }
                    for i in range(80)
                ]
            }
            user = Browser(app.base)
            user.login()
            route = "route=ispconfig&view=resources&entity=clients"
            before = len(app.fixture.requests)
            _, page = user.request(route + "&search=Contact+071&page=100")
            self.assertIn("Customer 071", page)
            self.assertIn("Seite 1 von 1", page)
            ops = [r["operation"] for r in app.fixture.requests[before:]]
            self.assertEqual(ops.count("client_get"), 1)
            self.assertEqual(
                [
                    r["payload"]["client_id"]
                    for r in app.fixture.requests[before:]
                    if r["operation"] == "client_get"
                ],
                [-1],
            )
            _, page = user.request(route + "&page=1&size=50")
            self.assertIn("Customer 073", page)
            self.assertNotIn("Customer 001", page)
            self.assertNotIn("never-show-secret", page)
            _, page = user.request(
                "route=ispconfig&view=detail&entity=clients&id=7&related_kind=ftp&related_search=ftp-061"
            )
            self.assertIn("ftp-061", page)
            self.assertNotIn("ftp-080", page)
            self.assertIn("related_from=clients", html.unescape(page))
            before = len(app.fixture.requests)
            _, page = user.request(
                "route=ispconfig&view=resources&entity=ftp&related_from=clients&related_id=7&page=2"
            )
            self.assertIn("ftp-062", page)
            self.assertNotIn("ftp-080", page)
            ops = [
                r["operation"]
                for r in app.fixture.requests[before:]
                if r["operation"] not in ["login", "logout"]
            ]
            self.assertLessEqual(len(ops), 3)
            self.assertNotIn("sites_shell_user_get", ops)
            self.assertEqual(app.writes(), [])

    def create_domain(self, user, target="", entity="domains"):
        route = "route=ispconfig&view=manage&operation=add&entity=" + entity
        review = reviewed(
            user, route, {"domain": "new.fixture.example.test", "dns_provider": target}
        )
        return commit(user, route, review)

    def dns_review(self, user, page, target):
        import re

        token = re.search(r'name="handoff"[^>]*value="([^"]+)"', page)[1]
        route = "route=ispconfig&view=dns-setup&handoff=" + token + "&target=" + target
        _, review = user.request(
            route,
            {
                "csrf": hidden(page, "csrf"),
                "action": "review",
                "zone": "201" if target == "ispconfig" else "fixture.example.test",
                "ipv4": "192.0.2.45",
                "ipv6": "2001:db8::45",
                "www": "1",
                "mail": "mail.example.test",
            },
        )
        self.assertIn('name="draft_token"', review)
        return route, review

    def test_no_choice_finishes_creation_without_dns_calls(self):
        with IspDnsHarness() as app:
            user = Browser(app.base)
            user.login()
            status, page = self.create_domain(user)
            self.assertEqual(status, 200)
            self.assertNotIn("data-dns-followup", page)
            self.assertEqual(
                [r["operation"] for r in app.writes()], ["domains_domain_add"]
            )
            self.assertNotIn("dns_provider", str(app.writes()[0]["payload"]))

    def test_selected_targets_confirm_payloads_replay_and_no_other_provider_writes(
        self,
    ):
        for target in ["ispconfig", "ovh"]:
            with IspDnsHarness() as app:
                user = Browser(app.base)
                user.login()
                status, page = self.create_domain(user, target)
                self.assertEqual(status, 200)
                self.assertIn("data-dns-followup", page)
                route, review = self.dns_review(user, page, target)
                self.assertEqual(len(app.writes()), 1)
                form = {
                    "csrf": hidden(review, "csrf"),
                    "action": "commit",
                    "draft_token": hidden(review, "draft_token"),
                }
                self.assertEqual(
                    user.request(route, form | {"confirm": "1", "csrf": "bad"})[0], 403
                )
                user.request(route, form)
                self.assertEqual(len(app.writes()), 1)
                calls_before = len(app.fixture.requests)
                _, done = user.request(route, form | {"confirm": "1"})
                commit_calls = app.fixture.requests[calls_before:]
                self.assertTrue(
                    all(
                        r["operation"].startswith("ovh:") == (target == "ovh")
                        for r in commit_calls
                    )
                )
                self.assertIn("Ergebnis der DNS-Anfragen", done)
                writes = app.writes()[1:]
                self.assertEqual(len(writes), 4 if target == "ispconfig" else 5)
                if target == "ispconfig":
                    self.assertEqual(
                        [r["operation"] for r in writes],
                        ["dns_a_add", "dns_aaaa_add", "dns_cname_add", "dns_mx_add"],
                    )
                    self.assertTrue(
                        all(r["payload"]["params"]["zone"] == 201 for r in writes)
                    )
                    self.assertEqual(
                        writes[-1]["payload"]["params"]["data"], "mail.example.test."
                    )
                    self.assertTrue(all(r["payload"]["update_serial"] for r in writes))
                    self.assertTrue(
                        all(r["payload"]["params"]["active"] == "Y" for r in writes)
                    )
                else:
                    self.assertTrue(
                        all(r["operation"].startswith("ovh:POST:") for r in writes)
                    )
                    self.assertEqual(
                        writes[-2]["payload"]["target"], "10 mail.example.test."
                    )
                before = len(app.writes())
                user.request(route, form | {"confirm": "1"})
                self.assertEqual(len(app.writes()), before)
                self.assertNotIn("never-show-secret", done)

    def test_partial_failure_consumes_draft_and_preserves_created_domain(self):
        with IspDnsHarness() as app:
            app.fixture.dns_fail_at = 2
            user = Browser(app.base)
            user.login()
            _, page = self.create_domain(user, "ispconfig")
            route, review = self.dns_review(user, page, "ispconfig")
            _, page = commit(user, route, review)
            self.assertIn("Nach Fehler nicht ausgeführt", page)
            self.assertIn("Ausgang unklar", page)
            self.assertEqual(
                [r["operation"] for r in app.writes()],
                ["domains_domain_add", "dns_a_add", "dns_aaaa_add"],
            )
            commit(user, route, review)
            self.assertEqual(len(app.writes()), 3)

    def test_unavailable_target_hidden_and_hosting_website_handoff(self):
        with IspDnsHarness() as app:
            app.fixture.ovh_offline = True
            user = Browser(app.base)
            user.login()
            _, page = user.request(
                "route=ispconfig&view=manage&operation=add&entity=domains"
            )
            self.assertNotIn('<option value="ovh"', page)
            route = "route=ispconfig&view=wizard&kind=website"
            _, page = user.request(route)
            from test_management import Form

            form = Form(page).values | {
                "action": "review",
                "domain": "new.fixture.example.test",
                "server_id": "1",
                "client_id": "7",
                "ip_address": "192.0.2.45",
                "disk_mb": "1024",
                "traffic_mb": "2048",
                "php": "php-fpm",
                "dns_provider": "ispconfig",
                "csrf": hidden(page, "csrf"),
            }
            _, review = user.request(route, form)
            _, page = commit(user, route, review)
            self.assertIn("data-dns-followup", page)
            self.assertIn('value="192.0.2.45"', page)
            self.assertEqual(
                [r["operation"] for r in app.writes()], ["sites_web_domain_add"]
            )


if __name__ == "__main__":
    unittest.main()
