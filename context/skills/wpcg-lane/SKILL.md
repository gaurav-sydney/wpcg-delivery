---
name: wpcg-lane
description: Rules and lessons for working the WPCG delivery lane (wpcg-delivery): testing, CI, staging deploys, verify, rollback, secrets, licensed plugins. Use before testing, deploying or changing CI in this repo.
---

# WPCG lane: rules and lessons

<!-- Meant to live at .claude/skills/wpcg-lane/SKILL.md (AC-C3). The session that wrote it could not write under
     .claude/ (permission refused), so it is here; `git mv context/skills .claude/skills` moves it. -->

Read `CLAUDE.md` first, then `context/README.md`. Exact deploy steps: `context/runbooks/DEPLOY.md`. Hosts and paths:
`context/environments.yaml`. Secrets (names only): `context/secrets.md`.

## Rules

| Rule | Source |
|---|---|
| Stay in this repo; never edit or push `~/fractedge`. Never hand-edit `vendor/`; a factory change is a request to the main session (Linear today; GitHub issues on FRACTEDGE-platform once PR 27's CLAUDE.md merges) | `CLAUDE.md` (Gaurav, 4 Dec 2026); PR 27 `claude/orchestrator-rules` |
| One story per session, one branch per story; keep to your own files (other workers run in parallel) | `CLAUDE.md` |
| Secrets: names only in files. Values come from CI environment secrets, the VPS env file, or hidden prompts. `ci/secret_scan.py` fails CI on a value | `CLAUDE.md`; AC-C3 (22 Dec 2026) |
| Staging first. Never change live WPCG without Gaurav's go-ahead. Prod deploys only through the `wpcg-prod` environment (Gaurav approves), for a commit on `main` that passed staging (a `verified/staging/*` tag) | `CLAUDE.md`; ORCHESTRATOR.md guards; PR 27 production gate |
| Deploys are tags: `deploy/staging/*`, `deploy/prod/*`, pushed before anything changes; verify after; roll back by redeploying the previous tag | Gaurav, 22 Dec 2026 ("Deployments are yours to fix to best practice"); principles.yaml P6 |
| CI runs on every PR, cheapest tier first; every test step can fail (no swallowed exit codes, no skipped suites); browser tests only where needed | ORCHESTRATOR.md guards 1, 3, 8, 9; principles.yaml P6 |
| TDD: commit the failing test/check first, then the fix | ORCHESTRATOR.md guard 9 |
| Licensed plugins (ProfilePress, wpDataTables, Directorist): paid builds on live only; staging uses free versions; live checks are read-only (`tests/live/`). Deploys never install a licensed plugin | Gaurav, 22 Dec 2026; audit-wpcg-delivery-04 |
| Everything as code: schema, migrations (set-up scripts) and seed/test data in the repo; real data and backups out of git | Gaurav, 22 Dec 2026 |

## How to

- Test everything CI tests: `python3 ci/run_tests.py run --all` (python 3.12 with `env/requirements.lock`, php 8.2,
  node 22). Add a test by naming it by convention (`tests/test_*.py`, `*.test.mjs`, `tests/unit.php`,
  `tests/verify_*.py`, or a `vitest.config.*`); `python3 ci/run_tests.py check` fails if a test file would not run.
- Deploy to staging: `deploy/release.sh staging`, then watch `gh run list --workflow deploy.yml`.
- Roll back: `python3 deploy/wpdeploy.py rollback --tag <bad tag>` or run the workflow with the previous tag.
- Reach the host: `set -a; . ~/.config/agentic-web-lab/hostinger.env; set +a` then
  `ssh -p "$HSSH_PORT" -i "$HSSH_KEY" "$HSSH_USER@$HSSH_HOST"`; WordPress at `~/domains/<host>/public_html`.

## Lessons (with sources)

| Lesson | Source |
|---|---|
| One Hostinger account holds live WPCG, WPCG staging, WPSC and others. Every script must check `wp option get siteurl` is the exact intended host before writing | `capabilities/engagement/pnc-donation` guard; PR 25 `deploy.sh`; `deploy/remote/deploy-plugin.sh` |
| The host's object-cache drop-in refuses `wp cache flush`; under `set -e` that stopped a deploy before it recorded itself. Allow it to fail with a note | PR 25 `tests/acceptance/community-ops/evidence/05-deploy-log.md` (22 Dec 2026) |
| The shared staging host sometimes drops a connection when two jobs hit it at once; run staging checks once per commit and retry the SSH connection | PR 25 `community-ops.yml` comments (22 Dec 2026); `wpdeploy.ssh` |
| A CI step that swallows its exit code, and a suite CI never runs, both look green: PR 8's 23 s run executed none of its vitest evals | audit-wpcg-delivery-01 (22 Dec 2026); fixed by `ci/run_tests.py check` |
| Vendored factory code that imports unvendored modules fails on a clean runner (`build_flow.py` needs `kinds`, `model.process`) | audit-wpcg-delivery-02 (22 Dec 2026) |
| The plugin's `components/` is copied from `shared/agent-widget` by `build.sh`; edit the shared copy, then build | `capabilities/agentic-web/community-assistant/build.sh` |
| Index build on staging is slow (minutes for ~140 pages); deploys run the incremental build | `capabilities/agentic-web/community-assistant/evidence/20261205-wpcg-staging.md` |
| The delivery `GH_TOKEN` cannot read or set secrets, environments or rulesets (HTTP 403); those are Gaurav's, via `deploy/github/apply.sh` | This lane, 22 Dec 2026 |
| A deploy from a checkout not at the tag is refused; build from the tag (or `--source` a worktree) so the deployed zip is the tagged commit | `deploy/wpdeploy.py` |
| `build.sh` replaces the plugin's `components/` with `shared/agent-widget`. They have drifted, so main fails to build, and a build of an older commit differs from what was hand-deployed. Before a staging rehearsal, record the plugin's file checksums; after, compare and restore from the backup if needed | Staging rehearsal, 22 Dec 2026 (`context/evidence/20261222-ci-and-staging-rehearsal.md`) |
| This token cannot create tags (no `workflow` scope; refs API 403). Use `--rehearsal` with a local `deploy/staging/rehearsal-*` tag to prove scripts on staging; real deploy tags come from Gaurav or the orchestrator | This lane, 22 Dec 2026 |
| Linear refused new issues (free issue limit) and the token cannot open issues on FRACTEDGE-platform: put a factory request in the PR body and tell Gaurav | This lane, 22 Dec 2026 |
| Five assistant tests (`site-answer`, `site-search`) skip without a staging index (`FX_INDEX`). Against today's staging index, 2 of 11 fail (content has moved on): they need a refresh story before they can gate anything | This lane, 22 Dec 2026 |
