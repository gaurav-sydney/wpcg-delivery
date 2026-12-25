#!/usr/bin/env bash
# The approvals engine on a real, throwaway WordPress and MariaDB: no network, no staging, nothing left behind.
#   bash experiments/approvals/tests/wp/run.sh <check> [<check> ...]     (a check is a .mjs file here, e.g. take-down)
# The first run builds a template once in $WPCG_WP_CACHE (default ~/.cache/wpcg-wp): WordPress from the Ubuntu archive
# (apt-get download, not installed), a fresh database and jsdom from npm. Needs: php with mysqli, node, mariadb-server-core
# and mariadb-client-core. Later runs copy the template and take a few seconds.
set -euo pipefail
here=$(cd "$(dirname "$0")" && pwd); root=$(cd "$here/../../../.." && pwd)
cache=${WPCG_WP_CACHE:-$HOME/.cache/wpcg-wp}; run=$(mktemp -d /tmp/wpcg-wp.XXXXXX); pids=()
trap 'set +e; kill "${pids[@]}" 2>/dev/null; wait 2>/dev/null; rm -rf "$run"' EXIT
db() { mariadbd --no-defaults --user="$(id -un)" --datadir="$1/db" --socket="$1/db.sock" --pid-file="$1/db.pid" --skip-networking --skip-log-bin --innodb-flush-log-at-trx-commit=0 >"$1/db.log" 2>&1 & pids+=($!)
  for _ in $(seq 100); do mariadb --no-defaults -uroot -S "$1/db.sock" -e 'select 1' >/dev/null 2>&1 && return; sleep 0.1; done; cat "$1/db.log"; exit 1; }
if [ ! -f "$cache/ready" ]; then
  echo "building the WordPress template once in $cache"; mkdir -p "$cache/t/deb" && cd "$cache/t"
  [ -d site ] || { (cd deb && apt-get download wordpress >/dev/null 2>&1); mkdir -p pkg; dpkg-deb -x deb/wordpress_*.deb pkg
    if ! cp -rL pkg/usr/share/wordpress site 2>/dev/null; then echo "links to packages that aren't here were left out"; fi; rm -rf pkg deb; }
  test -f site/wp-settings.php; (cd "$cache" && npm i --silent --no-audit --no-fund --prefix "$cache/node" jsdom@26 >/dev/null)
  cp "$here/wp-config.php" site/wp-config.php
  mariadb-install-db --no-defaults --user="$(id -un)" --datadir="$cache/t/db" --auth-root-authentication-method=normal --skip-test-db >/dev/null 2>&1
  db "$cache/t"; mariadb --no-defaults -uroot -S "$cache/t/db.sock" -e 'create database wp'
  WPCG_RUN="$cache/t" WPCG_PORT=80 php "$here/install.php"
  mariadb --no-defaults -uroot -S "$cache/t/db.sock" -e shutdown; sleep 1.5; touch "$cache/ready"; cd - >/dev/null
fi
cp -a "$cache/t/." "$run/"; db "$run"
mkdir -p "$run/site/wp-content"; cp "$here/stand-ins.php" "$run/stand-ins.php"
mkdir -p "$run/site/wp-content/mu-plugins"; cp "$here/stand-ins.php" "$run/site/wp-content/mu-plugins/00-stand-ins.php"
cp -r "$root/experiments/approvals/wordpress/mu-plugins/." "$run/site/wp-content/mu-plugins/"
for f in tokens.css wpcg.css kit.css kit.js; do cp "$root/design/community-ops/wireframes/kit/$f" "$run/site/wp-content/mu-plugins/wpcg-approvals/offers/"; done
cp "$root/experiments/approvals/config/ci.json" "$run/site/wp-content/mu-plugins/wpcg-approvals/config.json"   # its environment, like any other
export WPCG_RUN="$run" WPCG_PORT=$(( 20000 + RANDOM % 20000 ))
PHP_CLI_SERVER_WORKERS=4 php -d display_errors=0 -d log_errors=1 -d error_log="$run/php.log" -S "127.0.0.1:$WPCG_PORT" -t "$run/site" "$here/router.php" >/dev/null 2>&1 & pids+=($!)
for _ in $(seq 50); do curl -s -o /dev/null --noproxy '*' "http://127.0.0.1:$WPCG_PORT/" && break; sleep 0.1; done
php "$here/seed.php" > "$run/seed.json" || { cat "$run/seed.json" "$run/php.log" 2>/dev/null; exit 1; }
code=0; for c in "$@"; do NODE_PATH="$cache/node/node_modules" no_proxy='*' node "$here/$c.mjs" || code=1; done
if [ -f "$run/php.log" ]; then awk '/PHP (Fatal|Warning|Notice)/ && /wpcg-approvals/ && !seen[$0]++ && n++ < 5' "$run/php.log"; fi
exit $code
