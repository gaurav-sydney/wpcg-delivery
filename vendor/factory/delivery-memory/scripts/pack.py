#!/usr/bin/env python3
"""Distil a delivery's Brain into the pack one build needs, and learn from how that build went (BUILD_PACK_V0_1).

The Brain keeps everything: facts, specs, runbooks, generated state. A pack is distilled from it for one issue, inside the
delivery's limit, and thrown away when the build closes. Which parts are the Brain is the delivery's manifest (memory.py,
MemorySetup). No model call and no clock in the pack, so the same Brain, issue and record give the same bytes.

  distil   rank every item of the Brain against the issue, fill the limit from the top, name what was left out
  close    from the session's log (stream-json): which items it used, what it had to look for, tokens, steps, rework;
           one line in the Brain at state/usage/<delivery>.jsonl, which ranks the next pack; the pack is deleted
  loops    tokens and rework per version of the rules below, so that a change to them can be judged

The factory runs it: `configuration.py session | close | loops`. In a repo on its own:
  pack.py distil <issue.json> --brain DIR    pack.py close <number> --brain DIR [--log FILE ...]    pack.py loops --brain DIR
"""
from __future__ import annotations

import argparse
import datetime as dt
import fnmatch
import glob
import hashlib
import json
import math
import re
import shlex
import subprocess
import sys
from collections import Counter
from pathlib import Path
from statistics import median

import yaml

sys.path.insert(0, str(Path(__file__).resolve().parent))
import memory  # noqa: E402

# The distilling rules. Change one, raise the version: `loops` then compares the builds before and after.
RULES = {"version": 1, "title": 3.0, "body": 1.0, "named_file": 2.0, "min_share": 0.3, "per_file": 4, "line": 320, "code": 5, "left_out": 12}
ENOUGH = 5            # builds per version before a comparison says anything
SEARCH = re.compile(r"(?:^|[|;&(]\s*)(?:git\s+grep|grep|rg|ugrep|find|fd|ls|tree)\b")
NAMED = re.compile(r"[\w.@-]+(?:/[\w.@-]+)+|[\w-]+\.[a-z]{2,5}\b")
ALWAYS = re.compile(r"(^|/)(README|AGENTS|CLAUDE|CHANGELOG|MEMORY)\.md$|(^|/)(package(-lock)?\.json|business\.yaml)$")


def _git(root: Path, *args: str) -> list[str]:
    r = subprocess.run(["git", "-C", str(root), *args], capture_output=True, text=True, check=False)
    return r.stdout.splitlines() if r.returncode == 0 else []


def _short(text: str, n: int) -> str:
    text = re.sub(r"\s+", " ", re.sub(r"\[([^\]]*)\]\([^)]*\)", r"\1", text)).strip()
    return text if len(text) <= n else text[:n].rsplit(" ", 1)[0] + " ..."


# ---------------------------------------------------------------- reading the Brain

def _rows(node, trail="") -> list[tuple[str, dict]]:
    """Every mapping with an id, at any depth, with the list it sits in."""
    out = []
    if isinstance(node, dict):
        if isinstance(node.get("id"), str) and trail:
            return [(trail, node)]
        for k, v in node.items():
            out += _rows(v, str(k))
    elif isinstance(node, list):
        for v in node:
            out += _rows(v, trail or "rows")
    return out


def _strings(node) -> list[str]:
    if isinstance(node, dict):
        return [s for v in node.values() for s in _strings(v)]
    if isinstance(node, list):
        return [s for v in node for s in _strings(v)]
    return [node] if isinstance(node, str) else []


def _facts(text: str, stem: str) -> list[dict]:
    out = []
    for kind, row in _rows(yaml.safe_load(text)):
        if row.get("status") in ("superseded", "fixed") or row.get("state") == "retired":
            continue
        said = "; ".join(f"{k}: {', '.join(map(str, v)) if isinstance(v, list) else v}" for k, v in row.items()
                         if k not in ("id", "source") and v not in ("", [], None) and not isinstance(v, dict))
        out.append({"id": row["id"], "kind": kind if kind != "rows" else stem, "text": json.dumps(row, ensure_ascii=False, default=str),
                    "say": said, "points": _strings(row)})
    return out


def _sections(text: str, stem: str) -> list[dict]:
    out, title, body = [], None, []

    def done():
        if title and "".join(body).strip():
            out.append({"id": f"{stem}#{re.sub(r'[^a-z0-9]+', '-', title.lower()).strip('-')}", "kind": "section",
                        "text": title + "\n" + "\n".join(body)[:3000], "say": f"{title}: " + " ".join(body), "points": []})
    fenced = False
    for line in text.splitlines():
        fenced ^= line.lstrip().startswith("```")
        m = None if fenced else re.match(r"^#{2,3}\s+(.*)$", line)
        if m:
            done()
            title, body = m.group(1).strip(), []
        elif title:
            body.append(line)
    done()
    return out


def _card(text: str, stem: str) -> dict:
    lines = [ln.strip() for ln in text.splitlines() if ln.strip()]
    title = next((re.sub(r"^(#+|Feature:|title:)\s*", "", ln) for ln in lines if re.match(r"#+\s|Feature:|title:", ln)), stem)
    m = re.search(r'"title":\s*"([^"]+)"', text) if text.lstrip().startswith("{") else None
    title = m.group(1) if m else title
    # A line of labels ("Requester: x · Kind: y") says who and when, not what.
    prose = " ".join(ln for ln in lines if not re.match(r"[#|{}\[\]`\"-]", ln) and ln.count(" · ") < 2)
    return {"id": stem, "kind": "file", "text": title + "\n" + text[:3000], "say": f"{title}: {prose}", "points": []}


def read_brain(setup: "memory.MemorySetup", roots: dict[str, Path | None], notes: list[str]) -> list[dict]:
    files = {k: set(_git(v, "ls-files", "--cached", "--others", "--exclude-standard")) if v else set() for k, v in roots.items()}
    items = []
    for src in setup.sources:
        root = roots.get(src.repository)
        found = sorted({f for g in src.paths for f in (glob.glob(g, root_dir=root, recursive=True) if root else [])})
        if not found:
            notes.append(f"nothing at {src.repository}:{', '.join(src.paths)} ({src.id})")
        for rel in found:
            path = root / rel
            if not path.is_file() or path.name == "MEMORY.md":
                continue
            text, stem = path.read_text("utf-8", "replace"), path.name.split(".")[0]
            if src.read == "sections":              # many folders hold a file of the same name
                stem = f"{path.parent.name}/{stem}" if path.parent != root else stem
            try:
                rows = _facts(text, stem) if src.read == "facts" else _sections(text, stem) if src.read == "sections" else [_card(text, stem)]
            except yaml.YAMLError:
                notes.append(f"{rel} is not readable as {src.read}")
                continue
            for r in rows:
                own = [] if src.read == "facts" or src.repository != "delivery" else [rel]
                points = {p for p in r.pop("points") if p in files["delivery"] or (any(c in p for c in "*?") and "/" in p)
                          or (p.endswith("/") and any(f.startswith(p) for f in files["delivery"]))}
                items.append({**r, "id": f"{src.id}:{r['id']}", "points": sorted(points | set(own)),
                              "from": f"{src.repository}:{rel}"})
    seen = Counter()
    for i in items:                       # two rows can share an id (a spec numbered twice): both stay, told apart
        seen[i["id"]] += 1
        if seen[i["id"]] > 1:
            i["id"] += f"~{seen[i['id']]}"
    return items


# ---------------------------------------------------------------- what earlier builds taught

def usage_path(brain: Path, business: str) -> Path:
    return brain / "state/usage" / f"{business}.jsonl"


def usage(brain: Path | None, business: str) -> list[dict]:
    path = usage_path(brain, business) if brain else None
    return [json.loads(ln) for ln in path.read_text("utf-8").splitlines() if ln.strip()] if path and path.is_file() else []


def factor(used: int, unused: int) -> float:
    """1 with no record; 1.33 after one use, 0.67 after one time carried for nothing; never 0, so nothing drops out."""
    return (2 + 2 * used) / (2 + used + unused)


# ---------------------------------------------------------------- distil

def covers(points: list[str], path: str) -> bool:
    return any(path == p or (p.endswith("/") and path.startswith(p)) or fnmatch.fnmatch(path, p) for p in points)


def rank(items: list[dict], issue: dict, rows: list[dict]) -> list[dict]:
    """Rare words shared with the issue, its title counting most; files the issue names; what earlier builds showed."""
    title, body = memory.stems(issue["title"]), memory.stems(issue.get("body") or "")
    want = {w: RULES["body"] for w in body} | {w: RULES["title"] for w in title}
    words = [memory.stems(i["text"]) for i in items]
    df = Counter(w for ws in words for w in ws & want.keys())
    mean = sum(map(len, words)) / max(len(words), 1) or 1
    named = NAMED.findall(issue.get("body") or "")
    used, unused = Counter(x for r in rows for x in r.get("used") or []), Counter(x for r in rows for x in r.get("unused") or [])
    out = []
    for i, ws in zip(items, words):
        score = sum(want[w] * math.log(1 + len(items) / df[w]) for w in ws & want.keys()) / (0.6 + 0.4 * len(ws) / mean)
        if i["points"] and any(covers(i["points"], n) for n in named):
            score *= RULES["named_file"]
        out.append({**i, "score": round(score * factor(used[i["id"]], unused[i["id"]]), 3)})
    return sorted(out, key=lambda i: (-i["score"], i["id"]))


def looked_for(rows: list[dict], files: set[str]) -> list[dict]:
    """A file an earlier build had to look for becomes an item, described by the stories that needed it."""
    why: dict[str, list[dict]] = {}
    for r in rows:
        for p in r.get("searched") or []:
            if p in files:
                why.setdefault(p, []).append(r)
    return [{"id": f"seen:{p}", "kind": "looked for", "points": [p], "from": f"delivery:{p}",
             "text": p.replace("/", " ") + " " + " ".join(r.get("title") or "" for r in rs),
             "say": f"needed by {', '.join('#' + str(r['issue']) for r in rs)}: {_short(rs[-1].get('title') or '', 90)}"}
            for p, rs in sorted(why.items())]


def distil(business: str, root: Path, brain: Path | None, issue: dict, setup: "memory.MemorySetup | None" = None,
           facts: list[str] | None = None) -> dict:
    """The pack for one issue ({number, title, body}), in memory. `facts`: lines the caller adds on top (stack, tests)."""
    setup, notes = setup or memory.setup_of(root), []
    rows = usage(brain, business)
    items = read_brain(setup, {"delivery": root, "brain": brain}, notes)
    items += looked_for(rows, set(_git(root, "ls-files")))
    ranked = rank(items, issue, rows)
    code = [c for _, c in memory.code_hits(root, memory.stems(issue["title"]))[:RULES["code"]]]
    best = ranked[min(2, len(ranked) - 1)]["score"] if ranked else 0      # the third: one perfect match mustn't empty the pack
    head = [f"# Build pack: {business} #{issue['number']} {_short(issue['title'], 100)}", "",
            f"Distilled from the Brain for this build only (rules {RULES['version']}). Never edit it; the Brain is where things are "
            "written down, and this file goes when the build closes.", "", *(f"- {f}" for f in facts or []), "",
            "## What already does this job?", "", "Say it in one line before building: extend it, point to it, or build new because ... "
            "Closest functions in the code now:", "", *([f"- {_short(c, 200)}" for c in code] or ["- none found"]), "", "## From the Brain", ""]
    loaded, left, held, room = [], [], Counter(), setup.pack_max_bytes - len("\n".join(head).encode()) - 60 * RULES["left_out"] - 260
    for i in ranked:
        line = f"- [{i['kind']}] `{i['id'].split(':', 1)[1]}` {_short(i['say'], RULES['line'])} ({i['from']})"
        size = len(line.encode()) + 1
        own = i["kind"] == "section"                 # sections of one file crowd out everything else; rows of facts don't
        keep = {"id": i["id"], "from": i["from"], "points": i["points"], "score": i["score"], "bytes": size}
        if not i["score"] or i["score"] < RULES["min_share"] * best:
            left.append({**keep, "why": "little in common"})
        elif own and held[i["from"]] >= RULES["per_file"]:
            left.append({**keep, "why": "enough from its file"})
        elif size > room:
            left.append({**keep, "why": "no room"})
        else:
            room -= size
            held[i["from"]] += 1
            loaded.append({**keep, "line": line})
    shown = [f"- `{_short(x['id'], 40)}`: {x['why']}" for x in left[:RULES["left_out"]]]
    text = "\n".join([*head, *([x["line"] for x in loaded] or ["- nothing matches: ask the code and the product itself first"]), "",
                      "## Left out", "", f"{len(left)} more items are in the Brain" + (", nearest first:" if left else "."), "", *shown]).rstrip() + "\n"
    if len(text.encode()) > setup.pack_max_bytes:
        raise ValueError(f"the pack is {len(text.encode())} bytes, over its limit of {setup.pack_max_bytes}")
    return {"business": business, "issue": issue["number"], "title": issue["title"], "rules": RULES["version"], "text": text,
            "named": NAMED.findall(issue.get("body") or ""), "max_bytes": setup.pack_max_bytes, "notes": notes, "left_out": left,
            "loaded": [{k: v for k, v in x.items() if k != "line"} for x in loaded]}


def folder(out: Path, business: str) -> Path:
    return out / f"{business}.build"


def write(p: dict, out: Path) -> dict:
    where = folder(out, p["business"])
    where.mkdir(parents=True, exist_ok=True)
    path = where / f"{p['issue']}.md"
    path.write_text(p["text"], "utf-8")
    lock = {k: v for k, v in p.items() if k not in ("text", "left_out", "notes")}
    lock |= {"sha256": hashlib.sha256(p["text"].encode()).hexdigest(), "bytes": len(p["text"].encode()), "left_out": len(p["left_out"])}
    (where / f"{p['issue']}.lock.json").write_text(json.dumps(lock, indent=1, sort_keys=True) + "\n", "utf-8")
    return {**p, "path": path}


# ---------------------------------------------------------------- close

def _in_repo(token: str, files: set[str]) -> str | None:
    """The repo file a path names, wherever the checkout is: the longest tail of it that exists."""
    parts = token.strip("'\"`,;:()").split("/")
    return next((t for n in range(len(parts)) if (t := "/".join(parts[n:])) in files and (n < len(parts) - 1 or len(parts) == 1)), None)


def read_logs(logs: list[Path], files: set[str]) -> dict:
    """What a session did, from its stream-json log. A resumed session's cost is cumulative, its tokens are per run."""
    touched, said, steps, searches, peak = [], [], 0, 0, 0
    tokens, cost, turns = Counter(), {}, 0
    for n, log in enumerate(logs):
        for line in log.read_text("utf-8", "replace").splitlines():
            try:
                e = json.loads(line)
            except json.JSONDecodeError:
                continue
            if not isinstance(e, dict):
                continue
            msg = e.get("message") if isinstance(e.get("message"), dict) else {}
            if e.get("type") == "assistant":
                u = msg.get("usage") or {}
                peak = max(peak, sum(int(u.get(k) or 0) for k in ("input_tokens", "cache_read_input_tokens", "cache_creation_input_tokens")))
                for c in msg.get("content") or []:
                    if not isinstance(c, dict) or c.get("type") != "tool_use":
                        continue
                    steps += 1
                    given = c.get("input") or {}
                    command = str(given.get("command") or "")
                    said.append(json.dumps(given))
                    searches += c.get("name") in ("Grep", "Glob") or bool(SEARCH.search(command))
                    try:
                        words = shlex.split(command)
                    except ValueError:
                        words = command.split()
                    for t in [str(given.get("file_path") or given.get("notebook_path") or ""), *words]:
                        hit = _in_repo(t, files) if t else None
                        if hit and hit not in touched:
                            touched.append(hit)
            elif e.get("type") == "result":
                u = e.get("usage") or {}
                for k, name in (("input_tokens", "input"), ("output_tokens", "output"), ("cache_read_input_tokens", "cache_read"),
                                ("cache_creation_input_tokens", "cache_write")):
                    tokens[name] += int(u.get(k) or 0)
                cost[e.get("session_id") or f"run-{n}"] = float(e.get("total_cost_usd") or 0)
                turns += int(e.get("num_turns") or 0)
    return {"touched": touched, "said": "\n".join(said), "steps": steps, "searches": searches, "peak_context": peak,
            "tokens": dict(tokens) if tokens else None, "cost_usd": round(sum(cost.values()), 4) if cost else None}


def close(business: str, root: Path, brain: Path, number: int, out: Path, logs: list[Path], rework: int | None = None) -> dict:
    """Record how the pack served its build, then delete it. The record holds ids, paths and counts, never a command's text."""
    where = folder(out, business)
    lock_path, path = where / f"{number}.lock.json", where / f"{number}.md"
    if not lock_path.is_file():
        raise ValueError(f"no pack for #{number} at {where}: distil it at the start, close it once")
    lock, notes = json.loads(lock_path.read_text("utf-8")), []
    if not path.is_file() or hashlib.sha256(path.read_bytes()).hexdigest() != lock["sha256"]:
        notes.append("the pack was edited by hand or removed: put what was added in the Brain")
    row = {"v": 1, "issue": number, "title": lock["title"], "rules": lock["rules"], "pack_bytes": lock["bytes"],
           "loaded": len(lock["loaded"]), "left_out": lock["left_out"], "at": dt.datetime.now(dt.timezone.utc).isoformat(timespec="seconds"),
           "used": None, "unused": None, "cant_tell": None, "searched": None, "searches": None, "steps": None, "tokens": None,
           "cost_usd": None, "peak_context": None, "rework": rework if rework is not None else (len(logs) - 1 if logs else None)}
    if logs:
        did = read_logs(logs, set(_git(root, "ls-files", "--cached", "--others", "--exclude-standard")))
        used = [i["id"] for i in lock["loaded"] if any(covers(i["points"], t) for t in did["touched"])
                or f"show {i['id'].split(':', 1)[1]}" in did["said"]]
        unused = [i["id"] for i in lock["loaded"] if i["points"] and i["id"] not in used]
        known = [p for i in lock["loaded"] for p in i["points"]] + lock["named"]
        row |= {k: did[k] for k in ("steps", "searches", "tokens", "cost_usd", "peak_context")}
        row |= {"used": used, "unused": unused, "cant_tell": [i["id"] for i in lock["loaded"] if i["id"] not in used + unused],
                "searched": [t for t in did["touched"] if not covers(known, t) and not ALWAYS.search(t)][:20]}
        if row["tokens"] is None:
            notes.append("the log has no result line: tokens unknown")
    else:
        notes.append("no session log: what was used, and the tokens, can't be told")
    row["note"] = "; ".join(notes)
    path_out = usage_path(brain, business)
    path_out.parent.mkdir(parents=True, exist_ok=True)
    with path_out.open("a", encoding="utf-8") as f:
        f.write(json.dumps(row, sort_keys=True, ensure_ascii=False) + "\n")
    path.unlink(missing_ok=True)
    lock_path.unlink()
    return row


# ---------------------------------------------------------------- across cycles

def loops(business: str, brain: Path) -> str:
    rows, out = usage(brain, business), []
    by = {v: [r for r in rows if r["rules"] == v] for v in sorted({r["rules"] for r in rows})}

    def mid(values):
        values = [v for v in values if v is not None]
        return f"{median(values):g}" if values else "unknown"
    for v, rs in by.items():
        told = [r for r in rs if r.get("used") is not None]
        hit = sum(len(r["used"]) for r in told), sum(len(r["used"]) + len(r["unused"]) for r in told)
        out.append(f"rules {v}: {len(rs)} builds; median tokens {mid(sum(r['tokens'].values()) if r.get('tokens') else None for r in rs)}, "
                   f"rework {mid(r.get('rework') for r in rs)}, steps {mid(r.get('steps') for r in rs)}; "
                   f"used {hit[0]} of {hit[1]} items that can be told; looked for {mid(len(r['searched']) for r in told)} files a build")
    if not out:
        return f"{business}: no build closed yet"
    if len(by) > 1 and min(map(len, by.values())) < ENOUGH:
        out.append(f"too few builds to compare versions: {ENOUGH} each before a difference means anything")
    missed = Counter(p for r in rows for p in r.get("searched") or [])
    idle = Counter(x for r in rows for x in r.get("unused") or [])
    idle -= Counter({x: 10**6 for r in rows for x in r.get("used") or []})
    out += [f"looked for most: {', '.join(f'{p} ({n})' for p, n in missed.most_common(5))}"] if missed else []
    out += [f"carried and never used: {', '.join(f'{p} ({n})' for p, n in idle.most_common(5))}"] if idle else []
    return "\n".join([f"{business}: {len(rows)} builds closed", *(f"- {x}" for x in out)])


def main(argv: list[str] | None = None) -> int:
    p = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    p.add_argument("command", choices=("distil", "close", "loops"))
    p.add_argument("arg", nargs="?")
    p.add_argument("--root", type=Path)
    p.add_argument("--brain", type=Path, required=True)
    p.add_argument("--out", type=Path)
    p.add_argument("--log", type=Path, nargs="*", default=[])
    p.add_argument("--rework", type=int)
    a = p.parse_args(argv)
    root = (a.root or memory.repo_root(Path.cwd())).resolve()
    manifest = root / "business.yaml"
    business = str((yaml.safe_load(manifest.read_text("utf-8")) or {}).get("business") if manifest.is_file() else root.name)
    out = a.out or root / ".factory/context"
    try:
        if a.command == "distil":
            print(said(write(distil(business, root, a.brain, json.loads(Path(a.arg).read_text("utf-8"))), out)))
        elif a.command == "close":
            print(json.dumps(close(business, root, a.brain, int(a.arg), out, a.log, a.rework), indent=1, ensure_ascii=False))
        else:
            print(loops(business, a.brain))
    except ValueError as e:
        print(f"ERROR {e}")
        return 1
    return 0


def said(r: dict) -> str:
    left = r["left_out"]
    return "\n".join([f"pack {r['path']}: {len(r['text'].encode())} of {r['max_bytes']} bytes, {len(r['loaded'])} items",
                      f"left out {len(left)}" + (": " + ", ".join(f"{x['id']} ({x['why']})" for x in left[:RULES['left_out']]) if left else ""),
                      *(f"note {n}" for n in r["notes"])])


if __name__ == "__main__":
    raise SystemExit(main())
