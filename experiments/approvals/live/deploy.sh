#!/bin/sh
# Offer a class on the LIVE WPCG site, for one account, with an undo (#60, F-112). Runs on the hosting account.
#   sh deploy.sh                       look only: what is on live now and what would be added (default)
#   sh deploy.sh --apply --user <id>   needs WPCG_LIVE_YES=<commit> as well: keep a copy, add the files, make that one
#                                      account the committee, make the keys (prints fingerprints only), smoke
#   sh deploy.sh --rollback            put the files back as they were before the last --apply; data stays
#   sh deploy.sh --remove              take the whole thing off: files, its tables, its settings, its role. Published
#                                      classes stay as ordinary events
# Adds files, tables and settings only. It never writes to a plugin, a theme, an existing page or the staging site.
# Closed on live until a setting opens it: public form, member submissions, reporting views, alerts to other phones.
set -eu
MODE="${1:-look}"; [ $# -gt 0 ] && shift
USER_ID=""; [ "${1:-}" = "--user" ] && USER_ID="${2:-}"
LIVE_HOST="${WPCG_LIVE_HOST:-wentworthpointcommunitygroup.com.au}"
WP="$HOME/domains/$LIVE_HOST/public_html"
HERE="$(cd "$(dirname "$0")" && pwd)"
SRC="$(cd "$HERE/../../.." && pwd)"
MU="$WP/wp-content/mu-plugins"
STATE="$HOME/offers-live"
COMMIT="$(git -C "$SRC" rev-parse --short HEAD)"
VERSION="$(sed -n "s/^ \* Version: //p" "$SRC/experiments/approvals/wordpress/mu-plugins/wpcg-approvals.php")"
w() { wp --path="$WP" "$@"; }

SITE="$(w --skip-plugins --skip-themes option get home)"
[ "$SITE" = "https://$LIVE_HOST" ] || { echo "REFUSING: $SITE is not the live WPCG site"; exit 1; }
[ ! -f "$MU/fx-staging-guard.php" ] || { echo "REFUSING: this site has the staging guard, so it is not live"; exit 1; }

there() { [ -f "$MU/wpcg-approvals.php" ] && sed -n "s/^ \* Version: //p" "$MU/wpcg-approvals.php" || echo none; }
smoke() {
	for p in "200 /" "200 /events/" "200 /app/" "200 /app/offers" "200 /app/api/approvals/session" "404 /app/api/approvals/submit"; do
		want="${p%% *}"; url="${p#* }"
		c="$(curl -s -o /dev/null -m 25 -w '%{http_code}' "https://$LIVE_HOST$url")"; echo "$c $url"; [ "$c" = "$want" ] || return 1
	done
}
off() { rm -rf "$MU/wpcg-approvals.next" "$MU/wpcg-approvals"; rm -f "$MU/wpcg-approvals.php"; }
back() { off; if [ -d "$STATE/last/wpcg-approvals" ]; then cp -R "$STATE/last/wpcg-approvals" "$MU/"; cp "$STATE/last/wpcg-approvals.php" "$MU/"; fi; }

case "$MODE" in
look)
	echo "live site: $SITE"; echo "approvals engine there now: $(there)"; echo "would add: $VERSION ($COMMIT)"
	w eval 'global $wpdb; echo "WordPress ", $GLOBALS["wp_version"], ", PHP ", PHP_VERSION, "\n"; foreach ( array( "The Events Calendar" => "the-events-calendar/the-events-calendar.php", "ProfilePress" => "profilepress-pro/profilepress-pro.php", "wpDataTables" => "wpdatatables/wpdatatables.php" ) as $n => $f ) echo $n, " ", get_plugins()[ $f ]["Version"] ?? "not there", " (not touched)\n"; echo "engine tables: ", count( $wpdb->get_col( "SHOW TABLES LIKE \"{$wpdb->prefix}wpcg\\_appr\\_%\"" ) ), ", committee role: ", get_role( "wpcg_committee" ) ? "yes" : "no", "\n"; echo "phones with app alerts on: ", function_exists( "wpcg_notice_push_table" ) ? (int) $wpdb->get_var( "SELECT COUNT(*) FROM " . wpcg_notice_push_table() . " WHERE fails < 5" ) : 0, "\n";'
	echo "nothing was changed" ;;
--apply)
	[ "${WPCG_LIVE_YES:-}" = "$COMMIT" ] || { echo "REFUSING: going live needs Gaurav's yes to this version. Then run with WPCG_LIVE_YES=$COMMIT"; exit 1; }
	case "$USER_ID" in ''|*[!0-9]*) echo "REFUSING: name the one committee account with --user <id>"; exit 1;; esac
	w user get "$USER_ID" --field=roles | grep -q administrator || { echo "REFUSING: account $USER_ID is not an administrator"; exit 1; }
	NEW="$STATE/new"; umask 077; rm -rf "$NEW"; mkdir -p "$NEW"
	cp -R "$SRC/experiments/approvals/wordpress/mu-plugins/." "$NEW/"
	cp "$SRC"/design/community-ops/wireframes/kit/*.css "$SRC"/design/community-ops/wireframes/kit/kit.js "$NEW/wpcg-approvals/offers/"
	find "$NEW" -name '*.php' -print0 | xargs -0 -n1 php -l >/dev/null
	KEEP="$HOME/backups/wpcg-live-$(date -u +%Y%m%dT%H%M%SZ)-before-offers"; mkdir -p "$KEEP"
	tar czf "$KEEP/mu-plugins.tgz" -C "$WP/wp-content" mu-plugins
	w db export - --skip-plugins --skip-themes | gzip > "$KEEP/db.sql.gz"; gzip -t "$KEEP/db.sql.gz"; [ "$(wc -c < "$KEEP/db.sql.gz")" -gt 10000 ]
	( cd "$KEEP" && sha256sum mu-plugins.tgz db.sql.gz > SHA256SUMS ); echo "kept a copy: $KEEP"
	rm -rf "$STATE/last"; mkdir -p "$STATE/last"
	if [ -f "$MU/wpcg-approvals.php" ]; then cp -R "$MU/wpcg-approvals" "$MU/wpcg-approvals.php" "$STATE/last/"; fi
	chmod -R u=rwX,go=rX "$NEW"
	off; cp -R "$NEW/wpcg-approvals" "$MU/"; cp "$NEW/wpcg-approvals.php" "$MU/"
	if w eval 'wpcg_appr_install(); wpcg_offer_install(); foreach ( array( "form", "members", "views", "announce" ) as $d ) { if ( wpcg_appr_door( $d ) ) { fwrite( STDERR, "open: $d\n" ); exit( 1 ); } } echo "engine ", WPCG_APPR_VERSION, " db ok, closed doors ok\n";' && smoke; then
		w eval "if ( array_diff( wpcg_appr_committee_ids(), array( $USER_ID ) ) ) { exit( 1 ); } get_userdata( $USER_ID )->add_role( WPCG_APPR_ROLE ); echo 'committee: ', count( wpcg_appr_committee_ids() ), ' account', PHP_EOL;" || { echo "another committee account is there, or the role failed: putting it back as it was"; back; exit 1; }
		echo "booking key fingerprint: $(w wpcg-appr key booking)"
		printf '{"version":"%s","commit":"%s","at":"%s","kept":"%s"}\n' "$VERSION" "$COMMIT" "$(date -u +%Y-%m-%dT%H:%M:%SZ)" "$KEEP" > "$STATE/deployed.json"; echo "live: $VERSION ($COMMIT)"
	else
		echo "smoke failed: putting it back as it was"; back; exit 1
	fi ;;
--rollback) back; echo "put back: $(there)"; for p in / /app/; do curl -s -o /dev/null -m 25 -w "%{http_code} $p\n" "https://$LIVE_HOST$p"; done ;;
--remove)
	[ "$(there)" = none ] || w wpcg-appr undo --yes
	off; echo "taken off: files, tables, settings and role. Published classes stay as events." ;;
*) echo "usage: $0 [--apply --user <id> | --rollback | --remove]"; exit 2 ;;
esac
