# Listing tiers journey and on-page SEO score (F-34, F-35; P-WPCG-15, P-WPCG-16; issues #10, #11)

**Staging only (env:staging).** It drives ProfilePress (licensed) and records test payments. Live is untouched and
waits for Gaurav's go. Requested by Gaurav (owner), 21 Dec 2026, as a factory test feature for WPCG.

Two paid tiers, kept apart:
- **Featured ($99, tier 4)**: the directory's own featured flag, written only through the directory's own API.
- **Premium Business Page ($250)**: the premium page from F-33 (plugin `wpcg-premium-listing`), switched on only
  by an active "Premium Business Page" membership plan and off again when the plan expires or is cancelled.

```mermaid
stateDiagram-v2
  [*] --> basic
  basic --> featured: featured-set on
  featured --> basic: featured-set off
  basic --> premium_pending: premium-request
  featured --> premium_pending: premium-request
  premium_pending --> premium_active: premium-record-payment (plan active)
  premium_active --> expired: plan expires / premium-cancel
  expired --> premium_pending: premium-request (renewal)
```

Featured can be turned on or off in any state; it never touches premium, and premium never touches featured.
`premium_manual` is a listing whose premium box was ticked by hand with no plan (the F-33 demo).

## Surface: one operation list, REST and abilities

| Ability (MCP public) | REST (`/wp-json/wpcg/v1`) | Who |
|---|---|---|
| `wpcg-listings/tier-get` | `GET /listings/<id>/tier` | manager, listing owner |
| `wpcg-listings/featured-set` | `POST /listings/<id>/tier/featured` `{featured}` | manager |
| `wpcg-listings/premium-request` | `POST /listings/<id>/tier/premium/request` | manager, listing owner |
| `wpcg-listings/premium-record-payment` | `POST /listings/<id>/tier/premium/payment` `{reference}` (staging only) | manager |
| `wpcg-listings/premium-cancel` | `POST /listings/<id>/tier/premium/cancel` | manager |
| `wpcg-listings/premium-details-set` | `POST /listings/<id>/premium-details` | manager, listing owner |
| `wpcg-listings/seo-score` | `POST /listings/<id>/seo-score` | manager |
| `wpcg-listings/seo-score-get` | `GET /listings/<id>/seo-score` | manager, listing owner |
| `wpcg-listings/seo-report` | `GET /listings/seo-report` | manager |

Manager = a role in `manager_roles` (config/listing-tiers.yaml: administrator, wpcg_committee, fx_agent_role),
granted at run time, so turning the plugin off removes it. Anonymous callers get nothing.

The published report is the shortcode `[wpcg_listing_seo_report]` (basic, featured and premium score per listing, each
check listed). Search Console reporting is a later feature for the live site (needs its property and API access).

## Payments

The premium plan is a ProfilePress plan made from `config/listing-tiers.yaml` by `data/setup-premium-plan.php`.
A request makes a pending order (offline method, no card). On staging a manager records a test payment, which
completes the order and activates the plan; the plan's own hooks switch premium on and off. Staging holds only live
Stripe keys and the staging guard blocks Stripe, so a card test needs Stripe test keys connected first (OQ-D10).

## Tests

| What | Where | Run |
|---|---|---|
| Unit: journey rules, change log, staging-only payments, SEO scorer on fixtures (42 checks) | `tests/unit.php` | `php capabilities/directory/listing-tiers/tests/unit.php` |
| Staging: each part alone (plan, abilities, roles, details, featured, request, payment, page, JSON-LD, SEO, expiry, cancel), then the whole journey | `tests/staging-check.php` | on staging: `wp eval-file tests/staging-check.php data/mock-client-package.json` |

## Deploy to staging, and undo

```bash
# on the hosting account, from a GitHub tarball of a pushed commit (the repo is public)
SHA=<commit>; D=~/listing-tiers-work/$SHA; mkdir -p $D && cd $D
curl -fsSL -o t.tgz https://codeload.github.com/gaurav-sydney/wpcg-delivery/tar.gz/$SHA && tar xzf t.tgz
S=wpcg-delivery-$SHA/capabilities/directory/listing-tiers
(cd $S/wordpress/plugins && sha256sum -c ../../SHA256SUMS)
rsync -a --delete $S/wordpress/plugins/wpcg-listing-tiers/ ~/domains/<staging>/public_html/wp-content/plugins/wpcg-listing-tiers/
cd ~/domains/<staging>/public_html && wp plugin activate wpcg-listing-tiers
wp eval-file $D/$S/data/setup-premium-plan.php $D/$S/config/listing-tiers.yaml
wp eval-file $D/$S/data/apply-mock-package.php $D/$S/data/mock-client-package.json
wp eval-file $D/$S/tests/staging-check.php $D/$S/data/mock-client-package.json
```

Undo: `wp plugin deactivate wpcg-listing-tiers` removes the routes, abilities, plan hooks and the manage capability;
no listing changes. To remove the test data: delete the mock listing (slug `bayside-clay-studio-test`), the users
`fx-test-bayside-clay` and `fx-test-stranger`, and the plan option `wpcg_lt_premium_plan_id` with its plan.
