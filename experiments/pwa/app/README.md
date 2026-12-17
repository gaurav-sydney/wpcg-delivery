# WPCG PWA experiment, X0 (work in progress, paused)

Not in the PRD. Plan: [../X0-PLAN.md](../X0-PLAN.md). Tracking: `LINEAR-PENDING.md` P-WPCG-2.

**Paused 17 Dec 2026:** Gaurav asked to harvest the PWA foundation from HomeBase into a factory template
first and build WPCG on it. This folder holds what was written before the pause, kept as input for that harvest:

- `worker/src/`: the Worker (routes, 15-minute build, privacy filter, one pure function per screen). Typechecks.
- `pack/wpcg.json`: the WPCG pack (brand, tabs, page slugs, Get involved links).
- `wrangler.jsonc`: Worker config with a placeholder KV id. Not deployed.

Not written yet: the app screens (`web/`), the evals, icons. Nothing has been deployed and nothing on the
WPCG website changed.
