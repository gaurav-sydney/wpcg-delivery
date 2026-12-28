// The app's send and vote screens (F-107, issue 41): in main's app, and seen only by who may use them.
import { existsSync, readFileSync } from "node:fs";
import { describe, expect, it } from "vitest";

const src = (p: string) => new URL(`../web/src/${p}`, import.meta.url), text = (p: string) => (existsSync(src(p)) ? readFileSync(src(p), "utf8") : "");
const lib = async () => (await import(src("approvals.ts").href)) as { tiles: (s: unknown) => string[]; stateWord: (i: unknown) => string };
const session = (more: object) => ({ signedIn: true, committee: false, types: [], ...more });

describe("AC-I2: the two screens are part of the app", () => {
  it("both have their own address, and the page the site serves was built with them", () => {
    const app = text("App.tsx"); expect(app).toMatch(/at\("submit"\)/); expect(app).toMatch(/at\("approvals"\)/); expect(text("screens/Submit.tsx")).not.toBe(""); expect(text("screens/Approvals.tsx")).not.toBe("");
    const built = new URL("../wordpress/mu-plugins/wpcg-app/app/", import.meta.url), js = /_astro\/App\.[\w-]+\.js/.exec(readFileSync(new URL("index.html", built), "utf8"))![0];
    expect(readFileSync(new URL(js, built), "utf8")).toContain("Committee votes");
  });
  it("the assistant trial that shares their branch did not come along", () => expect(existsSync(src("agent/AgentTrial.tsx"))).toBe(false));
  it("a kept draft and an undone one are said as they are", async () => {
    const { stateWord } = await lib(); expect(stateWord({ status: "approved", held: true })).toBe("Kept as a draft"); expect(stateWord({ status: "taken_down" })).toBe("Off the site"); expect(stateWord({ status: "approved" })).toBe("Approved");
  });
});

describe("AC-I3: only who may use them sees them", () => {
  it("a visitor and a signed-in person who can do neither see the app as before", async () => { const { tiles } = await lib(); expect(tiles(session({ signedIn: false }))).toEqual([]); expect(tiles(session({}))).toEqual([]); expect(tiles(null)).toEqual([]); });
  it("who may send sees Send something; who may vote sees Committee votes", async () => { const { tiles } = await lib(); expect(tiles(session({ types: [{ id: "class" }] }))).toEqual(["submit"]); expect(tiles(session({ committee: true }))).toEqual(["approvals"]); expect(tiles(session({ committee: true, types: [{ id: "class" }] }))).toEqual(["submit", "approvals"]); });
});
