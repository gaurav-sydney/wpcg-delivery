"""DP-022 W7 slice 3d: move the sports-club pack's section styles out of the kit theme's stylesheet into the pack.

Kept as the record of how the split was made (like rename_kit_names.py, which runs first).

A selector is the pack's when it names one of the pack's classes (`.fxsc-...`). A rule whose selector list mixes
both keeps the kit's selectors in the theme and moves the pack's; a media query is split the same way, rule by rule.
Comments stay in the theme. The pack's file keeps the rules in their original order.

Usage: python3 tools/split_section_styles.py [--write]   (default: print counts only)
"""

from __future__ import annotations

import argparse
import re
from pathlib import Path

BUNDLE = Path(__file__).resolve().parents[1]
THEME_CSS = BUNDLE / "lib/wp/themes/base/src/main/php/wpsc-kadence/assets/fx.css"
PACK_CSS = BUNDLE / "packs/sports-club/wp/plugins/sports-club/src/main/php/fx-sports-club/assets/sections.css"
PACK_CLASS = re.compile(r"\.fxsc-")
HEADER = """/* FX Sports Club Pack: its sections' styles (DP-022 W7 slice 3d, moved here from the kit theme's assets/fx.css).
   Loaded after the theme's stylesheet and only with it, so the theme's colour and font roles (--fx-*) and layout
   classes apply. Mobile first; desktop from 900px, as in the theme. */
"""


def split_selectors(sel: str) -> list[str]:
    parts, depth, cur = [], 0, ""
    for ch in sel:
        if ch in "([":
            depth += 1
        elif ch in ")]":
            depth -= 1
        if ch == "," and depth == 0:
            parts.append(cur)
            cur = ""
        else:
            cur += ch
    parts.append(cur)
    return [p.strip() for p in parts if p.strip()]


def parse(css: str) -> list[tuple]:
    """Top-level items: ("comment", text), ("ws", text), ("rule", selector, body), ("at", prelude, [items])."""
    items, i, n = [], 0, len(css)
    while i < n:
        if css.startswith("/*", i):
            j = css.index("*/", i) + 2
            items.append(("comment", css[i:j]))
            i = j
        elif css[i].isspace():
            j = i
            while j < n and css[j].isspace():
                j += 1
            items.append(("ws", css[i:j]))
            i = j
        else:
            brace = css.index("{", i)
            prelude = css[i:brace].strip()
            depth, j = 0, brace
            while True:
                if css[j] == "{":
                    depth += 1
                elif css[j] == "}":
                    depth -= 1
                    if depth == 0:
                        break
                j += 1
            body = css[brace + 1 : j]
            if prelude.startswith("@"):
                items.append(("at", prelude, parse(body)))
            else:
                items.append(("rule", prelude, body))
            i = j + 1
    return items


def emit(items: list[tuple]) -> tuple[str, str, int]:
    kit, pack, moved = "", "", 0
    for item in items:
        if item[0] in ("comment", "ws"):
            kit += item[1]
        elif item[0] == "rule":
            sels = split_selectors(item[1])
            mine = [s for s in sels if PACK_CLASS.search(s)]
            rest = [s for s in sels if not PACK_CLASS.search(s)]
            if rest:
                kit += ",".join(rest) + "{" + item[2] + "}"
            if mine:
                pack += ",".join(mine) + "{" + item[2] + "}\n"
                moved += 1
        else:
            k, p, m = emit(item[2])
            moved += m
            if k.strip():
                kit += item[1] + "{" + k + "}"
            if p.strip():
                pack += item[1] + "{\n" + p + "}\n"
    return kit, pack, moved


def main() -> int:
    ap = argparse.ArgumentParser()
    ap.add_argument("--write", action="store_true")
    args = ap.parse_args()
    kit, pack, moved = emit(parse(THEME_CSS.read_text()))
    # A section heading whose rules all moved is dropped with them (the pack's file has no comments).
    kit = re.sub(r"/\* [^*\n]+ \*/\s*(?=/\*|$)", "", kit)
    kit = re.sub(r"\n{3,}", "\n\n", kit)
    print(f"{moved} rules move to the pack; theme {len(kit)} bytes, pack {len(pack)} bytes")
    if args.write:
        THEME_CSS.write_text(kit)
        if moved:
            PACK_CSS.parent.mkdir(exist_ok=True)
            PACK_CSS.write_text(HEADER + pack)
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
