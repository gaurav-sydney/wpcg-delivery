# Delivery repo: lane rules (Gaurav, 4 Dec 2026)

This repo is **delivery work for one business only** (Automationworker, WPSC or WPCG). It is worked by parallel Claude
Code sessions (claude-squad `cs`), each on its own branch and worktree.

- **Stay in this repo.** Never edit, commit to or push `~/fractedge` (FRACTEDGE-platform). The main Claude Code session
  on the VPS is the sole worker on the factory platform.
- **Use the factory, don't change it.** Run the `factory` CLI and the pinned libs under `vendor/` (see `VENDOR.lock`).
  Never hand-edit `vendor/`; a re-seed replaces it.
- **Need a factory change?** Open a GitHub issue on FRACTEDGE-platform and stop that part of the work:
  `gh issue create -R gaurav-sydney/FRACTEDGE-platform --title "factory request (<business>): <what>" --body "<why, from which branch>"`
- **Work is tracked in GitHub issues in this repo (Gaurav, 22 Dec 2026).** One issue per worker, with acceptance criteria
  as ids (`AC-N1`). Linear and `LINEAR-PENDING.md` take no new work. The orchestrator rules are in FRACTEDGE-platform
  `docs/runbooks/ORCHESTRATOR.md`.
- **Never touch another business's repo.** Cross-business work (for example WPSC publishing to WPCG) goes through the
  target's published capability contract, not its files.
- **One story per session, one branch per story.** Keep sessions on separate files so merges don't conflict.
- **Secrets:** names only in files; values come from CI secrets or hidden prompts. Never commit a value.
- **Live sites (Gaurav, 22 Dec 2026):** staging first. Developer workers never touch production. The orchestrator
  promotes to production by `factory deploy <delivery> prod` only after the production gate passes: the same commit
  passed staging deploy, verify and the existing acceptance tests (`verified/staging/*` tag); REST and MCP contracts
  unchanged or only added to; every data change has a rollback path; a `deploy/prod/*` tag is pushed first.
  Licensed plugins (ProfilePress, wpDataTables, Directorist) run their paid builds on live only (Gaurav, 22 Dec 2026).
  Staging runs their free versions and is tested with them. Anything that needs the paid features is tested on live
  non-invasively: read-only checks (the page renders, REST GET, WP-CLI `plugin status` and `option get`), no writes,
  no payments, no test data left behind.
