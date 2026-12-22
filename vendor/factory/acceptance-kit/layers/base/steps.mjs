// Base steps: true of any website the factory builds. Every step only reads: it opens pages, follows links and
// asks for files. "needs" says what a step must have: http runs anywhere the site is reachable, browser needs
// the shared browser server or a local Chromium.

function samePath(a, b) {
  const norm = (p) => (p.endsWith("/") ? p : `${p}/`);
  return norm(a) === norm(b);
}

async function open(ctx, pathOrUrl) {
  const page = await ctx.page();
  const url = ctx.url(pathOrUrl);
  const response = await ctx.withRetry(url, async () => {
    const r = await page.goto(url, { waitUntil: "domcontentloaded" });
    return { status: r?.status(), retryAfter: r ? await r.headerValue("retry-after") : null, value: r };
  });
  if (!response) throw new Error(`no response from ${pathOrUrl}`);
  if (response.status() >= 400) throw new Error(`${pathOrUrl} answered ${response.status()}`);
}

async function hrefs(ctx, scope = "body") {
  const page = await ctx.page();
  return page.$$eval(`${scope} a[href]`, (links) => links.map((a) => a.href));
}

export const steps = [
  {
    pattern: /^I open "([^"]+)"$/, needs: "browser",
    run: (ctx, p) => open(ctx, p),
  },
  {
    pattern: /^I open the (.+) page$/, needs: "browser",
    run: (ctx, name) => open(ctx, ctx.pagePath(name)),
  },
  {
    pattern: /^the page shows "([^"]+)"$/, needs: "browser",
    async run(ctx, text) {
      const body = await (await ctx.page()).innerText("body");
      if (!body.toLowerCase().includes(text.toLowerCase())) throw new Error(`the page does not show "${text}"`);
    },
  },
  {
    pattern: /^the page has a main heading$/, needs: "browser",
    async run(ctx) {
      const texts = await (await ctx.page()).$$eval("h1", (hs) => hs.map((h) => h.innerText.trim()).filter(Boolean));
      if (!texts.length) throw new Error("the page has no h1 with text");
    },
  },
  {
    pattern: /^the page fits a (\d+) px wide screen$/, needs: "browser",
    async run(ctx, width) {
      const page = await ctx.page();
      await page.setViewportSize({ width: Number(width), height: 844 });
      await page.reload({ waitUntil: "load" });
      const { scroll, client } = await page.evaluate(() => ({
        scroll: document.documentElement.scrollWidth, client: document.documentElement.clientWidth }));
      if (scroll > client + 1) throw new Error(`the page scrolls sideways at ${width} px (${scroll} px wide)`);
    },
  },
  {
    pattern: /^the page links to "([^"]+)"$/, needs: "browser",
    async run(ctx, target) {
      const want = new URL(ctx.url(target));
      const found = (await hrefs(ctx)).some((h) => {
        const u = new URL(h);
        return u.origin === want.origin && samePath(u.pathname, want.pathname);
      });
      if (!found) throw new Error(`no link to ${target}`);
    },
  },
  {
    pattern: /^the page links to a PDF$/, needs: "browser",
    async run(ctx) {
      if (!(await hrefs(ctx)).some((h) => new URL(h).pathname.toLowerCase().endsWith(".pdf"))) {
        throw new Error("no link to a PDF");
      }
    },
  },
  {
    pattern: /^the page language is "([^"]+)"$/, needs: "browser",
    async run(ctx, lang) {
      const have = await (await ctx.page()).evaluate(() => document.documentElement.lang || "");
      if (!have.toLowerCase().startsWith(lang.toLowerCase())) throw new Error(`the page language is "${have}"`);
    },
  },
  {
    pattern: /^the page asks me to sign in$/, needs: "browser",
    async run(ctx) {
      const page = await ctx.page();
      if (!(await page.locator('input[type="password"]').count())) {
        throw new Error(`no password box at ${page.url()}`);
      }
    },
  },
  {
    pattern: /^every link in the page's main content answers$/, needs: "browser",
    async run(ctx) {
      const page = await ctx.page();
      const scope = (await page.locator("main").count()) ? "main" : "body";
      const origin = new URL(ctx.baseUrl).origin;
      const links = [...new Set((await hrefs(ctx, scope)).map((h) => h.split("#")[0])
        .filter((h) => h.startsWith(origin)))].slice(0, Number(ctx.values.link_check_limit ?? 20));
      if (!links.length) throw new Error(`no links to this site in <${scope}>`);
      const bad = [];
      for (const link of links) {
        const r = await ctx.fetch(link, { redirect: "follow" }).catch((e) => ({ status: String(e.message) }));
        if (typeof r.status !== "number" || r.status >= 400) bad.push(`${link} (${r.status})`);
      }
      if (bad.length) throw new Error(`${bad.length} of ${links.length} links fail: ${bad.slice(0, 5).join(", ")}`);
    },
  },
  {
    pattern: /^"([^"]+)" answers (\d{3})$/, needs: "http",
    async run(ctx, p, code) {
      const r = await ctx.fetch(p);
      if (r.status !== Number(code)) throw new Error(`${p} answered ${r.status}, not ${code}`);
    },
  },
  {
    pattern: /^"([^"]+)" answers$/, needs: "http",
    async run(ctx, p) {
      const r = await ctx.fetch(p, { redirect: "follow" });
      if (r.status >= 400) throw new Error(`${p} answered ${r.status}`);
    },
  },
  {
    pattern: /^"([^"]+)" is not found$/, needs: "http",
    async run(ctx, p) {
      const r = await ctx.fetch(p, { redirect: "follow" });
      if (![404, 410].includes(r.status)) throw new Error(`${p} answered ${r.status}, not 404`);
    },
  },
  {
    pattern: /^"([^"]+)" redirects to "([^"]+)"$/, needs: "http",
    async run(ctx, p, to) {
      const r = await ctx.fetch(p);
      const location = r.headers.get("location");
      if (r.status < 300 || r.status > 399 || !location) throw new Error(`${p} answered ${r.status} with no redirect`);
      const got = new URL(location, ctx.url(p));
      const want = new URL(ctx.url(to));
      if (got.origin !== want.origin || !samePath(got.pathname, want.pathname)) {
        throw new Error(`${p} redirects to ${got.href}, not ${want.href}`);
      }
    },
  },
  {
    pattern: /^"([^"]+)" redirects elsewhere$/, needs: "http",
    async run(ctx, p) {
      const r = await ctx.fetch(p);
      const location = r.headers.get("location");
      if (r.status < 300 || r.status > 399 || !location) throw new Error(`${p} answered ${r.status} with no redirect`);
      if (samePath(new URL(location, ctx.url(p)).pathname, new URL(ctx.url(p)).pathname)) {
        throw new Error(`${p} redirects to itself`);
      }
    },
  },
  {
    pattern: /^"([^"]+)" returns JSON with "([^"]+)"$/, needs: "http",
    async run(ctx, p, key) {
      const r = await ctx.fetch(p, { redirect: "follow" });
      if (r.status >= 400) throw new Error(`${p} answered ${r.status}`);
      let value = JSON.parse(await r.text());
      for (const part of key.split(".")) {
        if (value === null || typeof value !== "object" || !(part in value)) throw new Error(`${p} has no "${key}"`);
        value = value[part];
      }
    },
  },
  {
    pattern: /^"([^"]+)" can be read by other sites$/, needs: "http",
    async run(ctx, p) {
      const origin = "https://reader.example";
      const r = await ctx.fetch(p, { redirect: "follow", headers: { origin } });
      const allow = r.headers.get("access-control-allow-origin");
      if (r.status >= 400) throw new Error(`${p} answered ${r.status}`);
      if (allow !== "*" && allow !== origin) throw new Error(`${p} has no CORS header for other sites (got ${allow})`);
    },
  },
];
