"""Every library module under lib/ is intact: its code parses, its version matches its own header, and its source
is exactly what its descriptor fingerprints. Packaging is deterministic and never rebuilds a released version."""
import json
import re
import shutil
import subprocess
import sys
import zipfile
from pathlib import Path

import pytest

BUNDLE = Path(__file__).resolve().parents[1]
sys.path.insert(0, str(BUNDLE / "tools"))
import lib_module  # noqa: E402

# Kit modules under lib/, and the industry packs' own modules (DP-022 W7), which follow the same rules.
MODULES = sorted(p.parent for p in [*(BUNDLE / "lib").glob("wp/*/*/module.yaml"), *(BUNDLE / "packs").glob("*/wp/*/*/module.yaml")])
IDS = [m.relative_to(BUNDLE).as_posix() for m in MODULES]


def self_tests(module: Path) -> list[Path]:
    d = json.loads((module / "module.yaml").read_text())
    return sorted((module / d["test"]).glob("*.php")) if d.get("test") else []


@pytest.mark.parametrize("module", MODULES, ids=IDS)
def test_self_tests_print_pass_and_fail_per_check(module):
    d = json.loads((module / "module.yaml").read_text())
    if not d.get("test"):
        pytest.skip("the module has no self-tests in the repo")
    assert self_tests(module), f"{d['test']} holds no self-test"
    for path in self_tests(module):
        text = path.read_text()
        assert "'PASS  '" in text and "'FAIL  '" in text, f"{path.name} does not print PASS and FAIL per check"


def test_there_are_library_modules():
    assert MODULES, "lib/ holds no module"


@pytest.mark.parametrize("module", MODULES, ids=IDS)
def test_source_matches_the_recorded_fingerprint(module):
    recorded = json.loads((module / "module.yaml").read_text())["built_from"]["tree_sha256"]
    assert lib_module.tree_sha256(module) == recorded, (
        "the module's code changed: give it a new version and record the new fingerprint "
        f"(python3 tools/lib_module.py hash {module.relative_to(BUNDLE)})")


@pytest.mark.parametrize("module", MODULES, ids=IDS)
def test_version_matches_the_wordpress_header(module):
    d = json.loads((module / "module.yaml").read_text())
    root = lib_module.source_dir(module)
    header = root / "style.css" if d["kind"] == "wordpress-theme" else root / f"{d['wp_slug']}.php"
    found = re.search(r"^[ \t/*#@]*Version:\s*(\S+)", header.read_text(), flags=re.M)
    assert found and found.group(1) == d["version"], f"{header.name} says {found.group(1) if found else 'nothing'}, module.yaml says {d['version']}"


@pytest.mark.parametrize("module", MODULES, ids=IDS)
def test_every_php_file_parses(module):
    php = shutil.which("php")
    if not php:
        pytest.skip("php is not installed")
    for path in lib_module.source_files(module) + self_tests(module):
        if path.suffix == ".php":
            result = subprocess.run([php, "-l", str(path)], capture_output=True, text=True)
            assert result.returncode == 0, result.stdout + result.stderr


@pytest.mark.parametrize("module", MODULES, ids=IDS)
def test_package_is_complete_repeatable_and_never_rebuilt(module, tmp_path):
    d = json.loads((module / "module.yaml").read_text())
    first = lib_module.package(module, tmp_path)
    assert first.name == f"{d['wp_slug']}-{d['version']}.zip"
    root = lib_module.source_dir(module)
    with zipfile.ZipFile(first) as z:
        assert sorted(z.namelist()) == sorted(f"{d['wp_slug']}/{p.relative_to(root).as_posix()}" for p in lib_module.source_files(module))
        assert all(z.read(f"{d['wp_slug']}/{p.relative_to(root).as_posix()}") == p.read_bytes() for p in lib_module.source_files(module))
    sha = first.with_name(first.name + ".sha256").read_text()
    assert lib_module.package(module, tmp_path) == first and first.with_name(first.name + ".sha256").read_text() == sha
    first.write_bytes(b"different bytes")
    with pytest.raises(SystemExit):
        lib_module.package(module, tmp_path)


THEME = BUNDLE / "lib/wp/themes/base"
REPO = BUNDLE.parents[2]


def test_the_theme_makes_no_pages_or_menus_and_client_menus_use_its_locations():
    """DP-022 W7 slice 3c: one business's page copy, menus and one-off scripts live in its client package, which
    apply-package.php builds from. The theme only registers the menu locations; every business's menus.yaml binds to
    those, so its menus show in the header and footer (WPSC's did not before 3c: three FAILs in the theme's self-test)."""
    import yaml

    theme = lib_module.source_dir(THEME)
    assert sorted(p.name for p in (theme / "tools").iterdir()) == ["restore.php"], "a site setup script is back in the kit theme"
    call = re.search(r"register_nav_menus\((.*?)\);", (theme / "functions.php").read_text(), re.S)
    registered = set(re.findall(r"'(\w+)'\s*=>", call.group(1)))
    assert registered == {"fx_theme_primary", "fx_theme_explore", "fx_theme_involved"}
    menus_files = sorted(REPO.glob("delivery/*/capabilities/*/*/client/site/menus.yaml"))
    assert menus_files, "no business's client package has menus"
    for path in menus_files:
        for menu in yaml.safe_load(path.read_text())["menus"]:
            assert menu.get("location") in registered, (
                f"{path.relative_to(REPO)}: menu '{menu['name']}' is bound to {menu.get('location')!r}, "
                "which the theme does not register")


PACK = BUNDLE / "packs/sports-club/wp/plugins/sports-club"


def test_the_kit_theme_and_the_pack_use_their_own_names_and_the_pack_ships_its_section_styles():
    """DP-022 W7 slice 3d: no `wpsc_` or `wpsc-` name is left in the theme's or the pack's code, so a second business
    installs the same versions. The theme's are fx_theme_ and fx-, the pack's fxsc_ and fxsc-. Only the theme's
    WordPress folder (wpsc-kadence, its slug) keeps the worked example's name, and restore.php reads the page meta
    WPSC staging's setup script saved (_wpsc_prev_*). The pack's section styles ship in the pack, not the theme."""
    leftover = re.compile(r"(?<![A-Za-z0-9])wpsc[_-](?!kadence|prev_|selftest)", re.I)
    for module in (THEME, PACK):
        for path in sorted((module / "src").rglob("*")):
            if path.suffix in {".php", ".css"}:
                hits = leftover.findall(path.read_text())
                assert not hits, f"{path.relative_to(BUNDLE)} still has {sorted(set(hits))}"
    theme_css = (lib_module.source_dir(THEME) / "assets/fx.css").read_text()
    pack_css = (lib_module.source_dir(PACK) / "assets/sections.css").read_text()
    assert ".fxsc-" not in theme_css, "a pack section style is back in the theme's stylesheet"
    assert ".fxsc-ladder" in pack_css and ".fx-sec" not in pack_css
    pack_php = (lib_module.source_dir(PACK) / "fx-sports-club.php").read_text()
    assert "assets/sections.css" in pack_php and "'fx-theme'" in pack_php
    post_types = re.findall(r"^\t\t'(fxsc_\w+)'\s*=> array\(", pack_php, re.M)
    assert "fxsc_opportunity" in post_types
    for post_type in post_types:
        assert len(post_type) <= 20, f"{post_type}: WordPress caps a post type name at 20 characters"


def test_no_php_function_is_declared_twice_across_the_modules_a_site_loads():
    """DP-022 W7 slice 3d's first live run stopped on "Cannot redeclare fx_theme_brand()": the rename gave the
    header's logo helper the name of the theme's brand.json loader. The VPS has no PHP to lint with, so this catches
    it here. Every kit module and pack module is loaded on the same site, so a name may be declared only once
    (a declaration inside `if ( ! function_exists( ... ) )` counts too)."""
    seen: dict[str, str] = {}
    modules = [m for m in MODULES if (m / "src/main/php").is_dir()]
    for module in modules:
        for path in sorted((module / "src/main/php").rglob("*.php")):
            for name in re.findall(r"^\s*function\s+(\w+)\s*\(", path.read_text(), re.M):
                where = str(path.relative_to(BUNDLE))
                assert name not in seen, f"{name}() is declared in {seen[name]} and {where}"
                seen[name] = where
    assert "fx_theme_brand" in seen and "fx_theme_brand_mark" in seen
