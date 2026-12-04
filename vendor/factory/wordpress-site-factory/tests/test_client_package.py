"""Tests for the client package contract, validator, compiler, runbook and the pipeline scripts (stubbed WordPress)."""
from __future__ import annotations

import json
import shutil
import subprocess
import sys
from pathlib import Path

import pytest
import yaml

BUNDLE = Path(__file__).resolve().parents[1]
REPO = BUNDLE.parents[2]
sys.path.insert(0, str(BUNDLE / "tools"))
import client_package as tool  # noqa: E402

FIXTURE = BUNDLE / "tests" / "fixtures" / "example-site"
WPSC = REPO / "delivery" / "wpsc" / "capabilities" / "client-delivery" / "website-redesign" / "client"


@pytest.fixture()
def site(tmp_path: Path) -> Path:
    shutil.copytree(FIXTURE, tmp_path / "site")
    return tmp_path / "site" / "client"


def codes(package: tool.Package, phase: str = "promote", level: str = "ERROR") -> list[str]:
    return sorted(f.code for f in package.findings + package.readiness(tool.Phase(phase)) if f.level == level)


def test_schemas_are_current():
    result = subprocess.run([sys.executable, str(BUNDLE / "contracts" / "generate_schemas.py"), "--check"], capture_output=True, text=True)
    assert result.returncode == 0, result.stdout


def test_spec_items_match_the_layout_and_declare_a_mode():
    spec, meta_key = tool.load_spec()
    assert meta_key == "_fx_key"
    assert {"brand.tokens", "site.pages", "site.menus", "content.posts", "org.details", "org.legal", "tests.acceptance"} <= set(spec)
    assert spec["site.menus"].mode.value == "managed" and spec["content.posts"].mode.value == "seeded"


def test_complete_package_is_ready_for_promote(site: Path):
    assert codes(tool.Package(site)) == []


def test_placeholder_passes_stage_and_blocks_promote(site: Path):
    index = yaml.safe_load((site / "package.yaml").read_text())
    index["items"]["org.details"]["status"] = "placeholder"
    (site / "package.yaml").write_text(yaml.safe_dump(index))
    package = tool.Package(site)
    assert codes(package, "stage") == []
    assert codes(package, "promote") == ["PKG-READY"]


def test_missing_required_item_is_defaulted_never_blocking(site: Path):
    """FE-106 rule 2: a missing item gets its default and a warning, in every phase."""
    index = yaml.safe_load((site / "package.yaml").read_text())
    index["items"]["org.legal"]["status"] = "missing"
    (site / "package.yaml").write_text(yaml.safe_dump(index))
    package = tool.Package(site)
    assert codes(package, "stage") == [] and codes(package, "promote") == []
    assert codes(package, "promote", "WARN") == ["PKG-DEFAULT"]


@pytest.mark.parametrize(
    "path, old, new, code",
    [
        ("site/menus.yaml", "page: contact", "page: nowhere", "PKG-MENUS"),
        ("site/pages.yaml", "parent: about", "parent: nowhere", "PKG-PAGES"),
        ("site/pages.yaml", "slug: contact", "slug: about", "PKG-PAGES"),
        ("media/media.csv", "Players warming up on the field", "", "PKG-MEDIA"),
        ("media/media.csv", "files/hero.svg", "files/gone.svg", "PKG-MEDIA"),
        ("content/pages/home.md", "media:hero-home", "media:not-a-slot", "PKG-MEDIA"),
        ("content/posts/season-opens.md", 'date: "2026-02-01"', "date: soon", "PKG-POSTS"),
        ("content/records/chapter.csv", "netball,Netball", "soccer,Netball", "PKG-RECORDS"),
        ("brand/tokens.json", "#FF6800", "orange", "PKG-TOKENS"),
        ("org/details.yaml", "phone: 02 5550 0100", "phone: 02 5550 0100\napi_key: abcd1234efgh5678", "PKG-SECRET"),
        ("package.yaml", "brand.guidelines: {status: final}", "brand.guidelines: {status: final, path: ../../../outside.md}", "PKG-PATH"),
        ("package.yaml", "tests.acceptance: {status: final}", "tests.acceptance: {status: final}\n  brand.unknown: {status: final}", "PKG-INDEX"),
    ],
)
def test_each_defect_is_reported_with_its_code(site: Path, path: str, old: str, new: str, code: str):
    target = site / path
    text = target.read_text()
    assert old in text
    target.write_text(text.replace(old, new))
    package = tool.Package(site)
    level = "WARN" if code in tool.CONTENT_CODES else "ERROR"   # FE-106: content findings never stop a run
    assert code in codes(package, level=level)


def test_compile_keys_every_object_and_copies_media(site: Path, tmp_path: Path, capsys):
    assert tool.main(["compile", str(site), "--out", str(tmp_path / "out")]) == 0
    compiled = json.loads((tmp_path / "out" / "package.json").read_text())
    assert [p["key"] for p in compiled["pages"]][:2] == ["page:home", "page:news"]
    assert {r["key"]: r["post_type"] for r in compiled["records"]} == {"chapter:soccer": "fx_chapter", "chapter:netball": "fx_chapter"}
    assert compiled["placeholders"] == []
    assert (tmp_path / "out" / "media" / "files" / "hero.svg").is_file()
    first = (tmp_path / "out" / "package.json").read_text()
    tool.main(["compile", str(site), "--out", str(tmp_path / "out")])
    assert first == (tmp_path / "out" / "package.json").read_text()  # deterministic: same input, same deploy unit


def test_compile_defaults_content_and_refuses_only_a_structural_fault(site: Path, tmp_path: Path):
    (site / "site" / "menus.yaml").write_text("menus: []\n")
    assert tool.main(["compile", str(site), "--out", str(tmp_path / "out")]) == 0
    (site / "package.yaml").write_text("not: [a package\n")
    assert tool.main(["compile", str(site), "--out", str(tmp_path / "out2")]) == 1


def test_runbook_is_single_line_commands_with_pinned_versions(site: Path, capsys):
    assert tool.main(["runbook", str(site), "--deploy-dir", "/srv/fx"]) == 0
    lines = [line for line in capsys.readouterr().out.splitlines() if not line.startswith("#")]
    assert all(line.startswith("$WP ") and "&&" not in line and ";" not in line for line in lines)
    assert "$WP plugin install wp-club-manager --version=2.4.0 --activate" in lines
    assert lines.index("$WP db export /srv/fx/backup-pre-apply.sql") < lines.index("$WP eval-file /srv/fx/apply-package.php /srv/fx/package.json")


def test_brand_tokens_compile_into_the_theme_roles_and_fonts():
    """DP-022 W7 slice 3a: the client's brand reaches the kit theme as roles, and every role WPSC's staging CSS
    used is named, so the generated brand.css reproduces it value for value."""
    package = tool.Package(WPSC)
    assert set(package.brand.colors) == set(tool.COLOR_ROLES)
    assert package.brand.colors["ink"] == "#071D3F" and package.brand.colors["accent"] == "#FF6800"
    files = tool.brand_files(package.brand)
    css = files["assets/brand.css"]
    assert "--fx-ink:#071D3F" in css and "--fx-control-line:#9FB0C8" in css
    assert "--fx-font-display:'Barlow Condensed',sans-serif" in css
    # the same font request the 0.1.3 theme made, now built from the brand kit
    assert json.loads(files["assets/brand.json"])["fonts_url"] == (
        "https://fonts.googleapis.com/css2?family=Barlow:wght@500;600;700&family=Barlow+Condensed:wght@600;700;800"
        "&family=Nunito+Sans:wght@400;600&display=swap")


def test_a_brand_without_roles_keeps_the_theme_defaults(site: Path):
    """The fixture's tokens name no roles and no fonts: only roles named by their own name are set."""
    package = tool.Package(site)
    css = tool.brand_files(package.brand)["assets/brand.css"]
    assert set(package.brand.colors) <= set(tool.COLOR_ROLES)
    assert json.loads(tool.brand_files(package.brand)["assets/brand.json"])["fonts_url"] == "" or package.brand.fonts
    assert css.startswith("/* Generated") and ":root{" in css


def test_a_role_naming_an_unknown_colour_is_a_token_warning(site: Path):
    tokens = site / "brand" / "tokens.json"
    data = json.loads(tokens.read_text())
    data["roles"] = {"ink": "no-such-colour", "glow": "primary"}
    tokens.write_text(json.dumps(data))
    package = tool.Package(site)
    wheres = sorted(f.where for f in package.findings if f.code == "PKG-TOKENS")
    assert wheres == ["brand.tokens:roles.glow", "brand.tokens:roles.ink"]
    assert codes(package, level="ERROR") == []


def test_wpsc_package_is_well_formed_and_reports_only_readiness_gaps():
    package = tool.Package(WPSC)
    assert set(codes(package, "promote")) == {"PKG-READY"}
    assert [f.where for f in package.readiness(tool.Phase.STAGE)] == ["brand.logos"]


@pytest.mark.skipif(shutil.which("php") is None, reason="php not installed")
def test_pipeline_scripts_are_idempotent_against_stubbed_wordpress(site: Path, tmp_path: Path):
    for script in ("apply-package.php", "verify-package.php"):
        assert subprocess.run(["php", "-l", str(BUNDLE / "pipeline" / "wp" / script)], capture_output=True).returncode == 0
    assert tool.main(["compile", str(site), "--out", str(tmp_path / "out")]) == 0
    run = subprocess.run(["php", str(BUNDLE / "tests" / "wp_stubs.php"), str(tmp_path / "out" / "package.json")], capture_output=True, text=True)
    assert run.returncode == 0, run.stderr
    assert "FAIL " not in run.stdout
    summary = json.loads(run.stdout.strip().splitlines()[-1])
    assert summary == {
        "dry_run_created": 0, "fail_1": 0, "fail_2": 0, "fail_verify": 0,
        "objects_after_1": summary["objects_after_1"], "objects_after_2": summary["objects_after_1"],
        "seeded_body_kept": True, "managed_restored": True,
    }
