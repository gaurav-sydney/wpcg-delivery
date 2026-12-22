# WPCG PWA experiment: X0 build plan (read-only app)

Status: ON WPCG STAGING (18 Dec 2026) at https://darkorchid-swallow-433462.hostingersite.com/app/, hosted by WordPress
on Hostinger. Live WPCG untouched. Rebuilt on the template the same day. Gaurav asked to
harvest the PWA foundation from HomeBase into a factory template first (FRACTEDGE-platform draft PR 178) and build WPCG
on it; he said "Start the rebuild" on 18 Dec. The app is in [app/](app/README.md). Experiment, outside the PRD. Tracking: `LINEAR-PENDING.md`
P-WPCG-2. Design and gaps: [DESIGN.md](DESIGN.md).

Decided: hosted on Hostinger, inside the WPCG WordPress site at `/app/`, not on Cloudflare (Gaurav, 18 Dec: "for
utility purposes i would definitely want it on hostinger as i would avoid two infra overhead for both websites. And
later it can go on dedicated subdomain eg app.wpcg.com.au"). This replaces the 17 Dec choice of a Worker on the
HomeBase Cloudflare account. Sections 2 and 4 below describe the Worker as first planned; the WordPress version is in
"Hosting, 18 Dec" at the end, and the Worker stays in the repo as the template's other hosting choice.

## 1. Outcome

Anyone with the link can install a WPCG app on their phone and see what's on, local businesses, deals, news and
membership plans, and ask questions the way the website assistant answers them. It opens fast, works on a weak
connection after the first visit, and changes nothing on the WPCG website.

Not in X0: alerts (X1), forms sent from the app (Get involved links to the website's own forms until CORS is
checked on staging, gap G5), sign-in, committee actions.

## 2. Shape

Same stack as HomeBase, so the harvest into a shared PWA foundation later is a move, not a rewrite: one Cloudflare
Worker with static assets, Astro + React for the app, TypeScript Worker.

```
experiments/pwa/app/
  wrangler.jsonc            Worker "wpcg-app": assets, one KV namespace, one cron; no secrets, no D1
  worker/src/
    index.ts                routes: /api/screens/:name, /api/index, /api/health
    build.ts                fetch the site's index, check its shape, write the screen files
    screens/*.ts            one pure function per screen: index -> screen JSON (now, events, directory, deals, news, join, more)
    privacy.ts              field allow-list per record type; drops any email or phone pattern
  web/                      Astro + React app
    public/manifest.webmanifest, sw.js, icons (from the assistant logo and brand kit)
    src/pages/              Now, Events (+ detail), Find local (+ detail), Deals, News, Join, Get involved, Settings, Ask
    src/ask/                loads the assistant's SiteSearch and SiteAnswer (copied at build, never edited)
  pack/wpcg.json            WPCG pack: screen list, tab order, colours and fonts from the brand guide, form links
  evals/                    the checks in §5
```

How data moves:

1. Every 15 minutes the Worker's cron fetches the site's public index (`site-content.json`, E1) and the partner
   index's news (E2). If the index's build time hasn't changed, it stops.
2. Otherwise it checks the shape (the `records` block must exist, gap G3), runs each screen function and writes one
   KV entry per screen plus a trimmed copy of the index for Ask, all with the same revision.
3. The phone asks `/api/screens/<name>` (one KV read, cached at the edge, ETag) and keeps the answer, so the next
   open draws at once and refreshes in the background.
4. Ask sets the assistant's `contentUrl` to `/api/index`, so the same search and rule-based answers run on the phone
   with no model call (as BL-A1 on the website).
5. Links that need the website (offer codes, checkout, listing contact details, forms) open the website page.

## 3. Screens in X0

| Tab | Content | Source in the index |
|---|---|---|
| Now | Next 3 events, newest current deal, latest 3 news, Join prompt | events, partner_offers, news |
| Events | Upcoming by date, Past tab; detail with Add to calendar (.ics made on the phone) and Open on website | records.events |
| Find local | Categories and areas, search; detail with summary and website link | records.listings, listing_categories |
| Deals | Current partner offers with discount and end date | records.partner_offers |
| Ask | The assistant's answers and cards | whole index |
| More | News, Join (plans and prices, checkout on the website), Get involved (links to the website forms), Settings (install help, speed row, about) | pages kind News + E2 news, records.plans |

Event times are read as Australia/Sydney (gap G7).

## 4. Steps

| # | Step | Who |
|---|---|---|
| 1 | Make the Worker, screen functions and evals against the repo's test fixture of the index | build session |
| 2 | Make the app screens; screenshots at 390×844 with the fixture | build session |
| 3 | Connect the Worker to this repo in the HomeBase Cloudflare account (Workers Builds, root `experiments/pwa/app`, branch `wpcg/pwa-experiment`). The first deploy creates the KV namespace itself (no id in `wrangler.jsonc`) | Gaurav, a few clicks |
| 4 | First deploy: build on the `workers.dev` address, first cron run against the live site's public index | automatic after step 3 |
| 5 | Check on the live address: health counts match the site, screenshots from a phone, Add to Home Screen on Android and iPhone | build session, then Gaurav |

Once step 3 is done, every push to the experiment branch updates the app at its `workers.dev` address. The address
is public but not linked from anywhere; everything it shows is already public on the website.

## 5. Checks (small on purpose)

| ID | Check |
|---|---|
| X0-E1 | Each screen opens with 1 KV read and is under 30 KB (Ask's index excepted) |
| X0-E2 | No screen JSON holds an email address or phone number (pattern scan over the fixture and the first live build) |
| X0-E3 | Screen functions on the fixture: upcoming events by Sydney date, ended offers hidden, expired listings absent |
| X0-E4 | Ask on the phone gives the same top link as the website assistant for its three starter questions |
| X0-E5 | Screenshots of every tab at 390×844: nothing cut off or empty, no sideways scroll |
| X0-E6 | App installs (manifest and service worker valid); opens offline after one visit |
| X0-E7 | The PR touches only `experiments/pwa/` and `LINEAR-PENDING.md`; on the WPCG site only `/app/` is added, nothing else changes |

## 6. Rules carried in

- Repo is public: X0 needs no secrets. X1 adds VAPID keys as Worker secrets, names only here.
- The website keeps working as it is; the app only reads public files the site already publishes.
- `vendor/` and the assistant plugin are not edited; Ask copies the two modules at build time.
- Pieces copied from HomeBase (service worker pattern, later its Web Push sender) are marked "harvest later" in a
  comment, so the shared foundation can take them once HomeBase's C1 split exists.

## Hosting, 18 Dec (replaces steps 3 to 5)

| # | Step | Who | State |
|---|---|---|---|
| 3 | Must-use plugin `wpcg-app.php` serves the app at `/app/`; WP-Cron rebuilds the filtered index every 15 minutes; the phone builds screens from `/app/api/index` | build session | done |
| 4 | Put it on WPCG staging only, check every path, the counts and the privacy fence on the server, and every tab at phone size | build session | done |
| 5 | Add to Home Screen on Android and iPhone from the staging address; use it for a few days | Gaurav | next |
| 6 | Live WPCG at `/app/` | Gaurav's go-ahead | not started |
| 7 | Own subdomain, for example `app.<WPCG domain>` | Gaurav's go-ahead | later |

Checks added for this hosting: WP-E1 (the PHP filter gives the same index as the TypeScript one), WP-E2 (no contact
details served), WP-E3 (screens built on the phone equal the Worker's), WP-E4 (a new day or a new index changes the
revision). Undo on any site: delete `wp-content/mu-plugins/wpcg-app.php`, `wp-content/mu-plugins/wpcg-app/` and
`wp-content/uploads/wpcg-app/`.

## X1 agent and design, 18 Dec

Gaurav: "No change just update the same PWA with agentic and genUI EXPERIENCE", then asked for a better UI, learning
from mobile design skills. Same app at the same staging address; details in [app/README.md](app/README.md).

| # | Step | State |
|---|---|---|
| 1 | Agent mode in Ask on the existing Agentic Web runtime, visitor's own key, WPCG and WPSC staging as peers | done, on staging |
| 2 | Generated cards with source, link, save, calendar and share | done, on staging |
| 3 | Both staging Agentify agents accept the app for newsletter sign-up and enquiry | done (staging only) |
| 4 | Design pass: spacing and type scale, 44px targets, icon tab bar, date blocks, empty and loading states | done, on staging |
| 5 | Design pass 2: Now mirrors the home page (totals, event row, 2 deals, featured businesses, news, newsletter) as picture cards | done, on staging |
| 6 | Events limited to the latest six; Find local shows featured businesses only | done, on staging |
| 7 | In-app detail screens for events, businesses, deals and news; site addresses in one setting (`pack/wpcg.json`) | done, on staging |
| 8 | A full agent run on a phone with Gaurav's own AI key | Gaurav |
| 9 | Alerts (push notifications) | not started |

Checks: AG-E1 to AG-E7 (who the agent may contact, what reaches the screen, no personal details, local storage,
calendar files, caching) and DS-E1 to DS-E4 (touch targets, type scale, dates, reduced motion) and NOW-E1 to NOW-E4 (home picks mirrored, fallback, privacy fence, six latest events, featured only) and ITEM-E1 to ITEM-E3 and SITE-E1 (detail screens, one site setting). 31 checks pass.
Verified without a key on staging: the agent starts with its 10 actions, quick answers work, the agent comes back
after a reload. Not verified: model answers, the cards from a real turn, the consent cards and the partner windows.
