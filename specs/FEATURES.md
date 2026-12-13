# WPCG feature register

Every feature WPCG has, had or planned, with who asked for it. Codes are defined in [PRD.md §3](PRD.md#3-the-request-model-who-asks-and-what-kind-of-change).
Status as of **13 Dec 2026**. "Untraced" means no request record was found in the sources; the feature exists but who
asked and why is unknown (see the list at the end).

Rule from here on: a new row goes in **before** the build, with requester, role, date and source. A change to an
existing feature adds a row (category `refinement`, `refactor` or `defect-fix`) that names the row it changes.

## Website (spec: [website/L1.md](website/L1.md))

| ID | Feature | Category | Requested by (role) | Date | Source | Status | Linear |
|---|---|---|---|---|---|---|---|
| F-01 | Site foundation: WordPress, Kadence theme from a starter template, Kadence Blocks Pro | canonical-structure | CLIENT (committee) | Mar 2025 | SRC-1, SRC-7 | live | — |
| F-02 | Brand on site: logo, navy/sky blue/yellow/sage palette, Montserrat and Open Sans | canonical-structure | CLIENT (committee) | 2025 | SRC-1, SRC-18 | live | — |
| F-03 | Rebuilt information architecture: header menu (Community News, Events, Find Local, Services, About us, account), footer | canonical-structure | OWNER; shown to committee 19 Aug 2026 | Aug 2026 | SRC-7, SRC-9 | live | — |
| F-04 | Brand kit as design tokens from the WPCG brand guide | refinement of F-02 | CLIENT (President) supplied the guide; OWNER asked for the kit | 5 Dec 2026 | SRC-18 | backlog (branch not on remote) | FE-164 |
| F-05 | Home page composition: hero, partner logos, counters, events, classes, deals, Local Guide, news, latest newsletter, directory, partners, subscribe | canonical-structure | OWNER; shown to committee 19 Aug 2026 | Aug 2026 | SRC-1, SRC-9 | live | — |
| F-06 | Local Guide: tiles to local information (transport, schools, health, services) | owner-idea | OWNER; accepted by committee 19 Aug 2026 | Aug 2026 | SRC-9 | live (5 of 6 tiles unlinked; Local Guide link fixed 12 Dec) | — |
| F-07 | Community News: posts, categories, news hub | canonical-structure | CLIENT (committee) | 2025 | SRC-1 | live (two news hubs, see F-16) | — |
| F-08 | Newsletters page: "OurPlace" archive and latest issue on home | canonical-structure | Untraced | Aug 2026 | SRC-1 | live (1 issue) | — |
| F-09 | Services and Venues page: local venues with booking links to the venue's own booking site | canonical-structure | Untraced | 2026 | SRC-1 | live | — |
| F-10 | About us, Our Mission and Contact pages | canonical-structure | CLIENT (committee) | 2025 | SRC-1 | live | — |
| F-11 | Join WPCG page with participation routes (member, business, volunteer, contributor) | client-feature-request | CLIENT (committee agenda) | 20 Oct 2026 | SRC-9 | live | — |
| F-12 | Community Partners page with partner logos and links | canonical-structure | CLIENT (committee: tiered sponsorship) | 19 Aug 2026 | SRC-9 | live (list moved to F-31) | — |
| F-13 | Rebuild work order WPCG-WEB-001 with acceptance criteria, QA checklist and agent rules (Green/Amber/Red) | owner-idea | OWNER | 4 Sep 2026 | SRC-7 | done (Drive) | — |
| F-14 | Quick actions block on home: find a class, submit a deal, offer a class, list a business | canonical-structure | Untraced | 26–28 Nov 2026 | SRC-4 | live (two actions share one Google Form) | — |
| F-15 | SEO baseline: AIOSEO titles and sitemaps, llms.txt, home title set | refinement | OWNER | Sep 2026; 12 Dec 2026 | SRC-5, SRC-7 | live | — |
| F-16 | Live clean-up: hide placeholders and sample content, fix 404 partner links, merge duplicates, redirect old event slug | defect-fix | DEFECT (live delta audit); approved by CLIENT (President) | 12 Dec 2026 | SRC-4, SRC-5 | live | — |

## Directory and offers (spec: [directory-and-offers/L1.md](directory-and-offers/L1.md))

| ID | Feature | Category | Requested by (role) | Date | Source | Status | Linear |
|---|---|---|---|---|---|---|---|
| F-20 | Business directory: listings with 7 categories and 3 locations, map, search | canonical-structure | Untraced | by Apr 2026 | SRC-1 | live (32 listings) | — |
| F-21 | Restaurant listings import | data-population | Untraced | Apr 2026 | SRC-1 | live | — |
| F-22 | Listing tiers: paid business listing (Local Business plan, $99 a year, 12 months) and free community listings for not-for-profits | client-feature-request | CLIENT (committee) | 19 Aug 2026 | SRC-9, SRC-11 | live | — |
| F-23 | Featured listing | client-feature-request | STAKEHOLDER (Little Rainbow Makers, owner) | 9 Aug 2026 | SRC-11 | live | — |
| F-24 | Listing with a member discount | data-population | STAKEHOLDER (Barber Dept), referred by the WPSC Secretary | 6 Aug 2026 | SRC-11 | live | — |
| F-25 | Service-area business rule: listed without a public street address; map pin stays at the business's base | refinement of F-20 | STAKEHOLDER (Orange Painting, owner); pin decision by CLIENT (President) | 15–19 Sep 2026; settled 12 Dec 2026 | SRC-11, SRC-15 | live | — |
| F-26 | Partner offers as their own content type | canonical-structure | Untraced | Aug 2026 | SRC-1, SRC-3 | live (4 offers) | — |
| F-27 | Partner offers and profiles for Metro Global Property and Oracle Pest Control | data-population | STAKEHOLDER (Marion group, sponsor) | 14 Aug – Oct 2026 | SRC-10 | live | — |
| F-28 | Listing management flows: create, get, update, extend, set visibility, approval (process file built into an n8n flow) | owner-idea | OWNER | 16 Nov 2026 | SRC-3, SRC-6 | repo (REFINED) | — |
| F-29 | Listing invoice and renewal flows | owner-idea | OWNER | Nov 2026 | SRC-3 | repo (REFINED) | — |
| F-30 | Local Deals page: member deals from partners and businesses | client-feature-request | CLIENT (committee) | 19 Aug 2026 | SRC-1, SRC-9 | live | — |
| F-31 | Partner, newsletter-issue and venue lists read from three wpDataTables tables with "On site" and "Sort" columns (`[wpcg_partners]`, `[wpcg_newsletters]`, `[wpcg_venues]`) | refactor of F-08, F-09, F-12 | CLIENT (President) | 12 Dec 2026 | SRC-5 | live | — |
| F-32 | Listing data posted on live by the content agent (e.g. Fone Galaxy) | ops-content-update | OWNER (content agent); individual requests untraced | Nov–Dec 2026 | SRC-4 | live | — |

## Membership and portal (spec: [membership-and-portal/L1.md](membership-and-portal/L1.md))

| ID | Feature | Category | Requested by (role) | Date | Source | Status | Linear |
|---|---|---|---|---|---|---|---|
| F-40 | Membership plans and checkout: General Member ($20 a year), Local Business ($99 a year), card payment | canonical-structure | CLIENT (committee) | Aug 2026 | SRC-1, SRC-9 | live | — |
| F-41 | Member Portal V4 (designed 19 Aug), rebuilt as the committee Operations Hub V4 behind log-in | owner-idea | OWNER (as President for the committee's use) | 19 Aug 2026; 26–28 Nov 2026 | SRC-4, SRC-8 | live | — |
| F-42 | Sign up, log in, social log-in, account pages | canonical-structure | Untraced | Aug 2026 | SRC-1 | live | — |

## Community operations (spec: [community-operations/L1.md](community-operations/L1.md))

| ID | Feature | Category | Requested by (role) | Date | Source | Status | Linear |
|---|---|---|---|---|---|---|---|
| F-50 | Events calendar with event pages | canonical-structure | CLIENT (committee) | 2025 | SRC-1 | live (32 events, 0 upcoming) | — |
| F-51 | Classes: schedule from a Google Sheet, bookings through TidyCal | client-feature-request | STAKEHOLDER (class hosts) via CLIENT (President) | Aug 2026 | SRC-1, SRC-11 | live | — |
| F-52 | Offer a class: intake form, committee approval in Slack, booking page and schedule row | owner-idea | OWNER | 20 Sep 2026 | SRC-3 | repo (evidence run) | FE-100 |
| F-53 | Social publishing: approved posts go to social channels through RobinReach after review | owner-idea | OWNER | Jul 2026; verified 12 Oct 2026 | SRC-3, SRC-10 | implemented | FE-66 |
| F-54 | Monthly newsletter flow | owner-idea | FACTORY | Nov 2026 | SRC-3 | repo (REFINED) | FE-45 |
| F-55 | Community onboarding: welcome sequence for new subscribers and members | owner-idea | FACTORY | Nov 2026 | SRC-3 | repo (REFINED) | FE-46 |
| F-56 | Guest author: submit, review, publish an article | client-feature-request | STAKEHOLDER (guest author) | 7 Sep 2026 | SRC-14, SRC-3 | repo (REFINED); one article published by hand | — |
| F-57 | Volunteer sign-up and matching | owner-idea | OWNER | Nov 2026 | SRC-3 | repo (REFINED) | — |
| F-58 | What's On submissions with committee approval | canonical-structure | Untraced (test runs only) | 26–28 Nov 2026 | SRC-12 | automation tested | — |
| F-59 | Sponsor journey: tiered sponsorship enquiry to agreement | client-feature-request | CLIENT (committee) | 19 Aug, 20 Oct 2026 | SRC-9, SRC-3 | repo (REFINED) | — |
| F-60 | Vendor participation at events | owner-idea | FACTORY (derived from the Brain's event-operations domain) | Nov 2026 | SRC-3 | repo (MOCKED) | — |
| F-61 | Monthly reconciliation of the group's books (cash basis, bank-validated) | client-feature-request | CLIENT (President) | 30 Sep 2026; pattern 13 Dec 2026 | SRC-16, SRC-15 | repo (REFINED) | — |
| F-62 | Content approval and committee voting rule (more than half the committee, or the President) | canonical-structure | Untraced (test runs only) | 26–28 Nov 2026 | SRC-12 | automation tested | — |
| F-63 | Monthly content plan and monthly committee snapshot by mail | owner-idea | Untraced (test runs only) | 26–28 Nov 2026 | SRC-12 | automation tested | — |
| F-64 | Contribution dashboard | owner-idea | OWNER | Nov 2026 | SRC-3 | repo (REFINED) | — |
| F-65 | Local Jobs and Volunteering sample posts and menu items | data-population | Untraced | 29 Nov 2026 | SRC-4 | hidden (12 Dec) | — |
| F-66 | Sponsor community-hub post | ops-content-update | STAKEHOLDER (Billbergia, sponsor) | 24–25 Jul 2026 | SRC-10 | live | — |
| F-67 | Fix the broken class booking link on a partner page | defect-fix | DEFECT (found by a resident) | 30 Aug 2026 | SRC-14 | live | — |
| F-68 | Responsible AI and data use policy | owner-idea | OWNER | 7 Sep 2026 | SRC-16 | draft (Drive) | — |
| F-69 | Events, news and listings posted on live by the content agent (52 items, incl. Carols and Summer Fair) | ops-content-update | OWNER (content agent); individual requests untraced | Nov–Dec 2026 | SRC-4 | live | — |
| F-70 | Fundraiser page (Diwali) with a donation form and event ticket pages | canonical-structure | Untraced | 2025 | SRC-1 | live pages; donation plugin likely inactive (OQ-C3) | — |

## Agentic web (spec: [agentic-web/L1.md](agentic-web/L1.md))

| ID | Feature | Category | Requested by (role) | Date | Source | Status | Linear |
|---|---|---|---|---|---|---|---|
| F-80 | Read-only site assistant: answers from site content, retrieval mode, no model calls on live | owner-idea | OWNER | 5 Dec 2026 staging; 12 Dec 2026 live | SRC-3, SRC-4 | live | FE-156 |
| F-81 | Content agent API: scoped REST routes for an agent to post news, events and listings | owner-idea | OWNER | 26 Nov 2026 | SRC-4, SRC-12 | live | — |
| F-82 | Typed chat components for the assistant (cards for events, listings, actions) | owner-idea | OWNER; CLAUDE proposed the component set | 5 Dec 2026 | SRC-6 | in progress | FE-163 |
| F-83 | Agent partner surface: published actions `search_site`, `list_events`, `subscribe_newsletter` (with consent) and collections for events, businesses, news | owner-idea | OWNER | 6 Dec 2026 | SRC-3, SRC-6 | repo | FE-182 |
| F-84 | Receive WPSC-published events, classes, deals and directory listings, marked with source WPSC | owner-idea | OWNER | 23 Nov 2026 | SRC-3 | repo | — |
| F-85 | Interoperability backlog with other community sites | owner-idea | FACTORY | 3 Dec 2026 | SRC-6 | backlog | FE-155 to FE-162 |
| F-86 | Admin write routes and a scoped admin MCP: update listings, create and update events; client roles get narrow rights, owner keeps full rights | client-feature-request | OWNER and CLIENT (President) | 11 Dec 2026; routes live 12 Dec 2026 | SRC-4, SRC-15 | live (routes); MCP backlog | — |
| F-87 | Assistant contact routes: lead capture, form hand-off, newsletter subscribe | owner-idea | OWNER | 12 Dec 2026 | SRC-4 | live | — |

## Delivery and environments (spec: [PRD.md §7](PRD.md#7-delivery-rules-that-apply-to-every-area))

| ID | Feature | Category | Requested by (role) | Date | Source | Status | Linear |
|---|---|---|---|---|---|---|---|
| F-90 | Staging site cloned from live | canonical-structure | OWNER | about 12 Oct 2026 | SRC-2, SRC-15 | staging | FE-119 |
| F-91 | Live vs staging delta audit and read-only acceptance suite (31 checks) with link check | owner-idea | OWNER | 12 Dec 2026 | SRC-4 | done | — |
| F-92 | Staging guard and live-to-staging sync | owner-idea | OWNER | 12 Dec 2026 | SRC-4 | staging | — |
| F-93 | Two-track change rule: content to live by agent, features through staging | owner-idea | OWNER | 12 Dec 2026 | SRC-15 | in force | FE-184 |
| F-94 | Operating model and this PRD set | owner-idea | OWNER | 13 Dec 2026 | SRC-17 | in progress | FE-184, FE-211 |
| F-95 | Standalone delivery repo with lane rules and capability bundles | canonical-structure | OWNER | 4 Dec 2026 | SRC-3 | repo | FE-191 |

## Decided and dropped

| ID | Item | Decision | By | Date | Source |
|---|---|---|---|---|---|
| X-1 | Advocacy drafts (12 drafts on a regional planning topic) | Trashed; WPCG stays out of advocacy | CLIENT (President) | 12 Dec 2026 | SRC-15 |
| X-2 | Venue bookings run by WPCG | Not built; venues link to their own booking pages | Untraced | 2026 | SRC-1 |
| X-3 | Payments through the assistant | Out of scope | OWNER | 5 Dec 2026 | SRC-3 |
| X-4 | Delete placeholder content | Rejected; hide instead | CLIENT (President) | 12 Dec 2026 | SRC-5 |

## Features with no request record (untraced)

These run on the site but no source says who asked for them or why. Each needs one line from Gaurav (or the
committee) to close.

| ID | Feature | What is known |
|---|---|---|
| F-08 | Newsletter archive page | On live since Aug 2026 rebuild |
| F-09 | Venues page | On live; booking links go to each venue |
| F-14 | Quick actions block | Appeared on live between 26 and 28 Nov 2026 |
| F-20, F-21 | Business directory and restaurant import | On live by April 2026 |
| F-26 | Partner offers content type | Built for the Marion group offers, Aug 2026 |
| F-42 | Sign up and social log-in | Part of the Aug 2026 rebuild |
| F-58, F-62, F-63 | What's On approval, content approval and voting rule, content plan and committee snapshot | Only test mails (26–28 Nov 2026) exist |
| F-65 | Local Jobs and Volunteering samples | Posted 29 Nov 2026, hidden 12 Dec 2026 |
| F-70 | Fundraiser page and donation form | Pages in the live sitemap; no record of the request or whether donations still run |
| F-32, F-69 | Individual items the content agent posted | 54 items, who asked for each is not recorded |
