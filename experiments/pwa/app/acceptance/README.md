# Brand apps acceptance tests (P-WPCG-10)

Checks for the P&C app (`pnc.` subdomain, and `/pnc-app/` on staging only) and the WPCG app on its own subdomain
(`app.`), plus a regression check that `/app/` on the website is unchanged. Criteria: `experiments/pwa/BRAND-APPS.md`.
Value checks that need the data itself (only P&C items, nothing private) run anywhere in `npm run evals`
(`evals/brands.test.ts`).

Run on the VPS through the shared browser (installs nothing in this repo):

```bash
source ~/.config/fractedge/browser.env
node ~/fractedge/capabilities/engineering/acceptance-kit/run.mjs \
  --suite ~/src/wpcg-delivery/experiments/pwa/app/acceptance/suite.yaml --target pnc-staging --tier lean
```

Targets: `pnc-staging`, `wpcg-staging`, `pnc-live`, `app-live`, `wpcg-live`. Each run writes
`reports/<target>/<tier>.json` and `.md`; commit the live reports as the baseline.
