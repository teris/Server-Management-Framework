import hashlib
import json
import tempfile
import unittest
from pathlib import Path
from urllib.parse import parse_qs

import httpx
from jsonschema import Draft202012Validator

from smf_sdk import ConfigLoader, ProviderRegistry
from smf_sdk.providers import (
    OVH,
    Docker,
    ISPConfig3,
    LetsEncrypt,
    Nextcloud,
    OpenGamePanel,
    Portainer,
)

ROOT = Path(__file__).resolve().parents[3]
BASE = {"endpoint": "https://provider.test/api"}


class ContractTests(unittest.TestCase):
    def test_schema_and_provider_catalog(self):
        schema = json.loads((ROOT / "sdk/spec/providers.schema.json").read_text())
        example = ConfigLoader.read(ROOT / "config/providers.example.json")
        Draft202012Validator.check_schema(schema)
        Draft202012Validator(schema).validate(example)
        with ProviderRegistry(example) as registry:
            self.assertEqual(registry.providers, {})

        catalog = json.loads((ROOT / "sdk/spec/operations.json").read_text())
        from smf_sdk.registry import CLASSES

        self.assertEqual(set(catalog), set(CLASSES))
        for key, group in catalog.items():
            for operation in group["operations"]:
                self.assertTrue(
                    callable(getattr(CLASSES[key], operation, None)),
                    f"{key}/{operation}",
                )

    def test_http_verbs_headers_paths_and_errors(self):
        calls = []

        def handler(request):
            calls.append(request)
            return httpx.Response(
                404 if request.method == "DELETE" else 200, json={"fixture": True}
            )

        provider = Docker(BASE, httpx.MockTransport(handler))
        self.addCleanup(provider.close)
        for method in ("GET", "POST", "PUT", "PATCH", "DELETE"):
            reply = provider.request(
                method, "/fixture", b"body", {"query": "a b"}, {"X-Test": "ok"}
            )
            request = calls[-1]
            self.assertEqual(
                (request.method, request.url.raw_path),
                (method, b"/api/fixture?query=a%20b"),
            )
            self.assertEqual(request.headers["x-test"], "ok")
            self.assertEqual(request.content, b"body")
            self.assertEqual(reply.data, {"fixture": True})
            self.assertEqual(reply.success, method != "DELETE")
        self.assertEqual(
            provider.request("GET", "https://other.invalid").status_code, 0
        )
        self.assertEqual(
            provider.request("GET", "/", headers={"Host": "other.invalid"}).status_code,
            0,
        )
        self.assertEqual(len(calls), 5)

    def test_nextcloud_ocs_and_ovh_wire_signature(self):
        def nextcloud(request):
            self.assertEqual(request.headers["ocs-apirequest"], "true")
            self.assertEqual(dict(request.url.params), {"format": "json"})
            self.assertEqual(request.content, b"userid=a%20b")
            return httpx.Response(
                200,
                json={
                    "ocs": {
                        "meta": {"status": "failure", "statuscode": 102},
                        "data": [],
                    }
                },
            )

        provider = Nextcloud(
            BASE | {"auth": {"username": "u", "password": "p"}},
            httpx.MockTransport(nextcloud),
        )
        self.addCleanup(provider.close)
        self.assertEqual(
            provider.create_users({"userid": "a b"}).error, "OCS error 102"
        )

        def ovh(request):
            if request.url.path.endswith("/auth/time"):
                return httpx.Response(200, text="1700000000")
            sign = (
                f"secret+consumer+{request.method}+{request.url}+".encode()
                + request.content
                + b"+1700000000"
            )
            self.assertEqual(
                request.headers["x-ovh-signature"],
                "$1$" + hashlib.sha1(sign).hexdigest(),
            )
            return httpx.Response(200, json={})

        auth = {
            "application_key": "application",
            "application_secret": "secret",
            "consumer_key": "consumer",
        }
        provider_ovh = OVH(BASE | {"auth": auth}, httpx.MockTransport(ovh))
        self.addCleanup(provider_ovh.close)
        self.assertTrue(
            provider_ovh.request(
                "PATCH", "/service", {"name": "new"}, {"id": "a b"}
            ).success
        )

    def test_portainer_environment_uses_multipart(self):
        def handler(request):
            self.assertEqual(request.headers["x-api-key"], "key")
            self.assertTrue(
                request.headers["content-type"].startswith(
                    "multipart/form-data; boundary="
                )
            )
            self.assertIn(b'name="Name"\r\n\r\ndemo', request.content)
            return httpx.Response(200, json={"Id": 1})

        provider = Portainer(
            BASE | {"auth": {"api_key": "key"}}, httpx.MockTransport(handler)
        )
        self.addCleanup(provider.close)
        self.assertEqual(
            provider.create_environments(
                {"Name": "demo", "EndpointCreationType": 1}
            ).data,
            {"Id": 1},
        )

    def test_ogp_rpc_form(self):
        def handler(request):
            self.assertEqual(request.url.query, b"bridge/status")
            self.assertEqual(
                parse_qs(request.content.decode()),
                {"token": ["configured"], "bridge_key": ["key"], "home": ["42"]},
            )
            return httpx.Response(200, json={"status": "200", "message": [42]})

        provider = OpenGamePanel(
            BASE
            | {
                "auth": {
                    "username": "ogp",
                    "password": "secret",
                    "token": "configured",
                    "bridge_key": "key",
                }
            },
            httpx.MockTransport(handler),
        )
        self.addCleanup(provider.close)
        self.assertEqual(
            provider.game_server_status({"home": 42, "token": "override"}).data, [42]
        )

    def test_ogp_token_create_and_reuse(self):
        token = "ab" * 32
        calls = []

        def handler(request):
            calls.append(request)
            operation = request.url.query.decode()
            if operation == "token/create":
                self.assertEqual(
                    parse_qs(request.content.decode()),
                    {"user": ["ogp"], "password": ["secret"]},
                )
                return httpx.Response(200, json={"status": "200", "message": token})
            if operation == "token/test":
                self.assertEqual(parse_qs(request.content.decode()), {"token": [token]})
                return httpx.Response(200, json={"status": "200", "message": "ok"})
            self.assertEqual(operation, "server/list")
            self.assertEqual(parse_qs(request.content.decode()), {"token": [token]})
            return httpx.Response(200, json={"status": "200", "message": [{"id": 1}]})

        provider = OpenGamePanel(
            BASE | {"auth": {"username": "ogp", "password": "secret"}},
            httpx.MockTransport(handler),
        )
        self.addCleanup(provider.close)
        self.assertEqual(provider.create_token().data, token)
        self.assertTrue(provider.test_token().success)
        self.assertEqual(provider.list_agents().data, [{"id": 1}])
        self.assertEqual(len(calls), 3)

    def test_ispconfig_json_and_soap_sessions(self):
        for protocol in ("json", "soap"):
            calls = []

            def handler(request, calls=calls, protocol=protocol):
                index = len(calls)
                calls.append(request)
                operation = ["login", "client_get", "logout"][index]
                value = ["session", "client", "done"][index]
                if protocol == "json":
                    self.assertEqual(request.url.query.decode(), operation)
                    if index:
                        self.assertEqual(
                            json.loads(request.content)["session_id"], "session"
                        )
                    return httpx.Response(200, json={"code": "ok", "response": value})
                self.assertEqual(
                    request.headers["soapaction"], f'"urn:ISPConfig#{operation}"'
                )
                self.assertIn(operation.encode(), request.content)
                if index:
                    self.assertIn(b">session<", request.content)
                return httpx.Response(
                    200,
                    text='<s:Envelope xmlns:s="http://schemas.xmlsoap.org/soap/envelope/" '
                    'xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance" '
                    'xmlns:xsd="http://www.w3.org/2001/XMLSchema">'
                    f'<s:Body><{operation}Response><return xsi:type="xsd:string">{value}'
                    f"</return></{operation}Response></s:Body></s:Envelope>",
                )

            auth = {"username": "u", "password": "p"}
            provider = ISPConfig3(
                BASE | {"auth": auth, "protocol": protocol},
                httpx.MockTransport(handler),
            )
            self.addCleanup(provider.close)
            reply = provider.get_client({"client_id": 42, "session_id": "override"})
            self.assertTrue(reply.success, protocol)
            self.assertEqual(reply.data, "client")
            self.assertEqual(len(calls), 3)

    def test_certbot_archives_only_the_public_chain(self):
        with tempfile.TemporaryDirectory() as path:
            directory = Path(path)
            lineage = directory / "live" / "example.test"
            lineage.mkdir(parents=True)
            (lineage / "fullchain.pem").write_text("public")
            (lineage / "privkey.pem").write_text("private")
            archive = directory / "snapshots"
            provider = LetsEncrypt(
                {"protocol": "certbot", "config_dir": path, "archive_dir": str(archive)}
            )
            try:
                reply = provider.archive_certificate("example.test")
                self.assertEqual(reply.status_code, 201)
                self.assertEqual(
                    provider.list_archived_certificates().data, [reply.data["file"]]
                )
                self.assertEqual((archive / reply.data["file"]).read_text(), "public")
            finally:
                provider.close()

    def test_letsencrypt_protocols_validate(self):
        certbot = ConfigLoader.enabled(
            {
                "providers": {
                    "letsencrypt": {
                        "enabled": True,
                        "protocol": "certbot",
                        "auth": {},
                        "config_dir": "/etc/letsencrypt",
                        "archive_dir": "/etc/letsencrypt/archive",
                    }
                }
            }
        )
        self.assertEqual(certbot["letsencrypt:default"]["protocol"], "certbot")
        ssh = ConfigLoader.enabled(
            {
                "providers": {
                    "letsencrypt": {
                        "enabled": True,
                        "protocol": "ssh",
                        "auth": {
                            "host": "certs.example",
                            "username": "root",
                            "password": "secret",
                            "fingerprint": "SHA256:" + ("A" * 43),
                        },
                        "config_dir": "/etc/letsencrypt",
                        "archive_dir": "/etc/letsencrypt/archive",
                    }
                }
            }
        )
        self.assertEqual(ssh["letsencrypt:default"]["protocol"], "ssh")
        with self.assertRaises(ValueError):
            ConfigLoader.enabled(
                {
                    "providers": {
                        "letsencrypt": {
                            "enabled": True,
                            "protocol": "ssh",
                            "auth": {
                                "host": "certs.example",
                                "username": "root",
                                "fingerprint": "SHA256:" + ("A" * 43),
                            },
                            "config_dir": "/etc/letsencrypt",
                            "archive_dir": "/etc/letsencrypt/archive",
                        }
                    }
                }
            )
        multi = ConfigLoader.enabled(
            {
                "providers": {
                    "letsencrypt": {
                        "instances": {
                            "default": {
                                "enabled": True,
                                "display_name": "Lokal",
                                "protocol": "certbot",
                                "auth": {},
                                "config_dir": "/etc/letsencrypt",
                                "archive_dir": "/etc/letsencrypt/archive",
                            },
                            "edge-01": {
                                "enabled": True,
                                "display_name": "Edge SSH",
                                "protocol": "ssh",
                                "auth": {
                                    "host": "edge.example",
                                    "username": "root",
                                    "password": "secret",
                                    "fingerprint": "SHA256:" + ("B" * 43),
                                },
                                "config_dir": "/etc/letsencrypt",
                                "archive_dir": "/etc/letsencrypt/archive",
                            },
                        }
                    }
                }
            }
        )
        self.assertIn("letsencrypt:default", multi)
        self.assertIn("letsencrypt:edge-01", multi)
        with self.assertRaises(ValueError):
            ConfigLoader.enabled(
                {
                    "providers": {
                        "letsencrypt": {
                            "instances": {
                                "Bad_Slug": {
                                    "enabled": True,
                                    "display_name": "Bad",
                                    "protocol": "certbot",
                                    "auth": {},
                                    "config_dir": "/etc/letsencrypt",
                                    "archive_dir": "/etc/letsencrypt/archive",
                                }
                            }
                        }
                    }
                }
            )


if __name__ == "__main__":
    unittest.main()
