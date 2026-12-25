#!/usr/bin/env python3
"""Delivery memory: the facts about a delivery its code can't tell you, kept lean and checked (DELIVERY_MEMORY_V0_2).

Lives in the delivery repo at context/memory/, one YAML file per kind of fact plus MEMORY.md, the index a session loads.
What differs from one delivery to the next is data: the `memory:` block of its business.yaml (MemorySetup below, the one schema).
Standalone (pydantic, PyYAML), so a delivery repo needs no factory checkout. The context pack lists it as its memory layer.

  memory.py find <words>   what already does this job: matching facts, then functions in the code, found live
  memory.py show <id>      one fact in full
  memory.py index          rebuild MEMORY.md
  memory.py check          schema, size, privacy, dead code paths, stale index (exit 1)
  memory.py links <pages.json> [--env E]  entry points from a crawl or a site index; keeps the facts a person added
  memory.py results <results.json> --commit C --proof P   evidence from acceptance results/1
  memory.py close <closeout.yaml>  distil a finished task into memory, then purge its working notes (.work/<issue>/)
"""
from __future__ import annotations

import argparse
import fnmatch
import itertools
import json
import re
import shutil
import subprocess
import sys
from pathlib import Path
from typing import Literal

import yaml
from pydantic import BaseModel, ConfigDict, Field, ValidationError, field_validator, model_validator

INDEX_MAX = 4000        # bytes, the index's budget: about 1,000 tokens. A growing Brain shortens the index, never fails on it
CLOSEOUT_MAX = 2500     # a closeout is a distillation, not a diary
FIND_FACTS, FIND_CODE = 5, 8


class Source(BaseModel):
    """One part of a delivery's Brain, and how to read it."""
    model_config = ConfigDict(extra="forbid")
    id: str = Field(pattern=r"^[a-z][a-z0-9-]*$")
    paths: list[str] = Field(min_length=1, description="files or globs in the repository")
    repository: Literal["delivery", "brain"] = "delivery"
    read: Literal["facts", "sections", "cards"] = "facts"
    # facts: every YAML or JSON row with an id. sections: each heading of a Markdown file. cards: one item a file, its title
    # and opening lines.


class MemorySetup(BaseModel):
    """The `memory:` block of a delivery's business.yaml. Its stack and test commands stay where the factory already has
    them (the composition and the deliveries registry)."""
    model_config = ConfigDict(extra="forbid")
    sources: list[Source] = [Source(id="facts", paths=["context/memory/*.yaml"])]
    environments: list[str] = Field(default=["live"], min_length=1)   # the words for where something runs
    entry_points: list[str] = []            # the kinds of door this delivery has: page, form, email, push, tool ...
    pack_max_bytes: int = Field(default=8000, ge=2000, le=40000)
    private: dict[str, str] = {}            # what else must never be in the memory: name -> pattern

    @field_validator("private")
    @classmethod
    def patterns_compile(cls, v):
        for rx in v.values():
            re.compile(rx)
        return v

    @model_validator(mode="after")
    def once(self):
        ids = [s.id for s in self.sources]
        if len(ids) != len(set(ids)):
            raise ValueError("a source id is used twice")
        return self


STATES = ("draft", "planned", "retired")    # beside the delivery's own environments


class Fact(BaseModel):
    model_config = ConfigDict(extra="forbid")
    id: str = Field(pattern=r"^[a-z0-9][a-z0-9.-]*$")
    source: str = Field(min_length=3, description="where it was read: file, PR, page or decision, with a date")


class EntryPoint(Fact):
    label: str
    where: str                              # page or screen it sits on
    goes_to: str                            # path, or host of the outside tool
    lands_in: str = "unknown"               # where the answers end up
    job: str = ""                           # what a person uses it for
    kind: str = ""                          # one of the manifest's entry_points
    env: list[str] = []


class Capability(Fact):
    job: str                                # in the words a person would use
    does: str
    runs_on: str
    state: str                              # an environment of the manifest, or draft, planned, retired
    code: list[str] = []                    # repo paths or globs
    ref: str = ""                           # PR, issue or branch when it is not on main
    acs: list[str] = []


class Connection(Fact):
    what: str
    used_by: str
    limits: list[str] = []


class Decision(Fact):
    decided: str
    who: str
    when: str
    status: Literal["standing", "superseded", "proposed"] = "standing"


class Evidence(Fact):
    proves: str
    result: Literal["pass", "fail", "partial", "untested"]
    when: str
    proof: str                              # report, run or snapshot path


class Finding(Fact):
    conflict: str                           # what two sources say differently, or what is broken
    wins: str                               # tests and snapshots, then code, then decisions, then help text
    action: str
    issue_type: Literal["delivery", "experiment", "tech-debt"] = "tech-debt"
    status: Literal["open", "fixed"] = "open"


class Lesson(Fact):
    lesson: str
    applies_to: str


KINDS: dict[str, type[Fact]] = {
    "entry-points": EntryPoint, "capabilities": Capability, "connections": Connection, "decisions": Decision,
    "evidence": Evidence, "findings": Finding, "lessons": Lesson}
PRIVATE = {
    "an email address": re.compile(r"[\w.+-]+@[\w-]+\.[\w.-]+"),
    "a phone number": re.compile(r"(?<![\w-])(?:\+\d{1,3}|0)(?:[ ()-]{0,2}\d){8,12}(?!\d)"),
    "a key or fingerprint": re.compile(r"\b[0-9a-f]{40,}\b|sk-[A-Za-z0-9-]{12,}|AIza[\w-]{20,}"),
}
STOP = set("a an and are as at be by for from in into is it its of on or that the then this to what which who with already "
           "move make put new add something let people can be do does how where when not no all any one two use used so if has have".split())


def repo_root(start: Path) -> Path:
    for p in (start, *start.parents):
        if (p / ".git").exists():
            return p
    return start


def setup_of(root: Path, *fallbacks: Path) -> MemorySetup:
    """The delivery's own business.yaml first, then the platform's copy for a repo that has none. Neither: the defaults."""
    for folder in (root, *fallbacks):
        path = folder / "business.yaml"
        block = (yaml.safe_load(path.read_text("utf-8")) or {}).get("memory") if path.is_file() else None
        if block is not None:
            try:
                return MemorySetup.model_validate(block)
            except ValidationError as e:
                raise ValueError(f"{path}: memory: " + "; ".join(f"{'.'.join(map(str, x['loc']))} {x['msg']}" for x in e.errors())) from None
    return MemorySetup()


def load(root: Path) -> tuple[dict[str, list[Fact]], list[str]]:
    facts, errors, seen = {}, [], {}
    for kind, model in KINDS.items():
        path, facts[kind] = root / "context/memory" / f"{kind}.yaml", []
        for n, row in enumerate((yaml.safe_load(path.read_text("utf-8")) or []) if path.is_file() else []):
            try:
                fact = model.model_validate(row)
            except ValidationError as e:
                errors += [f"{kind}[{n}] {(row or {}).get('id', '?')}: {'.'.join(map(str, x['loc']))} {x['msg']}" for x in e.errors()]
                continue
            if fact.id in seen:
                errors.append(f"{fact.id} is in {seen[fact.id]} and {kind}")
            seen[fact.id] = kind
            facts[kind].append(fact)
    return facts, errors


def save(root: Path, kind: str, facts: list[Fact]) -> None:
    rows = [f.model_dump(exclude_defaults=True) for f in sorted(facts, key=lambda f: f.id)]
    path = root / "context/memory" / f"{kind}.yaml"
    path.parent.mkdir(parents=True, exist_ok=True)
    path.write_text(yaml.safe_dump(rows, sort_keys=False, allow_unicode=True, width=118) if rows else "[]\n", "utf-8")


def fit(lines: list[str], limit: int) -> list[str]:
    kept = [ln for ln, size in zip(lines, itertools.accumulate(len(x.encode()) + 1 for x in lines)) if size <= limit]
    return kept + ([f"- {len(lines) - len(kept)} more: ask `memory.py find <the job>`"] if len(kept) < len(lines) else [])


def index(facts: dict[str, list[Fact]], business: str) -> str:
    out = [f"# {business}: delivery memory", "",
           "Generated by `memory.py index`; never edit. Before building anything run `memory.py find <the job>`. "
           "Tests and snapshots win a conflict, then code, then decisions, then help text.", ""]
    if facts["capabilities"]:
        out += ["## What already does which job", ""]
        jobs = [f"- {c.job}: `{c.id}` ({c.state})" for c in facts["capabilities"] if c.state != "retired"]
        out += fit(jobs, INDEX_MAX * 5 // 10)
    outside = [e for e in facts["entry-points"] if not e.goes_to.startswith(("/", "#"))]
    if outside:
        out += ["", "## Doors that lead outside this product", ""] + fit(
            [f"- {e.label} ({e.where}): {e.goes_to} `{e.id}`" for e in outside], INDEX_MAX * 2 // 10)
    held = ", ".join(f"{k} {len(v)}" for k, v in facts.items() if v)
    failing = [e.id for e in facts["evidence"] if e.result != "pass"][:8]
    out += ["", f"Held: {held or 'nothing yet'}. Open findings: {sum(f.status == 'open' for f in facts['findings'])}. "
                f"Not proven: {', '.join(failing) or 'none'}."]
    return "\n".join(out) + "\n"


def stems(text: str) -> set[str]:
    words = re.findall(r"[a-z0-9]+", re.sub(r"([a-z])([A-Z])", r"\1 \2", text).lower().replace("_", " "))
    return {re.sub(r"(ing|ed|es|s|e)$", "", w) if len(w) > 4 else w for w in words if w not in STOP}


FUNC = re.compile(r"^\s*(?:export\s+)?(?:(?:public|private|protected|static|async|final)\s+)*(?:function|def|func)\s+(\w+)"
                  r"|^\s*(?:export\s+)?const\s+(\w+)\s*=\s*(?:async\s*)?(?:\([^)\n]*\)|\w+)(?::[^=\n]+)?\s*=>", re.M)


def code_hits(root: Path, want: set[str]) -> list[tuple[int, str]]:
    """Functions whose name or own comment matches, read from the code as it is now, so this can't go stale."""
    files = subprocess.run(["git", "-C", str(root), "ls-files", *(f"*.{x}" for x in ("php", "py", "mjs", "js", "jsx", "ts", "tsx", "rb", "go"))],
                           capture_output=True, text=True, check=False).stdout.splitlines()
    hits, seen = [], set()
    for rel in files:
        if fnmatch.fnmatch(rel, "vendor/*") or "/generated/" in rel or ".min." in rel or not (root / rel).is_file():
            continue
        text = (root / rel).read_text("utf-8", "replace")
        for m in FUNC.finditer(text):
            name = m[1] or m[2]
            above = text[:m.start()].rstrip()
            if above.endswith("*/"):
                own = above.rsplit("/*", 1)[-1].splitlines()[-6:]
            else:                                              # only the run of comment lines right above it
                own = []
                for ln in reversed(above.splitlines()[-6:]):
                    if not ln.lstrip().startswith(("//", "#")):
                        break
                    own.insert(0, ln)
            note = " ".join(re.sub(r"^\s*(/\*\*?|\*/|\*|//|#)\s?|\*/$", "", ln).strip() for ln in own).strip()
            score = 2 * len(want & stems(name)) + len(want & stems(note))
            if score >= 2 and (name, note) not in seen:      # a copied file is one answer, not two
                seen.add((name, note))
                hits.append((score, f"{rel}:{text.count(chr(10), 0, m.start(1 if m[1] else 2)) + 1} {name}()" + (f"  {note[:150]}" if note else "")))
    return sorted(hits, key=lambda h: (-h[0], h[1]))


def find(root: Path, words: str) -> str:
    want, facts = stems(words), load(root)[0]
    scored = []
    for kind, rows in facts.items():
        for f in rows:
            d = f.model_dump(exclude_defaults=True)
            n = 3 * len(want & stems(d.get("job", "") + " " + d.get("label", ""))) + len(want & stems(json.dumps(d)))
            if n:
                scored.append((n, kind, {k: v for k, v in d.items() if k != "source"}))
    scored.sort(key=lambda s: (-s[0], s[1], s[2]["id"]))
    for kind in ("decisions", "findings"):      # the best decision and the best known conflict always get a line
        best = next((s for s in scored if s[1] == kind and s[2].get("status") not in ("fixed", "superseded")), None)
        if best and best not in scored[:FIND_FACTS]:
            scored.remove(best)
            scored.insert(FIND_FACTS - (2 if kind == "decisions" else 1), best)
    out = ["Facts:"] + [f"- [{k}] " + "; ".join(f"{a}: {', '.join(b) if isinstance(b, list) else b}" for a, b in d.items())
                        for _, k, d in scored[:FIND_FACTS]] if scored else ["Facts: none. Nothing recorded does this job."]
    code = code_hits(root, want)[:FIND_CODE]
    return "\n".join(out + ["Code:"] + ([f"- {c}" for _, c in code] or ["- none"]))


def check(root: Path, business: str) -> list[str]:
    facts, errors = load(root)
    setup = setup_of(root)
    text = index(facts, business)
    for c in facts["capabilities"]:
        if c.state not in (*setup.environments, *STATES):
            errors.append(f"{c.id}: state {c.state!r} is not one of {', '.join((*setup.environments, *STATES))}")
    for e in facts["entry-points"]:
        errors += [f"{e.id}: env {x!r} is not one of {', '.join(setup.environments)}" for x in e.env if x not in setup.environments]
        if e.kind and e.kind not in setup.entry_points:
            errors.append(f"{e.id}: kind {e.kind!r} is not one of the manifest's entry_points")
    path = root / "context/memory/MEMORY.md"
    if not path.is_file() or path.read_text("utf-8") != text:
        errors.append("MEMORY.md is stale: run memory.py index")
    for kind in KINDS:
        p = root / "context/memory" / f"{kind}.yaml"
        for what, rx in {**PRIVATE, **{k: re.compile(v, re.I) for k, v in setup.private.items()}}.items():
            errors += [f"{kind}.yaml holds {what}" for _ in rx.findall(p.read_text("utf-8") if p.is_file() else "")[:1]]
    errors += [x for x, unmerged in dead_paths(root, facts) if not unmerged]
    return errors


def dead_paths(root: Path, facts: dict[str, list[Fact]]) -> list[tuple[str, bool]]:
    """Code a fact points at that isn't here; expected (True) while its PR or branch is unmerged."""
    return [(f"{c.id}: no file at {g}" + (f" (still on {c.ref}?)" if c.ref else ""), bool(c.ref))
            for c in facts["capabilities"] for g in c.code if not any(root.glob(g))]


def links(root: Path, pages: list[dict], env: str, source: str) -> tuple[int, int]:
    """pages: [{page, links: [{text, href}]}]. Same label on the same page is the same door; a person's words are kept."""
    known = {f.id: f for f in load(root)[0]["entry-points"]}
    added = 0
    for page in pages:
        for ln in page["links"]:
            label = re.sub(r"[^\w' &-]", "", ln["text"]).strip()
            ident = re.sub(r"[^a-z0-9]+", "-", f"{page['page'].strip('/') or 'home'} {label}".lower()).strip("-")[:70]
            old = known.get(ident)
            added += old is None
            envs = sorted(set((old.env if old else []) + [env]))
            known[ident] = EntryPoint(id=ident, label=label, where=page["page"], goes_to=ln["href"], env=envs, source=source,
                                      lands_in=old.lands_in if old else "unknown", job=old.job if old else "",
                                      kind=old.kind if old else "")
    save(root, "entry-points", list(known.values()))
    return added, len(known)


def results(root: Path, report: dict, commit: str, proof: str) -> int:
    """fractedge.acceptance.results/1 rows, one fact per feature; the newest run replaces the one before."""
    rows: dict[str, list[str]] = {}
    for s in report.get("scenarios") or report.get("results") or []:
        rows.setdefault(str(s.get("feature") or "all"), []).append(str(s.get("status") or s.get("result")))
    kept = {f.id: f for f in load(root)[0]["evidence"]}
    for feature, got in rows.items():
        ok = sum(g in ("pass", "passed") for g in got)
        ident = "ev." + re.sub(r"[^a-z0-9]+", "-", Path(feature).stem.lower()).strip("-")
        kept[ident] = Evidence(id=ident, proves=f"{feature}: {ok} of {len(got)} scenarios", proof=proof, source=f"commit {commit}",
                               result="pass" if ok == len(got) else "partial" if ok else "fail", when=str(report.get("finished_at") or report.get("generated_at") or "unknown")[:10])
    save(root, "evidence", list(kept.values()))
    return len(rows)


def close(root: Path, path: Path, business: str) -> list[str]:
    """closeout.yaml: {issue, facts: {kind: [...]}, retire: [ids]}. Nothing is purged unless the memory still checks."""
    raw = path.read_text("utf-8")
    if len(raw.encode()) > CLOSEOUT_MAX:
        return [f"closeout is {len(raw.encode())} bytes, over {CLOSEOUT_MAX}: keep the decision, new state, proof and lesson"]
    doc = yaml.safe_load(raw) or {}
    given = doc.get("facts") or {}
    if set(given) - set(KINDS) or not isinstance(doc.get("issue"), int):
        return [f"closeout needs issue (a number) and facts under {', '.join(KINDS)}"]
    if not given.get("evidence"):
        return ["a closeout needs at least one evidence fact: what proves the new state"]
    before = {k: (root / "context/memory" / f"{k}.yaml") for k in KINDS}
    backup = {k: p.read_text("utf-8") if p.is_file() else None for k, p in before.items()}
    try:
        facts, _ = load(root)
        for kind in KINDS:
            rows = {f.id: f for f in facts[kind] if f.id not in (doc.get("retire") or [])}
            rows.update({f.id: f for f in (KINDS[kind].model_validate(r) for r in given.get(kind) or [])})
            save(root, kind, list(rows.values()))
        write_index(root, business)
        errors = check(root, business)
    except ValidationError as e:
        errors = [str(x["loc"]) + " " + x["msg"] for x in e.errors()]
    if errors:
        for k, p in before.items():
            p.write_text(backup[k], "utf-8") if backup[k] is not None else p.unlink(missing_ok=True)
        write_index(root, business)
        return errors
    work = root / ".work" / str(doc["issue"])
    if work.is_dir():
        shutil.rmtree(work)
    return []


def write_index(root: Path, business: str) -> None:
    (root / "context/memory/MEMORY.md").write_text(index(load(root)[0], business), "utf-8")


def main(argv: list[str] | None = None) -> int:
    p = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    p.add_argument("command", choices=("find", "show", "index", "check", "links", "results", "close"))
    p.add_argument("args", nargs="*")
    p.add_argument("--root", type=Path)
    p.add_argument("--env", default="live", help="one of the manifest's environments")
    p.add_argument("--source", default="crawl")
    p.add_argument("--commit", default="unknown")
    p.add_argument("--proof", default="unknown")
    a = p.parse_args(argv)
    root = (a.root or repo_root(Path.cwd())).resolve()
    manifest = root / "business.yaml"
    business = str((yaml.safe_load(manifest.read_text("utf-8")) or {}).get("business") if manifest.is_file() else root.name)
    errors: list[str] = []
    if a.command == "find":
        print(find(root, " ".join(a.args)))
    elif a.command == "show":
        hit = [(k, f) for k, rows in load(root)[0].items() for f in rows if f.id in a.args]
        print("\n".join(f"[{k}]\n{yaml.safe_dump(f.model_dump(exclude_defaults=True), sort_keys=False, allow_unicode=True)}" for k, f in hit) or "no such id")
    elif a.command == "index":
        errors = load(root)[1]
        write_index(root, business)
    elif a.command == "links":
        print("%d new, %d entry points" % links(root, json.loads(Path(a.args[0]).read_text("utf-8")), a.env, a.source))
        write_index(root, business)
    elif a.command == "results":
        print(results(root, json.loads(Path(a.args[0]).read_text("utf-8")), a.commit, a.proof), "features")
        write_index(root, business)
    elif a.command == "close":
        errors = close(root, Path(a.args[0]), business)
        print("CLOSED: distilled into memory, working notes purged" if not errors else "NOT CLOSED: nothing changed")
    else:
        errors = check(root, business)
        print("MEMORY_OK" if not errors else "MEMORY_FAIL")
        print("".join(f"  note  {x}\n" for x, unmerged in dead_paths(root, load(root)[0]) if unmerged), end="")
    print("\n".join(f"  {e}" for e in errors), end="\n" if errors else "")
    return 1 if errors else 0


if __name__ == "__main__":
    raise SystemExit(main())
