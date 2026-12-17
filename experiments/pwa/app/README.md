# WPCG PWA experiment, X0

Not in the PRD. Plan: [../X0-PLAN.md](../X0-PLAN.md). Tracking: `LINEAR-PENDING.md` P-WPCG-2.

**Rebuilt on the factory template, 18 Dec 2026.** Gaurav asked to harvest the PWA foundation from HomeBase into a
factory template first (FRACTEDGE-platform draft PR 178, `fe.js/journey-pwa-template` 0.1.0, candidate) and then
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

```
npm ci
npm run build       # copies Ask's modules, builds web/dist
npm run typecheck
npm run evals       # X0-E1, E2, E3, E4, E7 on the test fixture
```

Not done yet: screenshots (X0-E5) and the install and offline check (X0-E6) need a browser; the live check needs the
first deploy. Deploying needs Gaurav's step 3 in the plan (connect Workers Builds on the HomeBase Cloudflare account); the
first deploy creates the KV namespace itself. Nothing has been deployed and nothing on the WPCG website changed.
