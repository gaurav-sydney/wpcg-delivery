---
name: fractedge-delivery-memory
description: Use when planning, starting or closing any build in a FRACTEDGE delivery repo. Asks what already does the job, keeps everything in the delivery's Brain, distils a small pack from it for each build, records what the build used, and throws the pack away.
---

# Delivery memory: the Brain keeps, the pack is distilled, the loop teaches

Version: v2 (24 Dec 2026). One master for every delivery: FRACTEDGE-platform `factory/chat-skills/fractedge-delivery-memory/`.
Nothing here names a delivery or its stack. What differs is data, in the delivery's manifest.

| | Holds | Size | Life |
|---|---|---|---|
| **Brain** | facts, decisions, proof, specs, runbooks, generated state, what builds used | no limit: nothing is deleted for being unused, it only ranks lower | permanent |
| **Pack** | what one build needs, distilled from the Brain for its issue | the delivery's limit | gone when the build closes |

**Always ask first: what already does this job?** For every story, while it is refined and again before building. Say the
answer in one line: extend it, point to it, or build new because (reason). A less efficient thing in use is tech debt: file it,
don't quietly build a second one.

## What stays together
- **Project = its Brain.** Nobody loads all of it.
- **Epic = one capability = one session.** Two stories that change the same files or data belong in one epic. If not, split them.
- **Story = its criteria, its failing tests and the files it touches.** Nothing else goes in.

## Plan a cycle
1. Put the builds in order. For each, name the files or data it changes.
2. Group the ones that share files. One session per group.
3. Mark every gap **keep** (same group, straight after: carry on in the session) or **clear** (other files, or a day later:
   close and start fresh). Write the plan on the epic: `#12 keep #14 clear #9`.
4. A session past the size limit (`session.max_context_tokens`) saves a handover and restarts, whatever the plan says:
   `factory session check`, then `factory session resume-file`.

## Each build (the harness runs these; a worker gets its pack without asking)
```bash
configuration.py session <delivery> --delivery-root <repo> --brain-root <brain> --issue <n>    # writes the pack, lists what it left out
configuration.py close   <delivery> --delivery-root <repo> --brain-root <brain> --issue <n> --log <session log> ...
```
1. **Read** the pack, then the issue and its failing tests. If something it left out looks needed, open that one source.
2. **Build** test first (fractedge-daily-scrum). Never edit the pack: a new fact goes in the Brain.
3. **Write down** in the Brain what the next developer would act differently for: `memory.py close` (below).
4. **Close.** The pack is deleted. Clear the session or keep it, as the plan says.

## Three loops
| Loop | What comes back | What it changes |
|---|---|---|
| Each build | failing tests | the code, until they pass |
| Each build's close | which items were used, not used, and what the build had to look for | the next pack: used rises, unused sinks, looked-for files are offered |
| Across cycles: `configuration.py loops <delivery>` | tokens, steps and rework per version of the distilling rules | the rules themselves, `RULES` at the top of `pack.py`: change one, raise the version |

Use is read from the session's own log, never from the agent's word. Its limits: a fact that points at no file can't be told
either way and is recorded as such, and a file counts as used when it was opened, not when it helped. With no log, close says so.
Don't judge a rules version on fewer than five builds.

## The facts a delivery writes down
In its repo at `context/memory/`: entry points, capabilities, connections, decisions, evidence, findings, lessons, one YAML file
each (the models at the top of `memory.py` are the format), and a generated index. Only what the code can't say: where a door
leads, what already does which job, limits, decisions, the latest proof, where sources disagree. A fact names its source.
A script can read the rest from the code, so leave it out.

At the end of a story write `.work/<issue>/closeout.yaml`, at most 2,500 bytes, then `memory.py close <file>`:
```yaml
issue: 63
facts:
  capabilities: [{id: ..., job: ..., does: ..., runs_on: ..., state: ..., code: [...], ref: "PR 1", source: "issue 63, 24 Dec 2026"}]
  decisions:    [{id: d..., decided: ..., who: ..., when: ..., source: ...}]
  evidence:     [{id: ev..., proves: ..., result: pass, when: ..., proof: ..., source: ...}]   # at least one
  findings:     []      # a conflict, or something inefficient left in place (issue_type: tech-debt)
  lessons:      []      # reusable only: would another delivery want it?
retire: []              # ids this story made untrue
```
It checks, merges, rebuilds the index and deletes the notes, or changes nothing. A fact with an id that exists replaces it.
No emails, phones, names, keys or host addresses. How we do things goes in a skill; what is true of the project goes here.

**When sources disagree:** tests and snapshots win for what works now, then code, then decisions, then help articles.
Write the conflict as a finding. A finding becomes one of three issue types: **delivery**, **experiment** (one question, a
budget, a verdict; its code never goes live) or **tech debt**.

## The manifest: what differs per delivery
The `memory:` block of the delivery's `business.yaml`, in its own repo, or in the platform's `delivery/<name>/` for a repo that
has none. One schema: `MemorySetup` in `memory.py`.
```yaml
memory:
  environments: [...]        # its words for where something runs
  entry_points: [...]        # its kinds of door: page, form, email, push, tool ...
  pack_max_bytes: 8000
  private: {what: pattern}   # what else must never be written down, such as national phone formats
  sources:                   # where its Brain is and how to read it: facts, sections or cards
    - {id: facts, paths: ["context/memory/*.yaml"], read: facts}
```
Its stack and test commands stay in the deliveries registry and its composition. A delivery repo that needs the tool on hand
pins this folder in its `VENDOR.lock`; it never copies or edits the text.

## Keep this skill safe while it changes
Push after every change that means something, not at the end. `configuration.py close` fails while any skill has changes that
aren't pushed.

## Where it earns its cost
Measured once, one lane, two small stories (`references/cost-test.md`): less to read, more steps, **not cheaper** on small
builds; one planning question took 45% less reading. That was v1. The loops in v2 are not measured yet.

## Changelog
- v2 (24 Dec 2026): Gaurav: "pack adds to Brain and pack is not the choke pack but context distillation. It's a loop and
  harness", and "this one belongs to platform ... we need to generalise this skill". The Brain keeps everything and the size
  limit moves to the pack; packs distilled per build and closed by the harness; three loops; planning a cycle with keep and
  clear; per-delivery data in one manifest schema; the index shortens itself as the Brain grows; a check that the skill names no delivery; push while in flight.
  `find` always gives the best decision and conflict a line.
- v1 (24 Dec 2026): created after a form was built beside one that existed. Read, ask, pull, build, distil, purge.
