// The Now screen mirrors the website's home page (Gaurav, 18 Dec 2026: "only show data which reflects home page -
// eg 2 deals ..., only featured listings, newsletter, events as cards, high level totals"). NOW-E1..E4.
import { describe, expect, test } from "vitest";
import { execFileSync } from "node:child_process";
import { mkdtempSync, writeFileSync } from "node:fs";
import { tmpdir } from "node:os";
import { join } from "node:path";
import { fileURLToPath } from "node:url";
import { now } from "../worker/src/screens";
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
    expect(Object.keys(h.deals[0]!).sort()).toEqual(["business", "discount", "ends", "id", "image", "title", "url"]);
    expect(JSON.stringify(h)).not.toMatch(/SECRET1|a@b\.com|0435/);
    expect(h.deals[0]!.url).toBe("");
  });

  test("NOW-E4: the served index has no home block when WordPress gave none", () => {
    const dir = mkdtempSync(join(tmpdir(), "wpcg-now-"));
    writeFileSync(join(dir, "site.json"), JSON.stringify(siteIndex()));
    const body = JSON.parse(execFileSync("php", [PHP, join(dir, "site.json"), ""], { encoding: "utf8" }));
    expect("home" in body).toBe(false);
  });
});
