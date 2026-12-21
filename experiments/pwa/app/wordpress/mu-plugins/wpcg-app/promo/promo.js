/*
 * "Get the WPCG app" on the WPCG website (Gaurav, 18 Dec 2026). Part of the app's must-use plugin, so it goes
 * when the app goes. Two things, both added in the browser so the site's own pages and theme are not changed:
 *  - a "Get the WPCG app" link at the end of the footer's Explore list;
 *  - a small bar, only where the app can be added to a phone or installed, never on someone's first visit
 *    (second visit, or after opening an event), away for three weeks once closed, never inside the app itself.
 * The bar opens /app/?install=1, where the app shows the install button (Android, Chrome, Edge) or the two
 * iPhone steps, because only the app's own page can be installed.
 */
var wpcgAppPromoLogic = (function () {
  var KEY = "wpcg-app-promo";
  var AWAY = 21 * 24 * 60 * 60 * 1000;

  /** Whether to show the bar. s: { visits, dismissed }, env: { now, path, standalone, canInstall }. */
  function shouldShow(s, env) {
    if (env.standalone || !env.canInstall) return false;
    if (s.dismissed && env.now - s.dismissed < AWAY) return false;
    return s.visits >= 2 || /^\/event\//.test(env.path);
  }

  function read(w) {
    try {
      var s = JSON.parse(w.localStorage.getItem(KEY) || "{}");
      return { visits: +s.visits || 0, dismissed: +s.dismissed || 0 };
    } catch (e) {
      return { visits: 0, dismissed: 0 };
    }
  }

  function write(w, s) {
    try {
      w.localStorage.setItem(KEY, JSON.stringify(s));
    } catch (e) {}
  }

  function footerLink(d, url, name) {
    var list = d.querySelector(".wpcg-footer .wpcg-footer-column");
    if (!list || list.querySelector('a[href$="/app/"]')) return;
    var a = d.createElement("a");
    a.href = url;
    a.textContent = "Get the " + (name || "WPCG") + " app";
    list.appendChild(a);
  }

  function bar(w, d, cfg, s) {
    var el = d.createElement("div");
    el.className = "wpcg-app-promo";
    el.setAttribute("role", "region");
    el.setAttribute("aria-label", (cfg.name || "WPCG") + " app");
    el.innerHTML =
      '<img class="wpcg-app-promo-icon" alt="" width="40" height="40">' +
      '<span class="wpcg-app-promo-text"><strong></strong>' +
      "<span></span></span>" +
      '<a class="wpcg-app-promo-go">Get the app</a>' +
      '<button type="button" class="wpcg-app-promo-close" aria-label="Not now">&times;</button>';
    el.querySelector("img").src = cfg.icon;
    // Brand sites (21 Dec 2026): the P&C site passes its own app name and line; WPCG keeps its words.
    el.querySelector("strong").textContent = "Get the " + (cfg.name || "WPCG") + " app";
    el.querySelector(".wpcg-app-promo-text span").textContent = cfg.line || "Reminders for events and deals before they end.";
    el.querySelector("a").href = cfg.install;
    function away() {
      s.dismissed = Date.now();
      write(w, s);
      if (el.parentNode) el.parentNode.removeChild(el);
    }
    el.querySelector("button").addEventListener("click", away);
    el.querySelector("a").addEventListener("click", away);
    // The site's chat opens over the same corner on a phone, so the bar steps aside for it (this page only).
    var chat = d.getElementById("assistant-launcher");
    if (chat) chat.addEventListener("click", function () { if (el.parentNode) el.parentNode.removeChild(el); });
    d.body.appendChild(el);
    w.requestAnimationFrame(function () { el.classList.add("is-in"); });
  }

  function run(w, d) {
    var cfg = w.wpcgAppPromoConfig;
    if (!cfg || !cfg.app) return;
    footerLink(d, cfg.app, cfg.name);
    var nav = w.navigator || {};
    var ua = nav.userAgent || "";
    var ios = /iphone|ipad|ipod/i.test(ua) || (nav.platform === "MacIntel" && nav.maxTouchPoints > 1);
    var env = {
      now: Date.now(),
      path: w.location.pathname.replace(cfg.base || "", "/").replace(/^\/+/, "/"),
      standalone: (w.matchMedia && w.matchMedia("(display-mode: standalone)").matches) || nav.standalone === true,
      canInstall: ios || /android/i.test(ua) || "onbeforeinstallprompt" in w,
    };
    var s = read(w);
    try {
      if (!w.sessionStorage.getItem(KEY)) {
        w.sessionStorage.setItem(KEY, "1");
        s.visits += 1;
        write(w, s);
      }
    } catch (e) {}
    if (shouldShow(s, env)) bar(w, d, cfg, s);
  }

  return { shouldShow: shouldShow, run: run };
})();

if (typeof window !== "undefined" && window.document) {
  if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", function () { wpcgAppPromoLogic.run(window, document); });
  } else {
    wpcgAppPromoLogic.run(window, document);
  }
}
