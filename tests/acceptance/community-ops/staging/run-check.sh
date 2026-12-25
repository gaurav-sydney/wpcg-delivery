#!/bin/sh
# A staging check that needs WordPress itself (wp-cli), for the scenarios tagged @targets:staging-host. Runs on the
# hosting account only: sh tests/acceptance/community-ops/staging/run-check.sh <notifications|submission-mail|surfaces|chatbot|offers>
set -eu
WP="${WPCG_STAGING_WP:-$HOME/domains/darkorchid-swallow-433462.hostingersite.com/public_html}"
[ -f "$WP/wp-config.php" ] || { echo "not on the WPCG staging host"; exit 3; }
[ "$1" = offers ] && exec wp --path="$WP" eval-file "$(dirname "$0")/../../../../experiments/approvals/tests/staging-check.php" real-booking
exec wp --path="$WP" eval-file "$(dirname "$0")/check.php" "$1"
