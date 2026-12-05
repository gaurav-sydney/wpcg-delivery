// Agent-widget component protocol: schema, validation, the reply tool, parsing and fallback rules. No DOM needed.
import { test } from "node:test";
import assert from "node:assert/strict";
import { readFileSync } from "node:fs";
import { COMPONENTS, validate, validateAll, replyTool, ruleComponents, cleanText, pickProducts } from "../components.js";
import { parseReply, systemPrompt, userMessage, generate } from "../generate.js";

const ctx = {
  enabled: ["event_card", "lead_form"],
  records: {
    events: [
      { id: "501", name: "Twilight Market", url: "https://site.test/event/twilight/", start: "2026-12-12 16:00:00" },
      { id: "502", name: "Diwali Fundraiser", url: "https://site.test/event/diwali/", start: "2026-10-24 18:00:00" },
    ],
  },
  actions: { submitLead: async () => ({ ok: true }) },
};

test("every component has a description and typed props", () => {
  for (const [type, def] of Object.entries(COMPONENTS)) {
    assert.ok(def.description.length > 20, type);
    for (const rule of Object.values(def.props)) {
      assert.ok(["id", "ids", "enum", "text", "form", "options", "collection"].includes(rule.type), `${type} prop type`);
    }
  }
});

test("a record card resolves its id from the site's records, never from the model", () => {
  const r = validate({ type: "event_card", id: "501", name: "Fake name", start: "1999-01-01" }, ctx);
  assert.equal(r.ok, true);
  assert.equal(r.spec.record.name, "Twilight Market");
  assert.equal(r.spec.props.name, undefined);
});

test("unknown types, disabled types, missing records and bad props are dropped with a reason", () => {
  assert.match(validate({ type: "html_block", html: "<b>x</b>" }, ctx).reason, /unknown type/);
  assert.match(validate({ type: "product_card", id: "1" }, ctx).reason, /not enabled/);
  assert.match(validate({ type: "event_card", id: "999" }, ctx).reason, /no events record/);
  assert.match(validate({ type: "lead_form", purpose: "hack" }, ctx).reason, /purpose must be/);
  assert.match(validate({ type: "lead_form" }, ctx).reason, /needs purpose/);
  assert.equal(validate("not an object", ctx).ok, false);
  assert.equal(validate(null, ctx).ok, false);
  assert.equal(validate({ type: "__proto__" }, ctx).ok, false);
  assert.equal(validate({ type: "lead_form", purpose: "volunteer" }, { ...ctx, actions: {} }).ok, false);
});

test("model text is plain, bounded and cannot carry markup controls", () => {
  const r = validate({ type: "lead_form", purpose: "volunteer", title: "<img src=x onerror=alert(1)>Help\u0000 us", intro: "x".repeat(500) }, ctx);
  assert.equal(r.ok, true);
  // Text stays as text (renderers use textContent), control characters go, length is capped.
  assert.equal(r.spec.props.title, "<img src=x onerror=alert(1)>Help us");
  assert.ok(r.spec.props.intro.length <= 240);
  assert.equal(cleanText(42, 10), "");
});

test("validateAll keeps valid specs, removes duplicates and caps the count", () => {
  const many = [{ type: "event_card", id: "501" }, { type: "event_card", id: "501" }, { type: "event_card", id: "502" },
    { type: "bogus" }, ...Array.from({ length: 10 }, () => ({ type: "lead_form", purpose: "volunteer" }))];
  const { specs, dropped } = validateAll(many, ctx);
  assert.deepEqual(specs.map((s) => s.type), ["event_card", "event_card", "lead_form"]);
  assert.equal(dropped.length, 1);
  assert.deepEqual(validateAll("nope", ctx).dropped, ["components is not a list"]);
});

test("the reply tool lists only enabled components and their props", () => {
  const tool = replyTool(ctx.enabled);
  assert.equal(tool.function.name, "reply");
  const item = tool.function.parameters.properties.components.items.properties;
  assert.deepEqual(item.type.enum, ["event_card", "lead_form"]);
  assert.ok(item.id && item.purpose && item.prefill_message);
  assert.equal(item.ids, undefined);
  assert.deepEqual(tool.function.parameters.required, ["text", "sources", "components"]);
});

const context = { pages: [{ title: "Events", url: "https://site.test/events/", text: "..." }], records: { events: ctx.records.events } };
const reply = (args) => ({ choices: [{ message: { content: "", tool_calls: [{ function: { name: "reply", arguments: typeof args === "string" ? args : JSON.stringify(args) } }] } }] });

test("a reply keeps sources the model was given and drops invented ones", () => {
  const out = parseReply(reply({ text: "Two events.", sources: ["https://site.test/events/", "https://evil.test/", "https://site.test/event/diwali/"],
    components: [{ type: "event_card", id: "502" }, { type: "event_card", id: "777" }] }), ctx, context);
  assert.equal(out.text, "Two events.");
  assert.deepEqual(out.sources, ["https://site.test/events/", "https://site.test/event/diwali/"]);
  assert.equal(out.specs.length, 1);
  assert.equal(out.dropped.length, 1);
});

test("malformed arguments keep the text path working: plain content shows, components drop", () => {
  const bad = { choices: [{ message: { content: "Plain answer.", tool_calls: [{ function: { name: "reply", arguments: "{not json" } }] } }] };
  const out = parseReply(bad, ctx, context);
  assert.equal(out.text, "Plain answer.");
  assert.deepEqual(out.specs, []);
  assert.match(out.dropped[0], /not valid JSON/);
  assert.throws(() => parseReply({ choices: [{ message: {} }] }, ctx, context), /no answer/);
});

test("fallback mode builds cards by rule from answer links and question rules", () => {
  const specs = ruleComponents({ items: [{ url: "https://site.test/event/diwali/" }, { url: "https://site.test/about/" }] },
    "can I volunteer at the next one", { ...ctx, rules: [{ test: /volunteer/i, spec: { type: "lead_form", purpose: "volunteer" } }] });
  assert.deepEqual(specs.map((s) => s.type), ["event_card", "lead_form"]);
  assert.equal(specs[0].record.id, "502");
});

test("prompt carries scope, date and component rules; context lists pages and records", () => {
  const sys = systemPrompt({ assistantName: "A", siteName: "S", scope: "S things", canHelpWith: "x", components: ["event_card", "lead_form"] }, "2026-12-05");
  assert.match(sys, /Today is 2026-12-05/);
  assert.match(sys, /event_card/);
  assert.match(sys, /lead_form/);
  assert.match(sys, /Never invent/);
  const user = userMessage("q?", context);
  assert.match(user, /PAGES:\n\[1\] Events \(https:\/\/site.test\/events\/\)/);
  assert.match(user, /"id":"501"/);
});

test("generate sends one forced reply call with the provider's headers", async () => {
  let sent;
  const fetchImpl = async (url, init) => {
    sent = { url, init, body: JSON.parse(init.body) };
    return { ok: true, json: async () => reply({ text: "Hi.", sources: [], components: [] }) };
  };
  const out = await generate({ question: "q", context, llm: { baseUrl: "https://api.anthropic.com/v1/", key: "k" },
    config: { siteName: "S", assistantName: "A", scope: "s", canHelpWith: "x", components: ["event_card"], today: "2026-12-05" },
    componentCtx: ctx, fetchImpl });
  assert.equal(out.text, "Hi.");
  assert.equal(sent.url, "https://api.anthropic.com/v1/chat/completions");
  assert.equal(sent.body.model, "claude-haiku-5-5");
  assert.equal(sent.body.tool_choice.function.name, "reply");
  assert.equal(sent.body.tools.length, 1);
  assert.equal(sent.init.headers["anthropic-dangerous-direct-browser-access"], "true");
  await assert.rejects(generate({ question: "q", context, llm: { baseUrl: "https://unknown.test/v1", key: "k" }, config: {}, componentCtx: ctx, fetchImpl }), /no AI provider or model/);
});

test("renderers never write HTML", () => {
  const src = readFileSync(new URL("../components.js", import.meta.url), "utf8");
  assert.doesNotMatch(src, /innerHTML|outerHTML|insertAdjacentHTML|document\.write|eval\(|new Function/);
});

const ctx2 = {
  enabled: ["listing_card", "plan_options", "subscribe_form", "intake_form"],
  forms: { contribute: { title: "EOI", use: "offering a class", sections: [{ questions: [{ id: "c", label: "What?", type: "checkboxes", options: ["Class", "Events"] }] }] } },
  records: {
    listings: [{ id: "716", name: "Abattoir Blues", url: "https://site.test/directory/business/abattoir-blues/", website: "http://abattoirblues.com.au/" }],
    plans: [{ id: "1", name: "Annual", price_label: "$20", period: "year", checkout_url: "https://site.test/checkout-3/?plan=1" }],
  },
  actions: { submitForm: async () => ({ ok: true }), subscribe: async () => ({ ok: true }) },
};

test("v2 components: listing card, plans, subscribe and site forms validate against the site", () => {
  assert.equal(validate({ type: "listing_card", id: "716" }, ctx2).spec.record.name, "Abattoir Blues");
  const plans = validate({ type: "plan_options", recommended: "1" }, ctx2);
  assert.equal(plans.spec.records.length, 1);
  assert.equal(validate({ type: "plan_options" }, { ...ctx2, records: { plans: [] } }).ok, false);
  assert.equal(validate({ type: "subscribe_form" }, ctx2).ok, true);
  assert.equal(validate({ type: "subscribe_form" }, { ...ctx2, actions: {} }).ok, false);
  const form = validate({ type: "intake_form", form: "contribute", preselect: ["Class", 7, "x".repeat(99)] }, ctx2);
  assert.equal(form.ok, true);
  assert.deepEqual(form.spec.props.preselect.slice(0, 1), ["Class"]);
  assert.equal(form.spec.props.preselect.length, 2);
  assert.match(validate({ type: "intake_form", form: "made_up" }, ctx2).reason, /no form/);
  assert.match(validate({ type: "intake_form", form: "__proto__" }, ctx2).reason, /no form/);
});

test("the reply tool lists the site's form ids and drops intake_form when a site has no forms", () => {
  const item = replyTool(ctx2.enabled, ctx2.forms).function.parameters.properties.components.items.properties;
  assert.deepEqual(item.form.enum, ["contribute"]);
  assert.ok(item.preselect && item.recommended);
  assert.ok(!replyTool(ctx2.enabled, {}).function.parameters.properties.components.items.properties.type.enum.includes("intake_form"));
});

test("fallback rules turn directory answers into listing cards", () => {
  const specs = ruleComponents({ items: [{ url: "https://site.test/directory/business/abattoir-blues/" }] }, "restaurants", ctx2);
  assert.deepEqual(specs.map((s) => s.type), ["listing_card"]);
});

test("the prompt names each site form and what it is for", () => {
  const sys = systemPrompt({ assistantName: "A", siteName: "S", scope: "s", canHelpWith: "x", components: ctx2.enabled, forms: { contribute: { use: "offering a class" } } }, "2026-12-05");
  assert.match(sys, /contribute \(offering a class\)/);
  assert.match(sys, /plan_options/);
  assert.match(sys, /subscribe_form/);
});

const shop = {
  enabled: ["product_card", "product_bundle", "cart_summary"],
  records: { products: [
    { id: "2391", name: "Club Cap", url: "https://site.test/product/cap/", price_value: 24, in_stock: "yes" },
    { id: "2386", name: "Home Match Jersey", url: "https://site.test/product/jersey/", price_value: 69, in_stock: "yes" },
    { id: "2382", name: "Training Ball", url: "https://site.test/product/ball/", price_value: 30, in_stock: "yes" },
    { id: "2392", name: "Club Water Bottle", url: "https://site.test/product/bottle/", price_value: 16, in_stock: "yes" },
    { id: "2399", name: "Sold Out Scarf", url: "https://site.test/product/scarf/", price_value: 28, in_stock: "no" },
  ] },
  actions: { addToCart: async () => ({}), cart: async () => ({ items: [], total: "$0" }) },
};

test("a kit resolves every product from the site's records and drops unknown ids", () => {
  const r = validate({ type: "product_bundle", ids: ["2391", "2386", "nope", "2382", "2392"], title: "Match-day kit" }, shop);
  assert.equal(r.ok, true);
  assert.deepEqual(r.spec.records.map((p) => p.name), ["Club Cap", "Home Match Jersey", "Training Ball", "Club Water Bottle"]);
  assert.equal(validate({ type: "product_bundle", ids: ["nope"] }, shop).ok, false);
  assert.equal(validate({ type: "cart_summary" }, { ...shop, actions: {} }).ok, false);
});

test("pickProducts finds one in-stock product per item asked for, or the site's default kit", () => {
  const syn = { cap: ["cap"], hat: ["cap"], jersey: ["jersey"], ball: ["ball"], soccer: ["ball"], bottle: ["bottle"], water: ["bottle"], scarf: ["scarf"] };
  const def = ["cap", "jersey", "ball", "bottle"];
  const P = shop.records.products;
  assert.deepEqual(pickProducts("get me a complete merchandise kit", P, syn, def), ["2391", "2386", "2382", "2392"]);
  assert.deepEqual(pickProducts("a soccer ball and a water bottle", P, syn, def), ["2382", "2392"]);
  assert.deepEqual(pickProducts("a scarf and a hat", P, syn, def), ["2391"]);
  const syn2 = { hoodie: ["hoodie"], scarf: ["scarf"], cap: ["cap"] };
  const P2 = [{ id: "h", name: "Supporters Hoodie" }, { id: "s", name: "Match Day Scarf" }, { id: "c", name: "Club Cap" }];
  assert.deepEqual(pickProducts("show me your hoodies", P2, syn2), ["h"]);
  assert.deepEqual(pickProducts("do you sell caps and scarves", P2, syn2), ["c", "s"]);
});

test("the kit rule builds its spec from the question in fallback mode", () => {
  const ctx = { ...shop, rules: [{ test: /\bkit\b/i, build: (q, c) => ({ type: "product_bundle", ids: pickProducts(q, c.records.products, {}, ["cap", "ball"]) }) }] };
  const specs = ruleComponents({ items: [] }, "complete kit please", ctx);
  assert.equal(specs[0].type, "product_bundle");
  assert.equal(specs[0].records.length, 2);
});

const sections = {
  enabled: ["record_cards", "timetable", "plan_options", "lead_form"],
  cardTemplates: { opportunities: { badge: (r) => r.kind, actions: [{ label: "Apply", form: (r) => ({ type: "lead_form", purpose: "apply", prefill_message: r.name }) }] } },
  timetable: { collection: "sessions", day: "day", start: "start", end: "end", name: "name" },
  records: {
    opportunities: [{ id: "1", name: "Coach", url: "https://site.test/jobs/coach/", kind: "paid" }],
    sessions: [{ id: "s1", name: "Junior soccer", day: "Monday", start: "16:00" }, { id: "s2", name: "Futsal", day: "Friday", start: "18:00" }],
    plans: [{ id: "p1", name: "Family", price_label: "$120", period: "season" }],
  },
  actions: { submitLead: async () => ({ ok: true }) },
};

test("record_cards resolve the section and ids from the site; unknown sections are dropped", () => {
  const r = validate({ type: "record_cards", collection: "opportunities", ids: ["1", "9"] }, sections);
  assert.equal(r.ok, true);
  assert.deepEqual(r.spec.records.map((x) => x.name), ["Coach"]);
  assert.match(validate({ type: "record_cards", collection: "members", ids: ["1"] }, sections).reason, /no section/);
  assert.match(validate({ type: "record_cards", collection: "constructor", ids: ["1"] }, sections).reason, /no section/);
  assert.match(validate({ type: "record_cards", collection: "opportunities", ids: ["9"] }, sections).reason, /no opportunities records/);
});

test("timetable filters by day; plans without checkout validate when the site takes forms", () => {
  assert.equal(validate({ type: "timetable" }, sections).spec.records.length, 2);
  assert.deepEqual(validate({ type: "timetable", day: "Friday" }, sections).spec.records.map((r) => r.name), ["Futsal"]);
  assert.match(validate({ type: "timetable", day: "Funday" }, sections).reason, /must be one of/);
  assert.equal(validate({ type: "plan_options" }, sections).ok, true);
  assert.equal(validate({ type: "plan_options" }, { ...sections, actions: {} }).ok, false);
});

test("the reply tool lists the site's sections; lead_form accepts apply", () => {
  const props = replyTool(sections.enabled, {}, { opportunities: { use: "jobs" } }).function.parameters.properties.components.items.properties;
  assert.deepEqual(props.collection.enum, ["opportunities"]);
  assert.ok(props.purpose.enum.includes("apply"));
  assert.ok(!replyTool(sections.enabled, {}, {}).function.parameters.properties.components.items.properties.type.enum.includes("record_cards"));
});
