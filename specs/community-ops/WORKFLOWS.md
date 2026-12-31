# WPCG's core workflows, their states and their actions (F-126)

**Requested by:** Gaurav (owner), 31 Dec 2026. **Kind:** canonical structure. **State:** draft, a design on paper. Nothing on staging or live changes with it.

> "core workflows first and state design" · "core workflows are more for per project" · "use that generator on the same pages where you are defining those workflows and journey map in the PRD"

**Generated.** Change [`workflows.yaml`](../../design/community-ops/workflows/workflows.yaml), then follow the [README](../../design/community-ops/workflows/README.md). The pictures come from the XState machines beside it, drawn by Mermaid. A machine can also be clicked through in [Stately Sketch](https://sketch.stately.ai); tried with Wrap up the month, its labels taken out.

These are WPCG's own workflows. They are not shared with another project and they are no workflow engine: each stays where it runs today.

| Workflow | Starts when | Ends when | Journeys | States | Today |
|---|---|---|---|---|---|
| [Interest to publish](#interest-to-publish) | someone offers WPCG something | it is on the site, or they have an answer | 12 | 11 | The approvals engine runs it on staging. On live, the engine isn't released yet |
| [Join and renew](#join-and-renew) | someone picks a yearly plan | they renew, or it lapses | 6 | 6 | ProfilePress with Stripe sells the two plans on live. The premium page is in draft PR 12 |
| [Take a place](#take-a-place) | someone wants to come, sell or help | they came | 2 | 7 | TidyCal takes class bookings on live. Stalls and volunteer jobs are drawn on made-up data |
| [Run an event](#run-an-event) | someone on the committee has an idea | it happened, and people can see how it went | 1 | 7 | Drawn on made-up data. Only the event's page and its alerts run |
| [Wrap up the month](#wrap-up-the-month) | the 1st comes round | a person checked it, and it is out or closed | 3 | 4 | Drawn on made-up data. The newsletter's schedule is there, switched off |

Yellow waits for a person, pale blue is under way, navy is done, white is off the usual way.

```mermaid
flowchart TB
  publish["Interest to publish"]
  join["Join and renew"]
  place["Take a place"]
  run["Run an event"]
  month["Wrap up the month"]
  join -->|paid up| publish
  publish -->|a sponsor's yes| join
  publish -->|class or helper| place
  publish -->|a proposal's yes| run
  run -->|stalls| place
  run -->|photos| publish
  publish -->|the month's news| month
  join -->|fees| month
  classDef w fill:#2e3975,color:#ffffff,stroke:#2e3975
  classDef main fill:#ede1a0,color:#3b3208,stroke:#b39b2f
  class join,place,run,month w
  class publish main
```

## Actions, endpoints and tools

One action is one move below. The app, the website and an assistant all reach the same engine function, so they get the same rules: the app through its endpoint, an assistant through the MCP tool of that action (`/wp-json/wpcg/mcp`). People and assistants do 50 things. **10** have a tool on main, **5** are specified or in a draft, **30** have none, and **5** should have none, such as paying by card.

**10 have an endpoint on main and no tool**, so the committee can do them in the app and not through an assistant: drop it, bring it back, vote again, too few could finish it, put it on the site, set the hours in TidyCal, check again, correct a class's name or places, change what was agreed, ask for a photo to come down, take it off the site, put it back.

"On main" says the code is there. It is not a claim that it is on live. `wpcg/submit` takes four of the eight kinds: article, listing, deal and event. `wpcg/vote` takes a committee member's own vote.

## Interest to publish

Starts when someone offers WPCG something. Ends when it is on the site, or they have an answer. Decided by the committee, by its voting rule.

**Kinds:** class, event, article, business listing, deal, event photos, volunteer, committee proposal, change to a listing (drawn only), social post (drawn only), sponsor's offer (drawn only).

**From offer to answer**

```mermaid
stateDiagram-v2
  direction TB
  state "Details to settle" as details_
  state "Committee votes" as vote_
  state "Agreed, nothing to publish" as agreed_
  state "Not accepted" as not_accepted_
  state "Dropped" as dropped_
  [*] --> vote_: in the app, assistant (new)
  [*] --> details_: web form, mail
  details_ --> vote_: all settled
  details_ --> dropped_: drop
  vote_ --> agreed_: yes, no page
  vote_ --> not_accepted_: no
  classDef ask fill:#ede1a0,color:#3b3208,stroke:#b39b2f
  classDef done fill:#2e3975,color:#ffffff,stroke:#2e3975
  classDef away fill:#ffffff,color:#4d5a70,stroke:#a9b4c6
  classDef wait fill:#e4edf7,color:#11223d,stroke:#8fb2d6
  class details_ ask
  class vote_ ask
  class agreed_ done
  class not_accepted_ away
  class dropped_ away
```

**After a yes**

```mermaid
stateDiagram-v2
  direction TB
  state "Committee votes" as vote_
  state "Kept as a draft" as draft_
  state "Waits for its booking page" as booking_
  state "Waits for its day" as its_day_
  state "On the site" as on_site_
  vote_ --> draft_: drafts only
  vote_ --> booking_: a class
  vote_ --> its_day_: a later day
  vote_ --> on_site_: yes
  draft_ --> on_site_: put it up
  booking_ --> on_site_: ready
  its_day_ --> on_site_: its day
  classDef ask fill:#ede1a0,color:#3b3208,stroke:#b39b2f
  classDef done fill:#2e3975,color:#ffffff,stroke:#2e3975
  classDef away fill:#ffffff,color:#4d5a70,stroke:#a9b4c6
  classDef wait fill:#e4edf7,color:#11223d,stroke:#8fb2d6
  class vote_ ask
  class draft_ wait
  class booking_ wait
  class its_day_ wait
  class on_site_ done
```

**Once it is up**

```mermaid
stateDiagram-v2
  direction TB
  state "Details to settle" as details_
  state "On the site" as on_site_
  state "Over" as over_
  state "Off the site" as off_site_
  [*] --> on_site_: our own post
  on_site_ --> details_: change it
  on_site_ --> off_site_: take it off
  on_site_ --> over_: its last day
  off_site_ --> on_site_: put it back
  classDef ask fill:#ede1a0,color:#3b3208,stroke:#b39b2f
  classDef done fill:#2e3975,color:#ffffff,stroke:#2e3975
  classDef away fill:#ffffff,color:#4d5a70,stroke:#a9b4c6
  classDef wait fill:#e4edf7,color:#11223d,stroke:#8fb2d6
  class details_ ask
  class on_site_ done
  class over_ done
  class off_site_ away
```

| State | In the engine today | Standing |
|---|---|---|
| Details to settle | `items.needs_details` | runs |
| Committee votes | `items.review`, `photos.private` | runs |
| Kept as a draft | `items.approved`, `booking.held`, when held = 1 | runs |
| Waits for its booking page | `items.approved`, `booking.waiting`, when a class with no open booking page | runs |
| Waits for its day | `items.approved`, when its page is scheduled | runs |
| On the site | `items.approved`, `booking.attached`, `photos.published`, when its page is public | runs |
| Agreed, nothing to publish | `items.approved`, when a volunteer or a proposal, which have no page | runs |
| Over | `items.approved`, when its last day has passed | runs |
| Not accepted | `items.rejected`, `photos.rejected` | runs |
| Dropped | `items.dropped` | runs |
| Off the site | `items.taken_down`, `booking.withdrawn`, `photos.removed` | runs |

| Action | Who | Goes to | Endpoint | MCP tool |
|---|---|---|---|---|
| Send it from the app | The person | Committee votes | `/app/api/approvals/submit` | `wpcg/submit` |
| Send event photos | The person | Committee votes | `/app/api/photos/submit` | `wpcg/submit-photos` |
| Fill in the website form | The person | Details to settle | `/wp-json/wpcg-offers/v1/form` | none, on purpose |
| A mail comes in | By itself | Details to settle | `/wp-json/wpcg-offers/v1/intake` | `wpcg/intake` |
| The assistant sends it, with your yes (new) | Assistant | Committee votes | none yet | planned, #125, #126 |
| Post our own news | Committee, admin | On the site | `/wp-json/wpcg/mcp` | `wpcg/save-post` `wpcg/save-event` `wpcg/save-deal` |
| Their reply fills a gap | By itself | Stays | `/wp-json/wpcg-offers/v1/intake` | `wpcg/intake` |
| Settle a detail | Committee | Stays | `/app/api/approvals/settle` | `wpcg/settle` |
| Nothing left open | By itself | Committee votes | inside the engine |  |
| Drop it | Committee | Dropped | `/app/api/approvals/move` | missing |
| Bring it back | Committee | Details to settle | `/app/api/approvals/move` | missing |
| They take their offer back (new) | The person | Dropped | none yet | missing |
| Vote | Committee | Stays | `/app/api/approvals/vote` | `wpcg/vote` |
| Vote again, too few could finish it | Committee | Stays | `/app/api/approvals/move` | missing |
| Enough say yes | By itself | Kept as a draft, or Waits for its booking page, or Waits for its day, or On the site, or Agreed, nothing to publish | inside the engine |  |
| Enough say no | By itself | Not accepted | inside the engine |  |
| One reminder after 48 hours | By itself | Stays, a message goes out | inside the engine |  |
| Put it on the site | Committee | Waits for its booking page, or Waits for its day, or On the site | `/app/api/approvals/move` | missing |
| Set the hours in TidyCal, check again | Committee | Stays | `/app/api/approvals/rebook` | missing |
| Its booking page is ready | By itself | On the site | inside the engine | `wpcg/attach-booking` |
| Its day comes | By itself | On the site | WordPress |  |
| Correct a class's name or places | Committee | Stays | `/app/api/approvals/amend` | missing |
| Correct a listing, deal, event or article | Committee, admin | Stays | `/wp-json/wpcg/mcp` | `wpcg/save-listing` `wpcg/save-deal` `wpcg/save-event` `wpcg/save-post` |
| Change what was agreed | Committee | Details to settle | `/app/api/approvals/move` | missing |
| Its day was changed on the website | By itself | Details to settle | inside the engine |  |
| Ask for a photo to come down | The person | Stays, a message goes out | `/app/api/photos/report` | missing |
| Take it off the site | Committee | Off the site | `/app/api/approvals/move` `/app/api/photos/remove` | missing |
| Put it back | Committee | Kept as a draft, or Waits for its booking page, or On the site | `/app/api/approvals/move` `/app/api/photos/restore` | missing |
| End a deal | Committee, admin | Over | `/wp-json/wpcg/mcp` | `wpcg/end-deal` |
| Its last day passes | By itself | Over | inside the engine |  |

**To look, not to change:** what waits for the committee (`/app/api/approvals/pending`, `wpcg/list-pending`); one offer with what is open (`/app/api/approvals/offer`, `wpcg/get-submission`); what I sent (`/app/api/approvals/mine`, `wpcg/my-submissions`); what can be offered and what each needs (planned, #125).

## Join and renew

Starts when someone picks a yearly plan. Ends when they renew, or it lapses. Decided by whoever pays.

**Kinds:** member's year, local business's year, premium page (drawn only), sponsor's package (drawn only).

```mermaid
stateDiagram-v2
  direction TB
  state "To pay" as to_pay_
  state "Payment failed" as failed_
  state "Paid up" as active_
  state "Ends soon" as ending_
  state "Lapsed" as lapsed_
  state "Stopped" as stopped_
  [*] --> to_pay_: pick a plan, an invoice
  to_pay_ --> active_: pay
  to_pay_ --> failed_: card fails
  failed_ --> active_: pay
  active_ --> ending_: a month to go
  active_ --> stopped_: stop
  ending_ --> active_: renew
  ending_ --> lapsed_: time's up
  lapsed_ --> to_pay_: pay again
  classDef ask fill:#ede1a0,color:#3b3208,stroke:#b39b2f
  classDef done fill:#2e3975,color:#ffffff,stroke:#2e3975
  classDef away fill:#ffffff,color:#4d5a70,stroke:#a9b4c6
  classDef wait fill:#e4edf7,color:#11223d,stroke:#8fb2d6
  class to_pay_ ask
  class failed_ away
  class active_ done
  class ending_ ask
  class lapsed_ away
  class stopped_ away
```

| State | In the engine today | Standing |
|---|---|---|
| To pay | `plan.pending`, `tier.premium_pending` | runs |
| Payment failed | specs/membership-and-portal/L1.md AC-M2 (draft PR 1) | runs |
| Paid up | `plan.active`, `tier.premium_active` | runs |
| Ends soon | `tier.premium_ending` | drawn |
| Lapsed | `plan.expired`, `tier.expired` | runs |
| Stopped | `plan.cancelled` | runs |

| Action | Who | Goes to | Endpoint | MCP tool |
|---|---|---|---|---|
| Choose a plan | The person | To pay | ProfilePress | none, on purpose |
| Ask for the premium page | The person | To pay | `/wp-json/wpcg/v1/listings/<id>/tier/premium/request` (draft PR 12) | `wpcg-listings/premium-request` in draft PR 12 |
| Send an invoice | Committee, admin | To pay | none yet | missing |
| Pay by card | The person | Paid up | ProfilePress | none, on purpose |
| The card fails | By itself | Payment failed | ProfilePress |  |
| The treasurer sees it's paid | Committee | Paid up | `/wp-json/wpcg/v1/listings/<id>/tier/premium/payment` (draft PR 12) | `wpcg-listings/premium-record-payment` in draft PR 12 |
| A month before its end (new) | By itself | Ends soon | none yet |  |
| Remind them (new) | By itself | Stays, a message goes out | none yet |  |
| Renews, by itself or by paying | The person | Paid up | ProfilePress | none, on purpose |
| Pay again after a gap | The person | To pay | ProfilePress | none, on purpose |
| The year runs out | By itself | Lapsed | ProfilePress |  |
| Stop it | The person | Stopped | `/wp-json/wpcg/v1/listings/<id>/tier/premium/cancel` (draft PR 12) | `wpcg-listings/premium-cancel` in draft PR 12 |

**To look, not to change:** a listing's plan (`wpcg/tier-get`); who is paid up (nothing yet).

## Take a place

Starts when someone wants to come, sell or help. Ends when they came. Decided by the day itself.

**Kinds:** place in a class, stall at an event (drawn only), volunteer's job (drawn only).

**A stall or a job**

```mermaid
stateDiagram-v2
  direction TB
  state "Asked" as asked_
  state "No spot yet" as waiting_
  state "Fee and papers to come" as to_finish_
  state "Place is theirs" as confirmed_
  state "Turned down" as turned_down_
  [*] --> asked_: stall or help
  asked_ --> to_finish_: a stall
  asked_ --> confirmed_: a job
  asked_ --> waiting_: nothing free
  asked_ --> turned_down_: no
  waiting_ --> to_finish_: a stall
  to_finish_ --> confirmed_: all in
  classDef ask fill:#ede1a0,color:#3b3208,stroke:#b39b2f
  classDef done fill:#2e3975,color:#ffffff,stroke:#2e3975
  classDef away fill:#ffffff,color:#4d5a70,stroke:#a9b4c6
  classDef wait fill:#e4edf7,color:#11223d,stroke:#8fb2d6
  class asked_ ask
  class waiting_ wait
  class to_finish_ ask
  class confirmed_ ask
  class turned_down_ away
```

**Once it is theirs**

```mermaid
stateDiagram-v2
  direction TB
  state "Place is theirs" as confirmed_
  state "They came" as came_
  state "Not coming" as not_coming_
  [*] --> confirmed_: book a class
  confirmed_ --> not_coming_: pull out
  confirmed_ --> came_: the day
  classDef ask fill:#ede1a0,color:#3b3208,stroke:#b39b2f
  classDef done fill:#2e3975,color:#ffffff,stroke:#2e3975
  classDef away fill:#ffffff,color:#4d5a70,stroke:#a9b4c6
  classDef wait fill:#e4edf7,color:#11223d,stroke:#8fb2d6
  class confirmed_ ask
  class came_ done
  class not_coming_ away
```

| State | In the engine today | Standing |
|---|---|---|
| Asked | vendor-participation/design/lifecycle.yaml eoi_received | drawn |
| No spot yet | volunteer.flow WAITING_FOR_OPPORTUNITY | drawn |
| Fee and papers to come | vendor-participation/design/kernel.py | drawn |
| Place is theirs | `tidycal.booked` | runs |
| They came | vendor-participation/design/lifecycle.yaml event_closed | drawn |
| Not coming | `tidycal.cancelled` | runs |
| Turned down | vendor-participation/design/kernel.py declined | drawn |

| Action | Who | Goes to | Endpoint | MCP tool |
|---|---|---|---|---|
| Book a class | The person | Place is theirs | TidyCal | missing |
| Ask for a stall, or to help | The person | Asked | none yet | missing |
| Offer a spot and its fee | Committee | Fee and papers to come | none yet | missing |
| Give them a job | Committee | Place is theirs | none yet | missing |
| Nothing free yet | Committee | No spot yet | none yet | missing |
| Turn it down | Committee | Turned down | none yet | missing |
| Pay, or send papers and a logo | The person | Stays | none yet | missing |
| Ask for what is missing | By itself | Stays, a message goes out | none yet |  |
| All in and checked | Committee | Place is theirs | none yet | missing |
| Send arrival details, or that it moved | By itself | Stays, a message goes out | none yet |  |
| Pull out | The person | Not coming | TidyCal | missing |
| It is called off (new) | By itself | Not coming | none yet |  |
| The day passes | By itself | They came | none yet |  |

**To look, not to change:** how many have booked (`/app/api/approvals/booked`).

## Run an event

Starts when someone on the committee has an idea. Ends when it happened, and people can see how it went. Decided by the committee.

**Kinds:** WPCG's own event (drawn only).

```mermaid
stateDiagram-v2
  direction TB
  state "Idea" as idea_
  state "Getting ready" as preparing_
  state "Something is missing" as gap_
  state "Open to join" as open_
  state "It happened" as held_
  state "Photos and recap up" as wrapped_
  state "Called off" as off_
  [*] --> idea_: propose it
  idea_ --> preparing_: committee agrees
  preparing_ --> gap_: not there yet
  preparing_ --> open_: page up
  gap_ --> preparing_: sorted
  open_ --> held_: the day
  open_ --> off_: call it off
  held_ --> wrapped_: recap
  classDef ask fill:#ede1a0,color:#3b3208,stroke:#b39b2f
  classDef done fill:#2e3975,color:#ffffff,stroke:#2e3975
  classDef away fill:#ffffff,color:#4d5a70,stroke:#a9b4c6
  classDef wait fill:#e4edf7,color:#11223d,stroke:#8fb2d6
  classDef fresh stroke:#b8322a,stroke-dasharray:5 4,stroke-width:2px
  class idea_ wait
  class preparing_ wait
  class gap_ ask
  class open_ ask
  class held_ done
  class wrapped_ done
  class off_ away
  class off_ fresh
```

| State | In the engine today | Standing |
|---|---|---|
| Idea | community_event.flow PLANNING | drawn |
| Getting ready | community_event.flow prepare_event | drawn |
| Something is missing | community_event.flow READINESS_GAP | drawn |
| Open to join | community_event.flow REGISTRATION_OPEN | drawn |
| It happened | community_event.flow close_event | drawn |
| Photos and recap up | community_event.flow COMPLETED | drawn |
| Called off |  | new |

| Action | Who | Goes to | Endpoint | MCP tool |
|---|---|---|---|---|
| Propose it | Committee | Idea | none yet | missing |
| The committee agrees | By itself | Getting ready | none yet |  |
| Tick off venue, partners or page | Committee | Stays | none yet | missing |
| Something isn't there in time | By itself | Something is missing | none yet |  |
| Sorted | Committee | Getting ready | none yet | missing |
| Put its page up | Committee | Open to join | `/wp-json/wpcg/mcp` | `wpcg/save-event` |
| Change its day or place | Committee | Stays | `/wp-json/wpcg/mcp` | `wpcg/save-event` |
| The day comes | By itself | It happened | none yet |  |
| Post the recap | Committee | Photos and recap up | `/wp-json/wpcg/mcp` | `wpcg/save-post` |
| Call it off (new) | Committee | Called off | none yet | missing |

**To look, not to change:** what is coming up (`wpcg/list-events`).

## Wrap up the month

Starts when the 1st comes round. Ends when a person checked it, and it is out or closed. Decided by the editor, the treasurer or the committee.

**Kinds:** newsletter issue (drawn only), month's books (drawn only), report of the group's work (drawn only).

```mermaid
stateDiagram-v2
  direction TB
  state "Gathering" as gathering_
  state "Something is missing" as gap_
  state "Ready to check" as to_check_
  state "Out, or closed" as out_
  [*] --> gathering_: the 1st
  gathering_ --> gap_: doesn't add up
  gathering_ --> to_check_: put together
  gap_ --> gathering_: explain it
  to_check_ --> gap_: not yet
  to_check_ --> out_: send or close
  classDef ask fill:#ede1a0,color:#3b3208,stroke:#b39b2f
  classDef done fill:#2e3975,color:#ffffff,stroke:#2e3975
  classDef away fill:#ffffff,color:#4d5a70,stroke:#a9b4c6
  classDef wait fill:#e4edf7,color:#11223d,stroke:#8fb2d6
  class gathering_ wait
  class gap_ ask
  class to_check_ ask
  class out_ done
```

| State | In the engine today | Standing |
|---|---|---|
| Gathering | monthly_reconciliation.flow EVIDENCE_COLLECTED | drawn |
| Something is missing | monthly_reconciliation.flow EXCEPTIONS_OPEN | drawn |
| Ready to check | monthly_reconciliation.flow CLOSE_READY | drawn |
| Out, or closed | newsletter issue.flow send | drawn |

| Action | Who | Goes to | Endpoint | MCP tool |
|---|---|---|---|---|
| The 1st comes | By itself | Gathering | none yet |  |
| Add a statement, a receipt or a story | Committee | Stays | none yet | missing |
| It doesn't add up yet | By itself | Something is missing | none yet |  |
| Fill it or explain it | Committee | Gathering | none yet | missing |
| Put it together | Assistant | Ready to check | none yet | planned, #68 for the newsletter, #24 for the books |
| Put a line right (new) | Committee | Stays | none yet | missing |
| Not right yet (new) | Committee | Something is missing | none yet | missing |
| Send it, or close the month | Committee | Out, or closed | none yet | missing |
| Say it is late (new) | By itself | Stays, a message goes out | none yet |  |

## Where each journey sits

| Journey | Who | Workflow | Its way through |
|---|---|---|---|
| Ask about the area | Resident | only a view |  |
| Send a form from the chat | Resident | Interest to publish | Details to settle → Committee votes |
| Read what's new | Resident | only a view |  |
| Get an alert on the phone | Resident | only a view |  |
| Post to Facebook and Instagram | Committee | Interest to publish | Details to settle → Committee votes → Kept as a draft |
| Get the newsletter | Resident | Wrap up the month | Gathering → Ready to check → Out, or closed |
| Read a past issue | Resident | only a view |  |
| Be welcomed as a new reader | Resident | only a setting |  |
| Find a local business | Resident | only a view |  |
| Get my business listed | Business | Interest to publish, Join and renew | Committee votes → On the site → To pay |
| Change my listing | Business | Interest to publish | Committee votes → On the site |
| Pay and renew my listing | Business | Join and renew | Ends soon → Paid up |
| Upgrade to a premium page | Business | Join and renew | To pay → Paid up |
| Join as a member | Resident | Join and renew | To pay → Paid up |
| Join as a local business | Business | Join and renew, Interest to publish | To pay → Paid up → Committee votes |
| Renew each year | Member | Join and renew | Paid up → Ends soon → Paid up |
| Find an event and go | Resident | only a view |  |
| Run an event | Committee | Run an event, Interest to publish | Idea → Getting ready → Open to join → It happened → Committee votes → Photos and recap up |
| Take a stall at an event | Vendor | Take a place | Asked → Fee and papers to come → Place is theirs → They came |
| Book a class | Resident | Take a place | Place is theirs → They came |
| Use a local deal | Resident | only a view |  |
| Offer a class | Organiser | Interest to publish | Details to settle → Committee votes → Waits for its booking page → On the site |
| Offer an event | Organiser | Interest to publish | Details to settle → Committee votes → On the site → Over |
| Send in an article | Resident | Interest to publish | Committee votes → Waits for its day |
| Submit a deal | Business | Interest to publish, Join and renew | Paid up → Committee votes → On the site → Over |
| Share event photos | Guest | Interest to publish | Committee votes → On the site |
| Decide on what came in | Committee | Interest to publish | Committee votes → On the site |
| Take something off the site | Committee | Interest to publish | On the site → Off the site |
| Offer to help | Resident | Interest to publish, Take a place | Committee votes → Agreed, nothing to publish → Asked → Place is theirs → They came |
| Become a sponsor | Sponsor | Join and renew, Interest to publish | Details to settle → Committee votes → Agreed, nothing to publish → To pay → Paid up → Ends soon → Paid up |
| Close the month's books | Treasurer | Wrap up the month | Gathering → Ready to check |
| Report the group's work | Committee | Wrap up the month | Gathering → Ready to check → Out, or closed |

## What didn't fit

| What | Proposal | Whose |
|---|---|---|
| A listing could be charged twice | The local business's year is the listing's year. It renews once, and the listing comes off if it lapses. The separate listing invoice and renewal, drawn in November and never run, would go | Gaurav, open |
| Our own news never meets the vote | Keep it that way. One committee member's yes is enough, on the site and on social media, and it gets the same undo. Who says yes becomes a setting for each kind. Today it is one setting for the whole site | Gaurav, open |
| A volunteer's yes only gives them a website role | The yes puts them on Take a place, so someone gives them a job. The committee has to list the jobs it needs done | Gaurav, open |
| The chat's two forms send a mail and nothing starts | They start an offer. A question stays a mail | follows from the map |
| A change to a listing would take its page off | It becomes a kind of offer of its own, and the page stays up until the yes | follows from the map |
| People who booked aren't told when a class moves | The tell move on Take a place does it | follows from the map |
| Someone can't take back their own offer | One new move, up to the vote | follows from the map |
| A sponsor needs a yes and then a yearly payment | The yes sits on Interest to publish, the year on Join and renew | follows from the map |
| Two things are built and on no journey list: a committee proposal and our own posts | Both join the list | follows from the map |

## Done when

| Id | Criterion |
|---|---|
| AC-WF1 | Every status the engine stores and every kind it takes has a place on the map, and the map names no other |
| AC-WF2 | Each journey sits on one workflow, or is only a view or a setting, and each of its steps has a way there |
| AC-WF3 | Each action names its endpoint and its MCP tool, or says that one is missing or stays with the person |
| AC-WF4 | The machines and this page come out the same when they are generated again |
| AC-WF5 | Gaurav settled the three choices marked open above |

AC-WF1 to WF3 are checked by `tools/workflows/check.py`, AC-WF4 by `tools/tests/test_workflows.py`.

## How this was checked

`tools/workflows/check.py` compares the map with the engine's stored statuses, its routes, the MCP contract, the flow files and the 32 journeys of the business view, then walks all 150 steps. 14 journeys take their steps from a file of this repo; the steps of the other 18 are written for this map. No site was opened and nothing was run on staging.

Read at: gaurav-sydney/wpcg-delivery main 4e2f71a; wpcg/listing-tiers (draft PR 12); FRACTEDGE-platform main d92e82a, capability-view/streams/wpcg.yaml.
