import http.client
import http.cookiejar
import http.server
import json
import os
import re
import socket
import subprocess
import tempfile
import threading
import time
import unittest
import urllib.error
import urllib.parse
import urllib.request
from pathlib import Path
from typing import ClassVar

from workspace_fixture import Browser, Harness, hidden

ROOT = Path(__file__).resolve().parents[2]
PASSWORD = "fixture-local-password"


class HostingCloudApi(http.server.BaseHTTPRequestHandler):
    writes: ClassVar[list] = []
    calls: ClassVar[list] = []

    def handle_api(self):
        body = self.rfile.read(int(self.headers.get("Content-Length", 0)))
        url = urllib.parse.urlsplit(self.path)
        self.calls.append((self.command, url.path, url.query))
        if url.path == "/isp":
            operation = url.query
            payload = json.loads(body or b"{}")
            data = {
                "login": "fixture-session",
                "logout": True,
                "server_get_all": [
                    {
                        "server_id": 1,
                        "server_name": "fixture-host",
                        "web_server": 1,
                        "dns_server": 1,
                    }
                ],
                "client_get_all": [1],
                "sites_web_domain_get": [
                    {
                        "domain_id": 7,
                        "domain": "fixture.example.test",
                        "server_id": 1,
                        "active": "y",
                        "type": "vhost",
                        "php": "no",
                        "hd_quota": 1024,
                    }
                ],
                "dns_zone_get": [],
            }.get(operation, 9)
            if operation in ("sites_web_domain_add", "dns_zone_add"):
                self.writes.append((operation, payload))
            result = {"code": "ok", "response": data}
        else:
            if self.command != "GET":
                self.writes.append((self.command, url.path))
                data = []
            elif url.path.endswith("/cloud/user"):
                data = {"id": "fixture-admin"}
            elif url.path.endswith("/cloud/groups"):
                data = {"groups": ["team"]}
            else:
                data = {"users": ["alice"]}
            result = {
                "ocs": {
                    "meta": {"status": "ok", "statuscode": 200},
                    "data": data,
                }
            }
        response = json.dumps(result).encode()
        self.send_response(200)
        self.send_header("Content-Type", "application/json")
        self.send_header("Content-Length", str(len(response)))
        self.end_headers()
        self.wfile.write(response)

    do_GET = do_POST = do_PUT = do_PATCH = do_DELETE = handle_api

    def log_message(self, *_):
        pass


class Client:
    def __init__(self, base):
        self.base = base
        self.cookies = http.cookiejar.CookieJar()
        self.opener = urllib.request.build_opener(
            urllib.request.ProxyHandler({}),
            urllib.request.HTTPCookieProcessor(self.cookies),
        )

    def request(self, route="", form=None):
        data = urllib.parse.urlencode(form).encode() if form is not None else None
        last_error = None
        for _ in range(2):
            try:
                response = self.opener.open(
                    self.base + "/?" + route, data=data, timeout=10
                )
                break
            except urllib.error.HTTPError as error:
                response = error
                break
            except (
                http.client.RemoteDisconnected,
                ConnectionResetError,
                urllib.error.URLError,
            ) as error:
                last_error = error
                self.opener = urllib.request.build_opener(
                    urllib.request.ProxyHandler({}),
                    urllib.request.HTTPCookieProcessor(self.cookies),
                )
                time.sleep(0.05)
        else:
            raise last_error
        with response:
            return response.status, response.read().decode()


def csrf(page):
    return re.search(r'name="csrf" value="([^"]+)"', page)[1]


class HostingCloudHttpTest(unittest.TestCase):
    def test_success_followups_and_website_cache_search(self):
        HostingCloudApi.writes = []
        HostingCloudApi.calls = []
        api = http.server.ThreadingHTTPServer(("127.0.0.1", 0), HostingCloudApi)
        self.addCleanup(api.server_close)
        self.addCleanup(api.shutdown)
        threading.Thread(target=api.serve_forever, daemon=True).start()
        with Harness() as app:
            for provider, path in [("ispconfig", "isp"), ("nextcloud", "cloud")]:
                app.config["providers"][provider] = {
                    "enabled": True,
                    "endpoint": f"http://127.0.0.1:{api.server_port}/{path}",
                    "auth": {"username": "fixture", "password": "fixture-password"},
                }
            app.config_path.write_text(json.dumps(app.config))
            client = Browser(app.base)
            client.login()
            cases = [
                (
                    "nextcloud",
                    "user",
                    {
                        "userid": "new-user",
                        "display_name": "New User",
                        "email": "new@example.test",
                        "password": "fixture-user-password-only",
                        "quota_gib": "5",
                        "groupid": "team",
                    },
                ),
                (
                    "ispconfig",
                    "website",
                    {
                        "domain": "new.example.test",
                        "client_id": "1",
                        "server_id": "1",
                        "ip_address": "*",
                        "disk_mb": "1024",
                        "traffic_mb": "10240",
                        "php": "no",
                    },
                ),
            ]
            for provider, kind, fields in cases:
                route = f"route={provider}&view=wizard&kind={kind}"
                _, page = client.request(route)
                _, review = client.request(
                    route, {"csrf": hidden(page, "csrf"), "action": "review"} | fields
                )
                self.assertIn("Zusammenfassung prüfen", review)
                self.assertIn("Erst die bestätigte Ausführung", review)
                self.assertNotIn("fixture-user-password-only", review)
                _, result = client.request(
                    route,
                    {
                        "csrf": hidden(review, "csrf"),
                        "action": "commit",
                        "draft_token": hidden(review, "draft_token"),
                        "confirm": "1",
                    },
                )
                self.assertIn("Anfrage angenommen", result)
                links = re.findall(r'data-wizard-next href="([^"]+)"', result)
                self.assertGreaterEqual(len(links), 1)
                self.assertLessEqual(len(links), 3)
                self.assertTrue(
                    all(
                        "route=" + provider in link and "draft_token" not in link
                        for link in links
                    )
                )
                self.assertNotIn("fixture-user-password-only", result)
                self.assertNotIn(
                    "data-wizard-success", client.request("route=" + provider)[1]
                )
            before = len(HostingCloudApi.calls)
            _, data = client.request("route=navigation&q=fixture.example.test")
            matches = [row for row in json.loads(data)["data"] if row.get("inventory")]
            self.assertEqual(len(matches), 1)
            self.assertIn("entity=websites", matches[0]["url"])
            self.assertIn("id=7", matches[0]["url"])
            self.assertEqual(len(HostingCloudApi.calls), before)

    def test_module_routes_wizard_csrf_readonly_and_disable(self):
        HostingCloudApi.writes = []
        with tempfile.TemporaryDirectory() as temporary:
            folder = Path(temporary)
            api = http.server.ThreadingHTTPServer(("127.0.0.1", 0), HostingCloudApi)
            self.addCleanup(api.server_close)
            self.addCleanup(api.shutdown)
            threading.Thread(target=api.serve_forever, daemon=True).start()
            source = {
                "providers": {
                    "ispconfig": {
                        "enabled": True,
                        "endpoint": f"http://127.0.0.1:{api.server_port}/isp",
                        "auth": {"username": "fixture", "password": "fixture-password"},
                    },
                    "nextcloud": {
                        "enabled": True,
                        "endpoint": f"http://127.0.0.1:{api.server_port}/cloud",
                        "auth": {"username": "fixture", "password": "fixture-password"},
                    },
                }
            }
            config = folder / "providers.json"
            config.write_text(json.dumps(source), encoding="utf-8")
            environment = os.environ | {
                "SMF_PROVIDERS_CONFIG": str(config),
                "SMF_WEBUI_USERS_FILE": str(folder / "users.json"),
                "SMF_WEBUI_STATE_DIR": str(folder / "state"),
                "SMF_WEBUI_SECURE_COOKIE": "0",
                "SMF_WEBUI_READ_ONLY": "1",
                "SMF_WEBUI_LANGUAGE": "de",
                "SMF_WEBUI_DB_DSN": "sqlite:" + str(folder / "workspace.sqlite3"),
            }
            php = os.environ.get("SMF_PHP", "php")
            subprocess.run(
                [php, "webui/setup/create-user.php", "admin", "admin"],
                cwd=ROOT,
                env=environment,
                input=PASSWORD.encode(),
                stdout=subprocess.DEVNULL,
                check=True,
            )
            with socket.socket() as reservation:
                reservation.bind(("127.0.0.1", 0))
                port = reservation.getsockname()[1]
            with (folder / "php.log").open("w+") as log:
                process = subprocess.Popen(
                    [php, "-S", f"127.0.0.1:{port}", "-t", "webui/public"],
                    cwd=ROOT,
                    env=environment,
                    stdout=log,
                    stderr=log,
                )
                try:
                    self.check_routes(port, config, source)
                except BaseException:
                    log.seek(0)
                    print(log.read())
                    raise
                finally:
                    process.terminate()
                    process.wait(timeout=5)

    def check_routes(self, port, config, source):
        client = Client(f"http://127.0.0.1:{port}")
        for _ in range(50):
            try:
                _, page = client.request()
                break
            except urllib.error.URLError:
                time.sleep(0.05)
        else:
            self.fail("PHP server unavailable")
        status, _ = client.request(
            "route=login",
            {"csrf": csrf(page), "username": "admin", "password": PASSWORD},
        )
        self.assertEqual(status, 200)
        status, hosting = client.request("route=ispconfig")
        self.assertEqual(status, 200)
        self.assertIn("metric-grid", hosting)
        self.assertNotIn('id="operation"', hosting)
        _, websites = client.request("route=ispconfig&view=resources&entity=websites")
        self.assertIn("fixture.example.test", websites)
        status, cloud = client.request("route=nextcloud")
        self.assertEqual(status, 200)
        self.assertNotIn('id="operation"', cloud)
        _, users = client.request("route=nextcloud&view=users")
        self.assertIn("alice", users)
        route = "route=nextcloud&view=wizard&kind=user"
        _, wizard = client.request(route)
        status, review = client.request(
            route,
            {
                "csrf": csrf(wizard),
                "action": "review",
                "userid": "new-user",
                "display_name": "New User",
                "email": "new@example.test",
                "password": "FixtureSecret-12345",
                "quota_gib": "5",
                "groupid": "team",
            },
        )
        self.assertEqual(status, 200)
        self.assertIn('name="draft_token"', review)
        self.assertNotIn("FixtureSecret-12345", review)
        token = re.search(r'name="draft_token" value="([^"]+)"', review)[1]
        status, _ = client.request(
            route,
            {
                "csrf": csrf(review),
                "action": "commit",
                "draft_token": token,
                "confirm": "1",
            },
        )
        self.assertEqual(status, 200)
        self.assertEqual(HostingCloudApi.writes, [])
        status, _ = client.request(
            route, {"action": "commit", "draft_token": token, "confirm": "1"}
        )
        self.assertEqual(status, 403)
        self.assertEqual(HostingCloudApi.writes, [])
        source["providers"]["ispconfig"]["enabled"] = False
        config.write_text(json.dumps(source), encoding="utf-8")
        status, empty = client.request("route=ispconfig")
        self.assertEqual(status, 200)
        self.assertIn("?route=connections", empty)
        self.assertEqual(client.request("route=inventory&provider=ispconfig")[0], 404)


if __name__ == "__main__":
    unittest.main()
