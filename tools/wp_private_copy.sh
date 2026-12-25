#!/bin/sh
# Private WordPress copy for event-photo tests: WordPress + SQLite + the approvals engine at a pinned commit + the
# event-photos plugin from this working tree + test stubs (tests/wp-private-copy/stub.php). Nothing here touches
# staging or live. Sources come from GitHub only.
#   sh tools/wp_private_copy.sh            # set up (once), refresh plugins, seed, serve, run the tests, stop
# Env: WORK (default /tmp/wpcg-private-copy), PORT (8099), ENGINE_REF (approvals engine commit), KEEP=1 keeps serving,
#      SCREENS=1 also clicks the screens in Chromium (needs CHROME and vendor/factory/acceptance-kit's node_modules).
set -eu
REPO=$(cd "$(dirname "$0")/.." && pwd)
WORK=${WORK:-/tmp/wpcg-private-copy}
PORT=${PORT:-8099}
ENGINE_REF=${ENGINE_REF:-786fbe4}   # engine 0.7.0, offer a class production branch (#80), as on staging since 25 Dec
WPV=6.7.1; SQLITE=v2.1.16; WPCLI=2.11.0
mkdir -p "$WORK"; cd "$WORK"
# Test accounts get a password made for this copy, kept beside it so a kept copy (KEEP=1) still signs in. Never a real one.
[ -f .pc_pass ] || od -An -N12 -tx1 /dev/urandom | tr -d " \n" > .pc_pass
PC_PASS=$(cat .pc_pass); export PC_PASS
WP="php $WORK/wp-cli.phar --allow-root --path=$WORK/wp --quiet"
if [ ! -f wp/wp-config.php ]; then
  git clone -q --depth 1 --branch "$WPV" https://github.com/WordPress/WordPress.git wp 2>/dev/null
  git clone -q --depth 1 --branch "$SQLITE" https://github.com/WordPress/sqlite-database-integration.git wp/wp-content/plugins/sqlite-database-integration 2>/dev/null
  rm -rf wp/wp-content/plugins/sqlite-database-integration/.git
  curl -fsSL -o wp-cli.phar "https://github.com/wp-cli/wp-cli/releases/download/v$WPCLI/wp-cli-$WPCLI.phar"
  P="$WORK/wp/wp-content/plugins/sqlite-database-integration"
  sed -e "s#{SQLITE_IMPLEMENTATION_FOLDER_PATH}#$P#" -e "s#{SQLITE_PLUGIN}#sqlite-database-integration/load.php#" "$P/db.copy" > wp/wp-content/db.php
  cat > wp/wp-config.php <<'CFG'
<?php
define('DB_NAME','wp'); define('DB_USER',''); define('DB_PASSWORD',''); define('DB_HOST','');
define('DB_DIR', __DIR__ . '/wp-content/database/'); define('DB_FILE','wp.sqlite');
$table_prefix = 'wp_';
define('WP_DEBUG', true); define('WP_DEBUG_LOG', true); define('WP_DEBUG_DISPLAY', false);
define('WP_ENVIRONMENT_TYPE','local'); define('DISABLE_WP_CRON', true);
if ( ! defined('ABSPATH') ) define('ABSPATH', __DIR__ . '/');
require_once ABSPATH . 'wp-settings.php';
CFG
  $WP core install --url="http://127.0.0.1:$PORT" --title="WPCG private copy" --admin_user=admin --admin_password="$PC_PASS" --admin_email=admin@example.invalid --skip-email
  $WP rewrite structure '/%postname%/'
fi
# Router for PHP's own server: real files as they are, a folder's index.php (wp-admin/), everything else to WordPress.
cat > wp/router.php <<'ROUTER'
<?php
$p = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH); $f = __DIR__ . $p;
if ($p !== '/' && is_file($f)) return false;
if ($p !== '/' && is_dir($f) && is_file(rtrim($f, '/') . '/index.php')) { $_SERVER['SCRIPT_NAME'] = rtrim($p, '/') . '/index.php'; chdir(rtrim($f, '/')); require rtrim($f, '/') . '/index.php'; return; }
$_SERVER['SCRIPT_NAME'] = '/index.php'; require __DIR__ . '/index.php';
ROUTER
# Plugins fresh every run: engine at its pinned commit, event photos from this tree, test stubs.
M=wp/wp-content/mu-plugins; rm -rf "$M"; mkdir -p "$M"
git -C "$REPO" cat-file -e "$ENGINE_REF^{commit}" 2>/dev/null || git -C "$REPO" fetch -q origin wpcg/80-offers-production || git -C "$REPO" fetch -q origin "$ENGINE_REF"
git -C "$REPO" archive "$ENGINE_REF" experiments/approvals/wordpress/mu-plugins | tar -x -C "$WORK" && cp -r "$WORK/experiments/approvals/wordpress/mu-plugins/." "$M/"
cp -r "$REPO/capabilities/content/interest-to-publish/wordpress/mu-plugins/." "$M/"
cp "$REPO/tests/wp-private-copy/stub.php" "$M/zz-private-copy-stub.php"
$WP eval-file "$REPO/tests/wp-private-copy/seed.php" > seed.json
$WP option update siteurl "http://127.0.0.1:$PORT"; $WP option update home "http://127.0.0.1:$PORT"
mkdir -p "$WORK/private"   # the private store, outside the web root (the default, three folders up, is / here)
$WP eval "wpcg_appr_key('photos', true); update_option('wpcg_photos_private_root', '$WORK/private/event-photos'); update_option('wpcg_photos_n8n_url', 'http://drive.private-copy.invalid/photo-store'); delete_option('pc_drive_calls'); delete_option('pc_mail');"
php -d upload_max_filesize=12M -d post_max_size=130M -d memory_limit=512M -S "127.0.0.1:$PORT" -t wp wp/router.php > server.log 2>&1 &
SRV=$!
trap 'kill $SRV 2>/dev/null || true' EXIT
sleep 1
export BASE="http://127.0.0.1:$PORT" WORK="$WORK" WPCLI="$WP" SEED="$WORK/seed.json"
STATUS=0
node "$REPO/tests/acceptance/event-photos-wp/run.mjs" || STATUS=1
if [ "${SCREENS:-}" = 1 ]; then node "$REPO/tests/acceptance/event-photos-wp/screens.mjs" || STATUS=1; fi
if [ "${KEEP:-}" = 1 ]; then echo "serving $BASE (Ctrl-C to stop)"; wait $SRV; fi
exit $STATUS
