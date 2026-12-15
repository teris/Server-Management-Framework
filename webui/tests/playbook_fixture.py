import json
import time
import urllib.parse

from test_management import pve_fixture
from workspace_fixture import FixtureHandler, Harness, hidden

UPID = "UPID:node-a:00000001:00000002:00000003:vzcreate:9033:root@pam:"


class PlaybookApi(FixtureHandler):
    def answer(self):
        url = urllib.parse.urlsplit(self.path)
        path = urllib.parse.unquote(url.path)
        custom = (
            path == "/isp"
            or path.startswith(("/ovh/", "/cert/", "/pve/nodes/node-a/tasks/"))
            or (self.command == "POST" and path == "/pve/nodes/node-a/lxc")
        )
        if not custom:
            return super().answer()
        body = self.rfile.read(int(self.headers.get("Content-Length", 0))).decode()
        entry = {"method": self.command, "path": self.path, "body": body}
        self.server.requests.append(entry)
        records = getattr(self.server, "dns_records", [])
        if path == "/isp":
            action = url.query
            data = {
                "login": "session",
                "logout": True,
                "server_get_all": [{"server_id": 1}],
                "dns_zone_get": [
                    {
                        "id": 9,
                        "origin": "example.test.",
                        "server_id": 1,
                        "sys_groupid": 1,
                    }
                ],
                "dns_a_get": records,
            }.get(action, 19)
            if action == "dns_a_add":
                if getattr(self.server, "fail_dns_write", False):
                    entry["failed"] = True
                    result = {
                        "code": "remote_fault",
                        "response": False,
                        "message": "dns write denied",
                    }
                    data = None
                else:
                    params = json.loads(body)["params"]
                    self.server.dns_records = records + [
                        {"id": 19, "name": params["name"], "data": params["data"]}
                    ]
            if data is not None:
                result = {"code": "ok", "response": data}
        elif path == "/ovh/auth/time":
            result = int(time.time())
        elif path == "/ovh/auth/currentCredential":
            result = {"status": "validated"}
        elif path == "/ovh/domain/zone":
            result = ["example.test"]
        elif path.endswith("/record"):
            if self.command == "GET":
                result = []
            else:
                result = {"id": 20}
        elif path.endswith("/refresh"):
            result = None
        elif path.startswith("/cert/"):
            result = {"certificates": []}
        elif path.endswith("/status"):
            task_id = path.rsplit("/", 2)[1].split(":")[6]
            result = {
                "data": {
                    "id": task_id,
                    "status": "running"
                    if getattr(self.server, "task_running", False)
                    else "stopped",
                    "exitstatus": "OK"
                    if not getattr(self.server, "task_failed", False)
                    else "ERROR",
                }
            }
        elif path.endswith("/log"):
            start = int(urllib.parse.parse_qs(url.query).get("start", ["0"])[0])
            result = {
                "data": [
                    {"n": 1, "t": "password=never-show-password"},
                    {"n": 2, "t": "TASK OK"},
                ][start:]
            }
        else:
            result = {"data": UPID}
        if (
            getattr(self.server, "fail_health", False)
            and path == "/isp"
            and url.query == "server_get_all"
        ):
            result = {
                "code": "remote_fault",
                "response": False,
                "message": "access denied",
            }
        encoded = json.dumps(result).encode()
        self.send_response(200)
        self.send_header("Content-Type", "application/json")
        self.send_header("Content-Length", str(len(encoded)))
        self.end_headers()
        self.wfile.write(encoded)

    do_GET = do_POST = do_PUT = do_PATCH = do_DELETE = answer

    def log_message(self, *_):
        pass


def configured(read_only=False, dns="ispconfig"):
    app = Harness(read_only=read_only, handler=PlaybookApi)
    pve_fixture(app)
    endpoint = f"http://127.0.0.1:{app.fixture.server_port}"
    app.config["providers"][dns] = {
        "enabled": True,
        "endpoint": endpoint + ("/isp" if dns == "ispconfig" else "/ovh"),
        "auth": (
            {"username": "fixture", "password": "provider-secret"}
            if dns == "ispconfig"
            else {
                "application_key": "fixture-app",
                "application_secret": "provider-secret",
                "consumer_key": "fixture-consumer",
            }
        ),
    }
    app.config["providers"]["letsencrypt"] = {
        "enabled": True,
        "endpoint": endpoint + "/cert",
        "auth": {"inventory_token": "provider-inventory-secret"},
    }
    app.config_path.write_text(json.dumps(app.config))
    return app


def enable(client):
    _, page = client.request("route=settings")
    return client.request(
        "route=settings",
        {
            "csrf": hidden(page, "csrf"),
            "action": "module_toggle",
            "module": "playbooks",
            "enabled": "1",
            "confirm": "1",
        },
    )


def plan_form(page, dns="ispconfig", cert=True):
    return {
        "csrf": hidden(page, "csrf"),
        "action": "prepare",
        "zone": "9" if dns == "ispconfig" else "example.test",
        "domain": "new.example.test",
        "check_certificate": "1" if cert else "",
        "name": "planned-lxc",
        "vmid": "9033",
        "cores": "2",
        "memory": "512",
        "disk": "8",
        "storage": "local-lvm",
        "bridge": "vmbr1",
        "template": "local:vztmpl/debian.tar.zst",
        "ssh_public_key": "ssh-ed25519 QUJDREVGR0g= fixture",
        "ip4": "192.0.2.33/24",
        "gateway4": "192.0.2.1",
        "unprivileged": "1",
    }


def mutations(app):
    return [
        request
        for request in app.fixture.requests
        if not request.get("failed")
        and request["method"] != "GET"
        and (
            "/pve/nodes/node-a/lxc" in request["path"]
            or "/record" in request["path"]
            or "/refresh" in request["path"]
            or "?dns_a_add" in request["path"]
        )
    ]
