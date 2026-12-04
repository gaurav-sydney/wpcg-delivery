"""DP-022 W7 slice 3d: replace the worked example's `wpsc_` and `wpsc-` names with the owners' own names.

Kept as the record of how the rename was made, like the client package's port_setup_copy.py.

Who owns a name decides its new prefix:

- the kit theme (lib/wp/themes/base): `fx_theme_` for PHP names, shortcodes and menu locations (the kit's
  modules already prefix by module: fx_content_, fx_desk_, fx_theme_brand); `fx-` for CSS classes;
- the sports-club pack (packs/sports-club/wp/plugins/sports-club): `fxsc_` and `fxsc-`. The short prefix is
  needed because a WordPress post type name is at most 20 characters (fx_sports_club_opportunity would be 26);
- another kit module (FIXED): `wpsc_desk` was FX Desk's shortcode before desk 0.3.0 (now `fx_desk`), and
  `wpsc_club_detail`, the pack's forwarder, gives way to FX Content's own `fx_detail`.

A name is the pack's when the pack's own PHP uses it and the theme's PHP does not, the component gallery aside (the
gallery shows every section, the pack's too). Every other name is the kit's.

Left alone, on purpose:
- `wpsc-kadence` (the theme's WordPress folder: a theme's folder is its slug, so a new slug is a new theme for every
  site that has it installed, and its menus, logo and customiser settings stay with the old one) and the self-test's
  file name, which follows the folder;
- `_wpsc_prev_*`, the page meta WPSC staging's setup script saved and restore.php reads back;
- the legacy WPSC staging scripts (client tools setup.php, update-0.1.2.php), which act on what staging holds today.

Usage: python3 tools/rename_kit_names.py [--write]   (default: print the mapping and the files it would change)
"""

from __future__ import annotations

import argparse
import re
import sys
from pathlib import Path

BUNDLE = Path(__file__).resolve().parents[1]
REPO = BUNDLE.parents[2]
THEME = BUNDLE / "lib/wp/themes/base"
PACK = BUNDLE / "packs/sports-club/wp/plugins/sports-club"
CLIENT = REPO / "delivery/wpsc/capabilities/client-delivery/website-redesign/client"

TOKEN = re.compile(r"(?<![A-Za-z0-9])wpsc[_-][A-Za-z0-9_-]*[A-Za-z0-9_]|(?<![A-Za-z0-9])wpsc[_-](?![A-Za-z0-9])")
KEEP = re.compile(r"^wpsc-kadence|^wpsc-selftest-stage-4$|^wpsc_prev_|^wpsc-club-website$|^wpsc-website-refresh$")
# Names whose owner is another kit module: the desk's shortcode, and the details getter FX Content defines.
# wpsc_brand (the header's logo and name) would collide with the theme's fx_theme_brand (the brand.json loader): the
# first live run stopped on "Cannot redeclare fx_theme_brand()", so it was renamed by hand after the tool ran.
FIXED = {"wpsc_desk": "fx_desk", "wpsc_club_detail": "fx_detail", "wpsc_brand": "fx_theme_brand_mark"}
# Whole strings the token rule does not reach.
LITERALS = [
    ("template-wpsc.php", "template-fx.php"),
    ("assets/wpsc.css", "assets/fx.css"),
    ("WPSC_THEME_VERSION", "FX_THEME_VERSION"),
]


# Files WordPress finds by name: page templates, the stylesheet the theme enqueues, a content type's single page.
THEME_DIR = THEME / "src/main/php/wpsc-kadence"
PACK_TEMPLATES = PACK / "src/main/php/fx-sports-club/templates"
FILE_RENAMES = [
    (THEME_DIR / "template-wpsc.php", THEME_DIR / "template-fx.php"),
    (THEME_DIR / "template-wpsc-gallery.php", THEME_DIR / "template-fx-gallery.php"),
    (THEME_DIR / "assets/wpsc.css", THEME_DIR / "assets/fx.css"),
    (PACK_TEMPLATES / "single-wpsc_chapter.php", PACK_TEMPLATES / "single-fxsc_chapter.php"),
    (PACK_TEMPLATES / "single-wpsc_opportunity.php", PACK_TEMPLATES / "single-fxsc_opportunity.php"),
]


def php_files(root: Path) -> list[Path]:
    return sorted(p for p in (root / "src/main/php").rglob("*.php"))


def tokens(paths: list[Path]) -> set[str]:
    found: set[str] = set()
    for p in paths:
        found |= set(TOKEN.findall(p.read_text()))
    return found


def mapping() -> dict[str, str]:
    theme_php = [p for p in php_files(THEME) if "gallery" not in p.name]
    pack_php = php_files(PACK)
    kit, pack = tokens(theme_php), tokens(pack_php)
    names = tokens(targets())
    out: dict[str, str] = {}
    for name in sorted(names):
        if KEEP.search(name):
            continue
        if name in FIXED:
            out[name] = FIXED[name]
            continue
        sep, rest = name[4], name[5:]
        owner = "pack" if name in pack and name not in kit else "kit"
        if sep == "_":
            out[name] = ("fxsc_" if owner == "pack" else "fx_theme_") + rest
        else:
            out[name] = ("fxsc-" if owner == "pack" else "fx-") + rest
    return out


def targets() -> list[Path]:
    files = [p for p in (THEME / "src").rglob("*") if p.suffix in {".php", ".css"}]
    files += [p for p in (PACK / "src").rglob("*") if p.suffix in {".php", ".css"}]
    files += sorted((CLIENT / "content/pages").glob("*.html"))
    files += [CLIENT / "site/menus.yaml", CLIENT / "site/pages.yaml", CLIENT / "package.yaml",
              CLIENT / "tools/seed-mockup.php"]
    return sorted(set(files))


def rewrite(text: str, names: dict[str, str]) -> str:
    for old, new in LITERALS:
        text = text.replace(old, new)
    return TOKEN.sub(lambda m: names.get(m.group(0), m.group(0)), text)


def main() -> int:
    ap = argparse.ArgumentParser()
    ap.add_argument("--write", action="store_true")
    args = ap.parse_args()
    names = mapping()
    if not args.write:
        for old, new in names.items():
            print(f"{old:34} {new}")
    changed = 0
    for path in targets():
        before = path.read_text()
        after = rewrite(before, names)
        if after != before:
            changed += 1
            if args.write:
                path.write_text(after)
            else:
                print("would change", path.relative_to(REPO))
    for old, new in FILE_RENAMES:
        if old.exists():
            if args.write:
                old.rename(new)
            print(("renamed " if args.write else "would rename ") + str(old.relative_to(REPO)), "->", new.name)
    print(f"{len(names)} names, {changed} files {'changed' if args.write else 'to change'}", file=sys.stderr)
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
