"""AC-PC5: this repo is public, so each pull request is checked for keys and private addresses in what it adds.
The check itself is the factory's and is tested there; this holds that the repo keeps it, unweakened."""
import pathlib
import re

import yaml

FLOW = pathlib.Path(__file__).resolve().parents[2] / ".github/workflows/public-check.yml"


def test_ac_pc5_every_pull_request_is_checked_drafts_too():
    """AC-PC5"""
    flow = yaml.safe_load(FLOW.read_text())
    trigger = flow.get("on", flow.get(True))
    assert set(trigger) == {"pull_request"}
    assert not {"branches", "paths", "paths-ignore", "branches-ignore"} & set(trigger["pull_request"])
    job, = flow["jobs"].values()
    assert "if" not in job and not any("if" in s or "continue-on-error" in s for s in job["steps"])


def test_ac_pc5_nothing_from_the_pull_request_is_run():
    """AC-PC5"""
    flow = yaml.safe_load(FLOW.read_text())
    job, = flow["jobs"].values()
    assert flow["permissions"] == {"contents": "read"}
    assert not any(re.search(r"(^|[\s;&])(\./)?repo/", s.get("run", "")) for s in job["steps"])
    assert all(s["with"]["persist-credentials"] is False for s in job["steps"] if "checkout" in s.get("uses", ""))
