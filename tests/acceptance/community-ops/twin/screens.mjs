#!/usr/bin/env node
// Event photos (#40): screenshots of every journey moment at 390 px, taken on the contract twin, for Gaurav's acceptance
// before any build (mock-complete). CI runs it after the twin suite (CHROME is set there) and uploads the folder.
//
//   node tests/acceptance/community-ops/twin/twin.mjs &   then   CHROME=<path> node tests/acceptance/community-ops/twin/screens.mjs [outDir]
import { createRequire } from "node:module";
import fs from "node:fs";
import path from "node:path";
import { fileURLToPath } from "node:url";

const HERE = path.dirname(fileURLToPath(import.meta.url));
const ROOT = path.resolve(HERE, "../../../..");
const require = createRequire(path.join(ROOT, "vendor/factory/acceptance-kit/package.json"));
const { chromium } = require("playwright-core");
const BASE = process.env.TWIN_URL ?? "http://127.0.0.1:8787";
const OUT = path.resolve(process.argv[2] ?? path.join(ROOT, "tests/acceptance/community-ops/reports/screens/event-photos"));
fs.mkdirSync(OUT, { recursive: true });

const browser = await chromium.launch({ executablePath: process.env.CHROME || undefined });
const page = await browser.newPage({ viewport: { width: 760, height: 900 }, deviceScaleFactor: 2 });
const shots = [];
async function shot(name, note) {
  await page.waitForTimeout(350);   // sheets slide in
  const file = path.join(OUT, `${name}.png`);
  await page.locator(".phone").screenshot({ path: file });
  shots.push({ file: path.basename(file), note });
  console.log("shot", name);
}
const open = async (p) => { await page.goto(BASE + p); await page.waitForLoadState("networkidle"); await page.waitForTimeout(200); };
const click = async (sel) => { await page.locator(sel).first().click(); await page.waitForLoadState("networkidle"); await page.waitForTimeout(250); };

await fetch(`${BASE}/__reset`, { method: "POST" });
await open("/app/e/9402/photos");                         await shot("01-qr-visitor", "QR scanned, not signed in: event, sign in, gallery strip");
await click("[data-signin]");                             await shot("02-signed-in-picker", "Signed in with the free Google role: choose photos, terms, send locked");
await click("#demo-sample");                              await shot("03-photos-picked", "3 photos picked, terms not ticked: send still locked");
await click("[data-terms]");                              await shot("04-terms-ticked", "Terms ticked: send ready");
await click("[data-sheet-open=terms]");                   await shot("05-terms-sheet", "The photo terms (placeholder text for WPCG's legal document)");
await click("#terms [data-sheet-close]");
await click("[data-send]");                               await shot("06-confirm-sheet", "Preview before sending: committee only, public only if approved");
await click("[data-confirm]");                            await shot("07-sent", "Sent for review; Your uploads shows it waiting");
await open("/app/e/9403/photos?as=wpcg_user");             await shot("08-event-closed", "An event more than 7 days past: photos closed, gallery offered");
await open("/app/committee?as=wpcg_admin");               await shot("09-committee-queue", "Committee votes: event photo uploads with thumbnails and vote pips, other types below");
const id = await page.locator("[data-vote=approve]").last().getAttribute("data-id");
await click(`[data-vote=approve][data-id="${id}"]`);       await shot("10-vote-sheet", "Approve confirms in a sheet");
for (let i = 0; i < 3; i++) {
  if (i) await click(`[data-vote=approve][data-id="${id}"]`);
  await click(`[data-cast][data-id="${id}"]`);
}
await shot("11-approved", "Third approval decides it: photos published");
await open("/app/e/9402/gallery");                         await shot("12-gallery", "Public gallery: approved photos only, for visitors too");
await click("[data-photo='0']");                           await shot("13-viewer", "Tap a photo: full view with Share");
await page.setViewportSize({ width: 390, height: 844 });
await open("/app/e/9402/photos?as=wpcg_user");
const wide = await page.evaluate(() => document.querySelector(".fx-app").scrollWidth);
console.log(`width check at 390: content ${wide}px`);
fs.writeFileSync(path.join(OUT, "index.json"), JSON.stringify({ taken: new Date().toISOString(), base: BASE, width_check_390: wide, shots }, null, 2));
await browser.close();
