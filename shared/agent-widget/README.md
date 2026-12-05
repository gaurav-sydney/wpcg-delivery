# Agent widget: typed in-chat components (`experience.agent-widget`, D5)

Site-agnostic layer of the FRACTEDGE agent widget. First instance: the WPCG Assistant (`fx-agentic-wpcg` 0.2.0,
`capabilities/agentic-web/community-assistant`), which copies these files into its plugin at build time and
fails the build if they drift. Destined for the factory's `experience.agent-widget` capability; until the factory
adopts it, this folder is the source (factory request in Linear).

| File | What it does |
|---|---|
| `components.js` | The closed component set, validation, the `reply` tool schema, DOM renderers (textContent only), fallback rules |
| `generate.js` | One grounded, OpenAI-compatible chat completion with a forced `reply` call: answer text, sources and components in the same call |
| `components.css` | Card and form styles, themed through `--aw-*` variables |
| `tests/` | `node --test tests/*.test.mjs` |

## The protocol

The model calls `reply` once:

```json
{ "text": "plain sentences, no URLs or markup",
  "sources": ["https://site/page-it-used/"],
  "components": [ { "type": "event_card", "id": "2130" },
                  { "type": "lead_form", "purpose": "volunteer", "prefill_message": "I'd like to help at markets" } ] }
```

| Type | Model sends | Widget shows | Action |
|---|---|---|---|
| `event_card` | `id` of an `events` record | name, date, venue, cost, summary, image, past/upcoming badge | link to the event page |
| `fixture_list` | `ids` of `fixtures` records, `title` | dated list | links |
| `product_card` | `id` of a `products` record | image, name, price, availability | add to cart (site action) |
| `cart_summary` | nothing | items and total from the site's live cart | **redirect to the store checkout**; never card entry in chat |
| `listing_card` | `id` of a `listings` record | image or initial, tags, area, summary | View listing; the business's own website (from the record, new tab) |
| `plan_options` | optional `recommended` plan id | the site's `plans` records: price, period, who it suits, benefits | **Join now** to the site's own checkout |
| `subscribe_form` | nothing | first name, email, consent | the site's subscribe action |
| `intake_form` | `form` (a site form id), `preselect`, `prefill_message` | the site's own form, Google-Forms style (short, paragraph, email, phone, url, number, date, time, choice, checkboxes, dropdown) | submit to the site, which checks the answers against the same definition |
| `lead_form` | `purpose`, optional `title`, `intro`, `prefill_message` | name, email, phone, message, consent | submit through the site's endpoint after consent |
| `booking_form` | as `lead_form`, booking purposes | adds preferred date and time | as `lead_form` |

Sites define their forms (`ctx.forms`: title, use, intro, sections of questions, consent, thanks). The model only
picks a form id and boxes to pre-tick. Clear intents can also be guaranteed by site rules (`ctx.rules`), in model and
fallback modes alike.

Rules that make it safe:
- **Closed set.** Unknown, disabled or malformed specs are dropped; the text and source links still show.
- **References, not data.** Record components carry only an id. Names, dates and prices come from the site's own
  index, so the model cannot invent them.
- **No markup.** Renderers use `textContent`; links and images must be on the site's own host. A test fails the build
  if `components.js` ever uses `innerHTML`.
- **Sources are checked.** Only URLs the model was given survive.
- **Consent.** Forms submit only with the consent box ticked; the server checks it again.
- **One call.** Retrieval is local and free. There is one generate call per question, with capped `max_tokens` and no
  tool loop.

## Modes (D4)

| Mode | With a visitor key | Without |
|---|---|---|
| `standard` | the runtime's text answers (unchanged) | website answers |
| `experimental` | one grounded call with components (this layer) | website answers + cards by rule |
| `retrieval` | never calls a model | website answers + cards by rule |

## Reconciled with the WPSC widget spec (`FRACTEDGE-WIDGET.md`)

- **D-W2 "text-first, A2UI-ready":** this is the component catalogue D-W2 anticipated. The format is the handoff's own
  closed set, not A2UI. Each spec maps 1:1 to an A2UI component with a data-model binding when a backend emits A2UI.
- **D-W3 vanilla JS + tokens:** no framework; theme through `--aw-*`.
- **D-W4 RAG-first, one hop:** retrieval happens before the call and the reply is a single forced function call, so
  there is no extra hop for components.
