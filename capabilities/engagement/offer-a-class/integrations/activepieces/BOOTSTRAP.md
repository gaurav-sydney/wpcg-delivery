# Instantiate Offer a Class in Activepieces

Use this after the Activepieces instance is running and the required connections have been created manually.

## Required operator inputs

- Activepieces project/instance context
- Google Sheets connection
- target WPCG intake spreadsheet and sheet/tab
- notification connection
- TidyCal connection/Piece when available
- Deftform webhook configuration access

No secret value belongs in this repository.

## Agent instruction

Create a new **disabled** Activepieces flow named `WPCG — Offer a Class` from `process.yaml`.

1. Discover the available Activepieces pieces/actions before selecting implementations.
2. Bind only operator-approved existing connections.
3. Use a webhook trigger suitable for Deftform.
4. Implement deterministic required-field validation.
5. Use `submission_id` as the idempotency key against the intake register.
6. Create/update the Google Sheets intake record according to the states in `process.yaml`.
7. Add a native human approval/wait step with APPROVE and REJECT outcomes.
8. Enforce that no TidyCal action can execute before an explicit APPROVE result.
9. Implement rejection and approval branches.
10. If no TidyCal Piece is installed, stop the first implementation at the approval boundary and leave a clearly named disabled placeholder for provisioning. Do not improvise credentials or an undocumented API call.
11. Run the acceptance tests in `ACCEPTANCE-TESTS.md` that are possible with the installed connections.
12. Inspect run evidence for each test.
13. Keep the flow disabled if any required test fails.
14. Return the flow ID, version, run IDs, passed/failed tests, unresolved bindings and exact next action.

## Code-first inventory rule

After the instance produces a working flow, capture a sanitized export or reproducible API/MCP representation here only after removing environment-specific connection IDs and secret-bearing values.

The portable `process.yaml` remains the conceptual runtime contract. A vendor export is an implementation artifact, not business truth.
