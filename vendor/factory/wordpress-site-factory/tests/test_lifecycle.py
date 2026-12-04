"""DP-022 W4: lifecycle.py run --to <phase> walks the manifest's phases through one Phase port.

Runs on the bundle's fixture package with the twin executor, so no network. W6 and W8 add their cases here.
"""
from __future__ import annotations

import json
import sys
from pathlib import Path

import pytest
import yaml

BUNDLE = Path(__file__).resolve().parents[1]
sys.path.insert(0, str(BUNDLE / "tools"))
import lifecycle  # noqa: E402
import phases  # noqa: E402

FIXTURE_PACKAGE = BUNDLE / "tests/fixtures/example-site/client"
FIXTURE_BINDINGS = BUNDLE / "tests/fixtures/environment-binding.yaml"


def walk(tmp_path, to, *extra, bindings=FIXTURE_BINDINGS, package=FIXTURE_PACKAGE):
    code = lifecycle.main(["run", "--business", "example-site", "--to", to, "--package", str(package),
                           "--bindings", str(bindings), "--receipts", str(tmp_path / "receipts"), *extra])
    receipts = sorted((tmp_path / "receipts").glob("*-lifecycle-example-site-to-*.json"))
    return code, json.loads(receipts[-1].read_text())


def test_phases_follow_the_manifest_order():
    assert [h.id for h in phases.phase_handlers()] == [p["id"] for p in phases.manifest_phases()]


def test_to_build_on_the_twin(tmp_path):
    code, r = walk(tmp_path, "build", "--executor", "twin")
    assert code == 0 and r["status"] == "DONE"
    assert [p["phase"] for p in r["phases"]] == ["preflight", "intake", "build"]
    assert all(p["status"] == "DONE" and p["stage"] == p["phase"].upper() for p in r["phases"])
    assert any("twin self-test" in e for e in r["phases"][2]["evidence"])


def test_to_stage_reaches_staging_through_the_twin(tmp_path):
    code, r = walk(tmp_path, "stage", "--executor", "twin")
    assert code == 0 and r["phases"][-1]["phase"] == "stage"
    assert r["phases"][-1]["artefact_ref"] == "staging via twin"


def test_an_unbound_executor_is_refused_by_name(tmp_path):
    ctx = phases.Context(business="example-site", bindings_file=FIXTURE_BINDINGS, executors={},
                         force_executor=None)
    lifecycle.PACKAGES["example-site"] = FIXTURE_PACKAGE
    ctx.compiled = True
    result = phases.Deploy("stage", "staging").run(ctx)
    assert result.status == "REFUSED" and "'philip'" in result.reason


def test_a_missing_binding_is_refused_by_name(tmp_path):
    empty = tmp_path / "SYSTEMS.yaml"
    empty.write_text(yaml.safe_dump({"bindings": []}))
    code, r = walk(tmp_path, "promote", "--executor", "twin", bindings=empty)
    assert code == 2 and r["status"] == "REFUSED"
    last = r["phases"][-1]
    assert last["phase"] == "stage" and "no staging binding" in last["reason"]


def test_visual_has_no_qa_executor_yet(tmp_path):
    code, r = walk(tmp_path, "promote", "--executor", "twin")
    assert code == 2 and r["phases"][-1]["phase"] == "visual"
    assert "no QA executor" in r["phases"][-1]["reason"]


def test_an_invalid_package_is_refused_at_intake(tmp_path):
    code, r = walk(tmp_path, "build", "--executor", "twin", package=tmp_path / "nowhere")
    assert code == 2 and r["phases"][-1]["phase"] == "intake"
    assert r["phases"][-1]["status"] == "REFUSED"


def test_an_unknown_phase_stops(tmp_path, capsys):
    assert lifecycle.main(["run", "--business", "example-site", "--to", "launch", "--executor", "twin",
                           "--receipts", str(tmp_path)]) == 1
    assert "unknown phase" in json.loads(capsys.readouterr().out)["reason"]


# ---- DP-022 W6: WPSC reproduced on the local environment
WPSC_EVIDENCE = lifecycle.REPO / "delivery/wpsc/capabilities/client-delivery/website-redesign/evidence"


def test_wpsc_reproduces():
    """The filed evidence of a real run on the sandbox (lifecycle.py run --business wpsc --to build --evidence ...)."""
    ev = json.loads((WPSC_EVIDENCE / "lifecycle-local.json").read_text())
    assert ev["story"] == "DP-022 W6" and ev["business"] == "wpsc" and ev["environment"] == "local"
    assert ev["status"] == "DONE" and ev["verdict"] == "PASS"
    assert ev["counts"]["FAIL"] == 0 and ev["counts"]["PASS"] > 0
    assert len(ev["package_sha256"]) == 64
    # DP-022 W7: the evidence names the module versions the repository installs today, so a changed kit or pack
    # module is not "reproduced" until WPSC has run again on it (W6 named the three worked-example modules).
    sys.path.insert(0, str(BUNDLE / "pipeline/local"))
    from local_environment import kit_modules
    assert ev["kit_modules"] == kit_modules("wpsc"), "a kit or pack module changed since WPSC last reproduced; rerun it"
    for receipt in (ev["lifecycle_receipt"], ev["local_receipt"]):
        assert (lifecycle.REPO / receipt).is_file(), f"{receipt} is filed"
    local = json.loads((lifecycle.REPO / ev["local_receipt"]).read_text())
    assert local["verdict"] == "PASS" and local["package_sha256"] == ev["package_sha256"]
    assert "PASS reset (after)" in local["lines"], "the sandbox is reset after the run"


def test_compile_builds_the_brand_into_the_theme_repeatably(tmp_path):
    """DP-022 W7 slice 3a: the theme zip carries the client's generated brand files, and two compiles of the same
    package give the same bytes (the 20 Nov 20:10Z and 20:14Z runs differed before the zip time was fixed)."""
    import zipfile
    sys.path.insert(0, str(BUNDLE / "pipeline/local"))
    from local_environment import package_sha256
    shas = []
    for n in (1, 2):
        lifecycle.compile_step("wpsc", tmp_path / f"out{n}")
        shas.append(package_sha256(tmp_path / f"out{n}"))
    assert shas[0] == shas[1]
    with zipfile.ZipFile(tmp_path / "out1/kit/wpsc-kadence.zip") as z:
        css = z.read("wpsc-kadence/assets/brand.css").decode()
        fonts = json.loads(z.read("wpsc-kadence/assets/brand.json"))
    assert "--fx-ink:#071D3F" in css and "Barlow+Condensed" in fonts["fonts_url"]
    with zipfile.ZipFile(tmp_path / "out1/kit/fx-desk.zip") as z:
        assert not any(n.endswith("brand.css") for n in z.namelist()), "only the theme carries the brand"


def test_evidence_is_never_written_from_a_twin_run(tmp_path):
    evidence = tmp_path / "lifecycle-local.json"
    code, r = walk(tmp_path, "build", "--executor", "twin", "--evidence", str(evidence))
    assert r["status"] == "DONE" and code != 0
    assert not evidence.exists()
