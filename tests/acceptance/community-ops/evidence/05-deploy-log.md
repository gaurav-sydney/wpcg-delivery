# Deploy log: community ops 0.1.0 to WPCG staging (22 Dec 2026)

Run 1, 01:20 UTC, from `staging-release/community-ops-0.1.0` (2b4aab2): guard ok, DB backup
`~/backups/wpcg-staging-20261222T012039Z-before-community-ops-0.1.0.sql.gz`, plugin activated, notify.php filter
added (original kept in `~/community-ops/rollback/last`), category `pnc-news` and five test accounts made, keys kept
on the host (mode 600, 6 keys), test membership made through `wp wpcg-appr setup-test`, five [TEST] drafts seeded.
Then `wp cache flush` failed (the host's object-cache drop-in refuses a full flush) and, under `set -e`, the script
stopped before writing `deployed.json` and before the seed submission (the new membership was not yet visible through
the object cache). Fix: the flush is allowed to fail with a note. Run 2 below.
