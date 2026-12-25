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
const APP = path.join(ROOT, "experiments/pwa/app/wordpress/mu-plugins/wpcg-app/app");
const kit = (f) => fs.readFileSync(path.join(ROOT, "design/community-ops/wireframes/kit", f), "utf8");
const html = (boot) => fs.readFileSync(path.join(OFFERS, "screen.html"), "utf8").replace("/*TOKENS*/", () => kit("tokens.css")).replace("/*BRAND*/", () => kit("wpcg.css")).replace("/*KIT*/", () => kit("kit.css"))
  .replace("/*KITJS*/", () => kit("kit.js")).replace('"__BOOT__"', () => JSON.stringify({ base: "/app/", nonce: "n", login: "/wp-login.php", test: true, today: "2026-12-24", lists: null, item: null, ...boot }).replace(/</g, "\\u003c"));

const now = { robotics: "settle", yoga: "settle", clay: "settle", pat: "settle", taichi: "settle", guestpost: "review", late: "over" };
const byId = { 41: "robotics", 42: "yoga", 46: "clay", 44: "pat", 45: "guestpost", 47: "late", 48: "taichi" };
const extra = {}, item = (n) => ({ ...snaps[n][now[n]], ...extra[n] });
const lists = () => { const all = Object.keys(now).map(item); return { settle: all.filter((d) => d.status === "needs_details"), vote: all.filter((d) => d.status === "review"), decided: all.filter((d) => ["approved", "dropped"].includes(d.status)) }; };
const sent = [];
let looks = 0, broken = "";
function answer(route, q, body) {
  if (route === "offers") return lists();
  if (route === "menu") return { tiles: role === "committee" ? [{ title: "Offers", line: "3 waiting for the committee", path: "offers", count: 3 }] : [] };
  if (route === "offer") { const n = byId[q.get("id")]; if (n === "yoga" && now.yoga === "waiting" && ++looks > 1) now.yoga = "times"; return { item: item(n) }; }
  sent.push([route, body]); const n = byId[body.id];
  if (route === "settle") now[n] = "review";
  if (route === "move" && body.to === "vote_again") extra[n] = {};
  else if (route === "move") now[n] = { change: "change", drop: "dropped", back: "settle", take_down: "off", put_back: "live" }[body.to];
  if (route === "rebook") now[n] = "live";
  if (route === "booked") now[n] = "booked";
  if (route === "vote") now[n] = n === "yoga" ? "waiting" : now[n] === "review" ? "voted" : "times";
  return { ok: true, item: item(n) };
}

const browser = await chromium.launch({ executablePath: process.env.CHROME || undefined });
const page = await browser.newPage({ viewport: { width: 390, height: 844 }, deviceScaleFactor: 2, isMobile: true });
page.on("pageerror", (e) => { console.error(e); process.exitCode = 1; });
let role = "committee"; const forms = []; let formOk = false;
await page.route("https://staging.test/**", async (r) => {
  const u = new URL(r.request().url());
  if (broken === "offline" && u.pathname.startsWith("/app/api/")) return r.abort("internetdisconnected");
  if (broken === "signedout" && u.pathname.startsWith("/app/api/")) return u.pathname.endsWith("session") ? r.fulfill({ json: { signedIn: false, nonce: "" } }) : r.fulfill({ status: 403, json: { error: "Please sign in again." } });
  if (u.pathname.startsWith("/app/api/approvals/")) return r.fulfill({ json: answer(u.pathname.split("/").pop(), u.searchParams, r.request().postDataJSON()) });
  if (u.pathname === "/form-in") { forms.push(r.request().postDataJSON()); return formOk ? r.fulfill({ status: 201, json: { ok: true } }) : r.fulfill({ status: 422, json: { message: "Some answers need a look.", fields: { date: "Needed.", email: "That is not an email address." } } }); }
  if (u.pathname === "/form") return r.fulfill({ contentType: "text/html", body: `<!doctype html><meta name="viewport" content="width=device-width"><body style="margin:0;background:#f7f5ef;font-family:sans-serif;padding:16px 12px">${fs.readFileSync(path.join(OFFERS, "form.html"), "utf8").replace("__ACTION__", "/form-in").replaceAll("__TODAY__", "2026-12-24")}` });
  // The app's own built files, with the lines the server adds, so the tile is seen where it will be (AC-V7).
  if (u.pathname === "/app/api/index") return r.fulfill({ json: { ...JSON.parse(fs.readFileSync(path.join(ROOT, "capabilities/agentic-web/community-assistant/plugin/fx-agentic-wpcg/assistant/tests/fixtures/site-content.json"), "utf8")), home: { stats: [], events: [], classes: [], deals: [], featured: [], news: [], newsletter: null, actions: [{ label: "Offer a class", url: "https://staging.test/offer-a-class/" }, { label: "Submit a deal", url: "https://forms.example/older" }] } } });
  if (u.pathname.startsWith("/app/api/")) return r.fulfill({ status: 404, json: {} });
  if (u.pathname === "/app/more") return r.fulfill({ contentType: "text/html", body: fs.readFileSync(path.join(APP, "index.html"), "utf8").replace("</body>", () => `<script>${fs.readFileSync(path.join(OFFERS, "menu.js"), "utf8").replace("__BASE__", "/app/")}</script></body>`) });
  const built = path.join(APP, u.pathname.replace("/app/", ""));
  if (u.pathname.startsWith("/app/") && /\.\w+$/.test(u.pathname)) return fs.existsSync(built) ? r.fulfill({ path: built }) : r.fulfill({ status: 404 });
  if (u.pathname === "/offer-a-class/") return r.fulfill({ contentType: "text/html", body: "the form" });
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
  await tap("[data-link-phone]"); await page.waitForSelector("text=First turn on alerts in the app"); await page.goto("https://staging.test/app/offers"); await settle();
  await row("robotics"); await shot("03-email-settle", "Settle before the vote", "Sat 16 Jan", "WPCG community hub is confirmed", "Yours to settle");
  assert.equal(await page.locator("[data-settle]").isDisabled(), true);
  await tap('[data-value="2027-01-23"]'); assert.equal(await page.locator("[data-settle]").innerText(), "Save");
  await tap('[data-pick="venue"]'); assert.equal(await page.locator("[data-settle]").innerText(), "Save");
  await tap("[data-ok=r_show]"); assert.equal(await page.locator("[data-settle]").innerText(), "Save", "places are still open");
  await page.locator("[data-in=capacity]").fill("12"); assert.equal(await page.locator("[data-settle]").innerText(), "Send to the vote");
  await page.locator('[data-key="registration"]').scrollIntoViewIfNeeded(); await shot("04-tick-their-number", "How people register", "How many places", "Show 0491 570 156 on the class page", "Nothing else of theirs is shown");
  await tap("[data-settle]"); await shot("05-ready-to-vote", "Settled: ready to vote", "Sat 23 Jan, 9:30 am to 11:30 am", "Years 3 to 6", "Booking page, or text 0491 570 156", "Shown");
  assert.deepEqual(sent.at(-1), ["settle", { id: 41, answers: { date: "2027-01-23", venue: "WPCG community hub", registration: { mode: "text", to: "0491 570 156", show: true }, capacity: 12 } }]);
  await tap("[data-sheet=change]"); await shot("06-change-sheet", "Change the details?", "Votes so far are cleared"); await tap("[data-move=change]"); assert.deepEqual(sent.at(-1), ["move", { id: 41, to: "change" }]);
  await tap("[data-add-slot]"); await page.locator('[data-slot="2.start"]').fill("11:45"); await page.locator('[data-slot="2.end"]').fill("12:30"); await page.locator('[data-slot="2.label"]').fill("Years 7 and up");
  await tap("[data-rest]"); assert.equal(await page.locator("[data-ok=r_show]").getAttribute("aria-checked"), "false", "the rest never ticks a phone number");
  await page.locator("[data-in=r_mode]").selectOption("tidycal"); await page.locator("[data-in=capacity]").fill("14"); await page.locator('[data-key="sessions"]').scrollIntoViewIfNeeded(); await shot("07-three-sessions", "Session 3, who it's for", "These times are right");
  await page.locator('[data-key="registration"]').scrollIntoViewIfNeeded(); await shot("08-booking-page-only", "How many places");
  await tap("[data-settle]"); { const a = sent.at(-1)[1].answers; assert.equal(a.sessions.length, 3); assert.deepEqual([a.registration, a.capacity, a.date], [{ mode: "tidycal", to: "" }, 14, "2027-01-23"]); }
  await tap("[data-vote=approve]"); await shot("09-vote", "Approve this?", "website and TidyCal together", "more than half of the committee", "0491 570 156 will be on the public page");
  await tap("[data-cast=approve]"); await shot("10-one-vote", "Vote saved: 1 of 2"); assert.deepEqual(sent.at(-1), ["vote", { id: 41, vote: "approve" }]);
  await vote(); await bottom(); await shot("11-set-both-times", "Set the booking time", "Sat 23 Jan, 9:30 am", "Sat 23 Jan, 10:30 am to 11:30 am", "Right", "To set");
  await tap("[data-rebook]"); await bottom(); await shot("12-live-on-both", "Website and TidyCal", "Together", "0 people", "Correct the name or places");
  await tap("[data-sheet=amend]"); await page.locator("[data-in=a_places]").fill("16"); await shot("13-correct-the-places", "It changes on the website and TidyCal together"); await tap("[data-amend]"); assert.deepEqual(sent.at(-1), ["amend", { id: 41, title: "Free holiday robotics mornings for local families", capacity: 16 }]);
  await tap("[data-sheet=take_down]"); assert.equal(await page.locator('[data-move="take_down"]').isDisabled(), true); await page.locator("[data-in=reason]").fill("The hub is not free that morning"); await shot("14-take-it-off", "5 people booked", "Their bookings stay in TidyCal", "Reason");
  await tap('[data-move="take_down"]'); assert.deepEqual(sent.at(-1), ["move", { id: 41, to: "take_down", reason: "The hub is not free that morning" }]); await shot("15-off-the-site", "Off the site", "The hub is not free that morning", "Put it back");
  await tap('[data-move="put_back"]'); assert.deepEqual(sent.at(-1), ["move", { id: 41, to: "put_back" }]);
  await back(); await row("yoga"); await page.locator("[data-in=description]").fill("A gentle sunrise yoga class, good for beginners. Bring a mat."); await tap("[data-ok]"); await shot("16-check-the-wording", "Use this wording", "Booking page", "Change");
  await tap("[data-settle]"); assert.deepEqual(sent.at(-1), ["settle", { id: 42, answers: { description: "A gentle sunrise yoga class, good for beginners. Bring a mat." } }]);
  await vote(); await shot("17-booking-page-being-made", "Approved: making its booking page", "Making the booking page");
  await page.waitForSelector("text=Check again", { timeout: 15000 }); await bottom(); await shot("18-set-its-time", "Set the booking time", "Sun 7 Feb, 7:00 am", "To set");
  await tap("[data-rebook]"); assert.deepEqual(sent.at(-1), ["rebook", { id: 42 }]); await shot("19-live", "It's live on the website and TidyCal");
  await back(); await row("Watercolour"); await shot("20-vague-offer", "Ask the organiser", "Start and end time");
  await page.locator('[data-slot="0.start"]').fill("10:00"); await page.locator('[data-slot="0.end"]').fill("11:30"); await page.locator("[data-in=r_mode]").selectOption("email"); await page.locator("[data-in=r_to]").fill("pat@seniors.example"); await bottom(); await shot("21-filled-in-by-phone", "Save", "Show pat@seniors.example on the class page", "This isn't going ahead");
  await tap("[data-sheet=drop]"); await shot("22-drop-sheet", "Drop this offer?", "Nobody is told"); await tap("[data-move=drop]"); await shot("23-dropped", "Dropped: it won't go ahead", "Bring it back"); assert.deepEqual(sent.at(-1), ["move", { id: 44, to: "drop" }]);
  await tap("[data-move=back]"); assert.deepEqual(sent.at(-1), ["move", { id: 44, to: "back" }]); assert.equal(await page.locator("[data-settle]").count(), 1);
  await back(); await row("Clay"); await shot("24-website-offer", "from the website", "Sat 13 Feb", "Sat 20 Feb", "They ask 1 thing");
  await back(); await row("Tai chi"); await page.locator('[data-key="organiser"]').scrollIntoViewIfNeeded(); await shot("28-a-persons-name", "Who runs it", "Show Lee Sample on the page", "Anyone can see it there", "Another name");
  await tap('[data-pick="organiser"]'); broken = "offline"; await tap("[data-settle]"); await shot("29-no-connection", "No connection. Check it, then try again"); assert.equal(await page.locator('[data-pick="organiser"]').getAttribute("aria-checked"), "true", "what was ticked is kept");
  broken = "signedout"; await tap("[data-settle]"); await shot("30-signed-out", "You're signed out", "Sign in"); broken = "";
  await back(); await row("Kite making"); await shot("31-its-day-has-passed", "Day passed", "Its day has passed", "Change the details", "Run by", "They wrote again", "Read it in the group's mailbox"); assert.equal(await page.locator("[data-vote=approve]").count(), 0);
  const alone = { committee: 1, needed: 1, rule: "Your vote decides." }; extra.guestpost = alone; await back(); await row("Five birds"); await tap("[data-vote=approve]"); await shot("32-only-your-vote", "Approve this?", "Your vote decides."); await tap("[data-sheet-close]");
  extra.guestpost = { stuck: true }; await page.reload(); await settle(); await shot("33-vote-cant-be-finished", "This vote can't be finished", "The committee has changed", "Start the vote again"); assert.equal(await page.locator("[data-vote=approve]").count(), 0);
  await tap("[data-move=vote_again]"); assert.deepEqual(sent.at(-1), ["move", { id: 45, to: "vote_again" }]); assert.equal(await page.locator("[data-vote=approve]").count(), 1);
  await page.goto("https://staging.test/form"); await settle();
  await tap("[data-more]"); await page.locator("[name=start2]").fill("11:15");
  assert.deepEqual(await page.evaluate(() => { const c = document.querySelector(".wof").getBoundingClientRect(); return [...document.querySelectorAll(".wof input:not([type=radio]),.wof select,.wof textarea")].filter((e) => e.offsetParent && !e.closest("[aria-hidden]") && e.getBoundingClientRect().right > c.right - 10).map((e) => e.name); }), [], "a field sticks out of the form");
  await tap("button[type=submit]"); await shot("25-form-needs-a-look", "Needed.", "That is not an email address.", "Who the second is for");
  await page.locator("[name=title]").fill("Clay for beginners"); await page.locator("[value=hub]").check(); await page.locator("[name=reg_mode]").selectOption("email"); assert.equal(await page.locator("[data-regto]").isVisible(), true); assert.equal(await page.locator("[data-venue]").isVisible(), false);
  formOk = true; await tap("button[type=submit]"); await shot("26-form-sent", "the committee has it"); assert.equal(forms.at(-1).venue_kind, "hub"); assert.equal(forms.at(-1).start2, "11:15"); assert.equal(forms.at(-1).company_fax, "");
  await page.goto("https://staging.test/app/more"); await page.waitForSelector("[data-committee]", { timeout: 8000 }); await shot("27-in-the-app-menu", "For the committee", "3 waiting for the committee", "Offer a class");
  assert.equal(await page.locator("[data-committee]").count(), 1); await tap('a[href*="/offer-a-class"]'); assert.equal(new URL(page.url()).pathname, "/offer-a-class/");
  role = "visitor"; await page.goto("https://staging.test/app/more"); await page.waitForSelector(".join-page"); await settle(); assert.equal(await page.locator("[data-committee]").count(), 0, "a visitor sees no committee tile");
  console.log("offers screens: all steps passed");
} catch (e) { console.error(`FAIL ${e.message}`); await page.screenshot({ path: path.join(OUT, "FAILED.png") }).catch(() => {}); process.exitCode = 1; }
await browser.close();
