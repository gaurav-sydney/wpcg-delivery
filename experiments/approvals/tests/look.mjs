#!/usr/bin/env node
// AC-B15 (#60): the committee's Offers screens look like the rest of the app. The measure is the app itself: its built
// files are opened beside screen.html at 390 px and what a person sees is compared, so a change to the app's brand pack
// shows here too.   CHROME=<path> node experiments/approvals/tests/look.mjs [outDir]
import { createRequire } from "node:module";
import { execFileSync } from "node:child_process";
import assert from "node:assert/strict";
import fs from "node:fs";
import path from "node:path";
import { fileURLToPath } from "node:url";

const HERE = path.dirname(fileURLToPath(import.meta.url)), ROOT = path.resolve(HERE, "../../..");
const { chromium } = createRequire(path.join(ROOT, "vendor/factory/acceptance-kit/package.json"))("playwright-core");
const APP = path.join(ROOT, "experiments/pwa/app/wordpress/mu-plugins/wpcg-app/app"), OUT = process.argv[2];
const kit = (f) => fs.readFileSync(path.join(ROOT, "design/community-ops/wireframes/kit", f), "utf8");
const d = Object.values(JSON.parse(execFileSync("php", [path.join(HERE, "snaps.php")], { encoding: "utf8" })).robotics).find((x) => x.link);
const offers = (boot) => Object.entries({ "/*TOKENS*/": kit("tokens.css"), "/*BRAND*/": kit("wpcg.css"), "/*KIT*/": kit("kit.css"), "/*KITJS*/": kit("kit.js"), '"__BOOT__"': JSON.stringify({ base: "/app/", nonce: "n", login: "/in", today: "2026-12-24", lists: null, item: null, holds: true, ...boot }) })
  .reduce((h, [k, v]) => h.replace(k, () => v), fs.readFileSync(path.join(HERE, "../wordpress/mu-plugins/wpcg-approvals/offers/screen.html"), "utf8"));

const browser = await chromium.launch({ executablePath: process.env.CHROME || undefined });
const page = await (await browser.newContext({ viewport: { width: 390, height: 844 }, deviceScaleFactor: 2, isMobile: true, serviceWorkers: "block" })).newPage();
let boot = {};
await page.route("https://look.test/**", (r) => {
  const p = new URL(r.request().url()).pathname, f = path.join(APP, p.replace("/app/", ""));
  if (p.startsWith("/app/offers")) return r.fulfill({ contentType: "text/html", body: offers(boot) });
  if (p.startsWith("/app/api/")) return r.fulfill(p.endsWith("/session") ? { json: { signedIn: false } } : { status: 404, json: {} });
  if (/\.\w+$/.test(p)) return fs.existsSync(f) ? r.fulfill({ path: f }) : r.fulfill({ status: 404 });
  return r.fulfill({ contentType: "text/html", body: fs.readFileSync(path.join(APP, "index.html"), "utf8") });
});
/** What a person sees of the frame, read from the drawn page. */
const look = (o) => page.evaluate(({ bar, tabs, on, block }) => {
  const css = (e, ...k) => Object.fromEntries(k.map((x) => [x, getComputedStyle(e)[x]]));
  const drawn = (x) => { const u = x.querySelector("use"); return (u ? document.querySelector(u.getAttribute("href")) : x).querySelector("path")?.getAttribute("d"); };
  const b = document.querySelector(bar), logo = b.querySelector("img"), bell = b.querySelector('[aria-label^="Alerts"]'), title = b.querySelector("h1, span"), t = [...document.querySelectorAll(tabs)], e = document.querySelector(block), a = e?.querySelector(".primary, .fx-button--primary");
  return {
    page: css(document.querySelector(".fx-app") || document.body, "backgroundColor", "color", "fontFamily"),
    bar: { ...css(b, "backgroundColor", "color"), height: b.offsetHeight, wide: b.offsetWidth }, title: css(title, "fontSize", "fontWeight", "color", "fontFamily"),
    logo: logo && [new URL(logo.src).pathname, logo.width, logo.naturalWidth > 0], bell: bell && [drawn(bell), getComputedStyle(bell).color],
    tabs: t.map((x) => [x.innerText.trim(), drawn(x), getComputedStyle(x).color]),
    on: (() => { const x = document.querySelector(on); return x && css(x, "backgroundColor"); })(),
    block: e && css(e, "backgroundColor", "borderTopStyle", "borderTopColor", "borderRadius", "textAlign"), button: a && css(a, "backgroundColor", "color", "borderRadius", "fontSize", "fontWeight", "height"),
  };
}, o);
const OF = { bar: ".fx-appbar", tabs: ".fx-nav__item", on: '.fx-nav__item[aria-current="page"] svg', block: ".fx-empty" };
const open = async (p, b = {}) => { boot = b; await page.goto(`https://look.test/app/${p}`, { waitUntil: "networkidle" }); await page.waitForTimeout(300); if (OUT) await page.screenshot({ path: path.join(OUT, `look-${p.replace("/", "-")}.png`) }); };
let bad = 0;
const same = (what, got, want) => { try { assert.deepEqual(got, want); console.log("PASS", what); } catch { bad++; console.log("FAIL", what, "\n  offers:", JSON.stringify(got), "\n  app:   ", JSON.stringify(want)); } };
try {
  await open("more"); const more = await look({ bar: "header", tabs: "nav button", on: "nav button.on svg", block: ".none" });
  await open("approvals"); const app = await look({ bar: "header", tabs: "nav button", on: ".none", block: ".empty" });
  await open("offers", { role: "visitor" }); const sign = await look(OF);
  for (const k of ["page", "bar", "title", "logo", "bell", "block", "button"]) same(`AC-B15 sign-in: ${k}`, sign[k], app[k]);
  same("AC-B15 the same tabs, icons and highlight", [sign.tabs, sign.on], [more.tabs, more.on]);
  same("AC-B15 each tab opens the app's own screen", await page.$$eval(".fx-nav__item", (a) => a.map((x) => x.pathname)), JSON.parse(fs.readFileSync(path.join(ROOT, "experiments/pwa/app/pack/wpcg.json"), "utf8")).tabs.map((t) => `/app${t.path}`));
  for (const [n, p, b] of [["list", "offers", { role: "committee", lists: { settle: [], vote: [], decided: [d] } }], ["one offer", "offers/7", { role: "committee", item: d }]]) {
    await open(p, b); const x = await look(OF);
    same(`AC-B15 ${n}: bar, logo, bell and tabs`, [x.page, x.bar, x.title, x.logo, x.bell, x.tabs, x.on], [app.page, app.bar, app.title, app.logo, app.bell, more.tabs, more.on]);
  }
} finally { await browser.close(); }
console.log(bad ? `${bad} failed` : "all the same"); process.exit(bad ? 1 : 0);
