#!/bin/sh
# Offer a class on the LIVE WPCG site, with an undo (#60, F-112). The same code as staging; config/live.json is what differs
# (F-116): who approves, which doors are open, and the rest. Runs on the hosting account.
#   sh deploy.sh                       look only: what is on live now and what would be added (default)
#   sh deploy.sh --keep                keep a copy of the files and the database, outside the web root. Changes nothing
#   sh deploy.sh --set <name> < value  keep a private value that config/live.json names. Nothing else is touched
#   sh deploy.sh --apply               needs WPCG_LIVE_YES=<commit> as well: keep a copy, add the files and the settings,
#                                      make the keys (prints fingerprints only), smoke
#   sh deploy.sh --rollback            put the files back as they were before the last --apply; data stays
#   sh deploy.sh --remove              take the whole thing off: files, its tables, its settings, its role. Published
#                                      classes stay as ordinary events
# WPCG_LIVE_PARTS says which parts --apply puts on, any of "engine app photos tools" (#60, AC-L7); engine alone without it.
#   app: only the app's screens (wpcg-app/app/). What sends its alerts, and the brand files, stay as live has them.
#   photos: event photos. tools: the admin tools, a plugin of ours. --rollback takes back every part of the last --apply.
# Adds files, tables and settings only. It never writes to another plugin, a theme, an existing page or the staging site.
# Closed on live until config/live.json opens it: public form, reporting views, alerts to other phones.
set -eu
MODE="${1:-look}"; [ $# -gt 0 ] && shift
LIVE_HOST="${WPCG_LIVE_HOST:-wentworthpointcommunitygroup.com.au}"
WP="$HOME/domains/$LIVE_HOST/public_html"
HERE="$(cd "$(dirname "$0")" && pwd)"
SRC="$(cd "$HERE/../../.." && pwd)"
MU="$WP/wp-content/mu-plugins"
PLUG="$WP/wp-content/plugins"
STATE="$HOME/offers-live"
PARTS="${WPCG_LIVE_PARTS:-engine}"
for p in $PARTS; do case "$p" in engine|app|photos|tools) ;; *) echo "REFUSING: no part is called $p"; exit 1;; esac; done
case " $PARTS " in *" engine "*) ;; *) echo "REFUSING: every part needs the engine"; exit 1;; esac
part() { case " $PARTS " in *" $1 "*) return 0;; *) return 1;; esac; }
COMMIT="$(git -C "$SRC" rev-parse --short HEAD)"
VERSION="$(sed -n "s/^ \* Version: //p" "$SRC/experiments/approvals/wordpress/mu-plugins/wpcg-approvals.php")"
w() { wp --path="$WP" "$@"; }

SITE="$(w --skip-plugins --skip-themes option get home || true)"
# When WordPress itself doesn't start any more, taking the last release back must still work: it goes by the folder then.
if [ -z "$SITE" ] && [ "$MODE" = --rollback ] && [ -f "$STATE/last/parts" ] && [ -f "$WP/wp-config.php" ]; then echo "WordPress doesn't start: putting the files back"; SITE="https://$LIVE_HOST"; fi
[ "$SITE" = "https://$LIVE_HOST" ] || { echo "REFUSING: $SITE is not the live WPCG site"; exit 1; }
[ ! -f "$MU/fx-staging-guard.php" ] || { echo "REFUSING: this site has the staging guard, so it is not live"; exit 1; }

set_private() { # the value comes on standard input and is kept in the site's database, never printed
	case "${1:-}" in [a-z]*) ;; *) echo "usage: $0 --set <name> < value"; exit 2;; esac
	PRIVATE_NAME="$1" PRIVATE_VALUE="$(cat)" wp --path="$WP" --skip-plugins --skip-themes eval '$n = getenv( "PRIVATE_NAME" ); $v = trim( (string) getenv( "PRIVATE_VALUE" ) ); if ( ! preg_match( "/^[a-z][a-z0-9_]{1,40}$/", $n ) || "" === $v ) { fwrite( STDERR, "a name and a value are needed\n" ); exit( 1 ); } $a = (array) get_option( "wpcg_appr_private", array() ); $a[ $n ] = $v; update_option( "wpcg_appr_private", $a, false ); echo "@", $n, " is kept on this server\n";'
}
missing() { wp --path="$WP" --skip-plugins --skip-themes eval-file "$SRC/experiments/approvals/config/missing.php" "$1"; }
there() { [ -f "$MU/wpcg-approvals.php" ] && sed -n "s/^ \* Version: //p" "$MU/wpcg-approvals.php" || echo none; }
smoke() {
	for p in "200 /" "200 /events/" "200 /app/" "200 /app/offers" "200 /app/api/approvals/session" $(part app || echo "GET"); do
		[ "$p" != GET ] || p="404 /app/api/approvals/submit"
		want="${p%% *}"; url="${p#* }"
		c="$(curl -s -o /dev/null -m 25 -w '%{http_code}' "https://$LIVE_HOST$url")"; echo "$c $url"; [ "$c" = "$want" ] || return 1
	done
	# Sending is open to whoever approves (members.who), so a stranger who sends is told to sign in, not that it isn't there.
	if part app; then
		c="$(curl -s -o /dev/null -m 25 -w '%{http_code}' -X POST -H 'Content-Type: application/json' -d '{}' "https://$LIVE_HOST/app/api/approvals/submit")"; echo "$c POST /app/api/approvals/submit"
		case "$c" in 401|403) ;; *) return 1;; esac
	fi
}
# Every path a part owns, below wp-content. Whatever stands at them is what --apply keeps and --rollback puts back.
OWN_engine="mu-plugins/wpcg-approvals mu-plugins/wpcg-approvals.php"
OWN_app="mu-plugins/wpcg-app/app"
OWN_photos="mu-plugins/wpcg-event-photos mu-plugins/wpcg-event-photos.php"
OWN_tools="plugins/wpcg-community-ops"
own() { eval "echo \"\$OWN_$1\""; }
hold() { # hold <folder> <part...>: what these parts' paths hold now
	to="$1"; shift; rm -rf "$to.next"; mkdir -p "$to.next"
	for p in "$@"; do for f in $(own "$p"); do
		mkdir -p "$to.next/$(dirname "$f")"
		if [ -e "$WP/wp-content/$f" ]; then cp -Rp "$WP/wp-content/$f" "$to.next/$(dirname "$f")/"; fi
	done; done
	if w plugin is-active wpcg-community-ops >/dev/null 2>&1; then : > "$to.next/tools-were-on"; fi
	echo "$*" > "$to.next/parts"; rm -rf "$to"; mv "$to.next" "$to"
}
swap() { # swap <folder> <path>: that path becomes what the folder holds for it, or goes
	new="$WP/wp-content/$2.wpcg-next"; old="$WP/wp-content/$2.wpcg-old"; rm -rf "$new" "$old"
	if [ -e "$1/$2" ]; then cp -Rp "$1/$2" "$new"; fi
	if [ -e "$WP/wp-content/$2" ]; then mv "$WP/wp-content/$2" "$old"; fi
	if [ -e "$new" ]; then mv "$new" "$WP/wp-content/$2"; fi
	rm -rf "$old"
}
put() { # put <kept folder>: everything it was kept for is as it was then
	[ -f "$1/parts" ] || { echo "nothing was kept to put back"; return 1; }
	read -r were < "$1/parts"
	# What wasn't there goes with its loader first, so no request finds a loader without its folder.
	for p in $were; do for f in $(own "$p"); do case "$f" in *.php) [ -e "$1/$f" ] || rm -f "$WP/wp-content/$f";; esac; done; done
	for p in $were; do [ "$p" = tools ] || for f in $(own "$p"); do swap "$1" "$f"; done; done
	# The files that load by themselves are back, so WordPress starts again and can switch the plugin off. Its files go either way.
	case " $were " in *" tools "*)
		if [ ! -f "$1/tools-were-on" ] && [ -d "$PLUG/wpcg-community-ops" ]; then w --skip-plugins --skip-themes plugin deactivate wpcg-community-ops || echo "the admin tools could not be switched off by name; their files are gone"; fi
		for f in $(own tools); do swap "$1" "$f"; done;;
	esac
}
back() { put "$STATE/last"; }
conf() { w --skip-plugins --skip-themes config get "$1"; }
dump() { # the database by mysqldump, whole or not at all; the password is in a file only this account reads, for as long as it runs
	C="$(mktemp)"; chmod 600 "$C"; printf '[client]\nuser="%s"\npassword="%s"\nhost="%s"\n' "$(conf DB_USER)" "$(conf DB_PASSWORD)" "$(conf DB_HOST)" > "$C"
	mysqldump --defaults-extra-file="$C" --single-transaction --no-tablespaces "$(conf DB_NAME)" > "$1/db.sql" || { rm -f "$C"; echo "the database could not be copied"; return 1; }
	rm -f "$C"; tail -n 3 "$1/db.sql" | grep -q "Dump completed" || { echo "the copy of the database is not whole"; return 1; }
	gzip -c "$1/db.sql" > "$1/db.sql.gz"; rm -f "$1/db.sql"
}
keep() {
	umask 077; KEEP="$HOME/backups/wpcg-live-$(date -u +%Y%m%dT%H%M%SZ)-before-offers"; mkdir -p "$KEEP"
	tar czf "$KEEP/mu-plugins.tgz" -C "$WP/wp-content" mu-plugins; KEPT="mu-plugins.tgz db.sql.gz"
	if [ -d "$PLUG" ] && [ -d "$WP/wp-content/themes" ]; then tar czf "$KEEP/plugins-themes.tgz" -C "$WP/wp-content" plugins themes; gzip -t "$KEEP/plugins-themes.tgz"; KEPT="$KEPT plugins-themes.tgz"; fi
	w db export - --skip-plugins --skip-themes 2>/dev/null | gzip > "$KEEP/db.sql.gz"
	[ "$(wc -c < "$KEEP/db.sql.gz")" -gt 10000 ] || dump "$KEEP"        # this host's wp writes an empty one and says nothing
	gzip -t "$KEEP/db.sql.gz"; [ "$(wc -c < "$KEEP/db.sql.gz")" -gt 10000 ]
	( cd "$KEEP" && sha256sum $KEPT > SHA256SUMS ); echo "kept a copy: $KEEP"
}

case "$MODE" in
look)
	echo "live site: $SITE"; echo "approvals engine there now: $(there)"; echo "would add: $VERSION ($COMMIT), parts: $PARTS"
	echo "event photos there now: $([ -f "$MU/wpcg-event-photos.php" ] && echo yes || echo no), admin tools: $([ -d "$PLUG/wpcg-community-ops" ] && echo yes || echo no)"
	echo "private values not set yet: $(missing live)"
	w eval 'global $wpdb; echo "WordPress ", $GLOBALS["wp_version"], ", PHP ", PHP_VERSION, "\n"; foreach ( array( "The Events Calendar" => "the-events-calendar/the-events-calendar.php", "ProfilePress" => "profilepress-pro/profilepress-pro.php", "wpDataTables" => "wpdatatables/wpdatatables.php" ) as $n => $f ) echo $n, " ", get_plugins()[ $f ]["Version"] ?? "not there", " (not touched)\n"; echo "engine tables: ", count( $wpdb->get_col( "SHOW TABLES LIKE \"{$wpdb->prefix}wpcg\\_appr\\_%\"" ) ), ", committee role: ", get_role( "wpcg_committee" ) ? "yes" : "no", "\n"; echo "phones with app alerts on: ", function_exists( "wpcg_notice_push_table" ) ? (int) $wpdb->get_var( "SELECT COUNT(*) FROM " . wpcg_notice_push_table() . " WHERE fails < 5" ) : 0, "\n";'
	echo "nothing was changed" ;;
--set) set_private "${1:-}" ;;
--keep) keep ;;
--apply)
	[ "${WPCG_LIVE_YES:-}" = "$COMMIT" ] || { echo "REFUSING: going live needs Gaurav's yes to this version. Then run with WPCG_LIVE_YES=$COMMIT"; exit 1; }
	M="$(missing live)"; [ -z "$M" ] || { echo "REFUSING: set these first with --set: $M"; exit 1; }
	NEW="$STATE/new"; umask 077; rm -rf "$NEW"; mkdir -p "$NEW/mu-plugins/wpcg-app" "$NEW/plugins"
	cp -R "$SRC/experiments/approvals/wordpress/mu-plugins/." "$NEW/mu-plugins/"
	cp "$SRC/experiments/approvals/config/live.json" "$NEW/mu-plugins/wpcg-approvals/config.json"
	cp "$SRC"/design/community-ops/wireframes/kit/*.css "$SRC"/design/community-ops/wireframes/kit/kit.js "$NEW/mu-plugins/wpcg-approvals/offers/"
	if part app; then cp -R "$SRC/experiments/pwa/app/wordpress/mu-plugins/wpcg-app/app" "$NEW/mu-plugins/wpcg-app/"
		# A page that is open or cached now still asks for the bundle it was built with, so that stays beside the new one.
		if [ -d "$MU/wpcg-app/app/_astro" ]; then for f in "$MU"/wpcg-app/app/_astro/*; do [ -e "$NEW/mu-plugins/wpcg-app/app/_astro/$(basename "$f")" ] || cp -p "$f" "$NEW/mu-plugins/wpcg-app/app/_astro/"; done; fi
	fi
	if part photos; then cp -R "$SRC/capabilities/content/interest-to-publish/wordpress/mu-plugins/." "$NEW/mu-plugins/"; fi
	if part tools; then cp -R "$SRC/capabilities/community-ops/tenant-admin-mcp/plugin/wpcg-community-ops" "$NEW/plugins/"; fi
	find "$NEW" -name '*.php' -print0 | xargs -0 -n1 php -l >/dev/null
	keep
	[ -f "$STATE/before/parts" ] || hold "$STATE/before" engine app photos tools       # as live was before any of this, for --remove
	hold "$STATE/last" $PARTS
	chmod -R u=rwX,go=rX "$NEW"
	for p in $PARTS; do for f in $(own "$p"); do swap "$NEW" "$f"; done; done
	if { ! part tools || w plugin activate wpcg-community-ops; } && w eval 'wpcg_appr_install(); wpcg_offer_install(); echo "engine ", WPCG_APPR_VERSION, " db ok, open: ", implode( ", ", wpcg_appr_config( "doors.open" ) ), "\n"; if ( ! wpcg_appr_committee_ids() ) { fwrite( STDERR, "nobody can approve\n" ); exit( 1 ); }' && w wpcg-appr config && w wpcg-appr approvers && smoke; then
		echo "booking key fingerprint: $(w wpcg-appr key booking)"
		printf '{"version":"%s","commit":"%s","at":"%s","kept":"%s"}\n' "$VERSION" "$COMMIT" "$(date -u +%Y-%m-%dT%H:%M:%SZ)" "$KEEP" > "$STATE/deployed.json"; echo "live: $VERSION ($COMMIT), parts: $PARTS"
	else
		echo "smoke failed: putting it back as it was"; back; exit 1
	fi ;;
--rollback) back; echo "put back: $(there)"; for p in / /app/; do curl -s -o /dev/null -m 25 -w "%{http_code} $p\n" "https://$LIVE_HOST$p"; done ;;
--remove)
	[ "$(there)" = none ] || w wpcg-appr undo --yes
	put "$STATE/before"; echo "taken off: files, tables, settings and role. Published classes stay as events." ;;
*) echo "usage: $0 [--keep | --set <name> | --apply | --rollback | --remove]"; exit 2 ;;
esac
