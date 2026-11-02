# Native vendor review milestone

Applied official Windmill write-flow skill and OpenFlow schema pinned to v1.811.1. Source SHA before change: 79801394a7098ad7761dce1643ebd643aa59d32b. Sole vendor owner; Studio/onboarding untouched.

Updated isolated `u/gsagent2026/wpcg_vendor_mock_20261014` after preview. The deployed graph now has native branchone routing, module-level suspend, a resume form, 120-second timeout path, rejection branch, stale/duplicate safety branches, one retry only on the explicitly stubbed XLS read, and a top-level failure handler. Small inline scripts contain domain checks and boundary transforms; the repeated whole-kernel dispatcher was removed from the active flow. Historical kernel/fixture tests remain as regression evidence.

Actual preview jobs:
- Corrected normal review: `01a13a40-0748-30d2-ab1d-21d8badcae57`; observed native suspend=1 / WaitingForEvents, resumed HTTP201, completed AWAITING_AP_BINDING.
- Rejection: `01a13a3e-f04c-bbd2-c6ad-2cd1c3f8e313`; native wait/resume completed REJECTED.
- First normal preview `01a13a3d-f035-8bd9-eea6-824d8b9cd376` safely blocked as STALE_APPROVAL because nested branch scope lost `resume`. Fixed by capturing the payload immediately after suspension; corrected normal preview above passed.

Readback matches source after resolving !inline scripts and saving server-normalized branch defaults and the generated dependency lock. `windmill-client` resolved to 1.833.0 (new dependency for native resume URL generation); worker/schema target remains 1.811.1. No actor identity proof follows from CE links. Approval URLs are deliberately excluded from evidence and Git.

Proven: native wait/resume and branches; exact deployed source readback; 20 existing Python checks; actual policy stale/duplicate checks; retained AP offline fixture checks. Timeout/failure handling are configured, not runtime exercised. Spreadsheet rows and receipt lookup remain explicit XLS stubs. No durable production claim, authenticated business approval, provider operation or AP invocation is proven.

AP contract: `integrations/activepieces/review-contract.json`, operation `prepare_participation_review`. AP builder owns its remote draft/export; this task owns PR22. Child-to-parent messaging returned thread-not-found, but the contract was delivered directly to AP builder thread 01a13a3b-5d7b-744d-b5fc-8c174524f0f8. Await supported invocation binding and exact draft readback; do not equate two graphs with integration. No publish/activation, new credentials, mail, payment, allocation or public sharing is authorised.

Exact runtime rollback: from a temporary CLI flow directory, place `evidence/pre-native-flow-rollback.json` as `flow.json`, then use `wmill flow push <that-directory> u/gsagent2026/wpcg_vendor_mock_20261014` with the existing authorised profile. Read back and compare value/schema to that file. This restores only the captured previous vendor flow; never restore over unexpected concurrent edits. Source rollback: revert this milestone commit only. Preserve historical runs.

Next: parent/AP builder supplies the native draft ID, result and supported nonactivating invocation path. Bind only that approved operation; retain the explicit XLS stub until the connection and register target are verified. Inspect current remote source/owner before any update. No further credentials or Studio work needed for this handoff.
