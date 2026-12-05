# FE-163 on WPCG staging: typed in-chat components (agent-widget D5), trial with a live model (5 Dec 2026)

Handoffs followed: `wpsc-openui-widget-handoff.md` (this package), `agentic-chatbot-capability.md` (D1, D4–D8),
`wpsc-assistant-replan-handoff.md` (§4a, §7). Target: WPCG staging (darkorchid) only. **WPSC staging and live, and
live WPCG, were not touched.**

## Decisions (Gaurav, 5 Dec)

- Browser key: the visitor's (Gaurav's) Anthropic key is entered in the widget's AI-setup panel and stays in that browser.
- No test events: cards render past events.
- Lead form: one email per submission to the test inbox set in option `fx_agentic_wpcg_lead_to` (not in this public repo).
- Shop components (`product_card`, `cart_summary`, checkout): built in the shared layer, tested when the WPSC
  instance is built (WPCG has no WooCommerce).

## What was built

| Part | Where |
|---|---|
| Reusable component layer: closed set (`event_card`, `fixture_list`, `product_card`, `cart_summary`, `lead_form`, `booking_form`), schema, validation, DOM renderers (textContent only), fallback rules, the forced `reply` tool, one OpenAI-compatible generate call | `shared/agent-widget/` (site-agnostic; 12 tests; see its README) |
| WPCG instance: one grounded call for keyed visitors in `experimental` mode; event cards and a volunteer/enquiry form; cards by rule with no key; model failure falls back to the website answer | `plugin/fx-agentic-wpcg/assistant/site.js`; the build copies the shared layer into `assistant/components/` and fails on drift |
| Lead endpoint `POST /wp-json/fx-agentic-wpcg/v1/lead`: consent required, honeypot, limits, 5/hour per IP and 50/day, one email, nothing stored | `includes/class-fx-agentic-wpcg-leads.php` |
| Mode flag (D4), option `fx_agentic_wpcg_mode`: `standard` (default, as before), `experimental`, `retrieval` | `includes/class-fx-agentic-wpcg-mount.php` |
| Card images: featured image on event and listing records | `includes/class-fx-agentic-wpcg-index.php` |
| Fixed along the way: times like 08:00 shown as no time (`site-answer.js`); theme padding stretching the header buttons | — |

Model: `claude-haiku-5-5` (small/fast default for Anthropic, D1). When a key is saved, the runtime's preset model
(`claude-sonnet-4-6`) counts as no choice; a model the visitor types still wins.

## Changes on staging and how to undo them

| Change | Undo |
|---|---|
| `fx-agentic-wpcg` 0.2.0 → 0.2.3 (the same day) | Reinstall `~/backups/fx-agentic-wpcg-0.1.5.zip` with `wp plugin install --force` |
| Options `fx_agentic_wpcg_mode` = `experimental`, `fx_agentic_wpcg_lead_to` = the test inbox | `wp option delete fx_agentic_wpcg_mode fx_agentic_wpcg_lead_to` |
| Index rebuilt (adds `image`) | Rebuilt again by 0.1.5's nightly run |
| Database backup before the change | `~/backups/wpcg-fx-agentic-20261205T103425Z/db.sql.gz` (2.8 MB, "Dump completed") |

## Acceptance: real headless Chromium, live model, key typed into the widget panel

Runner: `acceptance/acceptance.cjs` (key read from the VPS key file, never printed). Results: `20261205-fe163-components/results.json`.

| # | Check (handoff §7) | 0.2.3 |
|---|---|---|
| 1 | Content question → grounded answer with source link ("How do I become a member … cost?" → $20 / $99, membership page) | PASS |
| 2 | "What community events have been on recently?" → `event_card`s from the index (4 cards, "Past event" badge, image, date and time) | PASS |
| 3 | "I'd like to volunteer …" → `lead_form`; no consent → "Please tick the box…"; with consent → sent, success shown | PASS (the send was run once, on 0.2.1, to the test inbox) |
| 4 | Shop on WPSC staging | Not run here (decision above) |
| 5 | Fallback, no key: event question → website answer + event cards by rule; "I want to volunteer" → `lead_form` by rule | PASS |
| 6 | Hostile reply (unknown type with `<script>`, missing record, bad enum, junk, `<img onerror>` in text, foreign source) → text and allowed link only, nothing rendered or run | PASS |
| — | Out of scope ("capital of France?") → friendly redirect, no answer, no components | PASS |
| — | Directory ("recommend a local painter") → Orange Painting Pty Ltd with its listing | PASS |
| — | Model HTTP 500 → website answer with "The AI model didn't respond…" | PASS |
| — | No page errors from the assistant | PASS. The only console errors come from the pinned runtime's setup panel: a CORS-blocked `/v1/models` list and a probe of `<provider>/agent-manifest.json` after a key is saved (`engine.js:44`) |
| — | Model is the small default | PASS (`claude-haiku-5-5`) |

Cost per question (0.2.3): 3,200–6,500 prompt and 150–410 completion tokens. Listings and venues go into the
context only when the question is about businesses or places; before that trim it was 7,000–8,700.

Screenshots: `20261205-fe163-components/` (fallback, content answer, event cards, safety and failure). The lead-form
screenshot is kept off this public repo because it shows the inbox.

## Reconciled

- **The existing WPCG instance was extended, not rebuilt.** Same plugin, index, launcher and no-key answer engine. The
  runtime is untouched and still pinned (`ffae6f2`). Keyed visitors in `standard` mode still get the runtime path.
- **`FRACTEDGE-WIDGET.md` D-W2 "text-first, A2UI-ready":** the components use the handoff's closed set, not A2UI.
  Each maps 1:1 to an A2UI component when a backend emits A2UI. D-W3 (vanilla JS + tokens) and D-W4 (RAG-first, one
  hop) hold: one forced `reply` call, no tool loop.
- **Key storage (handoff §6):** the browser path was chosen, so the site holds no key. The VPS key file
  (`~/.config/fx-agentic/anthropic.key`, mode 600) is used only by the acceptance runner.
- **Lane rules:** the reusable layer lives in `wpcg-delivery/shared/agent-widget/` until the factory adopts it into
  `experience.agent-widget` (factory request in Linear). WPSC's copy, and the same 08:00 time bug in its answer engine,
  are for a WPSC session.

## Not done yet

- Shop components on WPSC staging (`product_card`, `cart_summary`, WooCommerce checkout redirect in test mode).
- Server-side endpoint with capped live mode, budget, rate limit and response cache (FE-149). This trial is the
  browser-key experimental mode only.
- Saving a key in the runtime's panel reloads it and closes the chat panel; the visitor reopens it. This is runtime
  behaviour, left as is.
- Confirm the test email arrived in the inbox (the site reported the send as successful).
