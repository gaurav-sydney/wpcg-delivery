# Connection-free native request drafts

These JSON bodies use the official Sheets v4 `Spreadsheet` and Drive v3 `File` schemas. They are native API request bodies, **not AP exports, remote drafts, or run evidence**. No request has been submitted.

- `create-register.request.json`: body for Sheets `spreadsheets.create`, with Participants, Events, Activity and Content.
- `create-private-folder.request.json`: body for Drive `files.create`. Deliberately contains no permissions mutation or parent. Before use, resolve an approved isolated private parent and verify its inherited permissions; absence of public permission in the body is not proof of private access. Participant upload authorization needs an approved scoped ingress; never share compliance documents publicly.
- XLSX export uses Drive `files.export` with MIME `application/vnd.openxmlformats-officedocument.spreadsheetml.sheet`; requires the created spreadsheet ID and a deployed authorized connection. No XLSX export has been performed.

Official schemas read 2026-10-14:
https://sheets.googleapis.com/$discovery/rest?version=v4
https://www.googleapis.com/discovery/v1/apis/drive/v3/rest

Google Sheets does not supply atomic compare-and-swap through `values.batchUpdate`. A live adapter must use the single Windmill writer, re-read stable event/participant IDs and row_version under serialization, persist the outbox before effects and receipts afterward. This fixture does not solve concurrent manual Sheet edits. That boundary must be proven before activation. Use RAW input for untrusted participant text to prevent formula interpretation.

AP attachment is blocked: no callable AP tools, no verified project-scoped authoring binding, and no approved Drive/Sheets connection references available to deployed AP. Historical project IDs and Studio probe tokens are not authority. Next action: runtime owner supplies the supported existing authoring binding, installed piece schemas/versions, project ID and Google connection references; create and read back disabled synthetic drafts only. Do not log in, mint credentials, activate or use this chat's connectors as deployment credentials.
