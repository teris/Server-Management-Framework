import json
import time
import urllib.parse

from ispconfig_fixture import IspconfigApi, IspconfigHarness


class IspDnsApi(IspconfigApi):
    def do_GET(self):
        self.ovh()

    def do_POST(self):
        path = urllib.parse.urlsplit(self.path)
        if path.path.startswith("/ovh"):
            return self.ovh()
        if path.query.startswith("dns_") and path.query.endswith("_add"):
            body = json.loads(
                self.rfile.read(int(self.headers.get("Content-Length", 0)))
            )
            self.server.requests.append({"operation": path.query, "payload": body})
            count = sum(
                r["operation"].startswith("dns_") and r["operation"].endswith("_add")
                for r in self.server.requests
            )
            failed = getattr(self.server, "dns_fail_at", 0) == count
            data = (
                {"code": "remote_fault", "response": False}
                if failed
                else {"code": "ok", "response": 400 + count}
            )
            return self.respond(data)
        super().do_POST()

    def respond(self, data, status=200):
        body = json.dumps(data).encode()
        self.send_response(status)
        self.send_header("Content-Type", "application/json")
        self.send_header("Content-Length", str(len(body)))
        self.end_headers()
        self.wfile.write(body)

    def ovh(self):
        path = urllib.parse.urlsplit(self.path).path
        data = json.loads(
            self.rfile.read(int(self.headers.get("Content-Length", 0))) or "{}"
        )
        self.server.requests.append(
            {"operation": "ovh:" + self.command + ":" + path, "payload": data}
        )
        if getattr(self.server, "ovh_offline", False):
            return self.respond({"error": "fixture unavailable"}, 503)
        if path.endswith("/auth/time"):
            result = int(time.time())
        elif path.endswith("/auth/currentCredential"):
            result = {"status": "validated"}
        elif path.endswith("/domain/zone"):
            result = ["fixture.example.test"]
        elif path.endswith("/record"):
            result = [] if self.command == "GET" else {"id": 501}
        elif path.endswith("/refresh"):
            result = None
        else:
            return self.respond({}, 404)
        self.respond(result)


class IspDnsHarness(IspconfigHarness):
    def __init__(self, read_only=False):
        super().__init__(read_only=read_only)
        self.fixture.RequestHandlerClass = IspDnsApi
        self.config["providers"]["ovh"] = {
            "enabled": True,
            "endpoint": f"http://127.0.0.1:{self.fixture.server_port}/ovh",
            "auth": {
                "application_key": "fixture",
                "application_secret": "never-show-secret",
                "consumer_key": "fixture",
            },
        }
        self.config_path.write_text(json.dumps(self.config), encoding="utf-8")

    def writes(self):
        return [
            r
            for r in self.fixture.requests
            if r["operation"].endswith(("_add", "_update", "_delete"))
            or r["operation"].startswith("ovh:POST:")
            and r["operation"].endswith(("/record", "/refresh"))
        ]
