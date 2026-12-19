"""Optional headless SSH execution backend shared by all three SMF SDKs.

Authentication is passed through anonymous stdin pipes and lives only in memory.
Only sanitized output and non-credential job metadata are written to private files.
"""

import base64
import hashlib
import importlib
import io
import json
import os
import re
import secrets
import socket
import subprocess
import sys
import tempfile
import time
from pathlib import Path


def response(data=None, error=None, status=200):
    return {
        "success": error is None,
        "status_code": status,
        "data": data,
        "error": error,
        "raw": "",
    }


def save(path, data):
    fd, temporary = tempfile.mkstemp(prefix=".job-", dir=path.parent)
    try:
        with os.fdopen(fd, "w", encoding="utf-8") as file:
            json.dump(data, file, ensure_ascii=False)
        os.chmod(temporary, 0o600)
        os.replace(temporary, path)
    finally:
        if os.path.exists(temporary):
            os.unlink(temporary)


def directory(options, create=False):
    root = Path(
        options.get("state_dir")
        or str(
            Path(tempfile.gettempdir())
            / ("smf-host-" + str(os.getuid() if hasattr(os, "getuid") else "user"))
        )
    )
    if create:
        root.mkdir(mode=0o700, parents=True, exist_ok=True)
    if root.is_symlink() or not root.is_dir():
        raise ValueError("ssh_storage_invalid")
    if os.name == "posix" and (
        root.stat().st_uid != os.getuid() or root.stat().st_mode & 0o077
    ):
        raise ValueError("ssh_storage_invalid")
    return root


def connection_options(options):
    host = options.get("host", "")
    port = options.get("port", 22)
    username = options.get("username", "root")
    if not isinstance(host, str) or not re.fullmatch(
        r"[A-Za-z0-9][A-Za-z0-9.:-]{0,252}", host
    ):
        raise ValueError("ssh_invalid")
    if (
        not isinstance(port, int)
        or not 1 <= port <= 65535
        or not re.fullmatch(r"[A-Za-z_][A-Za-z0-9_.-]{0,63}", username)
    ):
        raise ValueError("ssh_invalid")
    return host, port, username


def connect(options, authenticate=True):
    paramiko = importlib.import_module("paramiko")
    host, port, username = connection_options(options)
    try:
        sock = socket.create_connection((host, port), timeout=12)
        transport = paramiko.Transport(sock)
        transport.start_client(timeout=12)
    except TimeoutError as error:
        raise TimeoutError("ssh_timeout") from error
    except OSError as error:
        raise ValueError("ssh_unreachable") from error
    except Exception as error:
        # Paramiko handshake failures (banner/kex) surface as SSHException/EOFError.
        raise ValueError("ssh_unreachable") from error
    fingerprint = "SHA256:" + base64.b64encode(
        hashlib.sha256(transport.get_remote_server_key().asbytes()).digest()
    ).decode().rstrip("=")
    if not authenticate:
        transport.close()
        return fingerprint
    # Form-urlencoded POSTs turn '+' into spaces; accept both encodings.
    expected = options.get("fingerprint") or ""
    if isinstance(expected, str):
        expected = expected.replace(" ", "+")
    try:
        matched = bool(expected) and secrets.compare_digest(fingerprint, expected)
    except (TypeError, ValueError):
        matched = False
    if not matched:
        transport.close()
        raise ValueError("ssh_host_key_mismatch")
    try:
        private_key = options.get("private_key") or ""
        passphrase = options.get("passphrase") or None
        password = options.get("password") or ""
        if not isinstance(private_key, str):
            private_key = ""
        if not isinstance(password, str):
            password = ""
        if passphrase is not None and not isinstance(passphrase, str):
            passphrase = None
        if private_key:
            key = None
            for name in ("Ed25519Key", "ECDSAKey", "RSAKey"):
                try:
                    key = getattr(paramiko, name).from_private_key(
                        io.StringIO(private_key),
                        password=passphrase,
                    )
                    break
                except (ValueError, paramiko.SSHException):
                    continue
            if key is None:
                raise ValueError("ssh_key_invalid")
            transport.auth_publickey(username, key)
        else:
            transport.auth_password(username, password)
        if not transport.is_authenticated():
            raise ValueError("ssh_auth_failed")
    except paramiko.AuthenticationException as error:
        transport.close()
        raise ValueError("ssh_auth_failed") from error
    except paramiko.SSHException as error:
        transport.close()
        raise ValueError("ssh_auth_failed") from error
    except BaseException:
        transport.close()
        raise
    return transport


REMOTE = r"""import base64,json,os,shutil,subprocess,sys,tempfile,signal
p=json.loads(sys.stdin.buffer.readline())
if os.geteuid()!=0 or not shutil.which('pveversion'):
 print('SMF_HOST_NOT_PROXMOX_ROOT',flush=True);sys.exit(126)
if subprocess.check_output(['hostname','-s'],text=True).strip()!=p['node']:
 print('SMF_HOST_NODE_MISMATCH',flush=True);sys.exit(126)
env=os.environ.copy();env.update(p['env']);env['TERM']='xterm-256color'
script=base64.b64decode(p['script']).decode()
if p.get('container'):
 os.execvpe('pct',['pct','exec',str(p['container']),'--','env',*[k+'='+v for k,v in p['env'].items()],'bash','-c',script],env)
keyfile=None
try:
 if env.get('CLOUDINIT_SSH_KEYS','').startswith(('ssh-','ecdsa-')):
  fd,keyfile=tempfile.mkstemp(prefix='smf-public-key-')
  with os.fdopen(fd,'w') as f:f.write(env['CLOUDINIT_SSH_KEYS']+'\n')
  env['CLOUDINIT_SSH_KEYS']=keyfile
 for sig in (signal.SIGHUP,signal.SIGTERM):
  signal.signal(sig,lambda s,f:sys.exit(128+s))
 sys.exit(subprocess.call(['/bin/bash','-c',script],env=env))
finally:
 if keyfile:os.unlink(keyfile)
"""


def worker(options):
    job = Path(options["job_path"])
    info_path = job / "info.json"
    info = json.loads(info_path.read_text())
    transport = channel = control = None
    started = time.monotonic()
    known = [
        str(value)
        for key, value in options.get("connection", {}).items()
        if key in ("password", "private_key", "passphrase") and value
    ]
    known += [
        value
        for key, value in options["environment"].items()
        if re.search("pw|pass|secret|token", key, re.I) and value
    ]

    def scrub(text):
        for value in sorted(known, key=len, reverse=True):
            text = text.replace(value, "[redacted]")
        return re.sub(
            r"(?im)^.*(?:password\s*[:=]|passwd\s*[:=]|secret\s*[:=]|token\s*[:=]|BEGIN.*PRIVATE KEY).*$",
            "[redacted]",
            text,
        )

    def update(**values):
        info.update(values, updated_at=int(time.time()))
        save(info_path, info)

    try:
        update(state="connecting", pid=os.getpid())
        transport = connect(options["connection"])
        control = socket.socket(socket.AF_INET, socket.SOCK_DGRAM)
        control.bind(("127.0.0.1", 0))
        control.setblocking(False)
        control_key = secrets.token_hex(24)
        update(
            state="running",
            control_port=control.getsockname()[1],
            control_key=control_key,
        )
        channel = transport.open_session(timeout=15)
        # A PTY also permits script-specific menus. Disable echo before sending the
        # initial private payload, so root passwords cannot be echoed into logs.
        channel.get_pty(term="xterm-256color", width=120, height=40)
        import shlex

        ready = "SMF_READY_" + secrets.token_hex(16)
        command = (
            "stty -echo -icanon; printf '\\n"
            + ready
            + "\\n'; python3 -u -c "
            + shlex.quote(REMOTE)
        )
        channel.exec_command(command)
        channel.settimeout(15)
        greeting = b""
        while ready.encode() not in greeting:
            chunk = channel.recv(8192)
            if not chunk or len(greeting) > 65536:
                raise ValueError("ssh_handshake_failed")
            greeting += chunk
        channel.settimeout(None)
        wire = {
            "node": options["node"],
            "env": options["environment"],
            "script": base64.b64encode(options["script"].encode()).decode(),
            "container": options.get("container"),
        }
        channel.sendall(json.dumps(wire) + "\n")
        pending = ""
        last_heartbeat = 0
        count = 0
        with (job / "output.log").open("a", encoding="utf-8", buffering=1) as output:
            os.chmod(job / "output.log", 0o600)
            while True:
                try:
                    message = json.loads(control.recv(8192))
                    if secrets.compare_digest(message.get("key", ""), control_key):
                        if message.get("cancel"):
                            channel.close()
                            update(state="cancelled", error="ssh_cancelled")
                            return
                        text = message.get("text", "")
                        if isinstance(text, str) and len(text.encode()) <= 4096:
                            if len(text.strip()) >= 4:
                                known.append(text.strip())
                            channel.sendall(text)
                except (BlockingIOError, ValueError):
                    pass
                if channel.recv_ready():
                    pending += channel.recv(32768).decode("utf-8", errors="replace")
                    parts = re.split(r"(?<=[\n\r])", pending)
                    pending = parts.pop()
                    for part in parts:
                        safe = scrub(part)
                        count += len(safe.encode())
                        if count > 16 * 1024 * 1024:
                            raise ValueError("ssh_output_limit")
                        output.write(safe)
                    if len(pending) > 65536:
                        # Do not publish a prefix of a very long secret line.
                        output.write("[redacted long line]\n")
                        pending = ""
                    elif re.search(r"(?:[:?]|\]|\))\s$", pending):
                        # Interactive prompts often have no newline. Withhold
                        # possible secret suffixes before making them visible.
                        if not any(
                            value.startswith(pending.split()[-1])
                            for value in known
                            if pending.split()
                        ):
                            output.write(scrub(pending))
                            pending = ""
                if time.monotonic() - started > options.get("timeout", 3600):
                    raise ValueError("ssh_timeout")
                if time.monotonic() - last_heartbeat > 2:
                    update()
                    last_heartbeat = time.monotonic()
                if channel.exit_status_ready() and not channel.recv_ready():
                    if pending:
                        output.write(scrub(pending))
                    code = channel.recv_exit_status()
                    update(
                        state="completed" if code == 0 else "failed",
                        exit_code=code,
                        error=None if code == 0 else "ssh_script_failed",
                    )
                    break
                time.sleep(0.04)
    except ModuleNotFoundError:
        update(state="failed", error="ssh_dependency_missing")
    except BaseException as error:
        reason = (
            str(error)
            if isinstance(error, ValueError) and str(error).startswith("ssh_")
            else "ssh_failed"
        )
        update(state="failed", error=reason)
    finally:
        if channel is not None:
            channel.close()
        if transport is not None:
            transport.close()
        if control is not None:
            control.close()
        # Authentication and application secrets never enter the metadata file.


def certbot_args(options):
    args = options.get("args", [])
    if not isinstance(args, list) or not 1 <= len(args) <= 40:
        raise ValueError("ssh_invalid")
    if args == ["--version"]:
        return ["certbot", "--version"]
    config_dir = options.get("config_dir", "")
    if not isinstance(config_dir, str) or not re.fullmatch(
        r"/[A-Za-z0-9._/-]{1,200}", config_dir
    ):
        raise ValueError("ssh_invalid")
    if args[0] not in ("certificates", "renew", "delete", "certonly"):
        raise ValueError("ssh_invalid")
    safe = re.compile(
        r"^(?:--(?:non-interactive|agree-tos|standalone|dry-run|cert-name|email|config-dir)|-d|[A-Za-z0-9][A-Za-z0-9_.@+-]{0,253})$"
    )
    for item in args:
        if not isinstance(item, str) or not safe.fullmatch(item) or ".." in item:
            raise ValueError("ssh_invalid")
    return ["certbot", *args, "--non-interactive", "--config-dir", config_dir]


def run_certbot(options):
    import shlex

    transport = connect(options)
    channel = None
    try:
        argv = certbot_args(options)
        timeout = options.get("timeout", 120)
        if not isinstance(timeout, int) or not 30 <= timeout <= 300:
            raise ValueError("ssh_invalid")
        # Non-interactive SSH often has a minimal PATH; resolve absolute binaries and
        # wrap with timeout so a hanging snap/wrapper cannot stall HostExecution.
        tail = shlex.join(argv[1:])
        limit = max(15, min(timeout - 5, 90))
        remote = (
            'export PATH="/usr/local/sbin:/usr/local/bin:/usr/sbin:/usr/bin:/sbin:/bin:'
            '/snap/bin${HOME:+:$HOME/.local/bin}${PATH:+:$PATH}"; '
            "CERTBOT=$(command -v certbot 2>/dev/null); "
            "for c in /usr/bin/certbot /usr/local/bin/certbot /snap/bin/certbot "
            '"${HOME:-}/.local/bin/certbot"; do '
            'if [ -z "$CERTBOT" ] && [ -x "$c" ]; then CERTBOT=$c; fi; done; '
            'if [ -z "$CERTBOT" ] || [ ! -x "$CERTBOT" ]; then '
            "printf '%s\\n' SMF_CERTBOT_NOT_FOUND \"PATH=$PATH\" >&2; exit 127; fi; "
            "printf '%s\\n' \"SMF_CERTBOT_BIN=$CERTBOT\" >&2; "
            "if command -v timeout >/dev/null 2>&1; then "
            f'exec timeout {limit} "$CERTBOT" {tail}; '
            f'else exec "$CERTBOT" {tail}; fi'
        )
        channel = transport.open_session()
        channel.settimeout(float(timeout))
        # Combine streams to avoid the classic stdout/stderr deadlock on remote noise.
        channel.set_combine_stderr(True)
        channel.exec_command("/bin/bash -c " + shlex.quote(remote))
        chunks = []
        total = 0
        deadline = time.time() + float(timeout)
        while True:
            if channel.recv_ready():
                piece = channel.recv(65536)
                if not piece:
                    break
                chunks.append(piece)
                total += len(piece)
                if total > 1024 * 1024:
                    break
                continue
            if channel.exit_status_ready():
                while channel.recv_ready():
                    piece = channel.recv(65536)
                    if not piece:
                        break
                    chunks.append(piece)
                    total += len(piece)
                    if total > 1024 * 1024:
                        break
                break
            if time.time() > deadline:
                raise TimeoutError("ssh_timeout")
            time.sleep(0.05)
        status = channel.recv_exit_status()
        text_out = b"".join(chunks).decode("utf-8", errors="replace")
        if status != 0:
            missing = status == 127 or "SMF_CERTBOT_NOT_FOUND" in text_out or "command not found" in text_out.lower()
            return response(
                {"exit_code": status, "output": text_out[:65536]},
                error="ssh_certbot_missing" if missing else "ssh_script_failed",
                status=400,
            )
        return response({"exit_code": 0, "output": text_out[:1048576]})
    finally:
        if channel is not None:
            channel.close()
        transport.close()


def run_docker_api(options):
    import shlex

    method = options.get("method", "GET")
    path = options.get("path", "/")
    socket_path = options.get("socket", "/var/run/docker.sock")
    headers = options.get("headers", [])
    body = options.get("body")
    if method not in {"GET", "POST", "PUT", "PATCH", "DELETE"}:
        raise ValueError("ssh_invalid")
    if (
        not isinstance(path, str)
        or not re.fullmatch(r"/[A-Za-z0-9._~!$&'()*+,;=:@%/?=-]{0,1023}", path)
        or ".." in path
    ):
        raise ValueError("ssh_invalid")
    if (
        not isinstance(socket_path, str)
        or not socket_path.startswith("/")
        or ".." in socket_path
        or not re.fullmatch(r"/[A-Za-z0-9._/-]{1,200}", socket_path)
    ):
        raise ValueError("ssh_invalid")
    if not isinstance(headers, list) or len(headers) > 32:
        raise ValueError("ssh_invalid")
    for header in headers:
        if (
            not isinstance(header, str)
            or len(header) > 1024
            or "
" in header
            or "" in header
            or not re.fullmatch(r"[A-Za-z0-9!#$%&'*+.^_`|~-]+: .+", header)
        ):
            raise ValueError("ssh_invalid")
    if body is not None and (
        not isinstance(body, str) or len(body.encode("utf-8", errors="replace")) > 1_048_576
    ):
        raise ValueError("ssh_invalid")
    timeout = options.get("timeout", 60)
    if not isinstance(timeout, int) or not 15 <= timeout <= 300:
        raise ValueError("ssh_invalid")
    transport = connect(options)
    channel = None
    try:
        argv = [
            "-sS",
            "-o",
            "-",
            "-w",
            "
SMF_HTTP_STATUS:%{http_code}",
            "--max-time",
            str(max(10, timeout - 5)),
            "--unix-socket",
            socket_path,
            "-X",
            method,
        ]
        for header in headers:
            argv.extend(["-H", header])
        if body is not None:
            argv.extend(["--data-binary", "@-"])
        argv.append("http://localhost" + path)
        remote = (
            "export PATH=\"/usr/local/sbin:/usr/local/bin:/usr/sbin:/usr/bin:/sbin:/bin:"
            "/snap/bin${PATH:+:$PATH}\"; "
            "CURL=$(command -v curl 2>/dev/null); "
            "for c in /usr/bin/curl /usr/local/bin/curl; do "
            "if [ -z \"$CURL\" ] && [ -x \"$c\" ]; then CURL=$c; fi; done; "
            "if [ -z \"$CURL\" ] || [ ! -x \"$CURL\" ]; then "
            "printf '%s\n' SMF_CURL_NOT_FOUND >&2; exit 127; fi; "
            "exec \"$CURL\" "
            + " ".join(shlex.quote(part) for part in argv)
        )
        channel = transport.open_session()
        channel.settimeout(float(timeout))
        channel.set_combine_stderr(True)
        channel.exec_command("/bin/bash -c " + shlex.quote(remote))
        if body is not None:
            payload = body.encode("utf-8", errors="replace")
            offset = 0
            while offset < len(payload):
                sent = channel.send(payload[offset:])
                if sent == 0:
                    break
                offset += sent
            channel.shutdown_write()
        chunks = []
        total = 0
        deadline = time.time() + float(timeout)
        while True:
            if channel.recv_ready():
                piece = channel.recv(65536)
                if not piece:
                    break
                chunks.append(piece)
                total += len(piece)
                if total > 2 * 1024 * 1024:
                    break
                continue
            if channel.exit_status_ready():
                while channel.recv_ready():
                    piece = channel.recv(65536)
                    if not piece:
                        break
                    chunks.append(piece)
                    total += len(piece)
                    if total > 2 * 1024 * 1024:
                        break
                break
            if time.time() > deadline:
                raise TimeoutError("ssh_timeout")
            time.sleep(0.05)
        status = channel.recv_exit_status()
        text_out = b"".join(chunks).decode("utf-8", errors="replace")
        http_status = 0
        marker = "
SMF_HTTP_STATUS:"
        if marker in text_out:
            body_text, _, tail = text_out.rpartition(marker)
            digits = "".join(ch for ch in tail.strip() if ch.isdigit())
            http_status = int(digits) if digits else 0
            text_out = body_text
        else:
            body_text = text_out
        if status != 0 and http_status == 0:
            missing = status == 127 or "SMF_CURL_NOT_FOUND" in text_out
            return response(
                {"exit_code": status, "output": text_out[:65536], "http_status": 0},
                error="ssh_curl_missing" if missing else "ssh_script_failed",
                status=400,
            )
        return response(
            {
                "exit_code": status,
                "output": text_out[:1048576],
                "http_status": http_status or (200 if status == 0 else 502),
            }
        )
    finally:
        if channel is not None:
            channel.close()
        transport.close()


def main(request):
    action = request.get("action")
    options = request.get("options", {})
    if action == "probe":
        return response({"fingerprint": connect(options, authenticate=False)})
    if action == "certbot":
        return run_certbot(options)
    if action == "docker":
        return run_docker_api(options)
    if action == "start":
        connection_options(options.get("connection", {}))
        if not re.fullmatch(
            r"[A-Za-z0-9][A-Za-z0-9_.-]{0,62}", options.get("node", "")
        ):
            raise ValueError("ssh_invalid")
        script = options.get("script", "")
        if not isinstance(script, str) or not 1 <= len(script.encode()) <= 512 * 1024:
            raise ValueError("ssh_invalid")
        environment = options.get("environment", {})
        if not isinstance(environment, dict) or any(
            not re.fullmatch(r"[A-Za-z_][A-Za-z0-9_]*", key)
            or not isinstance(value, str)
            or "\0" in value
            or len(value) > 16384
            for key, value in environment.items()
        ):
            raise ValueError("ssh_invalid")
        if not 60 <= options.get("timeout", 3600) <= 7200:
            raise ValueError("ssh_invalid")
        root = directory(options, create=True)
        job_id = options.get("job_id") or secrets.token_hex(16)
        if not isinstance(job_id, str) or not re.fullmatch(r"[a-f0-9]{32}", job_id):
            raise ValueError("ssh_invalid")
        job = root / job_id
        job.mkdir(mode=0o700)
        info = {
            "id": job_id,
            "state": "queued",
            "created_at": int(time.time()),
            "updated_at": int(time.time()),
            "error": None,
        }
        save(job / "info.json", info)
        options = options | {"job_path": str(job)}
        # Child input is an anonymous pipe. No credential queue or shell argv.
        process = subprocess.Popen(
            [sys.executable, "-u", "-c", Path(__file__).read_text(), "worker"],
            stdin=subprocess.PIPE,
            stdout=subprocess.DEVNULL,
            stderr=subprocess.DEVNULL,
            start_new_session=True,
        )
        assert process.stdin is not None
        process.stdin.write(json.dumps(options).encode())
        process.stdin.close()
        return response(info)
    root = directory(options)
    job_id = options.get("id", "")
    if not re.fullmatch(r"[a-f0-9]{32}", job_id):
        raise ValueError("ssh_invalid")
    job = root / job_id
    if job.is_symlink() or not (job / "info.json").is_file():
        return response(error="ssh_job_not_found", status=404)
    info = json.loads((job / "info.json").read_text())
    if (
        info["state"] in ("queued", "connecting", "running")
        and time.time() - info["updated_at"] > 90
    ):
        info.update(
            state="failed", error="ssh_worker_lost", updated_at=int(time.time())
        )
        save(job / "info.json", info)
    if action in ("input", "cancel"):
        if info["state"] != "running":
            return response(error="ssh_job_not_running", status=409)
        text = options.get("text", "")
        if not isinstance(text, str) or len(text.encode()) > 4096:
            raise ValueError("ssh_invalid")
        message = {
            "key": info["control_key"],
            "cancel": action == "cancel",
            "text": text,
        }
        with socket.socket(socket.AF_INET, socket.SOCK_DGRAM) as control:
            control.sendto(
                json.dumps(message).encode(), ("127.0.0.1", info["control_port"])
            )
        return response({"id": job_id, "accepted": True})
    if action != "status":
        raise ValueError("ssh_invalid")
    offset = options.get("offset", 0)
    if not isinstance(offset, int) or offset < 0:
        raise ValueError("ssh_invalid")
    text = ""
    if (job / "output.log").is_file():
        with (job / "output.log").open("rb") as file:
            file.seek(offset)
            data = file.read(65536)
            offset += len(data)
            text = data.decode("utf-8", errors="replace")
    public = {
        key: info.get(key)
        for key in ("id", "state", "created_at", "updated_at", "exit_code", "error")
    }
    remaining = (job / "output.log").is_file() and (
        job / "output.log"
    ).stat().st_size > offset
    return response(public | {"offset": offset, "text": text, "has_more": remaining})


if __name__ == "__main__":
    os.umask(0o077)
    try:
        data = json.loads(sys.stdin.readline())
        if len(sys.argv) > 1 and sys.argv[1] == "worker":
            worker(data)
        else:
            print(json.dumps(main(data)))
    except ModuleNotFoundError:
        print(json.dumps(response(error="ssh_dependency_missing", status=503)))
    except BaseException as error:
        message = str(error)
        if isinstance(error, ValueError) and message.startswith("ssh_"):
            code = message
        elif isinstance(error, TimeoutError) or message == "ssh_timeout":
            code = "ssh_timeout"
        elif isinstance(
            error, (ConnectionRefusedError, ConnectionResetError, BrokenPipeError)
        ):
            code = "ssh_unreachable"
        elif isinstance(error, OSError):
            code = "ssh_unreachable"
        else:
            code = "ssh_failed"
        detail = type(error).__name__
        if (
            message
            and not message.startswith("ssh_")
            and "password" not in message.lower()
        ):
            detail = (detail + ": " + message)[:180]
        print(json.dumps(response({"detail": detail}, error=code, status=400)))
