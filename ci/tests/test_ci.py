"""AC-C1: CI on PRs runs every unit/CLI test root in the repo and fails when any test fails.

The runner (ci/run_tests.py) finds test roots by convention, so a new test file is run without editing the workflow,
and a test file no runner would pick up (for example vitest evals with no vitest config) fails the check.
"""
import json
import pathlib
import subprocess
import sys

import pytest
import yaml

REPO = pathlib.Path(__file__).resolve().parents[2]
sys.path.insert(0, str(REPO / "ci"))

import run_tests  # noqa: E402


def workflow(name: str) -> pathlib.Path:
    """The workflow file: deploy/ci/<name> while it waits to be moved into .github/workflows (the delivery token
    cannot push workflow files), else .github/workflows/<name>."""
    pending = REPO / "deploy/ci" / name
    return pending if pending.exists() else REPO / ".github/workflows" / name


def _write(root: pathlib.Path, rel: str, text: str = "") -> pathlib.Path:
    p = root / rel
    p.parent.mkdir(parents=True, exist_ok=True)
    p.write_text(text)
    return p


def test_ac_c1_every_test_file_in_the_repo_is_run_by_ci():
    assert run_tests.uncovered(REPO) == []


def test_ac_c1_known_roots_are_found():
    ids = {r.id for r in run_tests.discover(REPO)}
    for expected in [
        "pytest:capabilities/engagement/pnc-donation/tests",
        "pytest:capabilities/events/vendor-participation/tests",
        "php:capabilities/engagement/pnc-donation/tests/unit.php",
        "node:capabilities/agentic-web/community-assistant/plugin/fx-agentic-wpcg/assistant/tests",
        "node:shared/agent-widget/tests",
        "node:capabilities/events/vendor-participation/tests",
        "script:capabilities/content/social-publishing/tests/verify_workflow.py",
        "pytest:ci/tests",
        "pytest:deploy/tests",
    ]:
        assert expected in ids, f"{expected} not discovered; found {sorted(ids)}"


def test_ac_c1_vendor_is_left_to_the_factory():
    assert not [r for r in run_tests.discover(REPO) if r.path.startswith("vendor/")]


def test_ac_c1_vitest_evals_are_a_root(tmp_path):
    _write(tmp_path, "app/package.json", json.dumps({"name": "x", "scripts": {"evals": "vitest run --config evals/vitest.config.ts"}}))
    _write(tmp_path, "app/evals/vitest.config.ts", "export default {}\n")
    _write(tmp_path, "app/evals/items.test.ts", "")
    roots = run_tests.discover(tmp_path)
    assert [r.id for r in roots] == ["vitest:app/evals/vitest.config.ts"]
    assert run_tests.uncovered(tmp_path) == []
    cmds, cwd = run_tests.command(tmp_path, roots[0])
    assert cwd == tmp_path / "app" and cmds[-1] == ["npm", "run", "evals"]   # the package's own script (it may prepare)


def test_ac_c1_a_test_file_no_runner_picks_up_fails_the_check(tmp_path):
    _write(tmp_path, "app/evals/items.test.ts", "")   # vitest test, but no vitest config: nothing would run it
    assert run_tests.uncovered(tmp_path) == ["app/evals/items.test.ts"]
    r = subprocess.run([sys.executable, str(REPO / "ci/run_tests.py"), "--repo", str(tmp_path), "check"])
    assert r.returncode == 1


@pytest.mark.parametrize("rel,text", [
    ("x/tests/test_bad.py", "def test_bad():\n    assert 1 == 2\n"),
    ("x/tests/bad.test.mjs", "import test from 'node:test';import assert from 'node:assert';test('bad',()=>assert.equal(1,2));\n"),
    ("x/tests/verify_bad.py", "raise SystemExit(1)\n"),
])
def test_ac_c1_a_failing_test_fails_the_run(tmp_path, rel, text):
    _write(tmp_path, rel, text)
    r = subprocess.run([sys.executable, str(REPO / "ci/run_tests.py"), "--repo", str(tmp_path), "run", "--all"],
                       capture_output=True, text=True)
    assert r.returncode != 0, r.stdout + r.stderr


def test_ac_c1_a_passing_tree_passes(tmp_path):
    _write(tmp_path, "x/tests/test_ok.py", "def test_ok():\n    assert True\n")
    r = subprocess.run([sys.executable, str(REPO / "ci/run_tests.py"), "--repo", str(tmp_path), "run", "--all"],
                       capture_output=True, text=True)
    assert r.returncode == 0, r.stdout + r.stderr


def test_ac_c1_no_test_root_means_failure_not_a_silent_pass(tmp_path):
    r = subprocess.run([sys.executable, str(REPO / "ci/run_tests.py"), "--repo", str(tmp_path), "run", "--kind", "php"],
                       capture_output=True, text=True)
    assert r.returncode == 0 and "no php roots" in r.stdout   # an empty kind is reported, and is not an error
    r = subprocess.run([sys.executable, str(REPO / "ci/run_tests.py"), "--repo", str(tmp_path), "run", "--all"],
                       capture_output=True, text=True)
    assert r.returncode == 1, "a repo with no tests at all must not pass"


def _ci():
    return yaml.safe_load(workflow("ci.yml").read_text())


def test_ac_c1_ci_runs_on_every_pr_and_every_kind():
    wf = _ci()
    on = wf.get("on", wf.get(True))
    assert "pull_request" in on, "CI must run on every PR"
    assert "paths" not in (on["pull_request"] or {}), "CI must run on every PR, not only some paths"
    text = workflow("ci.yml").read_text()
    for kind in run_tests.KINDS:
        assert f"--kind {kind}" in text, f"ci.yml never runs the {kind} roots"
    assert "run_tests.py check" in text


def test_ac_c1_no_ci_step_can_swallow_a_failure():
    text = workflow("ci.yml").read_text()
    for bad in ["|| true", "continue-on-error", "|| exit 0", "--passWithNoTests", "pytest.skip"]:
        assert bad not in text, f"ci.yml contains {bad!r}"
    for job in _ci()["jobs"].values():
        for step in job.get("steps", []):
            assert "if" not in step or "always()" not in str(step["if"]) or "summary" in step.get("name", "").lower()


def test_ac_c1_cheapest_tier_first():
    jobs = _ci()["jobs"]
    assert "contract" in jobs and "unit" in jobs
    assert jobs["unit"].get("needs") in ("contract", ["contract"])
    assert "browser" not in jobs or jobs["browser"].get("needs")
