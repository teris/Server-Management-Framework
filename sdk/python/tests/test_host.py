"""SSH protocol integration with an in-process fixture server, never a real host."""

import base64
import hashlib
import json
import os
import re
import socket
import tempfile
import threading
import time
from pathlib import Path

import pytest

from smf_sdk.host import host_request

paramiko = pytest.importorskip("paramiko")
ROOT = Path(__file__).resolve().parents[3]


class SshFixture:
    def __init__(self):
        self.key = paramiko.RSAKey.generate(2048)
        self.fingerprint = "SHA256:" + base64.b64encode(
            hashlib.sha256(self.key.asbytes()).digest()
        ).decode().rstrip("=")
        self.socket = socket.socket()
        self.socket.bind(("127.0.0.1", 0))
        self.socket.listen(10)
        self.socket.settimeout(0.2)
        self.port = self.socket.getsockname()[1]
        self.closed = False
        self.workers = []
        self.received = []
        self.thread = threading.Thread(target=self.accept, daemon=True)
        self.thread.start()

    def accept(self):
        while not self.closed:
            try:
                client, _ = self.socket.accept()
            except TimeoutError:
                continue
            except OSError:
                break
            worker = threading.Thread(target=self.serve, args=(client,), daemon=True)
            self.workers.append(worker)
            worker.start()

    def serve(self, client):
        parent = self

        class Server(paramiko.ServerInterface):
            def __init__(self):
                self.ready = threading.Event()
                self.command = ""

            def check_auth_password(self, username, password):
                return (
                    paramiko.AUTH_SUCCESSFUL
                    if username == "root" and password == "fixture-ssh-secret"
                    else paramiko.AUTH_FAILED
                )

            def get_allowed_auths(self, username):
                return "password"

            def check_channel_request(self, kind, chanid):
                return paramiko.OPEN_SUCCEEDED

            def check_channel_pty_request(self, *args):
                return True

            def check_channel_exec_request(self, channel, command):
                self.command = command.decode()
                self.ready.set()
                return True

        transport = paramiko.Transport(client)
        server = Server()
        try:
            transport.add_server_key(self.key)
            transport.start_server(server=server)
            channel = transport.accept(5)
            if channel is None or not server.ready.wait(5):
                return
            marker = re.search(r"SMF_READY_[a-f0-9]+", server.command).group()
            channel.sendall((marker + "\n").encode())
            channel.settimeout(5)
            wire = b""
            while not wire.endswith(b"\n"):
                wire += channel.recv(8192)
            request = json.loads(wire)
            parent.received.append(request)
            channel.sendall(
                b"Installing fixture\nPassword: generated-secret\nsecret=fixture-app-secret\n"
            )
            channel.sendall(b"fixture-ssh-sec")
            time.sleep(0.05)
            channel.sendall(b"ret\nfixture-app-secret\nContinue? ")
            answer = channel.recv(4096)
            if answer:
                channel.sendall(
                    b"Accepted input\n" + answer + b"\n" + b"safe-line\n" * 9000
                )
            channel.send_exit_status(0)
        except (EOFError, OSError, paramiko.SSHException):
            pass
        finally:
            transport.close()

    def __enter__(self):
        return self

    def __exit__(self, *args):
        self.closed = True
        self.socket.close()
        self.thread.join(3)
        for worker in self.workers:
            worker.join(7)

    def connection(self):
        return {
            "host": "127.0.0.1",
            "port": self.port,
            "username": "root",
            "password": "fixture-ssh-secret",
            "fingerprint": self.fingerprint,
        }


def wait_status(directory, identifier, expected):
    deadline = time.monotonic() + 15
    while time.monotonic() < deadline:
        result = host_request("status", {"state_dir": directory, "id": identifier})
        assert result["success"], result
        if result["data"]["state"] in expected:
            return result["data"]
        time.sleep(0.1)
    raise AssertionError("SSH fixture job did not reach expected state")


def test_ssh_job_protocol_streaming_secrets_and_controls():
    with SshFixture() as server, tempfile.TemporaryDirectory() as state:
        os.chmod(state, 0o700)
        assert (
            host_request("probe", server.connection())["data"]["fingerprint"]
            == server.fingerprint
        )
        result = host_request(
            "start",
            {
                "state_dir": state,
                "node": "fixture-node",
                "script": "#!/bin/bash\necho fixture",
                "environment": {"var_pw": "fixture-app-secret"},
                "connection": server.connection(),
            },
        )
        assert result["success"], result
        identifier = result["data"]["id"]
        running = wait_status(state, identifier, {"running", "failed"})
        assert running["state"] == "running", running
        assert host_request(
            "input",
            {"state_dir": state, "id": identifier, "text": "fixture-input-secret\n"},
        )["success"]
        done = wait_status(state, identifier, {"completed", "failed"})
        assert done["state"] == "completed", done
        assert done["has_more"]
        all_text = done["text"]
        while done["has_more"]:
            done = host_request(
                "status",
                {"state_dir": state, "id": identifier, "offset": done["offset"]},
            )["data"]
            all_text += done["text"]
        assert all_text.count("safe-line") == 9000
        assert "Continue?" in all_text
        for secret in (
            "fixture-ssh-secret",
            "fixture-app-secret",
            "fixture-input-secret",
            "generated-secret",
        ):
            for file in Path(state).rglob("*"):
                if file.is_file():
                    assert secret not in file.read_text()
        assert server.received[0]["node"] == "fixture-node"
        assert (
            host_request("input", {"state_dir": state, "id": identifier, "text": "x"})[
                "status_code"
            ]
            == 409
        )
        result = host_request(
            "start",
            {
                "state_dir": state,
                "node": "fixture-node",
                "script": "#!/bin/bash\necho fixture",
                "environment": {},
                "connection": server.connection() | {"fingerprint": "SHA256:wrong"},
            },
        )
        failed = wait_status(state, result["data"]["id"], {"failed"})
        assert failed["error"] == "ssh_host_key_mismatch"
        result = host_request(
            "start",
            {
                "state_dir": state,
                "node": "fixture-node",
                "script": "#!/bin/bash\necho fixture",
                "environment": {},
                "connection": server.connection(),
            },
        )
        identifier = result["data"]["id"]
        wait_status(state, identifier, {"running"})
        assert host_request("cancel", {"state_dir": state, "id": identifier})["success"]
        assert wait_status(state, identifier, {"cancelled"})["error"] == "ssh_cancelled"


def test_runner_parity_and_invalid_requests():
    source = (ROOT / "sdk/python/smf_sdk/_host_runner.py").read_bytes()
    assert source == (ROOT / "sdk/php/src/Host/host_runner.py").read_bytes()
    assert source == (ROOT / "sdk/rust/src/host_runner.py").read_bytes()
    assert host_request("arbitrary", {})["error"] == "ssh_invalid"
    assert (
        host_request("start", {"connection": {"host": "bad;host"}})["error"]
        == "ssh_invalid"
    )
