"""N13: HTTP contract for Public API (api/v1) against the PHP fixture harness."""

from __future__ import annotations

import json
import subprocess
import tempfile
import unittest
import urllib.error
import urllib.request
from pathlib import Path

from workspace_fixture import PHP, PASSWORD, ROOT, Browser, Harness


class PublicApiHttpTest(unittest.TestCase):
    def test_health_providers_inventory_with_bearer(self) -> None:
        with Harness() as app:
            token = self._create_token(app)
            opener = urllib.request.build_opener()

            def api_get(path: str, bearer: str | None = None) -> tuple[int, dict]:
                request = urllib.request.Request(f"{app.base}/?route=api/v1/{path}")
                if bearer:
                    request.add_header("Authorization", f"Bearer {bearer}")
                try:
                    with opener.open(request, timeout=10) as response:
                        return response.status, json.loads(response.read().decode())
                except urllib.error.HTTPError as error:
                    body = error.read().decode()
                    try:
                        payload = json.loads(body)
                    except json.JSONDecodeError:
                        payload = {"raw": body}
                    return error.code, payload

            status, health = api_get("health")
            self.assertEqual(status, 200)
            self.assertTrue(health.get("success"))
            self.assertEqual(health.get("data", {}).get("access"), "public-minimal")

            status, denied = api_get("providers")
            self.assertEqual(status, 401)

            status, providers = api_get("providers", token)
            self.assertEqual(status, 200)
            self.assertTrue(providers.get("success"))
            blob = json.dumps(providers.get("data", {}))
            self.assertIn("proxmox", blob)

            status, inventory = api_get("inventory", token)
            self.assertEqual(status, 200)
            self.assertTrue(inventory.get("success"))

            browser = Browser(app.base)
            browser.login("admin")
            status, page = browser.request("route=api/v1/health")
            self.assertEqual(status, 200)
            self.assertIn("webui_version", page)

    def _create_token(self, app: Harness) -> str:
        script = r"""
<?php
require getenv('SMF_PROJECT') . '/webui/bootstrap.php';
use Smf\WebUi\Core\{ApiTokenStore, DatabaseManager};
$state = getenv('SMF_WEBUI_STATE_DIR');
$db = DatabaseManager::fromEnvironment($state);
$db->migrate(getenv('SMF_PROJECT'));
$store = new ApiTokenStore($db);
$created = $store->create('admin', 'n13-http', ['read', 'admin']);
echo $created['token'];
"""
        with tempfile.NamedTemporaryFile("w", suffix=".php", delete=False, encoding="utf-8") as handle:
            handle.write(script)
            path = Path(handle.name)
        try:
            env = dict(app.env)
            env["SMF_PROJECT"] = str(ROOT)
            result = subprocess.run(
                [PHP, str(path)],
                cwd=ROOT,
                env=env,
                capture_output=True,
                text=True,
                check=True,
            )
            token = result.stdout.strip()
            self.assertTrue(token.startswith("smf_"), result.stderr)
            return token
        finally:
            path.unlink(missing_ok=True)


if __name__ == "__main__":
    unittest.main()
