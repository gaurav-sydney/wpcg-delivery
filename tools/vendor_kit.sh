#!/bin/sh
# Copy a factory folder into vendor/factory/ from a FRACTEDGE-platform checkout, and record where it came from in
# VENDOR.lock. Lane rule: vendor/ is never hand-edited; this script is the only writer.
#   sh tools/vendor_kit.sh /path/to/FRACTEDGE-platform-checkout                 the acceptance kit
#   sh tools/vendor_kit.sh /path/to/checkout delivery-memory                     the delivery memory skill and its tool
set -eu
NAME="${2:-acceptance-kit}"
case "$NAME" in
  acceptance-kit) FROM=capabilities/engineering/acceptance-kit ;;
  delivery-memory) FROM=factory/chat-skills/fractedge-delivery-memory ;;
  *) echo "not a folder this lane vendors: $NAME"; exit 2 ;;
esac
SRC="$1/$FROM"; DEST="vendor/factory/$NAME"
HERE="$(cd "$(dirname "$0")/.." && pwd)"
[ -d "$SRC" ] || { echo "no $NAME at $SRC"; exit 2; }
COMMIT="$(git -C "$1" rev-parse HEAD)"; BRANCH="$(git -C "$1" rev-parse --abbrev-ref HEAD)"
MERGED=no; if git -C "$1" merge-base --is-ancestor "$COMMIT" origin/main; then MERGED=yes; BRANCH=main; fi
rm -rf "${HERE:?}/$DEST"; mkdir -p "$HERE/$DEST"
( cd "$SRC" && git ls-files . ) | while read -r f; do mkdir -p "$HERE/$DEST/$(dirname "$f")"; cp "$SRC/$f" "$HERE/$DEST/$f"; done
python3 - "$HERE/VENDOR.lock" "$COMMIT" "$BRANCH" "$FROM" "$DEST/" "$MERGED" <<'PY'
import json, sys
p, commit, branch, src, dest, merged = sys.argv[1:]
lock = json.load(open(p))
lock["vendored"] = [v for v in lock["vendored"] if v["dest"] != dest]
lock["vendored"].append({"src": src, "dest": dest, **({} if merged == "yes" else {"pending_merge": branch}),
                         "vendored_from": {"branch": branch, "commit": commit}})
json.dump(lock, open(p, "w"), indent=2); open(p, "a").write("\n")
PY
echo "vendored $NAME $BRANCH@$COMMIT"
