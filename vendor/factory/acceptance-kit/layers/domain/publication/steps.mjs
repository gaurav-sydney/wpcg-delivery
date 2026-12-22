// Publication domain steps: a journal with posts, a feed and a sitemap.

export const steps = [
  {
    pattern: /^"([^"]+)" is a feed with at least (\d+) items?$/, needs: "http",
    async run(ctx, p, n) {
      const r = await ctx.fetch(p, { redirect: "follow" });
      if (r.status >= 400) throw new Error(`${p} answered ${r.status}`);
      const text = await r.text();
      const items = (text.match(/<item[\s>]/g) ?? []).length + (text.match(/<entry[\s>]/g) ?? []).length;
      if (items < Number(n)) throw new Error(`${p} has ${items} items, fewer than ${n}`);
    },
  },
  {
    pattern: /^the page links to a post$/, needs: "browser",
    async run(ctx) {
      const prefix = ctx.values.post_path ?? "/posts/";
      const page = await ctx.page();
      const links = await page.$$eval("a[href]", (as) => as.map((a) => a.href));
      const origin = new URL(ctx.baseUrl).origin;
      if (!links.some((h) => h.startsWith(origin) && new URL(h).pathname.startsWith(prefix) && new URL(h).pathname !== prefix)) {
        throw new Error(`no link to a post under ${prefix}`);
      }
    },
  },
];
