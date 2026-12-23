/* FRACTEDGE app kit: behaviour (issue 383).
 *
 * The few things CSS cannot do on its own: bottom sheets (open, scrim, Escape, drag down to close), swipe actions on
 * rows, segmented controls, filter chips, check rows, the day swiper, busy buttons, the intake bar and toasts with
 * Undo. No framework and no dependencies, so the same file works in a plain page, Astro, a WordPress template or
 * beside React (call FXKit.init(rootElement) after the component mounts).
 *
 * Every user answer leaves as one DOM event, "fx:intent", that bubbles from the element:
 *   detail = { name, id, value, source }   e.g. { name: "item.toggle", id: "chore-12", value: true }
 * The app maps each intent name to a command (its outbox, E11) or to the next agent run's input. The kit never calls a
 * server. catalogue.json lists the intents each component emits.
 */
(function (global) {
  "use strict";

  function emit(el, name, value, extra) {
    var detail = Object.assign({ name: name, id: el.closest("[data-id]") ? el.closest("[data-id]").getAttribute("data-id") : null, value: value === undefined ? null : value, source: el }, extra || {});
    el.dispatchEvent(new CustomEvent("fx:intent", { bubbles: true, detail: detail }));
  }

  /* Busy buttons (E10): a button with data-busy shows a spinner until the app calls FXKit.done(button).
     In the reference pages data-demo makes it finish by itself. */
  function busy(btn) {
    btn.setAttribute("aria-busy", "true");
    if (btn.closest("[data-demo]")) setTimeout(function () { done(btn); }, 900);
  }
  function done(btn) { btn.removeAttribute("aria-busy"); }

  /* Sheets */
  function openSheet(sheet) {
    if (typeof sheet === "string") sheet = document.getElementById(sheet);
    if (!sheet) return;
    sheet.setAttribute("data-state", "open");
    sheet.removeAttribute("aria-hidden");
    var focusable = sheet.querySelector("button, [href], input, [tabindex]");
    if (focusable) setTimeout(function () { focusable.focus({ preventScroll: true }); }, 50);
    emit(sheet, "sheet.open");
  }
  function closeSheet(sheet, reason) {
    if (typeof sheet === "string") sheet = document.getElementById(sheet);
    if (!sheet || sheet.getAttribute("data-state") === "closed") return;
    sheet.setAttribute("data-state", "closed");
    sheet.setAttribute("aria-hidden", "true");
    sheet.style.removeProperty("--fxi-sheet-drag");
    emit(sheet, "sheet.dismiss", reason || "close");
  }
  function dragSheet(handle) {
    var sheet = handle.closest(".fx-sheet");
    handle.addEventListener("pointerdown", function (e) {
      var startY = e.clientY, dy = 0;
      handle.setPointerCapture(e.pointerId);
      sheet.setAttribute("data-state", "dragging");
      function move(ev) { dy = Math.max(0, ev.clientY - startY); sheet.style.setProperty("--fxi-sheet-drag", dy + "px"); }
      function up() {
        handle.removeEventListener("pointermove", move);
        handle.removeEventListener("pointerup", up);
        handle.removeEventListener("pointercancel", up);
        sheet.style.removeProperty("--fxi-sheet-drag");
        if (dy > 90) closeSheet(sheet, "drag"); else sheet.setAttribute("data-state", "open");
      }
      handle.addEventListener("pointermove", move);
      handle.addEventListener("pointerup", up);
      handle.addEventListener("pointercancel", up);
    });
  }

  /* Swipe actions: drag the row; past a third of the actions' width it snaps open, otherwise it closes. */
  function swipe(wrap) {
    var content = wrap.querySelector(".fx-swipe__content");
    if (!content) return;
    var trail = wrap.querySelector(".fx-swipe__trail"), lead = wrap.querySelector(".fx-swipe__lead");
    var trailW = trail ? trail.offsetWidth || 152 : 0, leadW = lead ? lead.offsetWidth || 76 : 0;
    wrap.style.setProperty("--fxi-swipe-trail", trailW + "px");
    wrap.style.setProperty("--fxi-swipe-lead", leadW + "px");
    content.addEventListener("pointerdown", function (e) {
      if (e.button !== 0) return;
      var startX = e.clientX, startY = e.clientY, dx = 0, decided = false, horizontal = false;
      var base = wrap.getAttribute("data-state") === "open-trail" ? -trailW : wrap.getAttribute("data-state") === "open-lead" ? leadW : 0;
      function move(ev) {
        var x = ev.clientX - startX, y = ev.clientY - startY;
        if (!decided && (Math.abs(x) > 8 || Math.abs(y) > 8)) { decided = true; horizontal = Math.abs(x) > Math.abs(y); if (horizontal) { content.setPointerCapture(e.pointerId); wrap.setAttribute("data-state", "dragging"); } }
        if (!horizontal) return;
        dx = Math.min(leadW, Math.max(-trailW, base + x));
        content.style.transform = "translateX(" + dx + "px)";
      }
      function up() {
        content.removeEventListener("pointermove", move);
        content.removeEventListener("pointerup", up);
        content.removeEventListener("pointercancel", up);
        if (!horizontal) return;
        content.style.transform = "";
        var state = dx < -trailW / 3 ? "open-trail" : dx > leadW / 3 ? "open-lead" : "closed";
        wrap.setAttribute("data-state", state);
        wrap.__fxSwiped = true;
        setTimeout(function () { wrap.__fxSwiped = false; }, 0);
      }
      content.addEventListener("pointermove", move);
      content.addEventListener("pointerup", up);
      content.addEventListener("pointercancel", up);
    });
  }

  /* Day swiper: the strip selects a panel; scrolling the track selects the strip day. */
  function daySwiper(root) {
    var days = Array.prototype.slice.call(root.querySelectorAll(".fx-dayswiper__day"));
    var track = root.querySelector(".fx-dayswiper__track");
    var panels = track ? Array.prototype.slice.call(track.children) : [];
    function select(i, fromScroll) {
      days.forEach(function (d, j) { d.setAttribute("aria-selected", String(i === j)); });
      if (!fromScroll && panels[i]) track.scrollTo({ left: panels[i].offsetLeft - track.offsetLeft - parseFloat(getComputedStyle(track).paddingLeft || 0), behavior: "smooth" });
      if (days[i]) emit(days[i], "day.select", days[i].getAttribute("data-date"));
    }
    days.forEach(function (d, i) { d.addEventListener("click", function () { select(i, false); }); });
    if (track && "IntersectionObserver" in global) {
      var io = new IntersectionObserver(function (entries) {
        entries.forEach(function (en) { if (en.isIntersecting && en.intersectionRatio > 0.6) { var i = panels.indexOf(en.target); if (days[i] && days[i].getAttribute("aria-selected") !== "true") select(i, true); } });
      }, { root: track, threshold: [0.6] });
      panels.forEach(function (p) { io.observe(p); });
    }
    root.addEventListener("keydown", function (e) {
      if (e.key !== "ArrowRight" && e.key !== "ArrowLeft") return;
      var i = days.findIndex(function (d) { return d.getAttribute("aria-selected") === "true"; });
      i = Math.max(0, Math.min(days.length - 1, i + (e.key === "ArrowRight" ? 1 : -1)));
      select(i, false); days[i].focus();
    });
  }

  /* Carousel: a .fx-carousel holds a .fx-gallery--carousel and .fx-dots; the dot follows the picture in view. */
  function carousel(root) {
    var track = root.querySelector(".fx-gallery--carousel");
    var dots = root.querySelectorAll(".fx-dots__dot");
    if (!track || !dots.length || !("IntersectionObserver" in global)) return;
    var items = Array.prototype.slice.call(track.querySelectorAll(".fx-gallery__item"));
    var io = new IntersectionObserver(function (entries) {
      entries.forEach(function (en) {
        if (!en.isIntersecting || en.intersectionRatio < 0.6) return;
        var i = items.indexOf(en.target);
        dots.forEach(function (d, j) { d.setAttribute("aria-current", String(i === j)); });
      });
    }, { root: track, threshold: [0.6] });
    items.forEach(function (it) { io.observe(it); });
  }

  /* Toasts with Undo (E5). Returns the toast element. */
  function toast(host, message, opts) {
    opts = opts || {};
    if (typeof host === "string") host = document.querySelector(host);
    if (!host) return null;
    var t = document.createElement("div");
    t.className = "fx-toast" + (opts.tone ? " fx-toast--" + opts.tone : "");
    t.setAttribute("role", "status");
    var msg = document.createElement("span"); msg.className = "fx-toast__msg"; msg.textContent = message; t.appendChild(msg);
    if (opts.undo !== false) {
      var u = document.createElement("button"); u.type = "button"; u.className = "fx-toast__undo"; u.textContent = opts.undoLabel || "Undo";
      u.addEventListener("click", function () { emit(t, "toast.undo", opts.value); t.remove(); });
      t.appendChild(u);
    }
    host.appendChild(t);
    setTimeout(function () { t.remove(); }, opts.ms || 5000);
    return t;
  }

  function onClick(e) {
    var el = e.target;
    var btn;

    if ((btn = el.closest("[data-sheet-open]"))) { e.preventDefault(); openSheet(btn.getAttribute("data-sheet-open")); return; }
    if ((btn = el.closest("[data-sheet-close], .fx-sheet__scrim"))) { closeSheet(btn.closest(".fx-sheet"), btn.classList.contains("fx-sheet__scrim") ? "scrim" : "close"); }

    if ((btn = el.closest(".fx-segmented__item"))) {
      var group = btn.closest(".fx-segmented");
      group.querySelectorAll(".fx-segmented__item").forEach(function (b) { b.setAttribute("aria-pressed", String(b === btn)); });
      emit(btn, "segment.change", btn.getAttribute("data-value") || btn.textContent.trim());
      return;
    }

    if ((btn = el.closest(".fx-chip__remove"))) { var chipR = btn.closest(".fx-chip"); emit(chipR, "chip.remove", chipR.getAttribute("data-value")); chipR.remove(); return; }
    if ((btn = el.closest(".fx-chip"))) {
      var single = btn.closest("[data-single]");
      if (btn.hasAttribute("aria-pressed")) {
        var on = btn.getAttribute("aria-pressed") !== "true";
        if (single) single.querySelectorAll(".fx-chip").forEach(function (c) { c.setAttribute("aria-pressed", "false"); });
        btn.setAttribute("aria-pressed", String(single ? true : on));
      }
      emit(btn, "chip.select", btn.getAttribute("data-value") || btn.textContent.trim());
      return;
    }

    if ((btn = el.closest(".fx-swipe__action"))) {
      var w = btn.closest(".fx-swipe");
      emit(btn, "swipe.action", btn.getAttribute("data-action"));
      w.setAttribute("data-state", "closed");
      return;
    }
    var sw = el.closest(".fx-swipe");
    if (sw && (sw.__fxSwiped || sw.getAttribute("data-state") === "open-trail" || sw.getAttribute("data-state") === "open-lead")) {
      if (!sw.__fxSwiped) sw.setAttribute("data-state", "closed");
      e.preventDefault(); return;
    }

    if ((btn = el.closest(".fx-option"))) {
      var opts = btn.closest(".fx-options") || btn.parentElement;
      opts.querySelectorAll(".fx-option").forEach(function (o) { o.setAttribute("aria-checked", String(o === btn)); });
      emit(btn, "option.select", btn.getAttribute("data-value"));
      return;
    }
    if ((btn = el.closest(".fx-dots__dot"))) {
      var car = btn.closest(".fx-carousel");
      var items = car ? car.querySelectorAll(".fx-gallery__item") : [];
      var i = Array.prototype.indexOf.call(btn.parentElement.children, btn);
      if (items[i]) items[i].scrollIntoView({ behavior: "smooth", block: "nearest", inline: "start" });
      return;
    }
    if ((btn = el.closest(".fx-row--check"))) {
      var checked = btn.getAttribute("aria-checked") !== "true";
      btn.setAttribute("aria-checked", String(checked));
      emit(btn, "item.toggle", checked);
      return;
    }
    if ((btn = el.closest(".fx-nav__item"))) {
      btn.parentElement.querySelectorAll(".fx-nav__item").forEach(function (b) { b.removeAttribute("aria-current"); });
      btn.setAttribute("aria-current", "page");
      emit(btn, "nav.go", btn.getAttribute("data-tab"));
      if (btn.closest("[data-demo]")) e.preventDefault();
      return;
    }
    if ((btn = el.closest(".fx-intake__btn--mic"))) {
      var bar = btn.closest(".fx-intake");
      var listening = bar.getAttribute("data-state") !== "listening";
      bar.setAttribute("data-state", listening ? "listening" : "idle");
      emit(btn, listening ? "intake.voice.start" : "intake.voice.stop");
      return;
    }
    if ((btn = el.closest(".fx-intake__btn--camera"))) { emit(btn, "intake.camera"); return; }

    if ((btn = el.closest("[data-intent]"))) {
      if (btn.hasAttribute("data-busy")) busy(btn);
      emit(btn, btn.getAttribute("data-intent"), btn.getAttribute("data-value"));
      return;
    }
    if ((btn = el.closest(".fx-row--nav, .fx-card--tap, .fx-tile, .fx-hero, .fx-stat, .fx-checklist__name"))) { emit(btn, "item.open"); }
    if ((btn = el.closest(".fx-gallery__item"))) { emit(btn, "media.open", btn.getAttribute("data-index")); }
  }

  function onSubmit(e) {
    var bar = e.target.closest(".fx-intake");
    if (!bar) return;
    e.preventDefault();
    var field = bar.querySelector(".fx-intake__field");
    var text = field ? field.value.trim() : "";
    if (!text) return;
    bar.setAttribute("data-state", "sending");
    emit(bar, "intake.say", text);
    if (bar.closest("[data-demo]")) setTimeout(function () { bar.setAttribute("data-state", "idle"); field.value = ""; }, 700);
  }

  function init(root) {
    root = root || document;
    if (root.__fxKit) return;
    root.__fxKit = true;
    root.addEventListener("click", onClick);
    root.addEventListener("submit", onSubmit);
    root.addEventListener("keydown", function (e) {
      if (e.key === "Escape") { var open = root.querySelector(".fx-sheet[data-state='open']"); if (open) closeSheet(open, "escape"); }
    });
    var scope = root === document ? document : root;
    scope.querySelectorAll(".fx-sheet").forEach(function (s) { if (!s.getAttribute("data-state")) { s.setAttribute("data-state", "closed"); s.setAttribute("aria-hidden", "true"); } });
    scope.querySelectorAll(".fx-sheet__handle").forEach(dragSheet);
    scope.querySelectorAll(".fx-swipe").forEach(swipe);
    scope.querySelectorAll(".fx-dayswiper").forEach(daySwiper);
    scope.querySelectorAll(".fx-carousel").forEach(carousel);
    scope.querySelectorAll("details.fx-more").forEach(function (d) { d.addEventListener("toggle", function () { emit(d, "more.toggle", d.open); }); });
    scope.querySelectorAll(".fx-content").forEach(function (c) {
      var bar = c.parentElement && c.parentElement.querySelector(":scope > .fx-appbar");
      var scroller = c.closest(".fx-app");
      if (!bar || !scroller) return;
      scroller.addEventListener("scroll", function () { bar.setAttribute("data-state", scroller.scrollTop > 4 ? "scrolled" : "top"); }, { passive: true });
    });
  }

  global.FXKit = { init: init, emit: emit, openSheet: openSheet, closeSheet: closeSheet, toast: toast, busy: busy, done: done, version: "0.2.0" };
  if (typeof document !== "undefined" && !document.documentElement.hasAttribute("data-fx-manual")) {
    if (document.readyState === "loading") document.addEventListener("DOMContentLoaded", function () { init(document); });
    else init(document);
  }
})(typeof window !== "undefined" ? window : this);
