#!/usr/bin/env node
// Offers by email (#51): clicks through the whole journey on the contract twin at 390 px and takes a picture of each moment.
// It fails when an expected text is missing, so it is the end-to-end check of AC-O11 as well as the pictures for review.
//
//   node tests/acceptance/community-ops/twin/twin.mjs &   then   CHROME=<path> node tests/acceptance/community-ops/twin/screens-offers.mjs [outDir]
import { createRequire } from "node:module";
import fs from "node:fs";
import path from "node:path";
import { fileURLToPath } from "node:url";

const ROOT = path.resolve(path.dirname(fileURLToPath(import.meta.url)), "../../../..");
const { chromium } = createRequire(path.join(ROOT, "vendor/factory/acceptance-kit/package.json"))("playwright-core");
const BASE = process.env.TWIN_URL ?? "http://127.0.0.1:8787";
const OUT = path.resolve(process.argv[2] ?? path.join(ROOT, "tests/acceptance/community-ops/reports/screens/offers"));
fs.mkdirSync(OUT, { recursive: true });

const browser = await chromium.launch({ executablePath: process.env.CHROME || undefined });
const page = await browser.newPage({ viewport: { width: 760, height: 900 }, deviceScaleFactor: 2 });
page.on("pageerror", (e) => { throw e; });
const phone = page.locator(".phone");
const settle = async () => { await page.waitForLoadState("networkidle"); await page.waitForTimeout(350); };
async function shot(name, ...texts) {
  await settle();
  const seen = (await phone.innerText()).toLowerCase();
  for (const t of texts) if (!seen.includes(t.toLowerCase())) throw new Error(`${name}: "${t}" is not on the screen`);
  await phone.screenshot({ path: path.join(OUT, `${name}.png`) });
  console.log("shot", name);
}
const demo = async (text) => { await page.locator(".demo button", { hasText: text }).click(); await settle(); };
const tap = async (sel) => { await phone.locator(sel).first().click(); await settle(); };
const openOffer = async (title) => { await phone.locator(".fx-row--nav", { hasText: title }).click(); await settle(); };
const approve = async (times) => { for (let i = 0; i < times; i++) { await tap("[data-vote=approve]"); await tap("[data-cast]"); } };
const down = async () => { await page.evaluate(() => { const c = document.querySelector(".phone .scroll"); c.scrollTop = c.scrollHeight; }); };

await fetch(`${BASE}/__reset`, { method: "POST" });
try {
  await page.goto(`${BASE}/app/offers?as=wpcg_admin`); await settle();
  await demo("Robotics: two dates");                 await shot("01-email-becomes-an-offer", "New offer by email", "Free holiday robotics morning", "3 open", "Date, Venue");
  await openOffer("robotics");                       await shot("02-what-is-open", "Settle before the vote", "Sat 16 Jan", "Sat 23 Jan", "is confirmed", "Yours to settle");
  await down();                                      await shot("03-what-the-email-gave", "From the email", "Kindergarten to Year 2", "They ask 3 things", "Booking page, or text 0491 570 156");
  await tap("[data-value='2027-01-23']"); await tap("[data-answer=venue]"); await phone.locator("[data-number=capacity]").fill("12"); await phone.locator("[data-number=capacity]").blur(); await settle();
                                                     await shot("04-settled", "Send to the vote");
  await tap("[data-settle]");                        await shot("05-ready-to-vote", "Settled: ready to vote", "Sat 23 Jan, 9:30 am to 11:30 am");
  await approve(3);                                  await shot("06-approved-making-its-pages", "waiting for the booking link", "Making the booking page", "Draft, not shown");
  await demo("TidyCal link comes back");             await shot("06b-live-on-both", "it's live", "See it live");
  await tap("[data-go^='e/']");                      await shot("07-class-page", "Saturday 23 January", "Years 3 to 6", "Text to register");
  await demo("Yoga: wants WPCG"); await openOffer("Sunrise yoga"); await shot("08-nothing-open", "Booking page", "Approve");
  await approve(3);                                  await shot("09-waiting-for-the-link", "waiting for the booking link", "Making the booking page");
  await demo("TidyCal link comes back");             await shot("10-link-is-back", "it's live", "See it live");
  await tap("[data-go^='e/']");                      await shot("11-class-page-with-booking", "Book a place", "$10");
  await demo("Painting: vague"); await openOffer("Watercolour"); await shot("12-vague-offer", "6 open", "Waiting on organiser");
  await demo("Advert");                              await shot("13-advert-left-out", "Not an offer: left out");
  await page.setViewportSize({ width: 390, height: 844 });
  for (const p of ["offers?as=wpcg_admin", "e/9404"]) {
    await page.goto(`${BASE}/app/${p}`); await settle();
    const wide = await page.evaluate(() => document.querySelector(".fx-app").scrollWidth);
    if (wide > 390) throw new Error(`/app/${p} is ${wide} px wide on a 390 px screen`);
  }
} catch (e) {
  await phone.screenshot({ path: path.join(OUT, "99-failed-here.png") }).catch(() => {});
  console.error(e.message); process.exitCode = 1;
}
await browser.close();
