#!/usr/bin/env python3
"""AC-E2: the evidence report is current and complete.

Passes when EVIDENCE.md equals a fresh build by evidence_gen.py, every principle, rule and outcome in principles.yaml
has a row with a verdict and evidence, and at least one run report is saved. It does not demand that every verdict is
pass: the report must be honest and current, and the verdicts say how things stand.

  python3 tools/evidence_check.py design/community-ops/EVIDENCE.md
"""
from __future__ import annotations

import re
import sys
from pathlib import Path

import yaml

sys.path.insert(0, str(Path(__file__).resolve().parent))
import evidence_gen  # noqa: E402


def check(path: Path) -> list[str]:
    if not path.exists():
        return [f"{path}: missing (run python3 tools/evidence_gen.py)"]
    bad = []
    text = path.read_text()
    if text != evidence_gen.render():
        bad.append("drift: the report differs from a fresh build; run python3 tools/evidence_gen.py")
    if not evidence_gen.runs():
        bad.append("no run reports saved in tests/acceptance/community-ops/evidence/runs")
    p = yaml.safe_load(evidence_gen.PRINCIPLES.read_text())
    for key, _ in evidence_gen.SECTIONS:
        for item in p.get(key, []):
            m = re.search(rf"^\| {re.escape(item['id'])} \| .* \| \*\*(pass|partial|fail)\*\* \| (.+) \|$", text, re.M)
            if not m:
                bad.append(f"{item['id']}: no row with a verdict")
            elif not m.group(2).strip():
                bad.append(f"{item['id']}: no evidence")
            if not item.get("files") and not item.get("acs") and not item.get("coverage"):
                bad.append(f"{item['id']}: names no evidence in principles.yaml")
    return bad


if __name__ == "__main__":
    p = Path(sys.argv[1] if len(sys.argv) > 1 else evidence_gen.OUT)
    findings = check(p)
    for f in findings:
        print("FAIL", f)
    print(f"evidence_check: {'pass' if not findings else f'{len(findings)} finding(s)'}")
    sys.exit(1 if findings else 0)
