# Linear pending

Issues that Linear can't take yet (the workspace is at its free plan limit), kept here so work isn't blocked.
Same format as FRACTEDGE-platform's LINEAR-PENDING.md: a `## P-WPCG-<n>: <title>` heading (n counts up and is
never reused), the fields, a blank line, then the description. When Linear has room each entry is filed there and
gets its id on the `linear:` line. Ready and Done are Gaurav's to set, on main.

## P-WPCG-1: Lean acceptance tests for the WPCG site, run on the shared VPS browser
- state: In Review
- linear: none
- team: FE
- project: WPSC agentic web assistant
- labels: Feature
- requester: Gaurav (owner)
- kind: canonical structure
- related: P-FE-16 and P-FE-4 (FRACTEDGE-platform, the acceptance kit); FE-153 (the shared VPS browser); PR #1 (the retrospective specs the tests name)
- spec: specs/*/L1.md in PR #1; tests/acceptance/README.md
- filed: 2026-12-18

Gaurav asked on 18 Dec for a lean set of end-to-end tests in each delivery that shows the site is working, run on
the shared Playwright server. `tests/acceptance/` composes the kit's base, WordPress, community-group, agentic-web
and newsletter layers with six WPCG scenarios covering AC-W3, AC-W4, AC-W5, AC-W6, AC-D5 and AC-M3: 14 scenarios
in the lean tier, all read-only. The home, Local Guide and join checks open every link in the page's main content,
so one scenario covers each page's cards. Class booking (TidyCal) and newsletter sign-up (SendFox) write to third
parties, so they stay at capability level on the twins; TidyCal has no twin yet.

Done when a lean run on live from the VPS browser server is green, or each red result is either fixed or filed,
and that report is committed under tests/acceptance/reports/live/.

First live run (Gaurav, VPS, 20 Dec): 10 of 14 passed. None of the four failures is a site fault so far.
WP-1 (/wp-json/), WP-2 (/wp-sitemap.xml) and COM-1 (/events/) answered 503 while the link checks ran, and
/wp-json/ answered normally minutes later, so the host was throttling the run: kit 0.1.1 spaces requests (this
suite asks for one a second), follows at most 20 links per check and retries a 503 once. AGW-1 read the manifest
under the network name, but agentify publishes one manifest at `/wp-content/plugins/agentify/agent/agent-manifest.json`
(the suite now names that path and `agent_network: wpcg_community_agent`); AGW-2's pass was false, because the
kit accepted the site-wide CORS header on a 404, which 0.1.1 fixes.
