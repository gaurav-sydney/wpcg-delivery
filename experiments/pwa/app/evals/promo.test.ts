// "Get the WPCG app" bar on the website (Gaurav, 18 Dec 2026): when it shows, and that it stays off the app itself.
import { readFileSync } from "node:fs";
import { fileURLToPath } from "node:url";
import { runInNewContext } from "node:vm";
import { describe, expect, it } from "vitest";

const file = (p: string) => readFileSync(fileURLToPath(new URL(p, import.meta.url)), "utf8");
const ctx: { wpcgAppPromoLogic?: { shouldShow: (s: object, env: object) => boolean } } = {};
runInNewContext(file("../wordpress/mu-plugins/wpcg-app/promo/promo.js"), ctx);
const show = ctx.wpcgAppPromoLogic!.shouldShow;
const now = Date.UTC(2026, 11, 18);
const day = 24 * 60 * 60 * 1000;
const env = (o: object = {}) => ({ now, path: "/", standalone: false, canInstall: true, ...o });

describe("Get the app bar", () => {
  it("PROMO-1: not on a first visit; on a second visit or on an event page", () => {
    expect(show({ visits: 1, dismissed: 0 }, env())).toBe(false);
    expect(show({ visits: 2, dismissed: 0 }, env())).toBe(true);
    expect(show({ visits: 1, dismissed: 0 }, env({ path: "/event/wentworth-point-twilight-christmas-market/" }))).toBe(true);
    expect(show({ visits: 1, dismissed: 0 }, env({ path: "/events/" }))).toBe(false);
  });
  it("PROMO-2: away for three weeks once closed; never inside the installed app or where it can't be added", () => {
    expect(show({ visits: 5, dismissed: now - 20 * day }, env())).toBe(false);
    expect(show({ visits: 5, dismissed: now - 22 * day }, env())).toBe(true);
    expect(show({ visits: 5, dismissed: 0 }, env({ standalone: true }))).toBe(false);
    expect(show({ visits: 5, dismissed: 0 }, env({ canInstall: false }))).toBe(false);
  });
  it("PROMO-3: added only by the browser: no theme files, not on the app's own pages, the admin or feeds", () => {
    const php = file("../wordpress/mu-plugins/wpcg-app/promo.php");
    expect(php).toContain("'' !== wpcg_app_path()");
    expect(php).toContain("is_admin()");
    expect(php).toContain("is_feed()");
    expect(php).not.toMatch(/get_template_directory|update_option|wp_nav_menu/);
    expect(file("../wordpress/mu-plugins/wpcg-app.php")).toContain("require_once WPCG_APP_DIR . 'promo.php';");
  });
});
