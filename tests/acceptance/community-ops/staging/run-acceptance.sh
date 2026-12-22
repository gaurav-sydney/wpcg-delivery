#!/bin/sh
# Run the community-ops acceptance suite on WPCG staging from the hosting account itself (keys and wp-cli are only
# there). Browser scenarios report not run here; CI runs them on the twin. Writes reports/staging-host/<tier>.json.
#   sh tests/acceptance/community-ops/staging/run-acceptance.sh [tier] [--allow-writes]
set -eu
ROOT="$(cd "$(dirname "$0")/../../../.." && pwd)"
cd "$ROOT"
[ -d vendor/factory/acceptance-kit/node_modules ] || (cd vendor/factory/acceptance-kit && npm ci --silent --no-audit --no-fund)
[ -f "$HOME/community-ops/keys.env" ] && . "$HOME/community-ops/keys.env"
node vendor/factory/acceptance-kit/run.mjs --suite tests/acceptance/community-ops/suite.yaml --target staging-host --tier "${1:-lean}" ${2:-} || true
mkdir -p "$HOME/community-ops/reports"; cp tests/acceptance/community-ops/reports/staging-host/*.json tests/acceptance/community-ops/reports/staging-host/*.md "$HOME/community-ops/reports/" 2>/dev/null || true
