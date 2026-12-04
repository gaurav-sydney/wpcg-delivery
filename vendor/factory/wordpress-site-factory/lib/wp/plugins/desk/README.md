# fe.wp.plugins:desk

A front-end desk for the people who keep a site's records up to date, so they never need wp-admin. Each section is a
screen onto data that lives in WordPress or in the owning plugin. The desk stores no content of its own. Its
sections, roles and name come from the industry pack, so the same version serves any business.

| | |
|---|---|
| Version | 0.3.0 |
| WordPress folder | `fx-desk` |
| State | Separated (DP-022 W7, 20 Nov 2026) from the worked example `wpsc-club-desk` 0.2.1 |
| Self-tests | None of its own. The sports-club pack's `selftest-desk.php` exercises it through that pack's sections |

## What is in it

- `includes/class-fx-desk.php`: the shell: desk pages, the `[fx_desk]` shortcode, sign-in, and the one checkpoint
  every save passes (login, permission, security token).
- `includes/class-fx-desk-collection.php`: the list-and-form engine. A section is a short configuration.
- `includes/class-fx-desk-roles.php`: the desk roles, from the pack; desk-only users are kept out of wp-admin.
- `includes/class-fx-desk-details.php`: the details record form, from FX Content's details record.
- `assets/desk.css`: colours from the brand variables `--fx-primary` and `--fx-accent`, with the factory's default
  palette as fallback.

## Settings: what a pack gives it

| Hook | What | Without a pack |
|---|---|---|
| `fx_desk_register_modules` (action) | The sections: `$desk->register_module()` or `( new FX_Desk_Collection( $config ) )->register( $desk )` | Only the details form, when FX Content has a details record |
| `fx_desk_roles` | Role id => label and permissions. `fx_desk_manage` opens every section that names no other permission | One role, Desk Admin |
| `fx_desk_title` | The desk's name on its pages | `Desk` |
| `fx_desk_slug` | The desk home page's slug | From the title |

## What moved out in 0.3.0

| Went to | What |
|---|---|
| The sports-club pack's module | The six section configurations, the Match Desk, the two roles (Match Admin, Club Admin), the name "Club Desk", the stage 2 self-test |
| FX Content's details record | The details form's fields, option and label |
| The client's brand (through the theme) | The WPSC navy and orange in `desk.css` |
| This module | The shell, the save checkpoint, the list-and-form engine, the details form, the styles; `wpsc_` and `wpsc-` names became `fx_` and `fx-` |
