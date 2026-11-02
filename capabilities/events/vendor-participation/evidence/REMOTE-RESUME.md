# Vendor runtime continuation

Owner: this vendor appointed builder. PR22 branch: `design/wpcg-vendor-participation-20261014`. Source before this increment: `8c4f41ed8d09b82f871cb66ead55173b22678c9d`. Studio and onboarding are separate owners; no shared infrastructure changes.

Existing authenticated `wmill` profile (`hermes-workspace`, user `gsagent2026`) was usable without reading credentials. After a not-found check, the unchanged five-module mock was imported to `u/gsagent2026/wpcg_vendor_mock_20261014`. Module value and input schema matched exact readback. Flow version `0000000000000027`. Three real successful server jobs are recorded in `windmill-runtime-verification.json` with complete fixture outputs. They prove execution of the mock only. Approval is a returned fixture checkpoint, not authenticated native suspension/resumption. The local durable register adapter is not deployed; live Sheet master, outbox and receipt persistence remain unproven.

## Remote continuation without Mac state

1. Fetch PR22 and verify its current head and owner before edits. Read this receipt and `design/continuation.yaml`.
2. Run `python3 -m unittest discover -s tests -v` using Python with PyYAML; run `node tests/test_native_ap.cjs`. No new package is required by the provider fixture code.
3. On an authorised execution host with the existing Windmill profile, read `wmill flow get u/gsagent2026/wpcg_vendor_mock_20261014 --json`. Compare `value` and `schema` with `orchestration/windmill/vendor_participation.flow/flow.yaml`. Do not overwrite drift.
4. Optional bounded replay of a synthetic pending decision: `wmill flow run u/gsagent2026/wpcg_vendor_mock_20261014 -d @tests/request.json --silent`. This is a new runtime job with only mocked effects. Do not claim provider replay safety from caller-carried state.
5. Native AP fixture templates now exist under `integrations/activepieces/native/`. AP version 0.82.0 and schema 20 were resolved from public flags and official pinned source. Import only into newly created isolated draft flows through a verified existing authenticated authoring binding, then read back. No auth retries, new credentials or historical Studio probe token reuse.

## Remaining prerequisite

Exact blocked action: create/read back native AP draft flows in an authorised isolated project. No callable authenticated AP authoring surface or verified project/Google connection references is available to this task. Not attempted; no AP denial or uncertain effect in this increment. Runtime owner must expose that existing supported binding. Live provider proof additionally needs an approved private Drive parent with ACL readback, isolated Sheet ID/tabs, installed piece schemas and the deployed serialized Windmill writer/receipt mechanism. Do not infer deployed credentials from chat connectors.

## Scoped rollback

Stop invoking only `u/gsagent2026/wpcg_vendor_mock_20261014`; it has no schedule or provider integration. Archive/delete only that new path if cleanup is explicitly authorised, preserving job evidence. Revert only this source increment if needed. No Studio, onboarding, production Treasury/Class, AP activation or shared configuration changed.
