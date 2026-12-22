// Unit tests for the kit itself: the Gherkin reader, the tag rules, composition, the writes guard, and a real
// HTTP run against a local server. Browser steps are checked to report not_run when no browser is given.
import assert from "node:assert/strict";
import fs from "node:fs";
import http from "node:http";
import os from "node:os";
import path from "node:path";
import { test } from "node:test";
import { fileURLToPath } from "node:url";

import { GherkinError, parseFeature } from "../lib/gherkin.mjs";
import { makePacer, plan, run } from "../lib/runner.mjs";
import { manifestForNetwork, steps as agenticSteps } from "../layers/pack/agentic-web/steps.mjs";
import { KIT_DIR, loadSuite, specAcs } from "../lib/suite.mjs";
import { inTier, readTags } from "../lib/tags.mjs";

const HERE = path.dirname(fileURLToPath(import.meta.url));
const EXAMPLE = path.join(HERE, "fixtures/example/suite.yaml");
const DELIVERY = { level: "delivery", name: "x" };

test("reads a feature with background, tags and And steps", () => {
  const f = parseFeature(`@cap:a
Feature: F
  Some words.
  Background:
    Given I open "/"
  @kind:api @tier:lean
  Scenario: S
    Then "/a" answers 200
    And "/b" answers 200
`, "f.feature");
  assert.equal(f.name, "F");
  assert.deepEqual(f.tags, ["cap:a"]);
  assert.equal(f.background.length, 1);
  assert.deepEqual(f.scenarios[0].tags, ["kind:api", "tier:lean"]);
  assert.deepEqual(f.scenarios[0].steps.map((s) => s.keyword), ["Then", "Then"]);
});

test("refuses outlines, tables and stray text with the line number", () => {
  assert.throws(() => parseFeature("Feature: F\n  Scenario Outline: O\n", "x.feature"), /x.feature:2: Scenario Outline/);
  assert.throws(() => parseFeature("Feature: F\n  Scenario: S\n    Given I open \"/\"\n    | a |\n", "x.feature"), GherkinError);
  assert.throws(() => parseFeature("Feature: F\n  Scenario: S\n    Given I open \"/\"\n    something else\n", "x.feature"), /not a step/);
  assert.throws(() => parseFeature("Feature: F\n", "x.feature"), /no scenarios/);
});

test("every scenario needs kind, tier, access, a capability and an AC", () => {
  const { errors } = readTags([], ["kind:api"], DELIVERY);
  assert.ok(errors.some((e) => e.includes("@tier:")));
  assert.ok(errors.some((e) => e.includes("@readonly")));
  assert.ok(errors.some((e) => e.includes("@cap:")));
  assert.ok(errors.some((e) => e.includes("@ac:")));
  assert.deepEqual(readTags(["cap:web", "readonly"], ["kind:api", "tier:lean", "ac:AC-1"], DELIVERY).errors, []);
});

test("rejects unknown kinds, a wrong layer tag and a writing scenario with no twin", () => {
  assert.match(readTags(["cap:a", "readonly"], ["kind:speed", "tier:lean", "ac:X"], DELIVERY).errors.join(), /kind must be one of/);
  assert.match(readTags(["cap:a", "readonly", "layer:base"], ["kind:api", "tier:lean", "ac:X"], DELIVERY).errors.join(), /file lives in layer/);
  assert.match(readTags(["cap:a", "writes"], ["kind:api", "tier:lean", "ac:X"], DELIVERY).errors.join(), /@twin:/);
});

test("scenario tags of a family replace the feature's", () => {
  const { fields } = readTags(["cap:a", "ac:F-1", "readonly"], ["kind:api", "tier:lean", "cap:b", "ac:AC-2"], DELIVERY);
  assert.deepEqual(fields.capabilities, ["b"]);
  assert.deepEqual(fields.acs, ["AC-2"]);
  assert.equal(fields.layer, "delivery:x");
});

test("tiers nest: smoke inside lean inside full", () => {
  assert.ok(inTier("smoke", "lean"));
  assert.ok(inTier("lean", "full"));
  assert.ok(!inTier("full", "lean"));
});

test("composes base, stack, domain, pack and delivery, with delivery values last", async () => {
  const loaded = await loadSuite(EXAMPLE);
  assert.deepEqual(loaded.errors, []);
  assert.deepEqual(loaded.layers.map((l) => `${l.level}:${l.name}`),
    ["base:base", "stack:wordpress", "domain:sports-club", "pack:agentic-web", "delivery:example"]);
  assert.equal(loaded.values.pages.timetable, "/schedules/");   // the delivery overrides the domain's /timetable/
  assert.equal(loaded.values.pages.programs, "/programs/");     // the domain's default stays
  assert.equal(loaded.values.agent_manifest, "/agent/agent-manifest.json");
  assert.ok(loaded.scenarios.some((s) => s.layer === "base:base"));
  assert.ok(loaded.scenarios.some((s) => s.layer === "domain:sports-club"));
  assert.deepEqual(specAcs(loaded), ["AC-1", "AC-2", "AC-3"]);
});

test("every kit layer's features use only defined steps and valid tags", async () => {
  // A suite that composes every layer the kit has.
  const dir = fs.mkdtempSync(path.join(os.tmpdir(), "kit-all-"));
  const file = path.join(dir, "suite.yaml");
  for (const [stack, domain] of [["wordpress", "sports-club"], ["wordpress", "community-group"], ["astro", "publication"]]) {
    fs.writeFileSync(file, `kit: "0.1"\ndelivery: all\ncomposition: {stack: ${stack}, domain: ${domain}, packs: [agentic-web, newsletter]}\ntargets: {live: http://127.0.0.1:1}\n`);
    const loaded = await loadSuite(file);
    assert.deepEqual(loaded.errors, []);
    const undefinedSteps = plan(loaded, { target: "live", tier: "full" }).filter((e) => e.status === "undefined");
    assert.deepEqual(undefinedSteps.map((e) => e.reason), []);
  }
});

test("a suite pinned to another kit version is refused", async () => {
  const dir = fs.mkdtempSync(path.join(os.tmpdir(), "kit-pin-"));
  const file = path.join(dir, "suite.yaml");
  fs.writeFileSync(file, "kit: \"9.9\"\ndelivery: x\ncomposition: {}\ntargets: {live: http://127.0.0.1:1}\n");
  const loaded = await loadSuite(file);
  assert.match(loaded.errors.join(), /pins kit 9.9/);
});

test("writing scenarios never run on live, and need --allow-writes elsewhere", async () => {
  const loaded = await loadSuite(EXAMPLE);
  const find = (entries) => entries.find((e) => e.scenario.name === "A writing check");
  assert.match(find(plan(loaded, { target: "live", tier: "lean" })).reason, /never run on live/);
  assert.match(find(plan(loaded, { target: "staging", tier: "lean" })).reason, /--allow-writes/);
  assert.equal(find(plan(loaded, { target: "staging", tier: "lean", allowWrites: true })).status, "planned");
});

test("a run checks HTTP steps for real and reports browser steps not_run without a browser", async () => {
  const server = http.createServer((req, res) => {
    if (req.url === "/privacy/") return res.writeHead(200).end("ok");
    if (req.url === "/?author=1") return res.writeHead(301, { location: "/" }).end();
    if (req.url === "/wp-json/") return res.writeHead(200, { "content-type": "application/json" }).end(JSON.stringify({ namespaces: ["wp/v2"] }));
    if (req.url === "/wp-sitemap.xml") return res.writeHead(404).end();
    if (req.url === "/agent/agent-manifest.json") {
      return res.writeHead(200, { "access-control-allow-origin": "*" })
        .end(JSON.stringify({ networks: [{ name: "n", front_man: "f", hocon: "./n.hocon" }] }));
    }
    res.writeHead(404).end();
  });
  await new Promise((r) => server.listen(0, "127.0.0.1", r));
  try {
    const loaded = await loadSuite(EXAMPLE);
    loaded.suite.targets.live = `http://127.0.0.1:${server.address().port}`;
    const results = await run(loaded, { target: "live", tier: "lean", browser: null, requestGapMs: 0, specAcs: specAcs(loaded) });
    const by = Object.fromEntries(results.scenarios.map((s) => [s.name, s]));
    assert.equal(by["The privacy page answers"].status, "passed");
    assert.equal(by["Old author links go home"].status, "passed");
    assert.equal(by["The REST API answers"].status, "passed");
    assert.equal(by["The sitemap index answers"].status, "failed");
    assert.match(by["The sitemap index answers"].reason, /answered 404/);
    assert.equal(by["The agent manifest is published"].status, "passed");
    assert.equal(by["Other sites can read the agent manifest"].status, "passed");
    assert.equal(by["The home page opens with a heading"].status, "not_run");
    assert.equal(by["A writing check"].status, "skipped");
    assert.ok(!("Only in a full run" in by));
    assert.equal(results.verdict, "red");
    assert.deepEqual(results.ac_coverage.untested, ["AC-3"]);
    assert.equal(results.schema, "fractedge.acceptance.results/1");
  } finally {
    server.close();
  }
});

test("the kit folder holds a results schema and a kit.yaml with this version", () => {
  const schema = JSON.parse(fs.readFileSync(path.join(KIT_DIR, "schema/results.schema.json"), "utf8"));
  assert.equal(schema.$id, "fractedge.acceptance.results/1");
  const pkg = JSON.parse(fs.readFileSync(path.join(KIT_DIR, "package.json"), "utf8"));
  assert.match(fs.readFileSync(path.join(KIT_DIR, "kit.yaml"), "utf8"), new RegExp(`version: ${pkg.version}`));
});

test("requests to one host are spaced apart; other hosts don't wait", async () => {
  const pace = makePacer(60);
  const t0 = Date.now();
  await pace("http://a.example/1");
  await pace("http://b.example/1");
  const t1 = Date.now();
  await pace("http://a.example/2");
  await pace("http://a.example/3");
  const t2 = Date.now();
  assert.ok(t1 - t0 < 40, `a second host waited ${t1 - t0} ms`);
  assert.ok(t2 - t0 >= 110, `three requests to one host took only ${t2 - t0} ms`);
});

test("a 503 is retried once and noted; a second 503 fails the step", async () => {
  const hits = {};
  const server = http.createServer((req, res) => {
    hits[req.url] = (hits[req.url] ?? 0) + 1;
    if (req.url === "/busy-once" && hits[req.url] === 1) return res.writeHead(503, { "retry-after": "1" }).end();
    if (req.url === "/always-busy") return res.writeHead(503, { "retry-after": "1" }).end();
    res.writeHead(200).end("ok");
  });
  await new Promise((r) => server.listen(0, "127.0.0.1", r));
  try {
    const base = `http://127.0.0.1:${server.address().port}`;
    const loaded = await loadSuite(EXAMPLE);
    loaded.suite.targets.live = base;
    const one = (name, p) => ({ id: `t:${name}`, name, feature: "t", layer: "delivery:t", kind: "api", capabilities: ["t"],
      acs: ["AC-1"], tier: "lean", access: "readonly", twins: [], targets: null, steps: [{ keyword: "Then", text: `"${p}" answers` }] });
    loaded.scenarios = [one("Busy once", "/busy-once"), one("Always busy", "/always-busy")];
    const results = await run(loaded, { target: "live", tier: "lean", browser: null, requestGapMs: 0 });
    const by = Object.fromEntries(results.scenarios.map((s) => [s.name, s]));
    assert.equal(by["Busy once"].status, "passed");
    assert.match(by["Busy once"].retries[0], /answered 503, then 200 on one retry/);
    assert.equal(by["Always busy"].status, "failed");
    assert.match(by["Always busy"].reason, /answered 503/);
    assert.equal(hits["/always-busy"], 2);
  } finally {
    server.close();
  }
});

test("a partner network URL is checked at the manifest the runtime reads, and a 404 never passes CORS", async () => {
  assert.deepEqual(manifestForNetwork("https://club.example/wp-content/plugins/agentify/agent/club_agent"),
    { name: "club_agent", manifest: "https://club.example/wp-content/plugins/agentify/agent/agent-manifest.json" });
  const server = http.createServer((req, res) => {
    const cors = { "access-control-allow-origin": "*" };
    if (req.url === "/agentify/agent/agent-manifest.json") {
      return res.writeHead(200, cors).end(JSON.stringify({ networks: [{ name: "club_agent", front_man: "f", hocon: "./c.json" }] }));
    }
    res.writeHead(404, cors).end("not found");
  });
  await new Promise((r) => server.listen(0, "127.0.0.1", r));
  try {
    const base = `http://127.0.0.1:${server.address().port}`;
    const ctx = { values: { agent_manifest: "/missing/agent-manifest.json" }, retries: [],
      withRetry: async (url, send) => (await send()).value,
      fetch: (p, init = {}) => fetch(new URL(p, base), { redirect: "manual", ...init }) };
    const step = (text) => {
      for (const def of agenticSteps) {
        const m = text.match(def.pattern);
        if (m) return () => def.run(ctx, ...m.slice(1));
      }
      throw new Error(`no step for ${text}`);
    };
    await assert.rejects(step("other sites can read the agent manifest")(), /answered 404/);
    await step(`the partner network "${base}/agentify/agent/club_agent" is published and other sites can read it`)();
    await assert.rejects(step(`the partner network "${base}/agentify/agent/other_agent" is published and other sites can read it`)(),
      /no network named other_agent/);
    await assert.rejects(step(`the partner network "${base}/agentify/agent/club_agent/x" is published and other sites can read it`)(),
      /answered 404/);
  } finally {
    server.close();
  }
});
