#!/usr/bin/env bash
# Runs ON the hosting account, piped over SSH by deploy/wpdeploy.py (never run by hand on a laptop).
#   bash -s -- ENV HOST WP_PATH SLUG VERSION ZIP TAG COMMIT STATE_DIR BACKUP_DIR KEEP ROLLBACK [POST_DEPLOY ...] < deploy-plugin.sh
# Order: guard (site must be HOST) -> version check (no downgrade unless ROLLBACK=1) -> backup (DB + current plugin,
# SHA256SUMS checked) -> install the zip -> post-deploy WP-CLI commands -> purge caches -> record the deploy.
# Prints "WPDEPLOY CHANGING" just before the first change, so the caller knows whether a rollback is needed.
set -euo pipefail
ENV="$1" HOST="$2" WP_PATH="$3" SLUG="$4" VERSION="$5" ZIP="$6" TAG="$7" COMMIT="$8" STATE_DIR="$9"
BACKUP_DIR="${10}" KEEP="${11}" ROLLBACK="${12}"
shift 12
WP="$HOME/$WP_PATH"
wpc() { wp --path="$WP" "$@"; }

# 1. guard: the WordPress at WP_PATH must be exactly HOST (one account holds live WPCG, staging and other sites)
SITE="$(wpc option get siteurl)"
SITE_HOST="${SITE#*://}"; SITE_HOST="${SITE_HOST%%/*}"; SITE_HOST="${SITE_HOST#www.}"
if [ "$SITE_HOST" != "${HOST#www.}" ]; then
  echo "REFUSING: $WP is $SITE, not $HOST ($ENV)"; exit 1
fi
echo "guard ok: $SITE is $ENV"
[ -f "$ZIP" ] || { echo "REFUSING: no package at $ZIP"; exit 1; }

# 2. version: never go backwards except when rolling back to an earlier tag
RUNNING="$(wpc plugin get "$SLUG" --field=version 2>/dev/null || echo none)"
echo "running $SLUG $RUNNING; deploying $VERSION from $TAG ($COMMIT)"
if [ "$RUNNING" != none ] && [ "$ROLLBACK" != 1 ] && php -r 'exit(version_compare($argv[1], $argv[2], "<") ? 0 : 1);' "$VERSION" "$RUNNING"; then
  echo "REFUSING: $VERSION is a downgrade from $RUNNING (roll back with: wpdeploy.py rollback)"; exit 1
fi

# 3. backup before any change: DB dump and the plugin as it is now, with checksums
TS="$(date -u +%Y%m%dT%H%M%SZ)"
B="$HOME/$BACKUP_DIR/$TS-${TAG//\//_}"
mkdir -p "$B" "$HOME/$STATE_DIR"; chmod 700 "$HOME/$BACKUP_DIR" "$HOME/$STATE_DIR"
CNF="$(mktemp "$B/.my-XXXX.cnf")"; chmod 600 "$CNF"
printf '[client]\nuser=%s\npassword=%s\nhost=%s\n' "$(wpc config get DB_USER)" "$(wpc config get DB_PASSWORD)" "$(wpc config get DB_HOST)" > "$CNF"
mysqldump --defaults-extra-file="$CNF" --single-transaction --no-tablespaces "$(wpc config get DB_NAME)" | gzip > "$B/db.sql.gz"
rm -f "$CNF"
gzip -t "$B/db.sql.gz"
PLUGINS="$(wpc plugin path)"
if [ -d "$PLUGINS/$SLUG" ]; then tar czf "$B/plugin-$SLUG-$RUNNING.tar.gz" -C "$PLUGINS" "$SLUG"; fi
(cd "$B" && sha256sum -- db.sql.gz $(ls plugin-*.tar.gz 2>/dev/null) > SHA256SUMS && sha256sum -c --quiet SHA256SUMS)
echo "backup $B ($(du -sh "$B" | cut -f1)), checksums ok"

# 4. install
echo "WPDEPLOY CHANGING"
wpc plugin install "$ZIP" --force --activate
INSTALLED="$(wpc plugin get "$SLUG" --field=version)"
[ "$INSTALLED" = "$VERSION" ] || { echo "installed version is $INSTALLED, expected $VERSION"; exit 1; }

# 5. post-deploy WP-CLI commands (each a single string of wp arguments)
for cmd in "$@"; do
  echo "wp $cmd"
  # shellcheck disable=SC2086
  timeout 1200 wp --path="$WP" $cmd
done

# 6. caches: LiteSpeed page cache and the object cache. The host's object-cache drop-in refuses a full flush
#    (seen 22 Dec 2026); entries expire on their own, so that is a note, not a failure.
wpc litespeed-purge all >/dev/null 2>&1 && echo "LiteSpeed purged" || echo "note: LiteSpeed purge not available"
wpc cache flush >/dev/null 2>&1 && echo "object cache flushed" || echo "note: object cache not flushed (drop-in refuses)"

# 7. record
REC="$(printf '{"env":"%s","tag":"%s","commit":"%s","slug":"%s","version":"%s","previous_version":"%s","rollback":%s,"at":"%s","backup":"%s"}' \
  "$ENV" "$TAG" "$COMMIT" "$SLUG" "$VERSION" "$RUNNING" "$([ "$ROLLBACK" = 1 ] && echo true || echo false)" "$TS" "$B")"
echo "$REC" > "$HOME/$STATE_DIR/current.json"
echo "$REC" >> "$HOME/$STATE_DIR/history.jsonl"
rm -f "$ZIP"

# 8. keep the newest KEEP backups of this environment
ls -1d "$HOME/$BACKUP_DIR"/*/ 2>/dev/null | sort | head -n "-$KEEP" | xargs -r rm -rf
echo "WPDEPLOY DONE $ENV $TAG $SLUG $VERSION"
