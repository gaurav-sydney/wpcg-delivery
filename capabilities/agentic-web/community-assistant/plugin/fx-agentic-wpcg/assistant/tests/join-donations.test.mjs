// Issue #33: the Join page's P&C Donation cards are donations, not yearly memberships.
// Runs on a committed fixture (tests/fixtures/join-donations.json: the staging Membership page text after PR 28),
// so none of these tests skip. Run from the assistant folder:
//   node --test "tests/*.test.mjs"
import assert from "node:assert/strict";
import { readFile } from "node:fs/promises";
import test from "node:test";
import { SiteSearch } from "../site-actions.js";
import { SiteAnswer } from "../site-answer.js";
import { AssistantMount } from "../site.js";

const read = async (path) => JSON.parse(await readFile(new URL(path, import.meta.url), "utf8"));
const FIXTURE = await read("./fixtures/join-donations.json");
const JOIN_URL = "https://staging.example/join-wpcg/";
const DONATION_START = "P&C DONATION - MONTHLY";

SiteSearch.now = () => new Date("2026-12-22T10:00:00");

const copy = () => structuredClone(FIXTURE);
const joinPage = (snapshot) => snapshot.pages.find((p) => p.url === JOIN_URL);

/** EC-1: the one-time donation card costs the same as General Member ($20). */
function samePriceSnapshot() {
  const s = copy();
  joinPage(s).text = joinPage(s).text.replace("## $25 one-time", "## $20 one-time");
  const plan = s.records.plans.find((p) => p.id === "11");
  plan.price = "20.00";
  plan.price_label = "$20";
  return s;
}

/** EC-2: the Join page as before PR 28, with no donation cards. */
function noDonationSnapshot() {
  const s = copy();
  const page = joinPage(s);
  page.text = page.text.slice(0, page.text.indexOf(DONATION_START)).trim();
  s.records.plans = s.records.plans.filter((p) => ["1", "2"].includes(p.id));
  return s;
}

const VARIANTS = [
  ["staging Join page with donation cards", copy],
  ["EC-1 donation card priced the same as a membership", samePriceSnapshot],
  ["EC-2 Join page with no donation cards", noDonationSnapshot],
];

function text(answer) {
  return [answer.lead, ...answer.items.map((i) => i.text)].join("\n");
}

function urls(answer) {
  return [...answer.items.map((i) => i.url), ...answer.links.map((l) => l.url)].filter(Boolean);
}

async function ask(snapshot, question) {
  SiteSearch.useSnapshot(snapshot);
  return SiteAnswer.answer(question);
}

for (const [name, make] of VARIANTS) {
  test(`AC-M1 memberships() returns only General Member ($20/year) and Local Business ($99/year): ${name}`, () => {
    const { page, options } = SiteAnswer.memberships(make());
    assert.equal(page.url, JOIN_URL);
    assert.deepEqual(
      options.map((o) => [o.name, o.price]),
      [["General Member", "$20/year"], ["Local Business", "$99/year"]],
    );
    for (const o of options) {
      assert.doesNotMatch(`${o.name} ${o.who} ${o.perks.join(" ")}`, /donat/i, `${o.name} is a donation card`);
    }
  });
}

for (const [name, make] of VARIANTS) {
  test(`AC-M2 the join answer says "2 yearly memberships" and lists no donation: ${name}`, async () => {
    for (const question of ["how do I join wpcg", "is membership free"]) {
      const answer = await ask(make(), question);
      const said = text(answer);
      assert.equal(answer.found, true, question);
      assert.match(answer.lead, /\b2 yearly memberships\b/, `${question}: ${answer.lead}`);
      assert.equal(answer.items.length, 2, `${question}: ${said}`);
      assert.match(said, /General Member: \$20\/year/, question);
      assert.match(said, /Local Business: \$99\/year/, question);
      assert.doesNotMatch(said, /donat|P&C|\$10\/month|one-time/i, `${question} lists a donation:\n${said}`);
      assert.ok(urls(answer).includes(JOIN_URL), question);
    }
  });
}

for (const question of ["how do I donate to the P&C", "can I give monthly", "I'd like to make a donation"]) {
  test(`AC-M3 a donation question gets the two P&C Donation options, monthly and one-time, with prices: "${question}"`, async () => {
    const answer = await ask(copy(), question);
    const said = text(answer);
    assert.equal(answer.found, true, `${question}: ${said}`);
    assert.equal(answer.items.length, 2, `${question}: two donation options expected\n${said}`);
    const [monthly, once] = [
      answer.items.find((i) => /monthly/i.test(i.text)),
      answer.items.find((i) => /one-time/i.test(i.text)),
    ];
    assert.ok(monthly, `${question}: no monthly option\n${said}`);
    assert.ok(once, `${question}: no one-time option\n${said}`);
    assert.match(monthly.text, /\$10\/month/, said);
    assert.match(once.text, /\$25/, said);
    for (const item of answer.items) {
      assert.match(item.text, /donation/i, said);
    }
    assert.doesNotMatch(said, /\$20\/year|\$99\/year|yearly membership/i, `${question} offers a membership:\n${said}`);
    // A-2: links to the Join page section that holds the cards, as the membership answer does.
    assert.ok(urls(answer).some((u) => u.startsWith(JOIN_URL)), `${question}: ${urls(answer).join(",")}`);
  });
}

for (const [name, make] of VARIANTS) {
  test(`AC-M4 business() still answers "join as a Local Business member ($99/year)": ${name}`, async () => {
    const answer = await ask(make(), "how do I list my business");
    assert.match(answer.lead, /join as a Local Business member \(\$99\/year\)/, answer.lead);
    assert.doesNotMatch(text(answer), /donat/i, text(answer));
    assert.ok(urls(answer).includes(JOIN_URL));
  });
}

for (const [name, make] of VARIANTS) {
  test(`AC-M5 plans() labels memberships with the Join page's wording and donations as donations: ${name}`, () => {
    const rows = AssistantMount.plans(make(), SiteAnswer);
    const byId = Object.fromEntries(rows.map((r) => [r.id, r]));
    assert.equal(byId["1"].label, "General Member");
    assert.match(byId["1"].who, /^For residents/);
    assert.ok(byId["1"].perks.includes("Access to member offers and local deals"));
    assert.equal(byId["2"].label, "Local Business");
    assert.ok(byId["2"].perks.includes("Business listing in the WPCG directory"));
    for (const id of ["10", "11"].filter((i) => byId[i])) {
      const plan = byId[id];
      assert.match(plan.label || plan.name, /donation/i, `plan ${id} label: ${plan.label}`);
      assert.notEqual(plan.label, "General Member", `plan ${id} has a membership label`);
      assert.notEqual(plan.label, "Local Business", `plan ${id} has a membership label`);
      if (plan.who) {
        assert.doesNotMatch(plan.who, /^For (residents|local businesses)/, `plan ${id} has a membership's wording`);
      }
    }
  });
}

test("AC-M6 CI runs the assistant's unit tests (node --test) in a step that can fail", async () => {
  const ci = await readFile(new URL("../../../../../../../.github/workflows/ci.yml", import.meta.url), "utf8");
  const lines = ci.split("\n").filter((l) => /node --test/.test(l));
  assert.ok(lines.length, "no `node --test` step in .github/workflows/ci.yml");
  for (const line of lines) {
    assert.doesNotMatch(line, /\|\|\s*true|continue-on-error/, `the node --test step can't fail: ${line.trim()}`);
  }
  assert.match(ci, /community-assistant\/plugin\/fx-agentic-wpcg\/assistant/, "the step doesn't run in the assistant folder");
  assert.doesNotMatch(ci.slice(ci.indexOf("node --test") - 400, ci.indexOf("node --test")), /continue-on-error:\s*true/);
});

test("AC-M6 the AC-M1..AC-M5 tests use a committed fixture Join page, so they never skip", async () => {
  const self = await readFile(new URL(import.meta.url), "utf8");
  assert.doesNotMatch(self, new RegExp(["\\{\\s*skip\\b", "\\.skip\\(", "FX_" + "INDEX"].join("|")), "these tests must not skip or depend on a staging snapshot");
  assert.ok(joinPage(FIXTURE), "the fixture has no Join page");
  assert.match(joinPage(FIXTURE).text, /## \$10\/month/);
  assert.match(joinPage(FIXTURE).text, /## \$25 one-time/);
});
