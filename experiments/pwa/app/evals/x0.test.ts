// X0 checks (experiments/pwa/X0-PLAN.md §5), on the template. Small on purpose.
import { describe, expect, test } from "vitest";
import { execSync } from "node:child_process";
import { portFor, handle, type Env } from "../worker/src/index";
import { hasContact } from "../worker/src/privacy";
import { SCREENS } from "../worker/src/types";
import { checkBudget } from "../template/src/server/budget.ts";
import { fetcher, memoryKV, siteIndex } from "./fixture";
import pack from "../pack/wpcg.json";

const NOW = "2026-12-11T01:00:00Z"; // 11 Dec, Sydney: the Twilight Christmas Market (12 Dec) is still ahead.

async function built() {
  const kv = memoryKV();
  const env = { SCREENS: kv as unknown as KVNamespace, NOW } as Env;
  const port = portFor(env, fetcher(siteIndex()));
  await port.build();
  return { kv, env, port };
}

describe("X0 on the template", () => {
  test("X0-E1: each screen opens with one KV read and is under 30 KB (Ask's index excepted)", async () => {
    const { kv, env } = await built();
    for (const name of SCREENS) {
      kv.reads = 0;
      const port = portFor(env);
      const r = await port.screen(name, { scopeId: "public" });
      expect("envelope" in r).toBe(true);
      const body = JSON.stringify(r);
      const check = checkBudget(name, port.timing(), body, { reads: 1, bytes: 30_000 });
      expect(check.why).toEqual([]);
      expect(kv.reads).toBe(1);
    }
  });

  test("X0-E2: no screen holds an email address or phone number, and unlisted fields are gone", async () => {
    const { kv } = await built();
    for (const [key, { value }] of kv.map) {
      if (!key.startsWith("screen:")) continue;
      expect(hasContact(value), key).toBe(false);
      expect(value).not.toMatch(/organiser_email|mailto:/);
    }
  });

  test("X0-E3: upcoming events by Sydney date, ended offers hidden", async () => {
    const { port } = await built();
    const events = await port.screen("events", { scopeId: "public" });
    const deals = await port.screen("deals", { scopeId: "public" });
    if (!("envelope" in events) || !("envelope" in deals)) throw new Error("no screens");
    const e = events.envelope.data as { upcoming: { name: string }[]; past: { name: string }[] };
    expect(e.upcoming.map((x) => x.name)).toEqual(["Twilight Christmas Market", "Carols night"]);
    expect(e.past.map((x) => x.name)).toContain("Diwali Fundraiser");
    const d = deals.envelope.data as { current: { name: string }[] };
    expect(d.current.map((x) => x.name)).toEqual(["Harbour Brew member coffee"]);
  });

  test("the phone's revision gets 'unchanged', a site with no change writes nothing, and the app cannot write", async () => {
    const { env, port } = await built();
    expect((await port.build()).written).toBe(false);
    const first = await handle(new Request("https://app/api/screens/now"), env);
    const { rev } = (await first.json()) as { rev: string };
    const again = await handle(new Request(`https://app/api/screens/now?rev=${rev}`), env);
    expect(await again.json()).toEqual({ unchanged: true, rev });
    const post = await handle(new Request("https://app/api/commands", { method: "POST", body: "{}" }), env);
    expect(post.status).toBe(405);
    const health = (await (await handle(new Request("https://app/api/health"), env)).json()) as { ok: boolean; counts: Record<string, number> };
    expect(health.ok).toBe(true);
    expect(health.counts.events).toBe(4);
  });

  test("X0-E7: the branch touches only experiments/pwa/ and LINEAR-PENDING.md", () => {
    let names = "";
    try {
      names = execSync("git diff --name-only origin/main...HEAD", { encoding: "utf8" });
    } catch {
      return; // no main to compare with (a shallow copy); CI and the PR show the same list
    }
    const outside = names.split("\n").filter((f) => f && !f.startsWith("experiments/pwa/") && f !== "LINEAR-PENDING.md");
    expect(outside).toEqual([]);
  });

  test("X0-E4: Ask on the app's index gives the website assistant's top link for each starter", async () => {
    const { env } = await built();
    const served = await (await handle(new Request("https://app/api/index"), env)).json();
    // The assistant's own modules, copied at build (npm run evals copies them first).
    // @ts-expect-error plain JS module with no types
    const { SiteSearch } = await import("../web/src/ask/vendor/site-actions.js");
    // @ts-expect-error plain JS module with no types
    const { SiteAnswer } = await import("../web/src/ask/vendor/site-answer.js");
    const top = async (snapshot: unknown, q: string) => {
      SiteSearch.snapshot = Promise.resolve(snapshot);
      const a = await SiteAnswer.answer(q);
      return { found: a.found, url: a.items.find((i: { url?: string }) => i.url)?.url ?? a.links[0]?.url ?? null };
    };
    for (const q of pack.starters) {
      const site = await top(siteIndex(), q);
      expect(site.url, q).toBeTruthy();
      expect(await top(served, q), q).toEqual(site);
    }
    SiteSearch.snapshot = null;
  });
});
