#!/usr/bin/env node
// The committee's offers screen and the website form (#52, #57), clicked through at 390 px with a stand-in for the API that
// answers with the engine's own data (snaps.php) and checks what the screen sends. Fails when a text or a request is wrong.
//   CHROME=<path> node experiments/approvals/tests/screens.mjs [outDir]
import { createRequire } from "node:module";
import { execFileSync } from "node:child_process";
import assert from "node:assert/strict";
import fs from "node:fs";
import path from "node:path";
import { fileURLToPath } from "node:url";

const HERE = path.dirname(fileURLToPath(import.meta.url));
const ROOT = path.resolve(HERE, "../../..");
const { chromium } = createRequire(path.join(ROOT, "vendor/factory/acceptance-kit/package.json"))("playwright-core");
const OUT = path.resolve(process.argv[2] ?? path.join(ROOT, "tests/acceptance/community-ops/reports/screens/staging-offers"));
fs.mkdirSync(OUT, { recursive: true });
const snaps = JSON.parse(execFileSync("php", [path.join(HERE, "snaps.php")], { encoding: "utf8" }));
const OFFERS = path.join(HERE, "../wordpress/mu-plugins/wpcg-approvals/offers");
const kit = (f) => fs.readFileSync(path.join(ROOT, "design/community-ops/wireframes/kit", f), "utf8");
const html = (boot) => fs.readFileSync(path.join(OFFERS, "screen.html"), "utf8").replace("/*TOKENS*/", () => kit("tokens.css")).replace("/*BRAND*/", () => kit("wpcg.css")).replace("/*KIT*/", () => kit("kit.css"))
  .replace("/*KITJS*/", () => kit("kit.js")).replace('"__BOOT__"', () => JSON.stringify({ base: "/app/", nonce: "n", login: "/wp-login.php", test: true, today: "2026-12-24", lists: null, item: null, ...boot }).replace(/</g, "\\u003c"));

const now = { robotics: "settle", yoga: "settle", clay: "settle", pat: "settle", guestpost: "review" };
const byId = { 41: "robotics", 42: "yoga", 46: "clay", 44: "pat", 45: "guestpost" };
const item = (n) => snaps[n][now[n]];
const lists = () => { const all = Object.keys(now).map(item); return { settle: all.filter((d) => d.status === "needs_details"), vote: all.filter((d) => d.status === "review"), decided: all.filter((d) => d.status === "approved") }; };
const sent = [];
let looks = 0;
function answer(route, q, body) {
  if (route === "offers") return lists();
  if (route === "offer") { const n = byId[q.get("id")]; if (n === "yoga" && now.yoga === "waiting" && ++looks > 1) now.yoga = "live"; return { item: item(n) }; }
  sent.push([route, body]); const n = byId[body.id];
  if (route === "settle") now[n] = "review";
  if (route === "vote") now[n] = n === "yoga" ? "waiting" : now[n] === "review" ? "voted" : "live";
  return { ok: true, item: item(n) };
}

const browser = await chromium.launch({ executablePath: process.env.CHROME || undefined });
const page = await browser.newPage({ viewport: { width: 390, height: 844 }, deviceScaleFactor: 2, isMobile: true });
page.on("pageerror", (e) => { console.error(e); process.exitCode = 1; });
let role = "committee"; const forms = []; let formOk = false;
await page.route("https://staging.test/**", async (r) => {
  const u = new URL(r.request().url());
  if (u.pathname.startsWith("/app/api/approvals/")) return r.fulfill({ json: answer(u.pathname.split("/").pop(), u.searchParams, r.request().postDataJSON()) });
  if (u.pathname === "/form-in") { forms.push(r.request().postDataJSON()); return formOk ? r.fulfill({ status: 201, json: { ok: true } }) : r.fulfill({ status: 422, json: { message: "Some answers need a look.", fields: { date: "Needed.", email: "That is not an email address." } } }); }
  if (u.pathname === "/form") return r.fulfill({ contentType: "text/html", body: `<!doctype html><meta name="viewport" content="width=device-width"><body style="margin:0;background:#f7f5ef;font-family:sans-serif;padding:16px 12px">${fs.readFileSync(path.join(OFFERS, "form.html"), "utf8").replace("__ACTION__", "/form-in").replaceAll("__TODAY__", "2026-12-24")}` });
  const m = u.pathname.match(/offers\/(\d+)/);
  return r.fulfill({ contentType: "text/html", body: html(role === "committee" ? { role, lists: m ? null : lists(), item: m ? item(byId[m[1]]) : null } : { role }) });
});
const settle = async () => { await page.waitForLoadState("networkidle"); await page.waitForTimeout(300); };
async function shot(name, ...texts) {
  await settle();
  const seen = (await page.locator("body").innerText()).toLowerCase();
  for (const t of texts) assert.ok(seen.includes(t.toLowerCase()), `${name}: "${t}" is not on the screen`);
  assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), `${name}: wider than the phone`);
  await page.screenshot({ path: path.join(OUT, `${name}.png`) });
  console.log("shot", name);
}
const tap = async (sel) => { await page.locator(sel).first().click(); await settle(); };
const bottom = () => page.evaluate(() => scrollTo(0, document.body.scrollHeight));
const back = () => tap(".fx-appbar__back");
const row = (t) => page.locator(".fx-row--nav", { hasText: t }).first().click();
const vote = async () => { await tap("[data-vote=approve]"); await tap("[data-cast=approve]"); };

try {
  role = "visitor"; await page.goto("https://staging.test/app/offers"); await shot("01-sign-in", "Committee sign-in");
  role = "committee"; await page.goto("https://staging.test/app/offers"); await shot("02-what-is-waiting", "Details to settle", "Date, Venue", "Ready to vote", "Clay for beginners");
  await row("robotics"); await shot("03-email-settle", "Settle before the vote", "Sat 16 Jan", "WPCG community hub is confirmed", "Yours to settle");
  assert.equal(await page.locator("[data-settle]").isDisabled(), true);
  await tap('[data-value="2027-01-23"]'); assert.equal(await page.locator("[data-settle]").innerText(), "Save");
  await tap('[data-pick="venue"]'); await bottom(); await shot("04-email-answered", "Send to the vote", "From the email", "Text 0491 570 156", "They ask 2 things");
  await tap("[data-settle]"); await shot("05-ready-to-vote", "Settled: ready to vote", "Sat 23 Jan, 9:30 am to 11:30 am", "Years 3 to 6");
  assert.deepEqual(sent.at(-1), ["settle", { id: 41, answers: { date: "2027-01-23", venue: "WPCG community hub" } }]);
  await tap("[data-vote=approve]"); await shot("06-vote", "Approve this?", "more than half of the committee");
  await tap("[data-cast=approve]"); await shot("07-one-vote", "Vote saved: 1 of 2"); assert.deepEqual(sent.at(-1), ["vote", { id: 41, vote: "approve" }]);
  await vote(); await shot("08-live", "Approved: it's live", "See it live");
  await back(); await row("yoga"); await page.locator("[data-in=description]").fill("A gentle sunrise yoga class, good for beginners. Bring a mat."); await tap("[data-ok]"); await shot("09-check-the-wording", "Use this wording", "WPCG takes bookings");
  await tap("[data-settle]"); assert.deepEqual(sent.at(-1), ["settle", { id: 42, answers: { description: "A gentle sunrise yoga class, good for beginners. Bring a mat." } }]);
  await vote(); await shot("10-booking-page-being-made", "Approved: waiting for the booking link", "Making the booking page");
  await page.waitForSelector("text=See it live", { timeout: 15000 }); await page.evaluate(() => scrollTo(0, 0)); await shot("11-booking-link-back", "Booking link is back", "TidyCal");
  await back(); await row("Watercolour"); await shot("12-vague-offer", "Ask the organiser", "Start and end time");
  await page.locator("[data-in=r_mode]").selectOption("text"); await page.locator("[data-in=s_start]").fill("10:00"); await page.locator("[data-in=s_end]").fill("11:30"); await bottom(); await shot("13-filled-in-by-phone", "Save");
  await back(); await row("Clay"); await shot("14-website-offer", "from the website", "Sat 13 Feb", "Sat 20 Feb", "They ask 1 thing");
  await page.goto("https://staging.test/form"); await settle();
  assert.deepEqual(await page.evaluate(() => { const c = document.querySelector(".wof").getBoundingClientRect(); return [...document.querySelectorAll(".wof input:not([type=radio]),.wof select,.wof textarea")].filter((e) => e.offsetParent && !e.closest("[aria-hidden]") && e.getBoundingClientRect().right > c.right - 10).map((e) => e.name); }), [], "a field sticks out of the form");
  await tap("button[type=submit]"); await shot("15-form-needs-a-look", "Needed.", "That is not an email address.");
  await page.locator("[name=title]").fill("Clay for beginners"); await page.locator("[value=hub]").check(); await page.locator("[name=reg_mode]").selectOption("email"); assert.equal(await page.locator("[data-regto]").isVisible(), true); assert.equal(await page.locator("[data-venue]").isVisible(), false);
  formOk = true; await tap("button[type=submit]"); await shot("16-form-sent", "the committee has it"); assert.equal(forms.at(-1).venue_kind, "hub"); assert.equal(forms.at(-1).company_fax, "");
  console.log("offers screens: all steps passed");
} catch (e) { console.error(`FAIL ${e.message}`); await page.screenshot({ path: path.join(OUT, "FAILED.png") }).catch(() => {}); process.exitCode = 1; }
await browser.close();
