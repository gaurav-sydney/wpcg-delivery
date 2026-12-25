# WPCG Delivery Workspace

**New session? Start at [`context/README.md`](context/README.md)** (context pack: runbooks, environments, secrets
by name, lane rules and lessons).

## Run the tests

```bash
pip install -r env/requirements.lock          # python 3.12; also php 8.2 and node 22 on PATH
python3 ci/run_tests.py list                   # every test root CI runs
python3 ci/run_tests.py run --all              # run them all; exit 1 if any fails
python3 ci/run_tests.py check                  # fails if a test file exists that no root would run
```

CI (`.github/workflows/ci.yml`) runs the same on every PR: `contract` (manifests, test coverage, secret scan), then
`unit` (one step per kind: pytest, php, node, vitest, scripts, php lint).

## Deploy

Deploys are tags; staging first; prod only with Gaurav's approval. Full steps: [`context/runbooks/DEPLOY.md`](context/runbooks/DEPLOY.md).

```bash
deploy/release.sh staging                      # tag HEAD deploy/staging/<UTC>-<sha> and push: CI tests, deploys, verifies
python3 deploy/wpdeploy.py deploy --tag deploy/staging/plan --dry-run   # see the steps without changing anything
deploy/release.sh prod <commit on main>        # waits for Gaurav in environment wpcg-prod
```

## Undo

```bash
python3 deploy/wpdeploy.py rollback --tag <bad deploy tag>   # redeploys the tag before it, then verifies
gh workflow run deploy.yml -R gaurav-sydney/wpcg-delivery -f tag=<previous deploy tag> -f dry_run=false
```

Every deploy first backs up the DB and the old plugin on the host (`~/backups/deploys/wpcg-<env>/`); restoring from
that is in the runbook. Capability data scripts have their own undo (for example
`capabilities/engagement/pnc-donation/README.md`, "Undo").

## Capabilities

This workspace groups WPCG capability artefacts that were previously split across `features/`, `processes/`, `activepieces/` and `windmill/f/`.

Every capability bundle is conservative about runtime evidence. Source presence or historical evidence does not imply that an integration is currently connected or verified.

| Domain / capability | Grouped artefacts |
|---|---|
| communications / community-onboarding | Windmill flow, subscriber-onboarding feature |
| content / guest-author | Windmill flow, feature, deep-mock design |
| content / publish-approved-post | publication capability design |
| directory / business-listing | Windmill flow, approval feature |
| engagement / contribution-dashboard | dashboard feature |
| engagement / offer-a-class | Windmill flow, operational-view feature, Activepieces design and acceptance tests |
| engagement / volunteer | Windmill flow |
| events / community-event | Windmill flow |
| sponsorship / sponsor-journey | Windmill flow |
| treasury / monthly-reconciliation | Windmill flow, Activepieces design and acceptance tests |

`journeys.yaml` is the WPCG cross-capability journey index. `shared/` contains contracts referenced by more than one WPCG bundle.

## Receiving WPSC-published content (23 Nov 2026)

WPSC's assistant publishes **events, classes, deals and its own directory listing** straight into WPCG — these reuse
existing WPCG capabilities (`events.community-event`, `engagement.offer-a-class`, `directory.business-listing`) plus a
new **Deals** capability (new content type, likely a second Directorist directory type so it reuses the listing
adapter and the add/update processes from DP-033). Incoming records carry `source=wpsc`. WPSC jobs stay on WPSC and are
not synced here. The authoring/HITL surface is on the WPSC side; WPCG keeps its own committee-approval gate where it
already has one.

## Extraction (self-contained repo)

This bundle is built to be lifted into its own repo + CI in one shot — see
[`../_extraction/README.md`](../_extraction/README.md) and [`extraction.yaml`](extraction.yaml). The access contract is
in [`environment/`](environment/) as DOCUMENTED (secret names, no values):

    python3 factory/tools/seed_client_repo.py --business wpcg --out ../wpcg-delivery --git-init
