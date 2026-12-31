# WPCG's core workflows (F-126, #148)

One typed file holds the map. Everything else here, and the PRD page [`specs/community-ops/WORKFLOWS.md`](../../../specs/community-ops/WORKFLOWS.md), is made from it. Change the file, never what is made from it.

| File | What it is |
|---|---|
| `workflows.yaml` | the map: five workflows, their states and moves, 32 journeys, what didn't fit |
| `workflows.schema.yaml` | its types, in LinkML |
| `view.yaml` | which moves stay out of a picture, and shorter words for a phone. The tables keep every move |
| `machines/` | one XState v5 machine for each workflow, as JSON |
| `diagrams/` | the pictures as Mermaid text, which GitHub draws |
| `out/checks.json` | the last result of the check |

## After a change to the map

```sh
git fetch origin wpcg/listing-tiers:refs/remotes/origin/wpcg/listing-tiers wpcg/fe-211-retro-prd-specs:refs/remotes/origin/wpcg/fe-211-retro-prd-specs
python3 tools/workflows/machines.py
node tools/workflows/diagrams.mjs <folder with xstate, mermaid and yaml in node_modules>
python3 tools/workflows/check.py . [<FRACTEDGE-platform clone>] --json design/community-ops/workflows/out/checks.json
python3 tools/workflows/build.py
```

`check.py` needs `linkml` and `pyyaml`. The rest needs `pyyaml` only. `diagrams.mjs` needs no browser: XState reads the machine, its graph helper lists the arrows, and the script writes them as Mermaid. Tried with xstate 5.33, mermaid 13.0 and yaml 2.9.

**Why Mermaid draws and not Stately Sketch:** Sketch (MIT) opens the same kind of machine and lets you click through it, but on 31 Dec 2026 it drew no arrows between states and no export for a page was found.

The map describes what runs and what is drawn. It is no engine and nothing loads it at run time.
