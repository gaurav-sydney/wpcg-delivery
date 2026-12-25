# Epic #39: interest-to-publish, with event photos (Memogram MVP) as its first new entry point

Requested by Gaurav (owner), 24 Dec 2026, main chat. Kind: client feature request (F-104 to F-106) plus canonical
structure (F-107). Litmus test, his words: "just an MVP to see whether you have learned enough to deliver this feature
incrementally".

PRD increment: feature register rows F-104 to F-107 in [`L1.md`](L1.md) (they move to `specs/FEATURES.md` with the rest
when PR 1 merges). ACs: AC-M1 to AC-M10 and AC-I1 in the same file.

## What already existed (read 24 Dec)

- **The core:** the committee approvals engine, draft PR 6 (7 types, `who` and `publish` per type, majority of the
  whole committee). Installed by hand on staging 19 Dec; not on main.
- **Its contract, on main:** `design/community-ops/contract.yaml` (submit, list-pending, vote, my-submissions), the
  journey format, mock data, the contract twin and the Gherkin suite (PR 25).
- **The app:** served at `/app/` on WPCG's Hostinger staging (mu-plugin); the Cloudflare Worker binding is not deployed.
- **Offer a class:** Windmill + n8n + Slack + TidyCal, a separate path. Untouched here.

## Capability model

| | |
|---|---|
| States | submitted (review) -> decided: approved (published by the type's action) or rejected (stays private) |
| Roles | sender (by the type's `who`), committee (votes), visitor (reads what is published) |
| Entry points | one row each in [`entry-points.yaml`](../../capabilities/content/interest-to-publish/entry-points.yaml); event photos = `who: signed_in`, `publish: gallery`, `media: private`, `terms: true` |
| Flow | [`process.yaml`](../../capabilities/content/interest-to-publish/process.yaml) (ExecutableProcess; Windmill is a projection) |
| Journeys | `event-photo-upload`, `event-photo-review`, `event-gallery` (`design/community-ops/journeys/`) |

## Storage map

| What | Where | Owner (remit) |
|---|---|---|
| Submissions, votes, log | WordPress tables of the approvals engine | approvals engine (submissions context) |
| Photo originals, undecided or rejected | media port: private Google Drive folder "pending" (WPCG); local folder on the twin; S3 or R2 for a standalone shell later | media context |
| Approved originals | Drive folder "approved" (moved, not copied) | media context |
| Gallery copies | WordPress media, web size, one per approved photo | media context, published by the `gallery` action |
| Public read | the app's public index (event + published photos only) | wpcg-app index job |

## Stories (vertical slices; issues under #39)

| Story | Size | Depends on |
|---|---|---|
| #40 Design pack, twin scenarios, clickthrough (this PR) | S | - |
| #41 S0 Approvals engine on main; `who: signed_in`, `publish: gallery`, media port | M | his go to merge PR 6's engine |
| #42 S1 QR entry per event | S | #41 |
| #43 S2 Upload with terms, private store | M | #41, Drive spike #47 |
| #44 S3 Committee review with thumbnails | S | #43 |
| #45 S4 Gallery of approved photos | S | #44 |
| #46 S5 Received and decided mails | XS | #43 |
| #47 Spike: Drive from Hostinger PHP | S | his service account or shared folder |
| #48 Spike: free sign-in role on live (read only) | XS | his go |

## Pass bar and benchmark card

- Purely additive on the core: existing tools unchanged, event photos added by configuration. Recorded honestly:
  the domain gains rule R-S3 (an entry point may widen eligibility), and one existing scenario (AC-S4) checked an
  exact tool list, so it now checks "includes the member tools, excludes the admin tools" (the AC is unchanged).
- Mock-complete before build: all three journeys click through on the twin (and on the standalone page).
- Stories green first time; scored per story on: rework rounds, gaps the ACs missed, tokens and $, time to accepted.

## Found along the way (logged, not fixed here)

- The community-ops plugin's engine ignores guards it doesn't know, so a compiled contract with new guards would run
  without them. Fail-closed check needed before #41 deploys (#49).
- The twin did not decide a rejection at the threshold; fixed in the twin (engine AC-R2 already does).
- The workflow factory has no WordPress-ability step kind, so `process.yaml` can't be built to Windmill (factory request).
- The app kit has no photo picker; the clickthrough composes it from tile + gallery (harvest candidate).

## Later

Offer a class is the `class` entry point, designed in #51 for the email channel (below). Video, anonymous upload and consent logic are out of the MVP.

## Second channel: offers by email (#51)

Requested by Gaurav, 24 Dec 2026. PRD increment: F-108 and F-109 in [`L1.md`](L1.md).

| Story | Size | Depends on |
|---|---|---|
| #51 Design pack, rules on the twin, clickthrough (this PR) | S | #40 |
| #52 S6 Engine: hold an offer until its open details are settled | M | #41 |
| #53 S7 Connector door: intake, decision outbox, attach-booking | M | #49, #52 |
| #54 S8 n8n flows mail-in and class-booking, replacing FRA-26 | S | #53, his yes |
| #55 Spike: the reader on the production model, cost per mail | XS | a WPCG model key and cap |

Found along the way: a vote cast in the app's own approvals screen (PR 6 `api.php`) calls the engine directly, so it never
reaches the community-ops outbox; the decision has to be raised inside the engine (#53). The engine also lets a committee
member submit a member type only when they hold a paid plan, while R-S1 says "member or committee" (#52).
