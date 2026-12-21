# WPCG domain map: how far the built features follow domain-driven design

- **Requested by:** Gaurav (owner), 22 Dec 2026, in his words: "bind the code in current WPSC delivery or WPCG
  delivery repo into the domain adapters, and then write an archify over that ... which represents the actual
  domain-driven design of existing features, which is there in the code."
- **Kind:** design evaluation (input to refactoring). No code, staging or live site was changed.
- **Tracked in:** GitHub issue #13.
- **Reference design:** a hexagonal BusinessOS core; contract-first commands, queries and CloudEvents; surfaces
  (PWA, MCP, API, site chat) as adapters; delegate ports routed per tenant (P&C as a tenant / white label).
- **Diagram:** the Archify view of this map is in `archify/` (candidate JSON and how to regenerate it).
- **How to read it:** each feature is traced journey → command or query → core (rules, state, events) → port →
  terminal call, and stops at the terminal call (WordPress function or hook, n8n / Windmill flow, plugin, vendor API).

## Code read

| Branch (PR) | Commit | What it holds | Running where |
|---|---|---|---|
| `main` | 43b0bea | Declared capabilities: `capabilities/*/domain.yaml`, `process.yaml`, `bindings/*.yaml`, n8n adapters | Evidence `DOCUMENTED` / `UNAVAILABLE` (not proven running) |
| `wpcg/pwa-experiment` (PR 2) | b07e57b | WPCG app (PWA), content index, alerts, web push: mu-plugin `wpcg-app` + Astro app + factory template | Live and staging (mu-plugin) |
| `claude/pnc-white-label` (PR 8) | a31fb18 | Brands/instances, P&C app and P&C site replica on `pnc.`, WPCG app on `app.` | Live |
| `wpcg/approval-journey-build` (PR 6) | 85c9653 | Committee approval engine mu-plugin `wpcg-approvals` + app Submit / Approvals screens | Staging |
| `wpcg/premium-listing` (PR 7) | c68f6c7 | Premium listing page plugin `wpcg-premium-listing` | Staging |
| `wpcg/listing-tiers` (PR 12, on top of PR 7) | 581b3a2 | Listing tiers journey + SEO score plugin `wpcg-listing-tiers` | Staging |

Plan PR 5 (approval journey) was read for intent only. PR 4 (AG-UI trial) and PR 3 (tests) hold no domain logic.
Paths below are relative to the branch named in each section; `approvals/` = `experiments/approvals/wordpress/mu-plugins/wpcg-approvals/`,
`app/` = `experiments/pwa/app/`, `mu/` = `experiments/pwa/app/wordpress/mu-plugins/`, `lt/` =
`capabilities/directory/listing-tiers/wordpress/plugins/wpcg-listing-tiers/`, `pl/` =
`capabilities/directory/premium-listing/wordpress/plugins/wpcg-premium-listing/`.

## Verdict per context

| Context | Core with rules | Explicit events | Ports | Surfaces as adapters | Tenant aware | Verdict |
|---|---|---|---|---|---|---|
| Directory: listing management (main) | No (orchestration only) | No | **Yes**: `directory-listing`, `approval`, `invoicing` | n/a | Per environment binding | Ports without a core; not proven running |
| Directory: listing tiers (PR 12) | **Yes**: pure state machine | Partly: `wpcg_lt_changed` | No (ProfilePress, Directorist meta called directly) | **Yes**: one operation list → REST + Abilities (MCP) | No | Closest to the reference design |
| Directory: premium page (PR 7) | Presentation helpers only | No | No | Template + hooks | No | A projection, decides "is premium" itself |
| Community approvals (PR 6) | Partly: pure vote rule in a WP-bound service | No (audit log only) | No (one filter) | Mixed: some routes call core, some run SQL | No | Transaction script with a pure kernel |
| Content projection and screens (PR 2) | Rules run on the phone | No (snapshot diff) | Declared in template, unused on WP | No | Host-based (PR 8) | Read model only; contract layer bypassed |
| Notifications and push (PR 2/8) | Rules inside one PHP file | No (ledger + cron) | No | Routes hold rules | Token in a column | Works, not hexagonal |
| Tenancy / brand (PR 8) | One ownership rule | No | No delegate registry | Enforced in 4 surfaces | **Yes**, by host | Tenant is a surface concern, not a core concept |

---

## 1. Directory: listing management (declared on `main`)

The only place where ports and adapters are written down as such. There is no domain core: the "core" is a
Windmill process that names port operations; rules sit in the process YAML and in the n8n adapter.

| Journey | Command | Core | Port operations | Adapter → terminal call |
|---|---|---|---|---|
| Add a listing | `add_listing` (process) | `capabilities/directory/business-listing/process.yaml`: create hidden, 12 months, wait for committee, publish or keep hidden, invoice unless free | `directory-listing.create_listing`, `approval.request`, `directory-listing.set_visibility`, `invoicing.send_invoice` | n8n `wpcg-directory-*` workflows (`integrations/n8n/directorist.adapter.yaml`) → Directorist REST `directorist/v2/listings`, `wp/v2/at_biz_dir`; `wpcg-listing-approval` → **Slack**; Activepieces → Stripe (**target PENDING**) |
| Update a listing | `update-listing/process.yaml` | same style | `get_listing`, `approval.request`, `update_listing` | as above |
| Renew a listing | `renew-listing/process.yaml` | same style | `get_listing`, `send_invoice`, `approval.request`, `extend_listing`, `set_visibility` | as above |
| Invoice a listing | `listing-invoice/process.yaml` | same style | `get_listing`, `send_invoice` | as above |

- Bindings (`bindings/hermes-workspace.yaml`) pick the adapter per port: `wpcg-directorist-n8n`, `wpcg-approval-slack-n8n`,
  `wpcg-stripe-activepieces`. This is a delegate registry per environment, not yet per tenant.
- Contracts are factory schemas (`CreateListingInput`, `Listing`, `SetVisibilityInput`) referenced from `*.contract.yaml`.
- Every capability here is `status: REFINED`, `runtime_evidence_state: UNAVAILABLE`; bindings are `DOCUMENTED`.
- Other declared capabilities on main follow the same style and were not traced further: `content/guest-author`,
  `engagement/offer-a-class` (Windmill + Activepieces), `events/community-event`, `communications/*`, `sponsorship`,
  `treasury`. `agentic-web/community-assistant` is the one marked `BUILT` / `STAGING` (factory plugin `fx-agentic-wpcg`).

## 2. Directory: listing tiers (PR 12, `wpcg/listing-tiers`)

| Kind | Name | Implemented in | Notes |
|---|---|---|---|
| Aggregate state | Listing tier: `basic`, `featured`, `premium_pending`, `premium_active`, `premium_ending`, `expired`, `premium_manual` | `lt/includes/core.php` `wpcg_lt_state()` | Pure, unit tested (`tests/unit.php`, 42 checks) |
| Rules | Allowed events per sub-status, `already_premium`, `nothing_pending` | `lt/includes/core.php` `WPCG_LT_EVENTS`, `wpcg_lt_apply()` | Pure |
| Rule | Test payments only on the staging host | `core.php` `wpcg_lt_test_payments_allowed()`, `WPCG_LT_TEST_HOSTS` | Pure |
| Application service | Run an event: load flags, apply, write, log, emit | `lt/includes/journey.php` `wpcg_lt_run()` | |
| Command | `featured-set` | `lt/includes/surface.php` `wpcg_lt_operations()` → `wpcg_lt_run(feature_on/off)` | |
| Command | `premium-request` | → `wpcg_lt_run(premium_request)` → `wpcg_lt_create_pending()` | Idempotent (same pending order) |
| Command | `premium-record-payment` (staging) | → `wpcg_lt_record_test_payment()` | |
| Command | `premium-cancel` | → `wpcg_lt_run(subscription_cancelled)` | |
| Command | `premium-details-set` | `surface.php` `wpcg_lt_set_details()` | Does **not** go through the tier rules |
| Command | `seo-score` | `lt/includes/seo-wp.php` `wpcg_lt_seo_refresh()`; scorer pure in `seo.php` `wpcg_lt_seo_score()` | |
| Query | `tier-get`, `seo-score-get`, `seo-report` | `journey.php` `wpcg_lt_tier()`, `seo-wp.php` | Read model includes change log |
| Event | `wpcg_lt_changed (id, event, from, to)` | `do_action` in `wpcg_lt_run()` and plan hooks | Only subscriber: cache purge (`wpcg-listing-tiers.php`). Not a CloudEvent, no outbox |
| Inbound events | ProfilePress `ppress_subscription_activated / _expired / _cancelled` | `journey.php` `wpcg_lt_on_plan_active()`, `_expired()`, `_cancelled()`, `wpcg_lt_plan_end()` | |
| Surfaces | REST `wpcg/v1/listings/...` and WP Abilities `wpcg-listings/*` (MCP public) | `surface.php` `wpcg_lt_register_routes()`, `wpcg_lt_register_abilities()` | **Both generated from one operation list** |
| Terminal calls | ProfilePress `ppress_subscribe_user_to_plan`, `SubscriptionFactory`, `OrderFactory`, `activate_subscription`, `cancel`; post meta `_featured`, `_wpcg_premium`; Directorist REST read-back `directorist/v2/listings/{id}`; LiteSpeed purge | `journey.php`, `seo-wp.php` | |

Leaks:
- **L-T1** Plan hooks bypass the rules: `wpcg_lt_on_plan_active()` and `wpcg_lt_plan_end()` write `_wpcg_premium` and the
  log with hard-coded from/to states instead of calling `wpcg_lt_apply()`.
- **L-T2** No payment port: the journey calls ProfilePress classes directly (`journey.php` lines 17-20, 133-191).
- **L-T3** Featured is written straight into Directorist's meta (`wpcg_lt_write_featured()`), then read back through
  Directorist REST. The operation description says "through the directory's own API"; the write is not.
- **L-T4** `premium-details-set` changes premium page content without checking the tier.
- **L-T5** Manager roles come from config but include `wpcg_committee`, a role owned by the approvals context.

## 3. Directory: premium page (PR 7, `wpcg/premium-listing`)

A projection (read model rendered as a page), not a context with commands.

| Kind | Name | Implemented in |
|---|---|---|
| Query / projection | Premium page data | `pl/includes/data.php` `wpcg_pl_listing_data()` reads Directorist meta, Events Calendar events (`wpcg_pl_events()`), related and nearby listings |
| Presentation rules | Phone (E.164), opening hours, open now, FAQs, schema.org JSON-LD, title length, suburb-only address | `pl/includes/core.php` (pure, unit tested) |
| Surface | Template `templates/single-premium.php`, hooks for title / meta description / JSON-LD (`includes/hooks.php`), admin meta box (`includes/admin.php`) | |
| Terminal calls | `get_post_meta` on Directorist keys `_address`, `_phone`, `_website`, `_featured`, `_listing_img`; Events Calendar `_EventStartDate`; Directorist options | `data.php` |

Leaks:
- **L-P1** "Is this listing premium?" is answered twice: `wpcg_pl_is_premium()` (`data.php`) checks only the
  `_wpcg_premium` flag, while the tier core says premium shows only while the plan is active (`wpcg_lt_state()`).
  A `premium_pending` listing with the flag ticked renders as premium.
- **L-P2** The admin meta box can tick premium by hand (`premium_manual`), outside the tier journey.
- **L-P3** The page reads Directorist's storage keys directly instead of a `directory-listing.get_listing` port.

## 4. Community approvals (PR 6, `wpcg/approval-journey-build`)

| Kind | Name | Implemented in | Rules and where they live |
|---|---|---|---|
| Command | Submit (types: `whats_on`, `class`, `guest_post`, `listing`, `deal`, `eoi`, `proposal`) | `approvals/core.php` `wpcg_appr_submit()` | Paid member via ProfilePress or committee (`wpcg_appr_can_submit()`), 10 a day, field cleaning (`types.php` `wpcg_appr_clean_fields()`); WP-bound |
| Command | Attach file | `approvals/api.php` `wpcg_appr_take_file()` | Size and MIME only in the REST surface |
| Command | Cast vote | `core.php` `wpcg_appr_vote()` | Committee only, status `review`, one vote per member (unique key) |
| Command (implicit) | Decide | `core.php` `wpcg_appr_check()` | **Pure** `wpcg_appr_threshold()` = floor(n/2)+1 and `wpcg_appr_outcome()` (unit tested) |
| Command (side effect) | Publish / schedule / grant role / reject | `approvals/types.php` `wpcg_appr_on_approve()`, `wpcg_appr_on_reject()` | Switch on `publish`: event, post, listing, offer, role, none |
| Command | Remind | cron `wpcg_appr_hourly` closure in `core.php` | Inline SQL |
| Command | Link phone for push | `api.php` `link-push` | Direct `$wpdb->replace` on the app's push table |
| Helper | Agent fill (no state change) | `approvals/agent.php` `wpcg_appr_agent_fill()` | Monthly USD cap, per-minute and per-member limits |
| Query | session, mine, pending, item | `api.php` `wpcg_appr_route()` | `mine` and `pending` run their own SQL |
| Projection | Public item view | `core.php` `wpcg_appr_public()` | Formats dates, strips labels |
| Projection | Monthly reporting | `core.php` `wpcg_appr_register_wpdatatables()` | Writes wpDataTables' own tables |
| Events | none explicit | Audit table `wp_wpcg_appr_log` (submitted, vote, approved, rejected, notified, reminded) | Log is written after the fact and drives nothing |
| Surfaces | Custom router `/app/api/approvals/*` (claimed on `init`), WP-CLI `wp wpcg-appr`, app screens `Submit.tsx`, `Approvals.tsx` | `api.php`, `cli.php`, `app/web/src/` | |
| Terminal calls | `wp_insert_post` / `wp_update_post` into Events Calendar (`tribe_events`), Directorist (`at_biz_dir`), offers (`wpcg_partner_offer`), posts; `add_role`; ProfilePress `CustomerFactory::has_active_subscription`; `wp_mail` with retry queue; web push via the app plugin's `wpcg_notice_push_one()`; Anthropic Messages API (`wp_remote_post`) | `types.php`, `core.php`, `notify.php`, `agent.php` | |

Leaks:
- **L-A1** `api.php` rechecks `wpcg_appr_can_submit()` before the core does (line 148), with a message that is wrong for committee-only types.
- **L-A2** `mine` and `pending` queries and the item visibility rule live in the REST surface (`api.php` lines 167-192).
- **L-A3** File limits live in the surface and are repeated in `Submit.tsx`; the 8-character agent minimum is in both `agent.php` and `Submit.tsx`.
- **L-A4** Plan prices are hard-coded in the surface (`api.php` line 56: `$20` / `$99`), not read from ProfilePress.
- **L-A5** Notifications are called directly from the core (`wpcg_appr_notify_submitted()`, `_decided()`), not from events.
- **L-A6** A business listing approved here is created with `wp_insert_post` into Directorist (`types.php`), bypassing the
  `directory-listing` port that main declares for the same journey.
- **L-A7** WPCG name and Sydney are hard-coded in `notify.php` and the agent prompt; push links use `home_url('/app/')`.
- **L-A8** CLI setup writes ProfilePress and wpDataTables tables with raw SQL.
- Rule gaps found while tracing: membership is not rechecked at vote or decision time (setting `lapsed_carries_on` is
  unused); a committee member can vote on their own proposal; the threshold uses the committee size at decision time;
  Submit has no idempotency key; nothing runs in a transaction (an approved item can stay unpublished).

## 5. Content projection and screens (PR 2, `wpcg/pwa-experiment`; live)

| Kind | Name | Implemented in | Notes |
|---|---|---|---|
| Projection build | Filtered JSON index (events, deals, businesses, news, home picks) | `mu/wpcg-app.php` `wpcg_app_build()`, `mu/wpcg-app/filter.php`, `home.php` | Every 15 min (`wpcg_app_refresh`) and on stale read |
| Query | `GET /app/api/index` (ETag), `/app/api/health` | `wpcg-app.php` `wpcg_app_serve_index()` | Routes matched on `init`, not `register_rest_route` |
| Queries | Home, events, deals, directory, more, join, items | `app/worker/src/screens/index.ts` `SCREEN_FUNCTIONS`, run **on the phone** by `app/web/src/localScreens.ts` | `upcoming()`, `past()`, `currentOffers()` evaluated in the browser |
| Device state | Saved items, followed topics, unread | `web/src/alerts.ts`, `badge.ts`, `agent/items.ts`, `public/sw-badge.js` | localStorage / IndexedDB only |
| Contract layer | `ScreenEnvelope`, `Command` (with idempotency id), `Caller.scopeId`, `DataPort`, outbox | `app/template/src/contracts.ts`, `client/outbox.ts` | **Not used by the WordPress side**; outbox `send` is a no-op |
| Terminal calls | Assistant index `uploads/fx-agentic-wpcg/site-content.json`; `rest_do_request(GET /agentify/v1/index)`; Events Calendar `tribe_get_events`; Directorist `at_biz_dir`; offers `_wpcg_cpo_*`; portal stats functions | `wpcg-app.php`, `home.php` | |

Leaks:
- **L-C1** Business rules for screens run client-side over the whole index; the template's `screen()` port does not exist on WordPress.
- **L-C2** "Upcoming, then past" event ordering is written four times: `screens/index.ts`, `home.php` `wpcg_app_home_events()`, `pnc.php` `wpcg_pnc_home()`, `pnc-site.php` `wpcg_pnc_site_event_cards()`.
- **L-C3** TypeScript and PHP twins kept in sync by comment: privacy fence (`filter.php` vs `privacy.ts`), home fields, web push (`webpush.php` vs `server/webpush.ts`), alert groups.
- **L-C4** Template adapters `d1.ts`, `public-index.ts`, `server/push.ts`, `client/push.ts`, `resolve.ts` are unused on WordPress; `worker.ts` is not deployed.

## 6. Notifications, alerts and push (PR 2 and PR 8; live)

| Kind | Name | Implemented in | Rules |
|---|---|---|---|
| Change detection | Sync published items to the notice ledger | `mu/wpcg-app/notify.php` `wpcg_notice_sync()`, `wpcg_notice_published()` | Snapshot diff against option `wpcg_app_notices_known`; plus `transition_post_status` nudge |
| Schedule | Reminder 6 PM day before, morning of, deal ending 3 days before 9 AM | `notify.php` `wpcg_notice_reminder_at`, `_today_at`, `_deal_ending_at` | |
| Command (cron) | Send due notices | `notify.php` `wpcg_notice_send_due()`, cron `wpcg_app_notices_tick` (15 min) | Quiet hours 9 PM to 8 AM Sydney `wpcg_notice_quiet()` |
| Commands | Push subscribe / unsubscribe / test | `notify.php` `wpcg_notice_route()` | Endpoint allow-list, 20 an hour per IP, 5000 cap, 30 s test throttle, all inline in the route |
| Query | Bell `GET /app/api/alerts`, VAPID key | `wpcg_notice_route()` | Raw SQL, 30 rows |
| Ledger | `wp_wpcg_app_notices` (pending → sending → sent / cancelled / expired) | `notify.php` | Unique `notice_key` per date |
| Terminal calls | Home-grown VAPID + aes128gcm web push (`webpush.php` `wpcg_push_send()`); wpDataTables metadata tables (`wpcg_notice_register_wpdatatables()`) | | |

Leaks:
- **L-N1** No events: alerts come from diffing snapshots, not from "event published" or "deal created" events in a core.
- **L-N2** Subscription rules and the bell query sit inside the route callback.
- **L-N3** Unread count is client-only and counted twice (`alerts.ts` and `sw-badge.js`).
- **L-N4** Writes into wpDataTables' own tables (also in approvals): another plugin's storage is used as an integration point.

## 7. Tenancy and brand (PR 8, `claude/pnc-white-label`; live)

| Kind | Name | Implemented in |
|---|---|---|
| Tenant resolution | Instance by host and path: `wpcg` `/app/`, `wpcg-root` `app.`, `pnc` `pnc./app/`, `pnc-preview` | `mu/wpcg-app.php` `wpcg_app_instances()`, `wpcg_app_match()` |
| Tenant registry | Brands | `mu/wpcg-app/brands.php` `wpcg_brands()`; build-time `app/pack/pnc.json`, `scripts/build-brands.sh` |
| Ownership rule | P&C owns: organiser named school + P&C, venue = school, post title names school / P&C, or `wpcg_owner=pnc` | `mu/wpcg-app/pnc.php` `wpcg_pnc_owned()` (raw `LIKE` on `post_title`) |

The ownership rule is written once but enforced in four places:
1. App index and Ask: `brands.php` `wpcg_brand_build()` → `brand-cut.php` `wpcg_brand_cut()`.
2. Site replica: `pnc-site.php` `wpcg_pnc_site_query()` (`pre_get_posts`), `wpcg_pnc_site_route()`, `wpcg_pnc_site_event_cards()`.
3. Site chatbot: `wpcg_pnc_site_assistant()` points the assistant at the P&C index (reuses 1, good).
4. Alerts: `notify.php` `wpcg_notice_for_app()`, with the phone's brand stored as an `app:<id>` token in `alert_groups`.

Leaks:
- **L-B1** Tenant is decided by host in surfaces; no `Caller` / tenant id reaches any core (approvals and listing tiers know no tenant).
- **L-B2** Brand registry spread over four places (`wpcg_brands()`, `wpcg_app_instances()`, `build-brands.sh`, `pack/*.json`), with brand colours and contact URL repeated in `pnc-site.php`.
- **L-B3** No delegate registry: a P&C-specific adapter (for example a different payment or mail provider) has nowhere to plug in.

## 8. Across contexts

- **X1 Two approval designs for the same journeys.** Main declares listing approval as a Windmill process with an
  `approval.request` port bound to Slack; PR 6 builds a PHP vote engine for listings, classes, guest posts and deals,
  with no Slack. Main's `offer-a-class` and `guest-author` capabilities overlap PR 6's `class` and `guest_post` types.
- **X2 Three write paths into Directorist:** n8n REST adapter (main), `wp_insert_post` (approvals), `update_post_meta('_featured')` (listing tiers); plus direct meta reads in the premium page and app index.
- **X3 ProfilePress reached from three places:** approvals membership check, listing-tiers plan journey, approvals CLI raw SQL. There is no membership / payment port.
- **X4 Events Calendar read from four places:** approvals publish, app `home.php`, `pnc.php`, premium page events.
- **X5 Language drift:** the same thing is a `listing` (directory, approvals), `business` (alerts), `place` (app TypeScript), `at_biz_dir` (storage).
- **X6 No CloudEvents, no outbox anywhere.** The only domain-ish event is `wpcg_lt_changed`; everything else is direct calls, cron diffs and audit logs.

## What a would-be core would own (for planning, not built)

| Would-be core | Owns | Ports it would need |
|---|---|---|
| Directory | Listing, tier, premium state, visibility | `DirectoryStore` (Directorist), `PaymentCapture` (ProfilePress / Stripe), `Notify` |
| Community submissions | Submission, vote, decision rule, publish request | `Membership` (ProfilePress), `Publish` per type (Events Calendar, Directorist, posts, offers), `Notify` |
| Notifications | Notice schedule, quiet hours, audiences | `PushSend` (VAPID), `Mail`, inbound events from the other cores |
| Tenant | Tenant id, ownership rule, brand | Delegate registry per tenant and capability |
