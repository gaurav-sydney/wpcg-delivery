#!/usr/bin/env python3
"""AC-E1: the Archify file is current with the design and draws every layer.

Checks, in order:
  1. The file equals what tools/archify_gen.py builds from design/community-ops now (no hand edits, no drift).
  2. Every bounded context, MCP server, tenant, journey and alert kind in the design appears in it.
  3. Every layer is drawn: actors, surfaces, tenancy (security), factory engine, data, notification leaf.
  4. Text fits Archify's budgets (title 92, sublabel 48, tag 16, edge label 36) and every edge joins two components.
  5. If an Archify checkout is found (ARCHIFY env, or ../ext/archify/archify), `archify validate` passes too.

  python3 tools/archify_check.py design/community-ops/archify/community-ops.architecture.json
Exit 0 when every check passes; 1 with one line per finding otherwise.
"""
from __future__ import annotations

import json
import os
import subprocess
import sys
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parent))
import archify_gen  # noqa: E402

BUDGET = {"title": 92, "sublabel": 48, "tag": 16, "edge": 36}


def check(path: Path) -> list[str]:
    bad: list[str] = []
    if not path.exists():
        return [f"{path}: missing (run python3 tools/archify_gen.py)"]
    text = path.read_text()
    if text != archify_gen.render():
        bad.append("drift: the file differs from what archify_gen.py builds from the design; regenerate it")
    d = json.loads(text)
    comps = {c["id"]: c for c in d["components"]}
    blob = text

    domain, access = archify_gen.load("domain.yaml"), archify_gen.load("access.yaml")
    for key, c in domain["contexts"].items():
        if c["title"] not in blob:
            bad.append(f"context {key} ({c['title']}) is not drawn")
    for key, s in access["mcp_servers"].items():
        if s["route"] not in blob:
            bad.append(f"MCP server {key} ({s['route']}) is not drawn")
    for role in access["roles"]:
        if role not in blob:
            bad.append(f"role {role} is not named")
    for j in archify_gen.journeys():
        if j["id"] not in blob:
            bad.append(f"journey {j['id']} is not named")
    for tenant, kinds in domain["alerts"].items():
        for k in kinds:
            if k not in blob:
                bad.append(f"alert kind {tenant}/{k} is not named")

    types = {c["type"] for c in comps.values()}
    for layer, ok in {
        "actors": any(i.startswith("a_") for i in comps),
        "surfaces": "frontend" in types,
        "tenancy": "security" in types,
        "factory engine": "f_engine" in comps and "f_contract" in comps,
        "data": "database" in types,
        "notification leaf": "d_notify" in comps,
    }.items():
        if not ok:
            bad.append(f"layer {layer} is not drawn")

    if len(d["meta"]["title"]) > BUDGET["title"]:
        bad.append("title is too long")
    for c in comps.values():
        for f in ("sublabel", "tag"):
            if len(c.get(f, "")) > BUDGET[f]:
                bad.append(f"{c['id']}.{f} is over {BUDGET[f]} characters")
    for e in d["connections"]:
        if len(e.get("label", "")) > BUDGET["edge"]:
            bad.append(f"edge {e.get('id')} label is over {BUDGET['edge']} characters")
        for end in ("from", "to"):
            if e[end] not in comps:
                bad.append(f"edge {e.get('id')} {end} {e[end]} is not a component")
    for b in d.get("boundaries", []):
        for w in b["wraps"]:
            if w not in comps:
                bad.append(f"boundary {b['label']} wraps unknown {w}")
    for v in d["meta"].get("views", []):
        for f in v["focus"]:
            if f not in comps:
                bad.append(f"view {v['id']} focuses unknown {f}")

    root = Path(os.environ.get("ARCHIFY", Path(__file__).resolve().parents[2] / "ext/archify/archify"))
    cli = root / "bin/archify.mjs"
    if cli.exists():
        r = subprocess.run(["node", str(cli), "validate", "architecture", str(path), "--quality", "showcase", "--json"],
                           capture_output=True, text=True)
        if r.returncode != 0:
            bad.append("archify validate failed: " + (r.stdout or r.stderr).strip()[:600])
    return bad


if __name__ == "__main__":
    p = Path(sys.argv[1] if len(sys.argv) > 1 else archify_gen.OUT)
    findings = check(p)
    for f in findings:
        print("FAIL", f)
    print(f"archify_check: {'pass' if not findings else f'{len(findings)} finding(s)'}")
    sys.exit(1 if findings else 0)
