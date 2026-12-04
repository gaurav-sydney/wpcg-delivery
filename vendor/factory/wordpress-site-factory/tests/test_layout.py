"""The factory bundle's folders match the `layout` section of design/site-factory.yaml (the parent descriptor).

A new kind of file gets a row in `layout` before it gets a folder. Library modules under lib/ carry Maven-style
coordinates that agree with the manifest. Third-party themes and plugins are never copied into lib/.
"""
import json
from pathlib import Path

import yaml

BUNDLE = Path(__file__).resolve().parents[1]
MANIFEST = yaml.safe_load((BUNDLE / "design/site-factory.yaml").read_text())
LAYOUT = MANIFEST["layout"]
TYPES = {"themes": "wordpress-theme", "plugins": "wordpress-plugin"}


def in_bundle(row: dict) -> bool:
    return row.get("lane") != "delivery" and row.get("tracked", True)


def kit_modules() -> list[dict]:
    return [m for layer in MANIFEST["layers"] for m in layer.get("modules", [])]


def library_modules() -> list[dict]:
    return [m for m in kit_modules() if m.get("group")]


def module_dirs() -> list[Path]:
    root = BUNDLE / "lib/wp"
    return sorted(p for p in root.glob("*/*") if p.is_dir()) if root.exists() else []


def test_every_layout_row_names_its_kind_home_and_maven_equivalent():
    kinds = [row["kind"] for row in LAYOUT]
    assert len(kinds) == len(set(kinds)), "layout kinds must be unique"
    for row in LAYOUT:
        assert row.get("home") and row.get("maven") and row.get("holds"), f"layout row {row['kind']} is incomplete"


def test_layout_covers_code_config_data_environment_and_pipeline():
    assert {"code-library", "config", "data", "environment", "pipeline"} <= {row["kind"] for row in LAYOUT}


def test_homes_marked_present_exist():
    for row in LAYOUT:
        if in_bundle(row) and str(row.get("state", "")).startswith("present"):
            assert (BUNDLE / row["home"]).is_dir(), f"layout says {row['home']} is present; it is not on disk"


def test_no_top_level_folder_is_undeclared():
    declared = {row["home"].split("/")[0] for row in LAYOUT if in_bundle(row)}
    on_disk = {p.name for p in BUNDLE.iterdir() if p.is_dir() and not p.name.startswith((".", "__"))}
    assert on_disk <= declared, f"folders with no layout row: {sorted(on_disk - declared)}"


def test_library_module_home_follows_its_group():
    for m in library_modules():
        kind, artifact = m["group"].removeprefix("fe.wp."), m["artifact"]
        assert m["group"].startswith("fe.wp.") and kind in TYPES, f"{m['id']}: group must be fe.wp.themes or fe.wp.plugins"
        assert m["home"] == f"lib/wp/{kind}/{artifact}", f"{m['id']}: home must be lib/wp/{kind}/{artifact}"
    homes = [m["home"] for m in library_modules()]
    assert len(homes) == len(set(homes)), "two kit modules share a home"


def test_every_module_on_disk_is_declared_and_well_formed():
    declared = {m["home"]: m for m in library_modules()}
    for path in module_dirs():
        home = path.relative_to(BUNDLE).as_posix()
        assert home in declared, f"{home} is not declared in the manifest's layers"
        descriptor = json.loads((path / "module.yaml").read_text())
        m, kind = declared[home], path.parent.name
        assert (descriptor["group"], descriptor["artifact"]) == (m["group"], m["artifact"]), f"{home}: coordinates disagree with the manifest"
        assert descriptor["kind"] == TYPES[kind] and descriptor["version"], f"{home}: kind or version missing"
        assert (descriptor["wp_slug"], str(descriptor["version"])) == (m["wp_slug"], str(m["version"])), f"{home}: WordPress folder name or version disagrees with the manifest"
        if "worked example" not in m["state"]:   # a separated module carries no business's name
            assert descriptor["wp_slug"] == f"fx-{m['artifact']}", f"{home}: WordPress folder name must be fx-{m['artifact']}"
        assert (path / descriptor["source"] / descriptor["wp_slug"]).is_dir(), f"{home}: {descriptor['source']}/{descriptor['wp_slug']} is missing"
        if descriptor.get("test"):
            assert (path / descriptor["test"]).is_dir(), f"{home}: {descriptor['test']} is missing"
        assert (path / "README.md").is_file(), f"{home}: README.md is missing"


def test_a_module_marked_in_repo_is_on_disk():
    on_disk = {p.relative_to(BUNDLE).as_posix() for p in module_dirs()}
    for m in library_modules():
        if m.get("state") != "not in repo":
            assert m["home"] in on_disk, f"{m['id']} is not marked 'not in repo' but {m['home']} does not exist"


def test_third_party_code_is_never_copied_into_lib():
    third_party = set()
    for pack_file in sorted((BUNDLE / "packs").glob("*/pack.yaml")):
        stack = yaml.safe_load(pack_file.read_text())["stack"]
        third_party |= {p["slug"] for p in stack.get("plugins", []) + stack.get("rejected", [])}
        third_party.add(stack["parent_theme"]["slug"])
    assert third_party, "no pack declares a stack"
    # A copied theme or plugin would sit as a module, or as the WordPress folder a module packages. A theme's own
    # template-override folder (for example woocommerce/ inside our theme) is not a copy and is not checked.
    candidates = module_dirs() + [d for m in module_dirs() for d in (m / "src/main/php").glob("*") if d.is_dir()]
    copied = sorted(d.relative_to(BUNDLE).as_posix() for d in candidates if d.name in third_party)
    assert not copied, f"third-party code under lib: {copied}"


def test_pack_modules_are_declared_and_well_formed():
    """DP-022 W7: a pack's own code sits in packs/<pack>/wp/<type>/<artifact>, is listed in pack.yaml `modules`, and
    installs as fx-<artifact>. Nothing under a pack's wp folder is undeclared."""
    for pack_file in sorted((BUNDLE / "packs").glob("*/pack.yaml")):
        root = pack_file.parent
        declared = yaml.safe_load(pack_file.read_text()).get("modules", [])
        on_disk = sorted(p.relative_to(root).as_posix() for p in root.glob("wp/*/*") if p.is_dir())
        assert sorted(declared) == on_disk, f"{root.name}: pack.yaml modules {declared} disagree with the folders {on_disk}"
        for home in declared:
            path, kind = root / home, home.split("/")[1]
            d = json.loads((path / "module.yaml").read_text())
            assert d["group"] == "fe.wp.packs" and d["artifact"] == path.name, f"{root.name}/{home}: coordinates"
            assert d["kind"] == TYPES[kind] and d["version"], f"{root.name}/{home}: kind or version"
            assert d["wp_slug"] == f"fx-{d['artifact']}", f"{root.name}/{home}: WordPress folder must be fx-{d['artifact']}"
            assert (path / d["source"] / d["wp_slug"]).is_dir() and (path / "README.md").is_file(), f"{root.name}/{home}: source or README"


def test_separated_kit_modules_name_no_business():
    """DP-022 W7: a separated kit module's code carries no business's name (lib/README.md)."""
    separated = [m for m in library_modules() if "worked example" not in m["state"] and m.get("state") != "not in repo"]
    for m in separated:
        for path in sorted((BUNDLE / m["home"] / "src").rglob("*")):
            if path.is_file():
                assert "wpsc" not in path.read_text(errors="ignore").lower(), f"{path.relative_to(BUNDLE)} names WPSC"


def test_every_pack_in_the_manifest_has_its_folder():
    for layer in MANIFEST["layers"]:
        for pack in layer.get("packs", []):
            assert pack["source"] == f"packs/{pack['id']}/pack.yaml"
            assert (BUNDLE / pack["source"]).is_file(), f"pack {pack['id']} is missing {pack['source']}"
