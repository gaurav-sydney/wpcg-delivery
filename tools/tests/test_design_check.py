"""Must-fail examples for the design gate (AC-Y5 keeps them failing): each breaks one rule on a copy of the design."""
import shutil
from pathlib import Path

import pytest
import yaml

import sys
sys.path.insert(0, str(Path(__file__).resolve().parents[1]))
import design_check as dc  # noqa: E402

ROOT = Path(__file__).resolve().parents[2]


@pytest.fixture()
def design(tmp_path):
    d = tmp_path / "design"
    shutil.copytree(ROOT / "design/community-ops", d)
    return d


def run(design):
    findings, _ = dc.check(design, ROOT / "specs/community-ops/L1.md", ROOT / "tests/acceptance/community-ops/features")
    return findings


def edit(path, fn):
    data = yaml.safe_load(path.read_text())
    fn(data)
    path.write_text(yaml.safe_dump(data, sort_keys=False))


def test_the_real_design_passes(design):
    assert run(design) == []


def test_a_step_naming_an_unknown_tool_fails(design):  # AC-Y1
    edit(design / "journeys/pnc-publish-news.flow.yaml", lambda d: d["states"]["compose"]["step"].update(tool="pnc/publish-now"))
    assert any("AC-Y1" in f and "pnc/publish-now" in f for f in run(design))


def test_a_pnc_journey_using_a_wpcg_tool_fails(design):  # AC-Y1, tenancy
    edit(design / "journeys/pnc-publish-news.flow.yaml", lambda d: d["states"]["compose"]["step"].update(tool="wpcg/save-post"))
    assert any("another tenant's" in f for f in run(design))


def test_an_unused_tool_fails(design):  # AC-Y2
    edit(design / "contract.yaml", lambda d: d["tools"].append({"server": "pnc", "name": "list-deals", "context": "content", "kind": "list", "item": "deal", "access": ["pnc_admin"]}))
    f = run(design)
    assert any("pnc/list-deals is used by no journey step" in x for x in f)


def test_a_pnc_write_on_deals_fails(design):  # AC-P1 by design
    edit(design / "contract.yaml", lambda d: d["tools"].append({"server": "pnc", "name": "save-deal", "context": "directory", "kind": "save", "item": "deal", "access": ["pnc_admin"]}))
    assert any("AC-P1" in f for f in run(design))


def test_a_role_on_the_wrong_server_fails(design):  # AC-T2 by design
    def leak(d):
        d["tools"][0]["access"].append("wpcg_admin")
    edit(design / "contract.yaml", leak)
    assert any("tenant leak" in f for f in run(design))


def test_mock_data_with_an_unknown_field_fails(design):  # AC-Y3
    p = design / "mock/data.json"
    p.write_text(p.read_text().replace('"excerpt": "Raffle winners."', '"excerpt": "Raffle winners.", "colour": "red"'))
    assert any("AC-Y3" in f and "colour" in f for f in run(design))


def test_a_leaf_with_another_tenants_alert_fails(design):  # AC-Y6, AC-N2
    edit(design / "journeys/pnc-publish-news.flow.yaml", lambda d: d["states"]["published"]["leaf"].update(alert="deal_new"))
    assert any("AC-Y6" in f and "deal_new" in f for f in run(design))
