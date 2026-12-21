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
Note: this branch is stacked on the PRD branch (draft PR 1), which has no LINEAR-PENDING.md yet. P-WPCG-1 to
P-WPCG-10 sit on other open branches; keep every entry when the files meet (add/add conflict, keep both).

## P-WPCG-11: Premium business listing page, first on Little Rainbow Makers (staging)
- state: In Review
- linear: none
- team: FE
- project: WPCG: Wentworth Point Community Group
- labels: Feature, directory
- requester: Gaurav, as WPCG President (CLIENT) and owner
- kind: client feature request (new listing page structure; demo data for one real listing)
- related: F-23 featured listing, F-25 service-area rule, F-22 listing tiers; Muse's prototypes (drafts 2286 to 2292 on live); "WPCG Platform PRD — 20 Dec 2026" sections 4.1, 7.1, 7.8, 9.2
- pr: draft PR 7 (wpcg/premium-listing, stacked on draft PR 1)
- spec: specs/directory-and-offers/L1.md (F-33, AC-D9 to AC-D17), L2.md (UC-D17 to UC-D20)
- filed: 2026-12-21

Gaurav (21 Dec, Sydney): build the premium business listing page Muse started, for businesses that don't invest in
their own SEO, so the WPCG site's search reach works for them. Google Business Profile stays an optional part.
Start with Little Rainbow Makers as the demo he shows other businesses: upgrade the existing listing itself, not a
copy, published and public on STAGING only ("I'm not saying that you need to move to live site").

Built as a small plugin, `wpcg-premium-listing`, that gives a chosen listing a premium page through the theme's own
header and footer. It reads the listing's own fields and a few premium fields (long description, hours, gallery,
FAQs, optional Google links, events organiser). Empty sections hide; in demo mode they show as labelled samples.
One corrected LocalBusiness + FAQPage + BreadcrumbList schema replaces the directory's own block. Turning the
plugin off returns every listing to the directory layout. Live untouched.

## P-WPCG-12: Acceptance suite: WordPress sitemap check expects /wp-sitemap.xml, the site redirects it to /sitemap.xml
- state: Backlog
- linear: none
- team: FE
- project: WPCG: Wentworth Point Community Group
- labels: Bug, tests
- requester: Claude, from the VPS acceptance run of 21 Dec 2026
- kind: defect (test expectation)
- related: P-WPCG-1 (acceptance suite, branch claude/acceptance-tests), kit check WP-2
- filed: 2026-12-21

The kit's WordPress check WP-2 fails on staging because /wp-sitemap.xml answers 302 to /sitemap.xml (All in One SEO
replaces the core sitemap). The site is fine; the suite should override the sitemap path for WPCG. Not this PR's code.

## P-WPCG-13: Join and Contact pages on staging have no main heading (h1)
- state: Backlog
- linear: none
- team: FE
- project: WPCG: Wentworth Point Community Group
- labels: Bug, accessibility, SEO
- requester: Claude, from the VPS acceptance run of 21 Dec 2026
- kind: defect
- related: P-WPCG-1, kit check COM-1
- filed: 2026-12-21

/join-wpcg/ and /contact/ on staging render no h1, so the community-group check COM-1 fails. Check live the same way
before changing anything; any fix goes to staging first. Not this PR's code.

## P-WPCG-15: Listing tiers journey: featured vs Premium Business Page, premium paid through a ProfilePress plan (staging)
- state: In Review
- linear: none
- team: FE
- project: WPCG: Wentworth Point Community Group
- labels: Feature, directory, env:staging
- requester: Gaurav, as owner (factory test feature), for WPCG
- kind: client feature request
- related: F-33 premium page (P-WPCG-11), F-23 featured, F-40 membership plans; GitHub issue #10
- pr: draft PR 12 (wpcg/listing-tiers, stacked on draft PR 7)
- spec: specs/directory-and-offers/L1.md (F-34, AC-D18 to AC-D27, D-D13 to D-D16), L2.md (UC-D21 to UC-D24)
- filed: 2026-12-21

Staging only (ProfilePress is licensed; payments test-only). Featured stays the directory's own flag; premium is
switched by an active "Premium Business Page" membership plan and reverts on expiry. One journey, REST and abilities.

## P-WPCG-16: On-page SEO score per listing, basic vs premium (staging)
- state: In Review
- linear: none
- team: FE
- project: WPCG: Wentworth Point Community Group
- labels: Feature, directory, SEO, env:staging
- requester: Gaurav, as owner, for WPCG
- kind: client feature request
- related: F-33, F-34; GitHub issue #11
- pr: draft PR 12
- spec: specs/directory-and-offers/L1.md (F-35, AC-D28 to AC-D30, D-D17), L2.md (UC-D25)
- filed: 2026-12-21

Score from named on-page checks, published per listing. Search Console reporting is a later live-site feature.
