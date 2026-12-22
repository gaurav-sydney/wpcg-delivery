// Newsletter pack steps. Only the read-only check lives here: the sign-up form is on the page. Signing up writes
// to the provider, so that journey runs at the capability level on the provider's digital twin
// (factory/twins: Brevo, SendFox), not against a site.

export const steps = [
  {
    pattern: /^the page offers a newsletter sign-up$/, needs: "browser",
    async run(ctx) {
      const page = await ctx.page();
      const selector = ctx.values.selectors?.["newsletter form"] ?? 'form:has(input[type="email"])';
      if (!(await page.locator(selector).count())) throw new Error(`no newsletter sign-up (${selector}) on ${page.url()}`);
    },
  },
];
