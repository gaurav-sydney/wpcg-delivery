#!/bin/sh
# The live deploy script against a made-up host in a temporary folder: a stand-in wp and curl, real files (AC-L3, AC-L5).
set -eu
HERE="$(cd "$(dirname "$0")" && pwd)"; D="$HERE/../live/deploy.sh"
T="$(mktemp -d)"; trap 'rm -rf "$T"' EXIT
export HOME="$T/home" PATH="$T/bin:$PATH" CALLS="$T/calls" SITE="https://wentworthpointcommunitygroup.com.au" BAD=""
MU="$HOME/domains/wentworthpointcommunitygroup.com.au/public_html/wp-content/mu-plugins"
mkdir -p "$T/bin" "$MU"; echo keep > "$MU/other.php"; : > "$CALLS"
cat > "$T/bin/wp" <<'W'
#!/bin/sh
shift; echo "$*" | tr '\n' ' ' | cut -c1-60 >> "$CALLS"
case "$*" in *"option get home"*) echo "$SITE";; "user get"*) echo administrator;; "db export"*) head -c 40000 /dev/urandom | base64;; *"key booking"*) echo fingerprint;; esac
W
cat > "$T/bin/curl" <<'C'
#!/bin/sh
for u in "$@"; do :; done
case "$u" in *submit) printf 404;; *"/app/offers") [ -n "$BAD" ] && printf 500 || printf 200;; *) printf 200;; esac
C
chmod +x "$T/bin/wp" "$T/bin/curl"
C="$(git -C "$HERE" rev-parse --short HEAD)"; N=0
ok() { N=$((N+1)); echo "PASS $1"; }
no() { echo "FAIL $1"; exit 1; }
files() { ( cd "$MU" && find . -type f | sort | xargs sha256sum | sha256sum ); }
WAS="$(files)"
sh "$D" | grep -q "nothing was changed" && [ "$(files)" = "$WAS" ] && ok "AC-L3 with no word it only looks" || no "look"
SITE=https://staging.example sh "$D" --apply --user 1 >/dev/null 2>&1 && no "another site" || ok "AC-L3 another site is refused"
touch "$MU/fx-staging-guard.php"; sh "$D" >/dev/null 2>&1 && no "staging" || ok "AC-L3 a site with the staging guard is refused"; rm "$MU/fx-staging-guard.php"
sh "$D" --apply --user 1 >/dev/null 2>&1 && no "no yes" || ok "AC-L3 going live needs the yes to this version"
WPCG_LIVE_YES="$C" sh "$D" --apply >/dev/null 2>&1 && no "no account" || ok "AC-L3 one account must be named"
[ "$(files)" = "$WAS" ] && ok "AC-L3 none of those changed a file" || no "files changed"
BAD=1 WPCG_LIVE_YES="$C" sh "$D" --apply --user 1 >/dev/null 2>&1 && no "smoke" || { [ "$(files)" = "$WAS" ] && ok "AC-L3 a failed smoke puts it back by itself" || no "not put back"; }
OUT="$(WPCG_LIVE_YES="$C" sh "$D" --apply --user 1)"; [ -f "$MU/wpcg-approvals/offers/kit.css" ] && [ "$(cat "$MU/other.php")" = keep ] && [ ! -f "$MU/fx-staging-guard.php" ] && ok "AC-L5 it adds its own files and touches no other" || no "apply"
ls "$HOME"/backups/*/db.sql.gz "$HOME"/backups/*/mu-plugins.tgz >/dev/null && ok "AC-L3 a copy of files and database is kept first" || no "copy"
echo "$OUT" | grep -q "fingerprint: fingerprint" && ok "AC-L4 only the key's fingerprint is shown" || no "key"
grep -Eq "(^| )(plugin|theme|post|page) (install|update|activate|create|delete)" "$CALLS" && no "touched a plugin, theme or page" || ok "AC-L5 no plugin, theme or page is changed"
sh "$D" --rollback >/dev/null; [ "$(files)" = "$WAS" ] && ok "AC-L3 one command puts the files back" || no "rollback"
WPCG_LIVE_YES="$C" sh "$D" --apply --user 1 >/dev/null; sh "$D" --remove >/dev/null; [ "$(files)" = "$WAS" ] && grep -q "wpcg-appr undo" "$CALLS" && ok "AC-L3 one command takes it off" || no "remove"
echo "$N passed"
