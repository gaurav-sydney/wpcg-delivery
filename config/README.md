# WPCG module bindings and overrides

This is the client configuration home; it is not a fork of reusable module code. `defaults.json` is client-level config, `dev.json`, `qa.json`, `prod.json` are client/environment overrides. `../overrides/` holds declared replacement files. `build/configuration.py` now checks the manifest and declared file overrides. This is a read-only resolved plan, not an activated runtime configuration. These are placeholders only, not active runtime bindings.
