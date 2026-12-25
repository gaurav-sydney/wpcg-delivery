#!/usr/bin/env sh
# Copies the built app into the WordPress binding, so wordpress/mu-plugins/ holds everything the site needs:
# wpcg-app.php, wpcg-app/filter.php and the built app in wpcg-app/app/. The built app is committed (generated: do
# not edit by hand), so the site can take this folder straight from the branch.
# Usage: npm run build:wordpress, then copy wordpress/mu-plugins/* into wp-content/mu-plugins/ on the staging site.
set -eu
here=$(cd "$(dirname "$0")/.." && pwd)
app="$here/wordpress/mu-plugins/wpcg-app/app"
rm -rf "$app"
mkdir -p "$app"
cp -R "$here/web/dist/." "$app/"
(cd "$here/wordpress/mu-plugins" && find . -type f ! -name SHA256SUMS | sort | xargs sha256sum > SHA256SUMS)
echo "Built app copied to $app"
