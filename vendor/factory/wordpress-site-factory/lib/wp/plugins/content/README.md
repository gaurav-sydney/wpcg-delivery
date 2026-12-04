# fe.wp.plugins:content

Turns a schema list into a site's own content types and one shared details record. Data only: it draws no pages.
The schema list comes from the industry pack, so the same version serves any business.

| | |
|---|---|
| Version | 0.2.0 |
| WordPress folder | `fx-content` |
| State | Separated (DP-022 W7, 20 Nov 2026) from the worked example `wpsc-content` 0.1.1 |
| Self-tests | None of its own. The desk module's stage 2 self-test covers its content types and details record |

## What is in it

- `fx-content.php`: the engine. It registers each schema entry's post type, its fields in the REST API, the
  wp-admin field boxes (when Advanced Custom Fields is active) and sanitised saves; the details record, its Settings
  page and the `[fx_detail key="..."]` shortcode.

## Settings: what a pack gives it

| Filter | What | Without a pack |
|---|---|---|
| `fx_content_schema` | The content types and their fields (format in the file's docblock) | No content types |
| `fx_details_fields` | The details record's fields | No details record, no Settings page |
| `fx_details_option` | The option that holds the details record | `fx_details` |
| `fx_details_label` | What the record is called in wp-admin | `Site details` |

The sports-club pack's module (`packs/sports-club/wp/plugins/sports-club`, WordPress folder `fx-sports-club`) is
the first that sets them.

Functions other modules call: `fx_content_schema()`, `fx_details_fields()`, `fx_detail( $key, $fallback )`,
`fx_content_sanitize( $value, $field )`, `fx_content_register()`.

## What moved out in 0.2.0

| Went to | What |
|---|---|
| The sports-club pack's module | The schema list (sport chapters, programs, sessions, venue spaces, opportunities), the club details fields, the option name and the "Club details" label |
| WPSC's client package (`client/tools/seed-mockup.php`) | The WPSC mockup's sample content |
| This module | The engine; `wpsc_` and `wpsc-` names became `fx_` and `fx-` |
