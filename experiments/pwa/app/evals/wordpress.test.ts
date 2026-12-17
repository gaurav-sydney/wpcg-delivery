// The WordPress (Hostinger) binding: the PHP fence must serve exactly what the TypeScript fence keeps, and the phone
// must build the same screens from it as the Worker did. Needs php on the PATH.
import { describe, expect, test } from "vitest";
import { execFileSync } from "node:child_process";
import { mkdtempSync, writeFileSync } from "node:fs";
import { tmpdir } from "node:os";
import { join } from "node:path";
import { fileURLToPath } from "node:url";
import { filter } from "../worker/src/wpcg";
import { hasContact, publicIndex } from "../worker/src/privacy";
import { SCREEN_FUNCTIONS } from "../worker/src/screens";
import { SCREENS } from "../worker/src/types";
import { localScreens, type ServedIndex } from "../web/src/localScreens";
import { partnerIndex, siteIndex } from "./fixture";

// eslint-disable-next-line @typescript-eslint/no-explicit-any
const read = async (r: Response): Promise<any> => r.json();
const PHP = fileURLToPath(new URL("./served-index.php", import.meta.url));
const NOW = new Date("2026-12-11T01:00:00Z");

function served(partner: unknown = partnerIndex): string {
  const dir = mkdtempSync(join(tmpdir(), "wpcg-app-"));
  writeFileSync(join(dir, "site.json"), JSON.stringify(siteIndex()));
  if (partner) writeFileSync(join(dir, "partner.json"), JSON.stringify(partner));
  return execFileSync("php", [PHP, join(dir, "site.json"), partner ? join(dir, "partner.json") : ""], { encoding: "utf8" });
}

function siteFetcher(body: string, etag = '"r1"') {
  let calls = 0;
  const f = (async () => {
    calls++;
    return new Response(body, { headers: { "content-type": "application/json", etag } });
  }) as unknown as typeof fetch;
  return { f, calls: () => calls };
}

describe("WordPress binding", () => {
  test("WP-E1: the PHP fence serves exactly what the TypeScript fence keeps, partner news included", () => {
    const want = { ...publicIndex(siteIndex()), partner: filter({ site: siteIndex(), partner: partnerIndex }).partner };
    expect(JSON.parse(served())).toEqual(JSON.parse(JSON.stringify(want)));
    expect(JSON.parse(served(null)).partner).toBeNull();
  });

  test("WP-E2: the served index holds no email address or phone number", () => {
    const body = served();
    expect(hasContact(body)).toBe(false);
    expect(body).not.toMatch(/organiser_email|mailto:|tel:/);
  });

  test("WP-E3: the phone builds the same screens as the Worker, and answers unchanged for its own revision", async () => {
    const body = served();
    const site = siteFetcher(body);
    const get = localScreens({ indexUrl: "/app/api/index", fetcher: site.f, now: () => NOW, reuseMs: 60_000 });
    const index = JSON.parse(body) as ServedIndex;
    for (const name of SCREENS) {
      const r = await read(await get(`/app/api/screens/${name}`));
      expect(r.data, name).toEqual(JSON.parse(JSON.stringify(SCREEN_FUNCTIONS[name]({ index, partner: index.partner ?? null, today: "2026-12-11" }))));
      const again = await read(await get(`/app/api/screens/${name}?rev=${encodeURIComponent(r.rev)}`));
      expect(again).toEqual({ unchanged: true, rev: r.rev });
    }
    expect(site.calls()).toBe(1);
    const events = await read(await get("/app/api/screens/events"));
    expect(events.data.upcoming.map((e: { name: string }) => e.name)).toEqual(["Twilight Christmas Market", "Carols night"]);
  });

  test("WP-E4: a new day or a new index changes the revision", async () => {
    const body = served();
    const a = await read(await localScreens({ indexUrl: "/i", fetcher: siteFetcher(body, '"r1"').f, now: () => NOW })("/api/screens/now"));
    const b = await read(await localScreens({ indexUrl: "/i", fetcher: siteFetcher(body, '"r2"').f, now: () => NOW })("/api/screens/now"));
    const c = await read(await localScreens({ indexUrl: "/i", fetcher: siteFetcher(body, '"r1"').f, now: () => new Date("2026-12-12T01:00:00Z") })("/api/screens/now"));
    expect(new Set([a.rev, b.rev, c.rev]).size).toBe(3);
  });
});
