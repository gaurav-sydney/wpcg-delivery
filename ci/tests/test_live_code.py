"""AC-LC1, AC-LC2: code installed on live is in main, whole and readable, and no deploy ships it by accident."""
import pathlib
import re
import subprocess

ROOT = pathlib.Path(__file__).resolve().parents[2]
CODE = ROOT / "go-live/live-code/mu-plugins"


def test_ac_lc1_the_plugins_are_here_and_php_reads_them():
    """AC-LC1"""
    files = list(CODE.rglob("*.php"))
    assert {f.relative_to(CODE).as_posix() for f in files} == {"fx-wrapper.php", "fx-wrapper/fx-wrapper.php", "wpcg-lists.php"}
    for f in files:
        subprocess.run(["php", "-l", str(f)], check=True, capture_output=True)
    lists = (CODE / "wpcg-lists.php").read_text()
    assert {"wpcg_partners", "wpcg_newsletters", "wpcg_venues"} <= set(re.findall(r"add_shortcode\(\s*'(\w+)'", lists))
    routes = (CODE / "fx-wrapper/fx-wrapper.php").read_text()
    assert routes.count("register_rest_route(") == routes.count("'permission_callback'") and "__return_true" not in routes


def test_ac_lc2_no_deploy_unit_ships_this_folder():
    """AC-LC2"""
    assert "go-live/live-code" not in (ROOT / "context/environments.yaml").read_text()
