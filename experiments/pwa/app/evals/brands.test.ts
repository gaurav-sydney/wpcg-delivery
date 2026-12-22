// Brand apps (P-WPCG-10, 21 Dec 2026): the P&C app is the WPCG app cut to the P&C's items with its own pack.
// Criteria AC-BA2 and AC-BA8 to AC-BA10 in experiments/pwa/BRAND-APPS.md. Needs php on the PATH.
import { describe, expect, test } from "vitest";
import { execFileSync } from "node:child_process";
import { mkdtempSync, readFileSync, writeFileSync } from "node:fs";
import { tmpdir } from "node:os";
import { join } from "node:path";
import { fileURLToPath } from "node:url";
import { hasContact } from "../worker/src/privacy";
import { SCREEN_FUNCTIONS } from "../worker/src/screens";
import { SCREENS } from "../worker/src/types";
import { partnerIndex, siteIndex } from "./fixture";

const PHP = fileURLToPath(new URL("./brand-cut.php", import.meta.url));
const packFile = (id: string) => JSON.parse(readFileSync(fileURLToPath(new URL(`../pack/${id}.json`, import.meta.url)), "utf8"));

const ev = (id: string, url: string) => ({ id, name: `Event ${id}`, url, start: "2026-11-27 15:00:00", end: "2026-11-27 17:30:00", venue: "School", address: "", cost: "", image: "", body: "Bring a hat. Questions to pc@example.org" });
const wpcgHome = {
  stats: [{ id: "events", label: "Upcoming events", count: 3, note: "", url: "https://example.org/events/" }],
  events: [ev("e1", "https://example.org/event/e1/"), ev("e2", "https://example.org/event/e2/")],
  classes: [],
  deals: [{ id: "d1", title: "10% off", business: "Shop", category: "", discount: "10%", ends: "2026-12-31", url: "https://example.org/deal/d1/", website: "", image: "", body: "", claim: "" }, { id: "d2", title: "Free", business: "Other", category: "", discount: "", ends: "", url: "https://example.org/deal/d2/", website: "", image: "", body: "", claim: "" }],
  featured: [{ id: "b1", name: "Bakery", url: "https://example.org/listing/b1/", category: "Food", address: "", website: "", image: "", body: "" }],
  news: [{ title: "Fair recap", url: "https://example.org/fair-recap/", date: "2026-11-28", image: "", body: "" }, { title: "Council news", url: "https://example.org/council/", date: "2026-11-20", image: "", body: "" }],
  newsletter: { title: "Dec issue", url: "https://example.org/nl.pdf", image: "", archive: "" },
  guide: [{ title: "Parks", url: "https://example.org/parks/", icon: "" }],
  actions: [{ label: "Join", url: "https://example.org/join/" }],
  pictures: [{ url: "https://example.org/fair-recap/", image: "https://example.org/a.jpg" }, { url: "https://example.org/council/", image: "https://example.org/b.jpg" }],
};

function cut(owned: { ids: string[]; urls: string[] }, brandHome: unknown = null, plans: unknown = null, edit?: (site: ReturnType<typeof siteIndex>) => void) {
  const dir = mkdtempSync(join(tmpdir(), "wpcg-brand-"));
  const site = siteIndex();
  edit?.(site);
  // WPCG's own membership plan, which no brand app shows.
  site.records.plans = [{ id: "1", name: "General Member", price: "20.00", price_label: "$20", period: "year", checkout_url: "https://example.org/checkout-3/?plan=1", url: "https://example.org/join-wpcg/" }];
  const firstEvent = site.records.events[0];
  const files: Record<string, unknown> = { site, partner: partnerIndex, home: wpcgHome, owned };
  if (brandHome) files.brand = brandHome;
  if (plans) files.plans = plans;
  for (const [k, v] of Object.entries(files)) writeFileSync(join(dir, `${k}.json`), JSON.stringify(v));
  const out = execFileSync("php", [PHP, ...["site", "partner", "home", "owned"].map((k) => join(dir, `${k}.json`)), brandHome ? join(dir, "brand.json") : "", plans ? join(dir, "plans.json") : ""], { encoding: "utf8" });
  return { ...JSON.parse(out), raw: out, firstEvent, site };
}

describe("Brand apps (P&C)", () => {
  test("BA-E1 (AC-BA2): only the brand's events, pages and news; no WPCG plans, links or contact page", () => {
    const site = siteIndex();
    const e = site.records.events[0];
    const page = site.pages[0];
    const r = cut({ ids: [String(e.id), "d1", "b1"], urls: [page.url, "https://example.org/news/park/", "https://example.org/fair-recap/"] });
    expect(r.cut.records.events.map((x: { id: string }) => x.id)).toEqual([String(e.id)]);
    expect(r.cut.records.plans).toEqual([]);
    expect(r.cut.pages.map((p: { url: string }) => p.url)).toEqual([page.url]);
    expect(r.cut.partner.collections.news.map((n: { url: string }) => n.url)).toEqual(["https://example.org/news/park/"]);
    expect(r.cut.site).toBe("Test P&C");
    expect(r.cut.contact).toEqual({ title: "P&C", url: "https://school.example/pc" });
    expect(r.cut.links).toBeUndefined();
    expect(r.counts.events).toBe(1);
  });

  test("BA-E2 (AC-BA8): the brand's own events and news lead Now; WPCG's totals, newsletter, guide and quick actions are left out", () => {
    const r = cut({ ids: ["d1", "b1"], urls: ["https://example.org/fair-recap/"] }, { events: [ev("p9", "https://example.org/event/p9/")], classes: [], news: [{ title: "P&C BBQ", url: "https://example.org/pc-bbq/", date: "2026-03-01", image: "", body: "" }] });
    const h = r.cut.home;
    expect(h.events.map((x: { id: string }) => x.id)).toEqual(["p9"]);
    expect(h.news.map((x: { url: string }) => x.url)).toEqual(["https://example.org/pc-bbq/"]);
    expect(h.deals.map((x: { id: string }) => x.id)).toEqual(["d1"]);
    expect(h.featured.map((x: { id: string }) => x.id)).toEqual(["b1"]);
    expect(h.pictures.map((x: { url: string }) => x.url)).toEqual(["https://example.org/fair-recap/"]);
    expect(h.stats).toEqual([]);
    expect(h.newsletter).toBeNull();
    expect(h.guide).toEqual([]);
    expect(h.actions).toEqual([]);
  });

  test("BA-E3 (AC-BA9): the brand index stays behind the privacy fence, its own lists included", () => {
    const r = cut({ ids: ["x1"], urls: [] }, { events: [ev("p9", "https://example.org/event/p9/")], classes: [], news: [] });
    expect(hasContact(r.raw)).toBe(false);
    expect(r.raw).not.toMatch(/organiser_email|mailto:|tel:/);
  });

  test("BA-E4 (AC-BA8): every screen builds from the brand index, even with nothing owned", () => {
    for (const owned of [{ ids: [], urls: [] }, { ids: ["e1", "d1"], urls: [] }]) {
      const r = cut(owned);
      for (const name of SCREENS) {
        expect(() => SCREEN_FUNCTIONS[name]({ index: r.cut, partner: r.cut.partner ?? null, today: "2026-12-21", home: r.cut.home }), name).not.toThrow();
      }
    }
  });

  test("BA-E5 (AC-BA10): the P&C pack has the WPCG pack's shape, its own wording, no agent, and readable colours", () => {
    const w = packFile("wpcg");
    const p = packFile("pnc");
    const shape = (o: object): string[] => Object.keys(o).sort();
    expect(shape(p)).toEqual(shape(w).filter((k) => !k.startsWith("$") || k in p));
    expect(shape(p.copy)).toEqual(shape(w.copy));
    expect(shape(p.brand)).toEqual(shape(w.brand));
    expect(p.agent).toBe(false);
    expect(p.tabs.every((t: { id: string }) => w.tabs.some((x: { id: string }) => x.id === t.id))).toBe(true);
    expect(JSON.stringify(p.copy)).not.toMatch(/WPCG website about events, local businesses/);
    // White text on the header and buttons, and link colour on white: WCAG AA (4.5:1).
    const lum = (hex: string) => {
      const c = hex.replace("#", "").match(/../g)!.map((x) => parseInt(x, 16) / 255).map((v) => (v <= 0.03928 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4));
      return 0.2126 * c[0] + 0.7152 * c[1] + 0.0722 * c[2];
    };
    const ratio = (a: string, b: string) => { const [x, y] = [lum(a), lum(b)].sort((m, n) => n - m); return (x + 0.05) / (y + 0.05); };
    for (const c of [p.brand.navy, p.brand.blue, p.brand.ink]) expect(ratio(c, "#FFFFFF"), c).toBeGreaterThanOrEqual(4.5);
  });

  // Issue #35 (Gaurav, 22 Dec 2026): the P&C Donation is a P&C feature, so it is on the P&C app and not on WPCG's.
  const donations = [
    { id: "10", name: "P&C Donation (monthly)", price: "10.00", price_label: "$10", period: "month", checkout_url: "https://example.org/checkout-3/?plan=10", url: "" },
    { id: "11", name: "P&C Donation (one-time)", price: "25.00", price_label: "$25", period: "", checkout_url: "https://example.org/checkout-3/?plan=11", url: "" },
  ];

  test("AC-D1 (#35): the P&C app lists the P&C Donation, each option opening its own checkout; WPCG's plans stay out", () => {
    const r = cut({ ids: [], urls: [] }, null, donations);
    expect(r.cut.records.plans.map((p: { id: string }) => p.id)).toEqual(["10", "11"]);
    const screen = SCREEN_FUNCTIONS.join({ index: r.cut, partner: r.cut.partner ?? null, today: "2026-12-22", home: r.cut.home }) as { plans: { name: string; priceLabel: string; period: string; checkoutUrl: string }[] };
    expect(screen.plans).toEqual([
      { id: "10", name: "P&C Donation (monthly)", priceLabel: "$10", period: "month", checkoutUrl: "https://example.org/checkout-3/?plan=10" },
      { id: "11", name: "P&C Donation (one-time)", priceLabel: "$25", period: "", checkoutUrl: "https://example.org/checkout-3/?plan=11" },
    ]);
    expect(hasContact(r.raw)).toBe(false);
  });

  test("AC-D1 (#35): the P&C app calls its plan card a P&C donation, not a WPCG membership", () => {
    const p = packFile("pnc");
    const card = [p.copy.joinEyebrow, p.copy.joinTitle, p.copy.joinLead, p.copy.joinNote].join(" ");
    expect(p.copy.joinEyebrow).toMatch(/donat/i);
    expect(card).not.toMatch(/WPCG|membership|join/i);
    const w = packFile("wpcg");
    expect(w.copy.joinEyebrow).toBe("Membership"); // the WPCG app's card reads as before
  });

  // The P&C app's phone walk on staging (journeys/pnc-app-walk.mjs, 22 Dec 2026).
  const src = (rel: string) => readFileSync(fileURLToPath(new URL(rel, import.meta.url)), "utf8");
  const phpEval = (code: string) => JSON.parse(execFileSync("php", ["-r", `require ${JSON.stringify(fileURLToPath(new URL("../wordpress/mu-plugins/wpcg-app/brand-cut.php", import.meta.url)))}; echo json_encode(${code});`], { encoding: "utf8" }));
  const page = (title: string, url: string, published: string) => ({ url, title, kind: "News", updated: published, published, text: `## ${title}\nWords.` });

  test("PNC-W1 (walk N2): a [TEST] post, event or deal never reaches the P&C app, in any list", () => {
    const t = { title: "[TEST] P&C notice check", url: "https://example.org/test-pc-notice-check-4/", date: "2026-12-22", image: "", body: "Staging test." };
    const real = { title: "P&C BBQ at the school", url: "https://example.org/pc-bbq/", date: "2026-03-01", image: "", body: "" };
    const tev = { ...ev("t1", "https://example.org/event/test-ev/"), name: "[TEST] P&C movie night" };
    const r = cut({ ids: ["t1"], urls: [t.url, real.url, tev.url] }, { events: [tev, ev("p9", "https://example.org/event/p9/")], classes: [], news: [t, real] }, null, (site) => {
      site.pages.push(page(t.title, t.url, "2026-12-22 01:37:30"), page(real.title, real.url, "2026-03-01 10:00:00"));
      site.records.events.push({ id: "t1", name: tev.name, url: tev.url, start: "2027-03-12 18:30:00", end: "2027-03-12 20:30:00" });
    });
    expect(r.raw).not.toMatch(/\[TEST\]/);
    expect(r.cut.home.news.map((n: { url: string }) => n.url)).toEqual([real.url]);
    expect(r.cut.home.events.map((e: { id: string }) => e.id)).toEqual(["p9"]);
    expect(r.cut.pages.map((p: { url: string }) => p.url)).toEqual([real.url]);
    expect(r.counts.events).toBe(0);
    expect(phpEval(`array_map("wpcg_brand_is_test", array("[TEST] P&C notice check", "[test] x", "P&C BBQ", "Testing day at the school"))`)).toEqual([true, true, false, false]);
  });

  test("PNC-W2 (walk N3): the P&C's home news is its latest real posts, test posts skipped before the newest are taken", () => {
    const pnc = src("../wordpress/mu-plugins/wpcg-app/pnc.php");
    expect(pnc).toMatch(/wpcg_brand_is_test\(/);
  });

  test("PNC-W3 (walk N8, E3): a build before the events plugin is up keeps the last P&C index instead of one with no events", () => {
    // The app's api/index is answered at init priority 0, before The Events Calendar registers its post type; a build
    // there found no P&C events, so Now said "No events yet" and Events had no past events until the next cron build.
    expect(phpEval(`array(wpcg_brand_should_build(false, true), wpcg_brand_should_build(false, false), wpcg_brand_should_build(true, true))`)).toEqual([false, true, true]);
    expect(src("../wordpress/mu-plugins/wpcg-app/brands.php")).toMatch(/wpcg_brand_should_build\(\s*post_type_exists\( 'tribe_events' \)/);
  });

  test("PNC-W4 (walk M4): the P&C's contact goes to the school's live P&C page, not the old 404 address", () => {
    const live = "https://wentworthpointpublic.schools.nsw.gov.au/school-life/community-involvement";
    const brands = src("../wordpress/mu-plugins/wpcg-app/brands.php");
    expect(brands).toContain(`'url'   => '${live}'`);
    expect(packFile("pnc").getInvolved.find((g: { label: string }) => /contact/i.test(g.label)).url).toBe(live);
    expect(brands + JSON.stringify(packFile("pnc"))).not.toMatch(/parents--carers/);
  });

  test("PNC-W5 (walk N4, R-news): /news is the P&C app's all-posts page, newest first; Latest news links to it", () => {
    const a = page("Older P&C post", "https://example.org/older/", "2025-05-05 11:29:28");
    const b = page("Newer P&C post", "https://example.org/newer/", "2026-04-23 13:32:21");
    const r = cut({ ids: [], urls: [a.url, b.url, "https://example.org/test-pc/"] }, null, null, (site) => site.pages.push(a, b, page("[TEST] P&C notice check", "https://example.org/test-pc/", "2026-12-22 00:00:00")));
    const screen = SCREEN_FUNCTIONS.news({ index: r.cut, partner: r.cut.partner ?? null, today: "2026-12-22", home: r.cut.home }) as { items: { url: string }[] };
    expect(screen.items.map((n) => n.url)).toEqual([b.url, a.url]);
    expect(packFile("pnc").routes).toEqual({ news: "/news", unknownToNow: true });
    expect(packFile("wpcg").routes).toEqual({ news: "", unknownToNow: false }); // the WPCG app's routes are as before
    const app = src("../web/src/App.tsx");
    expect(app).toMatch(/<News \/>/);
    expect(app).toMatch(/pack\.routes\.unknownToNow/);
    expect(src("../web/src/screens/Now.tsx")).toMatch(/title="Latest news" more=\{[^}]*go\("news"\)/);
  });
});
