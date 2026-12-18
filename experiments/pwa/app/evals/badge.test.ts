// Unread counts (Gaurav, 18 Dec 2026): "I want notifications to remain on app tile for until people clear it" and
// "let number be there on bell inside app as well". The count drops as alerts are opened, not when the app opens.
import { readFileSync } from "node:fs";
import { fileURLToPath } from "node:url";
import { runInNewContext } from "node:vm";
import { describe, expect, it } from "vitest";
import { isUnread, readAll, readOne, startState, unreadCount, type Alert } from "../web/src/alerts";
import { badgeText } from "../web/src/badge";

const file = (p: string) => readFileSync(fileURLToPath(new URL(p, import.meta.url)), "utf8");
const now = Date.parse("2026-12-18T10:00:00");
const alert = (id: number, at: string): Alert => ({ id, kind: "event_new", group: "events", title: `Alert ${id}`, message: "", url: "", at });
const list = [alert(5, "2026-12-18 09:00:00"), alert(4, "2026-12-17 18:00:00"), alert(3, "2026-12-16 08:00:00"), alert(2, "2026-12-10 08:00:00"), alert(1, "2026-12-01 08:00:00")];

describe("Unread counts", () => {
  it("BADGE-1: first use counts the last three days; anything seen with the old dot starts read", () => {
    expect(unreadCount(list, startState(list, 0, now))).toBe(3);
    expect(unreadCount(list, startState(list, 5, now))).toBe(0);
    expect(unreadCount([], startState([], 0, now))).toBe(0);
  });
  it("BADGE-2: opening one alert drops the count by one; Mark all read clears it; a new alert counts again", () => {
    let s = startState(list, 0, now);
    s = readOne(s, 4);
    expect(unreadCount(list, s)).toBe(2);
    expect(isUnread(list[1]!, s)).toBe(false);
    expect(readOne(s, 4)).toBe(s);
    s = readAll(list, s);
    expect(unreadCount(list, s)).toBe(0);
    expect(unreadCount([alert(6, "2026-12-18 09:30:00"), ...list], s)).toBe(1);
  });
  it("BADGE-3: the bell shows the number, 9+ past nine, nothing at zero; opening the bell reads nothing", () => {
    expect([badgeText(0), badgeText(1), badgeText(9), badgeText(12)]).toEqual(["", "1", "9", "9+"]);
    const screen = file("../web/src/screens/Alerts.tsx");
    expect(screen).not.toMatch(/readAll\(list/);
    expect(screen).toMatch(/label: "Mark all read"/);
  });
  it("BADGE-4: the service worker adds one per alert (not the test) and the template's sw.js is untouched", () => {
    const cfg = file("../web/public/pwa-config.js");
    expect(cfg).toMatch(/importScripts\(new URL\("sw-badge\.js"/);
    expect(cfg).toMatch(/typeof ServiceWorkerGlobalScope !== "undefined"/);
    expect(file("../web/public/sw.js")).not.toMatch(/setAppBadge|sw-badge/);
    // Loading pwa-config.js in a page (no service worker) only sets the settings.
    const page: { PWA_CONFIG?: { cache: string } } = {};
    runInNewContext(cfg, { self: page });
    expect(page.PWA_CONFIG?.cache).toBe("wpcg-app-x1-10");
    const sw = file("../web/public/sw-badge.js");
    expect(sw).toMatch(/msg\.tag === "wpcg-test"\) return/);
    expect(sw).toMatch(/setAppBadge\(n\)/);
    expect(file("../wordpress/mu-plugins/wpcg-app.php")).toMatch(/'sw\.js', 'sw-badge\.js', 'pwa-config\.js'/);
  });
});
