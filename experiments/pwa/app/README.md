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

## Agent and generated cards (X1, 18 Dec 2026)

Gaurav: "No change just update the same PWA with agentic and genUI EXPERIENCE". Same app, same staging address.

- **Ask has two modes.** Quick answers are the website assistant's own rule-based answers and need no AI key. Agent runs
  the existing Agentic Web runtime (copied unchanged into `web/public/agent/runtime/`) on the visitor's own key, which
  stays in the browser. It reads WPCG's public index itself and asks the WPCG and WPSC staging agents (closed peer
  list, a consent card per site). Writes on a partner (WPCG newsletter, WPSC enquiry) open that site's own window, and
  personal details are typed there, never in the app.
- **Generated cards.** The agent shows results with `website_show`: up to 8 cards, each with its source (WPCG or WPSC),
  a link to the real page, and Save, Add to calendar (only when the source gave a date) and Share. Dates, times, prices
  and places come only from the source. Saved items and followed topics stay on the phone.
- **Partner lines (staging only).** The app's address was added to the `callers` of `subscribe_newsletter` (WPCG
  staging) and `send_enquiry` (WPSC staging) in `wp-content/plugins/agentify/agent/agentify.json`. Undo: restore
  `agentify.json.bak-20261218` beside it on each site.
- Checks AG-E1 to AG-E7 in `evals/agent.test.ts`. Not done: alerts (push notifications).

## Design pass (X1, 18 Dec 2026)

Gaurav asked for better UI, learning from mobile app design skills on skills.sh without following them blindly. Taken:

- One spacing scale (4, 8, 12, 16, 24, 32) and four type sizes (13, 15, 17, 22) with two weights, so screens read as
  one system.
- 44px touch targets; a tab bar with icons over labels and a 56px cell; chips 40px.
- Primary input in the thumb zone: Ask's question box sits at the bottom, above the tab bar.
- Values over labels: events lead with a date block (the day number large); listings lead with their picture, or an
  initial when they have none.
- Every empty state says what's missing and offers a next step; loading shows skeleton cards.
- Soft navy-tinted shadows in place of grey borders; reduced motion respected.

Left out on purpose: very large section padding, glows and blur effects, and cutting the tab bar to five (that changes
what the app offers, so it is Gaurav's call). Checks DS-E1 to DS-E4 in `evals/design.test.ts`.

## Design pass 2: Now mirrors the home page (X1, 18 Dec 2026)

Gaurav: "Too textual … only show data which reflects home page - eg 2 deals is missing, only featured listings,
newsletter, events as cards, high level totals etc". Now shows what the WPCG front page shows, in the same order:

- Totals as four tiles (upcoming events, classes and activities, local deals, featured businesses), from the site's
  own portal-stats plugin; a tap opens that tab.
- Events and classes as picture cards in a sideways row, with a date chip; an empty row says so and offers past events.
- Member deals as picture tiles (the deals the home page shows, ending dates from the offer).
- Featured businesses only, business directory only, picture or initial, deduped the way the home page does.
- Latest news as picture cards; the newsletter as a cover card with Read it and All issues; a join banner.

How: `wordpress/mu-plugins/wpcg-app/home.php` reads the same sources as the home page's shortcodes, and
`filter.php` fences what reaches the app (listed fields only, no partner contact details or codes, web links only).
When the site gives no home picks, Now falls back to the index. Text per card is a title and one line.

Skills read: four skills.sh pages (mostly short), ceorkm's mobile-app-ui-design and the ui-skills.com Mobile App Design
collection. Taken: photos before initials before icons, one 8pt grid, at most four type sizes, values over labels,
rounded cards with soft tinted shadows, empty states with a next step, 44px targets. Checks NOW-E1 to NOW-E4 in
`evals/now.test.ts`; 25 checks pass.

Then (18 Dec), Gaurav: "Can you limit events to last six only - listings to featured listing". Events on Now and the
Events tab are the six latest: upcoming first, then the latest past ones, each marked Past (the site has no upcoming
events today). With the home-page block, Find local lists the featured businesses only (11 in the business directory;
the site's own total tile says 12 because it also counts a member-deal listing). Ask's search is unchanged. Checks
NOW-E5 and NOW-E6; 27 pass.

Then (18 Dec), the More page: Gaurav asked for a better join call to action with only news removed ("only news comes
off", "Just better views"). More now opens with one join card (WPCG picture panel, the plans and prices as the site
lists them, one button to WPCG's own join page). Get involved, About and Contact are icon tiles in the Now style; add to
home screen is one card. Join and Contact each show once. The AI key settings stay in Ask.

## In-app detail screens and one site setting (X1, 18 Dec 2026)

Gaurav: "why it opens all links in website- shouldn't it be fully navigable- all links were indexed in WPCG", then
"Yes, do that" to in-app detail screens, and "keep the main url in config to port it to live website".

- Events, classes, local businesses, member deals and news open in the app at `/app/view?u=<page address>`: picture,
  key facts (when, where, cost; category and address; business and end date; posted date), the text of the page, and
  Add to calendar, Save, Share, Back. "View on website" is a small link at the bottom. Cards on Now, Events, Find local
  and Deals, and the cards and quick answers in Ask, open these screens; WPSC items Ask shows open the same screen
  from what the agent returned. Back and the phone's own back return to the list where it was.
- Built from the indexed data plus the home block (`home.php` now adds the page text, the event address, the
  business address and website, and for deals the category, details, how to claim and the business website). Nothing
  is made up: a fact the site does not have is left out. The offer code never reaches the app: wherever the deal text
  repeats it, it reads "the member code", and the deal screen says members get it on the WPCG website.
- Join, newsletter sign-up, enquiries and the newsletter PDF still open on the WPCG or WPSC website.
- Site addresses live in one place: `pack/wpcg.json`, `"target"` and `"sites"` (staging and live, WPCG and WPSC).
  `npm run copy-ask` runs `scripts/sites.mjs`, which writes the agent's peers, card hosts and network file from it.
  On WordPress the app's own address follows the site (`home_url()`), so the plugin needs no change. To go live: set
  `"target": "live"`, run `npm run build:wordpress`, deploy the plugin to live WPCG (only on Gaurav's go-ahead).
  Live WPSC needs the same Agentify agent path as staging for the agent's WPSC actions.
- Checks ITEM-E1 to ITEM-E3 (every kind found, privacy fence, one item per address) and SITE-E1 (one place for site
  addresses); 31 checks pass.


## X1 fixes and live WPCG (18 Dec)

Gaurav's feedback, fixed on staging (commit 85a7d71) and then put on live WPCG at his go-ahead ("put it on live if it
is anyway not making any change ... Just update it on a live"):
- More: plan tiles are pay buttons for each plan's checkout page (from the site's membership plugin, so they follow the
  site); the home page's six quick actions as tiles (in-app where the app has the screen, else the site or form).
- Find local: the six Local Guide tiles (open in the app), six featured businesses first, then "Explore more".
- Pictures: news, listings, events, deals and Ask answers use the home page's pictures; the build keeps the last good
  home block if a source is briefly unavailable (that is how deals and pictures went missing).
- Data: `pack/wpcg.json` target is `live`. An app installed on a site shows that site's own data, so the staging
  copy still shows staging data; tomorrow's market (19 Dec) is only on live.

**Live WPCG:** https://wentworthpointcommunitygroup.com.au/app/ (same files, same commit). Additive only: three new
paths, plus the app's own option `wpcg_app_last_build` and cron event `wpcg_app_refresh`. Nothing else on live changed;
the home, events, join and local guide pages were byte-identical (text) before and after. One LiteSpeed cache entry for
`/app/` (a 404 cached by the pre-install check) was purged. Not added on live: the app to the Agentify `callers` list,
so the agent's newsletter sign-up and enquiry steps are not open to the live app.

Undo on live: delete `wp-content/mu-plugins/wpcg-app.php`, `wp-content/mu-plugins/wpcg-app/` and
`wp-content/uploads/wpcg-app/`, then `wp option delete wpcg_app_last_build` and
`wp cron event delete wpcg_app_refresh`.
