# Committee approval journey: plan to build on what exists

Status: plan only, nothing built. Gaurav's ask (19 Dec, Sydney): "You need to first plan and tell me exactly how can
you build on top of this." Tracked as P-WPCG-8. No personal details of members or submitters are kept here.

## 1. What exists today

**The test flows (from Gaurav's list, test mode only).** Form collects → Sheet holds the logic → Muse (the assistant
on the WPCG mailbox) sends the email and syncs → website publishes last. Every trigger passes through Gaurav.

| Flow | Pieces | Manual bridge today |
|---|---|---|
| 1 Committee approval | Vote form, Votes sheet, Roles & Access sheet (Content Approvals tab flips at more than 50%), approval email template | Muse copies votes into the sheet, copies tallies, sends the mails, publishes the draft |
| 2 Contributor EOI | EOI tab; on approval a Drive folder is shared | Muse shares the folder |
| 3 What's On | Form, Drive folder (one test poster), tracker | Form is not linked to the tracker |
| 4 Gig claims | Claim form, Gig Board | Not linked |
| 5 Newsletter submissions | Form | Not linked |
| 6 Registers | Email Triage Log, Content Calendar, Process Register | Kept by hand / Muse |

**The approval mail as it runs now** (test mail, 28 Nov): content ID, type, description, link to the file, the rule
text, and two pre-filled form links (Approve, Reject). The voter's name is pre-filled in the link and nothing checks
who pressed it, so anyone holding the link can vote as anyone. That is the main gap to close.

**Quorum as the sheet has it today:** more than half of *all* committee members must approve (test committee of 2,
so 2 approvals). An earlier ad-hoc mail and PRD row F-62 add "or the President approves". This needs Gaurav's call.

**On the site and in the app (checked in the repo and draft PRs):**
- Site log-in, sign-up and account pages (F-42) and the committee Operations Hub V4 behind log-in (F-41).
- The WPCG app at `/app/` on live and staging (draft PR 2): Web Push with VAPID keys made on the site, phone
  subscriptions per group (`wp_wpcg_app_push`), one notices table (`wp_wpcg_app_notices`, shown in wpDataTables),
  a 15-minute cron, quiet hours 9 PM–8 AM, a bell with unread counts. No log-in inside the app yet.
- Assistant plugin `fx-agentic-wpcg`: public form and lead endpoints (no log-in).
- Factory `fx-desk` roles (vendored): roles built from desk-only permissions that keep users out of wp-admin.
- PRD draft PR 1 already describes the journeys: F-56 guest author, F-58 What's On with committee approval, F-62
  voting rule, F-28 listing approval (n8n flow), F-52 offer a class (approval in Slack), F-53 social approval
  (Activepieces chat). Their example specs ask to keep WordPress as the publishing surface, reuse existing
  identity and data, and give contributors no admin access.

**Could not open:** the 11 linked Drive files (vote form, Votes sheet, Roles & Access, approval template, What's On
form and tracker, gig form and Gig Board, newsletter form, Process Register, EOI form) are not shared with the agent
account. This plan is built from the two test mails, the What's On folder, the Operations Registers sheet, the
repo and Gaurav's description. Field names should be checked against the sheets before step 3.

## 2. Where the journey runs: the pick

**Pick: WordPress holds the journey, the app is where the committee votes, the Sheets become a mirror.**

- WordPress already publishes the content, already has accounts and log-in, and already sends push from the app's
  plugin. Putting the items, votes and rule there removes every hop Muse does by hand, and a vote becomes tied to a
  logged-in member, which closes the gap above.
- The app is the phone surface Gaurav asked for: a push arrives, the member taps, sees the content, presses
  Approve or Reject. No Slack, no separate chatbot.
- Sheets: kept as the readable register during the trial (WordPress writes a row per item and per decision), so
  nothing he relies on disappears. Later he decides whether a wpDataTables view replaces them.
- n8n stays for outside calls only (for example social posts after approval, Drive folder sharing), not as the
  journey's engine, because it would add a second place moving data between the same two ends.

Options set aside:
- *Keep Sheets as the logic and add Apps Script triggers:* cheapest, but votes still come from an open form link,
  and publishing and push still have to reach WordPress.
- *n8n as the engine:* works, but adds a runtime and credentials for a flow that starts and ends in WordPress.
- *Activepieces chat approval (F-53):* built for one operator approving a social post, not a committee vote.

## 3. Keep, replace, automate

| Today | Plan |
|---|---|
| Google Forms for intake | Keep at first; one bridge turns each submission into a pending item in WordPress. Later the site's own forms post straight in. |
| Votes form with pre-filled name | Replace with Approve / Reject in the app (and a log-in link in the mail for anyone without the app). |
| Votes sheet, Content Approvals tab | WordPress counts votes; the sheet gets a mirror row while Gaurav wants it. |
| Muse sends approval and outcome mails | WordPress sends them: "received, reviewing" to the submitter, "for your vote" to the committee, "live" or "not accepted" to the submitter. |
| Muse publishes the draft | WordPress publishes when the rule is met. |
| EOI: Drive folder shared on approval | Stays manual (or Muse) at first; later one n8n step on the "approved" event. |
| Gig claims, newsletter submissions | Out of the first slice; same bridge pattern later. |
| Registers | Unchanged. |

## 4. Committee log-in and approving on the phone

1. Each committee member uses a site account (most may already have one for the Operations Hub) with a new
   `wpcg_committee` role, built like the factory's desk roles, so it can vote but never reach wp-admin.
2. In the app, a **Committee** tab shows only after sign-in. Sign-in uses the site's existing log-in page and
   returns to `/app/approvals`; the app and site share one address, so the normal site session carries over.
3. When an item arrives, the plugin adds a notice for the `committee` group and sends it at once (not on the
   15-minute tick). A phone's subscription is linked to the signed-in member, so only committee phones get it.
4. The push opens the item: what it is, who it is for, the text and picture, the votes so far, Approve or Reject
   (with an optional reason). One vote per member; it can be changed until the item is decided.
5. When the rule is met, the item publishes (or is closed), the committee gets one "decided" notice, and the
   submitter gets their mail. Every vote is kept with the member and time.

## 5. The rule, as settings

`approve when approvals > half of all committee members` (today's sheet), with switches for the open questions:
President override, what a rejection does, and a reminder or deadline when votes don't come in. Committee size is
counted from the people holding the role, so adding a member changes the threshold without a code change.

## 6. Build order (small, additive, staging first, live untouched)

0. Gaurav answers the questions below; two test members on staging (his account and the agent account).
1. **Approvals core** on staging: a small must-use plugin beside the app's (`wpcg-approvals`), its items and votes
   tables, the committee role, the rule settings, a wpDataTables view, checks as acceptance criteria.
2. **Committee screen in the app** on staging: sign in, list, item, Approve / Reject, push to committee phones.
3. **First flow end to end: What's On** (it has a test poster and test mails already). Form → pending event draft →
   committee vote in the app → event published → submitter told. Runs beside the Sheet flow in test mode.
4. Submitter mails (received, live, not accepted) and the Sheet mirror row.
5. Add one type at a time: guest author EOI, business listing (reusing the F-28 listing flow), deal.
6. Live: install additively on Gaurav's go, tried with test members first.
7. Retire the vote form and Muse's bridges for flows that have moved, once he is happy.

Undo at every step: delete the plugin folder and its tables; the app and site work as before.

## 7. Factory or WPCG-only

- **Reusable (harvest into the factory after WPCG works):** the approval capability (items, votes, rule settings,
  role), the app's committee screen, push to a role's phones, submitter notices. WPSC's committee could use it as is.
  Fits beside the journey PWA template (FRACTEDGE-platform draft PR 178). Raised as a factory request, not built
  in the platform from this repo.
- **WPCG-only:** the content types and their fields (event, guest post, listing, deal), the members, wording and
  rule values, Drive folder sharing for contributors, the Sheet mirror.

The PWA stays out of the PRD until Gaurav verifies it; F-56, F-58 and F-62 are updated only once the journey runs.

## 8. Questions only Gaurav can answer

1. Rule: more than half of all members only, or also "the President approves"?
2. Rejections: does one reject stop an item, or does it need more than half? What if too few vote within a few days?
3. Who is on the committee, and do they already have site accounts?
4. Should committee pushes wait out the 9 PM–8 AM quiet hours?
5. During the trial, are the Sheets still the record, or is WordPress, with the Sheet as a mirror?
6. First flow: What's On (suggested) or guest author?
7. Can the linked forms and sheets be shared read-only with the agent account, so the fields can be checked?
8. What should Muse keep doing once the bridges move (triage, registers)?
