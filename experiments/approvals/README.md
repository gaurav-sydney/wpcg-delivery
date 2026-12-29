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

## Offers from outside: email and the website form (0.3.0, #52, #53, #57)

An outside organiser can offer a class, event or article without an account. Both doors make the same item.

| Step | Where |
|---|---|
| Email | n8n posts the labelled mail to `/wp-json/wpcg-offers/v1/intake` with its own key (submit only). The mailboxes it takes offers from are in the config (`offers.mailboxes`) |
| Website | page `/offer-a-class/`, shortcode `[wpcg_offer_form]` |
| Settle and vote | `/app/offers` on the app's address, committee accounts only. Open details (two dates, is the hub free, wording to check) are settled before a vote counts |
| Booking | every class, and only classes (`schedulable` in `entry-points.yaml`): one TidyCal page per session, made private; when each offers only its own time, the pages are opened and the class published together, or neither is (F-114, `offer-schedule.php`) |
| Stay in step | a new name or number of places goes to both; a new day or time takes it off both and back to the committee; a class that leaves the website by any route has its pages closed, tried again until done. No page or booking is ever deleted |
| Take off | anything published or scheduled: "Take it off the site" at `/app/offers/<id>` with a reason makes its page a draft; "Put it back" needs no new vote and keeps its day (F-113) |
| Record | wpDataTables view "WPCG offers from outside", view only |

- `offer-rules.php` (what a type needs, what is open) and `offer-reader.php` (reads a mail by rules, guesses nothing) are
  plain PHP. The types come from `capabilities/content/interest-to-publish/entry-points.yaml`; `offers/entry-points.json` is
  generated, not edited. `offers.php` is the WordPress side and `offer-schedule.php` the booking pages. Another type plugs in through the engine's filters
  (`wpcg_appr_hold_publish`, `wpcg_appr_public`, `wpcg_appr_publish_<kind>`, `wpcg_appr_api_routes`).
- Refined for review, 0.4.0 (#59): a phone number or address shows only when the committee ticks it; how people register is
  set per class; one date can hold several sessions; an offer can be dropped, brought back or changed before it is decided;
  the app's More tab has an Offers tile for the committee. `staging/class-button.php` points the home page's button at the form.
- What differs between sites is config, never code (F-116): `config/{staging,live,ci}.json`, checked by `config.schema.json`;
  `php config/check.php` lists what differs and why. Private values are named there (`@president`) and held on the server.
  Which doors are open is `doors.open`; who approves is `approvers.*`, by what rule is `voting.*`. The live package: `live/` (#60).
- The booking step (settings `booking.*`; on staging `booking.fixed_pages` are its two test pages) does one thing a call: look, prepare, list or withdraw. TidyCal can't be told a page's hours, so a committee member
  sets them there; the class waits until they are right.
- Keys: each side makes its own with `wp wpcg-appr key <name>` (or its own tool) and hands over the SHA-256 only
  (`wp wpcg-appr private <name>`). No key is in the repo.
- The staging guard lets exactly the addresses in option `fx_staging_guard_http_to` out; read it, add, write it back.
- Organisers' contact details stay in the engine's table for the committee and never reach the published page or the log.

Checks: unit as below; `tests/wp/run.sh take-down scheduled together` (a throwaway WordPress, in CI); `tests/staging-check.php` (on the host, over HTTP, clears up after itself); `tests/look.mjs` (the offers screens look like the app); `tests/screens.mjs`
(the screens in Chrome at 390 px on the engine's own data, in CI). Screenshots: `docs/screenshots/52/`.
Kept as a draft (`publish.to`), put on the site, undone (`undo.who`) and put back: `hold.php`, checked by `run.sh held` and
`run.sh undo`.

Put on staging and take off: `staging/deploy.sh --apply`, `--rollback`.

Not here yet: a model reading the mail (#55), flyers and logos (named, not fetched), an offer that is never settled closing by
itself, and telling people who booked that a class moved.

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
| EOI sent for somebody | `for_email` says whose offer it is; the role goes to that account, or to nobody when there is none yet (#127) |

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
