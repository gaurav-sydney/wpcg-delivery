# Instantiate WPCG Treasury in Activepieces

Use after Activepieces is running and the WPCG Google Drive, Google Sheets, Stripe and Gmail connections have been created manually.

## Operator inputs

- target Drive folder for bank statements;
- target Drive folder for receipts/reimbursement evidence;
- Treasury Google Sheet and tab names;
- Stripe connection;
- Gmail connection and the label/query used for reimbursement intake;
- Deftform webhook/submission details when enabling that path.

## Agent instruction

Create the WPCG Treasury flows described in `process.yaml` as **disabled** flows.

1. Discover installed Activepieces Pieces/actions first.
2. Bind only operator-approved connections; never request secret values in prompts.
3. Implement `import_bank_statement` first using CSV/XLSX structured input where supported.
4. Preserve the uploaded source statement in Drive.
5. Derive a deterministic transaction ID so repeated imports are idempotent.
6. Implement Stripe read/sync and conservative matching. Never guess an ambiguous match.
7. Implement Deftform reimbursement intake with Drive evidence and a human approval checkpoint.
8. Implement the Gmail alternative intake so designated receipt attachments are stored in Drive and registered.
9. Implement the monthly/manual treasury report as a DRAFT with exceptions clearly separated from reconciled values.
10. Do not implement bank payment execution, Stripe refunds or other money movement.
11. Treat chat file upload as an optional experiment only after confirming the installed AP Human Input/chat trigger exposes file data reliably.
12. Execute `ACCEPTANCE-TESTS.md` with non-sensitive fixtures.
13. Keep any flow disabled when its required tests fail.
14. Return flow IDs/versions, run IDs, test evidence, unresolved bindings and the smallest next action.

## First-value order

Build in this order:
1. bank statement -> Treasury Sheet;
2. Stripe sync/matching;
3. reconciliation exceptions;
4. reimbursement via Deftform;
5. Gmail receipt alternative;
6. draft Treasurer report;
7. optional chat receipt upload.

Windmill remains the canonical process and Studio surface. Keep this Activepieces implementation bounded to its declared integration work; do not create duplicate process state in Activepieces or introduce another platform merely to complete the trial. Escalate only if the AP + Drive + Sheets boundary demonstrably fails a requirement.
