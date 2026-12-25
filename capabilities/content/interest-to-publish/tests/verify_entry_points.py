#!/usr/bin/env python3
"""AC-I1 (#39, F-107): interest-to-publish's entry points are configuration over one engine.

Checks, with no WordPress: every type the contract's submit tools accept is a row in entry-points.yaml; every row's
contract tool exists and delegates to the same engine (wpcg_appr_submit); event_photo is a new row whose own tool
carries its wider eligibility, while the member types keep member_only (AC-S3); the fixtures name real types.
"""
from __future__ import annotations

import json
import sys
from pathlib import Path

import yaml

HERE = Path(__file__).resolve().parents[1]
ROOT = HERE.parents[2]
findings: list[str] = []

entry = yaml.safe_load((HERE / "entry-points.yaml").read_text())
contract = yaml.safe_load((ROOT / "design/community-ops/contract.yaml").read_text())
tools = {f"{t['server']}/{t['name']}": t for t in contract["tools"]}
types = entry["types"]

WHO = {"members", "signed_in", "committee"}
PUBLISH = {"event", "post", "listing", "offer", "role", "none", "gallery"}
for name, row in types.items():
    if row["who"] not in WHO:
        findings.append(f"{name}: who {row['who']} is not one of {sorted(WHO)}")
    if row["publish"] not in PUBLISH:
        findings.append(f"{name}: publish {row['publish']} is not one of {sorted(PUBLISH)}")
    tool = row.get("contract_tool")
    if tool:
        t = tools.get(tool)
        if not t:
            findings.append(f"{name}: contract tool {tool} is not in the contract")
            continue
        if t.get("delegates") != "wpcg_appr_submit":
            findings.append(f"{name}: {tool} does not delegate to the one engine (wpcg_appr_submit)")
        enum = t.get("input", {}).get("type", {}).get("enum")
        fixed = t.get("sets", {}).get("type")
        if not ((enum and name in enum) or fixed == name):
            findings.append(f"{name}: {tool} neither accepts nor fixes this type")
        guards = set(t.get("guards", []))
        if row["who"] == "members" and "member_only" not in guards:
            findings.append(f"{name}: a members type must keep member_only on {tool} (AC-S3)")
        if row["who"] == "signed_in" and ("member_only" in guards or "signed_in" not in guards):
            findings.append(f"{name}: a signed_in type needs the signed_in guard and not member_only on {tool}")
        if row.get("terms") and "terms_accepted" not in guards:
            findings.append(f"{name}: terms: true but {tool} has no terms_accepted guard")

for t in contract["tools"]:
    if t.get("delegates") == "wpcg_appr_submit":
        accepted = set(t.get("input", {}).get("type", {}).get("enum") or []) | ({t["sets"]["type"]} if t.get("sets", {}).get("type") else set())
        for ty in accepted - set(types):
            findings.append(f"contract tool {t['server']}/{t['name']} accepts {ty}, which is not an entry point")

for f in sorted((HERE / "fixtures").glob("*.json")):
    fx = json.loads(f.read_text())
    if fx["input"]["type"] not in types:
        findings.append(f"fixture {f.name}: type {fx['input']['type']} is not an entry point")

for line in findings:
    print("FINDING", line)
print(f"entry points: {len(findings)} finding(s); {len(types)} types")
sys.exit(1 if findings else 0)
