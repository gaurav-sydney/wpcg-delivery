// The browser side of alerts (harvested from HomeBase apps/web/src/lib/alerts-client.ts, FE-269), without its
// cards: the pack draws the offer and settings; this file only knows the device state and the subscribe steps.
// Permission is asked only inside turnOn, which the pack calls from the person's own tap.

export type DeviceAlerts = "on" | "off" | "denied" | "unsupported" | "needs-install";

const unb64u = (s: string) => {
  const b = atob(s.replace(/-/g, "+").replace(/_/g, "/") + "===".slice((s.length + 3) % 4));
  return Uint8Array.from(b, (c) => c.charCodeAt(0));
};

export function isIOS(): boolean {
  const ua = navigator.userAgent;
  return /iPhone|iPad|iPod/.test(ua) || (/Macintosh/.test(ua) && navigator.maxTouchPoints > 1);
}

export function standalone(): boolean {
  return matchMedia("(display-mode: standalone)").matches || (navigator as Navigator & { standalone?: boolean }).standalone === true;
}

/** iPhones take alerts only from an app added to the Home Screen. */
export async function deviceState(): Promise<DeviceAlerts> {
  if (isIOS() && !standalone()) return "needs-install";
  if (!("serviceWorker" in navigator) || !("PushManager" in window) || !("Notification" in window)) return "unsupported";
  if (Notification.permission === "denied") return "denied";
  const reg = await navigator.serviceWorker.getRegistration();
  const sub = await reg?.pushManager.getSubscription();
  return sub && Notification.permission === "granted" ? "on" : "off";
}

/** Asks permission and subscribes this device. Call only from a tap. */
export async function turnOn(base = ""): Promise<DeviceAlerts> {
  const server = (await (await fetch(`${base}/api/push`)).json()) as { publicKey: string | null };
  if (!server.publicKey) return "unsupported";
  const perm = await Notification.requestPermission();
  if (perm !== "granted") return perm === "denied" ? "denied" : "off";
  const reg = await navigator.serviceWorker.ready;
  const sub = (await reg.pushManager.getSubscription()) ?? (await reg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: unb64u(server.publicKey) }));
  const res = await fetch(`${base}/api/push/subscribe`, { method: "POST", headers: { "content-type": "application/json" }, body: JSON.stringify(sub.toJSON()) });
  if (!res.ok) throw new Error(`HTTP ${res.status}`);
  return "on";
}

export async function turnOff(base = ""): Promise<DeviceAlerts> {
  const reg = await navigator.serviceWorker.getRegistration();
  const sub = await reg?.pushManager.getSubscription();
  if (sub) {
    await fetch(`${base}/api/push/unsubscribe`, { method: "POST", headers: { "content-type": "application/json" }, body: JSON.stringify({ endpoint: sub.endpoint }) }).catch(() => undefined);
    await sub.unsubscribe().catch(() => false);
  }
  return "off";
}

/** Registers the template's service worker. */
export function registerServiceWorker(path = "/sw.js"): void {
  if ("serviceWorker" in navigator) void navigator.serviceWorker.register(path).catch(() => undefined);
}
