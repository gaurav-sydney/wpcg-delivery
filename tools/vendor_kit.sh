#!/bin/sh
# Copy the factory's acceptance kit into vendor/factory/acceptance-kit from a FRACTEDGE-platform checkout, and record
# where it came from in VENDOR.lock. Lane rule: vendor/ is never hand-edited; this script is the only writer.
#   sh tools/vendor_kit.sh /path/to/FRACTEDGE-platform-checkout
set -eu
SRC="$1/capabilities/engineering/acceptance-kit"
HERE="$(cd "$(dirname "$0")/.." && pwd)"
[ -f "$SRC/kit.yaml" ] || { echo "no acceptance kit at $SRC"; exit 2; }
COMMIT="$(git -C "$1" rev-parse HEAD)"; BRANCH="$(git -C "$1" rev-parse --abbrev-ref HEAD)"
rm -rf "$HERE/vendor/factory/acceptance-kit"; mkdir -p "$HERE/vendor/factory/acceptance-kit"
( cd "$SRC" && git ls-files . ) | while read -r f; do mkdir -p "$HERE/vendor/factory/acceptance-kit/$(dirname "$f")"; cp "$SRC/$f" "$HERE/vendor/factory/acceptance-kit/$f"; done
python3 - "$HERE/VENDOR.lock" "$COMMIT" "$BRANCH" <<'PY'
import json, sys
p, commit, branch = sys.argv[1:]
lock = json.load(open(p))
lock["vendored"] = [v for v in lock["vendored"] if v["dest"] != "vendor/factory/acceptance-kit/"]
lock["vendored"].append({"src": "capabilities/engineering/acceptance-kit", "dest": "vendor/factory/acceptance-kit/",
    "pending_merge": branch, "vendored_from": {"branch": branch, "commit": commit}})
json.dump(lock, open(p, "w"), indent=2); open(p, "a").write("\n")
PY
echo "vendored acceptance kit $BRANCH@$COMMIT"
