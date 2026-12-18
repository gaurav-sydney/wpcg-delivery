# WPCG acceptance tests

The lean set that shows the site works: one broad test per feature, read-only on live. The factory's acceptance
kit (FRACTEDGE-platform `capabilities/engineering/acceptance-kit`) runs it and adds the shared layers this site is
built from: base, the WordPress stack, the community-group domain and the agentic-web and newsletter packs. This folder holds only
WPCG's composition (`suite.yaml`) and the features only WPCG has (`features/`).

Each scenario names the criterion it proves (`@ac:AC-W3` and so on) from the retrospective specs in PR #1. Until
that PR merges, a run warns that the spec files are missing and reports no coverage line; the tests still run.

Write journeys (class booking through TidyCal, newsletter sign-up through SendFox) are not here: they write to a
third party, so they are tested at capability level on the factory's digital twins. TidyCal has no twin yet.

Run on the VPS, from the platform checkout (installs nothing in this repo):

```bash
source ~/.config/fractedge/browser.env
node ~/fractedge/capabilities/engineering/acceptance-kit/run.mjs \
  --suite ~/src/wpcg-delivery/tests/acceptance/suite.yaml --target live --tier lean
```

Use `--target staging` for staging and `--dry-run` to check the suite without opening the site. Each run writes
`reports/<target>/<tier>.json` and `.md`; commit the live report as the baseline.
