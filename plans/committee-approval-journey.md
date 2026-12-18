# Committee approval journey: plan to build on what exists

Status: plan only, nothing built; revised 18 Dec after reading the shared sheets, then with the data and workflow
design (section 3), then with the last five files (Process Register, templates, Gig Board), then 19 Dec with the members-only,
agent-assisted front door (section 3.0). Gaurav's ask (19 Dec, Sydney):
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

- The Process Register (step 2.7) and the approval template: more than half carries the decision "without
  Gaurav's personal supervision"; his own approval is for content never put to a vote.

Only the formula is enforced today, and the register limits the President's approval to items that skip the vote.
**Decided (Gaurav, 19 Dec Sydney): "Yes, more than half only".** More than half of all committee members approve or
reject; the President's approval alone does not decide an item that is put to a vote.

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

**What the last five files add** (shared 18 Dec, read read-only):

- **Process Register** (17 processes, 79 steps, scheduled jobs):
  - It describes the voting and roles flows the same way the sheets do. Votes reach the Votes tab by a manual sync.
    The vote form accepts any proposal ID and doesn't stop duplicate votes.
  - WordPress contributor accounts are made by hand in wp-admin.
  - Committee members are added only after they approve the responsible AI usage policy.
  - Its rule (step 2.7): "If more than 50% of the committee agree, the content goes through without Gaurav's
    personal supervision"; "Content never put to a vote still needs Gaurav's approval".
  - Two scheduled jobs read the result:
    - the daily content job turns items newly marked Approved in Content Approvals into social drafts;
    - the monthly report job drafts a committee snapshot on the second Friday, for the third-Tuesday meeting.
- **Content approval email template:**
  - It sets the wording: full description, type, submitter, the rule with the threshold worked out, and Approve and
    Reject links.
  - It goes to the committee's Google Group.
  - It notes that "Apps Script is blocked" on this route, so a vote needs one extra tap on the form.
- **Email Template Index** and its Composition Standard:
  - This is the single source of truth for every WPCG email; each template is marked Notification, Sequence,
    Broadcast or Invitation.
  - The committee vote and content approval mails exist. Nothing exists for the submitter ("received",
    "live", "not accepted").
- **Gig Board:** a list of open volunteer gigs, each with a time needed, skill, status, who claimed it and when it
  was done. Claims aren't linked to it, and nothing on it calls for a committee vote.
- **Email Triage Log:** Muse labels incoming mail, and a labelled mail can be a content submission. It doesn't
  change the plan; mail stays a second way in, handled by Muse at first.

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
- Sheets: become a view-only copy that WordPress keeps up to date, so people who aren't technical keep the view
  they know (section 3.6). Gaurav's existing sheets stay untouched during the trial.
- n8n stays for outside calls only, not as the journey's engine: reading Google Form responses during the trial,
  writing the Sheet copy, social posts after approval, Drive folder sharing. As an engine it would add a second
  place moving data between the same two ends.

Options set aside:
- *Keep Sheets as the logic and add Apps Script triggers:* cheapest, but votes still come from an open form link,
  and publishing and push still have to reach WordPress.
- *n8n as the engine:* works, but adds a runtime and credentials for a flow that starts and ends in WordPress.
- *Activepieces chat approval (F-53):* built for one operator approving a social post, not a committee vote.

## 3. Design: where the data lives and the core workflow

Added 18 Dec at Gaurav's ask ("First tell me the design- where you would store data and design the core workflow
which will bind with forms and approvals and notifications", then "Add this to PR 5").

### 3.0 Front door: paid members submit, with an agent to help

Added 19 Dec at Gaurav's ask ("I would like to have every resident to have agentic experience", then "Add it to
PR 5"), then changed the same day: "I need a way to confirm the user is a paid member... We need to verify it through
Profile Press". He chose **A** (paid members only) and **Y** (small allowance, then bring your own key). He then
replaced Y the same day: "does really member need to know? I mean, I just need to prevent an abuse by having an
umbrella number... We just need to restrict that to whatever MCP and AGUI can generate... No chat is allowed after
all", then "Update PR 5".

**Who can submit: paid members only (A).**
- A member signs in to the app with their site account (the same log-in page as section 5). Before the app shows
  Submit, the site checks ProfilePress for an active subscription to either plan. Others see a "Join to submit" card
  with the two plans and their checkout links, using the plan card the site assistant already has (`plan_options`
  in `fx-agentic-wpcg`).
- The endpoint checks the membership again on every submission, so the app can't be bypassed.
- Because the member is signed in, the email-confirm step is dropped: the account already proves who they are. The
  bot check is replaced by a per-member rate limit. File limits stay: text, Word, PDF and images, with a size cap
  (question 11), kept private on the site until the item is approved.
- Uploads go on the site's own form. A copy is filed in the Drive folder for the committee to see (question 9).

**What ProfilePress holds on WPCG today** (checked 19 Dec, read only):
- ProfilePress 4.18.3 and ProfilePress Pro 4.19.0 are active on the live site.
- The Join page offers two plans through the ProfilePress checkout: **General Member**, $20 a year (plan 1), and
  **Local Business**, $99 a year (plan 2). The site assistant already reads these plans from ProfilePress.
- The check uses ProfilePress's own customer record for the signed-in user: does it hold an active subscription to
  plan 1 or plan 2? Plan 1 counts as an individual member and plan 2 as a business. Expired, cancelled or pending
  subscriptions don't count.
- Not yet confirmed: the database and member records couldn't be read from here, so the exact status values and
  whether any members joined outside the checkout get checked on staging as the first build step. The site also runs
  a `wpcg-portal-manager` plugin. That step also checks whether it already does a member check that can be reused.

**The agent: submissions only, with one hidden cap for WPCG.**
- The agent lives in the app's Ask, for signed-in paid members only. A member types "I want to post a yoga class".
  The agent asks only the questions that type needs, fills in the same form, shows a preview card, and sends it only
  when the member taps Submit. It never submits on its own and can't approve or publish.
- **No free chat.** The agent can only call a fixed set of submission tools: start a submission, fill fields,
  attach a file, show a preview. It answers only with cards (AG-UI and OpenUI), never with open text. Anything off
  topic gets one fixed line pointing back to what it can help with, and that line makes no AI call.
- **One hidden monthly cap for WPCG**, set in WordPress, plus a spending limit on the AI provider's account. The
  key stays on the server: the app calls WordPress, and WordPress calls the AI. Members never see an allowance or a
  number, and there's no bring-your-own-key in this flow.
- **Two quiet guards against abuse:** a limit on requests per minute, and a high ceiling per member that only a
  script would ever reach.
- **When the cap is reached,** the agent quietly hands over to the plain form with everything filled in so far.
  Nobody gets a "you've run out" message, and the plain form always works.
- **Usage is logged** (calls and cost per month, no member details) and goes into the monthly report (section 3.6).
- This reuses the factory's agent assistant engines (FRACTEDGE-platform
  `capabilities/experience/agent-assistant-factory`): capped generation on the site's key with a monthly budget, a
  rate limit and a reply size limit, and a rules fallback that always works. A ceiling per member (beside the rate
  per address) and a tools-only, cards-only mode aren't there yet. They get raised as a factory request, not built
  in this repo.
- It builds on the Ask trial that is on staging only (draft PR 4); the live app has no Ask yet.

**After Submit, the journey in 3.2 runs unchanged:** WordPress draft, committee email and phone alert, vote. Once
more than half approve, the post is published at the date the member asked for (WordPress schedules it) or, if no
date was given, goes on a daily review list (question 10).

### 3.1 Where the data lives: the WPCG WordPress database

| Store | What it holds |
|---|---|
| Submissions table | One row per request: type (What's On, guest post, EOI, listing, deal, class, gig claim), status, the member's site account and plan (no contact details copied into the Sheet copy or reports), the answers, the poster or file link, the publish date they asked for, the draft post it made, the due date for a decision |
| Draft post | Made the moment something is submitted, as an event, listing, deal or article in draft (WordPress "Pending review"). Publishing flips it live, so nothing is retyped. Only for types that publish: an EOI or a gig claim makes no post |
| Votes table | One row per committee member per item: approve or reject, optional comment, time. One vote each, changeable until the item is decided |
| Committee | WordPress users holding the committee role, matching the Roles & Access "Committee Member" role, with a President flag for the President (Admin) role |
| Activity log | Every status change and vote. It drives the notifications, the reports and the Sheet copy, and replaces the Audit Log tab Muse writes by hand |

Plain database tables, the same way the app's alerts already work (`wp_wpcg_app_notices`), so no new datastore.

### 3.2 One workflow for every type

1. **Submitted:** the row is saved, files are stored privately and, where the type publishes, its draft post is made.
2. **Acknowledged:** the member gets "we received it, we're reviewing".
3. **In review:** every committee member gets a push and a badge on the app's bell.
4. **Voting:** members approve or reject in the app; the rule is checked after each vote.
5. **Decided:** approved runs the type's approve action (now, at the requested date, or onto the daily review
   list) and tells the submitter; rejected sends a polite note.
6. **Reminders:** if the item is still open when its reminder time comes, the committee gets a nudge.

Each type has a small settings block: the approval rule (section 6), the reminder timing, and what "approved" does.

| Type | On approve |
|---|---|
| What's On | Publish the event |
| Guest post, listing, deal, class, news post | Publish the draft in its category (from the Roles tab) at the requested date, or put it on the daily review list if none was given |
| EOI | Give the WordPress role from the Roles tab; share the Drive folder (Muse at first, later one n8n step) |
| Gig claim | No committee vote: the claim marks the gig taken on the Gig Board and tells the claimer and the organiser (question 8) |
| Proposal (motion) | Record the decision; nothing to publish. Covers the Votes sheet's motions such as event stalls |

### 3.3 Forms

Every way in ends at one site endpoint, which creates the submission. This removes Muse's copy-and-paste
bridges. Bridges such as n8n call it with a secret per source. The site form and the Ask agent call it as the
signed-in member, and the endpoint checks the paid membership again (section 3.0).

The approval template says Apps Script is blocked, so a script inside each Google Form may not be possible. In
order of preference:
1. **What's On, the first flow, moves into a form on the site and in the app.** It posts straight to the endpoint,
   and the poster is uploaded to the site instead of a folder anyone with the link can open.
2. **Other Google Forms stay during the trial.** Their response sheets are read every few minutes by one n8n flow
   (the factory's default integration tool), which posts new rows to the endpoint.
3. **A script per form,** only if Apps Script turns out to be allowed on the WPCG account.

Later every form moves into the site and the app, where paid members submit once signed in (section 3.0). Mail that
Muse labels as a submission can use the same endpoint.

### 3.4 Approvals

Committee members sign in to the app once with their WPCG account and see a **Pending** list, with Approve and
Reject on each item (section 5).

### 3.5 Notifications

The app's alerts table and push are reused, with three audiences: **public** (today's alerts), **committee** (new
item, reminder, decided) and **submitter** (received, live, not accepted). Email goes to submitters and to
committee members without the app. Committee notices go at once, not on the 15-minute tick.

Every mail comes from a template in the Email Template Index and follows its Composition Standard:
- **Content approval** and **committee vote** mails: kept, but their Approve and Reject form links become one
  "Vote in the app" link to the item, which asks the member to sign in.
- **Three new Notification templates** for submitters: "received, we're reviewing", "it's live" and "not accepted".
  They are drafted as Draft in the Index for Gaurav to approve before use.
- **A reminder** template for the committee.

### 3.6 Reporting: wpDataTables, plus a view-only Sheet

- **wpDataTables is the view and report, not the store.** It reads the same tables the workflow writes to, the way
  the alerts table is shown today.
  - Day to day: a committee table of every submission with type, status, votes so far and days waiting.
  - Monthly report page: submissions by type, approved and rejected, average days to a decision, votes cast per
    member, reminders sent, items that went live.
  - The figures go into the monthly snapshot the committee already gets: it is drafted on the second Friday for the
    third-Tuesday meeting. There's no separate 1st-of-month mail, and the snapshot stays a draft that Gaurav approves.
    A push points committee phones to the report page.
- **A Google Sheet copy for people who aren't technical**, kept up to date one way only: WordPress writes, the
  Sheet shows. It is view only, so a typed-over cell can never undo a vote or a decision; changes go through the
  forms and the app. Submitters' contact details never go into it. Each item's row updates when it changes or gets a vote, with a full refresh every night, and a
  Summary tab carries the monthly report. Gaurav's existing Votes and Roles & Access sheets stay as they are during
  the trial; the copy is a new tab or file beside them.
- **The Sheet copy keeps the Content Approvals columns** (content ID, title, type, status, counts, threshold), so
  the daily content job keeps turning newly Approved items into social drafts without being changed.
- **How the copy is written:** with Apps Script reported as blocked, a script in the Sheet can't pull from the site.
  Either the site writes to the Sheet (a Google key stored on WordPress), or the same n8n flow does (the key stays
  in n8n). It's Gaurav's call (question 4).

### 3.7 Factory or WPCG

The engine is the factory capability: statuses, votes, rules, reminders, notification fan-out, reports and Sheet
sync. WPCG supplies only its types, forms, wording and committee. The quote-to-order idea would reuse the same
engine with a manager instead of a committee.

## 4. Keep, replace, automate

| Today | Plan |
|---|---|
| Google Forms for intake | Keep at first; one bridge turns each submission into a pending item in WordPress. Later, paid members submit on the site's own form or through the app's Ask, once signed in (section 3.0). |
| Vote form with pre-filled name → Votes tab | Replace with Approve / Reject in the app, tied to the signed-in member (and a log-in link in the mail for anyone without the app). |
| Proposals `COUNTIFS` + Content Approvals threshold, counts copied by hand | WordPress counts votes and applies the same `FLOOR(n/2)+1` rule, with the committee size counted from the members who hold the role. The Sheet copy shows them (section 3.6). |
| Status typed in two sheets | One status in WordPress, shown in wpDataTables and the Sheet copy. |
| Muse sends approval and outcome mails | WordPress sends them: "received, reviewing" to the submitter, "for your vote" to the committee, "live" or "not accepted" to the submitter. |
| Muse publishes the draft | WordPress publishes when the rule is met. |
| Audit Log written by Muse | Every vote and decision is stored with who and when; the activity log replaces the hand-written Audit Log. |
| EOI → role → Drive folder and WordPress role | The EOI itself becomes an item the committee votes on. Approval sets the WordPress role from the Roles tab; Drive folder sharing stays with Muse at first, later one n8n step. |
| What's On form not linked to the tracker | The form feeds WordPress directly (pending event); the Sheet copy shows it. |
| Gig claims, newsletter submissions | Out of the first slice; same bridge pattern later. |
| Registers | Unchanged. |

## 5. Committee log-in and approving on the phone

1. Each committee member uses a site account (most may already have one for the Operations Hub) with a new
   `wpcg_committee` role (the Roles tab's Committee Member), built like the factory's desk roles, so it can vote
   but never reach wp-admin. The President keeps Editor and gets the committee role too.
   As the Process Register says, a member gets the role only after approving the responsible AI usage policy.
2. In the app, a **Committee** tab shows only after sign-in. Sign-in uses the site's existing log-in page and
   returns to `/app/approvals`; the app and site share one address, so the normal site session carries over.
3. When an item arrives, the plugin adds a notice for the `committee` group and sends it at once (not on the
   15-minute tick). A phone's subscription is linked to the signed-in member, so only committee phones get it.
4. The push opens the item: what it is, who it is for, the text and picture, the votes so far, Approve or Reject
   (with an optional reason). One vote per member; it can be changed until the item is decided.
5. When the rule is met, the item publishes (or is closed), the committee gets one "decided" notice, and the
   submitter gets their mail. Every vote is kept with the member and time.

## 6. The rule, as settings

Decided, matching the Content Approvals formula: **approve when approvals ≥ FLOOR(n/2)+1, reject when rejections ≥
FLOOR(n/2)+1, otherwise pending**, where n is the number of people holding the committee role, so adding a member
changes the threshold without a code change. Switches for what Gaurav decides:
- President override: none (decided).
- Deadline: the Proposals tab already has a deadline column but nothing uses it. Suggested use: a reminder at the
  deadline, then the item waits for Gaurav.
- Changing a vote before the item is decided.

## 7. Build order (small, additive, staging first, live untouched)

0. Gaurav answers the questions below. On staging, read only: confirm how ProfilePress records an active
   subscription and whether `wpcg-portal-manager` already checks membership. On staging, two test members hold the committee role, so the threshold is 2,
   matching the sheet.
1. **Workflow core** on staging: a small must-use plugin beside the app's (`wpcg-approvals`) with the submissions,
   votes and activity tables, the committee role, the per-type settings, the committee wpDataTables view, and checks
   as acceptance criteria.
2. **Committee screen in the app** on staging: sign in, list, item, Approve / Reject, push to committee phones.
3. **First flow end to end: What's On** (it has a test poster, test mails and an unlinked form already).
   What's On form on the site and in the app, for a signed-in paid member → site endpoint → pending event draft →
   committee vote in the app → event published → submitter told. Runs beside the Sheet flow in test mode.
4. The three submitter templates (drafted in the Email Template Index for Gaurav's approval), the "Vote in the app"
   link in the existing approval mails, the view-only Sheet copy (with the Content Approvals columns the daily
   content job reads), the monthly report page and its figures in the second-Friday snapshot.
5. Add one type at a time: EOI (approval sets the WordPress role from the Roles tab), guest post, business listing
   (reusing the F-28 listing flow), deal, class.
6. **Agent in the app's Ask** on staging, for paid members, from the draft PR 4 trial: asks the type's questions,
   shows the preview card, calls the same endpoint on the member's tap of Submit. Runs
   under the hidden WPCG cap, then hands over to the plain form (factory request for the per-member ceiling and
   tools-only mode).
7. Live: install additively on Gaurav's go, tried with test members first.
8. Retire the vote form and Muse's bridges for flows that have moved, once he is happy.

Undo at every step: delete the plugin folder and its tables; the app and site work as before.

## 8. Factory or WPCG-only

- **Reusable (harvest into the factory after WPCG works):** the workflow engine (statuses, votes, rules,
  reminders, notification fan-out, reports, Sheet sync), the app's committee screen, push to a role's phones. WPSC's committee could use it as is.
  Fits beside the journey PWA template (FRACTEDGE-platform draft PR 178). Raised as a factory request, not built
  in the platform from this repo.
- **WPCG-only:** the content types and their fields (event, guest post, listing, deal, class), the role table and
  its WordPress categories, the members, wording and rule values, Drive folder sharing for contributors, the Sheet
  mirrors.

The PWA stays out of the PRD until Gaurav verifies it; F-56, F-58 and F-62 are updated only once the journey runs.

## 9. Questions only Gaurav can answer

1. Reminders: how many days before the first nudge, and after the last one, does the item wait for you or
   something else happen?
2. Who is on the committee? The sheet types the size as 2 but lists only the President, and there are no
   Committee Member rows yet.
3. Should committee pushes wait out the 9 PM–8 AM quiet hours?
4. Sheet copy: should the site write to it (a Google key stored on WordPress), or the n8n flow (the key stays in
   n8n)? Is Apps Script blocked on the WPCG Google account altogether, or only on Muse's route?
5. First flow: What's On (suggested) or EOI?
6. Is the What's On poster folder meant to stay open to anyone with the link? Submitters' posters sit there.
7. What should Muse keep doing once the bridges move (triage, registers, Drive folders)?
8. Gig claims: may anyone claim an open gig straight away, or should a claim be confirmed first?
9. Uploads copied to the Drive folder: which Google account should file them, and may it get write access to
   that folder? Today we can only read it. Or should files stay on the site only?
10. Approved items with no publish date go on a daily review list: who looks at it, and should an item publish by
    itself at a set time if nobody acts?
11. File limits: is 10 MB per file, up to 3 files per submission, about right?
12. The monthly cap for the Ask agent across all of WPCG: how much? (No number is assumed; nothing runs on the WPCG
    key until you set it.)
13. Plans and types: may General Members and Local Business members submit every type, or are offers and deals for
    business members only?
14. If a membership lapses while the member's item is in review, should the item carry on or be withdrawn?
