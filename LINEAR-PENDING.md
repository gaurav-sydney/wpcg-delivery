# Linear pending

Issues that Linear can't take yet (the workspace is at its free plan limit), kept here so work isn't blocked.
Same format in every FRACTEDGE repo. When Linear has room, each entry is filed there retroactively and gets its
FE id on the `linear:` line; from then on Linear is the record and the entry stays here as history.

How to use it:

- **Add an issue:** a new `## P-<KEY>-<n>: <title>` heading (KEY is the repo's short name, n counts up and is
  never reused), the fields below, a blank line, then the description as you'd write it in Linear.
- **Fields:** `state` (Backlog, Todo, Ready, In Progress, In Review, Blocked, Done, Canceled), `linear` (`none`
  until filed), `team`, `project`, `labels`, `requester`, `kind`, `related`, `spec`, `filed` (date).
- **Ready is Gaurav's.** The pickup only reads this file on `origin/main`, so an entry is Ready once Gaurav has
  merged it as Ready. Sessions never set Ready or Done. Done and Canceled are set here on main too.
- **Filing in Linear later:** create the issue with the same text, put its FE id on the `linear:` line and
  commit. The pickup then leaves the entry to Linear.

## P-WPCG-1: WPCG PWA experiment: assistant features as an installable app with push alerts
- state: Backlog
- linear: none
- team: FE
- project: WPCG: Wentworth Point Community Group
- labels: experiment, Feature
- requester: Gaurav (owner)
- kind: experiment (owner idea); not in the PRD or feature register until it works and Gaurav verifies it
- related: F-80, F-83, F-87 (assistant and partner surface), FE-241 (public events calendar idea)
- spec: experiments/pwa/DESIGN.md
- filed: 2026-12-17

Gaurav's idea (17 Dec): the WPCG chat assistant's features as a PWA, a second surface over the same public data the
assistant reads, for push alerts and a more app-like feel than chat.

Done so far: read-only design check of the assistant's endpoints, a screen map, a push plan and gaps
(`experiments/pwa/DESIGN.md`). Nothing built; nothing on staging or live changed.

Cloudflare account: same as HomeBase (Gaurav, 17 Dec). Build steps follow as their own entries, starting with P-WPCG-2.

## P-WPCG-2: WPCG PWA X0: installable read-only app on the assistant's public index
- state: Backlog
- linear: none
- team: FE
- project: WPCG: Wentworth Point Community Group
- labels: experiment, Feature
- requester: Gaurav (owner)
- kind: experiment (owner idea); not in the PRD or feature register until it works and Gaurav verifies it
- related: P-WPCG-1, F-80, F-83
- spec: experiments/pwa/X0-PLAN.md
- filed: 2026-12-17

First build step of the PWA experiment. Anyone with the link can install a WPCG app and see events, local businesses,
deals, news and membership plans, and use Ask, which answers the way the website assistant does. Read-only: no alerts,
no forms sent from the app, nothing on the WPCG website changes.

18 Dec: also on live WPCG at /app/ at Gaurav's go-ahead (additive only; undo in experiments/pwa/app/README.md).

A Worker on the HomeBase Cloudflare account reads the site's public index every 15 minutes and writes one small file
per screen; the app reads one file per screen. Plan, steps and checks (X0-E1 to X0-E7) in the spec.

Gaurav's step: create the KV namespace and connect the Worker to this repo (Workers Builds) in that account.

Note 2026-12-18: rebuilt on the factory's candidate PWA template (FRACTEDGE-platform draft PR 178, template 0.1.0),
as Gaurav asked ("Start the rebuild"). The app is the template plus a WPCG pack; worker, app screens, icons and
checks X0-E1, E2, E3, E4 and E7 are done and pass on the test fixture. Screenshots (X0-E5) and the install and
offline check (X0-E6) need a browser; the live check waits on the first deploy after Gaurav's step above.

Note 2026-12-18 (later): hosting moved to Hostinger, as Gaurav asked ("for utility purposes i would definitely want it
on hostinger as i would avoid two infra overhead for both websites"). A must-use plugin serves the app at `/app/` on
the WPCG WordPress site and WordPress rebuilds the index every 15 minutes. Up on WPCG staging only
(https://darkorchid-swallow-433462.hostingersite.com/app/); live WPCG untouched. The Cloudflare step above is no
longer needed. Next: Gaurav tries it on his phone; live and a subdomain only on his go-ahead.

Note 2026-12-18 (X1): Gaurav asked to add the agentic and generated-card experience to the same app ("No change just
update the same PWA with agentic and genUI EXPERIENCE"). Ask now has an Agent mode on the existing Agentic Web runtime
with the visitor's own key, cards with source, save, calendar and share, and the WPCG and WPSC staging agents accept
the app for sign-ups and enquiries. Then a design pass from mobile design guides (spacing and type scale, 44px targets,
icon tab bar, date blocks, empty and loading states). On WPCG staging only. Checks AG-E1 to E7 and DS-E1 to E4 pass.
Open: a full agent run with Gaurav's own key; alerts not started.

Note 2026-12-18 (X1 design pass 2): Now mirrors the WPCG home page as picture cards, as Gaurav asked ("only show
data which reflects home page"): totals, events row, the 2 member deals, featured businesses, news and the newsletter.
On WPCG staging only. Checks NOW-E1 to E4 pass (25 in all).
Then events limited to the latest six and Find local to featured businesses only ("limit events to last six only -
listing to featured listing"). Checks NOW-E5, E6 pass (27 in all).
Then More: news removed, a join card with plans and one join button, and actions, about and contact as icon tiles.
Note 2026-12-18 (X1 detail screens): cards open in-app detail screens (picture, facts, page text, calendar, save,
share, back; View on website as a small link), as Gaurav asked ("shouldn't it be fully navigable"). Site addresses
moved to one setting in pack/wpcg.json ("keep the main url in config to port it to live website"). Staging only.
Checks ITEM-E1 to E3 and SITE-E1 pass (31 in all).

## P-WPCG-4: WPCG app alerts: one notifications list sent as push and shown in the app
- state: In Review
- linear: none
- team: FE
- project: WPCG: Wentworth Point Community Group
- labels: experiment, Feature
- requester: Gaurav (owner)
- kind: client feature request; experiment, not in the PRD or feature register until it works and Gaurav verifies it
- related: P-WPCG-1, P-WPCG-2
- spec: experiments/pwa/app/README.md (Alerts)
- filed: 2026-12-18

Gaurav (18 Dec): alerts when something is added (event, deal, business, news) and when something is due (the day before
an event, a deal about to end on 31 Dec), from one list kept in wpDataTables, on staging and live without changing the
live site.

Built: table `wp_wpcg_app_notices` (wpDataTables "WPCG app notifications") filled every 15 minutes from what is published
and from event start and deal end dates; Web Push to phones that opt in, by group; bell and switches in the app; nothing
between 9 PM and 8 AM. Checks AL-1 to AL-6. On staging and live (commit f9f1ed0); undo in the README.

Gaurav's step: on his phone, open /app/alerts on live (iPhone: Add to Home Screen first), turn on alerts and send a test.


## P-WPCG-5: "Get the WPCG app" bar and footer link on the WPCG website, QR code for /app/
- state: In Review
- linear: none
- team: FE
- project: WPCG: Wentworth Point Community Group
- labels: experiment, Feature
- requester: Gaurav (owner)
- kind: client feature request; experiment, not in the PRD or feature register until it works and Gaurav verifies it
- related: P-WPCG-2, P-WPCG-4
- spec: experiments/pwa/app/README.md (Get the app bar)
- filed: 2026-12-18

Gaurav (18 Dec): "I am happy with the app now - make it live", as a small change.

Built: a dismissible bar on website pages (not on /app/), shown on a second visit or on an event page, never on a first
page load; closed for 21 days once closed or tapped; hidden inside the installed app and where the app can't be added.
"Get the WPCG app" link at the end of the footer's Explore column. In the app, an Install button where the browser
offers one, otherwise the iPhone steps. QR code in experiments/pwa/app/qr/. All from the app's own must-use plugin
(promo.php, promo/), no theme edits. Checks PROMO-1 to PROMO-3. On staging and live (commit 701da36); live pages /,
/events/, /join-wpcg/, /local-guide/ read the same before and after. Undo in the README.

## P-WPCG-6: WPCG app unread count on the bell and the app icon
- state: In Review
- linear: none
- team: FE
- project: WPCG: Wentworth Point Community Group
- labels: experiment, Feature
- requester: Gaurav (owner)
- kind: client feature request; experiment, not in the PRD or feature register until it works and Gaurav verifies it
- related: P-WPCG-4
- spec: experiments/pwa/app/README.md (Unread counts)
- filed: 2026-12-18

Gaurav (18 Dec): "I want notifications to remain on app tile for until people clear it" and "let number be there on bell
inside app as well".

Built: the bell shows the number of alerts not yet opened on this phone; opening one drops it by one, Mark all read
clears it, opening the app or the bell alone changes nothing. The same number goes on the app icon (Badging API) and the
service worker adds one for each alert that arrives (sw-badge.js, loaded from pwa-config.js; the template's sw.js is not
edited). Shows as a number on iPhone (Home Screen app) and installed desktop Chrome or Edge; Android shows its own
notification dot instead. Checks BADGE-1 to BADGE-4. On staging and live (commit 3b636f4); live pages read the same.

## P-WPCG-7: AG-UI agent trial: one browser agent in the website chat and the app's Ask screen
- state: In Review
- linear: none
- team: FE
- project: WPCG: Wentworth Point Community Group
- labels: experiment, Feature
- requester: Gaurav (owner)
- kind: client feature request; experiment, not in the PRD or feature register until it works and Gaurav verifies it
- related: P-WPCG-2
- pr: wpcg-delivery draft PR 4 (base wpcg/pwa-experiment)
- spec: experiments/agui/README.md
- filed: 2026-12-18

Gaurav (18 Dec): "WPCG already has a chatbot, and I try to build it over OpenUI. How the experience would differ if
AGUI and OpenUI both are built into that chatbot. Can we give it a quick try?", "Can this experiment be tested on both
PWA and the chatbot? Can this work on both the experience layer simultaneously?", then "Yes, try it on staging".

Built on WPCG STAGING only: one agent module that runs in the visitor's browser with their own AI key (or a scripted
demo), reads the existing indexes and emits AG-UI events (streamed text, tool progress, shared state, a Yes / Not now
pause before any form). The website chat gets an "Agent trial" tab (must-use plugin fx-agui-trial.php) and the app's
Ask screen gets a third tab; both draw the chatbot's own cards. Checks AGUI-1 to AGUI-11. Not tried with a real key yet.
Live untouched. Undo steps in the spec.
Factory follow-up (not done here: delivery work does not edit the factory): add a watch entry for AG-UI and
CopilotKit to the tech radar (FRACTEDGE-platform docs/tech-radar/radar.yaml, beside TR-016 OpenUI and TR-017 OpenDuet),
pointing at this trial. To be raised as a factory request.

## P-WPCG-9: Build the committee approval journey on staging, with one test item of each type
- state: In Review
- linear: none
- team: FE
- project: WPCG: Wentworth Point Community Group
- labels: experiment, Feature
- requester: Gaurav (owner)
- kind: client feature request (owner's operating model for WPCG); experiment, not in the PRD until it works and Gaurav verifies it
- related: P-WPCG-8 (the plan, draft PR 5), P-WPCG-4 app alerts, P-WPCG-7 AG-UI trial (this branch builds on it)
- pr: draft PR 6 (wpcg/approval-journey-build, stacked on draft PR 4)
- spec: experiments/approvals/README.md
- filed: 2026-12-19

Gaurav (19 Dec, Sydney): "Would you be able to build this end-to-end and send me at least one submission for each
type for approval? Can you keep it only for my account". He chose his main account as the whole test committee and
his second account as a test member who submits.

Built as the plan says, on WPCG STAGING only: a must-use plugin (types, items, votes, the more-than-half rule,
activity log, mails, app pushes, view-only wpDataTables table, submission helper with a hidden cap and a quiet rules
fallback, WP-CLI setup, seed and undo) and two app screens, Submit and Committee votes. The staging guard lets
approvals test mail reach only addresses kept in a staging-only option. Checks AC-R1 to AC-R4, AC-G1 to AC-G5 and
AC-S1 to AC-S7 in the spec. Open questions keep safe trial defaults (listed in the spec). Live untouched; putting it
on live waits for his yes.
