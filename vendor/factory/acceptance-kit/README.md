# Acceptance kit (the test factory)

The kit is how every FRACTEDGE delivery proves its site works. Tests are Gherkin feature files tagged with the
acceptance criteria (ACs) they prove, run on the shared VPS browser (FE-153; its setup lands in factory/vps/browser with platform PR 180).

Requested by the owner (Gaurav) on 18 Dec 2026. Kind: canonical structure. Tracked as P-FE-16 in `LINEAR-PENDING.md`.
It is the first increment of P-FE-4.

## Composed like the site

A delivery's tests are composed from the same layers as its site (DP-035). The delivery repo holds only its
composition, its own values and the features only it has.

| Layer | In the kit | Status | Proves |
| --- | --- | --- | --- |
| L0 base | `layers/base` | firm | The home page opens with a heading and fits a 390 px phone |
| L1 stack | `layers/stack/wordpress` | firm | The REST API and the core sitemap answer |
| L1 stack | `layers/stack/astro` | candidate | The sitemap index and robots.txt answer |
| L2 domain | `layers/domain/sports-club` | firm | Programs, timetable, fees, news and contact open |
| L2 domain | `layers/domain/community-group` | candidate | Events, news, join and contact open |
| L2 domain | `layers/domain/publication` | candidate | The home page leads to a post; the feed lists posts |
| L4 tool pack | `layers/pack/agentic-web` | candidate | The agent manifest is published and readable by other sites |
| L4 tool pack | `layers/pack/newsletter` | candidate | The sign-up form is on the page |
| L4 tool pack | `layers/pack/admin-mcp` | candidate | An assistant key opens only its admin MCP server and tools, previews before saving, pages lists (WPSC, 20 Dec); with one server per tenant, each role sees only its tenant's tools (WPCG/PNC, 22 Dec). Steps speak MCP over HTTP |
| L5 delivery | `tests/acceptance/` in the delivery repo | delivery | One broad test for each feature it proves |

**Harvest rule:** a layer is firm once two or more deliveries use it. Base, the WordPress stack and the sports-club
domain are firm. The rest stay candidates for now. The agentic-web pack (all three deliveries) and the newsletter
pack (WPCG and AutomationWorker) already meet the rule, so they are the next to firm up.

Layer names follow DP-035: the stack is the composition's `platform`, the domain its `archetype`, and a tool pack
an extension such as `newsletter`.

Each layer folder has `layer.yaml` (its criteria, default page paths and values), `features/` and, where it adds
words, `steps.mjs`. A domain layer gives page names (`the timetable page`) a default path, and a delivery's suite
overrides the path. That is what lets one feature serve every sports club.

## A delivery's suite

```
<delivery repo>/tests/acceptance/
  suite.yaml        # kit version, composition, targets, page paths and values, where the spec's ACs are
  features/*.feature  # the delivery's own features: one broad scenario per feature it proves
  reports/<target>/   # each run's results (JSON) and summary (Markdown); commit the live baseline
```

```yaml
kit: "0.1"                       # the kit major.minor this suite was written for
delivery: wpsc
composition: {stack: wordpress, domain: sports-club, packs: [agentic-web]}
targets: {live: https://example.org, staging: https://staging.example.org}
pages: {timetable: /schedules/}  # overrides the domain's default /timetable/
values: {agent_manifest: /path/to/agent-manifest.json}
acceptance_criteria: {file: ../../specs/website/L1.md, pattern: '^\| (AC-[0-9a-z]+) \|'}
```

## Tags

Every scenario carries, from its own tags or its feature's:

- `@kind:` one of unit, api, integration, ui-journey, visual, data-pack, content, agentic, smoke.
- `@tier:smoke`, `@tier:lean` or `@tier:full`. A run of a tier runs the tiers below it too.
- `@readonly` or `@writes`. A `@writes` scenario also names `@twin:<name>` for each third party it touches.
- `@cap:<capability>` and `@ac:<id>`: the capability and the acceptance criterion it proves.
- Optional `@targets:live+staging` when the check only makes sense on a real host (CORS headers, for example).

The layer is set from where the file lives, so it never needs a tag.

## Tiers

- **smoke:** the site is up. Minutes, any time, live included.
- **lean:** smoke plus one broad test per feature that proves it works. This is each delivery's default.
- **full:** everything, including slow and agentic checks. Run it only on a major production upgrade.

## Rules

- Runs on live only read. Writing scenarios never run on live, and run elsewhere only with `--allow-writes`.
- Third parties are tested on the factory's digital twins (`factory/twins`), never the real service. The twins run
  in-process today, so write journeys (newsletter sign-up, class booking) are tested at capability level, not
  through a site. TidyCal has no twin yet.
- Plugin-level checks are unit tests in the plugin's own folder (for example the sports-club plugin's PHP
  self-tests). The kit tests the site.
- Unit tests come first: the kit's own are in `tests/` (`npm test`), and CI runs them on every PR that touches
  the kit through `tests/test_kit.py`.
- Be gentle with shared hosts. Requests to one host start at least `request_gap_ms` apart across the whole run
  (500 ms by default), a link check follows at most `link_check_limit` links (20), and a page or request that
  answers 503 or 429 is retried once after a wait (its Retry-After, at most 15 s, or 5 s). A retry is noted on the
  scenario's `retries`; a second 503 fails the step, because a host that stays busy is a real result.
- An agentify WordPress site publishes one manifest for all its networks at
  `/wp-content/plugins/agentify/agent/agent-manifest.json`; a partner's network URL is that folder plus the
  network name. Suites set `agent_manifest` to that path and `agent_network` to the name, and a caller checks a
  partner with `the partner network "<network URL>" is published and other sites can read it`, which reads the
  manifest the way the runtime does.

## Running it on the VPS

The kit runs from the platform checkout and connects to the shared browser server, so delivery repos install
nothing. Once per checkout:

```bash
cd ~/fractedge/capabilities/engineering/acceptance-kit && npm ci
```

Then, for a delivery:

```bash
source ~/.config/fractedge/browser.env          # FRACTEDGE_PW_WS_ENDPOINT and CHROME
node ~/fractedge/capabilities/engineering/acceptance-kit/run.mjs \
  --suite ~/src/wpsc-delivery/tests/acceptance/suite.yaml --target live --tier lean
```

Add `--dry-run` to check the suite without touching the site: every step must have a definition and every tag
must be valid. The AutomationWorker suite also runs the Agentic Web Challenge's checker from
`AGENTIC_WEB_DIR` (default `~/src/agentic-web`).

Exit codes: 0 green, 1 red (a failure or an undefined step), 2 a suite error, 3 partial (some scenarios need a
browser or tool that wasn't there). Without a browser, browser steps are reported not run, never passed.

## Results

Each run writes `reports/<target>/<tier>.json` (schema `schema/results.schema.json`) and a Markdown summary next
to it. The JSON has the verdict, a count per status, every scenario with its layer, kind, ACs and reason, and how
many of the spec's ACs have a test. The dashboard reads only this file.
