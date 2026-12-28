// What people's phones get when something changes (F-125, F-100, F-112). Each runs the site's own 15-minute
// job for some days on a made-up site. P1 and P2 stop a merge, P3 doesn't. Needs php with SQLite.
import { execFileSync } from "node:child_process";
import { fileURLToPath } from "node:url";
import { describe, expect, it } from "vitest";

const PHP = fileURLToPath(new URL("./alerts-told.php", import.meta.url));
type Told = { at: string; title: string; body: string };
const told = (days: object): Record<"wpcg" | "pnc", Told[] | undefined> => JSON.parse(execFileSync("php", [PHP, JSON.stringify(days)], { encoding: "utf8" }));
const market = (at: string, start: string, more = {}) => ({ at, id: 41, type: "tribe_events", title: "Twilight market", meta: { _EventStartDate: start }, ...more });
const deal = (at: string, id: number) => ({ at, id, type: "wpcg_partner_offer", title: "Book shop", meta: { _wpcg_cpo_business_name: "Book shop", _wpcg_cpo_discount_label: "5% off" } });
const titles = (t?: Told[]) => (t ?? []).map((x) => x.title);

describe("AL: what is told when something changes", () => {
  it("AC-TL1 (P2) an event that moves at night, after its reminder went, tells its new day once, in the morning", () => {
    const { wpcg } = told({ from: "2026-12-16 10:00:00", until: "2026-12-19 18:00:00", saves: [market("2026-12-16 10:15:00", "2026-12-19 17:00:00"), market("2026-12-18 22:30:00", "2026-12-21 17:00:00")] });
    expect(titles(wpcg)).toEqual(["New event: Twilight market", "Tomorrow: Twilight market", "New date: Twilight market"]);
    expect(wpcg![2]).toEqual({ at: "2026-12-19 08:00:00", title: "New date: Twilight market", body: "Now Mon 21 Dec, 5 PM." });
  });

  it("AC-TL2 (P3) an event that moves away and back again is still reminded of the evening before", () => {
    const { wpcg } = told({ from: "2026-12-16 10:00:00", until: "2026-12-19 18:00:00", saves: [market("2026-12-16 10:15:00", "2026-12-19 17:00:00"), market("2026-12-16 12:00:00", "2026-12-22 17:00:00"), market("2026-12-16 14:00:00", "2026-12-19 17:00:00")] });
    expect(wpcg!.filter((x) => x.at === "2026-12-18 18:00:00").map((x) => x.title)).toEqual(["Tomorrow: Twilight market"]);
  });

  it("AC-N2 (P2) a P&C deal reaches no P&C phone, and a P&C event does", () => {
    const { wpcg, pnc } = told({ from: "2026-12-16 10:00:00", until: "2026-12-16 11:00:00", pnc: [41, 70], saves: [market("2026-12-16 10:15:00", "2026-12-19 17:00:00"), deal("2026-12-16 10:15:00", 70)] });
    expect(titles(wpcg)).toEqual(["New event: Twilight market", "New member deal: Book shop"]);
    expect(titles(pnc)).toEqual(["New event: Twilight market"]);
  });

  it("AC-L2 (P2) while alerts to everyone are closed, a class the committee published stays silent when it moves", () => {
    const days = { from: "2026-12-16 10:00:00", until: "2026-12-20 18:00:00", saves: [market("2026-12-16 10:15:00", "2026-12-19 17:00:00", { by_the_committee: true }), market("2026-12-17 10:00:00", "2026-12-20 17:00:00")] };
    expect(titles(told({ ...days, alerts_closed: true }).wpcg)).toEqual([]);
    expect(titles(told({ ...days, alerts_closed: false }).wpcg)).toEqual(["New event: Twilight market", "New date: Twilight market", "Tomorrow: Twilight market"]);
  });
});
