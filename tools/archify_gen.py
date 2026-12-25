#!/usr/bin/env python3
"""Generate the Archify architecture file for community-ops from the design files (issue #23, AC-E1).

The diagram is not drawn by hand: every context, MCP server, role, journey and alert kind in it is read from
design/community-ops/*.yaml, so the picture cannot drift from the design without tools/archify_check.py failing.
Layers drawn, top to bottom: actors (roles) -> interaction surfaces -> access and tenancy -> factory engine and
DDD contexts -> data -> notification leaves.

  python3 tools/archify_gen.py            # write design/community-ops/archify/community-ops.architecture.json
  python3 tools/archify_gen.py --stdout   # print it (the check compares this with the file)
"""
from __future__ import annotations

import json
import sys
from pathlib import Path

import yaml

ROOT = Path(__file__).resolve().parent.parent
DESIGN = ROOT / "design/community-ops"
OUT = DESIGN / "archify/community-ops.architecture.json"


def load(name: str) -> dict:
    return yaml.safe_load((DESIGN / name).read_text())


def journeys() -> list[dict]:
    out = []
    for f in sorted((DESIGN / "journeys").glob("*.flow.yaml")):
        j = yaml.safe_load(f.read_text())
        leaves = []
        for st in (j.get("states") or {}).values():
            leaf = (st or {}).get("leaf")
            if leaf:
                leaves.append(leaf.get("alert", "none"))
                for alert in ((leaf.get("also") or {}).values()):
                    leaves.append(alert)
        j["_leaves"] = [a for a in leaves if a and a != "none"]
        j["_file"] = f"design/community-ops/journeys/{f.name}"
        out.append(j)
    return out


def src(path: str, label: str | None = None) -> str:
    """Archify source links need a pinned commit, which would change on every commit; name the file instead."""
    return path


def build() -> dict:
    domain, access, contract = load("domain.yaml"), load("access.yaml"), load("contract.yaml")
    ctx = domain["contexts"]
    roles = access["roles"]
    servers = access["mcp_servers"]
    tools = contract["tools"]
    count = {s: sum(1 for t in tools if t["server"] == s) for s in servers}
    js = journeys()

    def role_line(*names: str) -> str:
        return "; ".join(f"{n}: {roles[n]['title']}" for n in names)

    comps: list[dict] = []

    def comp(id_, type_, label, sub, **kw):
        c = {"id": id_, "type": type_, "label": label, "sublabel": sub}
        source = kw.pop("sources", None)
        c.update(kw)
        if source:
            c["explanation"] = (c.get("explanation", label) + f" Source: {source}.")[:1200]
        comps.append(c)

    # 1. Actors: the design roles, grouped as people see them.
    comp("a_visitor", "external", "Visitor", "Both tenants, not signed in", icon="person", tag="visitor",
         explanation=role_line("visitor") + ". No MCP access (401 on both routes).", sources=src("design/community-ops/access.yaml"))
    comp("a_member", "external", "WPCG member", "Signed in; guest author", icon="person", tag="wpcg_member",
         explanation=role_line("wpcg_user", "wpcg_member") + ". Submits posts for the committee to review.",
         sources=src("design/community-ops/access.yaml"))
    comp("a_wpcg_admin", "external", "WPCG admin", "Committee: listings, deals, votes", icon="person", tag="wpcg_admin",
         explanation=role_line("wpcg_admin"), sources=src("design/community-ops/access.yaml"))
    comp("a_pnc_admin", "external", "P&C admin", "News posts and events only", icon="person", tag="pnc_admin",
         explanation=role_line("pnc_admin"), sources=src("design/community-ops/access.yaml"))
    comp("a_ai", "external", "Tenant assistants", "AI keys scoped to one tenant", icon="ai", tag="assistants",
         explanation=role_line("wpcg_assistant", "pnc_assistant") + ". Each key opens only its own MCP route (403 elsewhere).",
         sources=src("design/community-ops/access.yaml"))

    # 2. Interaction surfaces.
    comp("s_site", "frontend", "Website", "WordPress pages, both tenants", icon="globe")
    comp("s_pwa", "frontend", "Community app (PWA)", "/app and /pnc-app, Manage screen", icon="mobile",
         explanation="One app, two tenant shells. The Manage screen (wireframe first, then served by the plugin) runs the same contract tools as MCP.",
         sources=src("design/community-ops/wireframes/manage.html", "Manage screen wireframe"))
    comp("s_chat", "frontend", "Chatbot", "Public answers, published items only", icon="bot")
    comp("s_pa", "frontend", "Personal assistant", "MCP client with the user's own key", icon="ai")

    # 3. Access and tenancy (shared kernel).
    for key, s in servers.items():
        comp(f"x_{key}_mcp", "backend", f"{'WPCG' if key == 'wpcg' else 'P&C'} MCP server",
             f"{s['route']} · {count[key]} tools", icon="gateway", tag=s["category"],
             explanation=f"MCP Adapter server for tenant {key}; tools/list shows only the tools the caller's role may use.",
             sources=src("design/community-ops/access.yaml"))
    comp("x_abilities", "backend", "Abilities REST API", "wp-abilities/v1, same tools", icon="server",
         explanation="The PWA Manage screen calls the same abilities by REST with the signed-in nonce.")
    comp("x_tenancy", "security", ctx["tenancy"]["title"], "Route = tenant · RBAC · key scope", icon="lock", tag="shared kernel",
         explanation=" ".join(f"{r['id']}: {r['text']}" for r in ctx["tenancy"]["rules"])[:1200],
         sources=src("design/community-ops/domain.yaml", "rules R-T1..R-T3"))

    # 4. Factory: contract, engine and the bounded contexts.
    comp("f_contract", "backend", f"Contract ({len(tools)} tools)", "contract.yaml compiled to contract.json", icon="doc",
         tag="design", explanation="One contract feeds the plugin, the contract twin and the acceptance tests.",
         sources=src("design/community-ops/contract.yaml"))
    comp("f_engine", "backend", "Generic engine", "Guards, preview then confirm, log", icon="tool", tag="factory",
         explanation="Runs every tool by its kind (list, get, save, trash, end, submit, vote, log, passthrough); no tool has its own code path.",
         sources=src("capabilities/community-ops/tenant-admin-mcp/plugin/wpcg-community-ops/src/Application/Engine.php"))
    subs = {"content": "News posts and events, both tenants", "directory": "Listings, tiers, deals (WPCG)",
            "submissions": "Guest author posts, committee vote", "treasury": "Later increment (issue 24)",
            "donations": "P&C Donation orders, read only (#35)",
            "media": "Event photos, private until approved (#39)"}
    for key in ("content", "directory", "submissions", "media", "donations", "treasury"):
        c = ctx[key]
        extra = {"change": "added"} if c.get("status") == "later-increment" else {}
        rules = " ".join(f"{r['id']}: {r['text']}" for r in c.get("rules", []))
        comp(f"d_{key}", "backend", c["title"], subs[key], tag=c["kind"],
             explanation=(f"Owns {', '.join(c['owns'])}. Built on {', '.join(c['terminal'])}. " + rules)[:1200],
             sources=src("design/community-ops/domain.yaml"), **extra)
    n = ctx["notifications"]
    comp("d_notify", "backend", f"{n['title']} (leaves)", "Domain event to alert kind", icon="bell", tag="supporting",
         explanation=(" ".join(f"{r['id']}: {r['text']}" for r in n["rules"]) + " Alert kinds: "
                      + "; ".join(f"{t}: {', '.join(k)}" for t, k in domain["alerts"].items()))[:1200],
         sources=src("design/community-ops/domain.yaml", "contexts.notifications, alerts"))

    # 5. Data and the outside world.
    comp("db_wp", "database", "WordPress database", "Content, directory, log, outbox, ledger", icon="database",
         explanation="One MySQL database: posts, tribe_events, at_biz_dir, wpcg_partner_offer, approvals items, fx_co_changes (change log), fx_co_outbox (domain events) and the app's notice ledger.")
    comp("e_push", "external", "Web Push", "Alerts to subscribed phones", icon="bell")
    comp("e_drive", "external", "Google Drive (private)", "Event photo originals, pending then approved", icon="database",
         explanation="The media port's WPCG adapter (#39): originals stay in a private folder until the committee approves; the gallery shows only the web copy in WordPress media.")

    comp("e_n8n", "external", "n8n connectors", "Mail in, TidyCal bookings out", icon="gateway",
         explanation="The connector layer (#51): carries a mail to intake and makes a booking when a decision wants one. It holds the Gmail and TidyCal credentials and decides nothing (R-S7).")

    C: list[dict] = []

    def edge(id_, a, b, label, variant=None):
        e = {"id": id_, "from": a, "to": b, "label": label}
        if variant:
            e["variant"] = variant
        C.append(e)

    edge("v_site", "a_visitor", "s_site", "Read news and deals")
    edge("v_app", "a_visitor", "s_pwa", "Browse, allow alerts")
    edge("v_chat", "a_visitor", "s_chat", "Ask a question")
    edge("m_pa", "a_member", "s_pa", "Submit a post")
    edge("w_app", "a_wpcg_admin", "s_pwa", "Manage screen")
    edge("w_pa", "a_wpcg_admin", "s_pa", "Ask the assistant")
    edge("p_app", "a_pnc_admin", "s_pwa", "P&C Manage screen")
    edge("p_pa", "a_pnc_admin", "s_pa", "Post news or event", "emphasis")
    edge("ai_w", "a_ai", "x_wpcg_mcp", "wpcg-scoped key", "security")
    edge("ai_p", "a_ai", "x_pnc_mcp", "pnc-scoped key", "security")
    edge("pa_w", "s_pa", "x_wpcg_mcp", "tools/call")
    edge("pa_p", "s_pa", "x_pnc_mcp", "tools/call", "emphasis")
    edge("app_ab", "s_pwa", "x_abilities", "Run ability (nonce)")
    edge("chat_site", "s_chat", "s_site", "Published items only")
    edge("w_t", "x_wpcg_mcp", "x_tenancy", "Route, role, key", "security")
    edge("p_t", "x_pnc_mcp", "x_tenancy", "Route, role, key", "security")
    edge("ab_t", "x_abilities", "x_tenancy", "Role check", "security")
    edge("t_e", "x_tenancy", "f_engine", "Allowed call", "emphasis")
    edge("e_c", "f_engine", "f_contract", "Read tool spec")
    edge("e_content", "f_engine", "d_content", "Preview, confirm", "emphasis")
    edge("e_dir", "f_engine", "d_directory", "Listings, deals")
    edge("e_sub", "f_engine", "d_submissions", "Submit, vote")
    edge("e_don", "f_engine", "d_donations", "List donations")
    edge("e_media", "f_engine", "d_media", "Send photos, gallery")
    edge("media_drive", "d_media", "e_drive", "Private originals", "security")
    edge("media_db", "d_media", "db_wp", "Web copies when approved")
    edge("n8n_in", "e_n8n", "x_wpcg_mcp", "Intake, booking link", "security")
    edge("n8n_out", "d_submissions", "e_n8n", "Decision")
    edge("e_tr", "f_engine", "d_treasury", "Later", "dashed")
    edge("content_db", "d_content", "db_wp", "Save, tag owner", "emphasis")
    edge("dir_db", "d_directory", "db_wp", "Save listing, deal")
    edge("sub_db", "d_submissions", "db_wp", "Approvals items")
    edge("don_db", "d_donations", "db_wp", "ProfilePress orders")
    edge("e_db", "f_engine", "db_wp", "Change log, outbox")
    edge("e_n", "f_engine", "d_notify", "Domain event", "dashed")
    edge("n_db", "d_notify", "db_wp", "Ledger row", "dashed")
    edge("n_push", "d_notify", "e_push", "Alert per tenant", "dashed")
    edge("push_app", "e_push", "s_pwa", "Notification", "dashed")

    by_tenant: dict[str, list[str]] = {}
    for j in js:
        tenants = j["tenant"] if isinstance(j["tenant"], list) else [j["tenant"]]
        leaf = ", ".join(j["_leaves"]) or "no alert"
        for t in tenants:
            by_tenant.setdefault(t, []).append(f"{j['id']}: {leaf}")

    def roles_on(server: str) -> str:
        return ", ".join(r for r, v in roles.items() if v.get("mcp") in (server, "both"))

    cards = [
        {"dot": "cyan", "title": "WPCG journeys and their leaves", "items": by_tenant.get("wpcg", [])},
        {"dot": "violet", "title": "P&C journeys and their leaves", "items": by_tenant.get("pnc", [])},
        {"dot": "rose", "title": "Tenancy and role-based access",
         "items": [f"{s['route']}: {roles_on(k)}" for k, s in servers.items()]
         + ["visitor: website, app, chatbot; no MCP", "An item is P&C's only when tagged pnc (R-T3)"]},
        {"dot": "emerald", "title": "Alert kinds per tenant",
         "items": [f"{t}: {', '.join(k)}" for t, k in domain["alerts"].items()]},
        {"dot": "amber", "title": "Checked in CI at each level",
         "items": ["Design: design_check.py on domain, access, contract, journeys",
                   "Implementation: PHP lint and engine unit tests",
                   "Testing: acceptance suite on the contract twin and staging",
                   "Deployment: deploy.sh with backup and rollback, staging only"]},
    ]

    views = [
        {"id": "pnc_news", "label": "P&C admin posts news", "note": "Journey pnc-publish-news ends in the news_new leaf.",
         "focus": ["a_pnc_admin", "s_pa", "x_pnc_mcp", "x_tenancy", "f_engine", "d_content", "db_wp", "d_notify", "e_push"]},
        {"id": "wpcg_deal", "label": "WPCG admin runs a deal", "note": "Journey wpcg-manage-deal: deal_new on publish; ending cancels it.",
         "focus": ["a_wpcg_admin", "s_pwa", "x_abilities", "x_tenancy", "f_engine", "d_directory", "db_wp", "d_notify"]},
        {"id": "guest_author", "label": "Member submits a guest post", "note": "Journey guest-author-submission, reviewed by the committee.",
         "focus": ["a_member", "s_pa", "x_wpcg_mcp", "x_tenancy", "f_engine", "d_submissions", "db_wp"]},
        {"id": "visitor", "label": "Visitor discovers", "note": "Journey visitor-discover: no MCP; alerts by tenant.",
         "focus": ["a_visitor", "s_site", "s_pwa", "s_chat", "e_push"]},
        {"id": "key_scope", "label": "Assistant keys stay in their tenant", "note": "R-T1 and R-T2: a key opens only its own route.",
         "focus": ["a_ai", "x_wpcg_mcp", "x_pnc_mcp", "x_tenancy"]},
    ]

    boundaries = [
        {"kind": "region", "label": "People and roles", "wraps": ["a_visitor", "a_member", "a_wpcg_admin", "a_pnc_admin", "a_ai"]},
        {"kind": "region", "label": "Interaction surfaces", "wraps": ["s_site", "s_pwa", "s_chat", "s_pa"]},
        {"kind": "security-group", "label": "Tenancy: route, role, key scope",
         "wraps": ["x_wpcg_mcp", "x_pnc_mcp", "x_abilities", "x_tenancy"]},
        {"kind": "region", "label": "Factory: contract, engine, DDD contexts",
         "wraps": ["f_contract", "f_engine", "d_content", "d_directory", "d_submissions", "d_media", "d_donations", "d_treasury", "d_notify"]},
    ]

    return {
        "schema_version": 1,
        "diagram_type": "architecture",
        "meta": {
            "title": "WPCG and P&C community operations: DDD and factory, end to end",
            "subtitle": "Journeys to contract to engine to data, exposed by PWA, chatbot and MCP per tenant and role",
            "locale": "en",
            "output": "community-ops.html",
            "quality_profile": "showcase",
            "views": views,
        },
        "layout": {"mode": "auto"},
        "components": comps,
        "boundaries": boundaries,
        "connections": C,
        "cards": cards,
    }


def render() -> str:
    return json.dumps(build(), indent=2, ensure_ascii=False) + "\n"


if __name__ == "__main__":
    text = render()
    if "--stdout" in sys.argv:
        sys.stdout.write(text)
    else:
        OUT.parent.mkdir(parents=True, exist_ok=True)
        OUT.write_text(text)
        print(f"wrote {OUT.relative_to(ROOT)}")
