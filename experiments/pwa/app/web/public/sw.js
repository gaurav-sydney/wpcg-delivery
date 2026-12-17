// Journey PWA template service worker (harvested from HomeBase apps/web/public/sw.js, homebase-v14).
// App shell offline; API answers are not cached here, because the page keeps its own copies (kept.ts).
// The delivery's starter writes /pwa-config.js beside this file:
//   self.PWA_CONFIG = { cache: "<id>-<version>", shell: ["/", ...], views: ["/events", ...], name: "...", icon: "/icon-192.png" }
importScripts("/pwa-config.js");
const CONFIG = self.PWA_CONFIG;
const CACHE = CONFIG.cache;
const VIEWS = CONFIG.views || [];
const SHELL = ["/", ...VIEWS, "/manifest.webmanifest", "/pwa-config.js", ...(CONFIG.shell || [])];
const HOME = CONFIG.home || "/";

// The page's own scripts and styles are hashed by the build, so read them from the pages themselves.
async function precache() {
  const cache = await caches.open(CACHE);
  await cache.addAll([...new Set(SHELL)]);
  const html = (await Promise.all(["/", HOME].map(async (p) => (await cache.match(p))?.text() ?? ""))).join("\n");
  const assets = [...new Set(html.match(/\/_astro\/[^"'\s)]+/g) ?? [])];
  await cache.addAll(assets);
}

self.addEventListener("install", (e) => {
  e.waitUntil(precache().then(() => self.skipWaiting()));
});

self.addEventListener("activate", (e) => {
  e.waitUntil(
    caches.keys().then((keys) => Promise.all(keys.filter((k) => k !== CACHE).map((k) => caches.delete(k)))).then(() => self.clients.claim()),
  );
});

self.addEventListener("fetch", (e) => {
  const url = new URL(e.request.url);
  if (e.request.method !== "GET" || url.origin !== location.origin || url.pathname.startsWith("/api/") || url.pathname.startsWith("/mcp")) return;
  if (e.request.mode === "navigate") {
    // Each view is kept under its own path; the query is not part of the key.
    const key = VIEWS.includes(url.pathname) ? url.pathname : "/";
    e.respondWith(
      fetch(e.request)
        .then((res) => {
          if (res.ok) {
            const copy = res.clone();
            caches.open(CACHE).then((c) => c.put(key, copy));
          }
          return res;
        })
        .catch(() => caches.match(key).then((hit) => hit || caches.match(HOME))),
    );
    return;
  }
  e.respondWith(
    caches.match(e.request).then(
      (hit) =>
        hit ||
        fetch(e.request).then((res) => {
          if (res.ok) {
            const copy = res.clone();
            caches.open(CACHE).then((c) => c.put(e.request, copy));
          }
          return res;
        }),
    ),
  );
});

// Alerts: the server sends a small JSON payload (title, body, url, tag); see src/server/push.ts.
self.addEventListener("push", (e) => {
  let msg = {};
  try {
    msg = e.data ? e.data.json() : {};
  } catch {
    msg = { body: e.data ? e.data.text() : "" };
  }
  e.waitUntil(
    self.registration.showNotification(msg.title || CONFIG.name, {
      body: msg.body || "",
      icon: CONFIG.icon || "/icon-192.png",
      badge: CONFIG.icon || "/icon-192.png",
      tag: msg.tag || CONFIG.cache,
      data: { url: typeof msg.url === "string" && msg.url.startsWith("/") ? msg.url : "/" },
    }),
  );
});

// A tap opens the screen the alert is about, in the open app if there is one.
self.addEventListener("notificationclick", (e) => {
  e.notification.close();
  const url = new URL(e.notification.data?.url || "/", location.origin).href;
  e.waitUntil(
    self.clients.matchAll({ type: "window", includeUncontrolled: true }).then((list) => {
      for (const c of list) {
        if (new URL(c.url).origin === location.origin && "focus" in c) {
          return c.focus().then((w) => (w && "navigate" in w ? w.navigate(url) : undefined));
        }
      }
      return self.clients.openWindow(url);
    }),
  );
});
