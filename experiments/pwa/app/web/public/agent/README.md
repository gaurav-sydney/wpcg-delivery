# The app's agent (X1, experimental, not in the PRD)

The Ask tab's **Agent** mode loads this folder. It runs in the visitor's browser on their own AI key.

- `runtime/` is the agentic-web browser runtime, copied unchanged from the AutomationWorker site
  (gaurav-sydney/astroblog `public/runtime`, commit 187ac8c). Only `generated/agent-runner.bundle.js` is left out:
  it is for the LangChain loop, which a static site never uses.
- `bridge/action-bridge.html` is copied from the same place. This app shares no actions with other sites
  (`bridge/agent-manifest.json` lists none).
- `agent-manifest.json` lets the agent contact only the WPCG and WPSC **staging** agents, after the visitor agrees on a
  consent card each time (or "always" for the visit).
- `wpcg_app_assistant.network.json` is the agent's instructions, built on the AutomationWorker network's rules.
- `site-actions.js` holds the app's own tools: search WPCG's index (`site-search.js`, copied at build from the
  website assistant plugin), show cards, save, follow topics, calendar and share. Saved items and topics stay in the
  phone's storage.

Partner sign-ups (WPCG newsletter) and enquiries (WPSC) open the partner's own window, where the visitor types their
details. For that to work, each staging agent's `agentify.json` lists this app's origin under the write's `callers`
and `test_tag.callers` (added 18 Dec 2026; backups `agentify.json.bak-20261218`). Remove that line to undo.
