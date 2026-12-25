# Twin run 1 (22 Dec 2026, before any server code): 2 faults found in the tests, not the design

Target: contract twin (`twin/twin.mjs`, built only from `design/community-ops/contract.yaml` and the mock data).
Result: 36 passed, 2 failed, 4 not run (no browser in the cloud workspace), 4 skipped (staging only).

| Scenario | Failure | Cause | Fix |
|---|---|---|---|
| P&C phones are set to get only news and event alerts (AC-N2) | `python3: can't open file '//tools/design_check.py'` | the kit step resolved `repo_root` from `/`, not from the run's folder | kit step resolves `repo_root` against the folder the kit runs in (platform `claude/acceptance-kit-admin-mcp` b4d54e6); suite `repo_root: .` |
| A WPCG tool called on the PNC server is refused (AC-T1) | refused with `invalid_input: no tool pnc-admin-save-deal`, not `wrong_tenant` | the step prefixed the PNC category, so it never named the WPCG tool | new step: call a tool by its full name (`wpcg-admin-save-deal`) |

Run 2 after the fixes: 36 passed, 2 failed (AC-E1, AC-E2: the Archify file and the evidence report are the final outcome and do not exist yet), 4 not run, 4 skipped.

Run 3, same day: the kit was re-vendored from platform `claude/acceptance-kit-admin-mcp-tenants` (5dfcb6f, PR 303), which
builds on the WPSC admin-mcp steps of 20 Dec that this thread first missed (a parallel layer was started on 22 Dec and
folded into the existing one; platform PR 302 was closed). Same result as run 2: 36 passed, 2 failed (AC-E1, AC-E2),
4 not run, 4 skipped. The pack's own two scenarios (AM-5, AM-3) pass on the twin.
