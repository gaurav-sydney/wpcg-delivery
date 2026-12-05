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

## Round 2 (0.3.0–0.3.3, 5 Dec): the site's own actions in the chat

Gaurav's feedback on 0.2.3: business listings were only links; joining, the newsletter and offering a class did not
show the site's real actions. I went through the staging homepage and then the **live homepage's public pages only**
(Gaurav allowed it; no SSH or database). There:
- *Offer a class* and *Submit a deal* open the Google Form "WPCG Expression of Interest to Contribute": name, email,
  a required tick-box list (Events, Guest post, Business deal, Class, Social media, Meeting minutes/agenda, Other) and
  a paragraph.
- *List your business* points to the Local Business membership.
- Joining goes through the ProfilePress checkout (`/checkout-3/?plan=1` and `?plan=2`).
- The newsletter is a SendFox form.

On staging, *Submit a deal*, *List your business* and every footer link are `#`, and the class form link is broken: the
staging copy rewrote it to a non-existent `forms.<staging host>` address.

| New component (shared layer) | What the visitor gets | Action |
|---|---|---|
| `listing_card` | Image (or the business's initial), "Local business" badge, tags, area, summary | **View listing** (site) and **Website ↗** (the business's own site, from its record, new tab) |
| `plan_options` | Plan cards: name and wording from the Membership page, price per year, who it suits, benefits, "Best fit" when the model can tell | **Join now** goes to the site's ProfilePress checkout for that plan. Payment never happens in chat |
| `subscribe_form` | First name, email, consent | Sends one email to the test inbox on staging. Option `fx_agentic_wpcg_subscribe_via=sendfox` posts to the site's SendFox form instead (`fx_agentic_wpcg_sendfox_form`); not switched on, so staging tests don't add to the real list |
| `intake_form` | The site's own forms, Google-Forms style: header bar, required `*`, tick boxes, radio, dropdown, paragraph, consent. `preselect` ticks the right box ("Class", "Business deal") | Checked again on the server against the same definition; one email to the group, nothing stored |

Site forms (`includes/class-fx-agentic-wpcg-forms.php`, sent to the widget in its config):
- **`contribute`** mirrors the live Google Form word for word. It is used for offer a class, submit a deal, events,
  guest posts and volunteering.
- **`list_your_business`** uses the directory workflow's listing fields, with categories taken from the directory. It
  also asks about the $99 Local Business membership.

Index: `plans` records (the plans the Membership page links to, from ProfilePress) and listing images.

Clear requests never depend on the model. When a question plainly asks to join, subscribe, offer a class, submit a
deal, list a business or volunteer, the site rule adds that card or form and ticks the right box, as well as whatever
the model chose. With no key, the same rules apply.

Fixed along the way:
- The CDN served an old cached copy of the WPSC logo to browsers; the logo URL now carries the plugin version.
- Navy-on-navy button text in answers.
- An invalid `font:` shorthand in the component CSS.
- A field stayed red after it was filled in.
- The welcome block now collapses once the chat starts.

### Results (real headless Chromium, live model, key typed into the widget panel)

| Check | 0.3.3 |
|---|---|
| No key: "how do I join" → plan cards; "subscribe to the newsletter" → sign-up form; "I want to offer a class" → contribute form with Class ticked; "restaurant nearby" → business cards | PASS (4/4) |
| "Recommend a restaurant or cafe" → 4 business cards with View listing and Website | PASS |
| "How do I join? I run a small local business" → 2 plans, Join now to `/checkout-3/?plan=1` and `?plan=2`, Local Business marked Best fit | PASS |
| "I'd like the newsletter" → sign-up form; no consent → blocked; with consent → confirmed (sent once, on 0.3.1) | PASS |
| "I teach yoga… offer a weekly class" → contribute form, Class ticked; required questions enforced; sent → "The WPCG committee reviews…" (sent once, on 0.3.1) | PASS |
| "I have a 10% discount deal… to submit" → contribute form, Business deal ticked | PASS |
| "How can I list my business?" → plan cards + list-your-business form (7 directory categories) | PASS |
| Suite 1 regression (events, content, out of scope, directory, hostile spec, model failure, consent) | PASS (13/13) |
| No page errors from the assistant; model `claude-haiku-5-5` | PASS |

Emails sent to the test inbox in this round: one newsletter sign-up and one offer-a-class expression of interest.
Runner: `acceptance/acceptance-v2.cjs`. Screenshots: `20261205-fe163-components/v2-*.png`.

### Still not built
- Homepage action cards and footer links on staging are still `#`; they could open the assistant's form. That is a
  site content change, left for Gaurav to decide.
- Submissions are emailed; they don't yet go into the committee's Google Form responses or the offer-a-class workflow
  (Deftform → Sheets → approval → TidyCal). Wiring them in writes to live systems, so it needs a go-ahead.
- Partner offers ("Local Deals"), the classes schedule and the volunteering page (live only) have no cards yet.

