// Alerts (Gaurav, 18 Dec 2026): when each notification is due, quiet hours, and that the site's Web Push is what a
// browser can read (the payload decrypts with the browser's key, the VAPID signature checks out). Needs php.
import { execFileSync } from "node:child_process";
import { readFileSync } from "node:fs";
import { fileURLToPath } from "node:url";
import { webcrypto as c } from "node:crypto";
import { describe, expect, it } from "vitest";

const PHP = fileURLToPath(new URL("./alerts.php", import.meta.url));
const s = c.subtle;
const b64u = (b: Uint8Array) => Buffer.from(b).toString("base64url");
const file = (p: string) => readFileSync(fileURLToPath(new URL(p, import.meta.url)), "utf8");

async function run() {
  const ua = (await s.generateKey({ name: "ECDH", namedCurve: "P-256" }, true, ["deriveBits"])) as CryptoKeyPair;
  const uaPub = new Uint8Array(await s.exportKey("raw", ua.publicKey));
  const auth = c.getRandomValues(new Uint8Array(16));
  const input = {
    event: { id: 2281, title: "Twilight Christmas Market", url: "https://example.org/event/market/", start: "2026-12-19 17:00:00", end: "2026-12-19 21:00:00", venue: "Marina Square" },
    deal: { id: 2166, title: "Metro Global Property", url: "https://example.org/partner-offers/metro/", ends: "2026-12-31", discount: "10% off" },
    quiet: ["2026-12-18 20:59:00", "2026-12-18 21:00:00", "2026-12-19 07:59:00", "2026-12-19 08:00:00"],
    sent_on: "2026-12-19 08:15:00",
    endpoints: ["https://fcm.googleapis.com/fcm/send/x", "https://web.push.apple.com/abc", "https://evil.example.com/x", "http://fcm.googleapis.com/x", "https://fcm.googleapis.com:8443/x"],
    p256dh: b64u(uaPub),
    auth: b64u(auth),
  };
  const out = JSON.parse(execFileSync("php", [PHP, JSON.stringify(input)], { encoding: "utf8" }));
  return { out, ua, uaPub, auth };
}

describe("AL: alerts", () => {
  it("AL-1 an event gets a 6 PM day-before reminder and an 8 AM morning-of reminder; keys hold the start", async () => {
    const { out } = await run();
    const [remind, today] = out.events;
    expect(remind).toMatchObject({ kind: "event_reminder", send_at: "2026-12-18 18:00:00", expires_at: "2026-12-19 17:00:00", title: "Tomorrow: Twilight Christmas Market", notice_key: "event_reminder:2281:202612191700" });
    expect(today).toMatchObject({ kind: "event_today", send_at: "2026-12-19 08:00:00", title: "Today: Twilight Christmas Market" });
    expect(remind.message).toBe("Sat 19 Dec, 5 PM at Marina Square");
  });

  it("AL-2 a deal ending 31 Dec is announced at 9 AM on 28 Dec; no end date, no row", async () => {
    const { out } = await run();
    expect(out.deal).toMatchObject({ kind: "deal_ending", send_at: "2026-12-28 09:00:00", expires_at: "2026-12-31 23:59:59", notice_key: "deal_ending:2166:20261231" });
    expect(out.nodeal).toBeNull();
  });

  it("AL-3 nothing sends 9 PM to 8 AM; a reminder held overnight says Today when it goes on the day", async () => {
    const { out } = await run();
    expect(out.quiet).toEqual([false, true, true, false]);
    expect(out.title).toBe("Today: Twilight Christmas Market");
  });

  it("AL-4 the site posts only to known push services over https", async () => {
    const { out } = await run();
    expect(out.hosts).toEqual([true, true, false, false, false]);
  });

  it("AL-5 the payload decrypts with the browser's key (RFC 8291) and the VAPID signature verifies", async () => {
    const { out, ua, uaPub, auth } = await run();
    const body = Buffer.from(out.body, "base64");
    const salt = body.subarray(0, 16);
    const asPub = body.subarray(21, 21 + body[20]!);
    const ct = body.subarray(21 + body[20]!);
    const asKey = await s.importKey("raw", asPub, { name: "ECDH", namedCurve: "P-256" }, false, []);
    const ecdh = new Uint8Array(await s.deriveBits({ name: "ECDH", public: asKey }, ua.privateKey, 256));
    const h = async (k: Uint8Array, d: Uint8Array) => new Uint8Array(await s.sign("HMAC", await s.importKey("raw", k, { name: "HMAC", hash: "SHA-256" }, false, ["sign"]), d));
    const cat = (...p: (Uint8Array | number[] | string)[]) => new Uint8Array(Buffer.concat(p.map((x) => Buffer.from(x as never))));
    const prk = await h(salt, await h(await h(auth, ecdh), cat("WebPush: info\0", uaPub, asPub, [1])));
    const cek = (await h(prk, cat("Content-Encoding: aes128gcm\0", [1]))).slice(0, 16);
    const nonce = (await h(prk, cat("Content-Encoding: nonce\0", [1]))).slice(0, 12);
    const plain = Buffer.from(await s.decrypt({ name: "AES-GCM", iv: nonce }, await s.importKey("raw", cek, "AES-GCM", false, ["decrypt"]), ct));
    expect(plain.subarray(0, -1).toString()).toBe('{"title":"Tomorrow: Market"}');
    const m = (out.vapid as string).match(/^vapid t=([^.]+)\.([^.]+)\.([^,]+), k=(.+)$/)!;
    const key = await s.importKey("raw", Buffer.from(m[4]!, "base64url"), { name: "ECDSA", namedCurve: "P-256" }, false, ["verify"]);
    expect(await s.verify({ name: "ECDSA", hash: "SHA-256" }, key, Buffer.from(m[3]!, "base64url"), Buffer.from(`${m[1]}.${m[2]}`))).toBe(true);
    expect(JSON.parse(Buffer.from(m[2]!, "base64url").toString())).toMatchObject({ aud: "https://fcm.googleapis.com", sub: "https://example.org/app/" });
  });

  it("AL-6 one list feeds the bell and push; no partner contact or offer code fields; keys stay out of the code", () => {
    const notify = file("../wordpress/mu-plugins/wpcg-app/notify.php");
    expect(notify).toMatch(/'title'\s*=>\s*'WPCG app notifications'/);
    expect(notify).not.toMatch(/_wpcg_cpo_(offer_code|primary_contact|internal_notes)/);
    expect(notify).toMatch(/get_option\( 'wpcg_app_vapid' \)/);
    const app = file("../web/src/App.tsx");
    expect(app).toMatch(/className=\{unread \? "bell unread" : "bell"\}/);
  });
});
