// Issue #35 (Gaurav, 22 Dec 2026): "every P&C feature build goes to every P&C surface ... and stays out of WPCG's
// surfaces". The same answer code runs as the WPCG assistant (on WPCG's index) and as the P&C app's Ask (on the
// P&C's index, the brand cut, whose plans are the P&C Donation). Committed fixtures, so nothing skips:
//   node --test "tests/*.test.mjs"
import assert from "node:assert/strict";
import { readFile } from "node:fs/promises";
import test from "node:test";
import { SiteSearch } from "../site-actions.js";
import { SiteAnswer } from "../site-answer.js";

const FIXTURE = JSON.parse(await readFile(new URL("./fixtures/join-donations.json", import.meta.url), "utf8"));
const DONATION = /P&C Donation/;
SiteSearch.now = () => new Date("2026-12-22T10:00:00");

/** The P&C app's index: the brand cut of WPCG's (no WPCG pages or plans), its plans the two P&C Donation plans. */
function pncSnapshot() {
  const s = structuredClone(FIXTURE);
  s.site = "Wentworth Point Public School P&C";
  s.contact = { title: "P&C Association", url: "https://school.example/pc" };
  s.links = [];
  s.pages = [];
  s.records = { plans: FIXTURE.records.plans.filter((p) => DONATION.test(p.name)).map((p) => ({ ...p, url: "" })) };
  return s;
}

async function ask(snapshot, question) {
  SiteSearch.useSnapshot(snapshot);
  return SiteAnswer.answer(question);
}
const said = (a) => [a.lead, ...a.items.map((i) => i.text)].join("\n");
const urls = (a) => [...a.items.map((i) => i.url), ...a.links.map((l) => l.url)].filter(Boolean);

for (const question of ["how do I donate to the P&C", "can I give monthly", "I'd like to make a donation"]) {
  test(`AC-D3 the P&C assistant answers with the P&C Donation and its links: "${question}"`, async () => {
    const a = await ask(pncSnapshot(), question);
    assert.equal(a.found, true, said(a));
    assert.equal(a.items.length, 2, said(a));
    const monthly = a.items.find((i) => /monthly/i.test(i.text));
    const once = a.items.find((i) => /one-time/i.test(i.text));
    assert.ok(monthly && /\$10\/month/.test(monthly.text), said(a));
    assert.ok(once && /\$25/.test(once.text), said(a));
    assert.equal(monthly.url, "https://staging.example/checkout-3/?plan=10");
    assert.equal(once.url, "https://staging.example/checkout-3/?plan=11");
    assert.doesNotMatch(said(a), /WPCG|Join page|membership/i, said(a));
  });
}

/** WPCG's index after #35: the Membership page without the donation row, the plans General Member and Local Business. */
function wpcgSnapshot() {
  const s = structuredClone(FIXTURE);
  const join = s.pages.find((p) => p.url.endsWith("/join-wpcg/"));
  join.text = join.text.slice(0, join.text.indexOf("P&C DONATION")).trim();
  s.records.plans = s.records.plans.filter((p) => !DONATION.test(p.name));
  return s;
}

for (const question of ["how do I donate to the P&C", "can I give monthly", "I'd like to make a donation", "how do I join wpcg"]) {
  test(`AC-D4 the WPCG assistant does not offer the P&C Donation: "${question}"`, async () => {
    const a = await ask(wpcgSnapshot(), question);
    assert.doesNotMatch(said(a), /P&C Donation|\$10\/month|one-time/i, said(a));
    assert.ok(!urls(a).some((u) => /[?&]plan=(10|11)\b/.test(u)), urls(a).join(","));
  });
}

test("AC-D4 the WPCG assistant still answers joining with the two memberships", async () => {
  const a = await ask(wpcgSnapshot(), "how do I join wpcg");
  assert.match(a.lead, /\b2 yearly memberships\b/, a.lead);
});

test("AC-D4 the WPCG fixture of the Join page is the page after #35 (no donation row)", async () => {
  const page = wpcgSnapshot().pages.find((p) => p.url.endsWith("/join-wpcg/"));
  assert.doesNotMatch(page.text, /donat/i);
});
