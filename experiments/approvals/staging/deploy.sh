#!/bin/sh
# Deploy the approvals engine (with offers by email and website, #52, #53, #57) to WPCG STAGING.
# Runs on the hosting account, from a clone of this repo at a branch or tag:
#   git clone --depth 1 -b <branch> https://github.com/gaurav-sydney/wpcg-delivery ~/offers/src
#   sh ~/offers/src/experiments/approvals/staging/deploy.sh             # dry run
#   sh .../deploy.sh --apply      check, keep the running files, copy, smoke; puts the old files back if the smoke fails
#   sh .../deploy.sh --rollback   put back the files kept by the last --apply (tables and options stay)
#   sh .../deploy.sh --set <name> < value    keep a private value that config/staging.json names (F-116)
# Settings: config/staging.json goes up with the code, and comes back with it.
# Guard: refuses unless the site is WPCG staging. Writes only mu-plugins/wpcg-approvals*, fx-staging-guard.php and ~/offers.
set -eu
MODE="${1:---dry-run}"
STAGING_HOST="darkorchid-swallow-433462.hostingersite.com"
WP="$HOME/domains/$STAGING_HOST/public_html"
HERE="$(cd "$(dirname "$0")" && pwd)"
SRC="$(cd "$HERE/../../.." && pwd)"
MU="$WP/wp-content/mu-plugins"
STATE="$HOME/offers"
NEW="$STATE/new"
SITE="$(wp --path="$WP" --skip-plugins --skip-themes option get siteurl)"
case "$SITE" in *"$STAGING_HOST"*) echo "site: WPCG staging, ok";; *) echo "REFUSING: not WPCG staging"; exit 1;; esac
COMMIT="$(git -C "$SRC" rev-parse --short HEAD)"
set_private() { # the value comes on standard input and is kept in the site's database, never printed
	case "${1:-}" in [a-z]*) ;; *) echo "usage: $0 --set <name> < value"; exit 2;; esac
	PRIVATE_NAME="$1" PRIVATE_VALUE="$(cat)" wp --path="$WP" --skip-plugins --skip-themes eval '$n = getenv( "PRIVATE_NAME" ); $v = trim( (string) getenv( "PRIVATE_VALUE" ) ); if ( ! preg_match( "/^[a-z][a-z0-9_]{1,40}$/", $n ) || "" === $v ) { fwrite( STDERR, "a name and a value are needed\n" ); exit( 1 ); } $a = (array) get_option( "wpcg_appr_private", array() ); $a[ $n ] = $v; update_option( "wpcg_appr_private", $a, false ); echo "@", $n, " is kept on this server\n";'
}
missing() { wp --path="$WP" --skip-plugins --skip-themes eval-file "$SRC/experiments/approvals/config/missing.php" "$1"; }
put() { # put <folder holding the three things>
	rm -rf "$MU/wpcg-approvals.next"; cp -R "$1/wpcg-approvals" "$MU/wpcg-approvals.next"
	cp "$1/fx-staging-guard.php" "$MU/fx-staging-guard.php"
	rm -rf "$MU/wpcg-approvals"; mv "$MU/wpcg-approvals.next" "$MU/wpcg-approvals"
	cp "$1/wpcg-approvals.php" "$MU/wpcg-approvals.php"
}
smoke() {
	wp --path="$WP" eval 'wpcg_appr_install(); echo "engine ", WPCG_APPR_VERSION, " db ok\n";' || return 1
	if [ -f "$MU/wpcg-approvals/config.json" ]; then wp --path="$WP" wpcg-appr config | tail -1 || return 1; fi   # false when a setting is wrong or a private value isn't there
	for p in / /app/ /app/api/approvals/session; do
		c="$(curl -s -o /dev/null -m 25 -w '%{http_code}' "https://$STAGING_HOST$p")"; echo "$c $p"; [ "$c" = 200 ] || return 1
	done
}
case "$MODE" in
--dry-run) echo "would deploy $COMMIT to $MU (wpcg-approvals, fx-staging-guard.php). Private values not set yet: $(missing staging). Run with --apply." ;;
--set) set_private "${2:-}" ;;
--apply)
	M="$(missing staging)"; [ -z "$M" ] || { echo "REFUSING: set these first with --set: $M"; exit 1; }
	rm -rf "$NEW"; mkdir -p "$NEW" "$STATE/last"
	cp -R "$SRC/experiments/approvals/wordpress/mu-plugins/." "$NEW/"
	cp "$SRC/experiments/approvals/staging/fx-staging-guard.php" "$NEW/"
	cp "$SRC/experiments/approvals/config/staging.json" "$NEW/wpcg-approvals/config.json"
	if [ -d "$NEW/wpcg-approvals/offers" ]; then   # the app kit has one copy in the repo
		cp "$SRC"/design/community-ops/wireframes/kit/*.css "$SRC"/design/community-ops/wireframes/kit/kit.js "$NEW/wpcg-approvals/offers/"
	fi
	find "$NEW" -name '*.php' -print0 | xargs -0 -n1 php -l >/dev/null
	rm -rf "$STATE/last"; mkdir -p "$STATE/last"
	cp -R "$MU/wpcg-approvals" "$MU/wpcg-approvals.php" "$MU/fx-staging-guard.php" "$STATE/last/"
	put "$NEW"
	if smoke; then
		printf '{"commit":"%s","at":"%s"}\n' "$COMMIT" "$(date -u +%Y-%m-%dT%H:%M:%SZ)" > "$STATE/deployed.json"; echo "deployed $COMMIT"
	else
		echo "smoke failed: putting the old files back"; put "$STATE/last"; exit 1
	fi ;;
--rollback) [ -d "$STATE/last/wpcg-approvals" ] || { echo "nothing kept"; exit 1; }; put "$STATE/last"; smoke; echo "rolled back" ;;
*) echo "usage: $0 [--dry-run|--apply|--rollback|--set <name>]"; exit 2 ;;
esac
