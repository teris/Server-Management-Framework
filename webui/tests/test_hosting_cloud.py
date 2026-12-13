import os
import subprocess
import unittest
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]


class HostingCloudWorkspaceTest(unittest.TestCase):
    def test_unified_wizard_contract(self):
        result = subprocess.run(
            [
                os.environ.get("SMF_PHP", "php"),
                "webui/tests/wizard_experience_contract.php",
            ],
            cwd=ROOT,
            capture_output=True,
            text=True,
        )
        self.assertEqual(result.returncode, 0, result.stdout + result.stderr)

    def test_workspace_and_mutation_guards(self):
        result = subprocess.run(
            [
                os.environ.get("SMF_PHP", "php"),
                "webui/tests/hosting_cloud_contract.php",
            ],
            cwd=ROOT,
            capture_output=True,
            text=True,
            check=False,
        )
        self.assertEqual(result.returncode, 0, result.stdout + result.stderr)
        self.assertIn("workspace contracts passed", result.stdout)


if __name__ == "__main__":
    unittest.main()
