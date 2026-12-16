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
import urllib.error
import urllib.parse
import urllib.request
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
PHP = os.environ.get("SMF_PHP", "php")
PASSWORD = "workspace-fixture-password"
CONTAINER_ID = "a" * 64


def hidden(page, name):
    match = re.search(r'name="' + re.escape(name) + r'" value="([^"]*)"', page)
    if not match:
        raise AssertionError("Missing hidden field: " + name)
    return match[1]


class FixtureHandler(http.server.BaseHTTPRequestHandler):
    def answer(self):
        body = self.rfile.read(int(self.headers.get("Content-Length", 0))).decode()
        self.server.requests.append(
            {"method": self.command, "path": self.path, "body": body}
        )
        if self.command != "GET" and getattr(self.server, "fail_writes", False):
            self.send_error(500)
            return
        path = urllib.parse.urlsplit(self.path).path
        query = urllib.parse.parse_qs(urllib.parse.urlsplit(self.path).query)
        if self.command == "GET" and path in getattr(self.server, "responses", {}):
            result = {"data": self.server.responses[path]}
        elif self.command != "GET":
            result = (
                {"data": "UPID:fixture"}
                if path.startswith("/pve/")
                else {"Id": "created"}
            )
        elif path == "/pve/version":
            result = {"data": {"version": "fixture"}}
        elif path == "/pve/access/permissions":
            result = {
                "data": {}
                if self.server.limited_proxmox
                else {"/": {"VM.Audit": 1, "Sys.Audit": 1, "Datastore.Audit": 1}}
            }
        elif path == "/pve/nodes":
            result = {
                "data": [
                    {
                        "node": "node-a",
                        "status": "online",
                        "cpu": 0.12,
                        "mem": 1024**3,
                        "maxmem": 8 * 1024**3,
                        "maxcpu": 4,
                        "disk": 20 * 1024**3,
                        "maxdisk": 100 * 1024**3,
                    }
                ]
            }
        elif path == "/pve/nodes/node-a/rrddata":
            result = {
                "data": [
                    {
                        "time": int(time.time()) - offset,
                        "cpu": 0.12 + offset / 10000,
                        "memused": 1024**3,
                        "memtotal": 8 * 1024**3,
                        "rootused": 20 * 1024**3,
                        "roottotal": 100 * 1024**3,
                        "netin": 12000,
                        "netout": 4000,
                        "diskread": 1000,
                        "diskwrite": 500,
                    }
                    for offset in (120, 60, 0)
                ]
            }
        elif path.endswith("/stats"):
            result = {
                "memory_stats": {
                    "usage": 256 * 1024**2,
                    "limit": 1024**3,
                    "stats": {"inactive_file": 16 * 1024**2},
                },
                "cpu_stats": {
                    "system_cpu_usage": 2000,
                    "cpu_usage": {"total_usage": 150},
                },
                "precpu_stats": {
                    "system_cpu_usage": 1000,
                    "cpu_usage": {"total_usage": 100},
                },
                "networks": {"eth0": {"rx_bytes": 10000, "tx_bytes": 5000}},
                "blkio_stats": {
                    "io_service_bytes_recursive": [
                        {"op": "Read", "value": 1000},
                        {"op": "Write", "value": 500},
                    ]
                },
            }
        elif path == "/pve/cluster/resources":
            result = {
                "data": [
                    {
                        "vmid": 9010,
                        "name": "web-vm",
                        "type": "qemu",
                        "node": "node-a",
                        "status": "running",
                        "cpu": 0.1,
                        "mem": 1024**3,
                        "maxmem": 2 * 1024**3,
                    },
                    {
                        "vmid": 9011,
                        "name": "database-lxc",
                        "type": "lxc",
                        "node": "node-a",
                        "status": "stopped",
                        "mem": 0,
                        "maxmem": 1024**3,
                    },
                ]
            }
        elif path == "/pve/nodes/node-a/storage":
            result = {
                "data": [
                    {"storage": "local-lvm", "active": 1, "content": "images,rootdir"},
                    {"storage": "local", "active": 1, "content": "iso,vztmpl"},
                ]
            }
        elif path == "/pve/nodes/node-a/network":
            result = {"data": [{"iface": "vmbr0", "type": "bridge"}]}
        elif re.fullmatch(r"/pve/nodes/node-a/(qemu/9010|lxc/9011)/config", path):
            result = {
                "data": {
                    "cores": 2,
                    "memory": 2048,
                    "name": "web-vm",
                    "hostname": "database-lxc",
                }
            }
        elif re.fullmatch(
            r"/pve/nodes/node-a/(qemu/9010|lxc/9011)/status/current", path
        ):
            result = {"data": {"status": "running" if "/qemu/" in path else "stopped"}}
        elif path == "/pve/nodes/node-a/storage/local/content":
            result = {
                "data": [
                    {
                        "volid": "local:iso/debian.iso"
                        if query.get("content") == ["iso"]
                        else "local:vztmpl/debian.tar.zst"
                    }
                ]
            }
        elif path == "/portainer/endpoints":
            result = [
                {
                    "Id": 1,
                    "Name": "Docker production",
                    "Type": 1,
                    "Status": 1,
                    "Snapshots": [
                        {"RunningContainerCount": 1, "StoppedContainerCount": 0}
                    ],
                },
                {"Id": 2, "Name": "Offline agent", "Type": 2, "Status": 2},
            ]
        elif path == "/portainer/endpoints/1/docker/containers/json":
            result = [
                {
                    "Id": CONTAINER_ID,
                    "Names": ["/api-web"],
                    "Image": "nginx:stable",
                    "State": "running",
                    "Ports": [{"PublicPort": 8080, "PrivatePort": 80, "Type": "tcp"}],
                }
            ]
        elif path == "/docker/containers/json":
            result = [
                {
                    "Id": CONTAINER_ID,
                    "Names": ["/edge-api"],
                    "Image": "nginx:stable",
                    "State": "running",
                    "Ports": [{"PublicPort": 8080, "PrivatePort": 80, "Type": "tcp"}],
                }
            ]
        elif path in (
            f"/portainer/endpoints/1/docker/containers/{CONTAINER_ID}/logs",
            f"/docker/containers/{CONTAINER_ID}/logs",
        ):
            # Docker multiplexed stdout frame: stream=1, size=11, payload="fixture-log"
            result = b"\x01\x00\x00\x00\x00\x00\x00\x0bfixture-log"
            encoded = result
            self.send_response(200)
            self.send_header("Content-Type", "application/octet-stream")
            self.send_header("Content-Length", str(len(encoded)))
            self.end_headers()
            self.wfile.write(encoded)
            return
        elif path == "/portainer/stacks":
            result = [{"Id": 10, "Name": "web-stack", "EndpointId": 1, "Status": 1}]
        else:
            result = {}
        if self.server.limited_proxmox and path in (
            "/pve/cluster/resources",
            "/pve/nodes/node-a/storage",
        ):
            result = {"data": []}
        encoded = json.dumps(result).encode()
        self.send_response(200)
        self.send_header("Content-Type", "application/json")
        self.send_header("Content-Length", str(len(encoded)))
        self.end_headers()
        self.wfile.write(encoded)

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
                # PHP built-in server can drop a keep-alive after a worker abort;
                # one retry on a fresh connection covers that flake.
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

    def login(self, username="admin"):
        _, page = self.request()
        return self.request(
            "route=login",
            {"csrf": hidden(page, "csrf"), "username": username, "password": PASSWORD},
        )


class Harness:
    def __init__(
        self,
        read_only=False,
        limited_proxmox=False,
        server_env=None,
        handler=FixtureHandler,
        with_docker=False,
    ):
        self.temporary = tempfile.TemporaryDirectory()
        self.directory = Path(self.temporary.name)
        self.fixture = http.server.ThreadingHTTPServer(("127.0.0.1", 0), handler)
        self.fixture.requests = []
        self.fixture.limited_proxmox = limited_proxmox
        self.thread = threading.Thread(target=self.fixture.serve_forever, daemon=True)
        self.thread.start()
        endpoint = f"http://127.0.0.1:{self.fixture.server_port}"
        self.config = {
            "providers": {
                "proxmox": {
                    "enabled": True,
                    "endpoint": endpoint + "/pve",
                    "auth": {
                        "token_id": "fixture@pve!api",
                        "token_secret": "fixture-secret",
                    },
                },
                "portainer": {
                    "enabled": True,
                    "endpoint": endpoint + "/portainer",
                    "auth": {"api_key": "fixture-api-key"},
                },
            }
        }
        if with_docker:
            self.config["providers"]["docker"] = {
                "enabled": True,
                "endpoint": endpoint + "/docker",
                "auth": {},
            }
        self.config_path = self.directory / "providers.json"
        self.config_path.write_text(json.dumps(self.config))
        self.env = os.environ | {
            "SMF_WEBUI_PASSWORD_MIN_LENGTH": "12",
            "SMF_PROVIDERS_CONFIG": str(self.config_path),
            "SMF_WEBUI_USERS_FILE": str(self.directory / "users.json"),
            "SMF_WEBUI_STATE_DIR": str(self.directory / "state"),
            "SMF_WEBUI_DB_DSN": "sqlite:" + str(self.directory / "webui.sqlite3"),
            "SMF_WEBUI_LANGUAGE": "de",
            "SMF_WEBUI_SECURE_COOKIE": "0",
            "SMF_WEBUI_READ_ONLY": "1" if read_only else "0",
        }
        for role in ("admin", "operator", "viewer"):
            subprocess.run(
                [PHP, "webui/setup/create-user.php", role, role],
                cwd=ROOT,
                env=self.env,
                input=PASSWORD.encode(),
                stdout=subprocess.DEVNULL,
                check=True,
            )
        self.env.update(server_env or {})
        with socket.socket() as reservation:
            reservation.bind(("127.0.0.1", 0))
            port = reservation.getsockname()[1]
        self.base = f"http://127.0.0.1:{port}"
        self.log = (self.directory / "php.log").open("w+")
        self.server = subprocess.Popen(
            [PHP, "-S", f"127.0.0.1:{port}", "-t", "webui/public"],
            cwd=ROOT,
            env=self.env,
            stdout=self.log,
            stderr=self.log,
        )
        for _ in range(100):
            try:
                status, _ = Browser(self.base).request()
                if status != 200:
                    self.log.seek(0)
                    failure = self.log.read()
                    self.__exit__()
                    raise AssertionError(failure)
                break
            except urllib.error.URLError:
                time.sleep(0.05)
        else:
            raise AssertionError("PHP fixture did not start")

    def __enter__(self):
        return self

    def __exit__(self, *args):
        # Terminate the built-in PHP server first so it releases php.log on Windows.
        try:
            self.server.terminate()
            self.server.wait(timeout=10)
        except Exception:
            try:
                self.server.kill()
                self.server.wait(timeout=5)
            except Exception:
                pass
        try:
            self.log.flush()
        except Exception:
            pass
        try:
            self.log.close()
        except Exception:
            pass
        self.log = None
        try:
            self.fixture.shutdown()
            self.fixture.server_close()
        except Exception:
            pass
        self.thread.join(timeout=3)
        # Brief pause helps Windows release file handles before TemporaryDirectory cleanup.
        if os.name == "nt":
            time.sleep(0.05)
        try:
            self.temporary.cleanup()
        except PermissionError:
            time.sleep(0.2)
            self.temporary.cleanup()

    def writes(self):
        return [r for r in self.fixture.requests if r["method"] != "GET"]
