"""DP-022 W3B, first slice: the typed SiteRequest and its admission (no Hostinger call).

A sandbox site request loads through SiteRequest, and `site_request_problems` refuses a request that is missing,
unapproved, of the wrong kind, for another account or order, or (remove) for a site the factory did not create.
The `factory sandbox` command itself waits on a pinned capture of the Hostinger CLI (P#25)."""
import subprocess
import sys
from pathlib import Path

import pytest
import yaml
from pydantic import ValidationError

BUNDLE = Path(__file__).resolve().parents[1]
ROOT = BUNDLE.parents[2]
TOOL = BUNDLE / "tools/site_factory.py"
ENV = ROOT / "delivery/fractedge/environment"
FE31 = ENV / "site-requests/FE-31.yaml"
sys.path.insert(0, str(BUNDLE / "contracts"))
from site_factory_contracts import SiteEnvironmentBindings, SiteRequest, site_request_problems  # noqa: E402


def binding():
    return SiteEnvironmentBindings.model_validate(yaml.safe_load((ENV / "SYSTEMS.yaml").read_text())).binding("local")


def fe31() -> dict:
    return yaml.safe_load(FE31.read_text())


def run(*args: object) -> subprocess.CompletedProcess:
    return subprocess.run([sys.executable, str(TOOL), *map(str, args)], cwd=ROOT, capture_output=True, text=True)


def write(tmp_path: Path, name: str, data: dict) -> Path:
    path = tmp_path / f"{name}.yaml"
    path.write_text(yaml.safe_dump(data))
    return path


def remove_request(domain: str) -> dict:
    data = {k: v for k, v in fe31().items() if k != "result"}
    return data | {"id": "FE-99", "kind": "remove", "domain": domain}


def test_fe31_loads_and_is_admitted_as_a_create_request():
    assert site_request_problems(SiteRequest.model_validate(fe31()), "create", binding()) == []
    result = run("validate-site-request", FE31, "--kind", "create", "--binding", ENV / "SYSTEMS.yaml")
    assert result.returncode == 0, result.stdout + result.stderr
    assert "SITE_REQUEST_ADMITTED" in result.stdout


def test_a_missing_request_is_refused(tmp_path):
    result = run("validate-site-request", tmp_path / "FE-0.yaml", "--kind", "create", "--binding", ENV / "SYSTEMS.yaml")
    assert result.returncode == 1
    assert "missing" in result.stdout and "SITE_REQUEST_REFUSED" in result.stdout


@pytest.mark.parametrize("field", ["approved_by", "approved_at", "approval_quote"])
def test_an_unapproved_request_loads_as_a_draft_and_is_refused(field):
    data = fe31()
    data.pop(field)
    problems = site_request_problems(SiteRequest.model_validate(data), "create", binding())
    assert any("not approved" in p for p in problems)


def test_another_account_or_order_is_refused():
    other_account = SiteRequest.model_validate(fe31() | {"account": "u1"})
    other_order = SiteRequest.model_validate(fe31() | {"order_id": 1})
    assert any("not the agent account" in p for p in site_request_problems(other_account, "create", binding()))
    assert any("not the agent account's order" in p for p in site_request_problems(other_order, "create", binding()))


def test_a_request_of_the_other_kind_is_refused():
    assert any("not remove" in p for p in site_request_problems(SiteRequest.model_validate(fe31()), "remove", binding()))


def test_no_binding_or_no_order_in_it_is_refused():
    request = SiteRequest.model_validate(fe31())
    assert any("no sandbox binding" in p for p in site_request_problems(request, "create", None))
    unordered = binding().model_copy(update={"settings": {k: v for k, v in binding().settings.items()
                                                          if k != "hosting_order"}})
    assert any("lacks hosting_account or hosting_order" in p for p in site_request_problems(request, "create", unordered))


def test_remove_names_its_site_and_only_a_site_the_factory_created(tmp_path):
    data = remove_request("x.hostingersite.com")
    data.pop("domain")
    with pytest.raises(ValidationError, match="names the site it removes"):
        SiteRequest.model_validate(data)
    write(tmp_path, "FE-31", fe31())
    created = fe31()["result"]["domain"]
    ok = run("validate-site-request", write(tmp_path, "FE-99", remove_request(created)), "--kind", "remove",
             "--binding", ENV / "SYSTEMS.yaml")
    assert ok.returncode == 0, ok.stdout
    unknown = run("validate-site-request", write(tmp_path, "FE-98", remove_request("someone-else.hostingersite.com")),
                  "--kind", "remove", "--binding", ENV / "SYSTEMS.yaml")
    assert unknown.returncode == 1 and "not a site the factory created" in unknown.stdout


def test_a_result_never_holds_a_password():
    data = fe31()
    data["result"]["admin_password"] = "hunter2-real-password"
    with pytest.raises(ValidationError, match="never holds a password") as err:
        SiteRequest.model_validate(data)
    assert "hunter2" not in str(err.value)
