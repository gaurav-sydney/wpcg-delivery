# Workflows waiting to be installed

`ci.yml` and `deploy.yml` here are the new `.github/workflows/ci.yml` and `.github/workflows/deploy.yml`. They are kept
here because the delivery session's token has no `workflow` scope, so GitHub refuses a push that changes
`.github/workflows/` (22 Dec 2026). Until they are moved, PRs still run main's old CI, and deploy tags do nothing.

Install (Gaurav, or any token with the `workflow` scope), on this branch or after merge:

```bash
git mv -f deploy/ci/ci.yml .github/workflows/ci.yml
git mv -f deploy/ci/deploy.yml .github/workflows/deploy.yml
git rm deploy/ci/README.md && git commit -m "Install CI and deploy workflows" && git push
```

The tests (`ci/tests/test_ci.py`, `deploy/tests/test_wpdeploy.py`) read `deploy/ci/<name>` while it exists and
`.github/workflows/<name>` after the move, so they hold in both places. Then, for deploys to run:
`deploy/github/apply.sh environments`, the `HOSTINGER_SSH_*` secrets in each environment (`context/secrets.md`), and
`deploy/github/apply.sh rulesets` when every open PR has rebased onto the new CI (the ruleset requires the checks
`contract` and `unit`).
