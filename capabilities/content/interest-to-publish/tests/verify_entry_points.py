#!/usr/bin/env python3
"""AC-I1 (#39, F-107) and AC-O6, AC-O10 (#51): interest-to-publish's entry points are configuration over one engine.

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

# AC-O6 (#51): channels, needs and connectors are configuration over the same engine
catalogue = entry.get("needs_catalogue", {})
for name, ch in entry.get("channels", {}).items():
    for tool in ch["tools"]:
        t = tools.get(tool)
        if not t:
            findings.append(f"channel {name}: tool {tool} is not in the contract")
        elif t.get("delegates") != "wpcg_appr_submit":
            findings.append(f"channel {name}: {tool} does not delegate to the one engine")
    for ty in ch.get("types", []):
        if ty not in types:
            findings.append(f"channel {name}: type {ty} is not an entry point")
        elif not types[ty].get("needs"):
            findings.append(f"channel {name}: type {ty} has no needs row, so open details could not be found")
reading = json.loads((HERE / "contracts/offer-reading.schema.json").read_text())["properties"]
readable = set(reading["answers"]["properties"])
email_types = set(entry.get("channels", {}).get("email", {}).get("types", []))
if email_types != set(reading["type"]["enum"]) - {None}:
    findings.append(f"channel email: types {sorted(email_types)} differ from the reader's {reading['type']['enum']}")
boundary = yaml.safe_load((HERE / "integrations/n8n/connectors.yaml").read_text())
if entry.get("scheduler", {}).get("connector") not in boundary["connectors"]:
    findings.append("scheduler: its connector is not one of the boundary's")
for name, row in types.items():
    for need in row.get("needs", []):
        if need not in catalogue:
            findings.append(f"{name}: need {need} is not in the catalogue")
        if need not in readable:
            findings.append(f"{name}: need {need} is not something the reader can answer")
    # AC-J2 (#64): every type says whether it is schedulable, and one that is can be given a page: when, for how many
    if not isinstance(row.get("schedulable"), bool):
        findings.append(f"{name}: schedulable must be true or false")
    elif row["schedulable"] and not {"date", "sessions", "organiser", "capacity"} <= set(row.get("needs", [])):
        findings.append(f"{name}: schedulable, but its needs can't fill a booking page")
door = boundary["engine_door"]
opens = {tid for tid, t in tools.items() if door["role"] in t["access"]}
if opens != set(door["tools"]):
    findings.append(f"the connector role opens {sorted(opens)}, the boundary says {sorted(door['tools'])} (AC-O10)")
for name, c in boundary["connectors"].items():
    if c["calls"] not in door["tools"]:
        findings.append(f"connector {name}: calls {c['calls']}, which is not a door tool")
    for side in ("in", "out"):
        if c[side] and not (HERE / c[side]).exists():
            findings.append(f"connector {name}: contract {c[side]} is missing")

for f in sorted((HERE / "fixtures").glob("*.json")):
    fx = json.loads(f.read_text())
    if fx["input"]["type"] not in types:
        findings.append(f"fixture {f.name}: type {fx['input']['type']} is not an entry point")

for line in findings:
    print("FINDING", line)
print(f"entry points: {len(findings)} finding(s); {len(types)} types")
sys.exit(1 if findings else 0)
