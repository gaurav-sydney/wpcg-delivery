"""DP-022 W2: a business's environment bindings (delivery/<business>/environment/SYSTEMS.yaml) load through
SiteEnvironmentBindings, hold secret references only, and hold every setting their environment needs."""
import copy
import subprocess
import sys
from pathlib import Path

import pytest
import yaml
from pydantic import ValidationError

BUNDLE = Path(__file__).resolve().parents[1]
ROOT = BUNDLE.parents[2]
FIXTURES = BUNDLE / "tests/fixtures"
TOOL = BUNDLE / "tools/site_factory.py"
sys.path.insert(0, str(BUNDLE / "contracts"))
from site_factory_contracts import (BINDING_SETTINGS, SiteEnvironmentBindings, SiteFactory,  # noqa: E402
                                    binding_problems)

from model.core import EnvironmentBinding  # noqa: E402


def manifest() -> SiteFactory:
    return SiteFactory.model_validate(yaml.safe_load((BUNDLE / "design/site-factory.yaml").read_text()))


def fixture(name: str = "environment-binding.yaml") -> dict:
    return yaml.safe_load((FIXTURES / name).read_text())


def run(*args: object) -> subprocess.CompletedProcess:
    return subprocess.run([sys.executable, str(TOOL), *map(str, args)], cwd=ROOT, capture_output=True, text=True)


def test_the_fixture_binding_is_the_canonical_environment_binding_and_valid():
    doc = SiteEnvironmentBindings.model_validate(fixture())
    assert isinstance(doc.bindings[0], EnvironmentBinding)
    assert binding_problems(manifest(), doc, phase="stage") == []
    result = run("validate-binding", FIXTURES / "environment-binding.yaml", "--phase", "stage")
    assert result.returncode == 0, result.stdout + result.stderr
    assert "ENVIRONMENT_BINDING_VALID" in result.stdout


def test_the_template_loads_and_holds_every_setting_its_environments_need():
    doc = SiteEnvironmentBindings.model_validate(yaml.safe_load((BUNDLE / "design/SYSTEMS.template.yaml").read_text()))
    assert {b.environment_id for b in doc.bindings} == {"staging", "production"}
    assert binding_problems(manifest(), doc, phase="promote") == []


def test_the_manifest_names_the_binding_each_executor_phase_reads():
    m = manifest()
    assert {p.id: p.environment for p in m.phases if p.environment} == {
        "stage": "staging", "visual": "staging", "promote": "production"}
    for env in ("staging", "production"):
        assert {"site_url", "executor", "deploy_channel", "backup_path"} <= set(m.environments[env].binding)
    assert set(m.environments["production"].binding) <= set(BINDING_SETTINGS)


@pytest.mark.parametrize("key, value", [
    ("application_password", "abcd efgh ijkl mnop"),       # a secret by its name
    ("site_url", "https://admin:hunter2@staging.example.invalid"),   # a secret inside a locator
    ("deploy_channel", "Bearer abc.def.ghi"),
])
def test_a_secret_value_is_refused_and_never_repeated(key, value):
    data = fixture()
    data["bindings"][0]["settings"][key] = value
    with pytest.raises(ValidationError) as exc:
        SiteEnvironmentBindings.model_validate(data)
    assert "secret reference" in str(exc.value)
    assert value not in str(exc.value)


def test_the_cli_refuses_the_secret_fixture_without_printing_the_value():
    result = run("validate-binding", FIXTURES / "binding-with-secret-value.yaml")
    assert result.returncode != 0
    assert "secret reference" in result.stdout
    assert "abcd efgh" not in result.stdout + result.stderr


def test_a_binding_lacking_a_setting_its_environment_needs_is_refused_by_name():
    data = fixture()
    del data["bindings"][0]["settings"]["backup_path"]
    problems = binding_problems(manifest(), SiteEnvironmentBindings.model_validate(data))
    assert problems == ["binding staging: lacks ['backup_path'], which its environment needs"]


def test_a_phase_whose_environment_has_no_binding_is_refused():
    problems = binding_problems(manifest(), SiteEnvironmentBindings.model_validate(fixture()), phase="promote")
    assert problems == ["phase promote needs the production environment binding; there is none"]


@pytest.mark.parametrize("change, message", [
    (lambda d: d["bindings"][0]["settings"].update(colour="blue"), "unknown settings"),
    (lambda d: d["bindings"][0].update(kind="delivery-environment"), "kind is wordpress-site"),
    (lambda d: d["bindings"][0].update(environment_id="qa", access_requirement=None, credential_refs=[]),
     "local, staging or production"),
    (lambda d: d["bindings"].append(copy.deepcopy(d["bindings"][0])), "unique"),
    (lambda d: d["bindings"][0].update(access_requirement="required", credential_refs=[]), "credential reference"),
])
def test_a_malformed_binding_is_refused(change, message):
    data = fixture()
    change(data)
    with pytest.raises(ValidationError) as exc:
        SiteEnvironmentBindings.model_validate(data)
    assert message in str(exc.value)


def test_a_binding_for_another_factory_is_a_problem():
    data = fixture()
    data["factory"] = "another-factory"
    problems = binding_problems(manifest(), SiteEnvironmentBindings.model_validate(data))
    assert problems == ["bindings are for factory another-factory, the manifest is wordpress-site-factory"]
