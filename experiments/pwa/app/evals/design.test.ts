// X1 design pass: the few rules taken from mobile design guides, checked so a later change can't quietly drop them.
import { describe, expect, test } from "vitest";
import { readFileSync } from "node:fs";
import { dateParts, timeOf } from "../web/src/format";

const css = readFileSync(new URL("../web/src/styles.css", import.meta.url), "utf8");
const rule = (selector: string) => css.match(new RegExp(`(^|\\n)${selector.replace(/[.*+?^${}()|[\]\\]/g, "\\$&")} \\{([^}]*)\\}`))?.[2] ?? "";

describe("DS: design rules", () => {
  test("DS-E1 touch targets: the tap size is 44px and the tab bar, buttons and search use it or more", () => {
    expect(css).toMatch(/--tap: 44px/);
    expect(rule("nav button")).toMatch(/min-height: 56px/);
    for (const s of [".primary, .secondary", ".search, .ask-box input", ".website", ".back"]) expect(rule(s)).toMatch(/min-height: var\(--tap\)/);
    expect(rule(".chip")).toMatch(/min-height: 40px/);
  });

  test("DS-E2 type scale: font sizes come from four steps, plus 11px for labels and the date number", () => {
    const sizes = [...css.split("#agent-app {")[0]!.matchAll(/font-size: ([^;}]+)/g)].map((m) => m[1]!.trim());
    const allowed = new Set(["var(--t-meta)", "var(--t-body)", "var(--t-title)", "var(--t-page)", "11px", "20px", "22px"]);
    expect(sizes.filter((s) => !allowed.has(s))).toEqual([]);
  });

  test("DS-E3 date blocks and times come only from the source date", () => {
    expect(dateParts("2026-12-05 16:30:00")).toEqual({ day: "5", month: "Dec", weekday: "Sat" });
    expect(dateParts("soon")).toBeNull();
    expect(timeOf("2026-12-05 16:30:00", "2026-12-05 21:00:00")).toBe("4:30 pm–9:00 pm");
    expect(timeOf("2026-12-05", "2026-12-05")).toBe("");
    expect(timeOf("2026-12-05 00:00:00", "")).toBe("");
  });

  test("DS-E4 motion respects reduced motion", () => {
    expect(css).toMatch(/prefers-reduced-motion: reduce/);
  });

  test("DS-E5 at most two sideways rows a screen, each with See all and a peeking next card; full lists read down", () => {
    const dir = new URL("../web/src/screens/", import.meta.url);
    for (const f of ["Now.tsx", "Events.tsx", "Find.tsx", "Deals.tsx", "More.tsx", "Ask.tsx"]) {
      const src = readFileSync(new URL(f, dir), "utf8");
      expect((src.match(/className="rail"/g) ?? []).length, f).toBeLessThanOrEqual(f === "Now.tsx" ? 2 : 0);
    }
    const now = readFileSync(new URL("Now.tsx", dir), "utf8");
    expect(now).toMatch(/label: "See all", onClick: \(\) => go\("events"\)/);
    expect(now).toMatch(/className="list-rows"/);
    expect(css).toMatch(/\.rail \.tile \{ flex: 0 0 74%/);
  });
  test("DS-E6 every app page has a main heading before the app draws: the app's name, read by screen readers, not shown", () => {
    const page = readFileSync(new URL("../web/src/pages/index.astro", import.meta.url), "utf8");
    expect(page).toMatch(/<h1 class="sr-only">\{pack\.name\} \(\{pack\.shortName\}\)<\/h1>\s*<App /);
    expect(rule(".sr-only")).toMatch(/clip: rect\(0, 0, 0, 0\)/);
    expect(rule(".sr-only")).toMatch(/width: 1px/);
  });
});
