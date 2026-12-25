# Deploy, verify and roll back WPCG (WordPress)

What is deployed: the units in [`../environments.yaml`](../environments.yaml) (`units:`), today the plugin
`fx-agentic-wpcg` (WPCG Assistant and the app's site index), built from
`capabilities/agentic-web/community-assistant/`. Where: the sites in `environments:` (staging = the Hostinger preview
host, prod = live WPCG). How: `.github/workflows/deploy.yml`, driven by `deploy/wpdeploy.py`, which pipes
`deploy/remote/deploy-plugin.sh` to the host over SSH.

> **22 Dec 2026, state of play:**
> - The workflows wait in `deploy/ci/` to be installed into `.github/workflows/` ([`deploy/ci/README.md`](../../deploy/ci/README.md));
>   the environments and their secrets are not set. A pushed deploy tag does nothing on GitHub yet.
> - The delivery sessions' token **cannot push tags** (GitHub refuses any new tag without the `workflow` scope, and the
>   refs API returns 403). Deploy tags are made by Gaurav or the orchestrator (`deploy/release.sh`).
> - **`main` does not build today**: `build.sh` copies `shared/agent-widget` over the plugin's `components/`, the two
>   have drifted, and the assistant's AC-M7 tests then fail. The deploy refuses (nothing changes) until a story
>   reconciles them. Evidence: [`../evidence/20261222-ci-and-staging-rehearsal.md`](../evidence/20261222-ci-and-staging-rehearsal.md).

Rules: staging first. **Never deploy to prod (live WPCG) without Gaurav's go-ahead**; the `wpcg-prod` environment
makes him approve each prod run, and `wpdeploy.py` refuses prod anywhere but that job. Deploys never install a licensed
plugin. Every deploy backs up first.

## 0. Before any deploy

```bash
python3 ci/run_tests.py check && python3 ci/run_tests.py run --all     # what CI runs (needs php 8.2, node 22)
python3 deploy/wpdeploy.py deploy --tag deploy/staging/plan --dry-run   # the steps, touching nothing
```

The commit must be pushed (CI has tested it) and, for prod, merged to `main`.

## Deploy to staging

```bash
deploy/release.sh staging            # tags HEAD as deploy/staging/<UTC>-<sha> and pushes the tag
# or: deploy/release.sh staging <commit or branch>;  DRY_RUN=1 deploy/release.sh staging  prints the tag only
gh run list -R gaurav-sydney/wpcg-delivery --workflow deploy.yml --limit 3
gh run watch -R gaurav-sydney/wpcg-delivery <run id>
```

The run: `resolve` (environment, commit, previous tag) -> `test` (every test root, build the zip, dry-run plan) ->
`staging` (environment `wpcg-staging`): SSH key -> Deploy -> Verify -> Rollback if Deploy/Verify failed after the site
changed -> release record on the tag.

**From the VPS without CI** (same script, same steps; staging only), at a checkout of the pushed tag:

```bash
TAG=deploy/staging/<id>                       # made and pushed by deploy/release.sh staging
git fetch origin --tags && git switch --detach "$TAG"
set -a; . ~/.config/agentic-web-lab/hostinger.env; set +a     # HSSH_USER/HOST/PORT/KEY (context/secrets.md)
python3 deploy/wpdeploy.py deploy --tag "$TAG"                # builds the zip, guards, backs up, installs, records
python3 deploy/wpdeploy.py verify --tag "$TAG"
V="verified/staging/${TAG#deploy/staging/}"; git tag "$V" "$TAG^{commit}" && git push origin "refs/tags/$V"   # only after verify passed
```

Note the tag-push run in CI fails at "SSH key" until the environment secrets are set; nothing changes on the site
before that step, so a VPS deploy of the same tag is safe. A deploy refuses a tag that is not on origin.

**Rehearsal** (a delivery session proving the scripts on staging when it cannot push tags): a local tag named
`deploy/staging/rehearsal-<id>` and `--rehearsal` on `deploy` and `rollback`. Never prod. Put staging back afterwards
if the rehearsal changed what was there (compare plugin files before and after; restore from the first backup).

```bash
git tag -a deploy/staging/rehearsal-<id> <commit> -m "rehearsal"
git worktree add --detach /tmp/r deploy/staging/rehearsal-<id>
python3 deploy/wpdeploy.py deploy --tag deploy/staging/rehearsal-<id> --source /tmp/r --rehearsal
python3 deploy/wpdeploy.py verify --tag deploy/staging/rehearsal-<id> --source /tmp/r
```

What the host step does (`deploy/remote/deploy-plugin.sh`), in order:
1. Guard: `wp option get siteurl` must be exactly the environment's host, or it stops (one Hostinger account holds live
   WPCG, staging, WPSC and others).
2. Version: refuses a lower version than the running one unless it is a rollback.
3. Backup: `~/backups/deploys/wpcg-<env>/<UTC>-<tag>/` with `db.sql.gz` (mysqldump), `plugin-<slug>-<old version>.tar.gz`
   and `SHA256SUMS` (checked). The newest 10 (staging) / 20 (prod) are kept.
4. `wp plugin install <zip> --force --activate`, then checks the installed version.
5. Post-deploy: `wp fx-agentic index build --incremental`.
6. Caches: LiteSpeed purge; object-cache flush (the host's drop-in refuses a full flush: a note, not a failure).
7. Record: `~/deployments/wpcg-<env>/current.json` and `history.jsonl`.

## Verify

```bash
python3 deploy/wpdeploy.py verify --tag "$TAG"     # also step "Verify" in the workflow
python3 deploy/wpdeploy.py status --env staging    # what the host records as deployed
```

Checks: WP-CLI says the plugin is active at the tag's version; the host's `current.json` names the tag; the homepage
returns 200 and loads `fx-agentic-wpcg/assistant/site.js?v=<version>` (retried while caches settle); the agent manifest
is JSON. Feature checks are separate (for example `capabilities/engagement/pnc-donation/tests/staging-check.php`, run
with `wp eval-file` on the host).

## Roll back

Rollback is redeploying the previous deploy tag of the same environment.

- **Automatic:** if Deploy or Verify fails after the site started changing, the workflow's Rollback step runs
  `wpdeploy.py rollback --tag <tag>`: it checks out the previous `deploy/<env>/` tag, builds it, deploys it with the
  downgrade check off, and verifies it. The run still fails, so the bad tag is visible.
- **By hand, in CI:** `gh workflow run deploy.yml -R gaurav-sydney/wpcg-delivery -f tag=<previous tag> -f dry_run=false`
  (or Actions > Deploy (wpcg-delivery) > Run workflow). A tag that is not the newest of its environment is deployed
  as a rollback, so its older version is allowed.
- **By hand, from the VPS:** `python3 deploy/wpdeploy.py rollback --tag <the bad tag>` (env as above). It finds the
  tag before it and redeploys it.

List the tags: `git tag --list 'deploy/staging/*' --sort=creatordate`. Releases record each deploy:
`gh release list -R gaurav-sydney/wpcg-delivery`.

### Restore from a backup (no earlier tag, or data went wrong)

On the host (`ssh` with the HSSH_* values), staging shown:

```bash
B=~/backups/deploys/wpcg-staging/<UTC>-<tag>; cd "$B" && sha256sum -c SHA256SUMS
W=~/domains/darkorchid-swallow-433462.hostingersite.com/public_html
wp --path=$W option get siteurl                                   # be sure it is staging
tar xzf plugin-fx-agentic-wpcg-<old>.tar.gz -C $W/wp-content/plugins   # plugin files as before
gunzip -c db.sql.gz | wp --path=$W db import -                         # whole DB as before (loses later writes)
wp --path=$W litespeed-purge all
```

## Deploy to prod

Only with Gaurav's go-ahead, and only after the same commit passed on staging.

```bash
deploy/release.sh prod <commit on main>    # refuses a commit not on origin/main
```

The `prod` job waits in environment `wpcg-prod` for Gaurav's approval, then runs the same steps against
`wentworthpointcommunitygroup.com.au`. Live checks after it are read-only. Prerequisites not yet in place (22 Dec 2026):
`deploy/github/apply.sh environments` (required reviewer, tag-only deploys) and the `wpcg-prod` secrets. Until the
environment is protected, do not set the prod secrets.

## Not deployed by this pipeline

- Windmill and n8n flows (`bindings/`, `capabilities/*/*/orchestration`, `integrations/n8n`): blocked on the factory
  (`vendor/factory/workflow_factory/build_flow.py` imports `kinds` and `model.process`, not vendored; `VENDOR.lock` pins
  two files to the unmerged branch `claude/dp032-n8n-listings`). Factory request filed; see context/README.md.
- Data set-up scripts (for example `capabilities/engagement/pnc-donation/data/setup-pnc-donation.php`): run by hand
  with `wp eval-file`, as each capability's README says; each is staging-guarded and re-runnable.
- Other plugins and mu-plugins on staging (`wpcg-community-ops`, `wpcg-app`, ...): from their own branches, not yet on
  `main`; add each as a unit in `context/environments.yaml` when it merges.
