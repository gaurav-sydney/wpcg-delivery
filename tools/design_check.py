#!/usr/bin/env python3
"""Design gate for community operations (issue #16, AC-Y1 to AC-Y6). Script-driven, run in CI on every PR.

    python3 tools/design_check.py                 # check design/community-ops, specs and scenarios; exit 1 on a finding
    python3 tools/design_check.py --build         # also compile contract.json for the plugin and the twin
    python3 tools/design_check.py --check-built   # fail if the compiled contract.json is out of date (CI)
    python3 tools/design_check.py --design DIR    # check another design folder (the must-fail fixtures use this)

Typed with Pydantic: a design file that does not parse is a finding, not a crash. The compiled contract is the one
source the WordPress plugin, the contract twin and the acceptance steps read, so a tool can't exist in code without
being in the design.
"""
from __future__ import annotations

import argparse
import json
import re
import sys
from pathlib import Path
from typing import Any, Literal, Optional, Union

import yaml
from pydantic import BaseModel, ConfigDict, Field, ValidationError, model_validator

ROOT = Path(__file__).resolve().parents[1]
DESIGN = ROOT / "design/community-ops"
ENTRY_POINTS = ROOT / "capabilities/content/interest-to-publish/entry-points.yaml"
SPECS = ROOT / "specs/community-ops/L1.md"
FEATURES = ROOT / "tests/acceptance/community-ops/features"
BUILT = [
    ROOT / "capabilities/community-ops/tenant-admin-mcp/plugin/wpcg-community-ops/contract.json",
    ROOT / "tests/acceptance/community-ops/twin/contract.json",
]
AC_ROW = re.compile(r"^\| (AC-[A-Z][0-9]+) \|", re.M)
AC_TAG = re.compile(r"@ac:(AC-[A-Z][0-9]+)")
KINDS = {"list", "get", "save", "trash", "end", "submit", "vote", "log", "passthrough"}
WRITES = {"save", "trash", "end", "submit", "vote"}


class Strict(BaseModel):
    model_config = ConfigDict(extra="forbid")


class Rule(Strict):
    id: str
    text: str


class Context(Strict):
    title: str
    kind: Literal["core", "supporting", "shared-kernel", "generic"]
    owns: list[str]
    tenants: list[str] = []
    terminal: list[str] = []
    rules: list[Rule] = []
    events: list[str] = []
    status: Optional[str] = None


class Tenant(Strict):
    title: str
    hosts: list[str]
    owner_tag: Optional[str]
    category: Optional[str] = None
    category_allow_list: list[str] = []


class Domain(Strict):
    schema_: Literal["fractedge.design.domain/1"] = Field(alias="schema")
    delivery: str
    archetype: str
    tenants: dict[str, Tenant]
    contexts: dict[str, Context]
    alerts: dict[str, list[str]]


class Role(Strict):
    title: str
    tenants: list[str]
    surfaces: list[str]
    mcp: Literal["none", "wpcg", "pnc", "both"]
    wp_roles: list[str] = []
    capability: Union[str, list[str], None] = None
    key_scope: Optional[str] = None


class Server(Strict):
    route: str
    category: str


class Access(Strict):
    schema_: Literal["fractedge.design.access/1"] = Field(alias="schema")
    roles: dict[str, Role]
    mcp_servers: dict[str, Server]


class Tool(Strict):
    server: str
    name: str
    context: str
    kind: str
    item: str
    access: list[str]
    input: dict[str, dict[str, Any]] = {}
    required: list[str] = []
    required_new: list[str] = []
    guards: list[str] = []
    sets: dict[str, str] = {}
    emits: dict[str, str] = {}
    delegates: Optional[str] = None

    @property
    def id(self) -> str:
        return f"{self.server}/{self.name}"


class Item(Strict):
    wp_type: str
    fields: list[str]


class Job(Strict):
    name: str
    trigger: str
    owner: str
    reads: list[str] = []


class Contract(Strict):
    schema_: Literal["fractedge.design.contract/1"] = Field(alias="schema")
    defaults: dict[str, dict[str, Any]]
    errors: dict[str, str]
    items: dict[str, Item]
    tools: list[Tool]
    background: list[Job]


class Step(Strict):
    tool: Optional[str] = None
    job: Optional[str] = None
    confirm: Optional[bool] = None

    @model_validator(mode="after")
    def one(self):
        if bool(self.tool) == bool(self.job):
            raise ValueError("a step names exactly one tool or one background job")
        return self


class Leaf(Strict):
    event: str
    alert: str
    when: Optional[str] = None
    also: dict[str, str] = {}


class State(Strict):
    view: str
    step: Optional[Step] = None
    also: list[str] = []
    next: Optional[str] = None
    exits: dict[str, str] = {}
    end: bool = False
    leaf: Optional[Leaf] = None
    actor: Optional[str] = None


class Flow(Strict):
    schema_: Literal["fractedge.design.flow/1"] = Field(alias="schema")
    id: str
    tenant: Union[str, list[str]]
    actor: list[str]
    surfaces: list[str]
    outcome: str
    start: str
    states: dict[str, State]


def load(path: Path, model, findings: list[str]):
    try:
        return model.model_validate(yaml.safe_load(path.read_text()))
    except (ValidationError, yaml.YAMLError) as e:
        findings.append(f"{path.relative_to(ROOT) if path.is_relative_to(ROOT) else path}: does not parse: {str(e).splitlines()[0:3]}")
        return None


def json_schema(tool: Tool, contract: Contract) -> dict:
    """The input schema of a tool, with the shared defaults (confirm, paging) added by kind."""
    props = dict(tool.input)
    if tool.kind in WRITES:
        props["confirm"] = contract.defaults["confirm"]
    if tool.kind == "list":
        props.setdefault("page", contract.defaults["page"])
        props.setdefault("per_page", contract.defaults["per_page"])
    return {"type": "object", "properties": props, "required": tool.required, "additionalProperties": False}


def output_schema(tool: Tool, contract: Contract) -> dict:
    item = {"type": "object", "properties": {f: {} for f in contract.items[tool.item].fields}}
    if tool.kind in ("list", "log"):
        return {"type": "object", "properties": {"items": {"type": "array", "items": item}, "total": {"type": "integer"},
                                                  "page": {"type": "integer"}, "pages": {"type": "integer"}}, "required": ["items"]}
    if tool.kind in WRITES:
        return {"type": "object", "properties": {"saved": {"type": "boolean"}, "preview": {"type": "boolean"},
                                                  "record_id": {"type": "integer"}, "changes": {"type": "array"},
                                                  "event": {"type": ["string", "null"]}, "item": item}, "required": ["saved"]}
    return {"type": "object", "properties": {"item": item}, "required": ["item"]}


def check(design: Path = DESIGN, specs: Path = SPECS, features: Path = FEATURES) -> tuple[list[str], dict]:
    findings: list[str] = []
    domain = load(design / "domain.yaml", Domain, findings)
    access = load(design / "access.yaml", Access, findings)
    contract = load(design / "contract.yaml", Contract, findings)
    flows = [f for f in (load(p, Flow, findings) for p in sorted((design / "journeys").glob("*.flow.yaml"))) if f]
    if not (domain and access and contract):
        return findings, {}

    tools = {t.id: t for t in contract.tools}
    jobs = {j.name for j in contract.background}
    events = {e for c in domain.contexts.values() for e in c.events}

    # AC-Y2: each tool is typed, reachable and used
    seen: set[str] = set()
    for t in contract.tools:
        if t.id in seen:
            findings.append(f"AC-Y2 tool {t.id} is defined twice")
        seen.add(t.id)
        if t.kind not in KINDS:
            findings.append(f"AC-Y2 tool {t.id}: unknown kind {t.kind}")
        if t.server not in access.mcp_servers:
            findings.append(f"AC-Y2 tool {t.id}: no MCP server {t.server}")
        if t.context not in domain.contexts:
            findings.append(f"AC-Y2 tool {t.id}: no context {t.context}")
        if t.item not in contract.items:
            findings.append(f"AC-Y2 tool {t.id}: no item {t.item}")
        if not t.access:
            findings.append(f"AC-Y2 tool {t.id}: no access row")
        for r in t.access:
            role = access.roles.get(r)
            if not role:
                findings.append(f"AC-Y2 tool {t.id}: unknown role {r}")
            elif role.mcp not in (t.server, "both"):
                findings.append(f"AC-Y2 tool {t.id}: role {r} has no key for the {t.server} server (tenant leak)")
        for k in t.required + t.required_new:
            if k not in t.input:
                findings.append(f"AC-Y2 tool {t.id}: required input {k} is not declared")
        for ev in t.emits.values():
            if ev not in events:
                findings.append(f"AC-Y6 tool {t.id}: emits {ev}, which no context owns")
        if t.kind in WRITES and t.server == "pnc" and t.item not in ("post", "event"):
            findings.append(f"AC-P1 tool {t.id}: the PNC server writes posts and events only")

    # AC-Y1, AC-Y6: every step names one real tool or job; every publishing end names its alert, per tenant
    used: set[str] = set()
    for f in flows:
        tenants = [f.tenant] if isinstance(f.tenant, str) else f.tenant
        if f.start not in f.states:
            findings.append(f"AC-Y1 flow {f.id}: start state {f.start} is missing")
        for name, s in f.states.items():
            names = ([s.step.tool] if s.step and s.step.tool else []) + s.also
            for tn in names:
                if tn not in tools:
                    findings.append(f"AC-Y1 flow {f.id} state {name}: tool {tn} is not in the contract")
                else:
                    used.add(tn)
                    if tools[tn].server not in tenants:
                        findings.append(f"AC-Y1 flow {f.id} state {name}: tool {tn} is another tenant's")
            if s.step and s.step.job and s.step.job not in jobs:
                findings.append(f"AC-Y1 flow {f.id} state {name}: job {s.step.job} is not declared")
            if not s.step and not s.end:
                findings.append(f"AC-Y1 flow {f.id} state {name}: no step and not an end")
            for target in [s.next, *s.exits.values()]:
                if target and target not in f.states:
                    findings.append(f"AC-Y1 flow {f.id} state {name}: goes to {target}, which is not a state")
            if s.leaf:
                if s.leaf.event not in events:
                    findings.append(f"AC-Y6 flow {f.id} state {name}: leaf event {s.leaf.event} is not a domain event")
                for tenant in tenants:
                    for alert in [s.leaf.alert, *s.leaf.also.values()]:
                        if alert not in ("none", "submitter_mail") and alert not in domain.alerts.get(tenant, []):
                            findings.append(f"AC-Y6 flow {f.id} state {name}: alert {alert} is not a {tenant} alert kind")
    for t in contract.tools:
        if t.id not in used:
            findings.append(f"AC-Y2 tool {t.id} is used by no journey step")
        if t.kind in WRITES and t.emits and "publish" in t.emits:
            def leafs(f, s):
                nxt = f.states.get(s.next) if s.next else None
                return bool(s.leaf or (nxt and nxt.leaf))
            if not any(leafs(f, s) for f in flows for s in f.states.values()
                       if (s.step and s.step.tool == t.id) or t.id in s.also):
                findings.append(f"AC-Y6 tool {t.id} publishes, but no journey end names its alert leaf")

    # AC-Y3: mock data fits the items and fills each tenant's lists; the empty set is there
    for name in ("data.json", "empty.json"):
        p = design / "mock" / name
        if not p.exists():
            findings.append(f"AC-Y3 mock/{name} is missing")
            continue
        data = json.loads(p.read_text())
        for item, spec in contract.items.items():
            for rec in data.get(item, []):
                extra = set(rec) - set(spec.fields)
                missing = set(spec.fields) - set(rec)
                if extra or missing:
                    findings.append(f"AC-Y3 mock/{name} {item} {rec.get('id')}: extra {sorted(extra)} missing {sorted(missing)}")
        if name == "data.json":
            for item in ("post", "event"):
                for tenant in domain.tenants:
                    if not any(r.get("tenant") == tenant for r in data.get(item, [])):
                        findings.append(f"AC-Y3 mock/data.json has no {tenant} {item}")
            roles = {u["role"] for u in data.get("users", [])}
            for r in access.roles:
                if r not in roles:
                    findings.append(f"AC-Y3 mock/data.json has no user with role {r}")

    # AC-Y4: every AC has a scenario and every scenario names a real AC
    acs = set(AC_ROW.findall(specs.read_text())) if specs.exists() else set()
    if not acs:
        findings.append(f"AC-Y4 no acceptance criteria in {specs}")
    tagged: dict[str, list[str]] = {}
    for p in sorted(features.glob("*.feature")) if features.exists() else []:
        for ac in AC_TAG.findall(p.read_text()):
            tagged.setdefault(ac, []).append(p.name)
    for ac in sorted(acs - set(tagged)):
        findings.append(f"AC-Y4 {ac} has no scenario")
    for ac in sorted(set(tagged) - acs):
        findings.append(f"AC-Y4 scenario tag {ac} ({', '.join(sorted(set(tagged[ac])))}) is not an AC in the specs")

    built = {
        "schema": "fractedge.contract.compiled/1",
        "source": "design/community-ops/contract.yaml",
        "tenants": {k: v.model_dump() for k, v in domain.tenants.items()},
        "alerts": domain.alerts,
        "roles": {k: v.model_dump() for k, v in access.roles.items()},
        "servers": {k: v.model_dump() for k, v in access.mcp_servers.items()},
        "errors": contract.errors,
        "tools": [
            {**t.model_dump(), "id": t.id, "ability": f"{access.mcp_servers[t.server].category}/{t.name}",
             "input_schema": json_schema(t, contract), "output_schema": output_schema(t, contract),
             "writes": t.kind in WRITES}
            for t in contract.tools if t.server in access.mcp_servers
        ],
        "acceptance_criteria": sorted(acs),
    }
    if design == DESIGN and ENTRY_POINTS.exists():   # the engine reads the capability's configuration from the same file (#51)
        ep = yaml.safe_load(ENTRY_POINTS.read_text())
        built["entry_points"] = {k: ep[k] for k in ("channels", "needs_catalogue", "types") if k in ep}
    return findings, built


def main(argv=None) -> int:
    ap = argparse.ArgumentParser(description=__doc__.splitlines()[0])
    ap.add_argument("--design", type=Path, default=DESIGN)
    ap.add_argument("--specs", type=Path, default=SPECS)
    ap.add_argument("--features", type=Path, default=FEATURES)
    ap.add_argument("--build", action="store_true")
    ap.add_argument("--check-built", action="store_true")
    ap.add_argument("--assert-alerts", metavar="TENANT=KIND,...", help="fail unless the tenant's alert kinds are exactly these")
    a = ap.parse_args(argv)
    findings, built = check(a.design, a.specs, a.features)
    text = json.dumps(built, indent=1, sort_keys=True) + "\n" if built else ""
    screen_src = a.design / "wireframes/manage.html"
    screen_dst = ROOT / "capabilities/community-ops/tenant-admin-mcp/plugin/wpcg-community-ops/assets/manage.html"
    if built and a.build:
        for p in BUILT:
            p.parent.mkdir(parents=True, exist_ok=True)
            p.write_text(text)
        screen_dst.parent.mkdir(parents=True, exist_ok=True)
        screen_dst.write_text(screen_src.read_text())   # the wireframe is the shipped screen
    if built and a.check_built:
        for p in BUILT:
            if not p.exists() or p.read_text() != text:
                findings.append(f"{p.relative_to(ROOT)} is out of date: run python3 tools/design_check.py --build")
        if not screen_dst.exists() or screen_dst.read_text() != screen_src.read_text():
            findings.append("the plugin's Manage screen differs from the wireframe: run python3 tools/design_check.py --build")
    if built and a.assert_alerts:
        tenant, _, kinds = a.assert_alerts.partition("=")
        want, got = sorted(kinds.split(",")), sorted(built["alerts"].get(tenant, []))
        if want != got:
            findings.append(f"AC-N2 {tenant} alert kinds are {got}, expected {want}")
    for f in findings:
        print(f"FINDING {f}")
    tools = len(built.get("tools", []))
    print(f"design check: {len(findings)} finding(s); {tools} tools; {len(built.get('acceptance_criteria', []))} ACs")
    return 1 if findings else 0


if __name__ == "__main__":
    sys.exit(main())
