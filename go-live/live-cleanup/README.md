# WPCG live clean-up: 12 Dec 2026

Gaurav's answer on the step 2 list (`go-live/live-delta/LIVE-DELTA-20261212.md`):
- hide or unpublish sample and placeholder content, and don't delete it;
- use each partner's real link where one exists, otherwise hide the link;
- run partner links and the other fixed lists through wpDataTables.

Done on staging first, then on live. Both runs used the same `apply.php`, which you can run again safely.

## Backup (before any change)

`~/backups/wpcg-live-20261212T094531Z/` on Hostinger and on the VPS:
- `db.sql.gz`: 201 tables + 4 views;
- `wp-content.tar.gz`;
- `wp-config.php` and `.htaccess`;
- `SHA256SUMS`, verified on both copies.

## wpDataTables

- **Package:** Gaurav's upload `wpdatatables-dev.zip`, which is wpDataTables 9.0 by Melograno Ventures. The repo's brain notes record his 5-site licence.
  - Installed without the build and test files (`e2e/`, `jenkins/`, `bin/`, `Makefile`, `build.sh`); that leaves 3,742 of 3,791 entries.
  - Scanned first: no obfuscated code.
  - Before this, it was not installed on any Hostinger site.
- **Licence:** not activated, because no licence key is available to this session. The tables work without one; automatic updates need it.
- **Tables:** three admin-editable ("manual") tables, edited in WP admin under wpDataTables. Each row has **On site** (Yes or No) and a **Note**. A row set to No stays in the table but is hidden on the site.

| Table | Used on | Rows (On site) |
|---|---|---|
| WPCG partners | home, `/community-partners/` | Metro Global, Oracle, Billbergia (Yes); CHIDIAC, Leaf Cafe, Bosphorus (No) |
| WPCG newsletter issues | `/newsletters/` | August 2026 (Yes); May 2026, November 2025 (No, no files exist) |
| WPCG venues | `/venues/` | Community Centre, Sports Facilities, Library & Community Spaces (all Yes) |

- **How the cards are drawn:** the mu-plugin `wp-content/mu-plugins/wpcg-lists.php` draws the existing card designs from these tables, using the shortcodes `[wpcg_partners]`, `[wpcg_newsletters]` and `[wpcg_venues]`. The pages' HTML blocks keep their CSS; only the hard-coded card lists became shortcodes.
- **Why not wpDataTables' own grid:** it would have replaced the designed cards.

## What changed on live

| Item | Change |
|---|---|
| Partner links (home, `/community-partners/`) | Now from the table:<br>• Metro Global and Oracle → their partner-offer pages (were 404)<br>• Billbergia → billbergia.com.au<br>• "Explore our Community Partners" → `/community-partners/` (was `/partners/`, 404) |
| Placeholder partner cards | Home "NEXT PARTNER / IT CAN BE YOU" ×3 hidden (not in the table) |
| Partner calls to action | Hidden, because no partner form exists:<br>• "Interested in becoming a Community Partner?" link (`/partner-with-wpcg/`, 404)<br>• "Express interest in partnering" block (`YOUR-EOI-FORM-URL`) |
| Newsletters | May 2026 and Nov 2025 cards (placeholder URLs) hidden through the table |
| Venues | Placeholder images replaced with the media-library photo of the Community Centre & Library. Sports card shows without a photo |
| Community Services | "Offer a Class or Activity" card hidden (`REPLACE_OFFER_ACTIVITY_FORM_URL`) |
| Local Guide, Recreation & Outdoors | `/local-guide/transport-parking/` (404) → `/local-guide/getting-around/` (the real page) |
| Carols event (2173) | "More details at" the Marina Square 404 page removed. Event website field hidden (kept in `_wpcg_hidden_event_url`) |
| Explore Wentworth Point post (743) | Missing image removed |
| Unpublished (draft, not deleted) | • Starter-template pages FAQ 98, Our Mission 99, Services 100, Reviews 101 (made-up testimonials), Pricing 102<br>• Local Jobs 2209, Volunteering 2210, and their menu items 2213, 2214<br>• Empty "Member Event" 1441<br>• "Easter Egg hunt - TBC" 756 |
| Duplicates | • Organiser Cambridge Markets 1098: event 1548 moved to 934, then 1098 drafted<br>• Organiser Little Rainbow Makers 1775: unused, drafted<br>• Venue Wentworth Point Town Centre 851: event 850 moved to 846, then 851 drafted |
| Page 1676 | Title "Family & Education in Wentworth Point" (was empty) |
| Event 948 | Slug `948` → `lets-talk-local-with-the-lord-mayor`. The old URL 301-redirects |
| Listings | Website hidden on Bosphorus 612 (Outlook safelinks to a review site) and Santoor 736 (site doesn't answer). Kept in `_wpcg_hidden_website` |
| Home browser title | AIOSEO home title `#site_title`. The title was "Name - Name" and is now "Wentworth Point Community Group" |
| Assistant emails | `fx_agentic_wpcg_lead_to` and `agentify_recipient`: from the admin email (Gaurav's own) to WPCG's address on the Contact page |
| Indexes | fx-agentic and agentify rebuilt, so the hidden posts drop out of the assistant |

Not changed, because they need a choice:
- the tagline;
- listings with no image, description or contact details (Fone Galaxy);
- the LaundDry offer title;
- alt text and SEO descriptions;
- the 4 "density" drafts (already not public);
- the assistant's "phone" routing (code; staging first);
- the nightly index cron.

Correction to the step 2 list: the "Mobile" menu (71) with the 404 Home link is not assigned to any menu location, so visitors never see it. Left as is.

## Checks (live, after)

- Acceptance: 31/31, logged out, desktop and phone (`evidence/live-acceptance/`).
- The changed pages on desktop and phone:
  - no leftover shortcode or placeholder text;
  - no broken images;
  - 62 linked URLs checked, none broken;
  - screenshots in `evidence/screens/`.
- These all return 404:
  - the hidden pages `/reviews/`, `/pricing/`, `/faq/`, `/our-mission/`, `/services/`, `/local-jobs/`, `/volunteering/`;
  - the events Member Event and Easter Egg hunt.
- `/event/948/` → 301.
- The `error_log` in the live root came from this morning's read-only audit query (a bad regex), not from these changes. It was removed.

## Undo

Before-states are in the option `wpcg_cleanup_20261212_undo`, and page edits have normal WordPress revisions.

- **Everything:** restore the backup above.
- **Targeted**, in the live folder, in this order:
  1. Pages: restore the revision before 12 Dec ~10:00 UTC for 1699, 1887, 1838, 96, 1657, 1672, 1883, 2173 and 743. Do this before removing the mu-plugin, or the shortcodes show as text.
  2. `wp post update 98 99 100 101 102 2209 2210 1441 756 1098 1775 851 --post_status=publish`; menu items: `wp db query "UPDATE wp_posts SET post_status='publish' WHERE ID IN (2213,2214)"`.
  3. Moves: `_EventOrganizerID` of 1548 back to 1098; `_EventVenueID` of 850 back to 851. Slug of 948 back to `948`. Title of 1676 back to empty.
  4. Websites: copy `_wpcg_hidden_website` back to `_website` (612, 736), and `_wpcg_hidden_event_url` back to `_EventURL` (2173).
  5. AIOSEO: `UPDATE wp_aioseo_posts SET title=NULL WHERE post_id=1699`. Options: values in `wpcg_cleanup_20261212_undo`.
  6. `rm wp-content/mu-plugins/wpcg-lists.php`; `wp plugin deactivate wpdatatables`. The three tables stay in the database until deleted in wpDataTables.
