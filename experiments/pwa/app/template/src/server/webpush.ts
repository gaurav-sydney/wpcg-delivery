// Harvested verbatim from HomeBase apps/worker/src/push/webpush.ts (Personal main 9e494f3, 17 Dec 2026).
//
// Web Push from the Worker (F52, FE-269): VAPID (RFC 8292) and an aes128gcm payload (RFC 8291),
// WebCrypto only. The keys come from Worker secrets; nothing here is stored.

/** A key pair from crypto.subtle, typed the same in Workers and Node. */
type KeyPair = { publicKey: Parameters<typeof crypto.subtle.exportKey>[1]; privateKey: Parameters<typeof crypto.subtle.exportKey>[1] };

/** Byte arrays over a plain ArrayBuffer, as WebCrypto and fetch want them (TypeScript 5.7+ types). */
type Bytes = Uint8Array<ArrayBuffer>;

export interface PushTarget {
  endpoint: string;
  p256dh: string; // base64url, 65-byte uncompressed P-256 point from the browser
  auth: string; // base64url, 16 bytes
}
export interface Vapid {
  publicKey: string; // base64url, 65 bytes
  privateKey: string; // base64url, 32 bytes (d)
  subject: string; // mailto: or https:
}

const enc = new TextEncoder();

export function b64u(bytes: ArrayBuffer | Uint8Array): string {
  const b = bytes instanceof Uint8Array ? bytes : new Uint8Array(bytes);
  let s = "";
  for (const x of b) s += String.fromCharCode(x);
  return btoa(s).replace(/\+/g, "-").replace(/\//g, "_").replace(/=+$/, "");
}
export function unb64u(s: string): Bytes {
  const t = s.replace(/-/g, "+").replace(/_/g, "/");
  const bin = atob(t + "=".repeat((4 - (t.length % 4)) % 4));
  const out = new Uint8Array(bin.length);
  for (let i = 0; i < bin.length; i++) out[i] = bin.charCodeAt(i);
  return out;
}
const concat = (...parts: Bytes[]) => {
  const out = new Uint8Array(parts.reduce((n, p) => n + p.length, 0));
  let o = 0;
  for (const p of parts) {
    out.set(p, o);
    o += p.length;
  }
  return out;
};
async function hmac(key: Bytes, data: Bytes): Promise<Bytes> {
  const k = await crypto.subtle.importKey("raw", key, { name: "HMAC", hash: "SHA-256" }, false, ["sign"]);
  return new Uint8Array(await crypto.subtle.sign("HMAC", k, data));
}

/** RFC 8291 key derivation shared by encrypt and the eval's decrypt. */
export async function deriveKeys(ecdhSecret: Bytes, auth: Bytes, uaPublic: Bytes, asPublic: Bytes, salt: Bytes) {
  const prkKey = await hmac(auth, ecdhSecret);
  const ikm = await hmac(prkKey, concat(enc.encode("WebPush: info\0"), uaPublic, asPublic, new Uint8Array([1])));
  const prk = await hmac(salt, ikm);
  const cek = (await hmac(prk, concat(enc.encode("Content-Encoding: aes128gcm\0"), new Uint8Array([1])))).slice(0, 16);
  const nonce = (await hmac(prk, concat(enc.encode("Content-Encoding: nonce\0"), new Uint8Array([1])))).slice(0, 12);
  return { cek, nonce };
}

/** Encrypts a payload for one subscription: salt | rs | idlen | as_public | ciphertext. */
export async function encryptPayload(target: Pick<PushTarget, "p256dh" | "auth">, payload: string): Promise<Bytes> {
  const uaPublic = unb64u(target.p256dh);
  const auth = unb64u(target.auth);
  const ua = await crypto.subtle.importKey("raw", uaPublic, { name: "ECDH", namedCurve: "P-256" }, false, []);
  const as = (await crypto.subtle.generateKey({ name: "ECDH", namedCurve: "P-256" }, true, ["deriveBits"])) as KeyPair;
  const asPublic = new Uint8Array((await crypto.subtle.exportKey("raw", as.publicKey)) as ArrayBuffer);
  const ecdh = new Uint8Array(await crypto.subtle.deriveBits({ name: "ECDH", public: ua } as never, as.privateKey, 256));
  const salt = crypto.getRandomValues(new Uint8Array(16));
  const { cek, nonce } = await deriveKeys(ecdh, auth, uaPublic, asPublic, salt);
  const key = await crypto.subtle.importKey("raw", cek, "AES-GCM", false, ["encrypt"]);
  const body = new Uint8Array(await crypto.subtle.encrypt({ name: "AES-GCM", iv: nonce }, key, concat(enc.encode(payload), new Uint8Array([2]))));
  const rs = new Uint8Array([0, 0, 16, 0]); // 4096
  return concat(salt, rs, new Uint8Array([asPublic.length]), asPublic, body);
}

/** The VAPID Authorization header for one push service origin. */
export async function vapidAuth(endpoint: string, vapid: Vapid, nowSec = Math.floor(Date.now() / 1000)): Promise<string> {
  const pub = unb64u(vapid.publicKey);
  const jwk = { kty: "EC", crv: "P-256", d: vapid.privateKey, x: b64u(pub.slice(1, 33)), y: b64u(pub.slice(33, 65)), ext: true };
  const key = await crypto.subtle.importKey("jwk", jwk, { name: "ECDSA", namedCurve: "P-256" }, false, ["sign"]);
  const head = b64u(enc.encode(JSON.stringify({ typ: "JWT", alg: "ES256" })));
  const claims = b64u(enc.encode(JSON.stringify({ aud: new URL(endpoint).origin, exp: nowSec + 12 * 3600, sub: vapid.subject })));
  const sig = await crypto.subtle.sign({ name: "ECDSA", hash: "SHA-256" }, key, enc.encode(`${head}.${claims}`));
  return `vapid t=${head}.${claims}.${b64u(sig)}, k=${vapid.publicKey}`;
}

/** Sends one push. 404 or 410 means the subscription is gone and should be removed. */
export async function sendPush(target: PushTarget, payload: string, vapid: Vapid, opts: { ttl?: number; urgency?: "normal" | "high"; fetcher?: typeof fetch } = {}): Promise<{ status: number; gone: boolean }> {
  const body = await encryptPayload(target, payload);
  const res = await (opts.fetcher ?? fetch)(target.endpoint, {
    method: "POST",
    headers: {
      Authorization: await vapidAuth(target.endpoint, vapid),
      "Content-Encoding": "aes128gcm",
      "Content-Type": "application/octet-stream",
      TTL: String(opts.ttl ?? 6 * 3600),
      Urgency: opts.urgency ?? "normal",
    },
    body,
  });
  return { status: res.status, gone: res.status === 404 || res.status === 410 };
}
