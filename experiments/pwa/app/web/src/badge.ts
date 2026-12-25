// The number on the app icon (Gaurav, 18 Dec: "notifications to remain on app tile for until people clear it").
// The service worker adds one for each alert (public/sw-badge.js); the app sets it to the bell's unread count
// whenever that changes. Both keep the count in the same IndexedDB store. Where the phone has no icon badges
// (Android Chrome shows a dot from the notification itself), this does nothing.

const DB = "wpcg-badge";
const STORE = "kv";

function keep(n: number) {
  try {
    const r = indexedDB.open(DB, 1);
    r.onupgradeneeded = () => r.result.createObjectStore(STORE);
    r.onsuccess = () => {
      try {
        r.result.transaction(STORE, "readwrite").objectStore(STORE).put(n, "count");
      } catch {
        /* nothing to keep */
      }
    };
  } catch {
    /* no IndexedDB here */
  }
}

type Badging = { setAppBadge?: (n?: number) => Promise<void>; clearAppBadge?: () => Promise<void> };

export function showBadge(n: number) {
  const nav = navigator as Navigator & Badging;
  keep(n);
  if (n > 0) nav.setAppBadge?.(n).catch(() => undefined);
  else nav.clearAppBadge?.().catch(() => undefined);
}

/** The bell's number: "9+" past nine, nothing at zero. */
export const badgeText = (n: number) => (n <= 0 ? "" : n > 9 ? "9+" : String(n));
