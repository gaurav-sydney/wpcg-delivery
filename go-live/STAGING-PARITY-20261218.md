# WPCG staging parity with live, 18 Dec 2026

Requested by Gaurav (owner), 18 Dec: check whether the new WPCG work reached live, and make staging match live so
the two can be compared. Entry P-WPCG-3 in LINEAR-PENDING.md. Live was only read; nothing on live changed.

- Live: wentworthpointcommunitygroup.com.au (Hostinger u791821020, WP install 25601245)
- Staging: darkorchid-swallow-433462.hostingersite.com (WP install 31051491)

## Was the new work on live?

Yes. The 12 Dec go-live run (branches `wpcg/live-delta` and `wpcg/live-cleanup`, unmerged, no Linear issue beyond
FE-119) put on live: the assistant (agentify, fx-agentic-wpcg in retrieval mode, fx-wrapper, P1 bundle,
fx_agent_role), wpDataTables 9.0 with the three tables (partners, newsletter issues, venues) behind the home page
cards, and the clean-up of sample content. It then copied live onto staging with the staging guard.

## What differed before this run (read-only check)

| Area | Live | Staging |
| --- | --- | --- |
| Posts | 3 newer items: event 2281 Twilight Christmas Market (19 Dec), its poster 2280, draft post 2284 food guide; terms 174-176 | missing those; no staging-only posts |
| wpDataTables | 3 tables, same rows | same rows (only timestamps differ) |
| Users and roles | 8 users | same |
| ProfilePress Pro | 4.19.0 | 4.18.0 |
| Assistant index | built 17 Dec | built 12 Dec |
| Assistant mode | retrieval | experimental (kept) |
| Agentify runtime | 12 Dec files | newer agentify.json, runtime/llm.js, runtime/ui.js from the app work (kept) |
| Must-use plugins | no wpcg-app at the time of the check | fx-staging-guard, wpcg-app (kept) |
| Uploads | poster files, one avatar, assistant site-content.json | missing those |

## What was done on staging

1. Backups in `~/backups/wpcg-parity-20261218/` (mode 700): full staging database (`staging-before.sql.gz`),
   staging-only options, the old ProfilePress Pro folder.
2. Live database dumped with `mysqldump` (view DEFINERs stripped, as on 12 Dec) and loaded into the staging database.
3. Addresses: `wp search-replace` of `https://`, `http://`, JSON-escaped, `//` and `%2F%2F` forms of the live address
   to the staging address. `links.` addresses untouched.
4. Kept or restored staging-only settings: home and site URL, `blog_public` 0, assistant mode experimental, app build
   option, active plugins (analytics and Google Drive off, hostinger on), Hostinger options, staging's own Muse key,
   ProfilePress Stripe off and in test mode with live keys empty, Freemius and licence records for the staging host,
   Eventbrite import settings, LiteSpeed cloud summary.
5. Code: ProfilePress Pro 4.19.0 copied from live; new poster and avatar uploads copied. Staging-only code kept:
   staging guard, wpcg-app (app at /app/), agentify runtime changes.
6. Caches purged (LiteSpeed), rewrite rules flushed, assistant indexes and app index rebuilt.

## Checks (18 Dec, after the copy)

- Staging home and site URL are the staging address; `blog_public` is 0.
- Event 2281 (Twilight Christmas Market, published), poster 2280 and draft post 2284 are on staging.
- Staging guard: mail filter on; calls to `api.stripe.com` and n8n blocked.
- ProfilePress Stripe: disabled, test mode, live keys empty. Muse key is staging's own.
- Assistant index rebuilt 09:25 UTC: 135 pages, 33 events, staging addresses; app index rebuilt (ok).
- Pages `/`, `/events/`, `/app/`, `/local-guide/` return 200 on staging.
- No post content links to the live address; the remaining live-domain mentions in options are file paths and plain
  text, as before the run.

Problems met: the first import stopped at a database view whose owner is live's database user (fixed by stripping the
owner, as on 12 Dec). `wp cache flush` reports that the object cache can't be flushed; the LiteSpeed purge works.
The live dump used for the copy was deleted after the run.

## Undo

Load `staging-before.sql.gz` into the staging database and put `staging-profilepress-pro-old` back as
`wp-content/plugins/profilepress-pro`. Live needs no undo.
