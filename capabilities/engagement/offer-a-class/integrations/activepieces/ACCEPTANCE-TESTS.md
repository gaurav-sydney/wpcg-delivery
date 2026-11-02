# Offer a Class — Activepieces Acceptance Tests

The flow MUST remain disabled until the required tests pass.

| ID | Scenario | Expected result |
|---|---|---|
| AP-OAC-001 | Valid unique submission | One Sheet intake row created; status reaches PENDING_APPROVAL |
| AP-OAC-002 | Missing required field | Status INVALID or deterministic validation failure; no approval; no TidyCal call |
| AP-OAC-003 | Duplicate submission_id | Existing result returned/identified; no duplicate intake row; no TidyCal call |
| AP-OAC-004 | Pending human decision | Flow waits without provisioning TidyCal |
| AP-OAC-005 | Human rejects | Status REJECTED; provider notified; no TidyCal call |
| AP-OAC-006 | Human approves | Approval recorded before any TidyCal provisioning attempt |
| AP-OAC-007 | Approved + TidyCal succeeds | TidyCal identifier persisted; Sheet status PROVISIONED; provider notified |
| AP-OAC-008 | Approved + TidyCal fails | Status FAILED; approval and intake preserved; operator can diagnose |
| AP-OAC-009 | Retry after TidyCal failure | Provisioning branch retries without creating a second intake row |
| AP-OAC-010 | Notification fails after provisioning | Provisioned business result preserved; notification exception visible |

## Minimum proof for first WPCG AP trial

The first bounded trial may stop after AP-OAC-001 through AP-OAC-006 if the TidyCal Piece is not yet available. This deliberately mirrors the previously proven n8n boundary that stopped at human approval.

## Evidence to retain

For each executed test retain:
- flow ID and version;
- run ID;
- test submission_id;
- final status;
- relevant Sheet row identifier;
- approval decision and timestamp when applicable;
- TidyCal identifier when applicable;
- failure message for negative tests.

Do not retain credentials or secret values in Git.
