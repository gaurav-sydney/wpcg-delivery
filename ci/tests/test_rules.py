"""AC-WR1: the repo's rules keep live behind Gaurav's yes, and track work in GitHub issues."""
import pathlib

RULES = (pathlib.Path(__file__).resolve().parents[2] / "CLAUDE.md").read_text()


def test_ac_wr1_live_waits_for_a_yes_and_work_is_in_github_issues():
    """AC-WR1"""
    assert "nothing goes live without Gaurav's yes" in RULES
    assert "Work is tracked in GitHub issues" in RULES
    assert "linear issue create" not in RULES
