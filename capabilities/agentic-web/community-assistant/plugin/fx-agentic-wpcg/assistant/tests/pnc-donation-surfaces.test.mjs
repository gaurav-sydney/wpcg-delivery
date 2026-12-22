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
