import tempfile
import unittest
from pathlib import Path

from check_ci_inputs import missing_inputs


class CiInputTests(unittest.TestCase):
    def test_missing_php_runner_and_transitive_browser_fixtures_are_reported(self):
        with tempfile.TemporaryDirectory() as folder:
            root = Path(folder)
            (root / "webui/browser_tests").mkdir(parents=True)
            (root / "webui/browser_tests/test_sample.py").write_text(
                "from pathlib import Path\nfrom playwright.sync_api import expect\n"
                "from analytics_fixture import fixture\nimport plain_fixture\n",
                encoding="utf-8",
            )
            (root / "webui/tests").mkdir()
            (root / "webui/tests/analytics_fixture.py").write_text(
                "from workspace_fixture import Harness\n"
                "CONTRACT = 'analytics_contract.php'\n",
                encoding="utf-8",
            )
            missing = missing_inputs(root)
            self.assertIn("webui/tests/run.php", missing)
            self.assertIn("webui/tests/workspace_fixture.py", missing)
            self.assertIn("webui/tests/analytics_contract.php", missing)
            self.assertIn("webui/tests/plain_fixture.py", missing)
            self.assertNotIn("webui/tests/pathlib.py", missing)
            self.assertNotIn("webui/tests/playwright.py", missing)
            for name in missing:
                (root / name).parent.mkdir(parents=True, exist_ok=True)
                (root / name).write_text("", encoding="utf-8")
            self.assertEqual(missing_inputs(root), [])
            tracked = {
                p.relative_to(root).as_posix() for p in root.rglob("*") if p.is_file()
            }
            tracked.remove("webui/tests/workspace_fixture.py")
            self.assertEqual(
                missing_inputs(root, tracked), ["webui/tests/workspace_fixture.py"]
            )


if __name__ == "__main__":
    unittest.main()
