# P&C Donation: monthly and one-time ProfilePress plans (issue #26)

**Staging only (env:staging).** WPCG staging on Hostinger (`darkorchid-swallow-433462.hostingersite.com`).
ProfilePress is licensed; payments are test-only (offline method, no card, no real charge). Live WPCG is untouched:
no plan, no file, no setting. Requested by Gaurav (owner), 22 Dec 2026.

WPCG's ProfilePress sells "P&C Donation" two ways. One ProfilePress plan can't be both recurring and one-time, so
there are two plans (D-N2):

| Plan | ProfilePress billing | Amount (D-N1, `config/pnc-donation.yaml`) |
|---|---|---|
| P&C Donation (monthly) | `monthly`, renews until cancelled | $10 a month |
| P&C Donation (one-time) | `lifetime` ("One-time purchase"), no renewal | $25 once |

## Where they show

- **Site:** the Membership page (`/join-wpcg/`) gets a second row of two cards right under the General Member and
  Local Business cards, in the same column, with the same blocks and styles (Kadence column, 15px corners, `#ddd8cf`
  border, `#f7f4ee` row): label, price heading, description, list, and a button to the plan's ProfilePress checkout
  (`/checkout-3/?plan=N`). The row sits between `<!-- wpcg:pnc-donation start ... -->` and `<!-- wpcg:pnc-donation end -->`.
- **App:** the WPCG app's Join list is `records.plans` in the index `fx-agentic-wpcg` builds; it lists every active
  plan the Membership page links to (`?plan=N`), with name, price label, period and checkout URL. So no app code
  changes: the monthly plan reads `$10`, period `month`; the one-time plan reads `$25`, period empty (the index's
  existing word for a one-time plan). Saving the page queues the index rebuild; the deploy steps run it at once.
- The P&C site and app (PR 8) are a later step (D-N3).

## Files

| File | What |
|---|---|
| `config/pnc-donation.yaml` | Names, amounts, billing, card text, the staging host, the test payment method |
| `data/lib.php` | Pure functions (config, host guard, plan fields, card markup, placing the row); no WordPress |
| `data/setup-pnc-donation.php` | Makes or updates both plans and places the row. Re-runnable: plans are found by the remembered id (option `wpcg_pnc_donation_plan_ids`) or by name; the row is replaced, not added again |
| `data/undo-pnc-donation.php` | Removes the row and makes both plans inactive |
| `tests/unit.php`, `tests/test_pnc_donation.py` | Unit tests (CI): `php tests/unit.php`, `pytest tests/` |
| `tests/staging-check.php` | Staging check: plans, page over HTTP, checkout links, the app's plans, a test-mode order of each plan |
| `tests/fixtures/join-wpcg.html` | The staging Membership page content (22 Dec 2026) the unit tests place the row into |

Every script refuses to run unless the site's address is exactly `staging_host` from the config (a `hostingersite.com`
host) and the config says `environment: staging`.

## Tests

| AC | Unit (CI) | Staging (`wp eval-file`) |
|---|---|---|
| AC-N1 monthly plan, recurring monthly | plan fields from config; a yearly config is refused | plan exists, active, `monthly`, recurring, $10 |
| AC-N2 one-time plan, no renewal | plan fields; a recurring config is refused | plan exists, active, `lifetime`, not recurring, $25 |
| AC-N3 on the site, same layout, price, checkout | same block shape and styles as the General Member card; placed after the membership row; prices; links | page over HTTP shows both cards with prices, Kadence styles and checkout buttons; each checkout link loads and names its plan |
| AC-N4 in the app's Join list | the page's `?plan=` links include both; price label and period rules match the index | `FX_Agentic_WPCG_Index::plans()` and the downloaded index list both with name, price label, period, checkout URL |
| AC-N5 test-mode order of each | offline method in config | a pending order per plan for `fx-test-pnc-donor`, a recorded test payment (`wpcg-test-pnc-*`, offline, no card) completes it; monthly is an active recurring subscription renewing in a month; one-time is active with no renewal |
| AC-N6 from config, no duplicates, staging only, undo written | twice = one copy; ids found again by name; live and other hosts refused; README has Undo | after two setup runs: one plan of each name and one row |

Staging output: `evidence/`.

## Deploy to staging

```bash
# on the hosting account, from a GitHub tarball of a pushed commit (the repo is public)
SHA=<commit>; W=~/pnc-donation-work/$SHA; mkdir -p $W && cd $W
curl -fsSL -o t.tgz https://codeload.github.com/gaurav-sydney/wpcg-delivery/tar.gz/$SHA && tar xzf t.tgz
C=$W/wpcg-delivery-$SHA/capabilities/engagement/pnc-donation
php $C/tests/unit.php
cd ~/domains/darkorchid-swallow-433462.hostingersite.com/public_html
wp eval-file $C/data/setup-pnc-donation.php $C/config/pnc-donation.yaml
wp eval-file $C/data/setup-pnc-donation.php $C/config/pnc-donation.yaml   # second run: no change, no duplicate
wp fx-agentic index build --incremental                                    # the app's Join list now
wp eval-file $C/tests/staging-check.php $C/config/pnc-donation.yaml
```

To change an amount or wording, edit `config/pnc-donation.yaml` and run the setup again.

## Undo

1. `wp eval-file $C/data/undo-pnc-donation.php $C/config/pnc-donation.yaml` (staging only). It takes the donation
   row off the Membership page (only what is between the markers) and sets both plans inactive, so nobody can buy
   them and the app's Join list drops them at the next index build (`wp fx-agentic index build --incremental`).
2. Optional, to remove the test data: in ProfilePress, expire or delete the subscriptions and orders of the user
   `fx-test-pnc-donor`, then delete that user; delete the two plans in ProfilePress > Membership Plans; delete the
   option `wpcg_pnc_donation_plan_ids`.
3. If the page needs to go back further, the setup's first run kept the page as it was in the option
   `wpcg_pnc_donation_page_before`, and WordPress keeps a revision of each change.
