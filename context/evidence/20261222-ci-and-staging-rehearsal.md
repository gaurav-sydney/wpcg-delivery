# Evidence, 22 Dec 2026: CI red/green (AC-C1) and the staging rehearsal of deploy, verify and rollback (AC-C2)

Branch `wpcg/ci-deploy-pack`, PR 37. Staging only (`darkorchid-swallow-433462.hostingersite.com`); **live WPCG was not
changed** (one read-only `wp option get siteurl` by the host guard test).

## AC-C1: a deliberately failing test turns CI red; the revert turns it green

| Where | Commit | Result |
|---|---|---|
| PR 37 on GitHub (main's installed CI, run 51005748220) | `dda3401` (deliberately failing tests) | **red**: `not ok 1 - AC-C1 proof: this test fails on purpose` |
| PR 37 on GitHub (run 51006309842) | revert | green |
| The new CI (`deploy/ci/ci.yml` steps, run in a clean container: python 3.12, php 8.2, node 22) | `dda3401` | **red** at "Python tests" (below) |
| same | revert + fixes (HEAD at the time) | green, every step |

The new workflow cannot run on GitHub until it is installed (`deploy/ci/README.md`), so its steps were run in a clean
container from `git archive` of each commit (`docker run ... bash steps.sh`, each step a `run:` line of `deploy/ci/ci.yml`).

Red (`dda3401`):

```
--- step: Manifests load
--- exit 0
--- step: Every test file is run by CI
--- exit 0
--- step: No secret values
--- exit 0
--- step: PHP lint
1 of 1 roots passed
--- exit 0
--- step: Python tests
FAILED deploy/tests/test_wpdeploy.py::test_ac_c2_dry_run_touches_nothing - su...
1 failed, 11 passed in 0.34s
2 of 4 roots passed; failed: pytest:ci/tests, pytest:deploy/tests
--- exit 1
JOB FAILED at this step
```

(`deploy/tests` also failed there: the dry-run test needed a git checkout. Fixed in `97aea36`; GitHub checkouts have one.)

Green (after the revert):

```
--- step: Manifests load
--- exit 0
--- step: Every test file is run by CI
--- exit 0
--- step: No secret values
--- exit 0
--- step: PHP lint
1 of 1 roots passed
--- exit 0
--- step: Python tests
4 of 4 roots passed
--- exit 0
--- step: PHP unit tests
1 of 1 roots passed
--- exit 0
--- step: Contract scripts
1 of 1 roots passed
--- exit 0
--- step: Node tests
1 of 3 roots passed; failed: node:capabilities/agentic-web/community-assistant/plugin/fx-agentic-wpcg/assistant/tests, node:shared/agent-widget/tests
--- exit 1
JOB FAILED at this step
```

Discovery over PR 8's tree (`git archive origin/claude/pnc-white-label`): `vitest:experiments/pwa/app/evals/vitest.config.ts
(11 files)`, "every test file is run": PR 8's evals become a CI root with no workflow edit, run as `npm run evals`.

## AC-C2: staging rehearsal (local tags, because this session's token cannot push tags)

`wpdeploy.py --rehearsal` with local tags `deploy/staging/rehearsal-*` (never on GitHub). Every step below ran the same
code the workflow runs.

| Step | Result |
|---|---|
| R0 = `deploy/staging/rehearsal-20261222-1-f7c19ad` (f7c19ad, plugin 0.3.3 = what staging ran) | guard ok; backup 3.7M, checksums ok; installed; index built (144 pages, 35 s); verify ALL PASS (5 checks) |
| R1 = branch HEAD (main's plugin 0.3.4) | **refused before any change**: `build.sh` fails on main (AC-M7 tests) because `shared/agent-widget` and the plugin's `components/` have drifted. Verify then showed the site still on R0 |
| R2 = `deploy/staging/rehearsal-20261222-3-f7c19ad` | deployed, verify ALL PASS |
| `wpdeploy.py rollback --tag R2` | found R0 as the tag before R2, built it in a worktree, redeployed (rollback), verify ALL PASS |
| Host guard: staging host with the live WordPress path | `REFUSING: .../wentworthpointcommunitygroup.com.au/public_html is https://wentworthpointcommunitygroup.com.au, not darkorchid-swallow-433462.hostingersite.com (staging)`, exit 1, nothing else ran |
| Prod outside the wpcg-prod job | `wpdeploy: prod deploys run only in the wpcg-prod GitHub environment job, after Gaurav approves; ...` |
| Unpushed tag | refused: `push the tag first (deploy/release.sh); the deploy is the tag` |

Rollback output:

```
rolling back staging: redeploying deploy/staging/rehearsal-20261222-1-f7c19ad (the tag before deploy/staging/rehearsal-20261222-3-f7c19ad)
guard ok: https://darkorchid-swallow-433462.hostingersite.com is staging
running fx-agentic-wpcg 0.3.3; deploying 0.3.3 from deploy/staging/rehearsal-20261222-1-f7c19ad (f7c19ad4a128a8708424c692a13c354687814b2e)
backup ~/backups/deploys/wpcg-staging/20261222T081225Z-deploy_staging_rehearsal-20261222-1-f7c19ad (3.7M), checksums ok
WPDEPLOY CHANGING
WPDEPLOY DONE staging deploy/staging/rehearsal-20261222-1-f7c19ad fx-agentic-wpcg 0.3.3
PASS fx-agentic-wpcg version on the site is 0.3.3: 0.3.3
PASS fx-agentic-wpcg is active: active
PASS the host records this tag as deployed: deploy/staging/rehearsal-20261222-1-f7c19ad
PASS https://darkorchid-swallow-433462.hostingersite.com/ returns 200 and loads fx-agentic-wpcg/assistant/site.js?v=0.3.3: HTTP 200
PASS /wp-content/plugins/fx-agentic-wpcg/assistant/agent-manifest.json is JSON: HTTP 200 application/json
verify deploy/staging/rehearsal-20261222-1-f7c19ad: ALL PASS
```

### Staging put back exactly as it was

The f7c19ad build replaces the plugin's `components/` with `shared/agent-widget` (that is what `build.sh` does), and those
files differed from the hand-deployed 0.3.3 that staging ran. So after the rehearsal the plugin files were restored
from the first pre-deploy backup (the runbook's "Restore from a backup", checksums verified):

```
db.sql.gz: OK
plugin-fx-agentic-wpcg-0.3.3.tar.gz: OK
{"version":"0.3.3","status":"active"}
purged
restored
plugin files identical to before the rehearsal (md5 of every file compared)
```

The homepage loads `fx-agentic-wpcg/assistant/site.js?v=0.3.3` as before. The host's deploy record says
`restore-pre-rehearsal`. Three pre-deploy backups remain in `~/backups/deploys/wpcg-staging/` (DB dumps and plugin
tarballs, with SHA256SUMS); the index was rebuilt incrementally three times (same size as before, 307,491 bytes; plans 1, 2
before and after).
