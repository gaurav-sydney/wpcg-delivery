// WordPress stack steps: what every factory WordPress site has, whatever its theme and plugins.

export const steps = [
  {
    pattern: /^the WordPress REST API answers$/, needs: "http",
    async run(ctx) {
      const r = await ctx.fetch("/wp-json/", { redirect: "follow" });
      if (r.status >= 400) throw new Error(`/wp-json/ answered ${r.status}`);
      const body = JSON.parse(await r.text());
      if (!Array.isArray(body.namespaces) || !body.namespaces.includes("wp/v2")) {
        throw new Error("/wp-json/ does not list the wp/v2 namespace");
      }
    },
  },
];
