// WPCG app (Gaurav, 18 Dec): the number on the app icon. Each real alert adds one; the app sets it back to the
// count of unread alerts in the bell whenever that count changes, so it stays until people read them there. Opening
// the app alone changes nothing. The count is kept in IndexedDB, shared with web/src/badge.ts, because the template's
// service worker clears every cache but its own when it updates. Loaded by pwa-config.js; the template's sw.js is not
// edited. The test alert (tag "wpcg-test") is not in the bell's list, so it doesn't add to the number.
(() => {
  const DB = "wpcg-badge";
  const STORE = "kv";
  const KEY = "count";
  const db = () =>
    new Promise((ok) => {
      try {
        const r = indexedDB.open(DB, 1);
        r.onupgradeneeded = () => r.result.createObjectStore(STORE);
        r.onsuccess = () => ok(r.result);
        r.onerror = () => ok(null);
      } catch {
        ok(null);
      }
    });
  const read = (d) =>
    new Promise((ok) => {
      const q = d.transaction(STORE).objectStore(STORE).get(KEY);
      q.onsuccess = () => ok(Number(q.result) || 0);
      q.onerror = () => ok(0);
    });
  const write = (d, n) =>
    new Promise((ok) => {
      const t = d.transaction(STORE, "readwrite");
      t.objectStore(STORE).put(n, KEY);
      t.oncomplete = () => ok();
      t.onerror = () => ok();
    });
  async function addOne() {
    const d = await db();
    const n = (d ? await read(d) : 0) + 1;
    if (d) await write(d, n);
    if (self.navigator && "setAppBadge" in self.navigator) await self.navigator.setAppBadge(n).catch(() => undefined);
    // An open app refreshes its bell straight away.
    const list = await self.clients.matchAll({ type: "window", includeUncontrolled: true });
    for (const c of list) c.postMessage({ type: "wpcg-alert" });
  }
  self.addEventListener("push", (e) => {
    let msg = {};
    try {
      msg = e.data ? e.data.json() : {};
    } catch {
      msg = {};
    }
    if (msg && msg.tag === "wpcg-test") return;
    e.waitUntil(addOne().catch(() => undefined));
  });
})();
