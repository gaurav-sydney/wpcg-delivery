"""DP-022 acceptance: the WordPress site factory lifecycle. Written before the build (docs/decisions/proposals/README.md).

Each test is strict xfail until its story lands. The story removes the marker; it never weakens the assertion.
The tools these tests call do not exist yet: their names and outputs here are the contract the stories build to.
"""
import json
import re
import subprocess
import sys
from pathlib import Path

import pytest

ROOT = Path(__file__).resolve().parents[4]
BUNDLE = ROOT / "capabilities/experience/wordpress-site-factory"
FIXTURES = BUNDLE / "tests/fixtures"
WPSC_EVIDENCE = ROOT / "delivery/wpsc/capabilities/client-delivery/website-redesign/evidence"


def run(*args: object) -> subprocess.CompletedProcess:
    return subprocess.run([sys.executable, *map(str, args)], cwd=ROOT, capture_output=True, text=True)


def test_TYPED_the_manifest_every_pack_and_the_pipeline_load_through_models():
    result = run(BUNDLE / "tools/site_factory.py", "validate")
    assert result.returncode == 0, result.stdout + result.stderr
    assert "SITE_FACTORY_VALID" in result.stdout


def test_TYPED_a_pipeline_stage_naming_an_undeclared_phase_is_refused():
    result = run(BUNDLE / "tools/site_factory.py", "validate", "--pipeline", FIXTURES / "pipeline-unknown-phase.yaml")
    assert result.returncode != 0
    assert "unknown phase" in (result.stdout + result.stderr)


def test_TYPED_an_environment_binding_holding_a_secret_value_is_refused():
    result = run(BUNDLE / "tools/site_factory.py", "validate-binding", FIXTURES / "binding-with-secret-value.yaml")
    assert result.returncode != 0
    assert "secret reference" in (result.stdout + result.stderr)


@pytest.mark.xfail(strict=True, reason="DP-022 W4")
def test_HONEST_repository_phases_are_DONE_and_a_phase_without_its_binding_is_REFUSED_by_name(tmp_path):
    receipt = tmp_path / "lifecycle.json"
    result = run(BUNDLE / "tools/lifecycle.py", "run", "--package", FIXTURES / "client-package",
                 "--to", "stage", "--executor", "twin", "--receipt", receipt)
    assert result.returncode != 0, "a lifecycle that stops on a REFUSED phase does not exit 0"
    phases = {p["phase"]: p for p in json.loads(receipt.read_text())["phases"]}
    assert phases["build"]["status"] == "DONE"
    assert phases["stage"]["status"] == "REFUSED"
    assert "environment binding" in phases["stage"]["reason"]
    assert "promote" not in phases, "nothing runs after the first REFUSED phase"


def test_BUILD_wpsc_reproduces_on_the_local_environment_with_zero_FAIL_and_a_package_fingerprint():
    receipt = json.loads((WPSC_EVIDENCE / "lifecycle-local.json").read_text())
    assert receipt["environment"] == "local"
    assert receipt["counts"]["FAIL"] == 0
    assert re.fullmatch(r"[0-9a-f]{64}", receipt["package_sha256"])


@pytest.mark.xfail(strict=True, reason="DP-022 W8")
def test_REPEAT_a_second_business_runs_on_the_same_kit_module_versions():
    first = json.loads((WPSC_EVIDENCE / "lifecycle-local.json").read_text())
    second = json.loads((BUNDLE / "evidence/second-business-lifecycle-local.json").read_text())
    assert second["business"] != first["business"]
    assert second["counts"]["FAIL"] == 0
    assert second["kit_modules"] == first["kit_modules"]
