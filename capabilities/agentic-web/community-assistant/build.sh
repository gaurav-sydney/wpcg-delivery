#!/usr/bin/env bash
# Build, check and package the fx-agentic-wpcg plugin (WPCG Assistant, read-only).
#
#   ./build.sh            check runtime pin, rebuild network, run tests, write dist/fx-agentic-wpcg-<version>.zip
#   FX_INDEX=path ./build.sh   also test a real site-content.json downloaded from staging
#
# Needs Node 22+, git and python3. The agentify-website skill comes from cognizant-ai-labs/agentic-web at the
# commit in RUNTIME.lock; set AGENTIC_WEB_DIR to use an existing clone at that commit.
set -euo pipefail

HERE="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
PLUGIN="$HERE/plugin/fx-agentic-wpcg"
BUNDLE="$PLUGIN/assistant"
REV="$(grep -E '^commit:' "$HERE/RUNTIME.lock" | awk '{print $2}')"
VERSION="$(grep -E '^\s*\*\s*Version:' "$PLUGIN/fx-agentic-wpcg.php" | awk '{print $3}')"

if [ -z "${AGENTIC_WEB_DIR:-}" ]; then
  AGENTIC_WEB_DIR="$(mktemp -d)/agentic-web"
  git clone -q --filter=blob:none https://github.com/cognizant-ai-labs/agentic-web.git "$AGENTIC_WEB_DIR"
fi
git -C "$AGENTIC_WEB_DIR" -c advice.detachedHead=false checkout -q "$REV"
SKILL="$AGENTIC_WEB_DIR/skills/agentify-website"

echo "== runtime matches agentic-web $REV"
diff -r "$SKILL/runtime" "$BUNDLE/runtime"

echo "== agent-widget components match shared/agent-widget"
SHARED="$(cd "$HERE/../../.." && pwd)/shared/agent-widget"
mkdir -p "$BUNDLE/components"
for f in components.js generate.js components.css; do cp "$SHARED/$f" "$BUNDLE/components/$f"; done
diff -r -x README.md -x tests "$SHARED" "$BUNDLE/components"
(cd "$SHARED" && node --test "tests/*.test.mjs")

echo "== network builds and validates"
node "$SKILL/scripts/build_network.mjs" "$BUNDLE/wpcg_website_assistant.hocon" --manifest "$BUNDLE/agent-manifest.json" --check

echo "== tests"
(cd "$BUNDLE" && node --test "tests/*.test.mjs")

echo "== package"
mkdir -p "$HERE/dist"
OUT="$HERE/dist/fx-agentic-wpcg-$VERSION.zip"
python3 - "$PLUGIN" "$OUT" <<'PY'
import os, sys, zipfile
root, out = sys.argv[1], sys.argv[2]
base = os.path.dirname(root)
with zipfile.ZipFile(out, "w", zipfile.ZIP_DEFLATED) as z:
    for folder, dirs, files in os.walk(root):
        dirs[:] = [d for d in dirs if d != "tests"]
        for name in files:
            path = os.path.join(folder, name)
            z.write(path, os.path.relpath(path, base))
print(out)
PY
