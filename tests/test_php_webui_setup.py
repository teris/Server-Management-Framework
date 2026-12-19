"""Syntax and dry-run checks for deploy/php-webui/setup.sh (no root, no apt)."""

from __future__ import annotations

import os
import shutil
import subprocess
import unittest
from pathlib import Path

ROOT = Path(__file__).resolve().parents[1]
SETUP = ROOT / "deploy" / "php-webui" / "setup.sh"


def _wsl_path(path: Path) -> str:
    resolved = path.resolve()
    posix = resolved.as_posix()
    if os.name == "nt" and len(resolved.drive) == 2 and posix[1:3] == ":/":
        return f"/mnt/{resolved.drive[0].lower()}{posix[2:]}"
    return posix


def _bash_command(script_args: list[str]) -> list[str] | None:
    """Return a command list that can execute bash scripts with LF paths."""
    if os.name == "nt":
        wsl = shutil.which("wsl")
        if wsl:
            return [wsl, "bash", *script_args]
        git_bash = Path(r"C:\Program Files\Git\bin\bash.exe")
        if git_bash.is_file():
            return [str(git_bash), *script_args]
        return None
    bash = shutil.which("bash")
    return [bash, *script_args] if bash else None


class PhpWebuiSetupTests(unittest.TestCase):
    def test_script_exists_and_documents_password_rules(self):
        self.assertTrue(SETUP.is_file())
        text = SETUP.read_text(encoding="utf-8")
        self.assertIn("#!/usr/bin/env bash", text)
        self.assertIn("SMF_SETUP_ADMIN_PASSWORD", text)
        self.assertIn("--dry-run", text)
        self.assertIn("--db", text)
        self.assertIn("write_database_json", text)
        self.assertIn("providers.example.json", text)
        self.assertIn("Never pass passwords as argv", text)
        self.assertIn("curl", text)
        self.assertIn("--exclude 'config/providers.json'", text)
        self.assertIn("--exclude 'config/webui-users.json'", text)
        self.assertNotIn("\r\n", text)

    def test_bash_syntax(self):
        cmd = _bash_command(["-n", _wsl_path(SETUP) if os.name == "nt" else str(SETUP)])
        if not cmd:
            self.skipTest("bash/wsl not available")
        subprocess.run(cmd, check=True, cwd=ROOT)

    def test_dry_run_plan(self):
        source = _wsl_path(ROOT) if os.name == "nt" else str(ROOT)
        script = _wsl_path(SETUP) if os.name == "nt" else str(SETUP)
        inner = [
            script,
            "--dry-run",
            "--hostname",
            "setup-test.example",
            "--php",
            "8.4",
            "--source",
            source,
        ]
        cmd = _bash_command(inner)
        if not cmd:
            self.skipTest("bash/wsl not available")
        result = subprocess.run(
            cmd,
            cwd=ROOT,
            env=os.environ.copy(),
            capture_output=True,
            text=True,
            check=False,
        )
        self.assertEqual(result.returncode, 0, result.stdout + result.stderr)
        combined = result.stdout + result.stderr
        self.assertIn("dry-run", combined.lower())
        self.assertIn("php8.4-fpm", combined)
        self.assertIn("curl", combined)
        self.assertIn("providers.json", combined)
        self.assertIn("Next steps", combined)

    def test_shellcheck_when_available(self):
        if os.name == "nt":
            wsl = shutil.which("wsl")
            if not wsl:
                self.skipTest("wsl not available")
            probe = subprocess.run(
                [wsl, "bash", "-lc", "command -v shellcheck"],
                capture_output=True,
                text=True,
                check=False,
            )
            if probe.returncode != 0:
                self.skipTest("shellcheck not installed")
            subprocess.run(
                [wsl, "bash", "-lc", f"shellcheck -x {_wsl_path(SETUP)}"],
                check=True,
                cwd=ROOT,
            )
            return
        shellcheck = shutil.which("shellcheck")
        if not shellcheck:
            self.skipTest("shellcheck not installed")
        subprocess.run([shellcheck, "-x", str(SETUP)], check=True, cwd=ROOT)


if __name__ == "__main__":
    unittest.main()
