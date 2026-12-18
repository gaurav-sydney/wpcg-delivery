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

Note: `main` has no entries yet. P-WPCG-1 to P-WPCG-7 sit on other open branches (app, staging parity, AG-UI trial);
whichever branch merges second combines the entries and keeps every number.

## P-WPCG-8: Committee approval journey: submissions voted on in the app, then published
- state: Backlog
- linear: none
- team: FE
- project: WPCG: Wentworth Point Community Group
- labels: Feature, plan
- requester: Gaurav (owner)
- kind: client feature request (owner's operating model for WPCG: little admin, self-serve, committee approves on the phone)
- related: F-56 guest author, F-58 What's On approval, F-62 voting rule, F-28 listing approval (PRD draft PR 1); P-WPCG-4 app alerts; FRACTEDGE-platform draft PR 178
- spec: plans/committee-approval-journey.md
- filed: 2026-12-18

Gaurav's ask (19 Dec, Sydney): plan how to build on the current test flows (form, sheet, Muse, website) so a
submission (What's On, guest author EOI, business listing, deal) tells the submitter it's being reviewed, notifies the
committee, is approved on their phones in the WPCG app by more than half of the committee, and then goes live.
No Slack or separate chatbot. Plan only: nothing is built until Gaurav says go. The plan picks WordPress for the
items, votes and rule, the app for voting, Sheets as a mirror during the trial, staging first with What's On as the
first flow, and lists the questions only he can answer. Revised after reading the shared Votes, Roles & Access and
What's On sheets: the journey reuses their rule (FLOOR(n/2)+1 to approve or reject) and their role-to-WordPress mapping. Then the data and workflow design was added (18 Dec, his ask): WordPress
tables for submissions, votes and activity, one workflow for every type, forms posting to a site endpoint,
wpDataTables for the committee view and monthly report, and a one-way, view-only Google Sheet copy. Then the Process Register, email templates and Gig Board were read:
the rule is more than half only (Gaurav decided 19 Dec); paid members only (ProfilePress active subscription, General Member or Local Business), signed in, with a submissions-only agent in the app's Ask (cards only, no free chat) under one hidden monthly WPCG cap, handing over to the plain form when reached; submits only on the member's tap (Gaurav, 19 Dec), What's On intake moves into a site form (Apps Script
is reported blocked), mails use the Email Template Index, and the monthly figures go into the existing snapshot.
