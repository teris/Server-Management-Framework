import unittest

from ispconfig_fixture import IspconfigHarness
from workspace_fixture import Browser, hidden


class IspconfigDetailTests(unittest.TestCase):
    def test_collections_details_relationships_secrets_and_guards(self):
        with IspconfigHarness() as app:
            client = Browser(app.base)
            client.login()
            entities = {
                "websites": 11,
                "clients": 7,
                "domains": 101,
                "ftp": 31,
                "ssh": 41,
                "databases": 51,
                "database_users": 61,
                "mail_domains": 71,
                "mailboxes": 81,
                "forwards": 91,
                "zones": 201,
                "servers": 1,
            }
            for entity, identifier in entities.items():
                status, page = client.request(
                    "route=ispconfig&view=resources&entity=" + entity
                )
                self.assertEqual(status, 200, entity)
                self.assertNotIn('role="alert"', page, entity)
                self.assertIn("view=detail", page)
                status, page = client.request(
                    f"route=ispconfig&view=detail&entity={entity}&id={identifier}"
                )
                self.assertEqual(status, 200, entity)
                self.assertNotIn('role="alert"', page, entity)
                self.assertNotIn("never-show-secret", page)
                self.assertNotIn("never-show-finance", page)
            _, customer = client.request(
                "route=ispconfig&view=detail&entity=clients&id=7"
            )
            self.assertIn("fixture-ftp", customer)
            self.assertIn("fixture_db", customer)
            filters = [
                r["payload"]["primary_id"]
                for r in app.fixture.requests
                if isinstance(r["payload"].get("primary_id"), dict)
                and "sys_groupid" in r["payload"]["primary_id"]
            ]
            self.assertTrue(filters)
            self.assertTrue(all(f["sys_groupid"] == 42 for f in filters))
            status, owner = client.request(
                "route=ispconfig&view=detail&entity=clients&group=42"
            )
            self.assertEqual(status, 200)
            self.assertIn("Fixture customer", owner)
            _, website = client.request(
                "route=ispconfig&view=detail&entity=websites&id=11"
            )
            for item in (
                "PHP / SSI",
                "Let’s Encrypt",
                "PHP 8.3",
                "fixture-ftp",
                "fixture-ssh",
                "fixture_db",
            ):
                self.assertIn(item, website)
            self.assertEqual(
                client.request("route=ispconfig&view=detail&entity=websites&id=999")[0],
                404,
            )
            self.assertEqual(
                client.request("route=ispconfig&view=detail&entity=websites&id=../")[0],
                400,
            )
            self.assertEqual(
                client.request("route=ispconfig&view=detail&entity=arbitrary&id=1")[0],
                400,
            )
            status, page = client.request("route=ispconfig")
            self.assertEqual(status, 200)
            self.assertNotIn("<strong>—</strong>", page)
            self.assertIn("<strong>1</strong>", page)
            self.assertEqual(
                client.request("route=ispconfig", {"csrf": hidden(page, "csrf")})[0],
                405,
            )
            self.assertEqual(client.request("route=ispconfig", {"csrf": "bad"})[0], 403)
            _, ftp = client.request("route=ispconfig&view=resources&entity=ftp")
            self.assertIn("fixture.example.test", ftp)
            self.assertIn("fixture-host", ftp)
            self.assertNotIn("Website #11", ftp)
            self.assertNotIn("Kundengruppe #42", ftp)
            self.assertNotIn("Customer group #42", ftp)
            _, sites = client.request("route=ispconfig&view=resources&entity=websites")
            self.assertIn("Fixture customer", sites)
            self.assertIn("fixture-host", sites)
            self.assertNotIn("Kundengruppe #42", sites)
            self.assertNotIn("Customer group #42", sites)
            for file in (app.directory / "state/read-cache").rglob("*.json"):
                self.assertNotIn("never-show-secret", file.read_text())
                self.assertNotIn("never-show-finance", file.read_text())
            self.assertEqual(app.writes(), [])


if __name__ == "__main__":
    unittest.main()
