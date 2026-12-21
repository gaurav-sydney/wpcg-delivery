# Brand apps: the P&C white-label app and the WPCG app on their own subdomains (P-WPCG-10)

- **Requester:** Gaurav (owner), 21 Dec 2026. **Kind:** new service (P&C hub, white label for P&C operations), first
  deliverable; built on the experimental WPCG app, so it stays out of the PRD (PR 1) until Gaurav verifies it
  (his rule of 17 Dec: "PWA is experimental- not part of PRD").
- **His words:** "the first task is to just white label that same app, put it on a new subdomain, and also WPCG app in a
  dedicated subdomain ... theme the app with PNC logo colors and use their logo for the app ... no new feature to be
  added, just the same data points, just filtering on the data and a new presentation layer." And: "The dummy page
  that was built by Muse already applies the filtering accurately."
- **Baseline:** the live WPCG app at `/app/` (draft PR 2, branch `wpcg/pwa-experiment`, commit b07e57b) is unchanged.

## L1: what it does

| Address | App | Data |
| --- | --- | --- |
| https://pnc.wentworthpointcommunitygroup.com.au/app/ | WPPS P&C app (at the subdomain's root until P-WPCG-14 put the P&C site there) | P&C items only |
| https://app.wentworthpointcommunitygroup.com.au/ | WPCG app | everything, as `/app/` |
| https://wentworthpointcommunitygroup.com.au/app/ | WPCG app (unchanged) | everything |
| staging `/pnc-app/` | WPPS P&C app, to try it on staging | staging's P&C items |

**Which items are the P&C's** (Muse's hub prototype, draft post 2295, applies the same by hand):
1. events organised by "Wentworth Point Public School P&C Assoc" or held at the venue "Wentworth Point Public School";
2. news posts whose title names Wentworth Point Public School or the P&C;
3. anything an editor ticks "P&C hub" under **App owner** in the admin (a hidden tag: no public page, archive or
   feed shows it).

On 21 Dec that is 2 events (WPPS Summer Fair 2026, Mother's Day Breakfast 2026) and 2 news posts (Mother's Day
Breakfast at WPPS, Election Day BBQ at WPPS), the same four Muse's page lists. No P&C event is upcoming yet.

**Presentation:** P&C name (Wentworth Point Public School P&C, short name WPPS P&C), the P&C logo from the WPCG media
library (`uploads/2026/04/WWPS_PC_Logo.png`) in the header and as the app icon, colours from that logo (green, lime,
teal, brown, darkened where text sits on them). Tabs Now, Events, Ask, More (Find local and Deals return when a business
or deal is tagged P&C). Ask gives quick answers over P&C items only; no agent. More links the school's P&C page and
website and says it is powered by WPCG. Alerts: a phone in the P&C app gets only alerts about P&C items.

## L2: how

- One app, one pack per brand: `experiments/pwa/app/pack/pnc.json` (same shape as `pack/wpcg.json`). `PACK=pnc` builds
  it (`npm run build:brands`) into `wordpress/mu-plugins/wpcg-app/pnc/` (served at pnc.../app/) and `pnc-app/` (staging folder);
  `app-root/` is the WPCG app built for a site root. `app/` (the live `/app/` build) is not rebuilt.
- Hosting: both subdomains are Hostinger subdomains of the WPCG website that point at its own folder, so WordPress
  answers them and the must-use plugin serves the app for that host (`wpcg_app_instances()` in `wpcg-app.php`).
  On an app's subdomain every path is the app; `wp-admin`, `wp-login.php` and any `.php` go back to the website's
  address. Separate subdomains give each app its own home-screen icon, storage and push scope on iPhone.
- Data: each 15-minute build cuts the WPCG served index to the P&C's items (`brand-cut.php`, pure, after the privacy
  fence) and writes `uploads/wpcg-app/pnc-index.json` with its own revision. The P&C's own events and news lead its Now
  screen (`pnc.php`); WPCG's totals, newsletter, Local Guide tiles, quick actions and membership plans are left out.
- Icons are drawn on the site from the logo with GD (`brands.php`) into `uploads/wpcg-app/brand/pnc/`.
- Alerts: a phone that signs up in an app other than `/app/` is marked `app:<id>` in its stored switches (no new
  column); `wpcg_notice_for_app()` sends a P&C phone only rows whose item is the P&C's, with links into the P&C app.

## Acceptance criteria

| ID | Criterion | Test |
| --- | --- | --- |
| AC-BA1 | The P&C app opens with the P&C's name and fits a phone | acceptance `brand-apps.feature` |
| AC-BA2 | The P&C app's data is the P&C's cut of the WPCG data (rule in its health line) | acceptance; eval BA-E1 |
| AC-BA3 | The P&C app installs as its own app (manifest, icons, service worker) | acceptance |
| AC-BA4 | The P&C app's tabs open, with P&C wording and the powered-by line | acceptance |
| AC-BA5 | The WPCG app opens at app.<domain> | acceptance |
| AC-BA6 | The WPCG app at /app/ works as before | acceptance |
| AC-BA7 | The website stays on its own address (admin and login redirect back) | acceptance |
| AC-BA8 | The P&C's own events and news lead Now; WPCG-only parts are left out; every screen builds | evals BA-E2, BA-E4 |
| AC-BA9 | The P&C index stays behind the privacy fence | eval BA-E3 |
| AC-BA10 | The P&C pack has the WPCG pack's shape, its own wording, no agent and readable colours (WCAG AA) | eval BA-E5 |

## Next increments (not built)

1. P&C admins: sign-in roles that only reach P&C items, and submitting through the approval journey (PR 6) as P&C.
2. P&C-only items kept out of WPCG's feeds unless promoted community-wide (the "owner" foundation is the App owner tag).
3. A written agreement with the P&C before parents' alert sign-ups are promoted.
4. A sharper logo: the media library copy is 320 x 132 px, so the 512 px icon is soft.
