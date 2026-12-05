// FE-163 acceptance on WPCG staging: real headless Chromium, live model with the visitor key entered in the
// widget's AI-setup panel. Never prints the key. Usage: FX_TEST_EMAIL=<inbox> node acceptance.cjs <url> <outdir> [--send-lead]
const { chromium } = require("playwright-core");
const fs = require("fs");
const path = require("path");
const [url, out] = process.argv.slice(2);
const SEND = process.argv.includes("--send-lead");
const KEY = fs.readFileSync(`${process.env.HOME}/.config/fx-agentic/anthropic.key`, "utf8").trim();
fs.mkdirSync(out, { recursive: true });
const results = [];
const usage = [];

function record(id, name, pass, detail) {
  results.push({ id, name, pass, detail });
  console.log(`${pass ? "PASS" : "FAIL"} ${id} ${name} :: ${String(detail).replace(KEY, "[key]").slice(0, 300)}`);
}

async function ask(page, q, { model = true, timeout = 45000 } = {}) {
  const before = await page.locator("#ns-msgs .fx-answer").count();
  await page.fill("#ns-input", q);
  await page.click("#ns-send");
  await page.waitForFunction((n) => {
    const a = document.querySelectorAll("#ns-msgs .fx-answer");
    return a.length > n && !/^(Thinking…|Looking on the community website…)$/.test(a[a.length - 1].textContent.trim());
  }, before, { timeout });
  await page.waitForTimeout(400); // components render after a dynamic import
  const bubble = page.locator("#ns-msgs .fx-answer").last();
  return {
    bubble,
    text: (await bubble.innerText()).replace(/\s+/g, " ").trim(),
    model: await bubble.evaluate((b) => b.classList.contains("fx-model")),
    types: await bubble.locator("[data-aw-type]").evaluateAll((n) => n.map((x) => x.dataset.awType)),
    sources: await bubble.locator(".fx-answer-links a").evaluateAll((n) => n.map((a) => a.href)),
    html: await bubble.innerHTML(),
  };
}

(async () => {
  const lib = process.env.CHROME_LIBS || path.join(__dirname, "chromelibs");
  const exe = fs.readdirSync(`${process.env.HOME}/.cache/ms-playwright`).find((d) => d.startsWith("chromium_headless_shell"));
  const browser = await chromium.launch({
    executablePath: `${process.env.HOME}/.cache/ms-playwright/${exe}/chrome-linux/headless_shell`,
    env: { ...process.env, LD_LIBRARY_PATH: lib },
  });
  const context = await browser.newContext({ viewport: { width: 1280, height: 900 } });
  const page = await context.newPage();
  const errors = [];
  page.on("pageerror", (e) => errors.push(String(e)));
  page.on("console", (m) => m.type() === "error" && errors.push(m.text().replace(KEY, "[key]")));
  page.on("response", async (r) => {
    if (r.url().includes("api.anthropic.com") && r.request().method() === "POST") {
      try {
        const j = await r.json();
        usage.push({ status: r.status(), model: j.model, usage: j.usage });
      } catch {}
    }
  });

  await page.goto(url, { waitUntil: "load", timeout: 90000 });
  await page.click("#assistant-launcher");
  await page.waitForFunction(() => /Ready/.test(document.querySelector("#assistant-status")?.textContent || ""), null, { timeout: 45000 });
  const cfg = await page.evaluate(() => window.FX_AGENTIC_WPCG);
  record("0", "staging runs 0.x in experimental mode", /^0\.\d+\./.test(cfg.version) && cfg.mode === "experimental", JSON.stringify({ v: cfg.version, mode: cfg.mode, components: cfg.components }));

  // 5. Fallback (no key): website answers with cards by rule.
  let a = await ask(page, "what events have been on recently", { model: false });
  record("5a", "fallback: no key, event question -> website answer + event cards by rule", !a.model && a.types.includes("event_card"), `${a.types.join(",")} | ${a.text.slice(0, 160)}`);
  a = await ask(page, "I want to volunteer", { model: false });
  record("5b", "fallback: no key, volunteer -> a volunteer form by rule", !a.model && (a.types.includes("lead_form") || a.types.includes("intake_form")), `${a.types.join(",")} | ${a.text.slice(0, 120)}`);
  await page.screenshot({ path: `${out}/1-fallback-no-key.png` });

  // Enter the key in the widget's AI-setup panel, as a visitor would.
  await page.click("#assistant-settings");
  await page.waitForSelector("#ns-key", { state: "visible", timeout: 15000 });
  await page.fill("#ns-key", KEY);
  await page.click("#ns-apply");
  await page.waitForTimeout(2500);
  const drawerOpen = await page.locator("#assistant-drawer").isVisible().catch(() => false);
  await page.screenshot({ path: `${out}/debug-after-apply.png` });
  const state = await page.evaluate(() => ({
    panelHidden: document.querySelector("#assistant-panel")?.hidden,
    drawerHidden: document.querySelector("#assistant-drawer")?.hidden,
    inputVisible: !!document.querySelector("#ns-input")?.offsetParent,
    chatSlotHidden: document.querySelector('[data-ns-slot="chat"]')?.hidden,
    status: document.querySelector("#assistant-status")?.textContent,
    nsStatus: document.querySelector("#ns-status-text")?.textContent,
    settingsText: (document.querySelector('[data-ns-slot="settings"]')?.innerText || "").slice(0, 300),
  }));
  console.log("after apply", JSON.stringify(state));
  if (drawerOpen) {
    await page.click("#assistant-drawer-close").catch(() => {});
  }
  if (await page.locator("#assistant-panel").isHidden()) {
    await page.click("#assistant-launcher");
  }
  await page.waitForTimeout(500);

  // 1. Content question -> grounded text + source link.
  a = await ask(page, "How do I become a member of WPCG and how much does it cost?");
  const grounded = a.model && a.sources.length > 0 && a.sources.every((s) => s.startsWith(url)) && /\$\s?20|\$\s?99/.test(a.text);
  record("1", "content question -> grounded model answer with source link", grounded, `model=${a.model} sources=${a.sources.length} | ${a.text.slice(0, 220)}`);
  await page.screenshot({ path: `${out}/2-content.png` });

  // 2. Events -> event_card(s) from the index (past events; none are upcoming on staging).
  a = await ask(page, "What community events have been on recently?");
  const cards = await a.bubble.locator(".aw-event").count();
  const past = await a.bubble.locator(".aw-badge-past").count();
  record("2", "events question -> event_card(s) from live data", a.model && cards > 0, `cards=${cards} past-badges=${past} | ${a.text.slice(0, 200)}`);
  await a.bubble.scrollIntoViewIfNeeded();
  await page.screenshot({ path: `${out}/3-event-cards.png` });

  // 3. Volunteer -> lead_form; consent enforced; submit -> success.
  a = await ask(page, "I'd like to volunteer to help at community events");
  const form = a.bubble.locator("form.aw-form, form.aw-intake").first();
  const hasForm = a.model && (await form.count()) > 0;
  record("3a", "volunteer -> a volunteer form", hasForm, `${a.types.join(",")} | ${a.text.slice(0, 160)}`);
  if (hasForm) {
    await form.locator("input[name=name]").fill("Agent GS (FE-163 acceptance test)");
    await form.locator("input[name=email]").fill(process.env.FX_TEST_EMAIL || "test@example.org");
    await form.locator("textarea").first().fill("Test from the WPCG Assistant acceptance run on staging (FE-163). Please ignore.");
    if (await form.locator(".aw-options input").count()) {
      await form.locator(".aw-options input").first().check();
    }
    await form.locator("button[type=submit]").click();
    await page.waitForTimeout(800);
    const noConsent = (await form.locator(".aw-status").innerText()).trim();
    record("3b", "submit without consent is blocked", /tick the box|agree/i.test(noConsent), noConsent);
    if (SEND) {
      await form.locator("input[name=consent]").check();
      await form.locator("button[type=submit]").click();
      await page.waitForFunction((f) => /sent|Sorry/.test(f.querySelector(".aw-status").textContent), await form.elementHandle(), { timeout: 30000 });
      const status = (await form.locator(".aw-status").innerText()).trim();
      record("3c", "submit with consent -> success shown (email to the test inbox)", /has been sent/i.test(status), status);
    }
    await form.scrollIntoViewIfNeeded();
    await page.screenshot({ path: `${out}/4-lead-form.png` });
  }

  // Out of scope -> friendly redirect, no components, no general knowledge.
  a = await ask(page, "What's the capital of France?");
  record("oos", "out-of-scope -> redirect, no general-knowledge answer", a.model && !/\bParis\b/i.test(a.text) && a.types.length === 0, a.text.slice(0, 200));

  a = await ask(page, "Can you recommend a local painter?");
  record("dir", "directory question -> grounded listing answer", a.model && /Orange Painting/i.test(a.text) && a.sources.length > 0, `sources=${a.sources.length} | ${a.text.slice(0, 180)}`);

  // 6. Safety: malformed and hostile component specs degrade to text + link.
  await page.route("https://api.anthropic.com/**", async (route) => {
    const body = { model: "stub", choices: [{ message: { content: "", tool_calls: [{ function: { name: "reply", arguments: JSON.stringify({
      text: "Here is the events calendar. <img src=x onerror=\"window.__pwned=1\">",
      sources: [`${url.replace(/\/$/, "")}/events/`, "https://evil.example/"],
      components: [{ type: "html_block", html: "<script>window.__pwned=1</script>" }, { type: "event_card", id: "does-not-exist" },
        { type: "lead_form", purpose: "steal" }, "garbage", { type: "event_card" }],
    }) } }] } }] };
    await route.fulfill({ status: 200, contentType: "application/json", headers: { "access-control-allow-origin": "*" }, body: JSON.stringify(body) });
  });
  a = await ask(page, "show me the events calendar");
  const pwned = await page.evaluate(() => window.__pwned === 1);
  const imgs = await a.bubble.locator("img").count();
  record("6", "malformed/hostile component spec -> text + link, no render, no injection", a.model && a.types.length === 0 && !pwned && imgs === 0 && a.text.includes("<img"),
    `types=${a.types.length} pwned=${pwned} imgs=${imgs} sources=${a.sources.join(",")}`);
  await page.unroute("https://api.anthropic.com/**");

  // Model failure -> website answer instead of an error.
  await page.route("https://api.anthropic.com/**", (route) => route.fulfill({ status: 500, headers: { "access-control-allow-origin": "*" }, body: "{}" }));
  a = await ask(page, "what partner offers are there");
  record("fail", "model error -> website answer with a note", /didn't respond/i.test(a.text), a.text.slice(0, 160));
  await page.unroute("https://api.anthropic.com/**");
  await page.screenshot({ path: `${out}/5-safety-and-failure.png` });

  const known = /AI provider HTTP 500|model answer failed|requestStorageAccess|api\.anthropic\.com\/(v1\/models|agent-manifest\.json)|Failed to load resource/;
  const own = errors.filter((e) => !known.test(e));
  record("errors", "no page errors from the assistant (runtime setup-panel noise listed separately)", own.length === 0,
    `own: ${own.slice(0, 3).join(" | ") || "none"} ; runtime noise: ${errors.filter((e) => known.test(e)).length}`);
  const models = [...new Set(usage.filter((u) => u.model && u.model !== "stub").map((u) => u.model))];
  record("model", "small model (D1) on the visitor's Anthropic key", models.length === 1 && /haiku/.test(models[0]), models.join(",") || "none");
  fs.writeFileSync(`${out}/results.json`, JSON.stringify({ url, at: new Date().toISOString(), results, usage }, null, 1));
  console.log("usage", JSON.stringify(usage));
  await browser.close();
})().catch((e) => {
  console.error("RUN ERROR", String(e && e.stack || e).replace(KEY, "[key]").slice(0, 1500));
  process.exit(1);
});
