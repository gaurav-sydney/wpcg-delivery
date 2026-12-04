# Executor runbook: deploying a client package

For the WP-CLI executor (Hermes). You run the commands you are given; you do not compose them.

## Inputs you must have

1. The deploy folder from the build phase: `package.json`, `media/`, `apply-package.php`, `verify-package.php`.
2. The runbook text printed by `client_package.py runbook`.
3. The environment binding for the target (`delivery/<business>/environment/SYSTEMS.yaml`): site URL, WordPress path, access method and your mutation authority.

If any of the three is missing, stop and report which. Do not build it yourself.

## Rules

- `$WP` is `wp --path=<WordPress path> --url=<site URL>` from the binding.
- One command per call, exactly as printed. Never join commands.
- Stop at the first command that exits non-zero or prints a `FAIL` line. Report the command and its full output.
- The backup command runs before anything is changed. Record the backup path it prints.
- Run the `dry-run` apply first. If it prints `PLAN` lines you did not expect (for example, creating pages on a site that already has them), stop and report.
- `SKIP` lines are not failures. Include them in your report.
- Production needs the promote gate recorded as passed. Without it, do not run against production.

## Report back

For each stage: the command, exit code and output. Then: package sha256, backup path, plugin versions from preflight, and the count of PASS, FAIL and SKIP lines from apply and verify.

## Status

Not yet run on a WordPress site. The first real run is a commissioning run on staging with a human watching.
