# Premium business listing page (F-33, P-WPCG-11)

A richer page for chosen business listings in the WPCG directory, for businesses that don't run their own SEO:
long description, community events, FAQs, hours, photos, contact, map link, QR code and one corrected schema block.
Google Business Profile links are optional. Spec: `specs/directory-and-offers/L1.md` (F-33, AC-D9 to AC-D17) and
`L2.md` (UC-D17 to UC-D20). Requested by Gaurav, 21 Dec 2026; built from Muse's prototypes (drafts 2286 to 2292).

**Staging only.** Live is untouched and waits for Gaurav's go.

## How it works

- Plugin `wordpress/plugins/wpcg-premium-listing/`. For a listing whose `_wpcg_premium` meta is `1`, it swaps the
  directory's single template for `templates/single-premium.php`, which uses the theme's own header and footer and
  the theme's colour palette, so the site design stays as it is. Every other listing is untouched.
- It reads the listing's own fields (title, description, tagline, category, location, address, phone, email,
  Instagram or website, logo) and the premium fields in the listing's "Premium page (WPCG)" box. It never writes the
  directory's own fields.
- Empty sections hide. **Demo mode** (`_wpcg_premium_demo`) shows them as blocks labelled "Sample: ..." and shows
  an unapproved description under a draft label, for showing the offer to other businesses.
- **Suburb only** (`_wpcg_premium_hide_street`) keeps the street and map pin off the page and out of the schema (F-25).
- Schema: one `LocalBusiness` (phone in +61 form) + `FAQPage` + `BreadcrumbList` in the head; the directory's own
  footer block (which prints the phone as +161...) is removed on premium pages. One meta description, through
  All in One SEO.
- QR code for the page address is drawn in the visitor's browser (qrcode-generator 1.4.4, MIT, in `assets/vendor/`),
  with a download link. Nothing is sent to a QR service.
- Events: the business's The Events Calendar organiser record (`_wpcg_premium_organizer`); upcoming ones, or the
  latest past ones. Related reading: news that names the business, plus chosen post IDs. Nearby: other listings
  in the same location, same category first, then featured listings, test items left out.
- Jobs: the `wpcg_premium_listing_jobs` filter (no jobs board is published yet, so this section is hidden).

## Tests (test-first)

| What | Where | Run |
|---|---|---|
| Unit (phone, address, hours, open now, FAQs, hidden sections, schema) | `tests/unit.php` | `php capabilities/directory/premium-listing/tests/unit.php` |
| Staging check over HTTP (one schema block, +61 phone, suburb only, one meta description, plain listing unchanged) | `tests/staging-check.php` | on staging: `wp eval-file staging-check.php` |
| Acceptance, through the factory acceptance kit and the shared VPS browser | `tests/acceptance/features/premium-listing.feature` | on the VPS: `run.mjs --suite ~/src/wpcg-delivery/tests/acceptance/suite.yaml --target staging --tier lean` |

## Deploy to staging, and undo

```bash
# on the hosting account, from a GitHub tarball of a pushed commit (the repo is public)
SHA=<commit>; D=~/premium-work/$SHA; mkdir -p $D && cd $D
curl -fsSL -o t.tgz https://codeload.github.com/gaurav-sydney/wpcg-delivery/tar.gz/$SHA && tar xzf t.tgz
S=wpcg-delivery-$SHA/capabilities/directory/premium-listing
(cd $S/wordpress/plugins && sha256sum -c ../../SHA256SUMS)
rsync -a --delete $S/wordpress/plugins/wpcg-premium-listing/ ~/domains/<staging>/public_html/wp-content/plugins/wpcg-premium-listing/
wp plugin activate wpcg-premium-listing && wp eval-file $S/data/little-rainbow-makers.php
```

Undo: `wp plugin deactivate wpcg-premium-listing` returns every listing to the directory layout at once (AC-D16).
To remove fully, delete the plugin folder and `wp post meta delete 1653` for the `_wpcg_premium*` keys.

## Little Rainbow Makers (the demo listing)

What is on its page and where it came from is in [SOURCES.md](SOURCES.md).
