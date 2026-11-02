# WPCG Treasury — Activepieces Acceptance Tests

The implementation starts read/write only against the WPCG registers and Drive. It MUST NOT execute bank payments or Stripe refunds.

| ID | Scenario | Expected result |
|---|---|---|
| AP-TRY-001 | New structured bank statement uploaded | Source retained in Drive and each transaction upserted once |
| AP-TRY-002 | Same statement uploaded twice | No duplicate treasury transactions |
| AP-TRY-003 | Stripe payment clearly matches bank credit | Transaction marked MATCHED/RECONCILED with Stripe reference |
| AP-TRY-004 | Bank transaction has no confident match | REVIEW_REQUIRED/UNMATCHED; no invented counterparty/category |
| AP-TRY-005 | Stripe invoice sync | Invoice register reflects Stripe status and identifiers |
| AP-TRY-006 | Deftform reimbursement with receipt | Receipt remains in Drive; reimbursement row created; human review requested |
| AP-TRY-007 | Reimbursement approved | Decision persisted; no bank payment automatically executed |
| AP-TRY-008 | Reimbursement rejected | Status REJECTED; no payment action |
| AP-TRY-009 | Receipt received through designated Gmail path | Attachment stored in Drive and record created/linked or flagged for missing metadata |
| AP-TRY-010 | Monthly report generated | Draft totals use reconciled register data and separately disclose unmatched/review items |
| AP-TRY-011 | Report finalisation | Human Treasurer review required before FINAL |
| AP-TRY-012 | Chat receipt upload, if supported | File reaches flow with stable metadata and is stored in Drive; otherwise capability remains disabled |

## First bounded trial

The first useful trial requires AP-TRY-001 through AP-TRY-011 except paths whose external connection has not yet been configured. AP-TRY-012 is explicitly experimental and MUST NOT block the first release.

## Evidence

Retain non-secret evidence:
- flow/version and run IDs;
- source statement filename and period;
- transaction IDs created/updated;
- Stripe object IDs used for matching;
- reimbursement ID and approval result;
- Drive evidence links/IDs;
- report period and reconciliation counts;
- negative-test failure details.

Never retain bank credentials, Stripe secret values or private document contents in Git.
