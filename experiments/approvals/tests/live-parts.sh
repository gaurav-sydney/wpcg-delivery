#!/bin/sh
# AC-L7: one release puts the engine, the app, event photos and the admin tools on live, and one command takes all of it back.
# The same made-up host as live-deploy.sh, which stays as it is: with no parts named, the script does what it does today.
set -eu
HERE="$(cd "$(dirname "$0")" && pwd)"; D="$HERE/../live/deploy.sh"; R="$HERE/../../.."
T="$(mktemp -d)"; trap 'rm -rf "$T"' EXIT
export HOME="$T/home" PATH="$T/bin:$PATH" CALLS="$T/calls"
C="$HOME/domains/wentworthpointcommunitygroup.com.au/public_html/wp-content"; mkdir -p "$T/bin" "$C/mu-plugins/wpcg-app/app" "$C/plugins/other"; : > "$CALLS"
echo keep > "$C/mu-plugins/other.php"; echo keep > "$C/plugins/other/other.php"; echo old > "$C/mu-plugins/wpcg-app/app/index.html"; echo old > "$C/mu-plugins/wpcg-app.php"; echo "live only" > "$C/mu-plugins/wpcg-app/notify.php"
cat > "$T/bin/wp" <<'W'
#!/bin/sh
shift; case "$1" in --skip-plugins) shift 2;; esac; echo "$*" | tr '\n' ' ' | cut -c1-90 >> "$CALLS"
case "$*" in *"option get home"*) echo "https://wentworthpointcommunitygroup.com.au";; "db export"*) head -c 40000 /dev/urandom | base64;; *"key booking"*) echo fingerprint;; esac
W
printf '#!/bin/sh\nfor u in "$@"; do :; done\ncase "$u" in *submit) printf "${SUBMIT:-404}";; *) printf 200;; esac\n' > "$T/bin/curl"; chmod +x "$T/bin/wp" "$T/bin/curl"
files() { ( cd "$C" && find . -type f | sort | xargs sha256sum | sha256sum ); }; WAS="$(files)"; Y="$(git -C "$HERE" rev-parse --short HEAD)"; N=0
ok() { N=$((N+1)); echo "PASS AC-L7 $1"; }; no() { echo "FAIL AC-L7 $1"; exit 1; }
export WPCG_LIVE_YES="$Y" WPCG_LIVE_PARTS="engine app photos tools"
for s in 404 401 403 405; do if SUBMIT=$s sh "$D" --apply > "$T/out" 2>&1; then break; fi; done
[ -f "$C/mu-plugins/wpcg-approvals.php" ] && [ -f "$C/mu-plugins/wpcg-event-photos.php" ] && [ -f "$C/plugins/wpcg-community-ops/wpcg-community-ops.php" ] && ok "the engine, the photos and the admin tools are there" || no "a part is missing"
cmp -s "$C/mu-plugins/wpcg-app/app/index.html" "$R/experiments/pwa/app/wordpress/mu-plugins/wpcg-app/app/index.html" && ok "the app is the one in main" || no "app"
[ "$(cat "$C/mu-plugins/wpcg-app/notify.php")" = "live only" ] && ok "only the app's screens change, not what sends its alerts" || no "notify.php was replaced"
[ "$(cat "$C/mu-plugins/other.php" "$C/plugins/other/other.php")" = "keep
keep" ] && ! grep -Eq "(^| )(theme|post|page) (install|update|activate|create|delete)|plugin (install|update|delete|deactivate) |plugin activate [^w]" "$CALLS" && ok "no other plugin, theme or page is touched" || no "touched something else"
sh "$D" --rollback >/dev/null; [ "$(files)" = "$WAS" ] && ok "one command puts every part back" || no "rollback"
# The new code stops WordPress from starting: wp answers nothing while the new loader is there.
sed -i '2i [ -z "${BROKEN:-}" ] || [ ! -f "$HOME/domains/wentworthpointcommunitygroup.com.au/public_html/wp-content/mu-plugins/wpcg-approvals.php" ] || exit 255' "$T/bin/wp"; touch "$C/../wp-config.php"
BROKEN=1 SUBMIT=403 sh "$D" --apply >/dev/null 2>&1 && no "a broken release was called good" || { [ "$(files)" = "$WAS" ] && ok "a release that breaks WordPress puts every part back by itself" || no "a broken release stayed"; }
SUBMIT=403 sh "$D" --apply >/dev/null 2>&1; BROKEN=1 sh "$D" --rollback >/dev/null 2>&1; [ "$(files)" = "$WAS" ] && ok "the one command works while WordPress doesn't start" || no "rollback on a broken site"
echo "$N passed"
