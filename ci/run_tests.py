#!/usr/bin/env python3
"""Find and run every unit/CLI test root in this repo (AC-C1). CI calls this; so can you.

  python3 ci/run_tests.py list                 the roots, one per line (kind:path)
  python3 ci/run_tests.py check                fail if a test file exists that no root runs
  python3 ci/run_tests.py run --kind pytest    run one kind (pytest, php, node, script, vitest, php-lint)
  python3 ci/run_tests.py run --all            run every root; exit 1 if any fails, or if there are no roots

Roots are found by convention, so a new test file runs without a workflow edit:
  pytest   a directory holding test_*.py           -> python3 -m pytest -q <dir>
  node     a directory holding *.test.{mjs,cjs,js} or test_*.cjs (no vitest config above it) -> node --test <files>
  vitest   a vitest.config.* file                  -> npm ci (in its package), then the package script that runs
                                                     vitest with that config, else npx vitest run --config <file>
  php      a tests/unit.php file                   -> php <file>
  script   a tests/verify_*.py file                -> python3 <file>
  php-lint every .php file outside vendor/         -> php -l
Each runner's exit code is the result; nothing here turns a failure into a pass.

Left out on purpose (see EXCLUDED): vendor/ is the factory's code, tested by the factory's CI at the pinned commit;
some of its tests import factory modules that are not vendored (raised as a factory request).
"""
from __future__ import annotations

import argparse
import dataclasses
import fnmatch
import json
import os
import pathlib
import re
import shutil
import subprocess
import sys

KINDS = ["pytest", "node", "vitest", "php", "script", "php-lint"]
SKIP_DIRS = {".git", "node_modules", "__pycache__", ".venv", "dist", ".pytest_cache", ".claude"}
EXCLUDED = {
    "vendor/": "factory code, pinned by VENDOR.lock; its tests run in the factory's CI (some import unvendored modules)",
}
# A file that looks like a test. Each must be run by some root, or `check` fails.
TEST_FILE = re.compile(r"^(test_.+\.(py|cjs|mjs|js|ts)|.+\.(test|spec)\.(mjs|cjs|js|ts|tsx)|unit\.php|verify_.+\.py)$")
NODE_TEST = re.compile(r"^(.+\.test\.(mjs|cjs|js)|test_.+\.(cjs|mjs|js))$")
VITEST_CONFIG = re.compile(r"^vitest\.config\.(ts|mts|js|mjs|cjs)$")


@dataclasses.dataclass(frozen=True)
class Root:
    kind: str
    path: str                 # repo-relative directory or file
    files: tuple = ()         # repo-relative test files this root runs

    @property
    def id(self) -> str:
        return f"{self.kind}:{self.path}"


def _files(repo: pathlib.Path):
    for dirpath, dirnames, filenames in os.walk(repo):
        rel_dir = pathlib.Path(dirpath).relative_to(repo).as_posix()
        rel_dir = "" if rel_dir == "." else rel_dir + "/"
        dirnames[:] = sorted(d for d in dirnames
                             if d not in SKIP_DIRS and not any((rel_dir + d + "/").startswith(e) for e in EXCLUDED))
        for f in sorted(filenames):
            yield rel_dir + f


def _vitest_scope(config: str) -> str:
    return str(pathlib.PurePosixPath(config).parent)


def _in(path: str, scope: str) -> bool:
    return scope in ("", ".") or path.startswith(scope + "/")


def discover(repo: pathlib.Path) -> list[Root]:
    repo = pathlib.Path(repo)
    files = list(_files(repo))
    vitest = [f for f in files if VITEST_CONFIG.match(pathlib.PurePosixPath(f).name)]
    scopes = [_vitest_scope(c) for c in vitest]
    roots: list[Root] = []
    by_dir: dict[tuple[str, str], list[str]] = {}
    for f in files:
        p = pathlib.PurePosixPath(f)
        name, parent = p.name, str(p.parent)
        if re.match(r"^test_.+\.py$", name):
            by_dir.setdefault(("pytest", parent), []).append(f)
        elif NODE_TEST.match(name) and not any(_in(f, s) for s in scopes):
            by_dir.setdefault(("node", parent), []).append(f)
        elif name == "unit.php" and p.parent.name == "tests":
            roots.append(Root("php", f, (f,)))
        elif re.match(r"^verify_.+\.py$", name) and p.parent.name == "tests":
            roots.append(Root("script", f, (f,)))
    for (kind, d), fs in by_dir.items():
        roots.append(Root(kind, d, tuple(fs)))
    for c, s in zip(vitest, scopes):
        claimed = tuple(f for f in files if _in(f, s) and re.search(r"\.(test|spec)\.(ts|tsx|mjs|js|cjs)$", f))
        roots.append(Root("vitest", c, claimed))
    php = tuple(f for f in files if f.endswith(".php"))
    if php:
        roots.append(Root("php-lint", ".", php))
    return sorted(roots, key=lambda r: (KINDS.index(r.kind), r.path))


def uncovered(repo: pathlib.Path) -> list[str]:
    repo = pathlib.Path(repo)
    run = {f for r in discover(repo) if r.kind != "php-lint" for f in r.files}
    return [f for f in _files(repo) if TEST_FILE.match(pathlib.PurePosixPath(f).name) and f not in run]


def _package_dir(repo: pathlib.Path, config: str) -> pathlib.Path:
    d = (repo / config).parent
    while d != repo and not (d / "package.json").exists():
        d = d.parent
    return d


def command(repo: pathlib.Path, root: Root) -> tuple[list[list[str]], pathlib.Path]:
    """The commands for a root and the directory they run in."""
    py = sys.executable
    if root.kind == "pytest":
        return [[py, "-m", "pytest", "-q", "-p", "no:cacheprovider", "--import-mode=importlib", root.path]], repo
    if root.kind == "node":
        return [["node", "--test", *root.files]], repo
    if root.kind == "php":
        return [["php", root.path]], repo
    if root.kind == "script":
        return [[py, root.path]], repo
    if root.kind == "php-lint":
        return [["php", "-l", f] for f in root.files], repo
    if root.kind == "vitest":
        pkg = _package_dir(repo, root.path)
        install = ["npm", "ci"] if (pkg / "package-lock.json").exists() else ["npm", "install", "--no-audit", "--no-fund"]
        config = os.path.relpath(repo / root.path, pkg)
        scripts = json.loads((pkg / "package.json").read_text()).get("scripts", {}) if (pkg / "package.json").exists() else {}
        own = [name for name, cmd in scripts.items() if "vitest" in cmd and config in cmd]
        # The package's own script for this config may prepare first (PR 8's "evals" runs copy-ask); else vitest itself.
        run = ["npm", "run", own[0]] if own else ["npx", "--no-install", "vitest", "run", "--config", config]
        return [install, run], pkg
    raise ValueError(root.kind)


def run(repo: pathlib.Path, roots: list[Root]) -> int:
    failed = []
    for root in roots:
        cmds, cwd = command(repo, root)
        print(f"::group::{root.id}" if os.environ.get("GITHUB_ACTIONS") else f"== {root.id}", flush=True)
        ok = True
        for cmd in cmds:
            if not shutil.which(cmd[0]) and not os.path.exists(cmd[0]):
                print(f"{cmd[0]} is not installed: {root.id} cannot run", flush=True)
                ok = False
                break
            quiet = root.kind == "php-lint"
            r = subprocess.run(cmd, cwd=cwd, stdout=subprocess.PIPE if quiet else None, stderr=subprocess.STDOUT if quiet else None, text=True)
            if r.returncode != 0:
                if quiet:
                    print(r.stdout, flush=True)
                ok = False
                if root.kind != "php-lint":
                    break
        if os.environ.get("GITHUB_ACTIONS"):
            print("::endgroup::", flush=True)
        print(f"{'PASS' if ok else 'FAIL'} {root.id}", flush=True)
        if not ok:
            failed.append(root.id)
    print(f"{len(roots) - len(failed)} of {len(roots)} roots passed" + (f"; failed: {', '.join(failed)}" if failed else ""))
    return 1 if failed else 0


def main(argv=None) -> int:
    ap = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    ap.add_argument("--repo", default=str(pathlib.Path(__file__).resolve().parents[1]))
    sub = ap.add_subparsers(dest="cmd", required=True)
    sub.add_parser("list")
    sub.add_parser("check")
    r = sub.add_parser("run")
    g = r.add_mutually_exclusive_group(required=True)
    g.add_argument("--kind", choices=KINDS)
    g.add_argument("--all", action="store_true")
    r.add_argument("--only", help="glob over root ids, e.g. 'pytest:ci/*'")
    a = ap.parse_args(argv)
    repo = pathlib.Path(a.repo).resolve()
    roots = discover(repo)
    if a.cmd == "list":
        for root in roots:
            print(f"{root.id}  ({len(root.files)} files)")
        return 0
    if a.cmd == "check":
        missing = uncovered(repo)
        for f in missing:
            print(f"NOT RUN BY CI: {f} (no runner picks it up: add a vitest config, or name it as in ci/run_tests.py)")
        print(f"{len(roots)} roots; " + ("every test file is run" if not missing else f"{len(missing)} test files not run"))
        return 1 if missing else 0
    chosen = roots if a.all else [x for x in roots if x.kind == a.kind]
    if a.only:
        chosen = [x for x in chosen if fnmatch.fnmatch(x.id, a.only)]
    if not chosen:
        if a.all:
            print("no test roots found: a repo with no tests does not pass")
            return 1
        print(f"no {a.kind} roots in this repo")
        return 0
    return run(repo, chosen)


if __name__ == "__main__":
    sys.exit(main())
