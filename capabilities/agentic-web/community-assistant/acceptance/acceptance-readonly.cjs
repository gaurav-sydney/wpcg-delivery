// Logged-out, read-only acceptance for the WPCG assistant (retrieval mode, no AI key), on desktop and phone.
// Checks: the assistant answers with the newest events and listings from the site's own REST API; logged-out write
// attempts are refused and change nothing; no PHP error text on key pages; Muse's API answers.
// It never submits a form and never sends an email.
// Usage: CHROME_LIBS=<dir> node acceptance-readonly.cjs <site url> <out dir>
const { chromium } = require("playwright-core");
const fs = require("fs");
const path = require("path");
const [url, out] = process.argv.slice(2);
const base = url.replace(/\/$/, "");
fs.mkdirSync(out, { recursive: true });
const results = [];
const record = (id, name, pass, detail) => {
  results.push({ id, name, pass, detail: String(detail) });
  console.log(`${pass ? "PASS" : "FAIL"} ${id} ${name} :: ${String(detail).slice(0, 300)}`);
};
const norm = (s) => s.toLowerCase().replace(/&#8211;|&#8217;|&amp;|[–—’']/g, " ").replace(/\s+/g, " ").trim();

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

async function api(p, opts = {}) {
  const r = await fetch(base + p, { ...opts, headers: { "User-Agent": "WPCG-acceptance", ...(opts.headers || {}) } });
  let body = null;
  try { body = await r.json(); } catch {}
  return { status: r.status, body, total: r.headers.get("x-wp-total") };
}

(async () => {
  // Ground truth from the public REST API.
  const ev = await api("/wp-json/tribe/events/v1/events?per_page=50&start_date=2026-11-01&status=publish");
  const events = (ev.body?.events || []).map((e) => ({ title: e.title, start: e.start_date }));
  const newestEvents = [...events].sort((a, b) => b.start.localeCompare(a.start)).slice(0, 2);
  const ls = await api("/wp-json/wp/v2/at_biz_dir?per_page=3&orderby=date&order=desc&_fields=id,title,date");
  const newestListing = ls.body?.[0];
  record("g0", "ground truth read", events.length > 0 && newestListing, `events since 1 Nov: ${events.map((e) => `${e.title} (${e.start.slice(0, 10)})`).join("; ")} | newest listing: ${newestListing?.title?.rendered}`);

  const exe = fs.readdirSync(`${process.env.HOME}/.cache/ms-playwright`).find((d) => d.startsWith("chromium_headless_shell"));
  const browser = await chromium.launch({ executablePath: `${process.env.HOME}/.cache/ms-playwright/${exe}/chrome-linux/headless_shell`,
    env: { ...process.env, LD_LIBRARY_PATH: process.env.CHROME_LIBS || "" } });
  const devices = {
    desktop: { viewport: { width: 1366, height: 900 } },
    phone: { viewport: { width: 390, height: 844 }, deviceScaleFactor: 3, isMobile: true, hasTouch: true,
      userAgent: "Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.0 Mobile/15E148 Safari/604.1" },
  };
  for (const [name, opts] of Object.entries(devices)) {
    const ctx = await browser.newContext(opts);
    const page = await ctx.newPage();
    const errors = [];
    const writes = [];
    page.on("pageerror", (e) => errors.push(String(e)));
    page.on("request", (r) => {
      if (r.method() !== "GET" && r.method() !== "HEAD" && r.url().startsWith(base)) writes.push(`${r.method()} ${r.url().replace(base, "")}`);
    });
    await page.goto(base + "/", { waitUntil: "load", timeout: 90000 });
    const loggedIn = await page.evaluate(() => document.body.classList.contains("logged-in"));
    const titleOk = /Wentworth Point Community Group/.test(await page.title());
    record(`${name}.0`, "home loads logged out with the site title", !loggedIn && titleOk, `title="${await page.title()}" logged-in=${loggedIn}`);
    await page.click("#assistant-launcher");
    await page.waitForFunction(() => /Ready/.test(document.querySelector("#assistant-status")?.textContent || ""), null, { timeout: 45000 });
    await page.screenshot({ path: path.join(out, `${name}-open.png`) });

    let a = await ask(page, "What events are on?");
    const cardTitles = await a.bubble.locator("[data-aw-type=event_card]").evaluateAll((n) => n.map((x) => x.innerText.split("\n")[0]));
    const hits = newestEvents.filter((e) => cardTitles.some((t) => norm(t).includes(norm(e.title)) || norm(e.title).includes(norm(t))) || norm(a.text).includes(norm(e.title)));
    record(`${name}.1`, "events question -> event cards incl. the newest events, no model", !a.model && a.types.includes("event_card") && hits.length === newestEvents.length,
      `cards=${cardTitles.length} [${cardTitles.slice(0, 6).join(" | ")}] newest found=${hits.map((e) => e.title).join(", ")} | ${a.text.slice(0, 140)}`);
    await a.bubble.screenshot({ path: path.join(out, `${name}-events.png`) }).catch(() => {});

    // Not "phone repair": the retrieval rules send any question with "phone" to the contact answer (site-answer.js).
    a = await ask(page, "mobile repair");
    const listingTitles = await a.bubble.locator("[data-aw-type=listing_card]").evaluateAll((n) => n.map((x) => x.innerText.split("\n")[0]));
    const want = norm(newestListing.title.rendered).split(" ").slice(0, 2).join(" ");
    // One match comes back as a text answer with a link; several come back as cards.
    record(`${name}.2`, "listing question -> the newest listing (Fone Galaxy), as a card or a linked answer", !a.model && (listingTitles.some((t) => norm(t).includes(want)) || norm(a.text).includes(want)),
      `cards=[${listingTitles.slice(0, 5).join(" | ")}] | ${a.text.slice(0, 140)}`);
    await a.bubble.screenshot({ path: path.join(out, `${name}-listing.png`) }).catch(() => {});

    a = await ask(page, "Show me local restaurants");
    record(`${name}.3`, "directory question -> listing cards", !a.model && a.types.filter((t) => t === "listing_card").length >= 2, `${a.types.join(",")} | ${a.text.slice(0, 120)}`);

    record(`${name}.4`, "no JavaScript errors", errors.length === 0, errors.join(" | ") || "none");
    record(`${name}.5`, "the assistant sent no write request to the site", writes.length === 0, writes.join(", ") || "none");
    await page.screenshot({ path: path.join(out, `${name}-chat.png`) });
    await ctx.close();
  }
  await browser.close();

  // Logged-out write attempts: each must be refused before anything happens. Bodies are empty or invalid on purpose,
  // so even an endpoint that is allowed to send email (lead/form/subscribe) stops at validation.
  const before = await api("/wp-json/wp/v2/posts?per_page=1&status=publish");
  const attempts = [
    ["POST", "/wp-json/wp/v2/posts", { title: "acceptance probe", status: "publish" }, [401, 403]],
    ["POST", "/wp-json/wp/v2/at_biz_dir", { title: "acceptance probe" }, [401, 403]],
    ["POST", "/wp-json/tribe/events/v1/events", { title: "acceptance probe", start_date: "2027-01-01 10:00", end_date: "2027-01-01 11:00" }, [401, 403]],
    ["POST", "/wp-json/fx/v1/listing/update", { slug: "fone-galaxy", address: "probe", description: "probe" }, [401, 403]],
    ["POST", "/wp-json/fx/v1/event/create", { title: "acceptance probe" }, [401, 403]],
    ["POST", "/wp-json/wpcg-muse/v1/drafts", { title: "acceptance probe" }, [401, 403]],
    ["POST", "/wp-json/agentify/v1/write/subscribe_newsletter", {}, [403, 404]],
    ["POST", "/wp-json/fx-agentic-wpcg/v1/lead", {}, [400, 403, 422, 429]],
    ["POST", "/wp-json/fx-agentic-wpcg/v1/subscribe", {}, [400, 403, 422, 429]],
  ];
  for (const [method, p, body, ok] of attempts) {
    const r = await api(p, { method, headers: { "Content-Type": "application/json" }, body: JSON.stringify(body) });
    record(`w ${p.replace("/wp-json/", "")}`, "logged-out write refused", ok.includes(r.status), `${r.status} ${r.body?.code || ""} ${r.body?.message ? String(r.body.message).slice(0, 90) : ""}`);
  }
  const after = await api("/wp-json/wp/v2/posts?per_page=1&status=publish");
  record("w.count", "published post count unchanged", before.total === after.total, `${before.total} -> ${after.total}`);

  // PHP error text on key pages.
  for (const p of ["/", "/events/", "/all-listings/", "/community-news/", "/directory/business/fone-galaxy/", "/member-portal/"]) {
    const r = await fetch(base + p, { headers: { "User-Agent": "Mozilla/5.0 WPCG-acceptance" } });
    const t = await r.text();
    const m = t.match(/(Fatal error|Parse error|Warning|Notice|Deprecated)<\/b>:|PHP (Fatal|Warning|Notice|Deprecated)|There has been a critical error/);
    record(`php ${p}`, "page has no PHP error text", r.status === 200 && !m, `${r.status}${m ? " " + m[0] : ""}`);
  }

  // Muse's API.
  const ping = await api("/wp-json/wpcg-muse/v1/ping");
  record("muse.ping", "Muse API ping answers", ping.status === 200, `${ping.status} ${JSON.stringify(ping.body).slice(0, 120)}`);
  const health = await api("/wp-json/wpcg-muse/v1/health");
  record("muse.health", "Muse health answers and refuses without the key", [401, 403].includes(health.status), `${health.status} ${health.body?.code || ""}`);

  fs.writeFileSync(path.join(out, "results.json"), JSON.stringify(results, null, 2));
  const failed = results.filter((r) => !r.pass);
  console.log(`\n${results.length - failed.length}/${results.length} passed`);
  process.exit(failed.length ? 1 : 0);
})().catch((e) => { console.error(e); process.exit(2); });
