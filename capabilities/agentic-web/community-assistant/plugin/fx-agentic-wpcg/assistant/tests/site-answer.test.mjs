// Tests for answers with no AI model and no key (site-answer.js), on the real staging index.
// The questions are written the way visitors type, not copied from the starter buttons.
//   node --test "tests/*.test.mjs"
// FX_INDEX=/path/to/site-content.json uses another index; the default is the newest staging snapshot in evidence/.
// Snapshots are not committed (this repo is public), so without one these tests are skipped.
import assert from "node:assert/strict";
import { readFile, readdir } from "node:fs/promises";
import test from "node:test";
import { SiteSearch } from "../site-actions.js";
import { SiteAnswer } from "../site-answer.js";

const EVIDENCE = new URL("../../../../evidence/", import.meta.url);
const local = (await readdir(EVIDENCE).catch(() => [])).filter((n) => /^site-content-.*\.json$/.test(n)).sort().pop();
const INDEX = process.env.FX_INDEX ? new URL(`file://${process.env.FX_INDEX}`) : local ? new URL(local, EVIDENCE) : null;
const skip = INDEX ? false : "no staging index: set FX_INDEX or download one into evidence/";
const snapshot = INDEX ? JSON.parse(await readFile(INDEX, "utf8")) : { contact: { url: "https://x/" } };
// The site's own contact address, read from its Contact page in the snapshot (no address is written in this public repo).
const contactPage = (snapshot.pages || []).find((p) => String(p.url).endsWith("/contact/"));
const SITE_EMAIL = (String(contactPage?.text || "").match(/[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}/i) || ["(no contact email in the snapshot)"])[0];
SiteSearch.now = () => new Date("2026-12-05T10:00:00");

// [question, a page path the answer must link to (in an item or a link), words the answer text must contain]
const ANSWERED = [
  ["what events are on", "/events/", ["No upcoming events", "Diwali Festival"]],
  ["anything happening this weekend", "/events/", ["No upcoming events this weekend"]],
  ["when is the diwali event", "/event/diwali-festival/", ["Sports Park"]],
  ["moon festival", "/event/moon-festival", ["Moon Festival"]],
  ["where are events held", "/venue/", ["Footbridge Boulevard"]],
  ["find a local painter", "/directory/business/orange-painting-pty-ltd/", ["Orange Painting"]],
  ["is there a cafe nearby", "/directory/business/leaf-cafe-co-wentworth-point/", ["Leaf Cafe"]],
  ["find a barber", "/directory/business/barber-dept/", ["BARBER DEPT"]],
  ["I need a plumber", "/all-listings/", ["no plumber listed"]],
  ["any dentists", "/local-guide/", ["no dentists listed"]],
  ["partner offers", "/partner-offers/barber-dept-5-off-on-first-visit/", ["no current partner offers", "Barber Dept"]],
  ["any local deals", "/partner-offers/", ["no current partner offers"]],
  ["latest community news", "/community-news/", ["Diwali Extravaganza"]],
  ["how do I join wpcg", "/join-wpcg/", ["$20/year", "$99/year"]],
  ["is membership free", "/join-wpcg/", ["isn't free", "$20/year"]],
  ["how do I list my business", "/join-wpcg/", ["Local Business", "$99/year", "directory"]],
  ["newsletter", "/newsletters/", ["Newsletter"]],
  ["who are you", "/about-us/", ["volunteer-led community group"]],
  ["contact", "/contact/", [SITE_EMAIL]],
  ["how do I get to wentworth point by ferry", "/local-guide/getting-around/", ["ferry"]],
  ["how do I get there by bus", "/local-guide/getting-around/", ["Bus"]],
  ["things to do with kids", "/local-guide/family-education/", []],
  ["volunteer", "/join-wpcg/", ["volunteer"]],
];

// Questions the website does not answer: the visitor gets the Contact page, never a made-up answer.
const NOT_ANSWERED = ["council rates", "what's the weather tomorrow", "who is the prime minister", "best mortgage rate"];

function urls(answer) {
  return [...answer.items.map((i) => i.url), ...answer.links.map((l) => l.url)].filter(Boolean);
}

function text(answer) {
  return [answer.lead, ...answer.items.map((i) => i.text)].join("\n");
}

test("visitor questions are answered from the website with the right link", { skip }, async () => {
  SiteSearch.useSnapshot(snapshot);
  const failures = [];
  for (const [question, path, words] of ANSWERED) {
    const answer = await SiteAnswer.answer(question);
    const missing = words.filter((w) => !text(answer).toLowerCase().includes(w.toLowerCase()));
    if (!answer.found || !urls(answer).some((u) => u.includes(path)) || missing.length) {
      failures.push(`${question}: found=${answer.found} links=${urls(answer).join(",")} missing=${missing.join(",")}\n  ${text(answer).slice(0, 200)}`);
    }
  }
  assert.deepEqual(failures, [], failures.join("\n"));
});

test("questions the website does not cover get the Contact page", { skip }, async () => {
  SiteSearch.useSnapshot(snapshot);
  for (const question of NOT_ANSWERED) {
    const answer = await SiteAnswer.answer(question);
    assert.equal(answer.found, false, `${question}: ${text(answer)}`);
    assert.ok(urls(answer).some((u) => u.endsWith("/contact/")), question);
  }
});

test("every answer has a lead line, every link is on the community site and no answer shows a personal email", { skip }, async () => {
  SiteSearch.useSnapshot(snapshot);
  const host = new URL(snapshot.contact.url).host;
  for (const question of [...ANSWERED.map(([q]) => q), ...NOT_ANSWERED]) {
    const answer = await SiteAnswer.answer(question);
    assert.ok(answer.lead && answer.lead.length > 10, `${question}: empty lead`);
    for (const url of urls(answer)) {
      assert.equal(new URL(url).host, host, `${question}: ${url}`);
    }
    const emails = text(answer).match(/[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}/gi) || [];
    assert.ok(emails.every((e) => e === SITE_EMAIL), `${question}: ${emails}`);
  }
});

test("an answer takes milliseconds, with no network call", { skip }, async () => {
  SiteSearch.useSnapshot(snapshot);
  const start = performance.now();
  for (const [question] of ANSWERED) {
    await SiteAnswer.answer(question);
  }
  const each = (performance.now() - start) / ANSWERED.length;
  assert.ok(each < 50, `${each.toFixed(1)} ms per answer`);
});
