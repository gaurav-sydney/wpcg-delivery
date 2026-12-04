# fe.wp.themes:base

The child theme that displays a site. It reads everything it shows from WordPress, WP Club Manager, WooCommerce or
the content plugin, and stores no content of its own.

| | |
|---|---|
| Version | 0.4.0 |
| WordPress folder | `wpsc-kadence` (child of Kadence) |
| State | Separated (DP-022 W7 slices 3a to 3d): colours and fonts are roles, the sports-club code and its section styles are in the pack, WPSC's page copy, menus and one-off scripts are in its client package, and the names are the kit's own. Separated from `wpsc-kadence-0.1.3.zip` |
| Self-tests | `src/test/php/wpsc-selftest-stage-4.php`: the theme's own checks (the pack's section checks moved to the pack in 0.3.0) |

## What an industry pack adds (0.3.0)

The theme keeps the helpers any site uses (`fx_theme_page_url`, `fx_theme_detail`, `fx_theme_items`, `fx_theme_meta`,
`fx_theme_empty`), its own sections (news, contact list, register button, contact form), the header and footer, and the
layout classes. An industry pack's plugin adds its helpers, its sections, the pages of its content types and their
styles, and draws them with those helpers and classes. It asks for the full-width layout through the
`fx_theme_full_width` filter, and loads its stylesheet after the theme's (handle `fx-theme`). The sports-club pack's
are in `packs/sports-club/wp/plugins/sports-club` (fx-sports-club 0.4.0).

## Names (0.4.0)

PHP functions, shortcodes and menu locations start `fx_theme_` (as the kit's modules prefix by module: `fx_content_`,
`fx_desk_`); CSS classes start `fx-`. The stylesheet is `assets/fx.css` and the page templates `template-fx.php`
("Full width") and `template-fx-gallery.php`. `fx_theme_detail` reads FX Content's `fx_detail`. The worked example's
`wpsc_` and `wpsc-` names were replaced by `tools/rename_kit_names.py`, which is kept as the record.

Two things keep the worked example's name. The WordPress folder, `wpsc-kadence`, is the theme's slug: a new slug is a
new theme on every site that has this one, and its menus, logo and customiser settings stay with the old one, so it
changes only with a migration of its own (DP-009). And `restore.php` reads the page meta WPSC staging's setup script
saved (`_wpsc_prev_*`).

WPSC staging, built on 0.1.3, needs a one-off rename when it moves to 0.4.0 (the executor lane, DP-022 E2): pages on
`template-wpsc.php` to `template-fx.php`, the menus' locations to `fx_theme_*`, and the shortcodes in its pages'
content to the new names.

## Brand: colour and font roles (0.2.0)

`assets/fx.css` (named `wpsc.css` before 0.4.0) styles with roles only: 15 colour roles (`--fx-ink`, `--fx-accent`, `--fx-surface`, ... the list is
`COLOR_ROLES` in `contracts/client_package_contracts.py`) and three font roles (`--fx-font-display`, `-label`,
`-body`). Its own `:root` holds neutral defaults, and the derived roles are mixed from the core three (ink, accent,
text), so a business that names only those still gets a coherent site.

The business's values are not in this module. The site factory's compile step reads the client package's
`brand.tokens` file (a `roles` map from role to the file's own colour names, and a `font` map by role) and writes two
files into the theme's zip: `assets/brand.css` (the role values) and `assets/brand.json` (the web-font URL).
`functions.php` loads both when present. WPSC's brand kit names every role its staging CSS used, so 0.2.0 renders it
value for value and makes the same Google Fonts request as 0.1.3.

## What is in it

- `functions.php`, `inc/header-footer.php`, `inc/shortcodes.php`, `inc/contact-form.php`: header, footer, one shortcode per dynamic section, the contact form.
- `inc/data.php`: read-only helpers over the content plugin.
- `template-fx.php`, `template-fx-gallery.php`, `home.php`: page templates, including the component gallery.
- `assets/fx.css`: role defaults, layout classes and the kit's components.
- `restore.php` in its `tools` folder, run with `wp eval-file`: puts back the page content a setup script saved in `_wpsc_prev_content`.

## Pages and menus come from the client package (0.3.1)

The theme makes no pages or menus. It registers three menu locations (`fx_theme_primary`, `fx_theme_explore`,
`fx_theme_involved` since 0.4.0) and the `template-fx.php` page template. The client package's `site/pages.yaml`, `site/menus.yaml`
and `content/pages` say what goes in them, and `apply-package.php` builds them. `setup.php` (WPSC's staging copy and
menus) and `update-0.1.2.php` (a one-off for WPSC staging) moved to WPSC's client package, in its `tools` folder.

## Self-test

Run with `wp eval-file` from the WordPress root. Read-only. It prints PASS, FAIL or SKIP per check: the child theme
is active and its functions exist, the three menus, logo, front page and news page are set, the ladder has data,
each of the 14 section shortcodes draws its section, and every page answers over HTTP with the header, the footer
and its main section. A page the server cannot fetch from itself prints SKIP, not FAIL.

## What had to move before this was a reusable base

Done in 0.2.0: the colour and font tokens, the Google Fonts line and the theme's name (now the kit's). Done in 0.3.0:
the sports-club pack's part. Done in 0.3.1: the client package's part. Done in 0.4.0: the section styles (141 rules,
moved to the pack's `assets/sections.css` by `tools/split_section_styles.py`) and the names. What stays is this
module's own: the header and footer shell, the shortcode and section mechanism, the layout classes, the component
gallery, the contact form and `restore.php`. Each step was reproduced on the sandbox with zero FAIL.
