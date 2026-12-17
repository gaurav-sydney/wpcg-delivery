// Push alerts, the part every app shares (harvested from HomeBase apps/worker/src/tools/push.ts, F52/FE-269):
// checking a subscription from the browser, keeping it through a store the port supplies, and sending to every
// device while dropping the ones the push service says are gone. What to send, and when, stays in the pack.

import type { Caller } from "../contracts.ts";
import { sendPush, type PushTarget, type Vapid } from "./webpush.ts";

export interface SubscriptionStore {
  put(caller: Caller, target: PushTarget): Promise<void>;
  remove(endpoint: string): Promise<void>;
  /** Every device for a scope, or for one member of it when `memberId` is given. */
  list(caller: Caller): Promise<PushTarget[]>;
}

export interface PushConfig {
  vapid: Vapid | null;
  store: SubscriptionStore;
  /** Local runs only: also take http://127.0.0.1 endpoints. */
  allowLocal?: boolean;
}

const B64U = /^[A-Za-z0-9_-]+$/;

/** A browser's PushSubscription.toJSON(), checked. */
export function parseSubscription(body: unknown, allowLocal = false): PushTarget | null {
  const b = body as { endpoint?: unknown; keys?: { p256dh?: unknown; auth?: unknown } } | null;
  const endpoint = typeof b?.endpoint === "string" ? b.endpoint : "";
  const p256dh = typeof b?.keys?.p256dh === "string" ? b.keys.p256dh : "";
  const auth = typeof b?.keys?.auth === "string" ? b.keys.auth : "";
  let ok = false;
  try {
    const u = new URL(endpoint);
    ok = u.protocol === "https:" || (allowLocal && u.protocol === "http:" && u.hostname === "127.0.0.1");
  } catch {
    ok = false;
  }
  if (!ok || endpoint.length > 1000 || !B64U.test(p256dh) || !B64U.test(auth) || p256dh.length > 120 || auth.length > 40) return null;
  return { endpoint, p256dh, auth };
}

/** The alert payload the template's service worker reads: title, body, the in-app path a tap opens, and a tag. */
export interface Alert {
  title: string;
  body: string;
  url: string;
  tag?: string;
}

/** Sends one alert to every device of the caller's scope (or member). Gone devices are removed. */
export async function notify(config: PushConfig, caller: Caller, alert: Alert, fetcher?: typeof fetch): Promise<{ sent: number; gone: number }> {
  if (!config.vapid) return { sent: 0, gone: 0 };
  const payload = JSON.stringify({ ...alert, url: alert.url.startsWith("/") ? alert.url : "/" });
  let sent = 0;
  let gone = 0;
  for (const target of await config.store.list(caller)) {
    const r = await sendPush(target, payload, config.vapid, fetcher ? { fetcher } : {});
    if (r.gone) {
      gone += 1;
      await config.store.remove(target.endpoint);
    } else if (r.status >= 200 && r.status < 300) sent += 1;
  }
  return { sent, gone };
}
