# WPCG Assistant on staging: read-only, site search, answers with no AI key (5 Dec 2026)

Branch `wpcg/fe-156-assistant-site-search`. Linear: FE-156 (WPCG half).
Same design as the WPSC Assistant (`wpsc-delivery`, `capabilities/agentic-web/club-assistant`, `fx-agentic-wpsc` 0.2.2),
ported to WPCG's content: events (The Events Calendar), venues, the business directory (Directorist), partner offers,
news and pages.
Target: WPCG staging (darkorchid) only. **Live WPCG was not touched.**

## What changed on staging

| Change | Undo |
|---|---|
| Installed and activated plugin `fx-agentic-wpcg` (0.1.0, then 0.1.1, 0.1.2 and 0.1.3 the same day) | `wp plugin deactivate fx-agentic-wpcg && wp plugin delete fx-agentic-wpcg` |
| Index written to `wp-content/uploads/fx-agentic-wpcg/site-content.json`; options `fx_agentic_wpcg_page_cache` and `fx_agentic_wpcg_last_build`; daily cron `fx_agentic_wpcg_full_rebuild` | Delete the folder and the two options (the deactivation hook clears the cron) |
| Retired mu-plugin `fx-agentic-wpcg-p1.php` (the P1 BYOK loader), moved to the backup folder as `fx-agentic-wpcg-p1.php.retired` | Move it back to `wp-content/mu-plugins/fx-agentic-wpcg-p1.php` |
| LiteSpeed cache purged after the 0.1.3 install | — |
| 0.1.4: WPCG colours and logo instead of WPSC's. Navy `#2b2f72` and yellow `#ffde59` taken from the WPCG logo (the Kadence palette on staging is still the theme default). Yellow backgrounds carry navy text (white on yellow is unreadable). The widget logo was the WPSC crest; it is now the WPCG logo from the site's media library | Reinstall `~/backups/fx-agentic-wpcg-0.1.3.zip` with `wp plugin install --force` |
| 0.1.5: colours and fonts from the WPCG brand kit (branch `wpcg/brand-kit-and-brain`, `brand/brand-kit.yaml`): navy `#2E3975`, yellow `#EDE1A0` with navy text (8.1:1), sky blue `#3D93DB` for hover borders, Montserrat headings and Open Sans body (the site loads neither font yet, so the system sans is used until the theme does) | Reinstall `~/backups/fx-agentic-wpcg-0.1.4.zip` |

Backup before the change: `~/backups/wpcg-fx-agentic-20261205T063558Z/` on the Hostinger account, holding `db.sql.gz`
(mysqldump, 2.7 MB, "Dump completed") and the original P1 loader. Plugin zips for every version are in `~/backups/`.
The old P1 bundle under `wp-content/mu-plugins/agentic-wpcg/` was left in place and is no longer loaded.

## What the index holds, and what it leaves out

| In the index | Left out |
|---|---|
| 138 public pages: 45 news posts, 32 event pages, 31 directory listing pages, 29 site pages, 1 partner offer | Users and members; member directory, member and customer portals, profile, account, login, registration, ticket, cart, checkout and payment pages; Directorist and ProfilePress template pages |
| Records: 32 events (start, end, venue, organiser name, categories), 10 venues (address), 29 directory listings (category, area, website), 1 partner offer, 8 event, 7 directory and 8 news categories | Organiser email and phone; listing phone, email and street address (records only); partner contact name, email and phone, internal notes, source submission and offer code |
| The Contact page with the group's public email | Email addresses on every other page (replaced with "[email on the page]") |
| — | Partner offers without publish permission (3 of 4 have `_wpcg_cpo_publish_permission` = 0), in both records and pages |

## Results

| Check | Result |
|---|---|
| `build.sh`: runtime identical to agentic-web `ffae6f2`; `build_network.mjs --check` | Pass |
| Node tests (fixture) | 6/6 pass; each model call sends 7,860 characters of prompt and tools |
| Node tests on the real staging index (`evidence/site-content-20261205T064959Z.json`, kept local) | Pass: 23 visitor questions get the right page and facts; 4 questions the site doesn't cover get the Contact page; no email other than the group's public one in any answer; no banned paths or fields in the index |
| Index build (`wp fx-agentic index build`) | 189–239 s for 138 pages (WPSC: 11 s for 60). The site is slow to render pages; fine for the nightly and save-triggered rebuilds, which reuse unchanged posts |
| Search speed | 6 searches over 138 pages in 111 ms; answers well under 50 ms each |
| `check_partner.mjs` (pinned upstream `ffae6f2`) against `/wp-content/plugins/fx-agentic-wpcg/assistant/wpcg_website_assistant` | **OK, no warnings**: callable from other sites |
| Public files: manifest, network, `links.json`, `site.js`, `site-actions.js`, `site-answer.js`, runtime, bridge, `.well-known` | 200, JS as `text/javascript`, JSON as `application/json`, `Access-Control-Allow-Origin: *` |
| Homepage | Exactly one `#agent-app`; loads `fx-agentic-wpcg/assistant/site.js?v=0.1.3`; the P1 bundle is not loaded; index URL is https |

Sample answers (no key): "what events are on" → no upcoming events, the three most recent, and the events calendar;
"find a local painter" → Orange Painting Pty Ltd; "I need a plumber" → the directory has none yet, with the directory
and Contact links; "is membership free" → no: General Member $20/year, Local Business $99/year, and what each includes;
"how do I list my business" → Local Business membership $99/year; "council rates" → the Contact page.

## Fixed along the way

- The Events Calendar hides past events from normal queries, so the first build had 0 event records. The index now
  reads all events, so the assistant can say there are no upcoming ones and show the recent ones.
- WPCG's theme hard-wraps sentences in its HTML, which split them across lines in the index. Line breaks inside text
  are now spaces.
- Answers about events, offers, the directory, joining and listing a business were tuned on the real index (wrong
  event matches from words like "the", venue questions answered as events, no answer when a trade isn't listed).

## Content gaps the assistant exposes

- **No upcoming events.** The latest event on the calendar is 24 Oct 2026.
- **No current partner offers.** The one offer with publish permission (Barber Dept) ended on 10 Sep 2026.
- 18 of 29 directory listings are filed under all six categories, so category browsing is meaningless for them.
- The directory has no plumber, electrician, dentist or doctor.
- `/newsletter-archive/` and `/wpcg-diwali-fundraiser/` render empty.

## Not done yet

- **Browser check.** Headless Chromium cannot start on the VPS (missing `libnspr4`; installing it needs sudo). Not checked in a browser yet.
- **A chat with a real model key** (same gap as WPSC R5).
- **Mount on every page** (R4; today the front page only, as on WPSC; filter `fx_agentic_wpcg_should_mount`).
- **Peer rule and the WPSC↔WPCG digest** (FE-157).
- **PII scrub of darkorchid** (8 real-looking user emails) before the assistant is shown publicly. The index excludes users, but the site still holds them.
- **wpDataTables**: not installed on staging; see the hand-over note for where it fits.
