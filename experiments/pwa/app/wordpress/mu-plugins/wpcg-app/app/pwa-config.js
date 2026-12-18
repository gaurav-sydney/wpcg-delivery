// Settings for the template's service worker (sw.js). Paths are relative to the app's folder (/app/ on the WordPress
// site), so the same file works at a site root too. One page serves every tab, so there are no extra views.
self.PWA_CONFIG = { cache: "wpcg-app-x1-10", shell: ["icon-192.png"], views: [], name: "WPCG", icon: "icon-192.png", home: "./" };
// WPCG's own addition (18 Dec): the unread number on the app icon (sw-badge.js). Only inside the service worker.
if (typeof importScripts === "function" && typeof ServiceWorkerGlobalScope !== "undefined") importScripts(new URL("sw-badge.js", self.location.href).pathname);
