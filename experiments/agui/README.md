# AG-UI agent trial (P-WPCG-7, experiment)

One agent, two surfaces. A browser-side agent speaks AG-UI events; the WPCG website's chat widget and the WPCG
app's Ask screen both read those events and draw them with the chatbot's own card set (the "OpenUI" components in
`fx-agentic-wpcg/assistant/components/components.js`). WPCG STAGING only.

Requested by Gaurav (owner), 18 Dec 2026, in his words: "WPCG already has a chatbot, and I try to build it over
OpenUI. How the experience would differ if AGUI and OpenUI both are built into that chatbot. Can we give it a quick
try?", "Can this experiment be tested on both PWA and the chatbot? Can this work on both the experience layer
simultaneously?", then "Yes, try it on staging".

Experimental: not in the PRD or the feature register until it works, is tested and Gaurav verifies it (his rule).

## Try it

- **Website chat:** https://darkorchid-swallow-433462.hostingersite.com/?agui=open (or open "Ask WPCG" on any page
  and pick the **Agent trial** tab). On an event page the agent knows which event you have open.
- **App:** https://darkorchid-swallow-433462.hostingersite.com/app/ then **Ask**, then **Agent trial** (`/app/?agui`
  opens it straight away). Open an event first and the agent knows which one.
- **Key:** paste your own AI key (Anthropic tested; OpenAI, OpenRouter, Google and Groq keys are recognised but not
  tried from a browser), or press **Try the demo (no AI)** for a scripted run that needs no key. With "Remember on
  this device" the website chat and the app share the key, as they are the same site.
- Open **AG-UI events** under the chat to see the raw event stream of each run.

## What it shows

| AG-UI piece | What you see |
|---|---|
| Streamed text (`TEXT_MESSAGE_*`) | The reply types in as it arrives. |
| Tool calls (`TOOL_CALL_*`) | A progress row per tool ("Checking this week's events"), ticked when done. |
| Generative UI (`show_cards` tool) | Event and business cards from the chatbot's component set, checked against the index. |
| Shared state (`STATE_SNAPSHOT`/`STATE_DELTA`) | The page or app screen you have open, and which cards are showing. |
| Human in the loop (`RUN_FINISHED` interrupt, then `resume`) | A Yes / Not now card before any form opens (join, newsletter, volunteer, list a business, share a deal, enquiry). |

## How it's built

- `src/` is the one agent module: `events.js` (AG-UI event types and a thread store), `agent.js` (the run loop as an
  async generator of AG-UI events), `llm.js` (OpenAI-compatible streaming for the visitor's key), `tools.js` (read-only
  tools over the WPCG index), `demo.js` (scripted model), `chat.js` + `chat.css` (the one chat view both surfaces
  mount) and `site-mount.js` (adds the tab to the site's chat widget).
- `wordpress/mu-plugins/fx-agui-trial.php` serves those files and `GET /wp-json/fx-agui-trial/v1/config?surface=site|app`
  (which index to read, today's date, the chatbot's form endpoints). It runs only on the staging host.
- The app: `experiments/pwa/app/web/src/agent/AgentTrial.tsx` and a third tab in `screens/Ask.tsx`. Event, business
  and deal screens record what is open (`Detail.tsx`).
- No new server runtime. The key stays in the visitor's browser and goes only to that provider. Reads use the
  existing indexes (`fx-agentic-wpcg` for the site, the app's `/app/api/index` for the app). Forms post to the
  chatbot's existing endpoints, and only after the visitor's Yes and their own press of the form's button.

## Acceptance criteria

Run `npm install && npm test` in this folder. Every event is checked against `@ag-ui/core` 1.0.5's schemas.

- **AGUI-1:** a run is a valid AG-UI run, from RUN_STARTED to RUN_FINISHED.
- **AGUI-2:** tool calls stream with a progress label the surfaces can show.
- **AGUI-3:** cards are the chatbot's own components, validated against the index, and recorded in shared state; an
  unknown id is dropped.
- **AGUI-4:** text streams as START, CONTENT, END for one message.
- **AGUI-5:** opening the join form pauses the run (interrupt); nothing opens before Yes; Yes resumes it.
- **AGUI-6:** Not now cancels the action and the agent says so.
- **AGUI-7:** the page the visitor has open is shared state; "Is this event free?" is answered about that event.
- **AGUI-8:** the same agent gives the same events on the site and in the app.
- **AGUI-9:** keys are recognised by provider; the demo needs none.
- **AGUI-10:** a provider's streamed tool call and text become AG-UI events, with the key sent only to that provider.
- **AGUI-11:** member deals are current ones (the home page's when the index has them, else offers not yet ended).

Hosting caches these files for a week, so the build stamps every import with a hash of the source and the plugin adds a hash of the deployed files to every address (`fx_agui_trial_build()`); the app takes `chatUrl` from the config.

Checked by hand on staging, 18 Dec 2026, in demo mode: the site widget on the Twilight Christmas Market page (focus
line, "What's on this week?" with progress and a card, "I'd like to join WPCG" with the Yes card and the plan cards),
and the app's Ask screen after opening the same event (focus line, "Any member deals?").

## Undo (staging)

- Site and app trial: delete `wp-content/mu-plugins/fx-agui-trial.php` and `wp-content/mu-plugins/fx-agui-trial/`.
  The app's Agent trial tab then says the trial isn't on this site.
- App build: the app files before this trial are kept on the server in `~/wpcg-x1/agui/prev-stg/` (`wpcg-app/` and
  `wpcg-app.php`); copy them back over `wp-content/mu-plugins/`. Then `wp litespeed-purge all`.

## Known limits

- Not tried with a real AI key yet; only the demo and a mocked provider stream (AGUI-10) have run.
- Calling the provider straight from the browser is checked for Anthropic only (it allows it with its
  browser-access header). Other providers may refuse browser calls.
- The agent reads the search index, which can lag the site by up to a rebuild.
- If the app is redeployed to staging from a branch without this work, the app's Agent trial tab goes; the website
  chat's tab stays, as it is a separate plugin.
