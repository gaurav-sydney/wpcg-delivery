"""Writes page/index.html (the view for a phone) and out/WORKFLOWS.md (the PRD page, with the same pictures as Mermaid) from the map, its check and the pictures.
Nothing about the map is typed here but the page's own words. Run machines.py, diagrams.mjs --svg and check.py first."""
import json, html, re
from pathlib import Path
import yaml
HERE = Path(__file__).resolve().parent
D = next(d for d in (HERE.parent, HERE.parents[1] / "design/community-ops/workflows") if (d / "workflows.yaml").exists())
PAGE = (HERE / "page.html").exists()   # the phone view; in the repo only the PRD page is written
M, V, C = yaml.safe_load((D/"workflows.yaml").read_text()), yaml.safe_load((D/"view.yaml").read_text()), json.loads((D/"out/checks.json").read_text())
assert not C["faults"], C["faults"]
e = html.escape; W = {w["id"]: w for w in M["workflows"]}; T = C["tool cells"]
names = lambda i: [i] if len(V[i]) == 1 else [f"{i}-{n+1}" for n in range(len(V[i]))]
svg = lambda n: not PAGE or re.sub(r'(<svg[^>]*?) width="100%"', r"\1", (D/f"diagrams/{n}.svg").read_text())
low = lambda s: s[0].lower() + s[1:]
WHO = {"person": "The person", "committee": "Committee", "admin": "Committee, admin", "assistant": "Assistant", "system": "By itself"}
js = lambda i: [j for j in M["journeys"] if j.get("runs_on") == i]
def api(m): return [a.removeprefix("pr12:").split(" ", 1)[1] for a in m.get("api", [])]
def tool(k, m):
    c = T[k]; t = [x.removeprefix("pr12:") for x in m.get("mcp", [])]
    if c == "tool" : return t, "", "ok"
    if c == "tool in a draft": return t, "in draft PR 12", "part"
    if c == "specified": return [], f"planned, {m['mcp_plan']}", "part"
    if c == "by hand": return [], "none, on purpose", "own"
    if c == "by itself": return [], "", "own"
    return [], "missing", "miss"
def where(k, m):
    a = api(m)
    if a: return a, " (draft PR 12)" if all(x.startswith("pr12:") for x in m["api"]) else ""
    p = [c for c in m.get("code", []) if c.isupper()]
    return [], {"PROFILEPRESS": "ProfilePress", "TIDYCAL": "TidyCal", "WORDPRESS": "WordPress"}[p[0]] if p else ("inside the engine" if m["by"] == "system" and m.get("code") else "none yet")
lab = lambda w: {s["id"]: s["label"] for s in w["states"]}
def goes(w, m): return ", or ".join(lab(w)[t] for t in m["to"]) if m.get("to") else ("Stays" if m["changes"] == "value" else "Stays, a message goes out")
def rows(w):
    o = []
    for m in w["moves"]:
        k = f"{w['id']}.{m['id']}"; a, note = where(k, m); t, tn, cls = tool(k, m)
        o.append(f'<tr><td><b>{e(m["label"])}</b>{"<i>new</i>" if m["standing"]=="new" else ""}<small>{e(goes(w, m))}</small></td><td>{WHO[m["by"]]}</td><td>{"<br>".join(f"<code>{e(x)}</code>" for x in a)}{e(note)}</td><td class="{cls}{" nil" if not t and not tn else ""}">{"<br>".join(f"<code>{e(x)}</code>" for x in t)}{" " if t else ""}{e(tn)}</td></tr>')
    return "".join(o)
def tally(w):
    k = [f"{w['id']}.{m['id']}" for m in w["moves"] if m["by"] != "system"]; c = lambda *x: sum(T[i] in x for i in k)
    return len(k), c("tool"), c("tool in a draft", "specified"), c("missing"), c("by hand")
def bar(w):
    n, a, b, c, d = tally(w)
    return '<div class="bar">' + "".join(f'<span class="{x}" style="flex:{y}">{y}</span>' for x, y in (("ok", a), ("part", b), ("miss", c), ("own", d)) if y) + "</div>"
def section(w):
    pics = "".join(f"<figure>{'<figcaption>' + e(v['title']) + '</figcaption>' if v.get('title') else ''}{svg(n)}</figure>" for n, v in zip(names(w["id"]), V[w["id"]]))
    kinds = "".join(f'<li{" class=d" if x["standing"]!="runs" else ""}>{e(x["name"])}</li>' for x in w["entries"])
    return f'''<section class="band" id="{w["id"]}"><div class="in two"><div><h2>{e(w["name"])}</h2><p>Starts when {e(w["starts"])}. Ends when {e(w["ends"])}.</p><p class="q">{e(w["today"])}.</p>
<h3>What runs on it</h3><ul class="chips">{kinds}</ul><h3>{len(js(w["id"]))} journey{"s" if len(js(w["id"]))>1 else ""}</h3><ul class="list">{"".join(f"<li>{e(j['name'])}</li>" for j in js(w["id"]))}</ul></div>
<div class="p">{pics}</div></div><div class="in"><h3>{tally(w)[0]} things people or the assistant do here</h3>{bar(w)}<details><summary>Every action, its endpoint and its tool</summary><table class="stack"><thead><tr><th>Action</th><th>Who</th><th>Endpoint</th><th>MCP tool</th></tr></thead><tbody>{rows(w)}</tbody></table></details></div></section>'''
picks = "".join(f'<li><h3>{e(m["what"])}.</h3><p><b>My pick:</b> {e(low(m["pick"]))}.</p><p class="q">{e(m["costs"])}.</p></li>' for m in M["misfits"] if m["his_choice"])
rest = "".join(f'<li><b>{e(m["what"])}.</b> {e(m["pick"])}.</li>' for m in M["misfits"] if not m["his_choice"])
nm = {j["id"]: j["name"] for j in M["journeys"]}
tot = [sum(tally(w)[i] for w in W.values()) for i in range(5)]
nt = C["endpoint on main, no tool"]
ntn = [next(m["label"] for m in W[k.split(".")[0]]["moves"] if m["id"] == k.split(".")[1]) for k in nt]
if PAGE:
    P = (HERE/"page.html").read_text()
    for k, v in {"ALLPIC": svg("all"), "SECTIONS": "".join(section(w) for w in M["workflows"]), "PICKS": picks, "REST": rest, "VIEWS": "".join(f"<li>{e(nm[i])}</li>" for i in C["views"]), "SETS": "".join(f"<li>{e(nm[i])}</li>" for i in C["settings"]),
                 "NT": str(len(nt)), "NTL": "".join(f"<li>{e(x)}</li>" for x in ntn), "ON": str(C["on a workflow"]), "ALL": str(C["journeys"]), "NV": str(len(C["views"])), "NS": str(len(C["settings"])), "ACTS": str(tot[0]), "OK": str(tot[1]), "PART": str(tot[2]), "MISS": str(tot[3]), "OWN": str(tot[4]),
                 "WBAR": "".join(f'<a href="#{w["id"]}"><b>{len(js(w["id"]))}</b><span>{e(w["name"])}</span></a>' for w in M["workflows"]), "ST": str(C["states"]), "RUNS": str(C["states by standing"]["runs"]), "DRAWN": str(C["states by standing"]["drawn"]), "NEW": str(C["states by standing"]["new"]), "STEPS": str(C["steps in all"]), "READF": str(C["journeys read from a file"])}.items():
        P = P.replace("{{" + k + "}}", v)
    assert "{{" not in P, re.findall(r"\{\{\w+\}\}", P)
    (D/"page").mkdir(exist_ok=True); (D/"page/index.html").write_text(P)

# ---- the PRD page
md = lambda s: s.replace("|", "\\|")
o = [f'''# WPCG's core workflows, their states and their actions (F-126)

**Requested by:** Gaurav (owner), 31 Dec 2026. **Kind:** canonical structure. **State:** draft, a design on paper. Nothing on staging or live changes with it.

> "core workflows first and state design" · "core workflows are more for per project" · "use that generator on the same pages where you are defining those workflows and journey map in the PRD"

**Generated.** Change [`workflows.yaml`](../../design/community-ops/workflows/workflows.yaml), then follow the [README](../../design/community-ops/workflows/README.md). The pictures come from the XState machines beside it, drawn by Mermaid. A machine can also be clicked through in [Stately Sketch](https://sketch.stately.ai); tried with Wrap up the month, its labels taken out.

These are WPCG's own workflows. They are not shared with another project and they are no workflow engine: each stays where it runs today.

| Workflow | Starts when | Ends when | Journeys | States | Today |
|---|---|---|---|---|---|''']
for w in M["workflows"]: o.append(f"| [{w['name']}](#{w['name'].lower().replace(' ', '-').replace(chr(39), '')}) | {w['starts']} | {w['ends']} | {len(js(w['id']))} | {len(w['states'])} | {w['today']} |")
o.append(f"\nYellow waits for a person, pale blue is under way, navy is done, white is off the usual way.\n\n```mermaid\n{(D/'diagrams/all.mmd').read_text()}```\n")
o.append(f"## Actions, endpoints and tools\n\nOne action is one move below. The app, the website and an assistant all reach the same engine function, so they get the same rules: the app through its endpoint, an assistant through the MCP tool of that action (`/wp-json/wpcg/mcp`). People and assistants do {tot[0]} things. **{tot[1]}** have a tool on main, **{tot[2]}** are specified or in a draft, **{tot[3]}** have none, and **{tot[4]}** should have none, such as paying by card.\n\n**{len(nt)} have an endpoint on main and no tool**, so the committee can do them in the app and not through an assistant: {', '.join(low(x) for x in ntn)}.\n\n\"On main\" says the code is there. It is not a claim that it is on live. `wpcg/submit` takes four of the eight kinds: article, listing, deal and event. `wpcg/vote` takes a committee member's own vote.\n")
for w in M["workflows"]:
    o.append(f"## {w['name']}\n\nStarts when {w['starts']}. Ends when {w['ends']}. Decided by {w['who_ends_it']}.\n\n**Kinds:** " + ", ".join(x["name"] + {"runs": "", "drawn": " (drawn only)", "new": " (new)"}[x["standing"]] for x in w["entries"]) + ".\n")
    for n, v in zip(names(w["id"]), V[w["id"]]): o.append((f"**{v['title']}**\n\n" if v.get("title") else "") + f"```mermaid\n{(D/f'diagrams/{n}.mmd').read_text()}```\n")
    o.append("| State | In the engine today | Standing |\n|---|---|---|")
    for s in w["states"]: o.append(f"| {s['label']} | " + (", ".join(f"`{x}`" for x in s.get("is", [])) + (f", when {s['when']}" if s.get("when") else "") if s.get("is") else s.get("source", "")) + f" | {s['standing']} |")
    o.append("\n| Action | Who | Goes to | Endpoint | MCP tool |\n|---|---|---|---|---|")
    for m in w["moves"]:
        k = f"{w['id']}.{m['id']}"; a, note = where(k, m); t, tn, _ = tool(k, m)
        o.append("| " + " | ".join(md(x) for x in (m["label"] + (" (new)" if m["standing"] == "new" else ""), WHO[m["by"]], goes(w, m), " ".join(f"`{x}`" for x in a) + note, (" ".join(f"`{x}`" for x in t) + " " + tn).strip())) + " |")
    if w.get("looks"): o.append("\n**To look, not to change:** " + "; ".join(low(l["label"]) + " (" + (", ".join(filter(None, [f"`{l['api'].split(' ')[1]}`" if l.get("api") else "", f"`{l['mcp']}`" if l.get("mcp") else "", "planned, " + l["mcp_plan"] if l.get("mcp_plan") else ""])) or "nothing yet") + ")" for l in w["looks"]) + ".")
    o.append("")
o.append("## Where each journey sits\n\n| Journey | Who | Workflow | Its way through |\n|---|---|---|---|")
for j in M["journeys"]:
    way, last = [], None
    for x in j["steps"]:
        n, s = x.rsplit(" = ", 1); s = s.removeprefix("new ")
        if "." in s and s != last and not n.startswith("or "): way.append(lab(W[s.split(".")[0]])[s.split(".")[1]]); last = s
    o.append(f"| {j['name']} | {j['who']} | " + (W[j["runs_on"]]["name"] + "".join(f", {W[x]['name']}" for x in j.get("also", [])) if j.get("runs_on") else f"only a {j['placing']}") + f" | {' → '.join(way) if j.get('runs_on') else ''} |")
o.append("\n## What didn't fit\n\n| What | Proposal | Whose |\n|---|---|---|")
for m in M["misfits"]: o.append(f"| {m['what']} | {m['pick']}" + (f". {m['costs']}" if m.get("costs") else "") + f" | {'Gaurav, open' if m['his_choice'] else 'follows from the map'} |")
o.append("""\n## Done when\n\n| Id | Criterion |\n|---|---|\n| AC-WF1 | Every status the engine stores and every kind it takes has a place on the map, and the map names no other |\n| AC-WF2 | Each journey sits on one workflow, or is only a view or a setting, and each of its steps has a way there |\n| AC-WF3 | Each action names its endpoint and its MCP tool, or says that one is missing or stays with the person |\n| AC-WF4 | The machines and this page come out the same when they are generated again |\n| AC-WF5 | Gaurav settled the three choices marked open above |\n\nAC-WF1 to WF3 are checked by `tools/workflows/check.py`, AC-WF4 by `tools/tests/test_workflows.py`.""")
o.append(f"\n## How this was checked\n\n`tools/workflows/check.py` compares the map with the engine's stored statuses, its routes, the MCP contract, the flow files and the 32 journeys of the business view, then walks all {C['steps in all']} steps. {C['journeys read from a file']} journeys take their steps from a file of this repo; the steps of the other {C['journeys']-C['journeys read from a file']} are written for this map. No site was opened and nothing was run on staging.\n\nRead at: {'; '.join(M['read_at'])}.\n")
out = D/"out/WORKFLOWS.md" if PAGE else HERE.parents[1]/"specs/community-ops/WORKFLOWS.md"
out.write_text("\n".join(o)); print(out, len("\n".join(o)), tot)
