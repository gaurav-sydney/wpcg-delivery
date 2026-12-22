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

## Where they show (issue #35)

Gaurav, 22 Dec 2026: "every P&C feature build goes to every P&C surface (P&C app, P&C admin, P&C MCP server and
assistant), kept in sync, and stays out of WPCG's surfaces." So #26's row on WPCG's Membership page is taken off
(the setup removes it) and the donation is on the P&C surfaces, all reading the two plans whose ids the setup keeps in
the option `wpcg_pnc_donation_plan_ids`:

| Surface | What it shows | Code |
|---|---|---|
| P&C app (`/pnc-app/`, `pnc.<domain>/app/`) | More > "P&C Donation" card: both options, each opening its ProfilePress checkout | `wpcg_pnc_plans()` in `experiments/pwa/app/wordpress/mu-plugins/wpcg-app/pnc.php` gives the brand cut its `records.plans`; card wording in `pack/pnc.json` |
| P&C admin (`/pnc-app/manage`) | Donations tab: amount, date, donor (display name), status | contract tool `pnc/list-donations`, `DonationStore` in the community-ops plugin |
| P&C MCP server (`/wp-json/pnc/mcp`) | tool `pnc-admin-list-donations` (read only, P&C roles) | same tool |
| P&C assistant (the P&C app's Ask) | "how do I donate to the P&C" lists both options with their checkout links | `SiteAnswer.donate()` reads the index's donation plans |
| WPCG Membership page, WPCG app, WPCG MCP server, WPCG assistant | nothing of the donation | the row is off the page, so WPCG's index has no donation plan |

## Files

| File | What |
|---|---|
| `config/pnc-donation.yaml` | Names, amounts, billing, card text, the staging host, the test payment method |
| `data/lib.php` | Pure functions (config, host guard, plan fields, card markup, placing the row); no WordPress |
| `data/setup-pnc-donation.php` | Makes or updates both plans and takes #26's row off WPCG's Membership page (#35). Re-runnable: plans are found by the remembered id (option `wpcg_pnc_donation_plan_ids`) or by name |
| `data/undo-pnc-donation.php` | Removes the row and makes both plans inactive |
| `tests/unit.php`, `tests/test_pnc_donation.py` | Unit tests (CI): `php tests/unit.php`, `pytest tests/` |
| `tests/staging-check.php` | Staging check: plans, a test-mode order of each plan |
| `tests/surfaces-check.php` | Staging check for #35: every P&C surface has the donation, no WPCG surface does (AC-D1 to AC-D4) |
| `tests/fixtures/join-wpcg.html` | The staging Membership page content before #26 (22 Dec 2026); the unit tests place #26's row in and take it out |

Every script refuses to run unless the site's address is exactly `staging_host` from the config (a `hostingersite.com`
host) and the config says `environment: staging`.

## Tests

| AC | Unit (CI) | Staging (`wp eval-file`) |
|---|---|---|
| AC-N1 monthly plan, recurring monthly | plan fields from config; a yearly config is refused | plan exists, active, `monthly`, recurring, $10 |
| AC-N2 one-time plan, no renewal | plan fields; a recurring config is refused | plan exists, active, `lifetime`, not recurring, $25 |
| AC-N3 on the site, same layout, price, checkout (reversed by #35) | same block shape and styles as the General Member card; placed after the membership row; prices; links | page over HTTP shows both cards with prices, Kadence styles and checkout buttons; each checkout link loads and names its plan |
| AC-N4 in the app's Join list (reversed by #35) | the page's `?plan=` links include both; price label and period rules match the index | `FX_Agentic_WPCG_Index::plans()` and the downloaded index list both with name, price label, period, checkout URL |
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
wp fx-agentic index build --incremental                                    # WPCG's index without the donation
wp eval-file $C/tests/staging-check.php $C/config/pnc-donation.yaml
(set -a; . ~/community-ops/keys.env; set +a; wp eval-file $C/tests/surfaces-check.php $C/config/pnc-donation.yaml)  # #35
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
