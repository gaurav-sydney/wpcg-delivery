# WPCG live vs staging delta: 12 Dec 2026

Step 1 of "move staging to live". Read-only: WP-CLI reads, `SELECT`s and anonymous REST GETs. **Nothing was written to
live or staging.** One slip: two temp result files were briefly written to the Hostinger account home (`~/tmp_delta_*.tsv`,
outside both sites). They held no data and were removed straight away.

- Live: `wentworthpointcommunitygroup.com.au` (Hostinger u791821020, `~/domains/wentworthpointcommunitygroup.com.au/public_html`)
- Staging: `darkorchid-swallow-433462.hostingersite.com` (same account)
- Item list: [delta-items.csv](delta-items.csv). Queries used: [queries/](queries/). Re-run them through `wp db query` / `wp eval-file -` over stdin.

## 1. Access check

| Check | Result |
|---|---|
| Repo | `gaurav-sydney/wpcg-delivery` is checked out at **`~/src/wpcg-delivery`** (not `~/wpcg-delivery`). Fetched; `main` = 43b0bea, up to date |
| SSH | `ssh -p 65002 -i ~/.ssh/agentic_web_hostinger_ed25519 u791821020@145.223.108.140` works. Config is in `~/.config/agentic-web-lab/hostinger.env`, with no `~/.ssh/config` alias |
| WP-CLI | WP-CLI 2.12.0. Both sites run WordPress 7.2, table prefix `wp_`, Kadence 1.6.0.2 |
| REST, live | `/wp-json/` 200. posts 48, pages 62, listings 32 (public counts). `tribe/events/v1` 200. **Site name is empty** |
| REST, staging | `/wp-json/` 200. posts 45, pages 64, listings 31. `tribe/events/v1` 200. Name "Wentworth Point Community Group" |

## 2. When staging was made

Staging was cloned from live on about **12 Oct 2026**. Evidence: staging files are stamped 2026-10-12 04:13, the last row
that is identical on both sides is a partner offer dated 1 Oct, and the first live-only change is 15 Oct. All IDs up to
2167 match on both sides. After the clone, live and staging each created their own IDs from 2168 up, so **ID 2168 is two
different things** (live: Diwali image; staging: a draft ProfilePress course). A plain database copy in either direction
would collide.

## 3. What is new or changed on live (not on staging)

Nearly every live change since the clone was made by the **`Muse` user** (ID 13, editor + administrator, created 26 Nov).
Muse writes through the live-only `wpcg-muse-api` plugin. 52 of the 54 live-only items are by Muse. The other 2 are by
RobinReach (social publishing).

### Content

| Area | Live-only / changed | Detail |
|---|---|---|
| Posts, published | 3 new | `exclusive-sponsor-deals-metro-global-property` (RobinReach, 28 Nov), `local-jobs` and `volunteering` (job openings, 29 Nov) |
| Posts, drafts | 21 new | "Top 10 Real Estate Agents", "Wentworth Point, by Wentworth Point", "WPCG Job Board — pick a gig", 12 near-duplicate "Bennelong Cove" drafts (3 Dec), "Getting Around Wentworth Point", "Breakfast & Brunch" (11 Dec), 3 "density" drafts (11 Dec) |
| Post trashed | 1 | 2140 "Wentworth Point schools and education" (staging still has it as a draft) |
| Events | 2 new + 1 venue | "Christmas Carols in the Park" (2173) and "WPPS Summer Fair 2026" (2178), new venue "Marina Square Town Centre Park" (2174). Diwali Festival (1555): featured image swapped to 2168 |
| Listings | 1 new, 2 edited | New: **Fone Galaxy** (2200; the listing flow points at live). Edited: **WPSC** (918), description rewritten and SEO description added. **Orange Painting** (2090), description and map pin changed. Staging also edited 2090 (`fx_source=wpcg-agentification`), so this one is a **conflict** |
| Pages | 4 edited, 1 unpublished | **Home v2** (1699, the front page): adds a "Quick actions" block (Find a class, What's on, Submit a deal, List your business, Offer a class). **Member Portal** (1404): rebuilt as the "Operations Hub V4" (wpcg-v4 classes), plus new pattern `wpcg-operations-hub-v4` (2191). Drafts "Member Portal V2/V3" (1964/1977) updated. Old **Home** (95): set to **draft** on live |
| Menus | 2 items | `left-menu` gains **Local Jobs** and **Volunteering** (2213, 2214). The other 16 menu rows were only re-saved |
| Additional CSS | 1 | Kadence custom CSS (1168): +79 lines of "Mobile tidy-up for the WPCG homepage listings v2" |
| Tags | 9 new | baylink, breakfast, brunch, cafes, ferry, local-guide, parking, transport, wentworth-point |
| Media | 23 attachments / 111 files (~20 MB) | Carols poster, Fone Galaxy banner, RobinReach image, WPCG logo, 2 email images, job card, 15 Bennelong/density images (Dec), 3 phone photos, and the Diwali image (in `2026/07`). 3 `pp-avatar` files |
| Classes | none on the site | Classes live in the Google Sheet and TidyCal (via n8n FRA-26), as expected. Nothing to move |

### Site config and code (live only)

| Item | Live | Staging |
|---|---|---|
| Plugin `wpcg-muse-api` 1.0.0 | active (installed 28 Nov), REST `wpcg-muse/v1`, options `wpcg_muse_api_key*` | absent |
| User `Muse` (13) | editor + administrator | absent |
| `google-analytics-for-wordpress`, `integration-google-drive` | active | inactive |
| `profilepress-pro` | **4.18.0** (31 files changed, 165 new) | 4.15.3 |
| `blogname` (site title) | **empty**. Looks accidental; do not copy | "Wentworth Point Community Group" |
| User `WPCGGPT` (3) | deleted | still there |
| `llms.txt` | regenerated 11 Dec | different |

Everything else (all other plugin and theme code, terms, term links, plans, forms, roles apart from staging's
`fx_agent_role`) differs **only by domain**. The domain-only differences are in ProfilePress sender, subjects, Stripe
webhook URL and receipt logo, the Kadence header button, AIOSEO, Give and TEC settings.

## 4. What staging has that live doesn't (keep when moving)

- Plugins `agentify` 0.1.1 and `fx-agentic-wpcg` 0.3.3, mu-plugins `agentic-wpcg/` and `fx-wrapper`, the `hostinger`
  plugin, role `fx_agent_role`, options `agentify_*`, `fx_agentic_wpcg_*`, `custom_logo` and `blogname`.
- Media `2026/11/fx-wpcg-logo.png` (2172), plus the draft ProfilePress course (2168, will collide).
- Page `customer-portal` (1445), already removed on live. Probably drop it.

## 5. Problems in staging that must be fixed at cut-over

- **49 posts and 26 options hold the staging domain.** A search-replace is needed (serialised-safe: `wp search-replace`).
- **The search-replace already broke 2 links:** `links.wentworthpointcommunitygroup.com.au` became
  `links.darkorchid-…`, for example the mobile menu "Newsletter Form". A blind reverse replace fixes these, but check them.
- The ProfilePress **Stripe live webhook** URL points at staging. Stripe must keep calling the live URL.
- `hostinger-preview-domain` and the `hostinger` plugin are staging artefacts.

## 6. What to bring across, and how (proposal, not done)

Recommended: **don't overwrite live with staging's database.** Live is the newer system of record for content, and Muse,
n8n and RobinReach keep writing to it. Instead, move **staging's code and config** onto live, and bring across **only the
staging-only content** that is wanted.

1. **Keep on live as-is (no action):** every live-only post, draft, event, venue, listing, media, tag, menu item and CSS
   change above, plus the `wpcg-muse-api` plugin, the Muse user and ProfilePress Pro 4.18.0.
2. **Deploy to live from the repo:** `agentify`, `fx-agentic-wpcg`, mu-plugins `agentic-wpcg`/`fx-wrapper`, options
   `fx_agentic_wpcg_*`/`agentify_*` with live values, and role `fx_agent_role`. Do this from `wpcg-delivery`, not by
   copying the staging folder, with a backup (UpdraftPlus or tar plus `wp db export`) first.
3. **Fix on live:** set `blogname` back to "Wentworth Point Community Group" (confirm the empty value isn't intentional),
   and set `custom_logo` if staging's logo is the wanted one.
4. **Decide per item:**
   - Orange Painting (2090): edited on both sides. Live has the newer description; staging's agent edit has the
     Wentworth Point map pin. Live's pin (-33.716, 150.955) is about 15 km away.
   - Bennelong Cove: 12 near-identical drafts. Pick one, delete the rest (on live, separately).
   - 2168 ProfilePress course draft on staging: re-create on live only if it's wanted (new ID).
   - Staging page `customer-portal` and user `WPCGGPT`: leave them removed.
5. **If a full staging → live push is still preferred:** first re-sync staging from live (fresh clone), re-apply the
   staging-only code and config from step 2, and only then push. Otherwise ~54 live items and the Muse integration are
   lost.
6. **Flows:** the n8n listing workflows (`capabilities/directory/business-listing/integrations/n8n/*`), Muse and
   RobinReach already target live, so no change is needed. Pause them during any cut-over window.

---

# Go-ahead run: 12 Dec 2026 (Gaurav: "Go-ahead for WPCG, in this order")

Decisions taken on the way (Gaurav, 12 Dec): install fx-wrapper, the P1 bundle and `fx_agent_role` as well ("install all
three"); the assistant's email-only forms stay on and go to WPCG's inbox; live mode is `retrieval` (no model calls).
No WPCG inbox is recorded anywhere, so "WPCG's inbox" = live's `admin_email` (the address WordPress already mails).

## Step 1: live changes (done)

**Backup first** (03:29 UTC, before any change), kept in two places with checksums verified:

- Hostinger: `~/backups/wpcg-live-20261212T032934Z/` (`db.sql.gz` 201 tables + 4 views, `wp-content.tar.gz` 38,870
  files, `wp-config.php`, `.htaccess`, `SHA256SUMS`)
- VPS: `~/backups/wpcg-live-20261212T032934Z/` (same files)
- Note: `wp db export` fails silently on this host; the dump is `mysqldump` with a temporary defaults file.

**What changed on live**

| Change | Detail |
|---|---|
| `agentify` 0.1.1 | Built for live from `capabilities/agentic-web/community-assistant/assistant.yaml` by the factory's `build_assistant.py --env live` (kit astroblog@a65eb17, origin = live). Includes two runtime fixes staging's older build lacks |
| `fx-agentic-wpcg` 0.3.3 | From `capabilities/agentic-web/community-assistant/plugin/` (identical to staging's copy) |
| mu-plugins `fx-wrapper` + loader, `agentic-wpcg/` | From `go-live/assistant-extras/` (copied from staging into the repo first) |
| Role `fx_agent_role` "FX Agent" | 12 caps from `go-live/assistant-extras/fx_agent_role.json`; no user has it |
| Options | `fx_agentic_wpcg_mode=retrieval`; `fx_agentic_wpcg_lead_to` and `agentify_recipient` = live `admin_email` |
| Index | `wp fx-agentic index build` from WP-CLI: 143 pages, 34 events, 30 listings. agentify index built on activation |
| Site title | `blogname` = "Wentworth Point Community Group" (was empty) |
| Trash | 12 "Bennelong Cove:" drafts: 2218–2227, 2229, 2230 |
| Cache | LiteSpeed purged |

Not touched: Orange Painting (Kellyville pin is right: service area), all other content, Muse, RobinReach, ProfilePress.

**Undo**

- Everything: restore `db.sql.gz` with `mysql` into the live DB and untar `wp-content.tar.gz` over `wp-content/`.
  This also drops anything Muse or the flows wrote after 03:29 UTC, so prefer the targeted undo.
- Targeted (in the live folder):
  `wp plugin deactivate agentify fx-agentic-wpcg && wp plugin delete agentify fx-agentic-wpcg`;
  `rm -r wp-content/mu-plugins/{fx-wrapper.php,fx-wrapper,agentic-wpcg} wp-content/uploads/fx-agentic-wpcg`;
  `wp role delete fx_agent_role`;
  `wp option delete fx_agentic_wpcg_mode fx_agentic_wpcg_lead_to agentify_recipient agentify_index fx_agentic_wpcg_last_build fx_agentic_wpcg_page_cache`;
  `wp post untrash 2218 2219 2220 2221 2222 2223 2224 2225 2226 2227 2229 2230` (they come back as drafts).

**Watch:** the nightly full index rebuild runs through WP-Cron from a web request. The first web-triggered build died
(the host stops long web requests; a full build takes 130–190 s), and only the WP-CLI build succeeded. Incremental
rebuilds on each save are smaller and should be fine. Suggested fix: a Hostinger cron job, daily,
`cd ~/domains/wentworthpointcommunitygroup.com.au/public_html && wp fx-agentic index build`.

## Step 2: unprofessional things on live (listed, NOT changed)

> **Update 12 Dec (later):** Gaurav answered this list. The changes are now done on staging and live, with wpDataTables for the
> partner, newsletter and venue lists. See `go-live/live-cleanup/README.md` for what changed, what is hidden, what is still open,
> and how to undo it.

Most important first. "Suggested fix" is a proposal only.

| # | What | Where | Suggested fix |
|---|---|---|---|
| 1 | Mobile menu **Home** link returns **404** | `mobile` menu → `/?page_id=95` (old Home, set to draft 28 Nov) | Point it at `/` (front page is Home v2, 1699) |
| 2 | Old starter-template pages are public, with **made-up testimonials and awards** ("Alexandra T. Customer Title", "Award for Best Local G…") | `/reviews/` (101), `/pricing/` (102); also `/our-mission/` (99), `/services/` (100), `/faq/` (98) from the March 2025 starter import, header "Explore the **Wentworthpoint** Community Group" | Unpublish Reviews and Pricing now; rewrite or unpublish Our Mission, Services, FAQ (FAQ is in the mobile menu) |
| 3 | **Placeholder URLs** in page buttons and images (404) | `/community-partners/`: `YOUR-EOI-FORM-URL`; `/community-services/`: `REPLACE_OFFER_ACTIVITY_FORM_URL`; `/venues/`: `REPLACE_COMMUNITY_CENTRE_IMAGE_URL`, `REPLACE_LIBRARY_IMAGE_URL`, `REPLACE_SPORTS_IMAGE_URL`; `/newsletters/`: `MAY_2026_COVER_URL`, `MAY_2026_PDF_URL`, `NOVEMBER_2025_COVER_URL`, `NOVEMBER_2025_PDF_URL` | Fill in the real form/image/PDF links or remove the blocks |
| 4 | **Partner links on the home page go nowhere** (404) | Home and `/community-partners/`: `/partners/`, `/partners/billbergia/`, `/partners/bosphorus-turkish-food/`, `/partners/chidiac/`, `/partner-with-wpcg/`, `/community-partners/metro-global/`, `/community-partners/oracle-services/` | Point at the real partner pages (e.g. `/community-partners/marion-group/` pattern) or the partner offers |
| 5 | Jobs and volunteering pages say they're **not real yet**, and appear on the home page and in News | `local-jobs` (2209): "Sample listings to show how the board works — these aren't live"; `volunteering` (2210): "Under testing", "Test a new form or process"; both by "WPCG Assistant" (Muse), no image | Hold as drafts (menu items too) until real, or remove the test wording |
| 6 | A published **empty placeholder event** | "Member Event" (1441, 29 Apr 2026, no text, no venue) | Trash or make private |
| 7 | Page with **no title** | `/family-education/` (1676) | Title it "Family & Education in Wentworth Point" |
| 8 | Site **tagline empty**; browser title reads "Wentworth Point Community Group - Wentworth Point Community Group" on home | Settings > General; AIOSEO home title | Add a tagline; set the AIOSEO home title to just the name (or name – tagline) |
| 9 | Broken internal and external links | `/local-guide/` and `/local-guide/recreation-outdoors/` → `/local-guide/transport-parking/` (404); Carols event → `marinasquare.com.au/carols-in-the-park-2026/` (404); `/explore-wentworth-point/` broken image; LaundDry → `laundryload.com.au` and Santoor → `santoorindian.com.au` (sites down); Bosphorus website is an Outlook "safelinks" URL; LaundDry classified's website field holds a sentence ("Sign up using this link…") | Fix or remove each link (full list: `evidence/live/linkcheck.json`) |
| 10 | Directory listings with gaps | 18 listings have no image (mostly the April 2026 restaurant import), 18 have no description; Fone Galaxy (2200) has no phone, website or address; WPSC (918) no phone; "LaundDry - First Wash FREE !!" (1512) is an offer used as a listing title | Add images/descriptions or unpublish thin ones; complete Fone Galaxy; retitle LaundDry |
| 11 | Event titles and slugs | "Easter Egg hunt - TBC" (756, past); slug `/event/948/` for the Lord Mayor event; emoji in 8 post/event URLs (they work, but look odd when shared) | Retitle; give 948 a slug; leave emoji URLs (changing them breaks shared links) |
| 12 | Duplicate organisers and venues | Organisers "Cambridge Markets" ×2, "Little Rainbow Makers" ×2; venues "Wentworth Point Town Centre" ×2 | Merge into one each |
| 13 | Accessibility and search basics | 240 of 302 images have no alt text; 189 of 205 public items have no SEO description | Fix gradually, starting with the home page and menus |
| 14 | Drafts on the same topic as the trashed Bennelong drafts | 4 "density" drafts (2237, 2238, 2251, 2253), not public | Trash if WPCG stays out of advocacy |
| 15 | Assistant polish | Any question with "phone" goes to the contact answer ("phone repair" finds no shop) (`site-answer.js` contact rule); "View listing" and "Website" run together in cards; a listing with no image shows a broken-image icon | Fix in fx-agentic-wpcg (repo), then redeploy |

## Step 3: live checks (done, 31/31)

`capabilities/agentic-web/community-assistant/acceptance/acceptance-readonly.cjs`, logged out, desktop 1366×900 and
phone 390×844. Results in `evidence/live/`.

- The assistant answers "What events are on?" with event cards. It says no upcoming events are listed and shows the
  newest ones (Christmas Carols 5 Dec, WPPS Summer Fair 27 Nov, both past). "mobile repair" finds the newest listing
  (Fone Galaxy), and a restaurant question gives listing cards. No model calls, no JavaScript errors.
- **It can't write:** the chat sent no write request to the site. Logged-out writes to WP posts, listings, TEC events,
  `fx/v1` and Muse drafts are refused (401). agentify write (403), lead and subscribe without consent (400). The
  published post count is unchanged (48).
- No PHP error text on 6 key pages; no PHP error logs anywhere in the site folder.
- Muse: `/wpcg-muse/v1/ping` 200 (`active: true`); `/health` refuses without the key (401).

## Step 4: live → staging sync (done)

At about 04:05 UTC.

1. **Staging guard first:** `go-live/staging-guard/fx-staging-guard.php` → staging `mu-plugins/`. It is active only on
   the staging host or staging folder and inert anywhere else. It does four things:
   - blocks all outgoing mail (logged to `wp-content/fx-staging-guard-mail.log`, addresses masked);
   - blocks server calls to Stripe, PayPal, Square, SendFox, Brevo, Mailchimp, n8n (n8nitro), Windmill, Activepieces,
     Zapier, Make, RobinReach, Facebook, Instagram, Slack and Google Analytics;
   - switches off the SendFox forms in page content;
   - forces `blog_public=0`.
2. Saved staging-only options (226: LiteSpeed, Hostinger, Kadence licence status, assistant mode and test inbox) to
   `~/backups/wpcg-staging-keep-20261212T040352Z/options.ser` (mode 600).
3. **Database:** `mysqldump` of live piped into the staging DB (view DEFINERs stripped). Posts 1310, users 8, tables 205
   match.
4. **Address:** `wp search-replace` of `//wentworthpointcommunitygroup.com.au`, `\/\/…` and `%2F%2F…` to the staging
   address (635 + 106 + 44 changes, GUIDs skipped). Matching on `//` leaves `links.wentworthpointcommunitygroup.com.au`
   alone, so **the two broken `links.` links are fixed** (0 `links.darkorchid` left). Emails keep the live domain, and
   the guard blocks mail anyway.
5. **Media:** `rsync --delete` of `uploads/` (112 files in, 11 staging-only files out; file lists now identical).
   **Code parity:** `wpcg-muse-api` and `profilepress-pro` 4.18.0 copied from live (the DB expects them).
6. **Staging settings:**
   - Restored the 226 options and set `blog_public=0` in the DB.
   - **Muse:** staging got its own random key, so live's key does nothing on staging.
   - **ProfilePress Stripe:** disabled and set to test mode; live secret, publishable, webhook secret, endpoint id and
     user id cleared. Staging can't charge cards or register webhooks.
   - Deactivated `google-analytics-for-wordpress` and `integration-google-drive`; re-activated `hostinger`.
   - Rebuilt both assistant indexes (143 pages, staging addresses only) and purged the cache.
7. **n8n, Windmill, RobinReach:** live's database holds no URLs for them; they only call live. Muse calls live. Nothing
   on staging calls them, and the guard blocks those hosts anyway.

Proven on staging: a `wp_mail` test was blocked and logged; calls to `api.stripe.com` and `fractedge.apps.n8nitro.com`
were blocked; wordpress.org is still allowed. All 210 sitemap pages have no SendFox forms, no links to live and no
`links.darkorchid` URLs.

## Step 5: staging checks (done, 31/31)

Same acceptance on staging (`evidence/staging/`): 31/31. Content parity with live is 616/616 rows identical (address
normalised). No PHP error logs.

Staging differs from live only in:
- the address;
- the guard;
- the Muse key;
- ProfilePress Stripe (off);
- the analytics and Google Drive plugins (off);
- `hostinger` (on);
- assistant mode `experimental` and test inbox;
- and the 226 restored staging options.
