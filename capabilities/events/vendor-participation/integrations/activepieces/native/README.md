# AP 0.82.0 native fixture drafts

`create_upload_folder.json` and `read_register.json` are native JSON import templates with `flows`, schemaVersion `20`, EMPTY triggers and CODE actions. They were built against official source matching the installed server's public version flag, not guessed piece schemas. `source-evidence.json` records exact source URLs and hashes.

They are local, import-shaped, unpublished draft artefacts. **Server import is untested; no remote AP draft exists.** Empty invalid triggers intentionally prevent publishing; there are no provider pieces, connection references, network calls or package dependencies. The code validates exact synthetic scope and emits MOCKED output. These two bounded seams do not implement live folder creation, row persistence, authentication or idempotency. The existing YAML wrapper specifications are unchanged and remain non-importable design documents.

Run `python3 integrations/activepieces/native/build_drafts.py` and `node tests/test_native_ap.cjs` from the capability root. Checks exercise the fixture, wrong participant and nonfixture authority for each draft, plus the import envelope and code-step fields. They do not claim the installed server's complete Zod validation or import acceptance.

Next: with the existing authenticated AP authoring binding, create two new isolated flows, import these templates and read back their draft state. Do not import over an existing business flow, publish or activate. Then discover installed Drive/Sheets piece versions, action properties and approved connections before replacing the MOCKED steps. AP auto-enables flows on publish in this environment; publishing is prohibited. Keep durable claims and approval decisions in Windmill, and private compliance documents outside public folders.
