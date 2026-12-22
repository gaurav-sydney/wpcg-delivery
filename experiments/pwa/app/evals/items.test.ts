// The in-app detail screens (Gaurav, 18 Dec: "shouldn't it be fully navigable - all links were indexed in WPCG") and
// the one site config (Gaurav, 18 Dec: "keep the main url in config to port it to live website"). ITEM-E1..E3, SITE-E1.
import { describe, expect, test } from "vitest";
import { readFileSync, readdirSync, statSync } from "node:fs";
import { join } from "node:path";
import { fileURLToPath } from "node:url";
import { deals } from "../worker/src/screens";
import { itemFor, itemKey, itemList } from "../worker/src/screens/items";
import { publicIndex } from "../worker/src/privacy";
import type { HomePicks } from "../worker/src/types";
import pack from "../pack/wpcg.json";
// @ts-expect-error plain JS module with no types
import { CARD_HOSTS, SITES, TARGET } from "../web/public/agent/sites.js";
import { partnerIndex, siteIndex } from "./fixture";

const index = publicIndex(siteIndex());
const firstListing = index.records.listings![0]!;
const newsPage = index.pages.find((p) => p.kind === "News")!;
const home: HomePicks = {
  stats: [],
  events: [{ id: "e1", name: "Carols night", url: "https://example.org/events/carols/", start: "2026-12-20 18:00:00", end: "2026-12-20 20:00:00", venue: "The park", address: "1 Park Rd", cost: "0", image: "https://example.org/c.jpg", body: "Bring a picnic.\n\n## What to bring\n\n- A rug\n- A torch" }],
  classes: [],
  deals: [{ id: "d1", title: "Property offer", business: "Metro", discount: "", ends: "2026-12-31", url: "https://example.org/o/1/", image: "", category: "Property", body: "New clients get two months free.", claim: "Quote (on the website) when you call." }],
  featured: [{ id: "f1", name: String(firstListing.name), url: firstListing.url, category: "Shops", image: "", body: "Fresh words from the listing." }],
  news: [],
  newsletter: null,
};
const input = { index, partner: partnerIndex, today: "2026-12-18", home };

describe("Detail screens", () => {
  test("ITEM-E1: every kind the app shows opens in the app, from the home page's picks or the index", () => {
    const ev = itemFor(input, "https://example.org/events/carols");
    expect(ev).toMatchObject({ kind: "event", title: "Carols night", venue: "The park", address: "1 Park Rd", cost: "0" });
    expect(ev!.body).toContain("## What to bring");
    const place = itemFor(input, firstListing.url);
    expect(place).toMatchObject({ kind: "place", body: "Fresh words from the listing." });
    expect(itemFor(input, "https://example.org/o/1/")).toMatchObject({ kind: "deal", business: "Metro", ends: "2026-12-31", claim: "Quote (on the website) when you call." });
    expect(itemFor(input, newsPage.url)).toMatchObject({ kind: "news", title: newsPage.title });
    expect(itemFor(input, "https://example.org/news/park/")).toMatchObject({ kind: "news", body: "Works start in January." });
    // The Deals tab lists the home page's deals, which the detail screen can open.
    expect(deals(input).current.map((d) => d.url)).toEqual(["https://example.org/o/1/"]);
  });

  test("ITEM-E2: no item carries an offer code, an email address or a phone number, and no empty fact", () => {
    const all = itemList(input);
    const text = JSON.stringify(all);
    expect(text).not.toMatch(/@example\.org|0412 345 678|offer_code|primary_contact/);
    const allowed = new Set(["kind", "title", "url", "image", "body", "start", "end", "venue", "address", "cost", "category", "area", "website", "business", "discount", "ends", "claim", "date"]);
    for (const i of all) {
      for (const [k, v] of Object.entries(i)) {
        expect(allowed.has(k)).toBe(true);
        if (k !== "body" && k !== "image") expect(String(v).trim()).not.toBe("");
      }
    }
  });

  test("ITEM-E3: one page is one item whatever the address form; an unknown page gives nothing", () => {
    expect(itemKey("http://www.Example.org/a/?x=1#y")).toBe(itemKey("https://example.org/a"));
    expect(itemFor(input, "https://example.org/not-here/")).toBeNull();
    const keys = itemList(input).map((i) => itemKey(i.url));
    expect(new Set(keys).size).toBe(keys.length);
  });

  test("ITEM-E4: other site pages open in the app, and an item with no picture takes its page's own one", () => {
    // Gaurav, 18 Dec: "still not fully navigable" and "we have lost a lot of images".
    const plain = index.pages.find((p) => p.kind !== "News" && !itemList({ ...input, home: null }).some((i) => i.kind !== "page" && itemKey(i.url) === itemKey(p.url)))!;
    expect(itemFor(input, plain.url)).toMatchObject({ kind: "page", title: plain.title });
    const withPicture = { ...input, home: { ...home, pictures: [{ url: newsPage.url, image: "https://example.org/n.jpg" }] } };
    expect(itemFor(withPicture, newsPage.url)!.image).toBe("https://example.org/n.jpg");
  });
});

describe("One site config", () => {
  test("SITE-E1: every site address comes from pack \"sites\"; nothing else in the app names one", () => {
    const sites = (pack.sites as Record<string, { wpcg: string; wpsc: string }>)[pack.target]!;
    expect(TARGET).toBe(pack.target);
    expect(SITES).toEqual(sites);
    for (const s of [sites.wpcg, sites.wpsc]) expect(CARD_HOSTS).toContain(new URL(s).hostname);
    const manifest = JSON.parse(readFileSync(new URL("../web/public/agent/agent-manifest.json", import.meta.url), "utf8"));
    expect(manifest.allowed_peers).toEqual([sites.wpcg, sites.wpsc]);
    // No source file outside the pack and the files scripts/sites.mjs writes names a site.
    const hosts = Object.values(pack.sites as Record<string, { wpcg: string; wpsc: string }>).flatMap((t) => [t.wpcg, t.wpsc].map((u) => new URL(u).hostname));
    const root = fileURLToPath(new URL("..", import.meta.url));
    const written = new Set(["web/public/agent/agent-manifest.json", "web/public/agent/wpcg_app_assistant.network.json", "web/public/agent/sites.js"]);
    const found: string[] = [];
    const walk = (dir: string) => {
      for (const name of readdirSync(join(root, dir))) {
        const rel = dir ? `${dir}/${name}` : name;
        // Brand apps (21 Dec): every pack is a site config, the acceptance suite names the addresses it tests, and the
        // brand builds are generated like app/.
        if (/^(node_modules|evals|dist|web\/dist|\.astro|acceptance|wordpress\/mu-plugins\/wpcg-app\/(app|app-root|pnc|pnc-app)|web\/src\/ask\/vendor)$/.test(rel) || /package-lock|\.md$|\.png$/.test(name)) continue;
        if (statSync(join(root, rel)).isDirectory()) walk(rel);
        else if (!written.has(rel) && !/^pack\/[a-z-]+\.json$/.test(rel) && hosts.some((h) => readFileSync(join(root, rel), "utf8").includes(h))) found.push(rel);
      }
    };
    walk("");
    expect(found).toEqual([]);
  });
});
