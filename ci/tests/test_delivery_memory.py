"""AC-DM1, AC-DM2: the lane's delivery memory stays valid and private-free, and its tool stays the factory's own copy."""
import json
import pathlib
import subprocess
import sys

ROOT = pathlib.Path(__file__).resolve().parents[2]
TOOL = "vendor/factory/delivery-memory/scripts/memory.py"


def test_ac_dm1_the_memory_is_valid_lean_current_and_holds_nothing_private():
    """AC-DM1"""
    r = subprocess.run([sys.executable, TOOL, "check"], cwd=ROOT, capture_output=True, text=True)
    assert r.returncode == 0, r.stdout + r.stderr


def test_ac_dm2_the_tool_is_pinned_to_a_merged_factory_commit():
    """AC-DM2"""
    lock = json.loads((ROOT / "VENDOR.lock").read_text())
    row, = [v for v in lock["vendored"] if v["dest"] == "vendor/factory/delivery-memory/"]
    assert "pending_merge" not in row and len(row["vendored_from"]["commit"]) == 40
