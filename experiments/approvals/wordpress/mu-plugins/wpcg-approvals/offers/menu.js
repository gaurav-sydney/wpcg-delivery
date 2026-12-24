(function () {
  // The committee's tiles in the app's More tab (AC-V7), and "Offer a class" straight to its form (AC-V1).
  var base = "__BASE__", tiles = null;
  function draw() {
    var more = document.querySelector(".join-page");
    if (!more || !tiles || !tiles.length || more.querySelector("[data-committee]")) return;
    var box = document.createElement("section"), grid = document.createElement("div"), h = document.createElement("h2");
    box.setAttribute("data-committee", ""); h.textContent = "For the committee"; grid.className = "grid2"; grid.style.marginBottom = "20px";
    tiles.forEach(function (t) {
      var a = document.createElement("a"), b = document.createElement("strong"), l = document.createElement("span");
      a.className = "action-tile action-more"; a.href = base + t.path; b.textContent = t.title; l.className = "action-line"; l.textContent = t.line;
      a.appendChild(b); a.appendChild(l); grid.appendChild(a);
    });
    box.appendChild(h); box.appendChild(grid); more.insertBefore(box, more.firstChild);
  }
  function ask() { fetch(base + "api/approvals/menu", { credentials: "same-origin", cache: "no-store" }).then(function (r) { return r.json(); }).then(function (j) { tiles = j.tiles || []; draw(); }).catch(function () {}); }
  new MutationObserver(function () { if (!document.querySelector(".join-page")) return; if (tiles === null) { tiles = []; ask(); } else draw(); }).observe(document.documentElement, { childList: true, subtree: true });
  document.addEventListener("click", function (e) {
    var a = e.target.closest && e.target.closest('a[href*="/offer-a-class"]');
    if (a && !e.metaKey && !e.ctrlKey) { e.preventDefault(); e.stopPropagation(); location.href = a.href; }
  }, true);
})();
