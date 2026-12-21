#!/usr/bin/env sh
# Brand apps (21 Dec 2026): builds the app once per address it is served at, each into its own folder of the
# WordPress binding (wordpress/mu-plugins/wpcg-app/<folder>/), and refreshes SHA256SUMS. /app/ (folder app/) is built
# by `npm run build:wordpress` as before; this adds:
#   app-root/  the WPCG app at the root of app.<WPCG domain>
#   pnc/       the P&C app at /app/ on pnc.<WPCG domain> (its root is the P&C site, pnc-site.php)
#   pnc-app/   the P&C app at /pnc-app/ (answered on staging only, to try it where the subdomain does not exist)
# Usage: npm run build:brands
set -eu
here=$(cd "$(dirname "$0")/.." && pwd)
plugin="$here/wordpress/mu-plugins/wpcg-app"
build() {
  pack=$1; base=$2; folder=$3
  out=$(mktemp -d)
  (cd "$here" && PACK="$pack" APP_BASE="$base" APP_OUT="$out" npx astro build --root web > "$out.log" 2>&1) || { cat "$out.log"; exit 1; }
  node "$here/scripts/brand-files.mjs" "$pack" "$out"
  rm -rf "${plugin:?}/$folder"
  mkdir -p "$plugin/$folder"
  cp -R "$out/." "$plugin/$folder/"
  rm -rf "$out" "$out.log"
  echo "built $pack at $base into wpcg-app/$folder"
}
(cd "$here" && npm run copy-ask > /dev/null)
build wpcg / app-root
build pnc /app/ pnc
build pnc /pnc-app/ pnc-app
(cd "$here/wordpress/mu-plugins" && find . -type f ! -name SHA256SUMS | sort | xargs sha256sum > SHA256SUMS)
