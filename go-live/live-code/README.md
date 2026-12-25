# Code that was put on live WPCG and lived on no main

Installed on the live site on 12 December 2026 and kept only on branch `wpcg/live-cleanup` until now. A session that
starts from main could not see it. These are copies: nothing here is deployed by a merge, and no deploy script reads this folder.

| Must-use plugin | What it does on live |
|---|---|
| `wpcg-lists.php` | Draws the partner, newsletter and venue cards from three wpDataTables tables, so the lists are edited in WP admin |
| `fx-wrapper.php` and `fx-wrapper/` | The `fx/v1` endpoints: update a listing, create an event, read an event. Signed-in users with listing or event rights only |

Left on that branch on purpose: the retired widget bundle (nothing loads it), and the record of the clean-up run, which
holds contact details and must not be in a public repo.

Not checked: whether live has changed these files since 12 December. Compare before the next deploy that touches them.
The `fx-wrapper` header still says staging only, and its event route has a test path for another club; both are as installed.
