import json
import unittest

from playbook_fixture import UPID, configured
from test_management import commit, pve_fixture, reviewed
from workspace_fixture import Browser, Harness, hidden


class ProxmoxDeepTests(unittest.TestCase):
    def test_guest_scoped_task_api_terminal_and_redaction(self):
        with configured() as app:
            user = Browser(app.base)
            user.login("viewer")
            upid = UPID.replace("vzcreate:9033", "qmstart:9010")
            route = (
                "route=proxmox&view=task-api&node=node-a&kind=qemu&id=9010&upid=" + upid
            )
            app.fixture.task_running = True
            status, body = user.request(route)
            self.assertEqual(status, 200)
            data = json.loads(body)["data"]
            self.assertEqual(data["state"], "running")
            self.assertFalse(data["terminal"])
            self.assertEqual(data["next"], 2)
            self.assertNotIn("never-show-password", data["text"])
            self.assertIn("[redacted]", data["text"])
            app.fixture.task_running = False
            data = json.loads(user.request(route + "&start=2")[1])["data"]
            self.assertTrue(data["terminal"])
            self.assertEqual(data["state"], "completed")
            self.assertEqual(
                user.request(route.replace("kind=qemu&id=9010", "kind=lxc&id=9011"))[0],
                400,
            )
            self.assertEqual(user.request(route + "&start=-1")[0], 400)
            self.assertEqual(
                user.request(route.replace("UPID:node-a:", "UPID:other:"))[0], 400
            )
            _, page = user.request("route=profile")
            self.assertEqual(
                user.request(route, {"csrf": hidden(page, "csrf")})[0], 405
            )
            self.assertEqual(
                app.writes(), []
            )  # Only read SDK requests, including task logs.

    def test_bulk_review_confirmation_replay_state_checks_and_readonly(self):
        for read_only in [False, True]:
            with Harness(read_only=read_only) as app:
                pve_fixture(app)
                user = Browser(app.base)
                user.login("operator")
                _, page = user.request("route=proxmox")
                selected = json.dumps(
                    [
                        {"id": "9010", "node": "node-a", "kind": "qemu"},
                        {"id": "9011", "node": "node-a", "kind": "lxc"},
                    ]
                )
                form = {
                    "csrf": hidden(page, "csrf"),
                    "action": "review",
                    "operation": "start",
                    "selected": selected,
                }
                self.assertEqual(
                    user.request("route=proxmox&view=bulk", form | {"csrf": "bad"})[0],
                    403,
                )
                _, review = user.request("route=proxmox&view=bulk", form)
                self.assertIn("web-vm", review)
                self.assertIn("database-lxc", review)
                self.assertEqual(app.writes(), [])
                data = {
                    "csrf": hidden(review, "csrf"),
                    "action": "commit",
                    "draft_token": hidden(review, "draft_token"),
                }
                user.request("route=proxmox&view=bulk", data)
                self.assertEqual(app.writes(), [])
                _, result = user.request(
                    "route=proxmox&view=bulk", data | {"confirm": "1"}
                )
                if read_only:
                    self.assertIn("Lesemodus", result)
                    self.assertEqual(app.writes(), [])
                else:
                    self.assertIn("Zustand passt nicht mehr", result)
                    self.assertEqual(len(app.writes()), 1)
                    self.assertTrue(
                        app.writes()[0]["path"].endswith("/lxc/9011/status/start")
                    )
                    user.request("route=proxmox&view=bulk", data | {"confirm": "1"})
                    self.assertEqual(len(app.writes()), 1)
                viewer = Browser(app.base)
                viewer.login("viewer")
                _, p = viewer.request("route=profile")
                self.assertEqual(
                    viewer.request(
                        "route=proxmox&view=bulk", form | {"csrf": hidden(p, "csrf")}
                    )[0],
                    403,
                )

    def test_snapshot_create_delete_confirm_and_duplicate_name(self):
        with Harness() as app:
            pve_fixture(app)
            user = Browser(app.base)
            user.login()
            route = "route=proxmox&view=manage&node=node-a&kind=qemu&id=9010&operation="
            _, page = user.request(
                "route=proxmox&view=detail&node=node-a&kind=qemu&id=9010&tab=snapshots"
            )
            self.assertIn("before-update", page)
            review = reviewed(user, route + "snapshot_add", {"snapname": "safe-copy"})
            self.assertEqual(app.writes(), [])
            self.assertEqual(commit(user, route + "snapshot_add", review)[0], 200)
            before = len(app.writes())
            self.assertEqual(commit(user, route + "snapshot_add", review)[0], 400)
            self.assertEqual(len(app.writes()), before)
            _, page = user.request(route + "snapshot_add")
            from test_management import Form

            values = Form(page).values | {
                "action": "review",
                "csrf": hidden(page, "csrf"),
                "snapname": "before-update",
            }
            self.assertEqual(user.request(route + "snapshot_add", values)[0], 400)
            self.assertEqual(len(app.writes()), before)
            review = reviewed(
                user, route + "snapshot_delete&snapshot=before-update", {}
            )
            commit(user, route + "snapshot_delete&snapshot=before-update", review)
            self.assertEqual(app.writes()[-1]["method"], "DELETE")


if __name__ == "__main__":
    unittest.main()
