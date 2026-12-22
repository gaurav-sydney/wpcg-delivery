// Adding the app to a phone or computer (Gaurav, 18 Dec: "Get the WPCG app" on the website). Chrome, Edge and
// Android browsers offer the install box only from the app's own page and only after a tap, so the app keeps the
// browser's offer here and shows an Install button; an iPhone has no such box, so it shows Share, then Add to Home Screen.

interface InstallEvent extends Event {
  prompt: () => Promise<void>;
  userChoice: Promise<{ outcome: "accepted" | "dismissed" }>;
}

let offer: InstallEvent | null = null;
const listeners = new Set<() => void>();
const changed = () => listeners.forEach((f) => f());

if (typeof window !== "undefined") {
  window.addEventListener("beforeinstallprompt", (e) => {
    e.preventDefault();
    offer = e as InstallEvent;
    changed();
  });
  window.addEventListener("appinstalled", () => {
    offer = null;
    changed();
  });
}

export const onInstallChange = (f: () => void) => {
  listeners.add(f);
  return () => listeners.delete(f);
};
export const canPrompt = () => offer !== null;
export const isIos = () =>
  typeof navigator !== "undefined" &&
  (/iphone|ipad|ipod/i.test(navigator.userAgent) || (navigator.platform === "MacIntel" && navigator.maxTouchPoints > 1));
export const installed = () =>
  typeof window !== "undefined" &&
  (window.matchMedia("(display-mode: standalone)").matches || (navigator as { standalone?: boolean }).standalone === true);

/** Opens the browser's own install box. True if they said yes. */
export async function promptInstall(): Promise<boolean> {
  const e = offer;
  if (!e) return false;
  offer = null;
  changed();
  await e.prompt();
  return (await e.userChoice).outcome === "accepted";
}

/** The site's "Get the app" bar opens /app/?install=1. Read once, then dropped from the address, so a phone that adds
 *  the app to its Home Screen keeps /app/ as the address it opens. */
export function takeInstallAsk(): boolean {
  if (typeof location === "undefined") return false;
  const q = new URLSearchParams(location.search);
  if (!q.has("install")) return false;
  q.delete("install");
  const rest = q.toString();
  history.replaceState(history.state, "", location.pathname + (rest ? "?" + rest : "") + location.hash);
  return true;
}
