// FE-163 v2 acceptance on WPCG staging: business cards, membership plans with Join now, newsletter sign-up and the
// site's own forms (offer a class / submit a deal / list your business), with and without the model.
// Usage: FX_TEST_EMAIL=<inbox> node acceptance-v2.cjs <url> <outdir> [--send]   (needs the key file; never prints it)
const { chromium } = require("playwright-core");
const fs = require("fs");
const path = require("path");
const [url, out] = process.argv.slice(2);
const SEND = process.argv.includes("--send");
const INBOX = process.env.FX_TEST_EMAIL || "test@example.org";
const KEY = fs.readFileSync(`${process.env.HOME}/.config/fx-agentic/anthropic.key`, "utf8").trim();
fs.mkdirSync(out, { recursive: true });
const results = [];
const usage = [];
const record = (id, name, pass, detail) => {
  results.push({ id, name, pass, detail: String(detail).replace(KEY, "[key]").replaceAll(INBOX, "[test inbox]") });
  console.log(`${pass ? "PASS" : "FAIL"} ${id} ${name} :: ${String(detail).replace(KEY, "[key]").replaceAll(INBOX, "[test inbox]").slice(0, 260)}`);
};

async function ask(page, q) {
  const before = await page.locator("#ns-msgs .fx-answer").count();
  await page.fill("#ns-input", q);
  await page.click("#ns-send");
  await page.waitForFunction((n) => {
    const a = document.querySelectorAll("#ns-msgs .fx-answer");
    return a.length > n && !/^(Thinking…|Looking on the community website…)$/.test(a[a.length - 1].textContent.trim());
  }, before, { timeout: 60000 });
  await page.waitForTimeout(600);
  const bubble = page.locator("#ns-msgs .fx-answer").last();
  return {
    bubble,
    text: (await bubble.innerText()).replace(/\s+/g, " ").trim(),
    model: await bubble.evaluate((b) => b.classList.contains("fx-model")),
    types: await bubble.locator("[data-aw-type]").evaluateAll((n) => n.map((x) => x.dataset.awType)),
  };
}

async function shot(page, bubble, name) {
  await bubble.scrollIntoViewIfNeeded().catch(() => {});
  await page.locator("#assistant-panel").screenshot({ path: `${out}/${name}.png` }).catch(() => page.screenshot({ path: `${out}/${name}.png` }));
}

(async () => {
  const exe = fs.readdirSync(`${process.env.HOME}/.cache/ms-playwright`).find((d) => d.startsWith("chromium_headless_shell"));
  const lib = process.env.CHROME_LIBS || path.join(__dirname, "chromelibs");
  const browser = await chromium.launch({ executablePath: `${process.env.HOME}/.cache/ms-playwright/${exe}/chrome-linux/headless_shell`,
    env: { ...process.env, LD_LIBRARY_PATH: lib } });
  const page = await (await browser.newContext({ viewport: { width: 1280, height: 1000 } })).newPage();
  const errors = [];
  page.on("pageerror", (e) => errors.push(String(e)));
  page.on("response", async (r) => {
    if (r.url().includes("api.anthropic.com") && r.request().method() === "POST") {
      try { const j = await r.json(); usage.push({ model: j.model, usage: j.usage }); } catch {}
    }
  });
  await page.goto(url, { waitUntil: "load", timeout: 90000 });
  await page.click("#assistant-launcher");
  await page.waitForFunction(() => /Ready/.test(document.querySelector("#assistant-status")?.textContent || ""), null, { timeout: 45000 });

  // Without a key: cards and forms by rule.
  let a = await ask(page, "how do I join");
  record("f1", "no key: join -> plan cards with Join now", !a.model && a.types.includes("plan_options"), a.types.join(","));
  a = await ask(page, "subscribe to the newsletter");
  record("f2", "no key: newsletter -> subscribe form", !a.model && a.types.includes("subscribe_form"), a.types.join(","));
  a = await ask(page, "I want to offer a class");
  const preF = a.types.includes("intake_form") ? await a.bubble.locator(".aw-intake input[value=Class]").isChecked() : false;
  record("f3", "no key: offer a class -> contribute form, Class ticked", !a.model && preF, a.types.join(","));
  a = await ask(page, "is there a restaurant nearby");
  record("f4", "no key: restaurant -> business cards", !a.model && a.types.includes("listing_card"), `${a.types.join(",")} | ${a.text.slice(0, 120)}`);
  await shot(page, a.bubble, "v2-1-no-key-listing");

  // With the key.
  await page.click("#assistant-settings");
  await page.waitForSelector("#ns-key", { state: "visible", timeout: 15000 });
  await page.fill("#ns-key", KEY);
  await page.click("#ns-apply");
  await page.waitForTimeout(2500);
  if (await page.locator("#assistant-panel").isHidden()) {
    await page.click("#assistant-launcher");
  }
  await page.click("#assistant-drawer-close").catch(() => {});

  a = await ask(page, "Can you recommend a good restaurant or cafe in Wentworth Point?");
  const listings = await a.bubble.locator(".aw-listing").count();
  const sites = await a.bubble.locator(".aw-listing a[target=_blank]").count();
  record("m1", "business question -> listing cards with View listing and Website buttons", a.model && listings > 0, `cards=${listings} website-buttons=${sites} | ${a.text.slice(0, 160)}`);
  await shot(page, a.bubble, "v2-2-listing-cards");

  a = await ask(page, "How do I join WPCG? I run a small local business.");
  const joins = await a.bubble.locator(".aw-plan a.aw-block").evaluateAll((n) => n.map((x) => x.href));
  const best = await a.bubble.locator(".aw-plan-best .aw-card-title").allInnerTexts();
  record("m2", "join -> plan cards with Join now to the site checkout", a.model && joins.length >= 2 && joins.every((h) => /\/checkout-3\/\?plan=\d+$/.test(h)), `join=${joins.map((h) => h.replace(url.replace(/\/$/, ""), "")).join(",")} best=${best.join(",")} | ${a.text.slice(0, 120)}`);
  await shot(page, a.bubble, "v2-3-plans");

  a = await ask(page, "I'd like to get the newsletter");
  const sub = a.bubble.locator("form.aw-subscribe").first();
  record("m3", "newsletter -> subscribe form", a.model && (await sub.count()) > 0, a.types.join(","));
  if (await sub.count()) {
    await sub.locator("input[name=email]").fill(INBOX);
    await sub.locator("button[type=submit]").click();
    await page.waitForTimeout(500);
    record("m3b", "subscribe without consent is blocked", /tick the box/i.test(await sub.locator(".aw-status").innerText()), await sub.locator(".aw-status").innerText());
    if (SEND) {
      await sub.locator("input[name=first_name]").fill("Agent GS");
      await sub.locator("input[type=checkbox]").check();
      await sub.locator("button[type=submit]").click();
      await page.waitForFunction((f) => /Thanks|subscribed|Sorry/.test(f.querySelector(".aw-status").textContent), await sub.elementHandle(), { timeout: 30000 });
      record("m3c", "subscribe with consent -> confirmed", /Thanks|subscribed/i.test(await sub.locator(".aw-status").innerText()), await sub.locator(".aw-status").innerText());
    }
    await shot(page, a.bubble, "v2-4-newsletter");
  }

  a = await ask(page, "I teach yoga and would like to offer a weekly class for residents");
  const form = a.bubble.locator("form.aw-intake").first();
  const isContribute = (await form.count()) > 0 && /Expression of Interest/.test(await form.locator(".aw-card-title").innerText());
  const classTicked = isContribute && await form.locator("input[value=Class]").isChecked();
  record("m4", "offer a class -> the Google-Form-style contribute form, Class ticked", a.model && isContribute && classTicked, `${a.types.join(",")} ticked=${classTicked} | ${a.text.slice(0, 120)}`);
  if (isContribute) {
    await form.locator("button[type=submit]").click();
    await page.waitForTimeout(400);
    record("m4b", "required questions are enforced", /Please answer: Your name/.test(await form.locator(".aw-status").innerText()), await form.locator(".aw-status").innerText());
    await form.locator("[data-q=name] input").fill("Agent GS (FE-163 acceptance test)");
    await form.locator("[data-q=email] input").fill(INBOX);
    await shot(page, a.bubble, "v2-5-offer-a-class");
    if (SEND) {
      await form.locator(".aw-consent input").check();
      await form.locator("button[type=submit]").click();
      await page.waitForFunction((f) => /Thanks|Sorry/.test(f.querySelector(".aw-status").textContent), await form.elementHandle(), { timeout: 30000 });
      record("m4c", "offer a class submitted with consent -> committee message", /committee/i.test(await form.locator(".aw-status").innerText()), await form.locator(".aw-status").innerText());
    }
  }

  a = await ask(page, "I have a 10% discount deal for WPCG members I'd like to submit");
  const dealForm = a.bubble.locator("form.aw-intake").first();
  const dealTicked = (await dealForm.count()) > 0 && await dealForm.locator("input[value='Business deal']").isChecked().catch(() => false);
  record("m5", "submit a deal -> contribute form, Business deal ticked", a.model && dealTicked, `${a.types.join(",")} | ${a.text.slice(0, 120)}`);

  a = await ask(page, "How can I list my business in your directory?");
  const lyb = a.bubble.locator("form.aw-intake").first();
  const lybTitle = (await lyb.count()) ? await lyb.locator(".aw-card-title").innerText() : "";
  const options = (await lyb.count()) ? await lyb.locator("select option").count() : 0;
  record("m6", "list my business -> list-your-business form (categories from the directory)", a.model && /List your business/.test(lybTitle) && options > 2, `${a.types.join(",")} categories=${options - 1} | ${a.text.slice(0, 120)}`);
  await shot(page, a.bubble, "v2-6-list-business");

  record("errors", "no page errors", errors.length === 0, errors.slice(0, 3).join(" | ") || "none");
  const models = [...new Set(usage.map((u) => u.model))];
  record("model", "small model", models.length === 1 && /haiku/.test(models[0]), models.join(","));
  fs.writeFileSync(`${out}/results.json`, JSON.stringify({ url, at: new Date().toISOString(), results, usage }, null, 1));
  console.log("tokens", JSON.stringify(usage.map((u) => u.usage && [u.usage.prompt_tokens, u.usage.completion_tokens])));
  await browser.close();
})().catch((e) => { console.error("RUN ERROR", String(e && e.stack || e).replace(KEY, "[key]").slice(0, 1500)); process.exit(1); });
