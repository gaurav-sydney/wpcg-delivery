"""Checks workflows.yaml against WPCG's own files, then walks every journey. Usage: check.py <wpcg-delivery clone> [<platform clone>] [--json out]
The platform clone holds the business view; without it the list of 32 journeys is taken as it stands in the map.
The clone needs origin/wpcg/listing-tiers fetched too (draft PR 12)."""
import sys, json, re, subprocess
from collections import deque
from pathlib import Path
import yaml
HERE = Path(__file__).resolve().parent
here = next(d for d in (HERE.parent, HERE.parents[1] / "design/community-ops/workflows") if (d / "workflows.yaml").exists())
args = [a for i, a in enumerate(sys.argv[1:], 1) if a != "--json" and sys.argv[i - 1] != "--json"]
R, P = Path(args[0]), Path(args[1]) if len(args) > 1 else None
M = yaml.safe_load((here / "workflows.yaml").read_text())
bad = []
no = bad.append
from linkml.validator import validate
for x in validate(M, str(here / "workflows.schema.yaml"), "Map").results: no("schema: " + x.message[:200])

W = {w["id"]: w for w in M["workflows"]}
S = {f"{w['id']}.{s['id']}": s for w in W.values() for s in w["states"]}
V = {f"{w['id']}.{m['id']}": m for w in W.values() for m in w["moves"]}
left = {l["is"] for l in M["left_out"]}
def git(*a): return subprocess.run(["git", "-C", str(R), *a], capture_output=True, text=True).stdout
engine = R / "experiments/approvals/wordpress/mu-plugins/wpcg-approvals"
photos = R / "capabilities/content/interest-to-publish/wordpress/mu-plugins/wpcg-event-photos"
php = "\n".join(p.read_text() for d in (engine, photos) for p in sorted(d.glob("*.php")))
pr12 = "\n".join(git("show", "origin/wpcg/listing-tiers:" + f) for f in git("ls-tree", "-r", "--name-only", "origin/wpcg/listing-tiers", "capabilities/directory/listing-tiers").split("\n") if f.endswith((".php", ".md")))
assert pr12, "fetch origin/wpcg/listing-tiers first"

# 1 every status the engine stores has a place, and the map names no other
eng = "\n".join(p.read_text() for p in sorted(engine.glob("*.php"))); ph = "\n".join(p.read_text() for p in sorted(photos.glob("*.php")))
stored = {"items": set(re.findall(r"'status'\s*=>\s*'([a-z_]+)'", "\n".join(l for l in eng.split("\n") if "'items'" in l or "$row" in l or "'status'       =>" in l))) | set(re.findall(r"\$item\['status'\],? ?(?:===|!==)? ?'([a-z_]+)'", eng)) | set(re.findall(r"'([a-z_]+)' (?:===|!==) \$item\['status'\]", eng)) | {"approved", "rejected"},
          "booking": set(re.findall(r"\['?booking'?\]\['state'\]\s*=\s*'([a-z]+)'|\$b\['state'\]\s*=\s*(?:wpcg_appr_is_held\( \$item \) \? '([a-z]+)' : )?'([a-z]+)'|array\( 'state' => '(waiting)'", eng)),
          "photos": set(re.findall(r"wpcg_photos_table\(\), array\( 'status' => (?:\$down \? )?'([a-z]+)'(?: : '([a-z]+)')?", ph)) | {("private", "")},
          "tier": set(re.findall(r"'state' => '([a-z_]+)'", pr12)) | {"basic", "featured"}}
stored["booking"] = {x for t in stored["booking"] for x in t if x}; stored["photos"] = {x for t in stored["photos"] for x in t if x}
assert re.search(r"\$outcome\s+= wpcg_appr_outcome", eng) and re.search(r"return '?(approved|\$)", eng + "'approved'")
mapped = {}
for k, s in S.items():
    for i in s.get("is", []): mapped.setdefault(i, []).append(k)
for t, vals in stored.items():
    for v in vals:
        if f"{t}.{v}" not in mapped and f"{t}.{v}" not in left: no(f"stored {t}.{v} has no place")
for i in mapped:
    t, v = i.split(".")
    if t in stored and v not in stored[t]: no(f"{i} isn't stored")
    if len(mapped[i]) > 1:
        for k in mapped[i]:
            if not S[k].get("when"): no(f"{k} shares {i} and has no 'when'")

# 2 every kind the engine takes is an entry
types = set(yaml.safe_load((R / "capabilities/content/interest-to-publish/entry-points.yaml").read_text())["types"])
mine = {e["type"] for e in W["publish"]["entries"] if e.get("type")}
if types != mine: no(f"kinds differ: {types ^ mine}")

# 3 code, endpoints, tools
tools = {t["id"] for t in json.loads((R / "capabilities/community-ops/tenant-admin-mcp/plugin/wpcg-community-ops/contract.json").read_text())["tools"]}
routes = {"/app/api/approvals/" + r for r in re.findall(r"case '([a-z-]+)':", (engine / "api.php").read_text())} | {"/app/api/approvals/" + r for r in re.findall(r"^\t\t'([a-z]+)'\s*=> static function \( \$method", (engine / "offers.php").read_text(), re.M)}
routes |= {"/app/api/photos/" + r for r in re.findall(r"case '([a-z-]+)':", (photos / "api.php").read_text())} | {"/wp-json/wpcg-offers/v1" + r for r in re.findall(r"register_rest_route\( 'wpcg-offers/v1', '(/[a-z]+)'", eng)} | {"/wp-json/wpcg/mcp"}
def door(k, api):
    p = api.removeprefix("pr12:").split(" ", 1)[1]
    if api.startswith("pr12:"):
        if p.split("<id>")[-1] not in pr12: no(f"{k}: {p} isn't in PR 12")
    elif p not in routes: no(f"{k}: {p} isn't a route on main")
def tool(k, t):
    if t.startswith("pr12:"):
        if t[5:] not in pr12: no(f"{k}: {t} isn't in PR 12")
    elif t not in tools: no(f"{k}: {t} isn't a tool on main")
for k, m in V.items():
    for c in m.get("code", []):
        if c.isupper(): continue
        if not re.search(r"function " + re.escape(c.removeprefix("pr12:")) + r"\(", pr12 if c.startswith("pr12:") else php): no(f"{k}: {c} isn't in the code")
    for a in m.get("api", []): door(k, a)
    for t in m.get("mcp", []): tool(k, t)
    if m["standing"] == "runs" and not (m.get("code") or m.get("mcp")): no(f"{k} says it runs and names nothing")
    if m["standing"] == "drawn" and not (m.get("source") or m.get("code") or m.get("mcp")): no(f"{k} is drawn and names no source")
for w in W.values():
    for l in w.get("looks", []):
        if l.get("api"): door(w["id"], l["api"])
        if l.get("mcp"): tool(w["id"], l["mcp"])
for k, s in S.items():
    if s["standing"] == "drawn" and not (s.get("source") or s.get("is")): no(f"{k} is drawn and names no source")
for x in [*S.items(), *V.items()]:
    src = x[1].get("source", "")
    f = src.split(" ")[0]
    if "/" in f and not ((R / f).exists() or (R / "capabilities/events" / f).exists() or (P and (P / f).exists()) or git("cat-file", "-t", "origin/wpcg/fe-211-retro-prd-specs:" + f).strip() or (R / "capabilities/directory" / f).exists()): no(f"{x[0]}: {f} isn't there")

# 4 sound: reachable, no dead end, an assistant only lands where a person looks
hands = [(h["from"], h["to"]) for h in M["hands_on"]]
for a, b in hands:
    for x in (a, b):
        if x not in S: no(f"hand-on names {x}")
for w in W.values():
    ids = {s["id"] for s in w["states"]}; ends = {s["id"] for s in w["states"] if s.get("end")}; ph_ = {s["id"]: s["phase"] for s in w["states"]}
    for m in w["moves"]:
        for x in m["from"] + m.get("to", []):
            if x != "none" and x not in ids: no(f"{w['id']}.{m['id']} names {x}")
        if bool(m.get("to")) != (m["changes"] == "state"): no(f"{w['id']}.{m['id']}: changes and to disagree")
        if len(m.get("to", [])) > 1 and len(m.get("when", [])) != len(m["to"]): no(f"{w['id']}.{m['id']}: a choice without its conditions")
        if m["by"] == "assistant" and any(ph_[t] != "needs_input" for t in m.get("to", [])): no(f"{w['id']}.{m['id']}: the assistant lands where nobody looks")
    seen, q = set(), deque(t for m in w["moves"] if "none" in m["from"] for t in m["to"])
    while q:
        s = q.popleft()
        if s in seen: continue
        seen.add(s); q += [t for m in w["moves"] if s in m["from"] for t in m.get("to", [])]
    for s in ids - seen: no(f"{w['id']}.{s} can't be reached")
    for s in ids - ends:
        if not any(s in m["from"] and m.get("to") for m in w["moves"]): no(f"{w['id']}.{s} is a dead end")
    for a, b in zip(w["path"], w["path"][1:]):
        if not any(a in m["from"] and b in m.get("to", []) for m in w["moves"]): no(f"{w['id']} path: no move {a} to {b}")

# 5 the 32 journeys of the business view are here, and each step of each source file has a place
stream = P and yaml.safe_load((P / "docs/build-plan/chat-2026-12/capability-view/streams/wpcg.yaml").read_text())
want = stream and {f"{c['id']}/{j['id']}": j for c in stream["capabilities"] for j in c["journeys"]}
J = {j["id"]: j for j in M["journeys"]}
want = want or {i: {"who": j["who"]} for i, j in J.items()}
for i in set(want) ^ set(J): no(f"journey {i} is only on one side")
def source(s):
    f, _, part = s.partition("#"); d = yaml.safe_load((R / f).read_text())
    if part: return d["journeys"][part]["steps"]
    if f.endswith("lifecycle.yaml"): return [e["trigger"] for e in d["events"]]
    if f.endswith("flow.yaml") and "states" in d: return list(d["states"])
    if "activepieces" in f: return next(x["outcomes"] for x in d["steps"] if x.get("outcomes"))
    ids = []
    def walk(x):
        if isinstance(x, dict):
            i = x.get("step_id") or x.get("id")
            if i: ids.append(i)
            for v in x.values(): walk(v)
        elif isinstance(x, list): [walk(v) for v in x]
    walk(d.get("steps") or d["value"]["modules"])
    return ids
words = {"-view", "-setting", "-rule", "-outside"}
def nxt(s):
    w, x = s.split(".")
    for m in W[w]["moves"]:
        if x in m["from"]: yield from (f"{w}.{t}" for t in m.get("to", []))
    for a, b in hands:
        if a == s: yield b
def reach(a, b, most=3):
    q, seen = deque([(a, 0)]), {a}
    while q:
        s, n = q.popleft()
        if s == b: return n
        if n < most:
            for t in nxt(s):
                if t not in seen: seen.add(t); q.append((t, n + 1))
    return None
count, far, read = {}, [], 0
for i, j in J.items():
    steps = [x.rsplit(" = ", 1) for x in j["steps"]]
    if not j["steps_from"].startswith("mine"):
        read += 1; have = [n.removeprefix("or ") for n, _ in steps]; src = source(j["steps_from"])
        if set(have) != set(src): no(f"{i}: steps differ from its file: {set(have) ^ set(src)}")
    if (j["placing"] == "workflow") != bool(j.get("runs_on")): no(f"{i}: placing and runs_on disagree")
    if i in want and want[i]["who"] != j["who"]: no(f"{i}: {j['who']} is {want[i]['who']} in the business view")
    last, before, past, on = None, None, [], set()
    for n, raw in steps:
        fresh = raw.startswith("new "); s = raw.removeprefix("new ")
        if s in words: count[s] = count.get(s, 0) + 1; continue
        if s not in S: no(f"{i} '{n}': {s} isn't a state"); continue
        count["state"] = count.get("state", 0) + 1; on.add(s.split(".")[0])
        if last and not fresh:                                  # another ending may start from any state the entry was in; the usual way goes on from the last
            r = [x for x in (reach(a, s) for a in (past if n.startswith("or ") else [last, *([before] if before else [])])) if x is not None]
            if not r: no(f"{i} '{n}': no way from {last} to {s}")
            elif min(r) > 1: far.append(f"{i} '{n}': to {s} in {min(r)} moves")
        past.append(s)
        if not n.startswith("or "): before, last = (last if fresh else None), s
    if j["placing"] == "workflow":
        if j["runs_on"] not in on: no(f"{i}: never on {j['runs_on']}")
        for x in on ^ {j["runs_on"], *j.get("also", [])}: no(f"{i}: {x} is walked or named, not both")
# 6 each of the repo's flow files is a journey here or left out for a reason
for f in (R / "design/community-ops/journeys").glob("*.flow.yaml"):
    if not any(j["steps_from"].endswith(f.name) for j in J.values()) and "flow." + f.name.split(".")[0] not in left: no(f"{f.name} has no place")

# 7 the actions table: who acts, and what stands behind it
def cell(m):
    if m["by"] == "system" and not m.get("mcp") and not m.get("api"): return "by itself"
    if m.get("by_hand"): return "by hand"
    t = m.get("mcp", [])
    if any(not x.startswith("pr12:") for x in t): return "tool"
    if t: return "tool in a draft"
    if m.get("mcp_plan"): return "specified"
    return "missing"
def end(m):
    a = m.get("api", [])
    return "main" if any(not x.startswith("pr12:") for x in a) else "draft" if a else "none"
acts = {w: {} for w in W}
for k, m in V.items():
    c = cell(m); acts[k.split(".")[0]][c] = acts[k.split(".")[0]].get(c, 0) + 1
people = [k for k, m in V.items() if m["by"] != "system"]
placed = [j for j in J.values() if j["placing"] == "workflow"]
res = {"journeys": len(J), "on a workflow": len(placed), "views": [i for i, j in J.items() if j["placing"] == "view"], "settings": [i for i, j in J.items() if j["placing"] == "setting"],
  "per workflow": {w: [j["id"] for j in placed if j["runs_on"] == w] for w in W}, "states": len(S), "states by standing": {x: sum(s["standing"] == x for s in S.values()) for x in ("runs", "drawn", "new")},
  "moves": len(V), "moves by standing": {x: sum(m["standing"] == x for m in V.values()) for x in ("runs", "drawn", "new")},
  "actions of people and assistants": len(people), "tool": {x: [k for k in people if cell(V[k]) == x] for x in ("tool", "tool in a draft", "specified", "missing", "by hand")},
  "endpoint on main, no tool": [k for k in people if end(V[k]) == "main" and cell(V[k]) == "missing"], "tool cells": {k: cell(m) for k, m in V.items()},
  "journeys read from a file": read, "steps": count, "steps in all": sum(count.values()), "more than one move in a step": far, "faults": bad}
print(json.dumps({k: v for k, v in res.items() if k != "tool cells"}, indent=1, ensure_ascii=False))
if "--json" in sys.argv: Path(sys.argv[sys.argv.index("--json") + 1]).write_text(json.dumps(res, indent=1, ensure_ascii=False))
sys.exit(1 if bad else 0)
