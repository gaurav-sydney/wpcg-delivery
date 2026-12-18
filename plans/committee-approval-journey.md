# Committee approval journey: plan to build on what exists

Status: plan only, nothing built; revised 18 Dec after reading the shared sheets. Gaurav's ask (19 Dec, Sydney):
"You need to first plan and tell me exactly how can you build on top of this." Tracked as P-WPCG-8. No personal details of members or submitters are kept here.

## 1. What exists today

**The test flows (from Gaurav's list, test mode only).** Form collects → Sheet holds the logic → Muse (the assistant
on the WPCG mailbox) sends the email and syncs → website publishes last. Every trigger passes through Gaurav.

What the shared sheets actually hold (read 18 Dec, read-only):

**Committee Votes sheet** (tabs Proposals, Votes, Committee)
- *Votes* has the vote form's fields: timestamp, proposal ID, voter, Approve or Reject, comment. No votes yet.
- *Proposals* counts them with formulas: approvals and rejections with `COUNTIFS` on the proposal ID, total votes
  with `COUNTIF`. It also has a deadline and a draft link. Its status (Voting, Approved, Rejected, Posted) is typed
  by hand; nothing compares the counts with a threshold here.
- *Committee* lists only the President, with no email.

**Roles & Access sheet** (tabs EOI, Roles, People, Content Approvals, Audit Log)
- *Content Approvals* holds the rule:
  - threshold = `FLOOR(committee size / 2) + 1`, that is more than half of all members;
  - status = Approved when approvals reach the threshold, Rejected when rejections do, otherwise Pending.
  - The approve and reject counts and the committee size (2) are typed in, not linked to the Votes sheet, so
    Muse copies the tallies across. Nothing happens at a deadline.
- *Roles* maps each role to what it may submit, a Drive folder, a **WordPress role** and a **WordPress category**:
  - Events Contributor, Guest Author, Business Deal Contributor and Class Provider map to WordPress Contributor
    (categories Events, Local Guide, Deals, Classes).
  - President (Admin) maps to Editor, and its description says it can approve content, allocate roles and publish.
  - Committee Member "votes on EOIs and content" and has no WordPress role yet.
  - Social Media Contributor and Minutes Secretary have Drive folders only.
- *EOI* records applications, a status (New, Under review, Approved, Declined) and the role allocated.
- *People* records who holds which role and who approved it. Today it has the President and one test person, and
  no Committee Member rows yet, although the committee size is typed as 2.
- *Audit Log* records role, folder and approval actions; Muse writes it.

**What's On tracker**
- Monthly tabs whose columns match the What's On form; status Received, Approved, Published.
- Its README says the form "can be linked" but isn't yet, and that the poster folder is open to anyone with the link.
- Its README states the rule as "more than 50% of the committee agree, or Gaurav approves it".

**Forms** (What's On, Claim a gig, Newsletter submission, and two untitled forms, most likely the vote form and the
EOI form). Google Drive doesn't expose a form's questions, so their fields are taken from the sheets they feed.

| Flow | Pieces | Manual bridge today |
|---|---|---|
| 1 Committee approval | Vote form → Votes tab; Proposals counts; Content Approvals applies the rule | Muse adds the proposal, copies counts and committee size into Content Approvals, types the status in both sheets, sends the mails, publishes, writes the Audit Log |
| 2 Contributor EOI | EOI tab → role allocated → People, Drive folder, WordPress role | Muse moves the row along, shares the folder, would set the WordPress role |
| 3 What's On | Form, poster folder, monthly tracker tabs | Form not linked; rows and status moved by hand |
| 4 Gig claims | Claim form, Gig Board | Not linked |
| 5 Newsletter submissions | Form | Not linked |
| 6 Registers | Email Triage Log, Content Calendar, Process Register | Kept by hand / Muse |

**The approval mail as it runs now** (test mail, 28 Nov): content ID, type, description, link to the file, the rule
text, and two pre-filled vote-form links. The voter's name is pre-filled and nothing checks who pressed it, so anyone
holding the link can vote as anyone. That is the main gap to close.

**The rule, as written in three places:**
- The Content Approvals formula: more than half of all members to approve, and the same to reject; no override,
  no deadline action.
- The What's On README, an older mail and PRD row F-62: the same majority, "or Gaurav approves".
- The President role's description: "approve content … publish".

Only the formula is enforced today. Gaurav decides which one the journey uses.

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

**Still not shared:** Gig Board, Email Triage Log, Content Calendar, Process Register and the approval email
template doc.
- The Gig Board would show how claims are matched; it matters only when gigs join the journey.
- The template doc would give the exact mail wording to keep; the two test mails already show its content.
- The three registers would show what Muse logs today; they matter only for retiring Muse's bridges in step 7.

None of them changes the pick or the first steps.

## 2. Where the journey runs: the pick

**Pick: WordPress holds the journey, the app is where the committee votes, the Sheets become a mirror.**

- WordPress already publishes the content, already has accounts and log-in, and already sends push from the app's
  plugin. Putting the items, votes and rule there removes every hop Muse does by hand, and a vote becomes tied to a
  logged-in member, which closes the gap above.
- The app is the phone surface Gaurav asked for: a push arrives, the member taps, sees the content, presses
  Approve or Reject. No Slack, no separate chatbot.
- The Roles tab already maps contributors to WordPress Contributor and the President to Editor. In WordPress a
  Contributor's post waits as "Pending review" until someone publishes it, so the journey follows the
  roles Gaurav already designed instead of adding new ones. It needs one new role, Committee Member, which can
  vote but can't edit or publish.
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
| Google Forms for intake | Keep at first; one bridge turns each submission into a pending item in WordPress. Later, signed-in contributors submit straight into WordPress as Pending review. |
| Vote form with pre-filled name → Votes tab | Replace with Approve / Reject in the app, tied to the signed-in member (and a log-in link in the mail for anyone without the app). |
| Proposals `COUNTIFS` + Content Approvals threshold, counts copied by hand | WordPress counts votes and applies the same `FLOOR(n/2)+1` rule, with the committee size counted from the members who hold the role. Both tabs get a mirror row while Gaurav wants them. |
| Status typed in two sheets | One status in WordPress (Pending, Approved, Rejected, Published), mirrored. |
| Muse sends approval and outcome mails | WordPress sends them: "received, reviewing" to the submitter, "for your vote" to the committee, "live" or "not accepted" to the submitter. |
| Muse publishes the draft | WordPress publishes when the rule is met. |
| Audit Log written by Muse | Every vote and decision is stored with who and when; the Audit Log tab gets a mirror row. |
| EOI → role → Drive folder and WordPress role | The EOI itself becomes an item the committee votes on. Approval sets the WordPress role from the Roles tab; Drive folder sharing stays with Muse at first, later one n8n step. |
| What's On form not linked to the tracker | The form feeds WordPress directly (pending event); the monthly tab gets a mirror row. |
| Gig claims, newsletter submissions | Out of the first slice; same bridge pattern later. |
| Registers | Unchanged. |

## 4. Committee log-in and approving on the phone

1. Each committee member uses a site account (most may already have one for the Operations Hub) with a new
   `wpcg_committee` role (the Roles tab's Committee Member), built like the factory's desk roles, so it can vote
   but never reach wp-admin. The President keeps Editor and gets the committee role too.
2. In the app, a **Committee** tab shows only after sign-in. Sign-in uses the site's existing log-in page and
   returns to `/app/approvals`; the app and site share one address, so the normal site session carries over.
3. When an item arrives, the plugin adds a notice for the `committee` group and sends it at once (not on the
   15-minute tick). A phone's subscription is linked to the signed-in member, so only committee phones get it.
4. The push opens the item: what it is, who it is for, the text and picture, the votes so far, Approve or Reject
   (with an optional reason). One vote per member; it can be changed until the item is decided.
5. When the rule is met, the item publishes (or is closed), the committee gets one "decided" notice, and the
   submitter gets their mail. Every vote is kept with the member and time.

## 5. The rule, as settings

Default, matching the Content Approvals formula: **approve when approvals ≥ FLOOR(n/2)+1, reject when rejections ≥
FLOOR(n/2)+1, otherwise pending**, where n is the number of people holding the committee role, so adding a member
changes the threshold without a code change. Switches for what Gaurav decides:
- President override: off unless he chooses it.
- Deadline: the Proposals tab already has a deadline column but nothing uses it. Suggested use: a reminder at the
  deadline, then the item waits for Gaurav.
- Changing a vote before the item is decided.

## 6. Build order (small, additive, staging first, live untouched)

0. Gaurav answers the questions below. On staging, two test members hold the committee role, so the threshold is 2,
   matching the sheet.
1. **Approvals core** on staging: a small must-use plugin beside the app's (`wpcg-approvals`), its items and votes
   tables, the committee role, the rule settings, a wpDataTables view, checks as acceptance criteria.
2. **Committee screen in the app** on staging: sign in, list, item, Approve / Reject, push to committee phones.
3. **First flow end to end: What's On** (it has a test poster, test mails and an unlinked form already). Form → pending event draft →
   committee vote in the app → event published → submitter told. Runs beside the Sheet flow in test mode.
4. Submitter mails (received, live, not accepted) and the Sheet mirror row.
5. Add one type at a time: EOI (approval sets the WordPress role from the Roles tab), guest post, business listing
   (reusing the F-28 listing flow), deal, class.
6. Live: install additively on Gaurav's go, tried with test members first.
7. Retire the vote form and Muse's bridges for flows that have moved, once he is happy.

Undo at every step: delete the plugin folder and its tables; the app and site work as before.

## 7. Factory or WPCG-only

- **Reusable (harvest into the factory after WPCG works):** the approval capability (items, votes, rule settings,
  role), the app's committee screen, push to a role's phones, submitter notices. WPSC's committee could use it as is.
  Fits beside the journey PWA template (FRACTEDGE-platform draft PR 178). Raised as a factory request, not built
  in the platform from this repo.
- **WPCG-only:** the content types and their fields (event, guest post, listing, deal, class), the role table and
  its WordPress categories, the members, wording and rule values, Drive folder sharing for contributors, the Sheet
  mirrors.

The PWA stays out of the PRD until Gaurav verifies it; F-56, F-58 and F-62 are updated only once the journey runs.

## 8. Questions only Gaurav can answer

1. Rule: the formula (more than half of all members) only, or also "Gaurav approves" as the tracker and the
   President role say?
2. Deadline: when an item passes its deadline without a decision, remind and wait for you, or something else?
3. Who is on the committee? The sheet types the size as 2 but lists only the President, and there are no
   Committee Member rows yet.
4. Should committee pushes wait out the 9 PM–8 AM quiet hours?
5. During the trial, are the Sheets still the record, or is WordPress, with the Sheets as a mirror?
6. First flow: What's On (suggested) or EOI?
7. Is the What's On poster folder meant to stay open to anyone with the link? Submitters' posters sit there.
8. What should Muse keep doing once the bridges move (triage, registers, Drive folders)?
