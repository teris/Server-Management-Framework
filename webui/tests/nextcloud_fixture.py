import json
import urllib.parse
from http.server import BaseHTTPRequestHandler

from workspace_fixture import Harness


class NextcloudApi(BaseHTTPRequestHandler):
    def answer(self):
        url = urllib.parse.urlsplit(self.path)
        path = urllib.parse.unquote(url.path).removeprefix("/cloud")
        query = urllib.parse.parse_qs(url.query)
        payload = urllib.parse.parse_qs(
            self.rfile.read(int(self.headers.get("Content-Length", 0))).decode()
        )
        self.server.requests.append(
            {"method": self.command, "path": path, "query": query, "payload": payload}
        )
        failed = getattr(self.server, "failures", {}).get(path)
        if failed:
            http, ocs = failed
            data = {
                "ocs": {
                    "meta": {
                        "status": "failure",
                        "statuscode": ocs,
                        "message": "never-show-server-secret",
                    },
                    "data": [],
                }
            }
            return self.respond(data, http)
        if path == "/status.php":
            return self.respond(
                {
                    "versionstring": "31.0.8",
                    "maintenance": False,
                    "needsDbUpgrade": False,
                }
            )
        if self.command != "GET":
            data = []
        elif path.endswith("/cloud/user"):
            data = {"id": "fixture-admin", "password": "never-show-secret"}
        elif path.endswith("/cloud/users") or path.endswith("/cloud/groups"):
            kind = "users" if path.endswith("/users") else "groups"
            items = getattr(
                self.server,
                kind,
                ["alice", "bob"] if kind == "users" else ["team", "empty"],
            )
            search = query.get("search", [""])[0]
            items = [item for item in items if search.casefold() in item.casefold()]
            offset = int(query.get("offset", ["0"])[0])
            limit = int(query.get("limit", ["25"])[0])
            data = {kind: items[offset : offset + limit]}
            if getattr(self.server, "malformed", False):
                data = {kind: "wrong shape"}
        elif "/cloud/users/" in path:
            uid = path.rsplit("/", 1)[1]
            data = {
                "id": uid,
                "displayname": "Display " + uid,
                "email": uid + "@example.test",
                "enabled": True,
                "quota": {"used": 1024, "total": -3},
                "groups": ["team"],
                "password": "never-show-secret",
                "recoveryCodes": ["never-show-secret"],
            }
        elif "/cloud/groups/" in path:
            gid = path.rsplit("/", 1)[1]
            data = {
                "users": []
                if gid == "empty"
                else getattr(self.server, "members", ["alice", "bob"])
            }
        elif "/serverinfo/" in path:
            data = {"nextcloud": {"storage": {}, "system": {}}}
        else:
            return self.respond({}, 404)
        self.respond(
            {"ocs": {"meta": {"status": "ok", "statuscode": 200}, "data": data}}
        )

    def respond(self, value, status=200):
        data = json.dumps(value).encode()
        self.send_response(status)
        self.send_header("Content-Type", "application/json")
        self.send_header("Content-Length", str(len(data)))
        self.end_headers()
        self.wfile.write(data)

    do_GET = do_POST = do_PUT = do_PATCH = do_DELETE = answer

    def log_message(self, *_):
        pass


class NextcloudHarness(Harness):
    def __init__(self, read_only=False):
        super().__init__(read_only=read_only, handler=NextcloudApi)
        self.config = {
            "providers": {
                "nextcloud": {
                    "enabled": True,
                    "endpoint": f"http://127.0.0.1:{self.fixture.server_port}/cloud",
                    "auth": {"username": "fixture", "password": "never-show-secret"},
                }
            }
        }
        self.config_path.write_text(json.dumps(self.config), encoding="utf-8")
