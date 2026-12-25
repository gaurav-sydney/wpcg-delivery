# WPCG lane context pack

Start here if you are a fresh session on `wpcg-delivery`. Everything you need to test, deploy, verify and roll back
WPCG's WordPress work is in this repo; you need no `~/fractedge` or other checkout. Read `../CLAUDE.md` (lane rules)
first, then the skill [`skills/wpcg-lane/SKILL.md`](skills/wpcg-lane/SKILL.md).

| File | What it holds |
|---|---|
| [memory/MEMORY.md](memory/MEMORY.md) | What already does which job, and doors that lead outside the site. Ask it before building: [the skill](../vendor/factory/delivery-memory/SKILL.md), pinned in `VENDOR.lock`; what is ours is the `memory:` block of `../business.yaml` |
| [runbooks/DEPLOY.md](runbooks/DEPLOY.md) | Exact steps: deploy to staging, verify, roll back, restore a backup, deploy to prod |
| [environments.yaml](environments.yaml) | Sites, hosts, WordPress paths, backup and state paths, deploy units, bindings. `deploy/wpdeploy.py` reads it |
| [secrets.md](secrets.md) | Every secret: name, used by, where it lives. Never a value |
| [evidence/](evidence/20261222-ci-and-staging-rehearsal.md) | Proof runs: CI red/green, the staging rehearsal of deploy, verify, rollback and restore |
| [skills/wpcg-lane/SKILL.md](skills/wpcg-lane/SKILL.md) | Rules and lessons, each with its source |
| [../ci/run_tests.py](../ci/run_tests.py) | Finds and runs every unit/CLI test root (what CI runs) |
| [../ci/secret_scan.py](../ci/secret_scan.py) | Fails on committed secret values |
| [../deploy/wpdeploy.py](../deploy/wpdeploy.py), [../deploy/release.sh](../deploy/release.sh) | Deploy driver and the tag maker |
| [../deploy/github/apply.sh](../deploy/github/apply.sh) | GitHub environments and rulesets as code (needs an admin token) |
| `.github/workflows/ci.yml`, `.github/workflows/deploy.yml` (until installed: [../deploy/ci/](../deploy/ci/README.md)) | CI on every PR; deploys on `deploy/staging/*` and `deploy/prod/*` tags |

## The three commands

```bash
python3 ci/run_tests.py run --all              # test (needs python 3.12 + env/requirements.lock, php 8.2, node 22)
deploy/release.sh staging                      # deploy HEAD to staging (pushes a deploy tag; CI does the rest)
python3 deploy/wpdeploy.py rollback --tag <t>  # roll back: redeploy the tag before <t>
```

## Data: what is in git and what is not

- In git: schema and set-up as code (capability `data/` scripts, `config/*.yaml`), test fixtures and seed data
  (`*/tests/fixtures/`), environment and binding descriptions.
- Not in git: real data and backups. Pre-deploy DB dumps live on the host under `~/backups/deploys/wpcg-<env>/`
  (checksummed); the deploy record under `~/deployments/wpcg-<env>/`.

## Not covered yet (blocked or out of this lane)

| Gap | Why | Who |
|---|---|---|
| **`main` does not build**: `capabilities/agentic-web/community-assistant/build.sh` fails (AC-M7) | It copies `shared/agent-widget` over the plugin's `components/`; PR 34's change is only in the plugin copy, and shared has later WPSC changes the plugin lacks. Deploys refuse until fixed | A story (agent-widget owner) |
| Delivery sessions cannot push deploy tags | The token lacks the `workflow` scope; GitHub refuses new tags, the refs API returns 403 | Gaurav / orchestrator run `deploy/release.sh` |
| **The new workflows are not installed yet**: they are `deploy/ci/ci.yml` and `deploy/ci/deploy.yml` | The delivery token has no `workflow` scope, so GitHub refuses pushes to `.github/workflows/` | Gaurav: [`../deploy/ci/README.md`](../deploy/ci/README.md) |
| Windmill/n8n flow deploys | `vendor/factory/workflow_factory/build_flow.py` imports `kinds` and `model.process` (not vendored); `VENDOR.lock` pins n8n `process.py` and `apis/directorist/routes.json` to the unmerged branch `claude/dp032-n8n-listings` | Factory (Linear request) |
| `vendor/factory/wordpress-site-factory/tests` | Import factory module `model`, not vendored; the factory's CI runs them | Factory |
| GitHub environments protection, rulesets, deploy secrets | The delivery token has no Administration or secrets permission | Gaurav: `deploy/github/apply.sh environments`, `... rulesets`, `gh secret set` |
| Staging on free builds of licensed plugins | Staging runs `profilepress-pro` and `wpdatatables` paid builds today; changing that is a staging plugin change with its own story | Gaurav / a story |
| `config/*.json` | Factory module-binding placeholders (`status: UNCONFIGURED`, read by the factory's `build/configuration.py`); the environment truth is `environments.yaml` here | Factory |
| Scheduled read-only live checks (`tests/live/`) | Not started | A story |
