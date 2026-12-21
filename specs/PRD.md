# WPCG website: product requirements (living PRD)

Business: `delivery.wpcg`, Wentworth Point Community Group Inc. Live: `wentworthpointcommunitygroup.com.au`.
Staging: `darkorchid-swallow-433462.hostingersite.com`. Delivery: FRACTEDGE. Linear project: "WPCG: Wentworth Point
Community Group". This PRD: FE-211.

Status: **retrospective draft, 13 Dec 2026.** Written backwards from what runs on live and staging, the repo, Linear,
the delivery mail and Drive, and past sessions. It records what exists, who asked for it and why, so the work can be
picked up months later, or the site rebuilt from scratch, without anyone's memory. From here on it is updated forward:
every change gets a `CH-YYYYMMDD-nn` entry in the change ledger (§8), and a new feature a row in [FEATURES.md](FEATURES.md), before it is built.

## How to read this set

| File | What it holds |
|---|---|
| `PRD.md` (this file) | Product goal, users, scope, the request model, the release history, the change log, sources |
| [`FEATURES.md`](FEATURES.md) | The feature register: one row per feature, with who asked, when, category, status and spec link |
| `<area>/L1.md` | What and why for one area: scope, baseline, decisions, capability map, acceptance criteria |
| `<area>/L2.md` | How it is assembled: sub-functions, use cases, fit-gap, component cards, edges, evals, milestones |
| `<area>/HANDOFF.md` | What is in scope next, baseline gates, revert checkpoint, blocking questions |

Areas:

| Area | Lens | Covers |
|---|---|---|
| [website](website/L1.md) | Experience | Brand, IA and menus, home page, Local Guide, news, newsletters page, venues, about and join pages, SEO |
| [directory-and-offers](directory-and-offers/L1.md) | Experience + Service | Business directory, partner offers, partner and venue lists, listing lifecycle (add, update, renew, invoice) |
| [membership-and-portal](membership-and-portal/L1.md) | Experience + Service | Membership plans and checkout, sign-up and log-in, the Member Portal (committee Operations Hub) |
| [community-operations](community-operations/L1.md) | Service | Events, classes, newsletter, social publishing, guest authors, onboarding, volunteering, sponsors, vendors, treasury, committee governance flows |
| [agentic-web](agentic-web/L1.md) | Service + Experience | Site assistant, agent partner surface, admin write routes, Muse content API, WPSC interoperability |

Cross-cutting delivery rules (staging, sync, backups, two-track change policy) are in section 7 below.

## 1. Product goal

The WPCG website is the community hub for Wentworth Point (NSW 2127): residents find what is on, local businesses,
member deals, local information and news, and take part (join, subscribe, volunteer, offer a class, submit an event or a
deal, list a business). The committee runs the group from it: approvals, communications, sponsors and finances. A
read-only assistant answers from the site itself, and other agent sites can query it. (SRC-1, SRC-7, SRC-9)

## 2. Users and the one action wanted from each

| User | Action | Source |
|---|---|---|
| Residents and visitors | Find an event, class, business, deal or local information, and get to it in 3 clicks or fewer from the home page | SRC-1, SRC-7 |
| Members | Join or renew ($20 a year) and use member deals | SRC-1 |
| Local businesses | List the business (paid $99 a year, or free for not-for-profits), submit a deal | SRC-1, SRC-9, SRC-11 |
| Partners and sponsors | Be seen as a partner, publish a resident offer | SRC-9, SRC-10 |
| Contributors (organisers, guest authors, class hosts, volunteers) | Submit an event, article, class or offer of help, and see it approved | SRC-9, SRC-12, SRC-14 |
| Committee | Approve submissions, see the operating picture, send the newsletter and social posts, reconcile the books | SRC-8, SRC-12, SRC-16 |
| Other agents (WPSC assistant, AutomationWorker) | Query events and listings, subscribe a visitor with consent | SRC-3, SRC-6 |

## 3. The request model: who asks, and what kind of change

Features do not come from one conversation. Every feature row in FEATURES.md records **who asked**, **in which role**,
**when**, **where it is written down**, and **what kind of change** it is.

This set uses the **shared request provenance model** agreed with the WPSC specs (canonical copy:
`specs/PROVENANCE-MODEL.md` in `wpsc-delivery`). Two levels: a feature `F-n` that never changes ID, and changes
`CH-YYYYMMDD-nn` that add to or alter it (§8).

### 3.1 Requested by

| Code | Who | Notes |
|---|---|---|
| `OWNER` | Gaurav as FRACTEDGE delivery owner | Platform, delivery method, architecture, agents, tooling |
| `CLIENT:<person or body, role>` | WPCG: the committee (by minutes or agenda), the President, a committee member | **Gaurav is also WPCG President**, so each of his requests records the hat: `CLIENT:<Gaurav, President>` when asked for the group, `OWNER` when asked for the delivery |
| `STAKEHOLDER:<organisation, role>` | Someone outside the committee | Sponsors, listed businesses, City of Parramatta, guest authors, WPSC (sister club) |
| `CLAUDE` | Proposed by Claude | Built only after an owner yes; the yes is the `decided_by` |
| `DEFECT:<who found it>` | Found in testing, an audit or by a user | Earns a permanent check |
| `FACTORY` | A FRACTEDGE platform or runbook rule | |
| `UNTRACED` | Gap: the feature exists, no request record was found | Listed at the end of FEATURES.md |

### 3.2 Category (one per change)

| Code | Category | Test | Example |
|---|---|---|---|
| `STRUCT` | Canonical structure | Changes the skeleton: pages, templates, menus, content types, roles, integrations | Partner offers as their own content type |
| `DATA` | Data population | Fills or corrects facts or content in an existing structure | Metro Global and Oracle offers; a sponsor's community post |
| `CFR` | Client feature request | A new capability WPCG or a stakeholder asked for | Paid and community listing tiers |
| `OFR` | Owner feature request | A new capability Gaurav proposed as owner | Read-only site assistant |
| `REFINE` | Refactor or refinement | Changes how an existing feature looks, works or is built; names the feature | Hard-coded partner cards moved to tables |
| `DEFECT` | Defect fix | Restores intended behaviour | Broken class booking link |
| `SEC` | Security and privacy | Hardening, data minimisation, access | Staging guard |
| `OPS` | Release and operations | Hosting, staging, backups, runbooks, tooling; no visitor-facing change alone | Live-to-staging sync |

### 3.3 State

`proposed`, `approved`, `built` (branch or repo), `staging`, `live`, `held` (built, unpublished on purpose),
`dropped`, each with its date. FEATURES.md shows the current state per feature in plain words.

### 3.4 The rule from here on

1. A request arrives (chat, mail, minutes). It gets a Linear issue and a FEATURES.md row with requester, role, date,
   source and category **before** any build. (Gaurav, 12 Dec 2026, FE-184; SRC-15)
2. New features and enhancements go to staging first, with an L1/L2 update and evals. Routine content goes straight to
   live through the narrow admin route (Muse or the admin MCP). (Gaurav, 12 Dec 2026; SRC-15)
3. Each feature spec carries evals; testing is limited to the feature and the baseline gates. A new feature never
   breaks the site design: the visual baseline (BL-W1) is a gate on every release. (Gaurav, 12–13 Dec 2026; SRC-15)

## 4. Scope

In scope: the public website, its content model and integrations, the member and committee surfaces, the delivery
workflows the committee runs around the site, the assistant and agent surfaces, and how changes move from staging to
live.

Out of scope: WPCG's advocacy positions (Gaurav, 12 Dec 2026: "We don't want to drag WPCG in advocacy discussions",
SRC-15); venue bookings (run by WP Titans Sports Club, SRC-1); taking payments through the assistant (SRC-3); the
WPSC site (its own PRD in `wpsc-delivery`).

## 5. Release history (increments as they happened)

Dates are Sydney time. Each increment links to its features in FEATURES.md.

| # | When | Increment | Main features | Asked by |
|---|---|---|---|---|
| R0 | 2024 to Mar 2025 | Group formed after a City of Parramatta call for expressions of interest; first WordPress site from a Kadence starter template; news and events | F-01, F-02, F-07, F-10, F-50 | CLIENT:<committee> |
| R1 | Apr to Jul 2026 | Business directory and restaurant import; sponsor post; social account linked for publishing | F-20, F-21, F-53, F-66 | Untraced, OWNER, STAKEHOLDER |
| R2 | Aug 2026 | Rebuild shown to the committee on 19 Aug: new IA, home page, Local Guide, deals, newsletters, partners; paid and community listing tiers and tiered sponsorship decided; Member Portal V4 designed; membership checkout; first partner offers; classes | F-03, F-05, F-06, F-08, F-12, F-22 to F-24, F-26, F-30, F-40 to F-42, F-51, F-67 | OWNER, CLIENT:<committee>, STAKEHOLDER |
| R3 | Sep 2026 | Work order WPCG-WEB-001 with gates and QA; SEO baseline; service-area listing rule; offer a class with approval; guest article; treasury drafts; AI policy draft | F-13, F-15, F-25, F-52, F-56, F-61, F-68 | OWNER, CLIENT:<Gaurav, President>, STAKEHOLDER |
| R4 | Oct 2026 | Staging cloned from live; social publishing verified; Marion group offers; committee agenda on categories, pricing, participation routes and sponsorship | F-90, F-53, F-27, F-11, F-59 | OWNER, CLIENT:<committee>, STAKEHOLDER |
| R5 | 15–23 Nov 2026 | Capability bundles in the repo (newsletter, onboarding, volunteer, vendor, contribution dashboard); listing flows by script; receiving WPSC content | F-28, F-29, F-54, F-55, F-57, F-60, F-64, F-84 | OWNER, FACTORY |
| R6 | 26–29 Nov 2026 | Content agent API and governance automations (content approval, What's On, content plan, committee snapshot); Quick actions and Operations Hub V4 on live; sample jobs and volunteering posts | F-14, F-41, F-58, F-62, F-63, F-65, F-81 | OWNER, untraced |
| R7 | 3–6 Dec 2026 | Repo made standalone with lane rules; read-only assistant on staging; typed chat components; agent partner surface; interop backlog; brand guide received | F-04, F-80, F-82, F-83, F-85, F-95 | OWNER, CLAUDE, FACTORY, CLIENT:<Gaurav, President> |
| R8 | 11–12 Dec 2026 | Admin write routes; live vs staging delta audit; assistant to live; live synced to staging behind a guard; live clean-up with wpDataTables lists; two-track rule | F-16, F-31, F-86, F-87, F-91, F-92, F-93 | OWNER, CLIENT:<Gaurav, President>, DEFECT |
| R9 | 13 Dec 2026 | Operating model and this PRD set; treasury reconciliation as a reusable pattern | F-94, F-61 | OWNER |

## 6. Non-functional targets

| Target | Value | Source |
|---|---|---|
| Accessibility | WCAG 2.2 AA on new or changed templates. Baseline: 240 of 302 images have no alt text (12 Dec 2026) | SRC-4, SRC-7 |
| Performance | Largest contentful paint under 2.5 s on the home page on a phone | SRC-7 |
| Viewports checked | 375, 768 and 1440 px wide for every changed page; the assistant at 390×844 and 1366×900 | SRC-4, SRC-5 |
| Assistant | No model calls on live (`retrieval` mode); no write from an anonymous chat | SRC-4 |
| Broken links | 0 broken internal links on changed pages at release | SRC-5 |
| Staging safety | Staging sends no mail, charges no card and calls no live integration | SRC-4 |

## 7. Delivery rules that apply to every area

| ID | Rule | Since | Source |
|---|---|---|---|
| DR-1 | Staging first for any new feature or enhancement; never change live WPCG without Gaurav's go-ahead. | 4 Dec 2026 | SRC-3 (CLAUDE.md) |
| DR-2 | Two tracks: routine content (posts, events, listings, offers, jobs) goes straight to live through Muse or the scoped admin routes; features go through staging and the release runbook. After go-live, content flows live to staging, never the reverse. | 12 Dec 2026 | SRC-15 |
| DR-3 | Never overwrite live's database with staging's. Move code and config from the repo; bring only wanted content. | 12 Dec 2026 | SRC-4 |
| DR-4 | Back up live (database plus `wp-content`, checksums) before any live change; record a targeted undo. | 12 Dec 2026 | SRC-4, SRC-5 |
| DR-5 | Staging runs the staging guard: no outgoing mail, no calls to payment, mail-list, automation or social hosts, no SendFox forms, `blog_public=0`. | 12 Dec 2026 | SRC-4 |
| DR-6 | Hide, don't delete: sample and placeholder content is unpublished, never removed. | 12 Dec 2026 | SRC-5 |
| DR-7 | Fixed lists the committee edits (partners, newsletter issues, venues) live in wpDataTables tables with an "On site" column. | 12 Dec 2026 | SRC-5 |
| DR-8 | One story per session, one branch per story; secrets by name only; never edit `vendor/`. | 4 Dec 2026 | SRC-3 |

## 8. Change ledger

From 13 Dec 2026 every change is recorded here before it is built. Changes before that date are reconstructed in
FEATURES.md and the release history (§5); the entries below are the decisions that shaped the current site.

| Change | Feature | Category | Requested by | Source | Decided by | Supersedes | State | Linear |
|---|---|---|---|---|---|---|---|---|
| CH-20260819-01 | F-22 | CFR | CLIENT:<committee> | SRC-9 (minutes 19 Aug) | Committee | — | live | none (gap) |
| CH-20260919-01 | F-25 | REFINE | STAKEHOLDER:<Orange Painting, owner> | SRC-11 | CLIENT:<Gaurav, President>, 12 Dec 2026 | — | live | none (gap) |
| CH-20261212-01 | F-80 | OFR | OWNER | SRC-4 | OWNER (go-ahead 12 Dec) | — | live | FE-156 |
| CH-20261212-02 | F-92 | SEC | OWNER | SRC-4 | OWNER | — | staging | none (gap) |
| CH-20261212-03 | F-16 | DEFECT | DEFECT:<live delta audit> | SRC-4, SRC-5 | CLIENT:<Gaurav, President> | — | live | none (gap) |
| CH-20261212-04 | F-31 | REFINE | CLIENT:<Gaurav, President> | SRC-5 | CLIENT:<Gaurav, President> | hard-coded partner, issue and venue blocks | live | none (gap) |
| CH-20261212-05 | X-1 | DATA | CLIENT:<Gaurav, President> | SRC-15 | CLIENT:<Gaurav, President> | 12 advocacy drafts | dropped | none (gap) |
| CH-20261212-06 | F-93 | OPS | OWNER | SRC-15 | OWNER | — | approved | FE-184 |
| CH-20261221-02 | F-34 | CFR | OWNER, for CLIENT:<Gaurav, President> | SRC-20 | OWNER (staging only, 21 Dec 2026) | — | staging | P-WPCG-15 |
| CH-20261221-03 | F-35 | CFR | OWNER, for CLIENT:<Gaurav, President> | SRC-20 | OWNER (staging only, 21 Dec 2026) | — | staging | P-WPCG-16 |
| CH-20261221-01 | F-33 | CFR | CLIENT:<Gaurav, President> | SRC-19 | CLIENT:<Gaurav, President> (staging only, 21 Dec 2026) | — | staging | P-WPCG-11 |
| CH-20261213-01 | F-94 | OPS | OWNER | SRC-17 | OWNER | — | built | FE-211 |

### Document change log

| Date | Change | Linear |
|---|---|---|
| 2026-12-13 | First version: retrospective PRD, feature register and L1/L2 for five areas; codes aligned with the shared provenance model | FE-211 |

## 9. Open questions (product level)

| ID | Question | Blocks |
|---|---|---|
| OQ-P1 | This repo is public. Which committee decisions (sponsorship tiers, pricing, treasury) belong in this repo, and which stay in Drive only? This draft names them by source and leaves out figures beyond those on the public site. | Merging this PR |
| OQ-P2 | Who in WPCG approves features as the client, other than Gaurav as President (a committee vote, the Secretary)? | Client sign-off on L1s |
| OQ-P3 | Do the hidden sample jobs and volunteering posts and the density drafts ever come back? | F-16, F-65 |
| OQ-P4 | Brevo or SendFox for the newsletter, and was the Brevo domain authentication finished? | F-54 |

## 10. Sources

| ID | Source | Date |
|---|---|---|
| SRC-1 | Live site, read-only crawl (pages, menus, REST namespaces, sitemap) | 13 Dec 2026 |
| SRC-2 | Staging site, read-only crawl | 13 Dec 2026 |
| SRC-3 | This repo, `main` at 43b0bea: `capabilities/`, `journeys.yaml`, `README.md`, `CLAUDE.md` | 4–6 Dec 2026 |
| SRC-4 | `go-live/live-delta/LIVE-DELTA-20261212.md`, branch `wpcg/live-delta` (47c44ad) | 12 Dec 2026 |
| SRC-5 | `go-live/live-cleanup/README.md`, branch `wpcg/live-cleanup` (0c2f312) | 12 Dec 2026 |
| SRC-6 | Linear: WPCG project, FE-45, FE-46, FE-66, FE-100, FE-119, FE-155 to FE-163, FE-164, FE-167 to FE-182, FE-184, FE-191 | 15 Nov to 13 Dec 2026 |
| SRC-7 | Drive: WPCG Website Rebuild, Requirements & Context; Project Charter & Work Order WPCG-WEB-001; Acceptance Criteria & QA; WPCG AGENTS.md | 4 Sep 2026 |
| SRC-8 | Drive: WPCG Member Portal V4, URL Inventory & Test Checklist | 19 Aug 2026 |
| SRC-9 | Drive: committee meeting minutes (19 Aug 2026) and agenda (20 Oct 2026) | Aug, Oct 2026 |
| SRC-10 | Delivery mail: sponsor and partner threads (Billbergia, Jul 2026; Marion group with Metro Global Property and Oracle Pest Control, Aug–Sep 2026) | Jul–Sep 2026 |
| SRC-11 | Delivery mail: business listing threads (Barber Dept, Aug 2026; Little Rainbow Makers, Aug 2026; Orange Painting, Sep and Nov 2026) | Aug–Nov 2026 |
| SRC-12 | Delivery mail: governance automation test runs (committee snapshot, content plan, What's On approval, "how to take part") | 26–28 Nov 2026 |
| SRC-13 | Delivery mail: City of Parramatta meeting notes | 18 Sep 2026 |
| SRC-14 | Delivery mail: guest post thread (Sep, Nov 2026); BFT booking link fix (30 Aug 2026) | Aug–Nov 2026 |
| SRC-15 | Claude Duet chats and Claude Code sessions: admin MCP ask (11 Dec), go-ahead and clean-up decisions (12 Dec), two-track rule (12 Dec), operating model (12–13 Dec) | 11–13 Dec 2026 |
| SRC-16 | Drive: treasury drafts (30 Sep 2026); WPCG Responsible AI & Data Use Policy draft (7 Sep 2026) | Sep 2026 |
| SRC-17 | Gaurav's request for this PRD set, wpsc channel | 13 Dec 2026 |
| SRC-18 | FE-164 brand kit (WPCG brand guide received 5 Dec 2026), branch `wpcg/brand-kit-and-brain` | 5 Dec 2026 |
| SRC-19 | Gaurav's messages of 21 Dec 2026 (premium listing for businesses that don't invest in their own SEO; Little Rainbow Makers as the demo; staging only) and Muse's "WPCG Platform PRD — 20 Dec 2026" §4.1, §7.1, §7.8, §9.2 with prototypes 2286 to 2292 (drafts on live) | 21 Dec 2026 |
| SRC-20 | Gaurav's messages of 21 Dec 2026, 23:21 to 23:34 Sydney (validate two listing tiers on Directorist; build the tier journey over REST with premium paid through a new membership plan; test-only payments; on-page SEO testability now, Search Console later on live) and Muse's "WPCG Platform PRD" v1.1 §4.1, §7.1.3, §7.3.3, §10.4 | 21 Dec 2026 |
