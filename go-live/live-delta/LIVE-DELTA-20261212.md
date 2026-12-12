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
