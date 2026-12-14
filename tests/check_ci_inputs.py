"""Check CI entry points and local test dependencies before expensive jobs start."""

import argparse
import ast
import re
import subprocess
import sys
from pathlib import Path

ROOT = Path(__file__).resolve().parents[1]
EXTERNAL_IMPORTS = {"playwright"}


def required_inputs(root: Path) -> set[str]:
    required = {
        "webui/tests/run.php",
        "webui/tests/dashboard_contract.php",
        "webui/tests/workspace_fixture.py",
        "webui/browser_tests/requirements.txt",
    }
    for workflow in (root / ".github/workflows").glob("*.yml"):
        required.update(
            re.findall(
                r"\bphp\s+(webui/tests/[\w.-]+\.php)",
                workflow.read_text(encoding="utf-8"),
            )
        )
    for directory in ("webui/tests", "webui/browser_tests"):
        for path in (root / directory).glob("*.py"):
            required.add(path.relative_to(root).as_posix())
            for node in ast.walk(ast.parse(path.read_text(encoding="utf-8"))):
                if isinstance(node, (ast.Import, ast.ImportFrom)):
                    names = (
                        [alias.name for alias in node.names]
                        if isinstance(node, ast.Import)
                        else [node.module]
                        if node.module
                        else []
                    )
                    for module in names:
                        name = module.split(".", 1)[0]
                        if name not in sys.stdlib_module_names | EXTERNAL_IMPORTS:
                            required.add("webui/tests/" + name + ".py")
                elif isinstance(node, ast.Constant) and isinstance(node.value, str):
                    value = node.value
                    if re.fullmatch(r"webui/tests/[\w.-]+\.php", value):
                        required.add(value)
                    elif re.fullmatch(r"[\w.-]+_contract\.php", value):
                        required.add("webui/tests/" + value)
    return required


def missing_inputs(root: Path, tracked: set[str] | None = None) -> list[str]:
    return sorted(
        path
        for path in required_inputs(root)
        if not (root / path).is_file() or tracked is not None and path not in tracked
    )


def main() -> int:
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument(
        "--filesystem-only",
        action="store_true",
        help="Validate an extracted source archive without Git tracking checks.",
    )
    options = parser.parse_args()
    tracked = None
    if not options.filesystem_only:
        result = subprocess.run(
            ["git", "ls-files", "-z"], cwd=ROOT, capture_output=True, check=False
        )
        if result.returncode:
            print("A Git checkout is required; use --filesystem-only for an archive.")
            return 1
        tracked = set(result.stdout.decode("utf-8").split("\0"))
    missing = missing_inputs(ROOT, tracked)
    if missing:
        print("CI inputs are missing or not tracked by Git:")
        for path in missing:
            print("  " + path)
        print("Add the complete test harness and fixtures before pushing.")
        return 1
    print(f"CI input check passed: {len(required_inputs(ROOT))} files.")
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
