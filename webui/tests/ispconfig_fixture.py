import json
import urllib.parse
from http.server import BaseHTTPRequestHandler

from workspace_fixture import Harness


class IspconfigApi(BaseHTTPRequestHandler):
    def do_POST(self):
        operation = urllib.parse.urlsplit(self.path).query
        payload = json.loads(
            self.rfile.read(int(self.headers.get("Content-Length", 0)))
        )
        self.server.requests.append({"operation": operation, "payload": payload})
        customer = {
            "client_id": 7,
            "sys_groupid": 1,
            "company_name": "Fixture customer",
            "username": "alice",
            "contact_name": "Alice Fixture",
            "email": "alice@example.test",
            "locked": "n",
            "limit_web_domain": 10,
            "bank_account_iban": "never-show-finance",
            "activation_code": "never-show-secret",
        }
        website = {
            "domain_id": 11,
            "domain": "fixture.example.test",
            "server_id": 1,
            "sys_groupid": 42,
            "parent_domain_id": 0,
            "type": "vhost",
            "php": "php-fpm",
            "ssi": "y",
            "ssl": "y",
            "ssl_letsencrypt": "y",
            "server_php_id": 5,
            "custom_php_ini": "memory_limit=256M\npassword=never-show-secret",
            "hd_quota": 1024,
            "active": "y",
            "ssl_key": "never-show-secret",
            "backup_password": "never-show-secret",
            "document_root": "/var/www/clients/client7/web11",
            "system_user": "web11",
            "system_group": "client7",
        }
        datasets = {
            "sites_web_domain_get": [website],
            "sites_ftp_user_get": [
                {
                    "ftp_user_id": 31,
                    "username": "fixture-ftp",
                    "parent_domain_id": 11,
                    "sys_groupid": 42,
                    "server_id": 1,
                    "quota_size": 1024,
                    "dir": website["document_root"],
                    "password": "never-show-secret",
                    "active": "y",
                }
            ],
            "sites_shell_user_get": [
                {
                    "shell_user_id": 41,
                    "username": "fixture-ssh",
                    "parent_domain_id": 11,
                    "sys_groupid": 42,
                    "server_id": 1,
                    "shell": "/bin/bash",
                    "active": "y",
                }
            ],
            "sites_database_get": [
                {
                    "database_id": 51,
                    "database_name": "fixture_db",
                    "parent_domain_id": 11,
                    "database_user_id": 61,
                    "sys_groupid": 42,
                    "server_id": 1,
                    "active": "y",
                }
            ],
            "sites_database_user_get": [
                {
                    "database_user_id": 61,
                    "database_user": "fixture_sql",
                    "sys_groupid": 42,
                    "server_id": 1,
                    "database_password": "never-show-secret",
                }
            ],
            "mail_domain_get": [
                {
                    "domain_id": 71,
                    "domain": "fixture.example.test",
                    "sys_groupid": 42,
                    "server_id": 1,
                    "dkim_private": "never-show-secret",
                    "active": "y",
                }
            ],
            "mail_user_get": [
                {
                    "mailuser_id": 81,
                    "email": "mail@fixture.example.test",
                    "sys_groupid": 42,
                    "server_id": 1,
                    "quota": 1024**3,
                    "active": "y",
                }
            ],
            "mail_forward_get": [
                {
                    "forwarding_id": 91,
                    "source": "alias@fixture.example.test",
                    "destination": "mail@fixture.example.test",
                    "sys_groupid": 42,
                    "active": "y",
                }
            ],
            "dns_zone_get": [
                {
                    "id": 201,
                    "origin": "fixture.example.test.",
                    "sys_groupid": 42,
                    "server_id": 1,
                    "ns": "ns.example.test.",
                    "mbox": "hostmaster.fixture.example.test.",
                    "ttl": 3600,
                    "active": "Y",
                }
            ],
            "domains_domain_get": [
                {"domain_id": 101, "domain": "fixture.example.test", "sys_groupid": 42}
            ],
            "server_get_all": [
                {
                    "server_id": 1,
                    "server_name": "fixture-host",
                    "web_server": 1,
                    "dns_server": 1,
                    "config": "password=never-show-secret",
                }
            ],
        }
        datasets.update(getattr(self.server, "datasets", {}))
        ids = {
            "sites_web_domain_get": "domain_id",
            "sites_ftp_user_get": "ftp_user_id",
            "sites_shell_user_get": "shell_user_id",
            "sites_database_get": "database_id",
            "sites_database_user_get": "database_user_id",
            "mail_domain_get": "domain_id",
            "mail_user_get": "mailuser_id",
            "mail_forward_get": "forwarding_id",
            "dns_zone_get": "id",
            "domains_domain_get": "domain_id",
        }
        if operation in ("login", "logout"):
            result = "fixture-session" if operation == "login" else True
        elif operation == "client_get_all":
            result = ["7"]
        elif operation == "client_get":
            result = (
                getattr(self.server, "clients", [customer])
                if payload.get("client_id") == -1
                else customer
                if payload.get("client_id") == 7
                else []
            )
        elif operation == "client_get_groupid":
            result = 42
        elif operation == "client_get_by_groupid":
            result = customer if payload.get("group_id") == 42 else []
        elif operation == "server_get_php_versions":
            result = [
                {
                    "server_php_id": 5,
                    "name": "PHP 8.3",
                    "php_fpm_init_script": "php8.3-fpm",
                }
            ]
        elif (
            operation.startswith("dns_")
            and operation.endswith("_get")
            and operation != "dns_zone_get"
        ):
            record_type = operation[4:-4].upper()
            result = (
                [
                    {
                        "id": 301,
                        "zone": 201,
                        "name": "www",
                        "type": record_type,
                        "data": "192.0.2.10",
                        "ttl": 300,
                        "active": "Y",
                    }
                ]
                if record_type == "A"
                else []
            )
        elif operation.endswith(("_add", "_update", "_delete")):
            result = 123 if operation.endswith("_add") else True
        else:
            result = datasets.get(operation, [])
            target = payload.get("primary_id", [])
            if isinstance(target, int):
                result = next((r for r in result if r[ids[operation]] == target), [])
            elif isinstance(target, dict):
                result = [
                    r
                    for r in result
                    if all(str(r.get(k, "")) == str(v) for k, v in target.items())
                ]
        response = json.dumps({"code": "ok", "response": result}).encode()
        self.send_response(200)
        self.send_header("Content-Type", "application/json")
        self.send_header("Content-Length", str(len(response)))
        self.end_headers()
        self.wfile.write(response)

    def log_message(self, *_):
        pass


class IspconfigHarness(Harness):
    def __init__(self, read_only=False):
        super().__init__(read_only=read_only)
        self.fixture.RequestHandlerClass = IspconfigApi
        self.config = {
            "providers": {
                "ispconfig": {
                    "enabled": True,
                    "endpoint": f"http://127.0.0.1:{self.fixture.server_port}/isp",
                    "auth": {"username": "fixture", "password": "fixture"},
                }
            }
        }
        self.config_path.write_text(json.dumps(self.config))

    def writes(self):
        allowed = {
            "login",
            "logout",
            "client_get_all",
            "client_get",
            "client_get_groupid",
            "client_get_by_groupid",
            "server_get_all",
            "server_get_php_versions",
            "sites_web_domain_get",
            "sites_ftp_user_get",
            "sites_shell_user_get",
            "sites_database_get",
            "sites_database_user_get",
            "mail_domain_get",
            "mail_user_get",
            "mail_forward_get",
            "dns_zone_get",
            "domains_domain_get",
            "sites_cron_get",
        }
        return [
            r
            for r in self.fixture.requests
            if r["operation"] not in allowed
            and not (
                r["operation"].startswith("dns_") and r["operation"].endswith("_get")
            )
        ]
