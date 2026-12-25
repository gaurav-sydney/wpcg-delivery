// Event photos screens on the private WordPress copy (WordPress mode of the page, the plugin's own routes), at 390 px.
// tools/wp_private_copy.sh runs it after run.mjs when SCREENS=1 (CI sets CHROME). Checks name their criteria (#71-#79);
// screenshots of each moment go to tests/acceptance/event-photos-wp/reports/screens.
import { createRequire } from "node:module";
import { execFileSync, execSync } from "node:child_process";
import fs from "node:fs";
import path from "node:path";
import { fileURLToPath } from "node:url";

const HERE = path.dirname(fileURLToPath(import.meta.url));
const ROOT = path.resolve(HERE, "../../..");
const require = createRequire(path.join(ROOT, "vendor/factory/acceptance-kit/package.json"));
const { chromium } = require("playwright-core");
const BASE = process.env.BASE, SEED = JSON.parse(fs.readFileSync(process.env.SEED, "utf8"));
const OUT = path.join(HERE, "reports/screens"); fs.mkdirSync(OUT, { recursive: true });
const [WPBIN, ...WPARGS] = process.env.WPCLI.split(" ");
const wp = (php) => execFileSync(WPBIN, [...WPARGS, "eval", php], { encoding: "utf8" }).trim();
const results = [];
const check = async (ac, name, fn) => { try { await fn(); results.push(["PASS", ac, name]); } catch (e) { results.push(["FAIL", ac, name, String(e.message || e).split("\n")[0].slice(0, 300)]); } };
const ok = (v, what) => { if (!v) throw new Error(what); };

const dir = fs.mkdtempSync(path.join(process.env.WORK, "shots-"));
const big = path.join(dir, "IMG_4000.jpg");   // 4000 x 3000 with noise, as a phone camera sends
execSync(`php -r '$w=4000;$h=3000;$i=imagecreatetruecolor($w,$h); for($y=0;$y<$h;$y+=4) for($x=0;$x<$w;$x+=4) imagefilledrectangle($i,$x,$y,$x+3,$y+3,mt_rand(0,0xffffff)); imagejpeg($i, "${big}", 92);'`);
const huge = path.join(dir, "IMG_9999.heic"); fs.writeFileSync(huge, Buffer.alloc(11 * 1024 * 1024, 1));   // over 10 MB, cannot be made smaller

const browser = await chromium.launch({ executablePath: process.env.CHROME || undefined });
const ctx = async () => { const c = await browser.newContext({ viewport: { width: 390, height: 844 }, deviceScaleFactor: 2 }); await c.grantPermissions(["clipboard-read", "clipboard-write"], { origin: BASE }); return c; };
const enterAs = async (page, user) => {
  await page.goto(BASE + "/wp-login.php?redirect_to=" + encodeURIComponent(BASE + "/app/photos/committee")); await page.fill("#user_login", user); await page.fill("#user_pass", process.env.PC_PASS);
  await Promise.all([page.waitForNavigation(), page.click("#wp-submit")]);
};
const open = async (page, p) => { await page.goto(BASE + p); await page.waitForLoadState("networkidle"); await page.waitForTimeout(300); };
const shot = async (page, name) => { await page.waitForTimeout(350); await page.screenshot({ path: path.join(OUT, `${name}.png`) }); };
const eventLink = wp(`echo get_permalink(${SEED.open});`);

// Visitor.
const v = await (await ctx()).newPage();
await open(v, `/app/photos/e/${SEED.open}`);
await shot(v, "01-visitor-event");
await check("AC-Q22", "the tab says Event photos and the event's name", async () => { ok((await v.title()) === "Event photos · Carols by the bay", `title: ${await v.title()}`); });
await check("AC-Q19", "the way back goes to the event's own page, never #", async () => {
  const href = await v.locator(".fx-appbar__back").getAttribute("href"); ok(href === eventLink, `href: ${href}`);
});
await open(v, "/app/photos/e/999999");
await shot(v, "02-unknown-event");
await check("AC-Q16", "an unknown event has words and a way back", async () => {
  ok(await v.getByText("No such event").isVisible(), "no message"); ok((await v.locator(".fx-appbar__back").getAttribute("href")) === "/app/", "back");
});

// Guest on a phone.
const gctx = await ctx(); const g = await gctx.newPage();
await enterAs(g, "guest1"); await open(g, `/app/photos/e/${SEED.open}`);
await check("AC-Q1", "a photo over 10 MB is refused by name before sending", async () => {
  await g.setInputFiles("#picker", [huge]); await g.waitForTimeout(800);
  ok(await g.getByText("IMG_9999.heic (over 10 MB)").isVisible(), "no refusal message");
});
await g.setInputFiles("#picker", [big]); await g.waitForTimeout(2500);
await check("AC-Q23", "the send bar sits under the terms and covers nothing under it", async () => {
  await g.locator("[data-terms]").click(); await g.waitForTimeout(300);
  await g.locator("#uploads .fx-section__title").waitFor({ timeout: 15000 });
  const bar = await g.locator(".fx-actionbar").boundingBox(), head = await g.locator("#uploads .fx-section__title").boundingBox();
  ok(bar && head && bar.y + bar.height <= head.y + 1, `bar ends ${bar && bar.y + bar.height}, heading starts ${head && head.y}`);
  ok(await g.locator("[data-send]").isEnabled(), "send is not ready");
});
await shot(g, "03-guest-picked");
await check("AC-Q11", "the terms are the site's own text from its settings", async () => {
  await g.locator("[data-sheet-open=terms]").click(); await g.waitForTimeout(400);
  ok(await g.locator("#terms").getByText("Test terms for the private copy.").isVisible(), "terms text");
  ok(!(await g.locator("#terms .fx-badge").count()), "marked Draft though set");
  await shot(g, "04-guest-terms"); await g.locator("#terms [data-sheet-close]").click(); await g.waitForTimeout(300);
});
await check("AC-Q2", "with no connection the photos stay picked and the page says so", async () => {
  await g.locator("[data-send]").click(); await g.waitForTimeout(500);
  await gctx.setOffline(true);
  try {
    await g.locator("[data-confirm]").click(); await g.waitForTimeout(4500);
    ok(await g.getByText("No connection. Your photos are still here").isVisible(), "no message");
    ok(await g.getByText("1 of 10").isVisible(), "photos not kept");
    await shot(g, "05-guest-no-connection");
  } finally { await gctx.setOffline(false); }
});
await check("AC-Q1", "the photo is made smaller on the phone: the stored original is 2560 px at most", async () => {
  await g.locator("[data-send]").click(); await g.waitForTimeout(500); await g.locator("[data-confirm]").click();
  try { await g.getByText("Sent for review").waitFor({ timeout: 30000 }); }
  catch (e) { await shot(g, "06-guest-not-sent"); throw new Error(`not sent; page says: ${(await g.locator(".fx-banner, #confirm [data-confirm]").allTextContents()).join(" / ")}`); }
  await shot(g, "06-guest-sent");
  const dim = wp(`global $wpdb; $k = $wpdb->get_var("SELECT store_key FROM {$wpdb->prefix}wpcg_photos ORDER BY id DESC LIMIT 1"); $s = getimagesize(wpcg_photos_store()->path($k)); echo max($s[0], $s[1]);`);
  ok(Number(dim) <= 2560 && Number(dim) > 0, `longest side ${dim}`);
});

// Committee: approve that upload, QR code, take one photo down.
const item = wp(`global $wpdb; echo (int) $wpdb->get_var("SELECT item_id FROM {$wpdb->prefix}wpcg_photos ORDER BY id DESC LIMIT 1");`);
wp(`wpcg_appr_vote(${item}, ${SEED.committee}, "approve"); wpcg_photos_reconcile();`);
const c = await (await ctx()).newPage();
await enterAs(c, "committee1"); await open(c, `/app/photos/e/${SEED.open}`);
await check("AC-Q17", "the committee opens a QR code for the event's photo page", async () => {
  await c.getByText("QR code for this event").click(); await c.waitForTimeout(500);
  ok(await c.locator("#qr [data-qr-code] svg").count() === 1, "no QR svg");
  ok((await c.locator("#qr p.fx-card__body").textContent()).endsWith(`/app/photos/e/${SEED.open}`), "no address under it");
  await shot(c, "07-committee-qr");
});
await open(c, `/app/photos/e/${SEED.open}/gallery`);
const before = await c.locator(".fx-gallery__item").count();
await check("AC-Q15", "Share copies the link where the phone has no share sheet, and says so", async () => {
  await c.locator(".fx-gallery__item").first().click(); await c.waitForTimeout(500);
  await c.locator("[data-share]").click(); await c.waitForTimeout(600);
  ok(await c.getByText(/Link copied|Copy this link/).first().isVisible(), "no toast");
});
await check("AC-Q7", "the committee takes a photo down from the gallery with a reason", async () => {
  await c.locator(".fx-gallery__item").first().click(); await c.waitForTimeout(500);
  await c.getByText("Take down").first().click(); await c.waitForTimeout(500);
  await shot(c, "08-committee-take-down");
  await c.locator("#down").getByText("It shows a child").click();
  await c.locator("[data-down-send]").click(); await c.waitForTimeout(1500);
  ok(await c.getByText("Taken down. The original stays private.").isVisible(), "no confirmation");
  ok((await c.locator(".fx-gallery__item").count()) === before - 1, "still in the gallery");
  await shot(c, "09-committee-taken-down");
});
await check("AC-Q9", "a guest asks for a photo to come down", async () => {
  await open(g, `/app/photos/e/${SEED.open}/gallery`);
  if (!(await g.locator(".fx-gallery__item").count())) { throw new Error("no photo left to ask about"); }
  await g.locator(".fx-gallery__item").first().click(); await g.waitForTimeout(500);
  await g.getByText("Ask to take down").click(); await g.waitForTimeout(500);
  await g.locator("[data-down-send]").click(); await g.waitForTimeout(1500);
  ok(await g.getByText("Sent to the committee. Thank you.").isVisible(), "no confirmation");
  await shot(g, "10-guest-asked");
});

await browser.close();
const pass = results.filter((r) => r[0] === "PASS").length;
for (const r of results) console.log(r.join(" | "));
console.log(`\nscreens: ${pass} passed, ${results.length - pass} failed`);
fs.writeFileSync(path.join(process.env.WORK, "screens-results.json"), JSON.stringify(results, null, 1));
process.exit(results.length === pass ? 0 : 1);
