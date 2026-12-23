# Interest to publish (one capability, entry points by configuration)

Epic #39. Someone offers WPCG something; the committee votes; approved items are published by their type's action and
rejected ones stay private. The engine is the WPCG approvals engine (draft PR 6, landing on main in #41); the
community-ops contract wraps it for every surface (app, assistant, MCP).

| File | What it is |
|---|---|
| `entry-points.yaml` | One row per type: who may send it, what approval does, where its media goes, whether a terms box is needed |
| `process.yaml` | The process as an ExecutableProcess (validated against FRACTEDGE-platform `model/process.py`); Windmill is a projection |
| `fixtures/` | Approved and rejected event-photo runs, for the twin and later the engine |
| `tests/verify_entry_points.py` | AC-I1: every contract type is an entry point, every entry point delegates to the one engine |

**Event photos (Memogram MVP)** is the first entry point added this way: `who: signed_in`, `publish: gallery`,
`media: private`, `terms: true`. What the engine needs (story #41): one more `who` value (`signed_in`) in its eligibility
check, the `gallery` publish action, and a media port (local / Google Drive / S3 or R2) behind it.

Factory requests (not done here, per the lane rules): the workflow factory has no step kind for a WordPress ability, so
`process.yaml` can't be built to Windmill yet; the app kit has no photo picker component (the mock composes one from kit
parts and marks it as a harvest candidate).
