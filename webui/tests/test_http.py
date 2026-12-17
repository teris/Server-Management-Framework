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

ROOT = Path(__file__).resolve().parents[2]
PHP = os.environ.get("SMF_PHP", "php")
PASSWORD = "local-fixture-password"


class ProviderFixture(http.server.BaseHTTPRequestHandler):
    def answer(self):
        body = self.rfile.read(int(self.headers.get("Content-Length", 0)))
        response = json.dumps(
            {
                "fixture": "provider-response",
                "method": self.command,
                "path": self.path,
                "body": body.decode(),
            }
        ).encode()
        self.send_response(200)
        self.send_header("Content-Type", "application/json")
        self.send_header("Content-Length", str(len(response)))
        self.end_headers()
        self.wfile.write(response)

    do_GET = do_POST = do_PUT = do_PATCH = do_DELETE = answer

    def log_message(self, *_):
        pass


class Browser:
    def __init__(self, base):
        self.base = base
        self.cookies = http.cookiejar.CookieJar()
        self.client = urllib.request.build_opener(
            urllib.request.ProxyHandler({}),
            urllib.request.HTTPCookieProcessor(self.cookies),
        )

    def request(self, route="", form=None):
        data = urllib.parse.urlencode(form).encode() if form is not None else None
        last_error = None
        for _ in range(2):
            try:
                response = self.client.open(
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
                # PHP built-in server can drop keep-alive after a worker abort.
                last_error = error
                self.client = urllib.request.build_opener(
                    urllib.request.ProxyHandler({}),
                    urllib.request.HTTPCookieProcessor(self.cookies),
                )
                time.sleep(0.05)
        else:
            raise last_error
        with response:
            return response.status, response.read().decode()

    def login(self, username):
        _, page = self.request()
        return self.request(
            "route=login",
            {"csrf": csrf(page), "username": username, "password": PASSWORD},
        )


def csrf(page):
    return re.search(r'name="csrf" value="([^"]+)"', page)[1]


class WebUiTest(unittest.TestCase):
    def test_login_setup_toggle_permissions_and_raw_verbs(self):
        with tempfile.TemporaryDirectory() as temporary:
            directory = Path(temporary)
            fixture = http.server.ThreadingHTTPServer(("127.0.0.1", 0), ProviderFixture)
            thread = threading.Thread(target=fixture.serve_forever, daemon=True)
            thread.start()
            self.addCleanup(fixture.server_close)
            self.addCleanup(fixture.shutdown)
            env = os.environ | {
                "SMF_PROVIDERS_CONFIG": str(directory / "providers.json"),
                "SMF_WEBUI_USERS_FILE": str(directory / "users.json"),
                "SMF_WEBUI_STATE_DIR": str(directory / "state"),
                "SMF_WEBUI_SECURE_COOKIE": "0",
                "SMF_WEBUI_READ_ONLY": "0",
                "SMF_WEBUI_DB_DSN": "sqlite:" + str(directory / "webui.sqlite3"),
            }
            for name in ("admin", "operator", "viewer"):
                subprocess.run(
                    [PHP, "webui/setup/create-user.php", name, name],
                    cwd=ROOT,
                    env=env,
                    input=PASSWORD.encode(),
                    stdout=subprocess.DEVNULL,
                    check=True,
                )
            with socket.socket() as reservation:
                reservation.bind(("127.0.0.1", 0))
                port = reservation.getsockname()[1]
            with (directory / "php.log").open("w+") as log:
                server = subprocess.Popen(
                    [PHP, "-S", f"127.0.0.1:{port}", "-t", "webui/public"],
                    cwd=ROOT,
                    env=env,
                    stdout=log,
                    stderr=log,
                )
                try:
                    self.check_webui(port, fixture.server_port)
                except BaseException:
                    log.seek(0)
                    print(log.read())
                    raise
                finally:
                    server.terminate()
                    server.wait(timeout=5)

    def check_webui(self, port, fixture_port):
        base = f"http://127.0.0.1:{port}"
        admin = Browser(base)
        for _ in range(50):
            try:
                self.assertIn("Anmelden", admin.request("route=docker")[1])
                break
            except urllib.error.URLError:
                time.sleep(0.05)
        else:
            self.fail("PHP server unavailable")
        self.assertEqual(
            admin.request("route=login", {"username": "admin", "password": PASSWORD})[
                0
            ],
            403,
        )
        status, dashboard = admin.login("admin")
        self.assertEqual(status, 200)
        self.assertNotIn("route=docker", dashboard)
        status, disabled = admin.request("route=docker")
        self.assertEqual(status, 200)
        self.assertIn("Provider nicht aktiviert", disabled)
        self.assertIn("route=connections", disabled)

        setup_route = "route=setup&provider=docker"
        _, setup = admin.request(setup_route)
        revision = re.search(r'name="revision" value="([^"]+)"', setup)[1]
        setup_form = {
            "csrf": csrf(setup),
            "action": "test",
            "revision": revision,
            "enabled": "1",
            "verify_ssl": "1",
            "endpoint": f"http://127.0.0.1:{fixture_port}",
            "socket": "",
        }
        _, review = admin.request(setup_route, setup_form)
        draft = re.search(r'name="draft_token" value="([^"]+)"', review)[1]
        self.assertIn(
            "Verbindung gespeichert",
            admin.request(
                setup_route,
                {
                    "csrf": csrf(review),
                    "action": "save",
                    "draft_token": draft,
                    "confirm": "1",
                    "enabled": "1",
                },
            )[1],
        )
        self.assertIn("zwischenzeitlich", admin.request(setup_route, setup_form)[1])
        self.assertIn("route=docker", admin.request()[1])
        self.assertNotIn("route=ovh", admin.request()[1])

        _, raw = admin.request("route=raw")
        self.assertIn('value="docker"', raw)
        self.assertNotIn('value="ovh"', raw)
        for method in ("GET", "POST", "PUT", "PATCH", "DELETE"):
            status, response = admin.request(
                "route=raw",
                {
                    "csrf": csrf(raw),
                    "provider": "docker",
                    "method": method,
                    "endpoint": "/fixture",
                    "query": '{"a":"b c"}',
                    "encoding": "json",
                    "payload": '{"text":"<script>alert(1)</script>"}',
                    "confirm": "1",
                },
            )
            self.assertEqual(status, 200, response)
            self.assertIn("provider-response", response)
            self.assertIn("/fixture?a=b%20c", response)
            self.assertIn(f"&quot;method&quot;: &quot;{method}&quot;", response)
            self.assertNotIn("<script>alert(1)</script>", response)
        self.assertEqual(
            admin.request(
                "route=raw",
                {
                    "csrf": csrf(raw),
                    "provider": "ovh",
                    "method": "GET",
                    "endpoint": "/me",
                },
            )[0],
            404,
        )

        viewer = Browser(base)
        self.assertEqual(viewer.login("viewer")[0], 200)
        self.assertEqual(viewer.request("route=raw")[0], 404)
        self.assertEqual(viewer.request("route=config")[0], 404)
        _, view = viewer.request("route=docker")
        self.assertIn("container-table", view)
        self.assertNotIn("view=action&amp;action=start", view)
        status, denied = viewer.request(
            "route=docker&view=action&action=start&id=fixture",
            {"csrf": csrf(view), "confirm": "1"},
        )
        self.assertEqual(status, 400)
        self.assertIn("Deine Rolle", denied)

        operator = Browser(base)
        self.assertEqual(operator.login("operator")[0], 200)
        _, module = operator.request("route=docker")
        self.assertIn("container-table", module)
        # Operate-Rolle kommt an der Aktionsroute vorbei; fehlende Fixture-ID → Zielfehler, kein Rollenblock.
        status, action = operator.request(
            "route=docker&view=action&action=start&id=fixture"
        )
        self.assertEqual(status, 400, action)
        self.assertNotIn("Deine Rolle", action)
        self.assertIn("nicht mehr verfügbar", action)

        _, setup = admin.request(setup_route)
        setup_form["revision"] = re.search(r'name="revision" value="([^"]+)"', setup)[1]
        del setup_form["enabled"]
        _, review = admin.request(setup_route, setup_form)
        draft = re.search(r'name="draft_token" value="([^"]+)"', review)[1]
        self.assertIn(
            "Verbindung gespeichert",
            admin.request(
                setup_route,
                {
                    "csrf": csrf(review),
                    "action": "save",
                    "draft_token": draft,
                    "confirm": "1",
                },
            )[1],
        )
        status, disabled_again = admin.request("route=docker")
        self.assertEqual(status, 200)
        self.assertIn("Provider nicht aktiviert", disabled_again)

        _, editor = admin.request("route=config")
        edit_form = {
            "csrf": csrf(editor),
            "revision": re.search(r'name="revision" value="([^"]+)"', editor)[1],
            "configuration": '{"providers":{"ovh":{"enabled":true}}}',
            "confirm": "1",
        }
        _, preview = admin.request("route=config", edit_form)
        self.assertIn('name="diff_ack"', preview)
        self.assertIn(
            "API-Basis-URL",
            admin.request(
                "route=config",
                {
                    "csrf": csrf(preview),
                    "revision": re.search(r'name="revision" value="([^"]+)"', preview)[
                        1
                    ],
                    "configuration": '{"providers":{"ovh":{"enabled":true}}}',
                    "confirm": "1",
                    "diff_ack": "1",
                },
            )[1],
        )
        _, editor = admin.request("route=config")
        docker_config = json.dumps(
            {
                "providers": {
                    "docker": {
                        "enabled": True,
                        "endpoint": f"http://127.0.0.1:{fixture_port}",
                    }
                }
            }
        )
        _, preview = admin.request(
            "route=config",
            {
                "csrf": csrf(editor),
                "revision": re.search(r'name="revision" value="([^"]+)"', editor)[1],
                "configuration": docker_config,
                "confirm": "1",
            },
        )
        self.assertIn(
            "Konfiguration gespeichert",
            admin.request(
                "route=config",
                {
                    "csrf": csrf(preview),
                    "revision": re.search(r'name="revision" value="([^"]+)"', preview)[
                        1
                    ],
                    "configuration": docker_config,
                    "confirm": "1",
                    "diff_ack": "1",
                },
            )[1],
        )
        self.assertEqual(admin.request("route=docker")[0], 200)


if __name__ == "__main__":
    unittest.main()
