# fe.wp.packs:sports-club

The community sports club pack's own WordPress code. It gives the kit modules this industry's definitions through
their hooks, and stores nothing of its own.

| | |
|---|---|
| Version | 0.4.0 |
| WordPress folder | `fx-sports-club` (needs `fx-content`; its desk sections need `fx-desk`; its site sections need the kit theme) |
| State | Pack code (DP-022 W7, 20 Nov 2026) |
| Self-tests | `src/test/php/selftest-desk.php` (was WPSC's stage 2 self-test), `src/test/php/selftest-sections.php` (was half of the theme's stage 4) |

## What is in it

- `fx-sports-club.php`: the content types (sport chapters, programs, sessions, venue spaces, opportunities) for
  `fx_content_schema`; the club details record's fields, option and label for `fx_details_*`; the desk's name
  ("Club Desk") and roles (Match Admin: the Match Desk only; Club Admin: every section) for `fx_desk_title` and
  `fx_desk_roles`.
- `includes/desk-sections.php`: the desk sections on `fx_desk_register_modules`: the Match Desk, then chapters,
  timetable, venue hire, jobs and gigs, people and sponsors as list-and-form configurations.
- `includes/class-fx-sports-club-match-desk.php`: the Match Desk, over WP Club Manager's own match records.
- `assets/sections.css` (0.4.0): the sections' styles, loaded after the kit theme's stylesheet.

## Self-test

`wp eval-file selftest-desk.php` from the WordPress root prints PASS, FAIL or SKIP per check: the nine desk pages
exist, every section renders, saves work (add, edit, a refused required field, remove to the bin), and the two
roles see only what they are allowed to. It is not read-only: it creates a test session and a test person, then
bins them. Without the test users `matchtest` and `clubtest`, or without a details record, those checks print SKIP.

## Names (0.4.0)

The pack's post types, meta, roles, options, shortcodes, helpers and CSS classes start `fxsc_` and `fxsc-` (DP-022
W7 slice 3d, `tools/rename_kit_names.py`); before 0.4.0 they kept the worked example's `wpsc_` and `wpsc-`. The short
prefix is because WordPress caps a post type name at 20 characters. The details record is the `fxsc_club_details`
option; the forwarder `wpsc_club_detail` is gone, and the theme reads FX Content's `fx_detail`.

WPSC staging holds the old names, so moving it to 0.4.0 needs a one-off rename (the executor lane, DP-022 E2): the
post types and meta keys of its records, the roles `wpsc_match_admin` and `wpsc_club_admin` and their users, the
options `wpsc_club_details`, `wpsc_desk_live_comp` and `wpsc_desk_live_season`, and the shortcodes in its pages.

## The site (0.3.0, DP-022 W7 slice 3b)

Moved here from the kit theme 0.2.0, unchanged in what they draw:

- `includes/data.php`: the read-only helpers over WP Club Manager and the pack's content types (chapters, the live
  competition, matches, the ladder, form, totals).
- `includes/sections.php`: the pack's sections (pack.yaml `sections`): sponsors, next match, ladder, fixtures, stats,
  programs, chapters, timetable, venues, people and opportunities.
- `templates/single-fxsc_chapter.php`, `templates/single-fxsc_opportunity.php` (named after the post types): the pages of the two public content
  types, served through `template_include` unless the active theme has its own, plus the full-width layout through the
  theme's `fx_theme_full_width`.
- The sport chapters under the Sports item of the main menu, and `add_theme_support( 'wpclubmanager' )`.

They draw with the kit theme's helpers and layout classes, so they show only under the kit theme. The self-test
`src/test/php/selftest-sections.php` holds the section, data and page checks that were in the theme's stage 4
self-test, and (0.4.0) checks that the pack's stylesheet loads after the theme's. The section styles moved into the
pack in 0.4.0.
