// The Now screen mirrors the website's home page (Gaurav, 18 Dec 2026: "only show data which reflects home page -
// eg 2 deals ..., only featured listings, newsletter, events as cards, high level totals"). NOW-E1..E4.
import { describe, expect, test } from "vitest";
import { execFileSync } from "node:child_process";
import { mkdtempSync, writeFileSync } from "node:fs";
import { tmpdir } from "node:os";
import { join } from "node:path";
import { fileURLToPath } from "node:url";
import { directory, events, now } from "../worker/src/screens";
import { publicIndex } from "../worker/src/privacy";
import type { HomePicks } from "../worker/src/types";
import { partnerIndex, siteIndex } from "./fixture";

const PHP = fileURLToPath(new URL("./served-index.php", import.meta.url));

const home: HomePicks = {
  stats: [
    { id: "events", label: "Upcoming events", count: 0, note: "", url: "https://example.org/events/" },
    { id: "deals", label: "Local deals", count: 2, note: "2 ending soon", url: "https://example.org/local-deals/" },
    { id: "businesses", label: "Featured businesses", count: 12, note: "Explore local", url: "https://example.org/all-listings/" },
  ],
  events: [],
  classes: [],
  deals: [
    { id: "1", title: "Property offer", business: "Metro", discount: "", ends: "2026-12-31", url: "https://example.org/o/1/", image: "https://example.org/a.jpg" },
    { id: "2", title: "Pest offer", business: "Oracle", discount: "$80", ends: "2026-12-31", url: "https://example.org/o/2/", image: "" },
  ],
  featured: [{ id: "9", name: "Fone Galaxy", url: "https://example.org/b/9/", category: "Shopping & Retail", image: "https://example.org/f.jpg" }],
  news: [{ title: "Sponsor deals", url: "https://example.org/n/1/", date: "2026-11-28", image: "https://example.org/n.jpg" }],
  newsletter: { title: "Newsletter August 2026", url: "https://example.org/nl.pdf", image: "https://example.org/c.png", archive: "https://example.org/newsletters/" },
};

function served(h: unknown): Record<string, unknown> {
  const dir = mkdtempSync(join(tmpdir(), "wpcg-now-"));
  writeFileSync(join(dir, "site.json"), JSON.stringify(siteIndex()));
  writeFileSync(join(dir, "home.json"), JSON.stringify(h));
  return JSON.parse(execFileSync("php", [PHP, join(dir, "site.json"), "", join(dir, "home.json")], { encoding: "utf8" }));
}

describe("Now mirrors the home page", () => {
  test("NOW-E1: with the home page's picks, Now shows exactly those deals, featured businesses, totals and newsletter", () => {
    const s = now({ index: publicIndex(siteIndex()), partner: partnerIndex, today: "2026-12-11", home });
    expect(s.from).toBe("home");
    expect(s.deals.map((d) => d.id)).toEqual(["1", "2"]);
    expect(s.featured.map((f) => f.title)).toEqual(["Fone Galaxy"]);
    expect(s.stats.map((x) => [x.id, x.count])).toEqual([["events", 0], ["deals", 2], ["businesses", 12]]);
    expect(s.news[0]).toMatchObject({ title: "Sponsor deals", image: "https://example.org/n.jpg" });
    expect(s.newsletter?.url).toBe("https://example.org/nl.pdf");
  });

  test("NOW-E2: without them (no WordPress), no featured row is invented and the totals come from the index", () => {
    const index = publicIndex(siteIndex());
    const s = now({ index, partner: partnerIndex, today: "2026-12-11" });
    expect(s.from).toBe("index");
    expect(s.featured).toEqual([]);
    expect(s.newsletter).toBeNull();
    expect(s.stats.find((x) => x.id === "businesses")?.count).toBe((index.records.listings ?? []).length);
  });

  test("NOW-E3: the PHP fence keeps only listed fields, scrubs phones and emails and drops non-web addresses", () => {
    const dirty = {
      ...home,
      deals: [{ ...home.deals[0], code: "SECRET1", email: "a@b.com", title: "Call 0435 320 256", url: "javascript:alert(1)" }],
    };
    const h = served(dirty).home as HomePicks;
    expect(Object.keys(h.deals[0]!).sort()).toEqual(["body", "business", "category", "claim", "discount", "ends", "id", "image", "title", "url", "website"]);
    expect(JSON.stringify(h)).not.toMatch(/SECRET1|a@b\.com|0435/);
    expect(h.deals[0]!.url).toBe("");
  });

  test("NOW-E4: the served index has no home block when WordPress gave none", () => {
    const dir = mkdtempSync(join(tmpdir(), "wpcg-now-"));
    writeFileSync(join(dir, "site.json"), JSON.stringify(siteIndex()));
    const body = JSON.parse(execFileSync("php", [PHP, join(dir, "site.json"), ""], { encoding: "utf8" }));
    expect("home" in body).toBe(false);
  });

  // Gaurav, 18 Dec: "Can you limit events to last six only - listings to featured listing".
  test("NOW-E5: events are the latest six, upcoming first, past ones marked past, on Now and on Events", () => {
    const ev = (id: string, start: string) => ({ id, name: `E${id}`, url: `https://example.org/e/${id}/`, start, end: start, venue: "", cost: "", image: "" });
    const many = { ...home, events: [ev("1", "2026-12-20 10:00:00"), ...["2", "3", "4", "5", "6", "7"].map((i) => ev(i, `2026-11-0${i} 10:00:00`))] };
    const input = { index: publicIndex(siteIndex()), partner: partnerIndex, today: "2026-12-11", home: many };
    const s = now(input);
    expect(s.events.map((e) => e.id)).toEqual(["1", "2", "3", "4", "5", "6"]);
    expect(s.events[0]!.badge).toBeUndefined();
    expect(s.events.slice(1).every((e) => e.badge === "Past")).toBe(true);
    const e = events(input);
    expect(e.upcoming.map((x) => x.id)).toEqual(["1"]);
    expect(e.upcoming.length + e.past.length).toBe(6);
    const plain = events({ ...input, home: null });
    expect(plain.upcoming.length + plain.past.length).toBeLessThanOrEqual(6);
  });

  test("NOW-E6: Find local is the Local Guide tiles, the featured businesses first, then every other business A to Z", () => {
    // Gaurav, 18 Dec: "tiles for local guide and only 6 featured listings and then explore more"; "featured first".
    const featured = [
      { id: "9", name: "Fone Galaxy", url: "https://example.org/b/9/", category: "Shopping & Retail", image: "" },
      { id: "8", name: "Barber Dept", url: "https://example.org/b/8/", category: "Services", image: "" },
    ];
    const guide = [{ title: "Food & Drink", url: "https://example.org/local-guide/food-drink/", icon: "fas_cocktail" }];
    const pictures = [{ url: "https://example.org/b/9", image: "https://example.org/fone.jpg" }];
    const input = { index: publicIndex(siteIndex()), partner: partnerIndex, today: "2026-12-11", home: { ...home, featured, guide, pictures } };
    const d = directory(input);
    expect(d.featured.map((l) => l.name)).toEqual(["Fone Galaxy", "Barber Dept"]);
    expect(d.listings.slice(0, 2).map((l) => l.name)).toEqual(["Fone Galaxy", "Barber Dept"]);
    const rest = d.listings.slice(2).map((l) => l.name);
    expect(rest).toEqual([...rest].sort((a, b) => a.localeCompare(b)));
    expect(d.guide).toEqual(guide);
    expect(d.featured[0]!.image).toBe("https://example.org/fone.jpg");
    expect(now(input).featured.length).toBe(2);
    const plain = directory({ ...input, home: null });
    expect(plain.featured).toEqual([]);
    expect(plain.guide).toEqual([]);
  });
});
