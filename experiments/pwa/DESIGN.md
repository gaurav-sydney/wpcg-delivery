# WPCG PWA experiment: design check

Status: EXPERIMENT, design only (17 Dec 2026). Not part of the PRD or the feature register: Gaurav's rule (17 Dec) is
that the PWA stays out of the PRD until it works, is tested and he verifies it. Tracking: `LINEAR-PENDING.md`
P-WPCG-1 (Linear is full).

Idea (Gaurav, 17 Dec): the chat assistant's features as a PWA, "just a different surface for interaction", for push
notifications and a more app-like feel than chat. The PWA reads the same public data the assistant already reads.

Method: read-only. Code read on `main` (plugin `fx-agentic-wpcg` 0.3.3, partner surface `assistant.yaml`), the
`wpcg/live-cleanup` and `wpcg/fe-211-retro-prd-specs` branches, and the live site's public REST index and
assistant index, fetched anonymously on 17 Dec 2026. Nothing on staging or live was changed.

## 1. What the assistant uses today

The site assistant has no server of its own. It downloads one static index file and searches it in the browser
(`search_site_content`, `get_site_records` in `assistant/site-actions.js`); answers are built by rule in
`site-answer.js` (live runs in `retrieval` mode, no model calls, BL-A1). Its only server calls are three POST forms.

| # | Endpoint | Method, access | What it returns or does | Freshness |
|---|---|---|---|---|
| E1 | `/wp-content/uploads/fx-agentic-wpcg/site-content.json` | GET, public, static file | Whole-site index: `contact`, `links`, `pages[]` (url, title, kind Page/News/Event/Venue/Directory listing/Partner offer, updated, published, full text) and `records`: `events` (start, end, venue, organiser name, cost, categories, summary, image), `venues` (address), `listings` (category, area, tags, website, summary, image), `partner_offers` (business, offer, discount, deal type, category, details, starts, ends, status), `plans` (name, price, period, checkout URL), event, listing and news categories | Rebuilt 2 minutes after any edit to pages, posts, events, venues, listings or offers (WP-Cron, so it waits for the next site visit), plus a full rebuild daily at 03:30 Sydney. Live copy on 17 Dec: built 16 Dec 10:07 Sydney, generator 0.3.3, over 120 KB |
| E2 | `/wp-json/agentify/v1/index` | GET, public | Partner-surface index (FE-182): `pages`, `collections.events` (33: start, end, venue, cost, summary), `collections.businesses` (32: category, website, summary), `collections.news` (46: date, summary), `today` | Live copy on 17 Dec generated 14:40 Sydney the same day. Whether it is built per request or cached was not checked |
| E3 | `/wp-json/agentify/v1/write/{name}` | POST, origin-listed | Partner action `subscribe_newsletter` (consent, listed caller origins only) | n/a |
| E4 | `/wp-json/fx-agentic-wpcg/v1/form/{id}` | POST, public | Site forms `contribute` (expression of interest) and `list_your_business`; checked against the definitions, sent as one email, nothing stored | n/a |
| E5 | `/wp-json/fx-agentic-wpcg/v1/subscribe` | POST, public | Newsletter sign-up with consent (email, or SendFox by option) | n/a |
| E6 | `/wp-json/fx-agentic-wpcg/v1/lead` | POST, public | Enquiry, volunteer, joining, booking and other leads; one email; consent, honeypot, 5 per hour per visitor, 50 per day per site | n/a |

Also on live but not used by the assistant, and not for the PWA's first version:

- `/wp-json/fx/v1/listing/update`, `/fx/v1/event/create`, `/fx/v1/event/{id}`: admin write routes (F-86), need the
  agent role's capabilities.
- `/wp-json/wpcg-muse/v1/*`: content agent API (drafts, publish, media; F-81), authenticated.
- `/wp-json/mcp` lists `mcp-adapter-default-server` and `wpdatatables-mcp-server`, and `wp-abilities/v1` exists. Which
  abilities they expose needs a signed-in check; the repo has no WPCG admin MCP (F-86 says "MCP backlog").
- `/wp-json/tribe/events/v1/events`: The Events Calendar's own public API. Not used: it returns organiser records,
  which the assistant index deliberately leaves out.

## 2. Screen map

The PWA should not download E1 on a phone: it is the whole site's text. A Cloudflare Worker reads E1 (and E2 where
it is richer) and writes small per-screen JSON files, so each screen opens in one read from the edge cache. This is
the HomeBase template's shape (foundation + data port + domain pack; see §5).

| Screen | Source | Shows | Taps go to |
|---|---|---|---|
| Now (home) | E1 records | Next 3 events, newest current offer, latest 3 news items, join prompt | Each item's screen |
| Events | E1 `records.events` (`when: upcoming`, as `get_site_records`) | Upcoming list by date with image, venue, cost; Past tab | Event detail: date, venue, cost, summary, Add to calendar (`.ics` made on the phone), Open on website |
| Find local | E1 `records.listings`, `listing_categories` | Directory by category and area, search | Listing detail: summary, website; phone, email and street address stay on the website page (privacy rule in the index) |
| Deals | E1 `records.partner_offers` (status current) | Partner offers with discount and end date | Offer page on the website (offer codes are revealed only there) |
| News | E2 `collections.news` (date, summary) with E1 `pages` kind News for text | Latest posts | Post on the website |
| Join | E1 `records.plans` | Plans with price and period | Checkout on the website (payments stay on the site) |
| Get involved | Form definitions (§4 gap G4), E4, E6 | Contribute, List your business, Volunteer, Enquiry, as native forms with consent | E4 or E6 POST, straight from the phone |
| Settings | PWA only | Alert topics, newsletter sign-up (E5), install help, speed row | n/a |
| Ask | E1 via the assistant's own `SiteSearch` and `SiteAnswer` modules, in retrieval mode | The chat, for anything the screens don't cover, with the same cards | Same as the assistant |

Ask reuses code rather than copying it: `site-actions.js` exports `SiteSearch` and `site-answer.js` exports
`SiteAnswer`; both are browser ES modules. In the PWA they read the Worker's cached copy of E1 (fetched once, then
kept on the phone), so Ask works offline after the first use.

## 3. Push plan

Alert topics members choose in Settings (nothing chosen by default):

| Topic | Fires when | Found by |
|---|---|---|
| New events | An event is published | New id in `records.events` |
| Event changes | A followed event's date, venue or cost changes, or it is unpublished | Field change or missing id |
| Event reminder | The day before a followed event, 9 AM Sydney | Worker schedule from `start` |
| New deals | A partner offer becomes current | New id or status change in `records.partner_offers` |
| News | A news post is published | New News page in E1 or new id in E2 news |

Where the trigger lives, in two steps:

1. **X1, no WordPress change.** A Worker cron (every 15 minutes) fetches E1, compares it with the last copy, rebuilds
   the screen JSON and sends alerts for the differences. Alerts arrive within about 15 minutes of the index rebuild.
   The fetch also counts as a site visit, which keeps WP-Cron's rebuild moving.
2. **X2, instant.** A small new mu-plugin (`wpcg-pwa-hook.php`, in this repo) hooks
   `update_option_fx_agentic_wpcg_last_build`, which WordPress fires each time the index summary is saved after a
   rebuild, and sends a signed ping (HMAC, secret by name only) to the Worker's `/hooks/index-built`. The Worker then
   runs the same diff. No change to `fx-agentic-wpcg` itself, and nothing on any page changes.

New pieces to build:

- **Worker** (Cloudflare): `/screens/*.json` (edge-cached projections), `/index.json` (cached copy of E1 for Ask),
  `/push/subscribe` and `/push/unsubscribe`, cron diff, Web Push sender (VAPID keys as Worker secrets, names only in
  the repo), and `/hooks/index-built` for X2.
- **Subscriptions store** (D1 or KV): push endpoint, its keys, chosen topics, followed event ids, created date. No
  names or emails.
- **PWA**: manifest and icons (from the brand kit and the assistant logo), service worker (cache, push,
  notification tap opens the right screen), screens, Ask tab, Settings.
- **iPhone prompt**: iPhone and iPad give alerts only to an app added to the Home Screen (iOS 16.4 or later), and only
  after a tap asks for them. The PWA detects Safari not installed, shows a short "Share, then Add to Home Screen" card,
  and asks for alerts only from a button in Settings or after Follow on an event.

## 4. Gaps

| ID | Gap | Effect | Suggested handling |
|---|---|---|---|
| G1 | E1 is the whole site's text (over 120 KB on 17 Dec), not screen-shaped | Too heavy to load per screen | Worker projections (§2); Ask loads E1 once and keeps it |
| G2 | Two overlapping indexes: E1 has images, categories, offers and plans; E2 has news summaries but no offers or images | Two sources to reconcile | E1 is the main source; take only news summaries from E2 |
| G3 | The anonymous fetch on 17 Dec was cut off at 120 KB, before E1's `records` block | Records on live not yet seen, only in code and staging evidence | First Worker build checks `records` exists and logs counts |
| G4 | Form definitions have no GET route; they are only written into the page for the widget | The PWA can't read them | X0: copy into the WPCG pack config, with a check that compares field ids with a submit test. X2: a small public GET route |
| G5 | E4 and E6 limit 5 sends per hour per visitor IP | Sending through the Worker would share one IP for everyone | Phone posts straight to the WordPress route; confirm CORS on staging first |
| G6 | Newsletter issues and venues lists come from wpDataTables, not the index | No "new newsletter" alert, Venues not in screens | Later: add them to the index, or poll the Newsletters page |
| G7 | Event start and end are WordPress local time with no zone | Reminders could be off | Worker treats them as Australia/Sydney |
| G8 | Index rebuild waits for WP-Cron, which needs a site visit | Slow alerts on quiet days | X1 cron fetch counts as a visit; X2 removes the wait |
| G9 | No member sign-in in the PWA; member portal, member directory and gated offer codes are excluded from the index | Members-only features absent | Later, separate design |
| G10 | No committee write tools in the repo; live `mcp` servers not checked | Committee actions from the phone (approve a listing, publish an event) are not in v1 | Later: signed-in check of the live MCP servers, then decide |
| G11 | Public repo | Keys must never be committed | VAPID keys and the hook secret by name only |

## 5. Template fit (HomeBase pattern)

- **Foundation** (shared): app shell, service worker, push, phone cache, send queue, speed check.
- **Data port** for WPCG: `getScreen(name)` reads `/screens/{name}.json` from the Worker; `apply(command)` sends a
  form, lead or subscribe POST once. The send queue only retries when the request never reached the site, because
  these routes send email and have no repeat protection.
- **WPCG pack**: record types (event, listing, offer, plan, news), screens as config (§2), alert topics (§3), form
  definitions (G4).

The HomeBase reference build was not read for this check.

## 6. Increments and checks

| Step | Outcome | WordPress change | Checks (kept small) |
|---|---|---|---|
| X0 ([plan](X0-PLAN.md)) | Installable read-only PWA: Now, Events, Find local, Deals, News, Join, Ask | None | Each screen opens with 1 read; 390×844 screenshots; no phone or email field in any screen JSON |
| X1 | Alerts by topic from the 15-minute diff; iPhone install prompt | None | Test alert reaches an Android phone and an installed iPhone; unsubscribe stops it |
| X2 | Instant alerts and forms from a GET route | Small mu-plugin and route, staging first | Publish a test event on staging, alert within a minute; site pages unchanged |
| X3 | Follow an event, reminders | None | Reminder at 9 AM the day before |

## 7. Decisions for Gaurav

- ~~Which Cloudflare account hosts the Worker~~: the HomeBase account (Gaurav, 17 Dec).
- Address: a `workers.dev` address for the experiment, or a subdomain of the WPCG domain later (a DNS change).
- Who tries it first: everything shown is already public on the website, so a link is enough for testing.
- Before members get alerts, the website's privacy page should mention push alerts (the committee's call).
