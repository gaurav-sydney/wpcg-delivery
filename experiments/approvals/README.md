# WPCG approval journey (P-WPCG-9): build of plan P-WPCG-8, staging only

Experimental, like the WPCG app: not in the PRD or feature register until it works and Gaurav verifies it.
Design: `plans/committee-approval-journey.md` (draft PR 5, P-WPCG-8). This folder builds that plan as written.

Gaurav (19 Dec, Sydney): "Would you be able to build this end-to-end and send me at least one submission for each
type for approval? Can you keep it only for my account". He then chose option 2: his main account is the whole test
committee and votes; his second account gets a free staging-only test membership and submits.

## What it is

- `wordpress/mu-plugins/wpcg-approvals.php` and `wpcg-approvals/`: a must-use plugin.
  - `types.php`: the seven types and their forms (What's On event, class, guest post, business listing, member deal,
    volunteer role EOI, committee proposal) and what approval does to each (publish or schedule the draft post,
    give the EOI role, or nothing for a proposal). Gig claims have no vote (plan 3.1) and are not here.
  - `core.php`: tables (items, votes, log, push links), the committee role `wpcg_committee`, paid-member check
    (ProfilePress active subscription to General Member or Local Business), the rule (more than half of the whole
    committee, approve or reject, Gaurav 19 Dec), hourly reminder, and a view-only wpDataTables table
    "WPCG submissions and votes" for monthly reporting.
  - `notify.php`: plain-text mails (received, for your vote, decided, reminder) and app pushes to phones linked to
    the committee or the submitter.
  - `api.php`: `/app/api/approvals/{session,submit,mine,pending,item,vote,link-push,agent}` on the app's address, so
    the website sign-in carries over. POSTs need a nonce and the same origin.
  - `agent.php`: the submission helper. It only fills the type's answers from what the member wrote; the member
    checks them and taps Submit. No chat. With a WPCG key (option `wpcg_appr_ai`) it makes one forced tool call
    under a hidden monthly cap, a per-minute rate and a per-member monthly ceiling; otherwise, or at any limit or
    error, it quietly uses a rules fill (dates, times, links, title). Staging has no key, so it runs the rules fill.
  - `cli.php`: `wp wpcg-appr status|setup-test|seed-test|vote|undo`; a mail the host refuses (it takes about ten a minute) waits in a small queue and is retried a few minutes later. setup-test and seed-test refuse to run unless
    the staging guard is active.
- App screens (in `experiments/pwa/app/web/src`): `/app/submit` (sign in, Join card for non-members, pick a type,
  describe it or fill the form, optional file up to 5 MB, Submit, your submissions) and `/app/approvals` (sign in,
  waiting items with answers, picture and votes so far, Approve or Reject with a note, decided list, link this phone
  for alerts). Both open from More > Members and committee, and from alert taps.
- `staging/fx-staging-guard.php` 1.1.0: the staging guard still blocks every mail, except a mail that carries the
  approvals marker header, has no Cc or Bcc, and goes only to addresses in the staging-only option
  `fx_staging_guard_mail_to`. No address is in the repo. `fx-staging-guard.v1.php` is the version it replaced.

## Trial defaults for the open questions (Gaurav to decide; plan section 9)

| Question | Trial default |
|---|---|
| Helper monthly cap | $2 a month on WPCG's key; no key on staging, so rules fill only |
| Can both plans submit every type | Yes |
| Membership lapses while an item is in review | The item carries on |
| Approved with no publish date | Publishes at once (a date publishes at 8 AM that day) |
| Committee alerts in quiet hours (9 PM to 8 AM) | Sent (setting `committee_quiet_hours`) |
| Reminder | Once, 48 hours after submission |
| Mail wording | Plain test wording; the Email Template Index wording waits for his approval |
| EOI approved | Test items give no role; logs "would give" |

## Acceptance criteria and checks

Unit (no WordPress): `php experiments/approvals/tests/unit.php`

- AC-R1 Votes needed are FLOOR(n/2)+1 of the whole committee (n = 1..7).
- AC-R2 Approve and reject use the same line.
- AC-R3 Below the line the item stays in review; a one-person committee decides alone.
- AC-R4 No committee, no decision.
- AC-G1 Staging mail goes out only with the marker header to listed addresses.
- AC-G2 Any unlisted address in the To list blocks the whole mail.
- AC-G3 Mail without the marker stays blocked.
- AC-G4 Any Cc or Bcc blocks the mail.
- AC-G5 An empty recipient is blocked.

On staging (run with WP-CLI and the app; results in the PR):

- AC-S1 Only paid members see member types; others see the Join card with both plans.
- AC-S2 A submission makes a pending draft post marked [TEST], a row in review, a log line, a "received" mail to
  the submitter and a "for your vote" mail to the committee, and nothing to anyone else (guard log).
- AC-S3 Each of the seven types can be submitted and shows in the committee's waiting list with its answers.
- AC-S4 A committee vote decides when it reaches more than half; approval publishes (or schedules) the post,
  rejection returns it to draft; the submitter gets the decision mail.
- AC-S5 A vote from a non-committee account is refused; a decided item takes no more votes.
- AC-S6 The helper fills answers without a key (rules fill) and never submits by itself.
- AC-S7 Undo leaves no approvals table, option, role, test post or test membership.

## Undo

On the site (staging):

```
wp wpcg-appr undo --yes
rm -f wp-content/mu-plugins/wpcg-approvals.php && rm -rf wp-content/mu-plugins/wpcg-approvals
wp option delete fx_staging_guard_mail_to
cp <backup>/fx-staging-guard.php wp-content/mu-plugins/fx-staging-guard.php   # or staging/fx-staging-guard.v1.php
```

and put back the app files from the backup (or the previous `wpcg-app/app/` build). `undo` removes the test posts
and their files, the four tables, every `wpcg_appr_` option and user setting, the wpDataTables view, the committee
role and the staging test membership it made.

## Live

Not on live. Putting it on live is a separate step on Gaurav's yes, additive only (new plugin files, the two app
screens), with no test data, no staging guard change and the committee chosen by him.
