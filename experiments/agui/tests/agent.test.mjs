// P-WPCG-7 acceptance tests (AGUI-1 to AGUI-11 in ../README.md). One agent, run with the scripted demo model over the
// chatbot's own test index and component set; every event it emits is checked against the official AG-UI schemas.
import assert from "node:assert/strict";
import { readFileSync } from "node:fs";
import { test } from "node:test";
import { EventSchema, RunAgentInputSchema } from "@ag-ui/core/schemas";

import { BrowserAgent } from "../src/agent.js";
import { demoModel } from "../src/demo.js";
import { EventType, ThreadStore } from "../src/events.js";
import { providerFor } from "../src/llm.js";
import { toolLabel, wpcgInstructions, wpcgTools } from "../src/tools.js";

const PLUGIN = new URL("../../../capabilities/agentic-web/community-assistant/plugin/fx-agentic-wpcg/assistant/", import.meta.url);
const { SiteSearch } = await import(new URL("site-actions.js", PLUGIN));
const components = await import(new URL("components/components.js", PLUGIN));
const snapshot = JSON.parse(readFileSync(new URL("tests/fixtures/site-content.json", PLUGIN), "utf8"));

const TODAY = "2026-12-08"; // the fixture's Twilight Christmas Market is on 12 Dec, inside "this week"
SiteSearch.useSnapshot(snapshot);
SiteSearch.now = () => new Date(2026, 11, 8, 12);

function site() {
  const componentCtx = {
    enabled: ["event_card", "listing_card", "plan_options", "subscribe_form", "intake_form", "lead_form"],
    forms: {},
    records: snapshot.records,
    today: TODAY,
    sameHost: (u) => u,
  };
  return { SiteSearch, components, componentCtx, today: TODAY };
}

function agent() {
  const data = site();
  return new BrowserAgent({ llm: demoModel({ delayMs: 0 }), tools: wpcgTools(data), instructions: (s) => wpcgInstructions(s, TODAY) });
}

async function collect(a, input) {
  const out = [];
  for await (const evt of a.run(input)) {
    out.push(evt);
  }
  return out;
}

function assertValid(events) {
  for (const evt of events) {
    const parsed = EventSchema.safeParse(evt);
    assert.ok(parsed.success, `${evt.type} is not a valid AG-UI event: ${parsed.success ? "" : JSON.stringify(parsed.error.issues.slice(0, 2))}`);
  }
}

const types = (events) => events.map((e) => e.type);

test("AGUI-1: a run is a valid AG-UI run, from RUN_STARTED to RUN_FINISHED", async () => {
  const store = new ThreadStore({ surface: "site", focus: null, shown: [] });
  const input = store.userInput("What's on this week?");
  assert.ok(RunAgentInputSchema.safeParse(input).success, "the run input is a valid RunAgentInput");
  const events = await collect(agent(), input);
  assertValid(events);
  assert.equal(events[0].type, EventType.RUN_STARTED);
  assert.equal(events.at(-1).type, EventType.RUN_FINISHED);
  assert.equal(events.at(-1).outcome.type, "success");
  for (const e of events) {
    assert.equal(e.threadId === undefined || e.threadId === input.threadId, true);
  }
});

test("AGUI-2: tool calls stream with progress the surfaces can show (Checking this week's events)", async () => {
  const store = new ThreadStore({ surface: "app", focus: null, shown: [] });
  const events = await collect(agent(), store.userInput("What's on this week?"));
  const starts = events.filter((e) => e.type === EventType.TOOL_CALL_START).map((e) => e.toolCallName);
  assert.deepEqual(starts.slice(0, 2), ["list_events", "show_cards"]);
  const args = events.filter((e) => e.type === EventType.TOOL_CALL_ARGS).map((e) => e.delta).join("");
  assert.match(args, /this_week/);
  assert.equal(toolLabel("list_events", { when: "this_week" }), "Checking this week's events");
  const result = events.find((e) => e.type === EventType.TOOL_CALL_RESULT);
  assert.match(result.content, /Twilight Christmas Market/);
  for (const name of ["TOOL_CALL_START", "TOOL_CALL_ARGS", "TOOL_CALL_END", "TOOL_CALL_RESULT"]) {
    assert.ok(types(events).includes(name), `${name} emitted`);
  }
});

test("AGUI-3: cards are the chatbot's own components, validated, and recorded in shared state", async () => {
  const store = new ThreadStore({ surface: "site", focus: null, shown: [] });
  const events = await collect(agent(), store.userInput("What's on this week?"));
  for (const e of events) {
    store.apply(e);
  }
  const delta = events.find((e) => e.type === EventType.STATE_DELTA);
  assert.ok(delta, "STATE_DELTA emitted");
  assert.equal(delta.delta[0].path, "/shown");
  assert.equal(store.state.shown[0].type, "event_card");
  assert.equal(store.state.shown[0].name, "Twilight Christmas Market");
  // The same tool call validates through components.js: an id that isn't in the index is dropped, not drawn.
  const tools = wpcgTools(site());
  const out = await tools.run("show_cards", { cards: [{ type: "event_card", id: "nope" }] }, store.state);
  assert.equal(out.result.shown, 0);
  assert.ok(out.result.dropped.length >= 1);
});

test("AGUI-4: text streams as START, CONTENT, END for one message", async () => {
  const store = new ThreadStore({ surface: "site", focus: null, shown: [] });
  const events = await collect(agent(), store.userInput("What's on this week?"));
  const text = events.filter((e) => e.type.startsWith("TEXT_MESSAGE"));
  assert.equal(text[0].type, EventType.TEXT_MESSAGE_START);
  assert.equal(text.at(-1).type, EventType.TEXT_MESSAGE_END);
  assert.ok(text.filter((e) => e.type === EventType.TEXT_MESSAGE_CONTENT).length >= 1);
  assert.ok(text.every((e) => e.messageId === text[0].messageId));
});

test("AGUI-5: opening the join form pauses the run for the visitor's yes (interrupt), and nothing opens before it", async () => {
  const store = new ThreadStore({ surface: "site", focus: null, shown: [] });
  const a = agent();
  const events = await collect(a, store.userInput("I'd like to join WPCG"));
  assertValid(events);
  for (const e of events) {
    store.apply(e);
  }
  const fin = events.at(-1);
  assert.equal(fin.type, EventType.RUN_FINISHED);
  assert.equal(fin.outcome.type, "interrupt");
  const it = fin.outcome.interrupts[0];
  assert.equal(it.reason, "open_join_form");
  assert.match(it.message, /membership/);
  assert.ok(!types(events).includes(EventType.TOOL_CALL_RESULT), "the action has no result until the visitor answers");

  // AGUI-6: resume with Yes; the run carries on from the answer.
  const resumed = await collect(a, store.input({ resume: [{ interruptId: it.id, status: "resolved", payload: { approved: true, done: "The join form is open in the chat." } }] }));
  assertValid(resumed);
  const result = resumed.find((e) => e.type === EventType.TOOL_CALL_RESULT);
  assert.equal(result.toolCallId, it.toolCallId);
  assert.match(result.content, /"approved":true/);
  assert.equal(resumed.at(-1).outcome.type, "success");
  const reply = resumed.filter((e) => e.type === EventType.TEXT_MESSAGE_CONTENT).map((e) => e.delta).join("");
  assert.match(reply, /Nothing is sent or paid until you choose/);
});

test("AGUI-6: Not now cancels the action and the agent says so", async () => {
  const store = new ThreadStore({ surface: "app", focus: null, shown: [] });
  const a = agent();
  const first = await collect(a, store.userInput("Sign me up for the newsletter"));
  for (const e of first) {
    store.apply(e);
  }
  const it = first.at(-1).outcome.interrupts[0];
  assert.equal(it.reason, "open_newsletter_form");
  const resumed = await collect(a, store.input({ resume: [{ interruptId: it.id, status: "cancelled", payload: { approved: false } }] }));
  assertValid(resumed);
  assert.match(resumed.find((e) => e.type === EventType.TOOL_CALL_RESULT).content, /"approved":false/);
  assert.match(resumed.filter((e) => e.type === EventType.TEXT_MESSAGE_CONTENT).map((e) => e.delta).join(""), /No problem/);
});

test("AGUI-7: the page the visitor has open is shared state the agent uses (\"is this free?\")", async () => {
  const focus = { title: "Twilight Christmas Market", url: "https://staging.example/event/twilight-christmas-market/", kind: "event" };
  const store = new ThreadStore({ surface: "site", focus, shown: [] });
  const input = store.userInput("Is this event free?");
  const events = await collect(agent(), input);
  const snap = events.find((e) => e.type === EventType.STATE_SNAPSHOT);
  assert.deepEqual(snap.snapshot.focus, focus);
  assert.match(wpcgInstructions(store.state, TODAY), /has this open right now: "Twilight Christmas Market"/);
  const args = events.filter((e) => e.type === EventType.TOOL_CALL_ARGS).map((e) => e.delta).join("");
  assert.match(args, /Twilight Christmas Market/);
  // The open event comes back as its own card, and the answer is about it.
  const delta = events.find((e) => e.type === EventType.STATE_DELTA);
  assert.match(JSON.stringify(delta.delta), /Twilight Christmas Market/);
  const text = events.filter((e) => e.type === EventType.TEXT_MESSAGE_CONTENT).map((e) => e.delta).join("");
  assert.match(text, /event you have open/);
});

test("AGUI-11: member deals are current ones: the home page's when the index carries them, else offers not yet ended", async () => {
  const deals = async (ctxExtra) => {
    const data = site();
    Object.assign(data.componentCtx, ctxExtra);
    return (await wpcgTools(data).run("list_deals", {}, {})).result.deals;
  };
  const offers = [
    { id: "1", name: "Old", business: "A", status: "ended", ends: "2026-12-31" },
    { id: "2", name: "Past", business: "B", ends: "2026-11-30" },
    { id: "3", name: "Current", business: "C", ends: "2026-12-31" },
  ];
  assert.deepEqual((await deals({ records: { ...snapshot.records, partner_offers: offers } })).map((d) => d.name), ["Current"]);
  const home = { deals: [{ id: "h1", title: "Home deal", business: "D", url: "https://x/d/", discount: "10%", ends: "2026-12-31 00:00:00" }] };
  assert.deepEqual(await deals({ records: { ...snapshot.records, partner_offers: offers }, home }), [{ id: "h1", name: "Home deal", url: "https://x/d/", business: "D", offer: "Home deal", discount: "10%", ends: "2026-12-31" }]);
  // The demo's answer names each deal and never prints a missing field.
  const data = site();
  Object.assign(data.componentCtx, { home: { deals: [{ id: "h2", title: "Free quote", business: "E", url: "https://x/e/", discount: "", ends: "" }] } });
  const out = await collect(new BrowserAgent({ llm: demoModel({ delayMs: 0 }), tools: wpcgTools(data), instructions: (s) => wpcgInstructions(s, TODAY) }), new ThreadStore({ surface: "app", focus: null, shown: [] }).userInput("Any member deals?"));
  const text = out.filter((e) => e.type === EventType.TEXT_MESSAGE_CONTENT).map((e) => e.delta).join("");
  assert.match(text, /E \(Free quote\)/);
  assert.doesNotMatch(text, /undefined/);
});

test("AGUI-8: one agent module, two surfaces: same events apart from ids and the surface in state", async () => {
  const run = async (surface) => {
    const store = new ThreadStore({ surface, focus: null, shown: [] });
    return (await collect(agent(), store.userInput("What's on this week?"))).map((e) => e.type + (e.toolCallName ? `:${e.toolCallName}` : ""));
  };
  assert.deepEqual(await run("site"), await run("app"));
});

test("AGUI-9: keys are recognised by provider and never needed for the demo", () => {
  assert.equal(providerFor("sk-ant-api03-x").id, "anthropic");
  assert.equal(providerFor("sk-or-v1-x").id, "openrouter");
  assert.equal(providerFor("AIzaSyX").id, "google");
  assert.equal(providerFor("gsk_x").id, "groq");
  assert.equal(providerFor("sk-proj-x").id, "openai");
  assert.equal(providerFor("hello"), null);
  assert.match(demoModel().label, /no AI/);
});
