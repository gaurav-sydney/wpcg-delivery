// Journey PWA template service worker (harvested from HomeBase apps/web/public/sw.js, homebase-v14).
// App shell offline; API answers are not cached here, because the page keeps its own copies (kept.ts).
// The delivery's starter writes pwa-config.js beside this file:
//   self.PWA_CONFIG = { cache: "<id>-<version>", shell: ["icon-192.png", ...], views: ["events", ...], name: "...", icon: "icon-192.png" }
// The app may live at the site root (a Worker) or under a folder such as /app/ (a WordPress site): every path here is
// read relative to this file's folder, so the same file works in both. Paths that start with "/" still work as given.
const BASE = new URL("./", self.location.href).pathname;
const at = (p) => new URL(p, self.location.origin + BASE).pathname;
importScripts(BASE + "pwa-config.js");
const CONFIG = self.PWA_CONFIG;
const CACHE = CONFIG.cache;
const VIEWS = (CONFIG.views || []).map(at);
const HOME = at(CONFIG.home || BASE);
const ICON = at(CONFIG.icon || "icon-192.png");
const SHELL = [BASE, HOME, ...VIEWS, at("manifest.webmanifest"), at("pwa-config.js"), ...(CONFIG.shell || []).map(at)];
const ASSETS = new RegExp(BASE.replace(/[.*+?^${}()|[\]\\]/g, "\\$&") + "_astro/[^\"'\\s)]+", "g");
// The agent's files (agent/) always come from the network: they keep their names between versions, and the agent
// needs the network anyway.
const SKIP = [at("api/"), at("mcp"), at("agent/")];

// The page's own scripts and styles are hashed by the build, so read them from the pages themselves.
async function precache() {
  const cache = await caches.open(CACHE);
  await cache.addAll([...new Set(SHELL)]);
  const html = (await Promise.all([BASE, HOME].map(async (p) => (await cache.match(p))?.text() ?? ""))).join("\n");
  const assets = [...new Set(html.match(ASSETS) ?? [])];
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
  // Only the app's own folder: a partner site's agent files on this origin (/wp-content/...) are not the app's to keep.
  if (e.request.method !== "GET" || url.origin !== location.origin || !url.pathname.startsWith(BASE) || SKIP.some((p) => url.pathname.startsWith(p))) return;
  if (e.request.mode === "navigate") {
    // Each view is kept under its own path; the query is not part of the key.
    const key = VIEWS.includes(url.pathname) ? url.pathname : BASE;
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
      icon: ICON,
      badge: ICON,
      tag: msg.tag || CONFIG.cache,
      data: { url: typeof msg.url === "string" && msg.url.startsWith("/") ? msg.url : HOME },
    }),
  );
});

// A tap opens the screen the alert is about, in the open app if there is one.
self.addEventListener("notificationclick", (e) => {
  e.notification.close();
  const url = new URL(e.notification.data?.url || HOME, location.origin).href;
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
