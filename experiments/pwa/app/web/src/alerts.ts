// Alerts (Gaurav, 18 Dec): the bell's list and this phone's push switches. The site keeps one notifications list
// (wpDataTables "WPCG app notifications") and sends it as Web Push; this file talks to /app/api/alerts and
// /app/api/push/*. Nothing here is personal: the phone's push address is the only thing the site keeps.
import { at } from "./base";

export interface Alert { id: number; kind: string; group: string; title: string; message: string; url: string; at: string }

/** The switches, in the order the screen shows them. "event_day" (the morning-of reminder) starts off. */
export const GROUPS: { id: string; label: string; line: string }[] = [
  { id: "events", label: "Events", line: "New events, the evening before, and date changes" },
  { id: "event_day", label: "Morning of an event", line: "A second reminder at 8 AM on the day" },
  { id: "deals", label: "Member deals", line: "New deals, and three days before one ends" },
  { id: "businesses", label: "New local businesses", line: "When a business joins Find local" },
  { id: "news", label: "News and newsletters", line: "New community news and each newsletter" },
];
export const DEFAULT_GROUPS = ["events", "deals", "businesses", "news"];

const SEEN = "wpcg-alerts-seen";
const GROUPS_KEY = "wpcg-alert-groups";

export async function loadAlerts(): Promise<Alert[]> {
  const res = await fetch(at("api/alerts"), { headers: { accept: "application/json" } });
  if (!res.ok) throw new Error("The alerts list didn't load. Check your connection and try again.");
  return ((await res.json()) as { alerts?: Alert[] }).alerts ?? [];
}

export const seenId = () => Number(localStorage.getItem(SEEN) || 0);
export const markSeen = (id: number) => localStorage.setItem(SEEN, String(id));

export const savedGroups = (): string[] => {
  try {
    const g = JSON.parse(localStorage.getItem(GROUPS_KEY) || "null");
    return Array.isArray(g) ? g.filter((x) => typeof x === "string") : DEFAULT_GROUPS;
  } catch {
    return DEFAULT_GROUPS;
  }
};

export type PushState = "unsupported" | "needs-home-screen" | "blocked" | "off" | "on";

const isIos = () => /iPhone|iPad|iPod/.test(navigator.userAgent) || (navigator.platform === "MacIntel" && navigator.maxTouchPoints > 1);
const standalone = () => window.matchMedia("(display-mode: standalone)").matches || (navigator as { standalone?: boolean }).standalone === true;

async function registration() {
  return navigator.serviceWorker.ready;
}

export async function pushState(): Promise<PushState> {
  if (!("serviceWorker" in navigator) || !("PushManager" in window) || !("Notification" in window)) {
    return isIos() && !standalone() ? "needs-home-screen" : "unsupported";
  }
  if (Notification.permission === "denied") return "blocked";
  const sub = await (await registration()).pushManager.getSubscription();
  return sub ? "on" : "off";
}

function keyBytes(b64u: string) {
  const t = b64u.replace(/-/g, "+").replace(/_/g, "/");
  const bin = atob(t + "=".repeat((4 - (t.length % 4)) % 4));
  return Uint8Array.from(bin, (c) => c.charCodeAt(0));
}

async function post(path: string, body: unknown) {
  const res = await fetch(at(path), { method: "POST", headers: { "content-type": "application/json" }, body: JSON.stringify(body) });
  const data = (await res.json().catch(() => ({}))) as { error?: string };
  if (!res.ok) throw new Error(data.error || "The site didn't answer. Try again in a moment.");
  return data;
}

/** Asks for permission, subscribes this phone and tells the site which switches are on. */
export async function turnOn(groups: string[]): Promise<void> {
  const permission = await Notification.requestPermission();
  if (permission !== "granted") throw new Error("Alerts are blocked for this app. You can allow them in your phone's settings.");
  const key = ((await (await fetch(at("api/push/key"))).json()) as { key?: string }).key;
  if (!key) throw new Error("The site has no alert key yet. Try again in a moment.");
  const reg = await registration();
  const sub = (await reg.pushManager.getSubscription()) ?? (await reg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: keyBytes(key) }));
  await post("api/push/subscribe", { subscription: sub.toJSON(), groups });
  localStorage.setItem(GROUPS_KEY, JSON.stringify(groups));
}

export async function setGroups(groups: string[]): Promise<void> {
  localStorage.setItem(GROUPS_KEY, JSON.stringify(groups));
  const sub = await (await registration()).pushManager.getSubscription();
  if (sub) await post("api/push/subscribe", { subscription: sub.toJSON(), groups });
}

export async function turnOff(): Promise<void> {
  const sub = await (await registration()).pushManager.getSubscription();
  if (!sub) return;
  await post("api/push/unsubscribe", { endpoint: sub.endpoint }).catch(() => undefined);
  await sub.unsubscribe();
}

export async function sendTest(): Promise<void> {
  const sub = await (await registration()).pushManager.getSubscription();
  if (!sub) throw new Error("Alerts are not on for this phone.");
  await post("api/push/test", { endpoint: sub.endpoint });
}

export const needsHomeScreenHint = () => isIos() && !standalone();
