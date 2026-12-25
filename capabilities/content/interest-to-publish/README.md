# Interest to publish (one capability, entry points by configuration)

Epic #39. Someone offers WPCG something; the committee votes; approved items are published by their type's action and
rejected ones stay private. The engine is the WPCG approvals engine (draft PR 6, landing on main in #41); the
community-ops contract wraps it for every surface (app, assistant, MCP).

| File | What it is |
|---|---|
| `entry-points.yaml` | One row per type: who may send it, what approval does, where its media goes, whether a terms box is needed |
| `process.yaml` | The process as an ExecutableProcess (validated against FRACTEDGE-platform `model/process.py`); Windmill is a projection |
| `fixtures/` | Approved and rejected event-photo runs, for the twin and later the engine |
| `tests/verify_entry_points.py` | AC-I1: every contract type is an entry point, every entry point delegates to the one engine |

**Event photos (Memogram MVP)** is the first entry point added this way: `who: signed_in`, `publish: gallery`,
`media: private`, `terms: true`. What the engine needs (story #41): one more `who` value (`signed_in`) in its eligibility
check, the `gallery` publish action, and a media port (local / Google Drive / S3 or R2) behind it.

## Channels: an offer by email (#51)

A **type** is what is offered (a class, a guest post). A **channel** is the door it comes through (app, assistant, email).
The email channel was tried on the shape of a real class offer: two possible dates, a venue only WPCG can confirm, two
sessions in one morning, registration by text, a flyer still marked draft.

| What an email brings that the form never did | Design element | Where it lives |
|---|---|---|
| The sender has no account | The committee member who forwards it is the submitter; the organiser is `offered_by`, private | R-S4, `channels.email.who: sponsored` |
| A choice of dates | An answer may hold `options`; open until the committee picks one | `needs`, tool `settle` |
| A venue that is WPCG's own to confirm | An answer may be `confirmed: false`; the open detail says who can settle it | `needs_catalogue` owner |
| Two sessions, one offer | `sessions` is a list; start and end come from it; one submission, one vote, one event page | reading contract, `rules/offers.mjs` |
| Registration outside TidyCal | `registration.mode`; only `tidycal` asks a connector for a booking | `waits_for` |
| A draft flyer | Shown as open, doesn't hold the vote, never published | `needs_catalogue.flyer.blocks: false` |
| Questions back to WPCG | Listed on the offer; the reply to the organiser stays a person's | `questions` |
| A second mail on the same thing | One conversation is one submission | R-S6 |

**Configuration or core?** It took a change to the core, once: a `needs_details` status before the vote, typed answers, a
machine door, and a decision that is told to the outside and can wait for an answer. With those in, a new type by email is
a `needs` row (AC-O6 shows it with a guest post) and a new outside app is a connector entry.

| File | What it is |
|---|---|
| `rules/offers.mjs` | The rules, one copy: the twin runs it, the clickthrough inlines it, the engine stories port it (#52, #53) |
| `contracts/` | The four typed messages: mail in, reading, decision out, booking back |
| `integrations/n8n/connectors.yaml` | What n8n carries, what it may never do, and what it replaces |
| `reader/` | The instruction for the mail reader and its eval result; the eval set is `design/community-ops/mock/mail` |

Open, logged elsewhere: the hub's bookings are not readable anywhere, so a person confirms the hub; a class for children has
no check for the venue's safeguarding rules yet. Neither is guessed at here.

Factory requests (not done here, per the lane rules): the workflow factory has no step kind for a WordPress ability, so
`process.yaml` can't be built to Windmill yet; the app kit has no photo picker component (the mock composes one from kit
parts and marks it as a harvest candidate).
