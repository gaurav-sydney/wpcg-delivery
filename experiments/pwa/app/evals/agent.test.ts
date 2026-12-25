// X1, the agent in Ask: who it may contact, what reaches the screen, and that no personal details pass through it.
// The agent itself needs a visitor's AI key, so these check its files and its local tools, not a model's answers.
import { describe, expect, test } from "vitest";
import { readFileSync } from "node:fs";
// @ts-expect-error plain JS modules with no types
import { AppActions, CARD_HOSTS } from "../web/public/agent/site-actions.js";
// @ts-expect-error plain JS modules with no types
import { SiteSearch } from "../web/public/agent/site-search.js";
// @ts-expect-error plain JS modules with no types
import { ActionRegistry } from "../web/public/agent/runtime/actions.js";
import { calendarFile } from "../web/src/agent/items";

const file = (p: string) => readFileSync(new URL(p, import.meta.url), "utf8");
const manifest = JSON.parse(file("../web/public/agent/agent-manifest.json"));
const network = JSON.parse(file("../web/public/agent/wpcg_app_assistant.network.json"));
import pack from "../pack/wpcg.json";
// The partner agents come from the one site config (pack "target" and "sites"); staging until Gaurav says live.
const SITES = (pack.sites as Record<string, { wpcg: string; wpsc: string }>)[pack.target]!;
const STAGING = [SITES.wpcg, SITES.wpsc];

async function registered() {
  SiteSearch.useSnapshot({ pages: [], records: { events: [], listings: [], partner_offers: [] } });
  const registry = new ActionRegistry();
  const scope = { base: "https://example.test/app/agent", network: "wpcg_app_assistant" };
  await AppActions.registerActions({ register: (d: unknown) => registry.register(scope, d) });
  return registry.catalog(scope) as { name: string; effect: string; inputSchema: unknown }[];
}

function memoryStore() {
  const m = new Map<string, string>();
  AppActions.store = { getItem: (k: string) => m.get(k) ?? null, setItem: (k: string, v: string) => void m.set(k, v) };
  return m;
}

describe("X1 agent", () => {
  test("AG-E1 contacts only the two staging agents, and only with consent (closed policy)", () => {
    expect(manifest.allowed_peers).toEqual(STAGING);
    expect(manifest.peer_policy.mode).toBe("closed");
    for (const tool of network.tools) {
      for (const url of tool.tools ?? []) {
        if (/^https?:/.test(url)) expect(STAGING).toContain(new URL(url).origin);
      }
    }
  });

  test("AG-E2 every listed tool is registered, and none is irreversible", async () => {
    const catalog = await registered();
    expect(catalog.map((c) => c.name).sort()).toEqual([...manifest.actions.agentTools].sort());
    expect(catalog.filter((c) => c.effect === "irreversible")).toEqual([]);
  });

  test("AG-E3 no local tool takes a name, email or phone number", async () => {
    const text = JSON.stringify((await registered()).map((c) => c.inputSchema));
    expect(text).not.toMatch(/"(name|email|phone|mobile)"\s*:/i);
    expect(network.tools[0].instructions).toMatch(/no personal details/);
  });

  test("AG-E4 cards keep only WPCG and WPSC links and only dates in the given form", () => {
    memoryStore();
    const shown: unknown[] = [];
    const doc = (globalThis as { document?: unknown }).document;
    (globalThis as { document?: unknown }).document = { dispatchEvent: (e: { detail: unknown }) => shown.push(e.detail) };
    (globalThis as { CustomEvent?: unknown }).CustomEvent ??= class { constructor(public type: string, init: { detail: unknown }) { Object.assign(this, init); } };
    try {
      const r = AppActions.show([
        { source: "WPSC", kind: "program", title: "Juniors", url: "https://staging.wentworthpointsportsclub.com.au/juniors/", start: "next Saturday" },
        { source: "WPCG", kind: "event", title: "Elsewhere", url: "https://example.com/x" },
        { source: "WPCG", kind: "event", title: "Plain", url: "http://darkorchid-swallow-433462.hostingersite.com/x" },
      ]);
      expect(r).toMatchObject({ ok: true, shown: 1 });
      expect(r.dropped).toHaveLength(2);
      const item = (shown[0] as { items: Record<string, string>[] }).items[0];
      expect(item.start).toBeUndefined();
      expect(CARD_HOSTS).toContain(new URL(item.url).hostname);
      expect(AppActions.show([{ source: "WPCG", kind: "event", title: "X", url: "javascript:alert(1)" }]).ok).toBe(false);
    } finally {
      (globalThis as { document?: unknown }).document = doc;
    }
  });

  test("AG-E5 saved items and topics stay on the phone and can be removed", () => {
    const m = memoryStore();
    const item = { source: "WPCG", kind: "event", title: "Market", url: "https://darkorchid-swallow-433462.hostingersite.com/events/market/" };
    expect(AppActions.save(item)).toMatchObject({ ok: true, count: 1 });
    expect(AppActions.save(item)).toMatchObject({ ok: true, count: 1 });
    expect(AppActions.follow("Markets").topics).toEqual(["markets"]);
    expect(AppActions.remove(item.url)).toMatchObject({ ok: true, count: 0 });
    expect(AppActions.unfollow("markets").topics).toEqual([]);
    expect([...m.keys()].sort()).toEqual(["wpcg-app:saved", "wpcg-app:topics"]);
  });

  test("AG-E6 a calendar entry needs a start from the source and makes up no end", () => {
    const base = { source: "WPCG" as const, kind: "event", title: "Market, Day", url: "https://darkorchid-swallow-433462.hostingersite.com/e/" };
    expect(calendarFile(base)).toBeNull();
    const timed = calendarFile({ ...base, start: "2026-12-20T10:00" })!;
    expect(timed).toContain("DTSTART;TZID=Australia/Sydney:20261220T100000");
    expect(timed).not.toContain("DTEND");
    expect(timed).toContain("SUMMARY:Market\\, Day");
    expect(calendarFile({ ...base, start: "2026-12-20" })).toContain("DTEND;VALUE=DATE:20261221");
  });

  test("AG-E7 the service worker leaves the agent and partner files to the network; the site serves json", () => {
    const sw = file("../web/public/sw.js");
    expect(sw).toContain('at("agent/")');
    expect(sw).toContain("url.pathname.startsWith(BASE)");
    expect(file("../wordpress/mu-plugins/wpcg-app.php")).toMatch(/'json'\s*=>/);
  });
});
