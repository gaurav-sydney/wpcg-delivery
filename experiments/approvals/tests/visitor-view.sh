#!/bin/sh
# AC-L6: the before-and-after look at what a visitor sees finds a change, and only a change. A made-up site on this machine.
set -eu
V="$(cd "$(dirname "$0")" && pwd)/../live/visitor-view.py"; T="$(mktemp -d)"; P=$((20000 + $$ % 20000)); S="http://127.0.0.1:$P"
mkdir -p "$T/s/about" "$T/s/feed"; cd "$T/s"
page() { printf '<header><nav><a href="/about/">About</a>%s</nav></header><h1>%s</h1><script>k=%s</script><input type="hidden" name="n" value="%s">' "$1" "$2" "$(date +%N)" "$(date +%N)"; }
page "" Home > index.html; page "" About > about/index.html; echo "<guid>$S/a</guid>" > feed/index.html; echo ok > robots.txt; echo "<loc>$S/</loc><loc>$S/about/</loc>" > sitemap.xml
python3 -m http.server "$P" --bind 127.0.0.1 >/dev/null 2>&1 & trap 'kill $!; rm -rf "$T"' EXIT; sleep 1; export no_proxy='*' NO_PROXY='*'
look() { python3 "$V" look "$S" "$T/$1.json" >/dev/null; }; same() { python3 "$V" compare "$T/a.json" "$T/$1.json" > "$T/said" 2>&1; }
ok() { echo "PASS AC-L6 $1"; }; no() { echo "FAIL AC-L6 $1"; cat "$T/said"; exit 1; }
look a; page "" Home > index.html; look b; same b && ok "new keys and scripts are no change" || no "false alarm"
page '<a href="/offer/">Offer</a>' Home > index.html; look c; same c && no "menu missed" || { grep -q "CHANGED menus /offer/" "$T/said" && ok "a new menu entry is a change" || no "menu not named"; }
page "" Home > index.html; echo "<loc>$S/x/</loc>" >> sitemap.xml; look d; same d && no "sitemap missed" || ok "a new address in the sitemap is a change"
sed -i '$d' sitemap.xml; page "" "About us" > about/index.html; look e; same e && no "words missed" || ok "other words on a page are a change"
python3 "$V" compare "$T/a.json" "$T/e.json" --moves "$T/a.json" "$T/e.json" >/dev/null && ok "what moves by itself is left out" || no "moves"
