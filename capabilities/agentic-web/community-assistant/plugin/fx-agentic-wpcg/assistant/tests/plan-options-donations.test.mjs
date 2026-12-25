// Issue #33, AC-M7 (reader RI-5): the plan_options cards (components/components.js) don't offer a donation plan as
// "Join now". A donation plan gets a donation button or is left out of the Join cards.
// No browser: a fake ctx with a minimal document, on the committed fixture tests/fixtures/join-donations.json.
//   node --test "tests/*.test.mjs"
import assert from "node:assert/strict";
import { readFile } from "node:fs/promises";
import test from "node:test";
import { renderAll, ruleComponents, validateAll } from "../components/components.js";
import { SiteAnswer } from "../site-answer.js";
import { AssistantMount } from "../site.js";

const FIXTURE = JSON.parse(await readFile(new URL("./fixtures/join-donations.json", import.meta.url), "utf8"));
const DONATION_IDS = ["10", "11"];
const MEMBERSHIP_IDS = ["1", "2"];

/** Just enough of a DOM for the renderers: elements with children, text and attributes. */
function fakeDocument() {
  const make = (tag) => ({
    tag,
    className: "",
    textContent: "",
    children: [],
    dataset: {},
    attributes: {},
    appendChild(child) {
      this.children.push(child);
      return child;
    },
    append(...nodes) {
      nodes.forEach((n) => this.appendChild(n));
    },
    setAttribute(name, value) {
      this.attributes[name] = String(value);
    },
    addEventListener() {},
    get childElementCount() {
      return this.children.filter((c) => c.tag !== "#text").length;
    },
  });
  return {
    createElement: make,
    createTextNode: (text) => ({ ...make("#text"), textContent: String(text) }),
  };
}

function ctxFor(snapshot) {
  return {
    document: fakeDocument(),
    records: { ...(snapshot.records || {}), plans: AssistantMount.plans(snapshot, SiteAnswer) },
    sameHost: (url) => String(url || ""),
    rules: [{ test: /\b(join|membership|become a member|sign me up)\b/i, spec: { type: "plan_options" } }],
  };
}

function walk(node, out = []) {
  if (node) {
    out.push(node);
    (node.children || []).forEach((c) => walk(c, out));
  }
  return out;
}

const planIdOf = (href) => (String(href).match(/[?&]plan=(\d+)/) || [])[1];

/** The checkout links the Join cards render: [{id, text}]. */
function checkoutLinks(node) {
  return walk(node).filter((n) => n.tag === "a" && planIdOf(n.href)).map((n) => ({ id: planIdOf(n.href), text: n.textContent }));
}

function check(node, how) {
  assert.ok(node, `${how}: no plan cards rendered`);
  const links = checkoutLinks(node);
  for (const id of MEMBERSHIP_IDS) {
    assert.ok(links.some((l) => l.id === id && /^Join now/.test(l.text)), `${how}: membership plan ${id} lost its "Join now" button`);
  }
  for (const l of links.filter((x) => DONATION_IDS.includes(x.id))) {
    assert.doesNotMatch(l.text, /join/i, `${how}: donation plan ${l.id} is offered as "${l.text}"`);
    assert.match(l.text, /donat/i, `${how}: donation plan ${l.id} button "${l.text}" is not a donation button`);
  }
}

test("AC-M7 plan_options cards don't offer a donation plan as \"Join now\" (rendered spec)", () => {
  const ctx = ctxFor(FIXTURE);
  const { specs } = validateAll([{ type: "plan_options" }], ctx);
  assert.equal(specs.length, 1, "plan_options spec was dropped");
  check(renderAll(specs, ctx), "plan_options");
});

test("AC-M7 the join rule's plan cards don't offer a donation plan as \"Join now\" (fallback, no model)", () => {
  const ctx = ctxFor(FIXTURE);
  const specs = ruleComponents({ items: [] }, "how do I join wpcg", ctx);
  assert.ok(specs.some((s) => s.type === "plan_options"), "the join rule gave no plan cards");
  check(renderAll(specs, ctx), "join rule");
});
