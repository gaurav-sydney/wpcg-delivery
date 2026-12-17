# WPCG PWA experiment, X0

Not in the PRD. Plan: [../X0-PLAN.md](../X0-PLAN.md). Tracking: `LINEAR-PENDING.md` P-WPCG-2.

**Rebuilt on the factory template, 18 Dec 2026.** Gaurav asked to harvest the PWA foundation from HomeBase into a
factory template first (FRACTEDGE-platform draft PR 178, `fe.js/journey-pwa-template` 0.1.0 plus its folder-aware `sw.js` from 0.1.1, candidate) and then
build WPCG on it. This app is that template plus a WPCG pack:

- `template/` and `template.json`: a fixed copy of the template, made by its starter. Not edited here; a newer
  template is copied in again by the starter.
- `worker/src/wpcg.ts`: the WPCG data pack for the template's read-only public-index port (sources, privacy filter,
  one pure function per screen in `worker/src/screens/`). `worker/src/index.ts` adds two WPCG routes beside the
  template's `/api/screens/*`: `/api/index` (the filtered index Ask reads) and `/api/health`.
- `web/`: the app (Astro + React, one page with tabs Now, Events, Find local, Deals, Ask, More). Screens open from the
  phone's kept copy and are rechecked in the background by revision. Ask runs the website assistant's own answer
  code (copied at build by `scripts/copy-ask.mjs`) against `/api/index`, with no model.
- `pack/wpcg.json`: brand, tabs, page slugs, Get involved links.
- `wordpress/mu-plugins/`: **how it is hosted.** Gaurav chose Hostinger on 18 Dec ("for utility purposes i would
  definitely want it on hostinger as i would avoid two infra overhead for both websites"). `wpcg-app.php` is a
  must-use plugin that serves the built app at `/app/` on the WPCG WordPress site, the way WPSC's app runs on WPSC
  staging. WP-Cron rebuilds the filtered index every 15 minutes (`wpcg-app/filter.php`, the privacy fence in PHP)
  and `/app/api/index` serves it with an ETag. The phone builds each screen from that index with the same screen
  functions (`web/src/localScreens.ts`, passed to the template's screen client as its `fetcher`), so screen code
  stays in one place. `wpcg-app/app/` is the built app; `SHA256SUMS` lists every file.
- `worker/` and `wrangler.jsonc`: the Cloudflare Worker binding of the same app. Kept as the template's other
  hosting choice; **not deployed**.

```
npm ci
npm run build       # copies Ask's modules, builds web/dist
npm run typecheck
npm run evals       # X0-E1, E2, E3, E4, E7 and WP-E1 to E4 on the test fixture
npm run build:wordpress   # builds for /app/ and refreshes wordpress/mu-plugins/wpcg-app/app and SHA256SUMS
```

## Where it runs

**WPCG staging only:** https://darkorchid-swallow-433462.hostingersite.com/app/ (put up 18 Dec 2026 from commit
`231fcce`). Live WPCG is untouched. Checked on the server: every app path answers, `/app/api/health` shows 32 events,
30 listings and 46 partner news, the index has no email addresses, the 15-minute job is scheduled, the home page and
the website assistant are unchanged. Checked in a phone-size browser (500 x 900): all six tabs draw and Ask answers its
starter questions.

Install on staging: copy `wordpress/mu-plugins/wpcg-app.php` and `wordpress/mu-plugins/wpcg-app/` into
`wp-content/mu-plugins/` and check `SHA256SUMS`. Undo: delete those two and `wp-content/uploads/wpcg-app/`.

Later, with Gaurav's go-ahead: the same files on live WPCG, then its own subdomain (for example `app.<WPCG domain>`).
Alerts would come from WordPress sending Web Push, not from a second host.

Not done yet: the install and offline check on a real phone (X0-E6), and the 15-minute job's first runs on staging.
