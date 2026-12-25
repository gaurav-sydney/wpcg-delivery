// The P&C app walked end to end on a phone (Safari engine, iPhone 13), as its persona journeys use it.
// One checklist line per link, tab, button and route: where it goes, whether it loads, and whether it shows P&C data only.
// Journeys: design/community-ops/journeys/visitor-discover.flow.yaml (J-ALL-1: browse, open, ask; "never another
// tenant's"), pnc-publish-news.flow.yaml (P&C news reaches the app), #35 P&C Donation, brand-apps.feature (tabs, install).
// usage: PW=<path to a playwright package> node journeys/pnc-app-walk.mjs [base] [--shots dir]
// Exit 0 when every item passes; 1 otherwise. Prints JSON lines and a summary table.
import { createRequire } from "node:module";
import fs from "node:fs";
const require = createRequire(import.meta.url);
const pw = require(process.env.PW || "playwright-core");
const { devices } = pw;
const engine = pw[process.env.ENGINE || "webkit"]; // ENGINE=chromium where WebKit lacks system libraries (iPhone 13 emulation either way)
const args = process.argv.slice(2);
// The staging site's address comes from the pack's "sites", as everywhere else in the app (SITE-E1).
const STAGING = JSON.parse(fs.readFileSync(new URL("../pack/pnc.json", import.meta.url), "utf8")).sites.staging.wpcg;
const BASE = (args.find((a) => a.startsWith("http")) || `${STAGING}/pnc-app/`).replace(/\/?$/, "/");
const SITE = new URL(BASE).origin;
const SHOTS = args.includes("--shots") ? args[args.indexOf("--shots") + 1] : null;
if (SHOTS) fs.mkdirSync(SHOTS, { recursive: true });

const results = [];
const check = (id, item, ok, detail) => { results.push({ id, item, ok: !!ok, detail }); console.log(JSON.stringify({ id, ok: !!ok, item, detail })); };
const isTest = (t) => /\[TEST\]/i.test(t);

const pnc = await (await fetch(BASE + "api/index")).json();
const wpcg = await (await fetch(SITE + "/app/api/index")).json();
const titlesOf = (ix) => new Set([...(ix.pages || []).map((p) => p.title), ...(ix.records?.events || []).map((e) => e.title || e.name), ...(ix.records?.listings || []).map((l) => l.title || l.name), ...(ix.records?.partner_offers || []).map((o) => o.title || o.name)].filter(Boolean).map((t) => t.trim()));
// What the P&C owns, by the rule wpcg_pnc_owned() applies (pnc.php): events at the school, posts whose title names the
// school or the P&C. Taken from the WPCG index too, so a P&C build that briefly lost its events does not turn the
// P&C's own items into "leaks"; that build shows as N8/E3 failing instead.
const SCHOOL = "Wentworth Point Public School";
const pncByRule = (t) => t.includes(SCHOOL) || /P\s*&\s*C|P&amp;C/.test(t);
const pncTitles = new Set([...titlesOf(pnc), ...(pnc.home?.events || []).map((e) => e.name), ...(pnc.home?.news || []).map((n) => n.title),
  ...(wpcg.records?.events || []).filter((e) => e.venue === SCHOOL).map((e) => e.name)].filter(Boolean).map((t) => t.trim()));
const wpcgOnly = [...titlesOf(wpcg)].filter((t) => !pncTitles.has(t) && !pncByRule(t));
const pncEvents = (wpcg.records?.events || []).filter((e) => e.venue === SCHOOL).map((e) => e.name.trim());
const realPosts = (pnc.pages || []).filter((p) => !/\/event\//.test(p.url) && !isTest(p.title) && !/^\/?(about|contact|join)/.test(new URL(p.url).pathname.slice(1)));

const browser = await engine.launch();
const ctx = await browser.newContext({ ...devices["iPhone 13"] });
const page = await ctx.newPage();
const shot = async (name) => SHOTS && page.screenshot({ path: `${SHOTS}/${name}.png` });
const open = async (route) => { await page.goto(BASE + route, { waitUntil: "networkidle" }); await page.waitForTimeout(600); };
const visibleText = () => page.evaluate(() => document.body.innerText);
const leaks = (text) => wpcgOnly.filter((t) => t.length > 8 && text.includes(t));
const status = async (url) => { try { const r = await fetch(url, { redirect: "follow" }); return r.status; } catch { return 0; } };
const tapAndFollow = async (locator) => {
  const before = page.url();
  const [popup] = await Promise.all([ctx.waitForEvent("page", { timeout: 2500 }).catch(() => null), locator.click({ timeout: 4000 }).catch(() => null)]);
  if (popup) { await popup.waitForLoadState("load").catch(() => {}); const u = popup.url(); const t = await popup.evaluate(() => document.body.innerText).catch(() => ""); await popup.close(); return { url: u, text: t, popup: true }; }
  await page.waitForLoadState("networkidle").catch(() => {}); await page.waitForTimeout(700);
  return { url: page.url(), text: await visibleText(), moved: page.url() !== before };
};
const pncBranded = (url, text) => url.startsWith(BASE) || /pnc\./.test(new URL(url).host) || /wpcg_brand=pnc/.test(url) || /Wentworth Point Public School P&C|WPPS P&C/.test(text);

// --- Now (J-ALL-1 browse) ---
await open("");
let text = await visibleText();
check("N1", "Now opens with the P&C's name", /WPPS P&C|Wentworth Point Public School P&C/.test(text), (await page.title()));
await shot("01-now");
for (const tab of ["Events", "Ask", "More", "Now"]) {
  await open(""); const r = await tapAndFollow(page.getByRole("navigation").getByText(tab, { exact: true }).first());
  const want = { Events: /events/, Ask: /ask/, More: /more/, Now: /pnc-app\/$/ }[tab];
  check(`T-${tab}`, `Tab "${tab}" opens its screen in the P&C app`, want.test(r.url) && r.url.startsWith(BASE), r.url);
}
await open("");
// News cards only (the section's "See all" is a link too).
const newsCards = await page.locator("a.list-row").evaluateAll((as) => as.filter((a) => a.closest("section")?.innerText.includes("Latest news")).map((a) => ({ t: a.innerText.trim().split("\n").slice(-2, -1)[0] || a.innerText.trim(), h: a.href })));
const shownNews = newsCards.map((c) => c.t);
check("N2", "Latest news shows no test notices", !shownNews.some(isTest), shownNews.join(" | "));
check("N3", `Latest news shows the P&C's real posts (${realPosts.map((p) => p.title).join("; ")})`, realPosts.length > 0 && realPosts.some((p) => text.includes(p.title)), `shown: ${shownNews.join(" | ")}`);
check("N8", `Now shows the P&C's events (${pncEvents.join("; ")})`, pncEvents.length > 0 && pncEvents.every((t) => text.includes(t)) && !/No events yet/.test(text), pncEvents.filter((t) => !text.includes(t)).join(", ") || "all shown");
{ const r = await tapAndFollow(page.locator("section", { hasText: "Latest news" }).getByText("See all", { exact: true }).first());
  const listsAll = realPosts.every((p) => r.text.includes(p.title));
  check("N4", "News \"See all\" opens a page listing every P&C post", r.moved && r.url.startsWith(BASE) && listsAll && !isTest(r.text), `${r.url} (${listsAll ? "all posts listed" : "posts missing"})`);
  if (r.moved) {
    await shot("02-all-posts");
    const post = await tapAndFollow(page.locator("main a").first()); const s = await status(post.url);
    check("N4b", "A post on the all-posts page opens it (loads, P&C-branded)", r.moved && s === 200 && /\/view\?u=/.test(post.url) && pncBranded(post.url, post.text), `${post.url} -> ${s}`);
  } else check("N4b", "A post on the all-posts page opens it (loads, P&C-branded)", false, "no all-posts page"); }
await open("");
{ const first = page.locator("section", { hasText: "Latest news" }).locator("a.list-row").first();
  const r = await tapAndFollow(first); const s = await status(r.url);
  check("N5", "A news card opens its post (loads, P&C-branded)", s === 200 && pncBranded(r.url, r.text), `${r.url} -> ${s}`); }
await open("");
{ const r = await tapAndFollow(page.locator("section", { hasText: "Recent events" }).locator("a").first()); const s = await status(r.url);
  check("N6", "An event card on Now opens the event (loads, P&C-branded)", s === 200 && pncBranded(r.url, r.text), `${r.url} -> ${s}`); }
await open("");
{ const r = await tapAndFollow(page.locator('header a[href*="alerts"], header button').last());
  const bad = (r.text.match(/.*\[TEST\].*/g) || []);
  check("N7", "The bell opens the P&C's alerts, with no test notices", /alerts/.test(r.url) && r.url.startsWith(BASE) && bad.length === 0, `${r.url}; test lines: ${bad.length}`);
  await shot("03-alerts"); }

// --- Events ---
await open("events"); text = await visibleText(); await shot("04-events");
check("E1", "Events lists only P&C events", leaks(text).length === 0, `leaks: ${leaks(text).join(", ") || "none"}`);
check("E3", "Events shows the P&C's events, past ones included, when nothing is coming up", pncEvents.length > 0 && pncEvents.every((t) => text.includes(t)), pncEvents.filter((t) => !text.includes(t)).join(", ") || "all shown");
{ const r = await tapAndFollow(page.locator("main a").first()); const s = await status(r.url);
  check("E2", "An event card opens the event (loads, P&C-branded)", s === 200 && pncBranded(r.url, r.text), `${r.url} -> ${s}`); }

// --- Ask (J-ALL-1 ask) ---
await open("ask");
const chips = await page.locator("main button").allInnerTexts();
for (const [i, chip] of chips.slice(0, 3).entries()) {
  await open("ask"); await page.locator("main button").nth(i).click().catch(() => {}); await page.waitForTimeout(2500);
  const t = await visibleText(); check(`A${i + 1}`, `Ask: "${chip.replace(/\s*›$/, "").trim()}" answers with P&C items only`, t.length > 200 && leaks(t).length === 0, `leaks: ${leaks(t).join(", ") || "none"}`);
}
await open("ask");
{ const box = page.locator("textarea, input[type=text], input:not([type])").last();
  await box.fill("How do I donate to the P&C?").catch(() => {}); await box.press("Enter").catch(() => {}); await page.waitForTimeout(3000);
  const t = await visibleText(); await shot("05-ask-donate");
  check("A4", "Ask: \"How do I donate to the P&C?\" answers with the P&C Donation", /donat/i.test(t) && /P&C/.test(t) && leaks(t).length === 0, t.split("\n").filter((l) => /donat/i.test(l)).slice(0, 2).join(" / ")); }

// --- More (#35, about the P&C) ---
await open("more"); text = await visibleText(); await shot("06-more");
const moreLinks = await page.locator("main a").evaluateAll((as) => as.map((a) => ({ t: a.innerText.trim().replace(/\s+/g, " ").slice(0, 40), h: a.href })));
for (const [i, l] of moreLinks.entries()) {
  const s = await status(l.h); let ok = s === 200, note = "";
  if (/checkout/.test(l.h)) { const body = await (await fetch(l.h)).text(); ok = ok && /P&(amp;)?C Donation/i.test(body); note = /P&(amp;)?C Donation/i.test(body) ? "names the P&C Donation" : "doesn't name the P&C Donation"; }
  check(`M${i + 1}`, `More: "${l.t}"`, ok, `${l.h} -> ${s} ${note}`);
}

// --- Install and routes ---
{ const m = await (await fetch(BASE + "manifest.webmanifest")).json(); const icon = m.icons?.[0] ? await status(new URL(m.icons[0].src, BASE).href) : 0;
  check("I1", "Installs as the P&C's own app (manifest name, scope, icon)", /P&C/.test(m.name) && m.scope && icon === 200, `${m.name} / ${m.short_name}, scope ${m.scope}, icon ${icon}`); }
{ await open("news"); const t = await visibleText(); const missing = realPosts.filter((p) => !t.includes(p.title)).map((p) => p.title);
  check("R-news", "/news is the all-posts page: every P&C post, no test posts, nothing WPCG-only", page.url() === BASE + "news" && !missing.length && !isTest(t) && leaks(t).length === 0, `${page.url()}; missing: ${missing.join(", ") || "none"}; leaks: ${leaks(t).join(", ") || "none"}`); }
for (const route of ["find", "deals", "view"]) {
  await open(route); const t = await visibleText();
  check(`R-${route}`, `/${route} (not a P&C screen) goes to Now, with no WPCG-only items`, page.url() === BASE && leaks(t).length === 0, `${page.url()}; leaks: ${leaks(t).join(", ") || "none"}`);
}
await browser.close();
const failed = results.filter((r) => !r.ok);
console.log("\n| Id | Item | Result | Detail |\n| --- | --- | --- | --- |");
for (const r of results) console.log(`| ${r.id} | ${r.item} | ${r.ok ? "PASS" : "FAIL"} | ${String(r.detail).replace(/\|/g, "/").slice(0, 160)} |`);
console.log(`\n${results.length - failed.length}/${results.length} pass`);
process.exit(failed.length ? 1 : 0);
