# Assistant extras (copied from staging darkorchid, 12 Dec 2026)

These pieces were only on WPCG staging, in no repo. They are kept here so live is installed from the repo
(Gaurav's go-ahead, 12 Dec 2026: "install all three").

- `wp-content/mu-plugins/fx-wrapper.php` + `fx-wrapper/` (0.2.0): bounded `fx/v1` endpoints. **Writes**, for logged-in
  users with listing/event rights only: `POST listing/update`, `POST event/create`, `GET event/<id>`. Header still says
  "staging-only"; `event/create` has a hard-coded WPSC test path (`fx_source=wpsc`, key `m4-grand-final`).
- `wp-content/mu-plugins/agentic-wpcg/`: the retired P1 widget bundle (static files, no loader PHP). Nothing loads it.
- `fx_agent_role.json`: role "FX Agent" (posts, listings and events: read, edit, publish). No user holds it.

The assistant itself is not here: `fx-agentic-wpcg` is in `capabilities/agentic-web/community-assistant/plugin/` and
`agentify` is built from `capabilities/agentic-web/community-assistant/assistant.yaml` by the factory's
`build_assistant.py --env live` (kit astroblog@a65eb17).
