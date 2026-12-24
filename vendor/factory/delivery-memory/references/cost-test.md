# Does a delivery memory make development cheaper? The first cost test (24 Dec 2026)

**Answer: not on these stories.** The memory cut what a developer had to read, by about a quarter on the first story and a
tenth on the second. It added steps, and overall the cost came out about level. One session doing both small stories
without a memory was the cheapest way of all. All of it is one lane, two small stories and few runs: it suggests, it doesn't prove.

## Setup
Two real stories in `wpcg-delivery` (issues 62 and 63: take a published item off the site and put it back; the same for a
scheduled one). The same issue text and failing tests for everyone, the same model, a budget of 60 tool calls a story, no
network, separate clones. "Memory" had `context/memory/` and this skill, start to close. "Fresh" had the repo and the issue.
"One session" did story 1 and went straight on to story 2.

## Runs
New reading = the session's size at its end less 131,700 tokens, the size of an empty session in this harness (measured).

| Run | New reading, tokens | Tool calls | Seconds | Test runs with a surprise failure |
|---|---|---|---|---|
| Story 1, memory, run 1 | 103,500 | 18 | 153 | 0 |
| Story 1, memory, run 2 | 101,000 | 16 | 156 | 0 |
| Story 1, fresh, run 1 | 135,800 | 16 | 188 | 0 |
| Story 1, fresh, run 2 | 130,800 | 14 | 194 | 0 |
| Story 2, memory after a purge, run 1 | 73,900 | 13 | 111 | 0 |
| Story 2, memory after a purge, run 2 | 78,900 | 14 | 123 | 0 |
| Story 2, fresh, run 1 | 83,400 | 9 | 84 | 0 |
| Story 2, fresh, run 2 | 85,700 | 10 | 84 | 0 |
| Both stories, one session, no memory (one run) | 132,600 | 18 | 214 | 0 |
| Building the WPCG memory (once) | 227,900 | 51 | 392 | n/a |

Every run passed the same 37 checks (26 for story 1). Three of the finished builds also passed six checks they had not
been shown. Nobody rebuilt anything that existed: every run extended the engine's existing move route. Rework was close to nil: two of the four memory runs
had their closeout refused once by the checker and fixed it.

- **Seen in both runs, not proven.** Two runs a side are too few to say how likely chance is. Story 1: memory read 103,500 and
  101,000, fresh read 135,800 and 130,800. Story 2: memory 73,900 and 78,900, fresh 83,400 and 85,700. Each memory run read
  less than each fresh run of the same story; on story 2 the closest pair is only 4,500 apart.
- **Steps go the other way:** memory took 18 and 16 tool calls against 16 and 14 on story 1, and 13 and 14 against 9 and 10 on story 2.

## Cost, estimated
The harness gives one total per run. Fresh, cached and output tokens and dollars were **not available**, so this is an
estimate: new reading at 1.25, re-reading the session at each step at 0.1 (the usual cache price ratios), output left out,
which was not measured.

| Both stories | Units, this harness | Units if an empty session were 30,000 tokens (assumed, not measured) |
|---|---|---|
| Memory, purged between | 799,000 | 468,000 |
| Fresh each time, no memory | 772,000 | 503,000 |
| One session, no memory | 542,000 | 349,000 |

- **Read it as:** about 3% dearer with the memory here, about 7% cheaper in a leaner session (assumed), and either way about
  a third dearer than one session for both.
- **Payback:** building the memory cost about 1,560,000 units here, so build stories alone never pay it back. In the leaner
  session it would take about 60 stories. On new reading only, about 12.
- **The purge by itself:** measured once. Story 2 added almost nothing to a session that had just done story 1, and about
  80,000 tokens of reading to one that started again, with or without the memory. For small follow-ups in the same files the
  purge is what costs.

## What the memory changed apart from cost
A planning question, one run each: "businesses should be able to submit a deal from the website, add a form".

| | New reading | Tool calls | Seconds |
|---|---|---|---|
| Memory | 51,500 | 11 | 35 |
| No memory | 94,200 | 19 | 52 |

- **Both** found the older Google form and said not to build another. The repo names that form in a code comment. So the
  memory was not what caught it: being asked "what already does this job?" was. The build that missed it was never asked.
- The one without a memory reported a dated state of staging (a dead button that now works) and didn't know whether the
  chatbot was live. The one with it had both right, and missed one route (a member's own assistant).
- Building the memory found 12 conflicts nobody had listed, such as three doors for offering a class and about 17 dead footer links.
- No run noticed that the ids given to the new criteria were already taken. The design gate's scripts need to catch that.

## Where it is likely to pay off
| Where | Basis |
|---|---|
| Planning and refining, before an issue is Ready | measured once: 45% less reading, truer picture of the site |
| Facts the repo can't hold: where a button leads, where answers land, what is live | measured once, in the same question |
| Picking up a lane after weeks, or a new agent or outside builder | judgement |
| Small builds where the issue and tests point at the code | measured: no |
| A second small story in the same files | measured: no, carry on in the same session |

## Against established practice
- **Context engineering** (Anthropic): keep light pointers and load on demand; notes outside the window for work with
  milestones. The index, `find` and the closeout are that. https://www.anthropic.com/engineering/effective-context-engineering-for-ai-agents
- **Repo context files, tested** (Evaluating AGENTS.md, ICLR 2026): success about unchanged, cost up by over 20% on average, more
  steps. Our result has the same shape, which is why the index is capped, `find` reads the code live and the memory is not
  loaded for every small build. https://arxiv.org/abs/2602.11988
- **Living documentation and decision records:** facts carry their source and are replaced, tests win a conflict.
- **Departure:** entry points, meaning where a person's click ends up, are first-class facts. Code search can't see them.

## Next test
A lane left alone for weeks, a story that touches two capabilities, and a meter that splits cached tokens (VPS sessions report it).
