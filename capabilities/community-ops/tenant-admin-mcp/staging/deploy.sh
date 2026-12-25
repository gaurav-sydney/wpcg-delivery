#!/bin/sh
# Deploy community operations to WPCG STAGING, from a clone of wpcg-delivery at a tag or commit (#15).
# Runs on the hosting account itself (the delivery session starts it through the Hostinger connector):
#
#   git clone --depth 1 -b <tag-or-branch> https://github.com/gaurav-sydney/wpcg-delivery ~/community-ops/src
#   sh ~/community-ops/src/capabilities/community-ops/tenant-admin-mcp/staging/deploy.sh            # dry run
#   sh .../deploy.sh --apply      backup DB, keep the running plugin for rollback, install, patch, provision
#   sh .../deploy.sh --rollback   put back the plugin and notify.php kept by the last --apply
#   sh .../deploy.sh --remove     back to before community ops: plugin off and out, notify.php filter taken out
#                                 (test accounts, keys and [TEST] drafts stay; remove them with remove-test-data.php)
#
# Guard: refuses unless the site is WPCG staging. Live WPCG is never touched. Writes only: the plugin folder,
# one line in wpcg-app notify.php (kept for rollback), the test accounts and [TEST] records of provision.php,
# ~/community-ops (keys, rollback, reports, deployed.json) and ~/backups.
set -eu
MODE="${1:---dry-run}"
STAGING_HOST="darkorchid-swallow-433462.hostingersite.com"
WP="$HOME/domains/$STAGING_HOST/public_html"
HERE="$(cd "$(dirname "$0")" && pwd)"
SRC="$(cd "$HERE/../../../.." && pwd)"
PLUGIN_SRC="$SRC/capabilities/community-ops/tenant-admin-mcp/plugin/wpcg-community-ops"
DEST="$WP/wp-content/plugins/wpcg-community-ops"
NOTIFY="$WP/wp-content/mu-plugins/wpcg-app/notify.php"
STATE="$HOME/community-ops"
wpc() { wp --path="$WP" "$@"; }

SITE="$(wpc option get siteurl)"
case "$SITE" in *"$STAGING_HOST"*) echo "site $SITE (WPCG staging, ok)";; *) echo "REFUSING: $SITE is not WPCG staging"; exit 1;; esac
COMMIT="$(git -C "$SRC" rev-parse --short HEAD)"; VERSION="$(grep -m1 'Version:' "$PLUGIN_SRC/wpcg-community-ops.php" | awk '{print $NF}')"
RUNNING="$(wpc plugin get wpcg-community-ops --field=version 2>/dev/null || echo none)"
echo "deploying $VERSION ($COMMIT); running now: $RUNNING"
mkdir -p "$STATE/rollback" "$STATE/reports" "$HOME/backups"; chmod 700 "$STATE"

case "$MODE" in
--dry-run)
	echo "would: back up the DB, keep $DEST and notify.php in $STATE/rollback, copy the plugin, activate it,"
	echo "       add the wpcg_notice_for_app filter to notify.php, run provision.php. Run with --apply."
	;;
--apply)
	TS="$(date -u +%Y%m%dT%H%M%SZ)"
	C="$(mktemp "$STATE/.dump-XXXX.cnf")"
	printf "[client]\nuser=%s\npassword=%s\nhost=%s\n" "$(wpc config get DB_USER)" "$(wpc config get DB_PASSWORD)" "$(wpc config get DB_HOST)" > "$C"
	mysqldump --defaults-extra-file="$C" --single-transaction --no-tablespaces "$(wpc config get DB_NAME)" | gzip > "$HOME/backups/wpcg-staging-$TS-before-community-ops-$VERSION.sql.gz"
	rm -f "$C"; echo "backup $HOME/backups/wpcg-staging-$TS-before-community-ops-$VERSION.sql.gz"
	if [ ! -d "$STATE/rollback/original" ]; then   # the state before community ops, kept once
		mkdir -p "$STATE/rollback/original"; [ -f "$NOTIFY" ] && cp -a "$NOTIFY" "$STATE/rollback/original/notify.php"
		[ -f "$STATE/rollback/original/notify.php" ] && php "$HERE/patch-notify.php" "$STATE/rollback/original/notify.php" --revert
	fi
	rm -rf "$STATE/rollback/last"; mkdir -p "$STATE/rollback/last"
	[ -d "$DEST" ] && cp -a "$DEST" "$STATE/rollback/last/plugin"
	[ -f "$NOTIFY" ] && cp -a "$NOTIFY" "$STATE/rollback/last/notify.php"
	echo "$RUNNING" > "$STATE/rollback/last/version"
	rm -rf "$DEST.new"; cp -a "$PLUGIN_SRC" "$DEST.new"; rm -rf "$DEST"; mv "$DEST.new" "$DEST"
	wpc plugin activate wpcg-community-ops
	# R-N2: one filter around the brand check, so P&C phones get only the P&C's alert kinds. Idempotent.
	if [ -f "$NOTIFY" ] && ! grep -q "apply_filters( 'wpcg_notice_for_app'" "$NOTIFY"; then
		php "$HERE/patch-notify.php" "$NOTIFY"
	fi
	php -l "$NOTIFY" >/dev/null
	wpc eval-file "$HERE/provision.php" "$STATE"
	wpc cache flush >/dev/null 2>&1 || echo "object cache not flushed (the host's drop-in refuses); entries expire on their own"
	wpc litespeed-purge all >/dev/null 2>&1 || true
	printf '{"version":"%s","commit":"%s","at":"%s","previous":"%s"}\n' "$VERSION" "$COMMIT" "$TS" "$RUNNING" > "$STATE/deployed.json"
	echo "deployed $VERSION ($COMMIT). Rollback: sh $0 --rollback"
	;;
--rollback)
	[ -d "$STATE/rollback/last" ] || { echo "nothing kept to roll back to"; exit 1; }
	if [ -d "$STATE/rollback/last/plugin" ]; then rm -rf "$DEST"; cp -a "$STATE/rollback/last/plugin" "$DEST"; else wpc plugin deactivate wpcg-community-ops || true; rm -rf "$DEST"; fi
	[ -f "$STATE/rollback/last/notify.php" ] && cp -a "$STATE/rollback/last/notify.php" "$NOTIFY"
	wpc cache flush >/dev/null 2>&1 || true
	echo "rolled back to $(cat "$STATE/rollback/last/version")"
	;;
--remove)
	wpc plugin deactivate wpcg-community-ops >/dev/null 2>&1 || true; rm -rf "$DEST"
	[ -f "$NOTIFY" ] && php "$HERE/patch-notify.php" "$NOTIFY" --revert && php -l "$NOTIFY" >/dev/null
	wpc cache flush >/dev/null 2>&1 || true
	echo "community ops removed; notify.php as before"
	;;
*) echo "usage: $0 [--dry-run|--apply|--rollback|--remove]"; exit 2 ;;
esac
