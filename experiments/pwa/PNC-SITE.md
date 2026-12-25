# The P&C site: the WPCG website for the P&C's items on pnc.<WPCG domain> (P-WPCG-14)

- **Requester:** Gaurav (owner), 21 Dec 2026. **Kind:** new service (P&C hub, WPCG white label for the P&C), second
  deliverable after the P&C app (P-WPCG-10). Experimental like the app, so it stays out of the PRD (PR 1) until
  Gaurav verifies it.
- **His words:** "I want a live site, exactly a replica of WPCG, but with PNC branding, only PNC data with the same
  kind of hero. And if the chatbot tagging can remain same, if the chatbot can successfully filter the data and
  answer only about the PNC related stuff, is it possible? Should be available on the same PNC new domain".
- **Baseline:** the live WPCG website and its `/app/` are unchanged. Nothing in the WPCG database changes; the P&C site
  is the same WordPress, read through filters that only run for requests to the pnc. host (or the staging preview).

## L1: what it does

| Address | What |
| --- | --- |
| https://pnc.wentworthpointcommunitygroup.com.au/ | P&C website: WPCG layout, P&C name, logo, colours and items |
| https://pnc.wentworthpointcommunitygroup.com.au/app/ | P&C app (moved here from the subdomain's root) |
| https://app.wentworthpointcommunitygroup.com.au/ | WPCG app (unchanged) |
| staging `/?wpcg_brand=pnc` | the P&C site on staging, for that browser (`?wpcg_brand=off` ends it) |

**Same items as the P&C app** (P-WPCG-10, Muse's draft post 2295): P&C-organised events or events at the school, news
posts naming the school or the P&C, and anything tagged "P&C hub" under App owner.

**Home page:** the WPCG home page's own hero, events and news sections, with P&C words: "Your P&C Hub", "Powered by
Wentworth Point Community Group" (links the WPCG site), "Get the P&C app" (links `/app/`), a P&C photo behind the hero.
Events show the P&C's own cards (next, then most recent, since no P&C event is upcoming yet). News shows P&C posts
only; WPCG's newsletter card is left out. WPCG-only sections (partner logos, totals, classes, deals, Local Guide, quick
actions, directory, partners, stay connected) are left out.

**Other pages:** Community News, Events, search and the P&C's own posts and events stay on pnc.; any other address
opens on the WPCG site. The admin and log-in stay on the WPCG address. Menu: Community News, Events, P&C app, WPCG
website. The site asks search engines not to list it (noindex), so it does not compete with the WPCG pages it copies.

**Assistant ("Ask the P&C"):** the WPCG site assistant, with its index switched to the P&C cut
(`/app/api/index` on pnc.), so it only knows and links P&C items. It runs in instant-answer mode only: no visitor AI
key and no WPCG/WPSC peers, so it cannot reach WPCG's wider data.

**Hero photo** (Gaurav, 21 Dec: "a nice representative photo from free photo sites like Pexels"): "Group of Children
Walking on the Street" by Norma Mortenson, https://www.pexels.com/photo/group-of-children-walking-on-the-street-8457621/,
under the Pexels licence (https://www.pexels.com/license/: free to use, attribution not required; identifiable people
may not appear in a bad light, no implied endorsement). Chosen for a mixed group of primary-age children in an
apartment-style setting, like Wentworth Point, with no school name or logo in it. Kept at
`uploads/wpcg-app/brand/pnc/hero-pexels-8457621.jpg` (1920 px wide), put there by `scripts/pnc-hero.sh`, which checks a
pinned checksum. Without the file the hero falls back to the newest P&C post's picture.

## Acceptance criteria

- **AC-BS1** The P&C home page has the WPCG hero with the P&C's words, events and news sections, and fits a phone.
- **AC-BS2** The P&C's events and news show on its site, including the Community News list.
- **AC-BS3** WPCG's own pages (Join WPCG, Local Deals and the rest) open on the WPCG site.
- **AC-BS4** The P&C app answers at `/app/`, its data at `/app/api/health`; `/sw.js` at the root removes the old
  root-installed app's worker.
- **AC-BS5** The site assistant is "Ask the P&C", over the P&C cut, instant answers only.
- **AC-BS6** The WPCG home page is unchanged (hero, assistant).
- **AC-BS7** (eval PS-E1) Only the hero, events and news sections are kept, found by each section's own label; the news
  section's newsletter card mentions "upcoming events" and must not make it the events section.
- **AC-BS8** (evals PS-E2 to PS-E4, PS-E6) The kept sections get P&C words, links and photo; WPCG's social links and newsletter
  card are left out. The home page's description and share previews say what the P&C site is.

Browser checks: `experiments/pwa/app/acceptance/features/pnc-site.feature`, run on the VPS browser server. Evals:
`experiments/pwa/app/evals/pnc-site.test.ts`.

## L2: how

- `wordpress/mu-plugins/wpcg-app/pnc-site.php`, loaded by `wpcg-app.php`. `wpcg_pnc_site_mode()` is `host` on pnc.,
  `preview` on staging with the switch, otherwise nothing runs.
- Filters: `home_url` (pnc. host only), blog name, custom logo (P&C logo, attachment 1326), Kadence palette (P&C
  greens), noindex, route guard on `template_redirect`, `pre_get_posts` limited to owned ids, `the_content` on the
  front page keeps the three sections (`parse_blocks`, `serialize_block`), `wp_nav_menu_objects`, promo bar wording,
  and a `wp_footer` override of the assistant's settings (`contentUrl`, `mode: retrieval`).
- The P&C app moved from the pnc. root to `/app/` so the site can have the root. `/sw.js` at the root serves a worker
  that unregisters itself and clears its caches, so phones that installed the root app move on cleanly.

## Known limits

- The footer is still WPCG's (the Kadence footer); its links open on the WPCG site.
- Two items only on 21 Dec, none upcoming: the site looks thin until the P&C's next events are added or tagged.
- The P&C's contact email differs between the school's P&C page and Muse's draft; neither is shown.

## Undo

Delete `wpcg-app/pnc-site.php` (the site then shows the WPCG site on pnc.) or remove the pnc. subdomain. The P&C app at
`pnc.../app/` stays with the brand apps (see `experiments/pwa/app/README.md`, Brand apps).
