=== FX Desk ===
Version: 0.3.0
Requires: WordPress 6.4+, PHP 7.4+; FX Content for the details record

A front-end desk for the people who keep a site's records up to date, so nobody needs wp-admin to do routine jobs.

== What it does ==
* Adds the desk roles the industry pack names (filter fx_desk_roles; one "Desk Admin" role without a pack). None can open wp-admin.
* Creates a page for the desk home and one per section, on the first page load after activation.
* Shows the details record form when FX Content has a details record.
* Gives every list-and-form section the same engine (FX_Desk_Collection).

== Design rules ==
* The plugin stores no content. Deactivating it loses nothing.
* Sections come from the industry pack, on the fx_desk_register_modules action.
* Every save goes through one checkpoint that verifies login, permission and a security token.
* Page visibility can be layered on top with ProfilePress content protection.

== Settings (filters) ==
fx_desk_title (the desk's name; default "Desk"), fx_desk_slug (its home page slug; default from the title), fx_desk_roles.
