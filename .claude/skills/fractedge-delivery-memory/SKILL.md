---
name: fractedge-delivery-memory
description: Use at the start and the end of any story in a FRACTEDGE delivery repo that has context/memory/. Reads the lean memory, asks what already does the job, pulls only what the story needs, then distils the result and purges the working context.
---

# Delivery memory: read, ask, pull, build, distil, purge

Version: v1 (24 Dec 2026)

A delivery's memory holds what its code can't tell you: which doors people use and where they lead, what already does
which job, limits, decisions, the latest proof, and where sources disagree. It lives in the delivery repo at
`context/memory/`. The tool is `scripts/memory.py` beside this file; run it from the repo's root.

**Where it earns its cost** (measured 24 Dec 2026, `references/cost-test.md`): when planning, and when picking up an area
nobody has touched lately. On a small build whose issue and tests already point at the code it was not cheaper. So the
question in step 2 is asked for every story while it is refined to Ready; the full read and close is for work that opens
or changes a door, a capability, a limit or a decision.

## Start of a story
1. **Read** `context/memory/MEMORY.md` only (about 1,000 tokens). No other context file yet.
2. **Ask** what already does this job: `memory.py find <the job, in a person's words>`. It answers from the facts, then
   from the functions in the code as it is now. Try a second wording, once. For the door you will change, `memory.py show <id>`.
3. **Say in one line** what exists and which you do: extend it, point to it, or build new because (reason). Building new
   beside something that does the job needs an open finding or a decision that says so. A less efficient thing in use is
   tech debt: file it, don't quietly build a second one.
4. **Pull** only what the story names: its issue, its tests, the functions `find` pointed to. Read parts of files, by
   function. If you are about to read a third file whole, run `find` again instead.

## Build
Failing test first, then green (fractedge-daily-scrum). Keep scratch notes, if any, in `.work/<issue>/` (never committed).

## End of a story: distil, then purge
1. Write `.work/<issue>/closeout.yaml`, at most 2,500 bytes, only what the next developer would act differently for:
   ```yaml
   issue: 63
   facts:
     capabilities: [{id: ..., job: ..., does: ..., runs_on: ..., state: staging, code: [...], ref: "PR 1", source: "issue 63, 24 Dec 2026"}]
     decisions:    [{id: d..., decided: ..., who: ..., when: ..., source: ...}]
     evidence:     [{id: ev..., proves: ..., result: pass, when: ..., proof: ..., source: ...}]   # at least one
     findings:     []      # a conflict, or something inefficient left in place (issue_type: tech-debt)
     lessons:      []      # reusable only: would another delivery want it?
   retire: []              # ids this story made untrue
   ```
   Quote dates. A fact with an id that exists replaces it: update, don't append. No emails, phones, names, keys or host addresses.
2. `memory.py close .work/<issue>/closeout.yaml` checks it, merges it, rebuilds the index and deletes `.work/<issue>/`.
   Commit the memory in the same PR as the code. If it says NOT CLOSED, nothing changed: fix the closeout.
3. **Purge:** end the session. The next story starts in a fresh one from step 1; never carry this conversation into it.
   One measured exception: a small follow-up in the same files, straight after, while the session is still small. Restarting
   for that cost more than carrying on. Close once, after the last of them, and never stretch it to a different area.

## When sources disagree
Tests and snapshots win for what works now, then code, then decisions, then help articles. Write the conflict as a finding.

## What a finding becomes
One of three issue types, each with a template in the factory: **delivery** (do the job with the lane's current stack),
**experiment** (one question, a budget, a verdict; its code never goes live), **tech debt** (what runs works but costs more
than it should). An experiment that shows today's way is less efficient files a tech-debt issue; a delivery issue replaces it.

## Setting it up in a new delivery
Copy this folder to the repo's `.claude/skills/`. Fill the YAML files (the models at the top of `memory.py` are the format):
doors from a crawl or the chatbot's site index (`memory.py links`), evidence from the acceptance report (`memory.py results`),
the rest by hand, once. Cap it: about 25 capabilities, 25 doors, 20 decisions. Then `index` and `check`; put `check` in CI.

## Changelog
- after the test (24 Dec 2026): `find` always gives the best decision and conflict a line; the "where it earns its cost" and
  "what a finding becomes" sections. The measured runs used the version without these.
- v1 (24 Dec 2026): created from Gaurav's ask after a form was built beside one that existed.
