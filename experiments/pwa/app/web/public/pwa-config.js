// Settings for the template's service worker (sw.js). Paths are relative to the app's folder (/app/ on the WordPress
// site), so the same file works at a site root too. One page serves every tab, so there are no extra views.
self.PWA_CONFIG = { cache: "wpcg-app-x0-2", shell: ["icon-192.png"], views: [], name: "WPCG", icon: "icon-192.png", home: "./" };
