# WPCG Vendor Event Participation

Executable design/mock package; no live deployment, LLM, AP attachment or provider mutations.

Authority: Gaurav's 14 October 2026 request to complete the design with mock AP wrappers and repository fallback. Prototype builder: Codex. Existing business source: Brain `domains/event-operations/vendor-payment.yaml` revision 0.2 (blob 9d712ceaad2a598006044535c624a63cbdfa1e35). This is a technical extension, not a second PRD. Production delivery remains separately governed by Paperclip/Hermes.

## Pick up here

Native Windmill entry: `orchestration/windmill/vendor_participation.flow/flow.yaml`. Intended remote path: `f/studio/delivery/wpcg/capabilities/events/vendor-participation`.

Five visible steps: load context, one mock agent proposal, policy gate, mock AP call, return record/state/receipt. Embedded Python has no external dependency or network operation. `tests/request.json` supplies the initial flow input. Run it to obtain AWAITING_APPROVAL; copy the returned proposal hash into `request.approval = {decision: approve, actor: fixture-operator, proposal_hash: ...}` and re-run. Rejections and stale versions block effects. Carry returned state and record into subsequent runs; simulation is not persistent storage. For a retry of the same completed command, retain its original request/proposal and supply the persisted receipt state. UNKNOWN outcomes require lookup or a human decision; they are never blindly resent.

AP YAML files are provider-wrapper specifications, **not vendor-native importable exports**. `integrations/activepieces/mock_wrapper.py` supplies runnable return objects. Replace these seams with real AP flows, preserving operation contracts and outcome semantics. Synthetic URLs use .invalid. Poster output is a mock asset manifest; no rendered image is claimed.

## One agent, multiple sessions

`design/agent.yaml` defines the coordinator and prompt. ChatGPT/Studio operator commands and AP event triggers reach the same Windmill capability. The mock planner chooses the fixture-requested operation. A live reasoning agent must be attached separately; this prototype does not interpret arbitrary vendor emails. A real agent returns bounded proposals and source references, then policy validates them.

## Live implementation boundaries

Resolve AP bindings, authenticated caller/approver identity, per-participant uploads, exact pricing/waiver/reservation/cancellation policy, provider event signature verification, payment allocation, durable Sheet/outbox adapter and external-organiser ownership before activation. `design/workbook.yaml` defines one live table plus supporting tabs. Add EOI/email normalization and approved document review ingestion at the AP boundary; the mock starts from a supplied record. Use an authenticated Windmill approval/resume mechanism or a protected decision callback, not an unauthenticated body field. Never approve insurance from file arrival alone. Invoice, folder and message sub-operations must retain individual receipts if partially completed.

Reminders require due timestamps, caps and a just-before-send row read; the mock checks eligibility and missing items, not time-based delivery. Bulk event poster generation repeats the public-snapshot filter across eligible rows; this prototype exercises one representative vendor. Content snapshots exclude financial/compliance fields. Withdrawals and public source changes invalidate drafts and queued posts. Scheduling is separate from publication; provider read-back is required for both. No refunds are in scope.

## Validation and evidence

From this capability directory run `python3 -m unittest discover -s tests -v` (stdlib runtime tests). Native-flow tests execute the actual embedded modules in sequence and check signature/transform consistency. `evidence/mock-validation.json` records mocked scenario outcomes. YAML validation needs PyYAML; it does not prove Windmill import/deployment. Windmill and AP live attachment: UNAVAILABLE in this session. Mock evidence is never certification.

Upstream format checked: https://www.windmill.dev/docs/openflow and existing WPCG treasury OpenFlow. Package navigation follows Platform AGENTS.md and Studio capability vocabulary. No new provider or database is introduced.

## Durable synthetic continuation (2026-10-14)

`design/durable_fixture.py` extends the existing kernel with an isolated local, fsync/atomic-replace register and serialized writer. This is a **MOCKED substitute for the Sheet/AP boundary**, not a new production store. The four Sheet tabs are preserved alongside an outbox. A pending outbox survives interruption and blocks further participant effects until reconciled. Exact replays return their receipt without a second mutation. A new invoice command is blocked once an invoice exists. Private typed upload receipts update insurance/logo to received, never accepted; row versions invalidate earlier approvals. Authentication is still a live gate: fixture actors are not authenticated users.

Founder checks, from this directory:

```sh
python3 -m unittest discover -s tests -p test_durable_fixture.py -v
python3 -m unittest discover -s tests -v
```

The full suite requires existing PyYAML. New fixture checks use only Python stdlib. Tests create and remove isolated temporary directories under `wpcg-vendor-synthetic-20261014`; no provider effects occur. The durable adapter is not wired into the original embedded Windmill flow: that flow remains the caller-carried mock. Google native request drafts and schema evidence are under `integrations/google-workspace/`; AP YAML remains a wrapper design, not a native AP export.

Rollback: revert this continuation commit only; remove an explicitly selected local synthetic namespace if retained. No shared runtime/configuration or external resource needs rollback. Never clear an unresolved live outbox to retry an effect.

The subsequent isolated Windmill commissioning is recorded in `evidence/REMOTE-RESUME.md`: three actual jobs executed the original mock at `u/gsagent2026/wpcg_vendor_mock_20261014`, with exact source readback and zero provider effects. Native AP 0.82.0 fixture templates are now in `integrations/activepieces/native/`; local shape/code checks pass, server import remains blocked on the existing authenticated authoring binding. These runtime results do not deploy or prove the local durable adapter.

## Current native review graph

The active isolated flow is now the small native review slice, not the historical eight-operation mock dispatcher. Use `tests/native-request.json`; see `evidence/NATIVE-REVIEW-CONTINUATION.md` for real pause/resume job IDs, the applied official skill, dependency lock, exact rollback and AP contract. XLS operations are explicit stubs; the approved branch stops at AWAITING_AP_BINDING. The historical kernel remains regression-only.
