# WPCG secrets: names, who uses them, where they live

**Names only. No value of any secret is in this repo, ever** (lane rule; `python3 ci/secret_scan.py .` runs on every PR
and fails on a value). To use a secret, read it where it lives: a GitHub environment secret in CI, an env file or key
file on the VPS, or a hidden prompt.

## Deploys (this repo's pipeline)

| Name | Used by | Where it lives | Notes |
|---|---|---|---|
| `HOSTINGER_SSH_KEY` | `.github/workflows/deploy.yml` jobs `staging` and `prod` (steps SSH key, Deploy, Verify, Rollback) | GitHub environments `wpcg-staging` and `wpcg-prod` (secret, key content). On the VPS: the key file named by `HSSH_KEY` in `~/.config/agentic-web-lab/hostinger.env` | **Not set yet** (22 Dec 2026): Gaurav sets it with `gh secret set ... --env` (see `deploy/github/apply.sh`). The Hostinger account has one SSH user for all its sites, so the key reaches live too; the host guard in `deploy/remote/deploy-plugin.sh` is what keeps a staging deploy on staging |
| `HOSTINGER_SSH_USER` | same jobs, as `HSSH_USER` | GitHub environments `wpcg-staging`, `wpcg-prod`. VPS: `HSSH_USER` in `~/.config/agentic-web-lab/hostinger.env` | Kept out of the repo (public) |
| `HOSTINGER_SSH_HOST` | same jobs, as `HSSH_HOST` | as above (`HSSH_HOST`) | The host keys are pinned in `deploy/known_hosts` |
| `HOSTINGER_SSH_PORT` | same jobs, as `HSSH_PORT` | as above (`HSSH_PORT`) | |
| `FACTORY_BOT_TOKEN` | `factory-gate.yml` (runs the gate and merges on a pass), `public-check.yml` (reads the check's rules from the private factory repo) | GitHub secret (repo level), set once by the factory's `ci-merge-setup.sh` | A pull request from a fork gets no secrets |
| `GITHUB_TOKEN` | `deploy.yml` "Record the deploy" (creates the release on the deploy tag) | Built in to GitHub Actions; `contents: write` only in the staging/prod jobs | |
| WordPress DB credentials | `deploy/remote/deploy-plugin.sh` (the pre-deploy `mysqldump`) | `wp-config.php` on the host, read at run time by `wp config get` into a mode-600 temp file that is deleted after the dump | Never copied off the host |

## Flows and integrations (not deployed by this pipeline yet)

| Name | Used by | Where it lives | Notes |
|---|---|---|---|
| `WINDMILL_DEPLOY_TOKEN` | Windmill flow deploy (`vendor/factory/windmill/tools/process.py deploy`), the old `deploy.yml` | GitHub secret (repo level, if set; unreadable with the delivery token); VPS env | Flow deploys are blocked on the factory: `build_flow.py` imports unvendored modules (context/README.md) |
| `N8N_API_KEY` | n8n subflow deploy (`vendor/factory/n8n/tools/process.py deploy`); n8n engineering API | GitHub secret (if set); VPS machine-local env (`environment/SYSTEMS.yaml`, fractedge-n8n) | |
| `WP_WPCG_STAGING_APP_PASSWORD` | n8n Directorist adapter on staging (`environment/bindings/staging.yaml`) | hermes-profile (runtime env); GitHub secret (if set) | WordPress application password of the staging executor |
| `STRIPE_TEST_KEY` | Listing invoices in test mode (`environment/bindings/staging.yaml`, `bindings/factory-test.yaml`) | hermes-profile (runtime env); GitHub secret (if set) | Test mode only |
| `SLACK_APPROVAL_WEBHOOK` | Staging approval notifications (`environment/bindings/staging.yaml`) | hermes-profile (runtime env) | Test channel |
| `N8N_WPCG_SOCIAL_BRIDGE_TOKEN` | Activepieces social-draft flow calling n8n (`environment/SYSTEMS.yaml`, wpcg-activepieces-human-review) | Activepieces project variable (encrypted) | |
| n8n credentials "Google Sheets Trigger account", "Slack account", "TidyCal account", "RobinReach account" | n8n workflows (FRA-26 offer a class, social publishing) | Inside n8n (credential ids in `environment/SYSTEMS.yaml`) | Managed by n8n; never exported |
| `f/workflow_factory/wpcg_n8n_webhook_header` | Windmill calls to n8n webhooks (`bindings/*.yaml` `webhook_auth_ref`) | Windmill resource/variable in hermes-workspace and factory-test | |

## Sessions on the VPS

| Name | Used by | Where it lives | Notes |
|---|---|---|---|
| `GH_TOKEN` (fine-grained PAT) | `gh` and `git push` in delivery sessions | VPS session environment | Can push branches and open PRs. Cannot: change `.github/workflows/` or push any tag (no `workflow` scope), set environments, rulesets or secrets (no Administration), read secrets, or open issues on FRACTEDGE-platform (checked 22 Dec 2026) |
| `LINEAR_API_KEY` | `linear` CLI (factory requests) | VPS (`linear` CLI config) | |
| Hostinger SSH key file | delivery sessions' read-only staging checks and staging deploys | `~/.ssh/agentic_web_hostinger_ed25519` on the VPS, named by `HSSH_KEY` | Load with `set -a; . ~/.config/agentic-web-lab/hostinger.env; set +a` |

The assistant on the site uses each visitor's own AI key (BYOK) in their browser; there is no server-side model key.
