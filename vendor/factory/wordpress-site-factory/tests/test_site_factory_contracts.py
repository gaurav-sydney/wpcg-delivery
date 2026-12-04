"""DP-022 W1: the manifest, the industry packs and the deploy pipeline load through typed contracts.

The committed files validate; each rule the contracts add refuses the case it exists for; the schemas are current;
check_all runs the validator.
"""
import copy
import subprocess
import sys
from pathlib import Path

import pytest
import yaml
from pydantic import ValidationError

ROOT = Path(__file__).resolve().parents[4]
BUNDLE = ROOT / "capabilities/experience/wordpress-site-factory"
sys.path.insert(0, str(BUNDLE / "contracts"))
from site_factory_contracts import DeployPipeline, IndustryPack, SiteFactory, cross_check  # noqa: E402

MANIFEST = yaml.safe_load((BUNDLE / "design/site-factory.yaml").read_text())
PIPELINE = yaml.safe_load((BUNDLE / "design/deploy-pipeline.yaml").read_text())
PACK = yaml.safe_load((BUNDLE / "packs/sports-club/pack.yaml").read_text())


def edited(raw, edit):
    raw = copy.deepcopy(raw)
    edit(raw)
    return raw


def loaded():
    return SiteFactory.model_validate(MANIFEST), {"sports-club": IndustryPack.model_validate(PACK)}, DeployPipeline.model_validate(PIPELINE)


def test_the_committed_manifest_pack_and_pipeline_validate_and_cross_check_clean():
    manifest, packs, pipeline = loaded()
    assert manifest.phase_ids == ["preflight", "intake", "build", "stage", "visual", "promote"]
    assert cross_check(manifest, packs, pipeline, ["packs/sports-club/pack.yaml"]) == []


def test_a_pipeline_stage_naming_an_undeclared_phase_is_a_problem():
    manifest, packs, _ = loaded()
    bad = DeployPipeline.model_validate(edited(PIPELINE, lambda r: r["stages"][0].update(phase="deploy")))
    assert any("names unknown phase deploy" in p for p in cross_check(manifest, packs, bad))


def test_a_pack_on_disk_the_manifest_does_not_list_and_a_listed_pack_that_is_missing_are_problems():
    manifest, packs, pipeline = loaded()
    found = cross_check(manifest, {}, pipeline, ["packs/sports-club/pack.yaml", "packs/community/pack.yaml"])
    assert "pack sports-club: packs/sports-club/pack.yaml is missing" in found
    assert "packs/community/pack.yaml is not listed in the manifest's industry-pack layer" in found


def test_a_pack_for_another_factory_or_with_another_id_is_a_problem():
    manifest, _, pipeline = loaded()
    other = IndustryPack.model_validate(edited(PACK, lambda r: r.update(pack_id="club", factory="other-factory")))
    found = cross_check(manifest, {"sports-club": other}, pipeline)
    assert any("declares pack_id club" in p for p in found)
    assert any("is for factory other-factory" in p for p in found)


@pytest.mark.parametrize("model, raw, edit, message", [
    (SiteFactory, MANIFEST, lambda r: r["phases"].append(copy.deepcopy(r["phases"][0])), "phase ids must be unique"),
    (SiteFactory, MANIFEST, lambda r: r["phases"][0].update(owner="marketing"), "phase owner not in owners"),
    (SiteFactory, MANIFEST, lambda r: r["layers"].reverse(), "numbered 0, 1, 2"),
    (SiteFactory, MANIFEST, lambda r: r["dependencies"].update(vendored="sometimes"), "vendored"),
    (SiteFactory, MANIFEST, lambda r: r["environments"].update(dev={"purpose": "x", "needs": ["y"]}), "environments"),
    (SiteFactory, MANIFEST, lambda r: r["layers"][0]["modules"][0].pop("wp_slug"), "come together"),
    (SiteFactory, MANIFEST, lambda r: r.update(surprise=True), "Extra inputs"),
    (IndustryPack, PACK, lambda r: r["stack"]["plugins"][0].pop("version"), "a required plugin pins its version"),
    (IndustryPack, PACK, lambda r: r["stack"]["rejected"].append({"slug": "woocommerce", "reason": "x"}), "both pinned and rejected"),
    (IndustryPack, PACK, lambda r: r["capability_sheet"].update({"elementor": {}}), "the stack does not pin"),
    (DeployPipeline, PIPELINE, lambda r: r["stages"][2].pop("does"), "names its command or what it does"),
    (DeployPipeline, PIPELINE, lambda r: r["stages"].append(copy.deepcopy(r["stages"][0])), "stage ids must be unique"),
])
def test_each_contract_rule_refuses_the_case_it_exists_for(model, raw, edit, message):
    with pytest.raises(ValidationError, match=message):
        model.model_validate(edited(raw, edit))


def test_the_schemas_are_current():
    result = subprocess.run([sys.executable, str(BUNDLE / "contracts/generate_schemas.py"), "--check"],
                            capture_output=True, text=True)
    assert result.returncode == 0, result.stdout + result.stderr
    for name in ("SiteFactory", "Layer", "LifecyclePhase", "Guard", "EnvironmentSpec", "IndustryPack", "DeployPipeline", "PipelineStage"):
        assert (BUNDLE / f"contracts/schemas/{name}.schema.json").is_file()


def test_check_all_runs_the_validator_and_the_schema_check():
    text = (ROOT / "factory/checks/check_all.py").read_text()
    assert "wordpress-site-factory/tools/site_factory.py validate" in text
    assert "wordpress-site-factory/contracts/generate_schemas.py --check" in text
