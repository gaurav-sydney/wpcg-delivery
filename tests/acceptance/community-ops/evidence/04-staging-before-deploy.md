# Staging run before the plugin was deployed (22 Dec 2026, 01:17 UTC), from the hosting account

Clone at 2fac8b5, target `staging-host`, tier lean, no keys yet, no writes. Verdict **red**: 2 passed, 10 failed,
25 not run, 9 skipped. This is the "red on staging before server code" step of the design-first rule.

What was red, and why:

| Scenario | Answer on staging | Meaning |
|---|---|---|
| A visitor is refused by the PNC server / the WPCG server (AC-T4), every MCP server refuses a caller with no key (AM-5) | 404 | no server yet: expected red |
| P&C deal raises no P&C alert (AC-N2, AC-N3) | plugin not active, no notify filter, no outbox | expected red |
| Manage screen and apps (AC-U1, AC-U2) | no screen, no abilities | expected red |
| Design gates, must-fail examples, alert assertion (AC-Y*, AC-N2 unit) | `No module named pydantic` on the hosting account | a test-placement fault: design checks belong to CI, not the host. Fixed: tagged `@targets:twin` |
| Archify file, evidence report (AC-E1, AC-E2) | files do not exist | the final outcome, expected red |

Green already: the decided-submission mail is limited to the staging allow-list (AC-N4, PR 6), and the site assistant
exposes no MCP write tools (AC-X1, AC-X2, PR 8 and the agentic plugin). Keyed scenarios were not run: the keys are made
by the deploy's provisioning. The administrator scenarios stay not run on staging by choice (no test administrator
account is made); the unit tests cover the administrator rule.
