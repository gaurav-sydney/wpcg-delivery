#!/usr/bin/env python3
"""Build a wireframe clickthrough as one self-contained HTML file (#40), so it opens on a phone with no server.

    python3 tools/build_wireframe_page.py design/community-ops/wireframes/event-photos.html OUT.html [--wp]

--wp builds the page the WordPress plugin serves (kit inlined, no mock data; the plugin fills <!--WPCG_PHOTOS_CONFIG-->).

Inlines the kit files marked data-inline, the mock data (design/community-ops/mock/data.json) as window.__MOCK__ and the
mock photos as data URIs (window.__ASSETS__). The page then uses its local adapter, which runs the twin's rules on the
same mock data. Served by the twin, the same source page uses the contract's abilities route instead.
"""
from __future__ import annotations

import base64
import json
import re
import sys
from pathlib import Path

ROOT = Path(__file__).resolve().parents[1]
src, out = Path(sys.argv[1]), Path(sys.argv[2])
wp = "--wp" in sys.argv[3:]
html = src.read_text()
kit = ROOT / "design/community-ops/wireframes/kit"


def inline_css(m: re.Match) -> str:
    return f"<style>\n{(kit / Path(m.group(1)).name).read_text()}\n</style>"


def inline_js(m: re.Match) -> str:
    return f"<script>\n{(kit / Path(m.group(1)).name).read_text()}\n</script>"


html = re.sub(r'<link rel="stylesheet" href="/wireframes/kit/([a-z.]+)" data-inline>', inline_css, html)
html = re.sub(r'<script src="/wireframes/kit/([a-z.]+)" data-inline></script>', inline_js, html)
if wp:
    if "data-inline" in html or "<!--WPCG_PHOTOS_CONFIG-->" not in html:
        sys.exit("build failed: a marker was not replaced")
    out.write_text(html)
    print(f"wrote {out} ({len(html) // 1024} KB, WordPress)")
    sys.exit(0)
mock = json.loads((ROOT / "design/community-ops/mock/data.json").read_text())
assets = {f"/mock/photos/{p.name}": "data:image/svg+xml;base64," + base64.b64encode(p.read_bytes()).decode()
          for p in sorted((ROOT / "design/community-ops/mock/photos").glob("*.svg"))}
boot = f"<script>window.__MOCK__ = {json.dumps(mock)};\nwindow.__ASSETS__ = {json.dumps(assets)};</script>\n"
if "__createOffers__" in html:   # the offers page (#51) runs the capability's own rules file, configuration and mock mails
    rules = (ROOT / "capabilities/content/interest-to-publish/rules/offers.mjs").read_text().replace("export function createOffers", "window.__createOffers__ = function createOffers", 1)
    config = json.loads((ROOT / "tests/acceptance/community-ops/twin/contract.json").read_text())["entry_points"]
    mails = [json.loads(p.read_text()) for p in sorted((ROOT / "design/community-ops/mock/mail").glob("*.json"))]
    boot = boot.replace("</script>", f"window.__CONFIG__ = {json.dumps(config)};\nwindow.__MAILS__ = {json.dumps(mails)};\n{rules}</script>", 1)
html = html.replace('<script>\n"use strict";', boot + '<script>\n"use strict";', 1)
if "window.__MOCK__ =" not in html or "data-inline" in html:
    sys.exit("build failed: a marker was not replaced")
out.write_text(html)
print(f"wrote {out} ({len(html) // 1024} KB)")
