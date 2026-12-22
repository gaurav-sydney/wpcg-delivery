// Plan and run a composed suite against one target. HTTP steps run anywhere; browser steps need the shared VPS
// browser server (FRACTEDGE_PW_WS_ENDPOINT) or a local Chromium (CHROME); without one they are reported
// not_run, never passed. Writing scenarios never run on live, and run elsewhere only with allowWrites.
import { inTier } from "./tags.mjs";

export const RESULTS_SCHEMA = "fractedge.acceptance.results/1";

/** Thrown by a step that cannot run here (no browser, no tool); the scenario is reported not_run. */
export class NotRun extends Error {}

function matchStep(steps, text) {
  const hits = [];
  for (const def of steps) {
    const m = text.match(def.pattern);
    if (m) hits.push({ def, args: m.slice(1) });
  }
  return hits;
}

/**
 * Work out what a run would do, without touching any site.
 *
 * :param loaded: the result of loadSuite.
 * :param options: {target, tier, allowWrites}
 * :return: [{scenario, status, reason, matched: [{step, def, args}]}] for scenarios in the tier.
 */
export function plan(loaded, { target, tier, allowWrites = false }) {
  const out = [];
  for (const scenario of loaded.scenarios) {
    if (!scenario.tier || !inTier(scenario.tier, tier)) continue;
    const entry = { scenario, status: "planned", reason: null, matched: [] };
    for (const step of scenario.steps) {
      const hits = matchStep(loaded.steps, step.text);
      if (hits.length !== 1) {
        entry.status = "undefined";
        entry.reason = hits.length ? `"${step.text}" matches ${hits.length} step definitions`
          : `no step definition for "${step.text}"`;
        break;
      }
      entry.matched.push({ step, ...hits[0] });
    }
    if (entry.status === "planned") {
      if (scenario.targets && !scenario.targets.includes(target)) {
        entry.status = "skipped";
        entry.reason = `runs only on ${scenario.targets.join(" and ")}`;
      } else if (scenario.access === "writes" && target === "live") {
        entry.status = "skipped";
        entry.reason = "writing scenarios never run on live";
      } else if (scenario.access === "writes" && !allowWrites) {
        entry.status = "skipped";
        entry.reason = "writing scenario: run with --allow-writes on staging";
      }
    }
    out.push(entry);
  }
  return out;
}

/** Statuses that mean the host is busy or throttling: a step retries these once after a wait. */
const RETRY_STATUSES = new Set([429, 503]);
const RETRY_WAIT_MS = 5000;
const sleep = (ms) => new Promise((resolve) => setTimeout(resolve, ms));

/**
 * One pacer per run: requests to the same host start at least gapMs apart, so link checks and back-to-back
 * scenarios don't trip a shared host's rate limit (Hostinger answers 503 when pushed).
 */
export function makePacer(gapMs) {
  const next = new Map();
  return async (url) => {
    const host = new URL(url).host;
    const now = Date.now();
    const at = Math.max(now, next.get(host) ?? 0);
    next.set(host, at + gapMs);
    if (at > now) await sleep(at - now);
  };
}

function makeContext(loaded, baseUrl, browser, options, pacer) {
  let context = null;
  let page = null;
  const ctx = {
    target: options.target,
    baseUrl,
    values: loaded.values,
    timeoutMs: options.timeoutMs ?? 20000,
    hasBrowser: Boolean(browser),
    url(pathOrUrl) {
      return new URL(pathOrUrl, baseUrl).href;
    },
    pagePath(name) {
      const p = loaded.values.pages[name];
      if (!p) throw new Error(`no page named "${name}" in the suite or its layers`);
      return p;
    },
    retries: [],
    /** Wait for this host's turn: requests to one host are spaced request_gap_ms apart across the whole run. */
    pace: (url) => pacer(url),
    /**
     * Call send() once; if the site answers 503 or 429 (a host throttling us), wait and call it once more.
     * :param url: the address, for pacing and the retry note.
     * :param send: async () => {status, retryAfter}.
     */
    async withRetry(url, send) {
      await pacer(url);
      const first = await send();
      if (!RETRY_STATUSES.has(first.status)) return first.value;
      const after = Number(first.retryAfter);
      await sleep(Number.isFinite(after) && after > 0 ? Math.min(after, 15) * 1000 : RETRY_WAIT_MS);
      await pacer(url);
      const second = await send();
      ctx.retries.push(`${url} answered ${first.status}, then ${second.status} on one retry`);
      return second.value;
    },
    async fetch(pathOrUrl, init = {}) {
      const url = ctx.url(pathOrUrl);
      const headers = { "user-agent": "fractedge-acceptance-kit", ...(init.headers ?? {}) };
      return ctx.withRetry(url, async () => {
        const r = await fetch(url, { redirect: "manual", ...init, headers, signal: AbortSignal.timeout(ctx.timeoutMs) });
        return { status: r.status, retryAfter: r.headers.get("retry-after"), value: r };
      });
    },
    async page() {
      if (!browser) throw new NotRun("needs a browser: none here (set FRACTEDGE_PW_WS_ENDPOINT or CHROME)");
      if (!page) {
        context = await browser.newContext({ viewport: { width: 1280, height: 900 } });
        page = await context.newPage();
        page.setDefaultTimeout(ctx.timeoutMs);
      }
      return page;
    },
    get currentPage() {
      return page;
    },
    async close() {
      if (context) await context.close().catch(() => {});
      context = null;
      page = null;
    },
  };
  return ctx;
}

/**
 * Run a planned suite.
 *
 * :param loaded: the result of loadSuite.
 * :param options: {target, tier, allowWrites, dryRun, browser, browserLabel, timeoutMs}
 * :return: the results document (see schema/results.schema.json).
 */
export async function run(loaded, options) {
  const { target, tier } = options;
  const baseUrl = loaded.suite.targets?.[target];
  if (!baseUrl) throw new Error(`suite.yaml has no target "${target}" (it has ${Object.keys(loaded.suite.targets ?? {}).join(", ")})`);
  const started = new Date();
  const planned = plan(loaded, options);
  const pacer = makePacer(options.requestGapMs ?? Number(loaded.values.request_gap_ms ?? 500));
  const scenarios = [];
  for (const entry of planned) {
    const s = entry.scenario;
    const result = {
      id: s.id, name: s.name, feature: s.feature, layer: s.layer, kind: s.kind, capabilities: s.capabilities,
      acs: s.acs, tier: s.tier, access: s.access, twins: s.twins, status: entry.status, reason: entry.reason,
      duration_ms: 0, steps: [],
    };
    scenarios.push(result);
    if (entry.status !== "planned" || options.dryRun) {
      result.steps = s.steps.map((step) => ({ keyword: step.keyword, text: step.text, status: entry.status === "planned" ? "planned" : "skipped" }));
      continue;
    }
    const ctx = makeContext(loaded, baseUrl, options.browser, options, pacer);
    const t0 = Date.now();
    result.status = "passed";
    for (const { step, def, args } of entry.matched) {
      const row = { keyword: step.keyword, text: step.text, status: "passed" };
      result.steps.push(row);
      if (result.status !== "passed") { row.status = "skipped"; continue; }
      try {
        if (def.needs === "browser" && !ctx.hasBrowser) throw new NotRun("needs a browser: none here (set FRACTEDGE_PW_WS_ENDPOINT or CHROME)");
        await def.run(ctx, ...args);
      } catch (e) {
        if (e instanceof NotRun) {
          row.status = "not_run";
          result.status = "not_run";
          result.reason = e.message;
        } else {
          row.status = "failed";
          row.error = String(e.message ?? e).slice(0, 600);
          result.status = "failed";
          result.reason = `${step.keyword} ${step.text}: ${row.error}`;
        }
      }
    }
    await ctx.close();
    if (ctx.retries.length) result.retries = ctx.retries;
    result.duration_ms = Date.now() - t0;
  }
  const count = (status) => scenarios.filter((r) => r.status === status).length;
  const summary = Object.fromEntries(["passed", "failed", "not_run", "skipped", "undefined", "planned"].map((k) => [k, count(k)]));
  const covered = [...new Set(scenarios.flatMap((r) => r.acs))];
  return {
    schema: RESULTS_SCHEMA,
    kit_version: loaded.kit.version,
    delivery: loaded.suite.delivery,
    composition: loaded.suite.composition,
    layers: loaded.layers.map((l) => ({ layer: `${l.level}:${l.name}`, status: l.status })),
    target,
    base_url: baseUrl,
    tier,
    mode: options.dryRun ? "dry-run" : "run",
    browser: options.browserLabel ?? "none",
    started_at: started.toISOString(),
    finished_at: new Date().toISOString(),
    verdict: summary.failed || summary.undefined ? "red" : (summary.passed && !summary.not_run ? "green" : (summary.passed ? "partial" : "not-run")),
    summary,
    ac_coverage: options.specAcs ? {
      in_spec: options.specAcs.length,
      tested: options.specAcs.filter((id) => covered.includes(id)),
      untested: options.specAcs.filter((id) => !covered.includes(id)),
    } : null,
    scenarios,
  };
}

/** A short Markdown summary of a results document. */
export function renderMarkdown(results) {
  const icon = { passed: "PASS", failed: "FAIL", not_run: "NOT RUN", skipped: "SKIP", undefined: "UNDEFINED", planned: "PLANNED" };
  const s = results.summary;
  const lines = [
    `# Acceptance run: ${results.delivery} on ${results.target} (${results.tier})`,
    "",
    `Verdict **${results.verdict}**: ${s.passed} passed, ${s.failed} failed, ${s.not_run} not run, ${s.skipped} skipped` +
      (s.undefined ? `, ${s.undefined} undefined` : "") + (s.planned ? `, ${s.planned} planned` : "") + ".",
    "",
    `Kit ${results.kit_version}, ${results.mode}, browser: ${results.browser}, ${results.base_url}, ${results.started_at}.`,
    "",
    "| Result | Scenario | Layer | Kind | AC | Why |",
    "| --- | --- | --- | --- | --- | --- |",
    ...results.scenarios.map((r) => `| ${icon[r.status]} | ${r.name} | ${r.layer} | ${r.kind} | ${r.acs.join(" ")} | ${(r.reason ?? "").replace(/\|/g, "/").replace(/\n/g, " ")} |`),
  ];
  const retried = results.scenarios.filter((r) => r.retries?.length);
  if (retried.length) {
    lines.push("", "Retried once because the host was busy (503 or 429):", "",
      ...retried.flatMap((r) => r.retries.map((line) => `- ${r.name}: ${line}`)));
  }
  if (results.ac_coverage) {
    const c = results.ac_coverage;
    lines.push("", `Spec ACs with a test in this tier: ${c.tested.length} of ${c.in_spec}.` +
      (c.untested.length ? ` Not tested here: ${c.untested.join(", ")}.` : ""));
  }
  return lines.join("\n") + "\n";
}
