"""Validate, compile and print the runbook for a WordPress site factory client package.

    client_package.py validate <package dir> [--phase intake|build|stage|promote]
    client_package.py compile  <package dir> --out <dir>
    client_package.py runbook  <package dir> --deploy-dir <path on the server>

validate and compile need no WordPress. The runbook is text for the executor; this tool never runs it.
The layout and the checks are defined in design/client-package.yaml.
"""
from __future__ import annotations

import argparse
import csv
import hashlib
import json
import re
import shutil
import sys
from pathlib import Path
from typing import Any

import yaml
from pydantic import ValidationError

BUNDLE = Path(__file__).resolve().parents[1]
sys.path.insert(0, str(BUNDLE / "contracts"))
from client_package_contracts import (  # noqa: E402
    COLOR_ROLES, FONT_ROLES, PHASE_ORDER, Brand, ClientPackage, CompiledPackage, Finding, ItemSpec, ItemStatus, Menus,
    Pages, Phase, PostFrontMatter,
)

SPEC_PATH = BUNDLE / "design" / "client-package.yaml"
HEX = re.compile(r"^#[0-9A-Fa-f]{6}([0-9A-Fa-f]{2})?$")
MEDIA_REF = re.compile(r"media:([a-z0-9][a-z0-9-]*)")
SECRETS = [
    re.compile(r"sk_(live|test)_[0-9A-Za-z]{10,}"),
    re.compile(r"-----BEGIN [A-Z ]*PRIVATE KEY-----"),
    re.compile(r"(?i)\b(password|passwd|secret|api[_-]?key|access[_-]?token)\b\s*[:=]\s*['\"]?[^\s'\"<>]{6,}"),
]
TEXT_SUFFIXES = {".yaml", ".yml", ".json", ".csv", ".md", ".txt", ".html", ".env"}
# FE-106: missing or incomplete content never stops a run. These findings are WARN; only an unreadable package.yaml,
# a path leaving the bundle and a credential in the package are ERROR.
CONTENT_CODES = {"PKG-READY", "PKG-DEFAULT", "PKG-MEDIA", "PKG-PAGES", "PKG-MENUS", "PKG-POSTS", "PKG-RECORDS",
                 "PKG-TOKENS"}
DEFAULT_PALETTE = {"primary": "#1F4E79", "secondary": "#2E7D32", "text": "#1A1A1A", "background": "#FFFFFF"}
PLACEHOLDER_COPY = "<!-- wp:paragraph --><p>{title}: content coming soon.</p><!-- /wp:paragraph -->"
# A 1x1 grey PNG, used for any media file that is missing.
PLACEHOLDER_PNG = bytes.fromhex("89504e470d0a1a0a0000000d4948445200000001000000010806000000"
                                "1f15c4890000000d49444154789c63f8cfc0f01f0005000201a3d5a3f30000000049454e44ae426082")


def load_spec() -> tuple[dict[str, ItemSpec], str]:
    raw = yaml.safe_load(SPEC_PATH.read_text())
    return {i["id"]: ItemSpec.model_validate(i) for i in raw["items"]}, raw["identity_meta_key"]


def front_matter(path: Path) -> tuple[dict[str, Any], str]:
    text = path.read_text()
    if text.startswith("---\n") and "\n---" in text[4:]:
        head, body = text[4:].split("\n---", 1)
        return yaml.safe_load(head) or {}, body.lstrip("\n")
    return {}, text


def read_csv(path: Path) -> tuple[list[str], list[dict[str, str]]]:
    with path.open(newline="") as handle:
        reader = csv.DictReader(handle)
        return list(reader.fieldnames or []), [dict(r) for r in reader]


class Package:
    """A client package on disk, with the findings collected while reading it."""

    def __init__(self, root: Path):
        self.root = root.resolve()
        self.bundle = self.root.parent
        self.spec, self.meta_key = load_spec()
        self.findings: list[Finding] = []
        self.index: ClientPackage | None = None
        self.pages: Pages | None = None
        self.menus: Menus | None = None
        self.media: list[dict[str, str]] = []
        self.posts: list[tuple[PostFrontMatter, str]] = []
        self.records: dict[str, list[dict[str, str]]] = {}
        self.details: dict[str, Any] = {}
        self.acceptance: dict[str, Any] = {}
        self.page_copy: dict[str, str] = {}
        self.brand = Brand()
        self._read()

    # ---- helpers
    def err(self, code: str, where: str, message: str, level: str = "ERROR") -> None:
        if code in CONTENT_CODES or (code == "PKG-PATH" and "leaves the capability bundle" not in message):
            level = "WARN"
        self.findings.append(Finding(level=level, code=code, where=where, message=message))

    def status(self, item_id: str) -> ItemStatus:
        item = self.index.items.get(item_id) if self.index else None
        return item.status if item else ItemStatus.MISSING

    def path(self, item_id: str) -> Path | None:
        """The item's path when it is supplied, exists and stays inside the capability bundle."""
        if self.status(item_id) is ItemStatus.MISSING:
            return None
        item = self.index.items[item_id]
        target = (self.root / (item.path or self.spec[item_id].default_path)).resolve()
        if self.bundle not in target.parents:
            self.err("PKG-PATH", item_id, f"path leaves the capability bundle: {item.path}")
            return None
        if not target.exists():
            self.err("PKG-PATH", item_id, f"status is {item.status.value} but nothing exists at {target.relative_to(self.bundle)}")
            return None
        return target

    def _model(self, model, item_id: str, code: str):
        target = self.path(item_id)
        if target is None:
            return None
        try:
            return model.model_validate(yaml.safe_load(target.read_text()))
        except (ValidationError, yaml.YAMLError) as exc:
            self.err(code, item_id, str(exc).replace("\n", " ")[:400])
            return None

    # ---- reading
    def _read(self) -> None:
        index_path = self.root / "package.yaml"
        if not index_path.is_file():
            self.err("PKG-INDEX", "package.yaml", "not found")
            return
        try:
            self.index = ClientPackage.model_validate(yaml.safe_load(index_path.read_text()))
        except (ValidationError, yaml.YAMLError) as exc:
            self.err("PKG-INDEX", "package.yaml", str(exc).replace("\n", " ")[:400])
            return
        for unknown in sorted(set(self.index.items) - set(self.spec)):
            self.err("PKG-INDEX", unknown, "not an item defined in design/client-package.yaml")
        if not (self.root / self.index.site_manifest).resolve().is_file():
            self.err("PKG-INDEX", "site_manifest", f"not found: {self.index.site_manifest}")

        for item_id in self.spec:  # touch every path once so PKG-PATH is complete
            if item_id in self.index.items:
                self.path(item_id)
        self.findings = list({(f.code, f.where, f.message): f for f in self.findings}.values())

        self._read_tokens()
        self._read_media()
        self._read_pages()
        self._read_menus()
        self._read_posts()
        self._read_records()
        self._read_plain()
        self._check_media_refs()
        self._check_secrets()
        self.findings = list({(f.code, f.where, f.message): f for f in self.findings}.values())

    def _read_tokens(self) -> None:
        target = self.path("brand.tokens")
        if target is None:
            return
        try:
            tokens = json.loads(target.read_text())
        except json.JSONDecodeError as exc:
            self.err("PKG-TOKENS", "brand.tokens", f"not JSON: {exc}")
            return
        colours = tokens.get("color") or tokens.get("colours") or tokens.get("colors") or {}
        if not colours:
            self.err("PKG-TOKENS", "brand.tokens", "no colour tokens (expected a color, colours or colors map)")
        for name, value in colours.items():
            if not (isinstance(value, str) and HEX.match(value)):
                self.err("PKG-TOKENS", f"brand.tokens:{name}", f"not a hex colour: {value!r}")
        # DP-022 W7: the theme's colour roles, through the file's `roles` map (role -> colour name) or by role name.
        names = tokens.get("roles") or {}
        for role in sorted(set(names) - set(COLOR_ROLES)):
            self.err("PKG-TOKENS", f"brand.tokens:roles.{role}", f"not a theme colour role (one of {COLOR_ROLES})")
        colors = {}
        for role in COLOR_ROLES:
            name = names.get(role, role)
            value = colours.get(name)
            if isinstance(value, str) and HEX.match(value):
                colors[role] = value.upper()
            elif role in names:
                self.err("PKG-TOKENS", f"brand.tokens:roles.{role}", f"names no hex colour in the file: {name!r}")
        fonts = {}
        for role in FONT_ROLES:
            font = (tokens.get("font") or tokens.get("fonts") or {}).get(role)
            if isinstance(font, dict) and font.get("family"):
                try:
                    fonts[role] = {"family": font["family"], "weights": sorted(int(w) for w in font.get("weights", []))}
                    Brand(fonts={role: fonts[role]})
                except (ValueError, TypeError, ValidationError) as exc:
                    fonts.pop(role, None)
                    self.err("PKG-TOKENS", f"brand.tokens:font.{role}", str(exc).splitlines()[0][:200])
        self.brand = Brand(colors=colors, fonts=fonts)

    def _read_media(self) -> None:
        target = self.path("media.index")
        if target is None:
            return
        columns, rows = read_csv(target)
        want = self.spec["media.index"].columns
        if columns != want:
            self.err("PKG-MEDIA", "media.index", f"columns must be {want}, found {columns}")
            return
        seen: set[str] = set()
        for row in rows:
            slot = row["slot"]
            if slot in seen:
                self.err("PKG-MEDIA", f"media:{slot}", "slot used twice")
            seen.add(slot)
            if not row["alt"].strip():
                self.err("PKG-MEDIA", f"media:{slot}", "no alt text")
            if not row["file"].startswith("https://") and not (target.parent / row["file"]).is_file():
                self.err("PKG-MEDIA", f"media:{slot}", f"file not found: {row['file']}")
        self.media = rows

    def _read_pages(self) -> None:
        self.pages = self._model(Pages, "site.pages", "PKG-PAGES")
        if self.pages is None:
            return
        slugs = [p.slug for p in self.pages.pages]
        for slug in sorted({s for s in slugs if slugs.count(s) > 1}):
            self.err("PKG-PAGES", f"page:{slug}", "slug used twice")
        if sum(p.front_page for p in self.pages.pages) > 1:
            self.err("PKG-PAGES", "site.pages", "more than one front_page")
        copy_dir = self.path("content.pages")
        for page in self.pages.pages:
            if page.parent and page.parent not in slugs:
                self.err("PKG-PAGES", f"page:{page.slug}", f"parent does not exist: {page.parent}")
            if page.copy_file:
                source = copy_dir / page.copy_file if copy_dir else None
                if source is None or not source.is_file():
                    self.err("PKG-PAGES", f"page:{page.slug}", f"copy file not found: content/pages/{page.copy_file}")
                else:
                    self.page_copy[page.slug] = front_matter(source)[1]

    def _read_menus(self) -> None:
        self.menus = self._model(Menus, "site.menus", "PKG-MENUS")
        if self.menus is None:
            return
        slugs = {p.slug for p in self.pages.pages} if self.pages else set()

        def walk(menu: str, items) -> None:
            for item in items:
                if item.page and item.page not in slugs:
                    self.err("PKG-MENUS", f"menu:{menu}", f"'{item.label}' points at a page that is not in site/pages.yaml: {item.page}")
                walk(menu, item.children)

        for menu in self.menus.menus:
            if not menu.items:
                self.err("PKG-MENUS", f"menu:{menu.name}", "menu has no items", level="WARN")
            walk(menu.name, menu.items)

    def _read_posts(self) -> None:
        target = self.path("content.posts")
        if target is None:
            return
        seen: set[str] = set()
        for source in sorted(target.glob("*.md")):
            head, body = front_matter(source)
            try:
                post = PostFrontMatter.model_validate(head)
            except ValidationError as exc:
                self.err("PKG-POSTS", f"post:{source.name}", str(exc).replace("\n", " ")[:300])
                continue
            if post.slug in seen:
                self.err("PKG-POSTS", f"post:{post.slug}", "slug used twice")
            seen.add(post.slug)
            self.posts.append((post, body))

    def _read_records(self) -> None:
        target = self.path("content.records")
        if target is None:
            return
        for source in sorted(target.glob("*.csv")):
            kind = source.stem
            columns, rows = read_csv(source)
            if not columns or columns[0] != "key":
                self.err("PKG-RECORDS", f"records:{kind}", "first column must be key")
                continue
            keys = [r["key"] for r in rows]
            for key in sorted({k for k in keys if keys.count(k) > 1 or not k}):
                self.err("PKG-RECORDS", f"records:{kind}", f"key empty or used twice: {key!r}")
            if kind not in self.index.record_types:
                self.err("PKG-RECORDS", f"records:{kind}", "no post type in package.yaml record_types")
            self.records[kind] = rows

    def _read_plain(self) -> None:
        for item_id, attr in (("org.details", "details"), ("tests.acceptance", "acceptance")):
            target = self.path(item_id)
            if target is None:
                continue
            try:
                setattr(self, attr, yaml.safe_load(target.read_text()) or {})
            except yaml.YAMLError as exc:
                self.err("PKG-PATH", item_id, f"not YAML: {exc}")
        if self.status("org.details") is ItemStatus.FINAL:
            for key, value in self.details.items():
                if value in (None, ""):
                    self.err("PKG-READY", f"org.details:{key}", "marked final but empty")
        if self.details and not self.index.details_option:
            self.err("PKG-INDEX", "details_option", "not set; the executor will skip the details record", level="WARN")

    def _check_media_refs(self) -> None:
        slots = {row["slot"] for row in self.media}
        used: list[tuple[str, str]] = [(f"page:{s}", ref) for s, body in self.page_copy.items() for ref in MEDIA_REF.findall(body)]
        for post, body in self.posts:
            used += [(f"post:{post.slug}", ref) for ref in MEDIA_REF.findall(body)]
            if post.featured:
                used.append((f"post:{post.slug}", post.featured))
        for kind, rows in self.records.items():
            used += [(f"records:{kind}", ref) for row in rows for value in row.values() for ref in MEDIA_REF.findall(value or "")]
        for where, slot in used:
            if slot not in slots:
                self.err("PKG-MEDIA", where, f"media slot not in media.csv: {slot}")

    def _check_secrets(self) -> None:
        files = {p for p in self.root.rglob("*") if p.is_file()}
        for item_id in self.index.items if self.index else []:
            target = self.path(item_id) if item_id in self.spec else None
            if target and target.is_file():
                files.add(target)
        for source in sorted(files):
            if source.suffix.lower() not in TEXT_SUFFIXES or source.stat().st_size > 2_000_000:
                continue
            text = source.read_text(errors="ignore")
            if any(p.search(text) for p in SECRETS):
                self.err("PKG-SECRET", str(source.relative_to(self.bundle)), "looks like a credential; keep secrets in the secret store")

    # ---- readiness
    def readiness(self, phase: Phase) -> list[Finding]:
        out: list[Finding] = []
        if self.index is None:
            return out
        reached = PHASE_ORDER[: PHASE_ORDER.index(phase) + 1]
        for item_id, spec in self.spec.items():
            status = self.status(item_id)
            if spec.needed_by in reached and spec.required and status is ItemStatus.MISSING:
                out.append(Finding(level="WARN", code="PKG-DEFAULT", where=item_id,
                                   message=f"missing; defaulted: {spec.default or 'none'}"))
            if phase is Phase.PROMOTE and status is ItemStatus.PLACEHOLDER:
                out.append(Finding(level="ERROR", code="PKG-READY", where=item_id, message="still a placeholder; promote needs final"))
        return out

    # ---- defaults (FE-106 rule 2)
    def site_title(self) -> str:
        try:
            site = yaml.safe_load((self.root / self.index.site_manifest).read_text()) or {}
        except (OSError, yaml.YAMLError):
            site = {}
        business = site.get("business") or {}
        return business.get("legal_name") or business.get("name") or self.index.business

    def defaulted(self) -> list[dict[str, str]]:
        """Every item the run supplies a default for: missing items, and content the package lacks."""
        out = [{"item": i, "default": s.default or "none"} for i, s in self.spec.items() if self.status(i) is ItemStatus.MISSING]
        for page in (self.pages.pages if self.pages else []):
            if page.slug not in self.page_copy:
                out.append({"item": f"page:{page.slug}", "default": "placeholder copy"})
        for row in self.media:
            if not row["file"].startswith("https://") and not (self.path("media.index").parent / row["file"]).is_file():
                out.append({"item": f"media:{row['slot']}", "default": "placeholder image"})
        if self.status("brand.tokens") is ItemStatus.MISSING:
            out.append({"item": "brand.tokens:color", "default": f"palette {DEFAULT_PALETTE}"})
        return out

    # ---- compile
    def compiled(self) -> CompiledPackage:
        def menu_items(items) -> list[dict[str, Any]]:
            return [{"label": i.label, "page": i.page, "url": i.url, "children": menu_items(i.children)} for i in items]

        records = [
            {"key": f"{kind}:{row['key']}", "post_type": self.index.record_types[kind], "title": row.get("title") or row["key"],
             "fields": {k: v for k, v in row.items() if k not in ("key", "title")}}
            for kind, rows in self.records.items() if kind in self.index.record_types for row in rows
        ]
        return CompiledPackage(
            schema_version="0.1", kind="compiled-client-package", business=self.index.business, pack=self.index.pack,
            identity_meta_key=self.meta_key,
            placeholders=sorted(i for i, spec in self.spec.items() if self.status(i) is ItemStatus.PLACEHOLDER
                                or (spec.required and self.status(i) is ItemStatus.MISSING)),
            details_option=self.index.details_option, details=self.details,
            media=[{"key": f"media:{r['slot']}", "slot": r["slot"], "file": r["file"], "alt": r["alt"], "credit": r["credit"]} for r in self.media],
            pages=[{"key": f"page:{p.slug}", "slug": p.slug, "title": p.title, "parent": p.parent, "template": p.template,
                    "front_page": p.front_page, "posts_page": p.posts_page,
                    "content": self.page_copy.get(p.slug) or PLACEHOLDER_COPY.format(title=p.title)}
                   for p in (self.pages.pages if self.pages else [])],
            menus=[{"name": m.name, "location": m.location, "items": menu_items(m.items)} for m in (self.menus.menus if self.menus else [])],
            posts=[{"key": f"post:{p.slug}", "title": p.title, "slug": p.slug, "date": p.date, "category": p.category,
                    "featured": p.featured, "excerpt": p.excerpt, "content": body} for p, body in self.posts],
            records=records, acceptance=self.acceptance, site_title=self.site_title(), defaulted=self.defaulted(),
            brand=self.brand,
        )


def brand_files(brand: Brand) -> dict[str, str]:
    """DP-022 W7: the kit theme's two generated files, built from the client's brand (design/client-package.yaml,
    brand.tokens: "the theme package is generated from tokens"). `assets/brand.css` sets the theme's role variables;
    `assets/brand.json` names the web fonts to load. Empty brand, empty variables: the theme's defaults show."""
    lines = [f"--fx-{role.replace('_', '-')}:{brand.colors[role]}" for role in COLOR_ROLES if role in brand.colors]
    generic = {"display": "sans-serif", "label": "sans-serif", "body": "Arial,sans-serif"}
    lines += [f"--fx-font-{role}:'{brand.fonts[role].family}',{generic[role]}" for role in FONT_ROLES if role in brand.fonts]
    css = "/* Generated from the client package's brand.tokens by the site factory's compile step. Do not edit. */\n"
    css += ":root{" + ";".join(lines) + "}\n"
    families: dict[str, set[int]] = {}
    for font in brand.fonts.values():
        families.setdefault(font.family, set()).update(font.weights)
    url = ""
    if families:
        parts = [f"family={name.replace(' ', '+')}" + (f":wght@{';'.join(str(w) for w in sorted(ws))}" if ws else "")
                 for name, ws in sorted(families.items())]
        url = "https://fonts.googleapis.com/css2?" + "&".join(parts) + "&display=swap"
    return {"assets/brand.css": css, "assets/brand.json": json.dumps({"fonts_url": url}, indent=1, sort_keys=True) + "\n"}


def cmd_validate(args) -> int:
    package = Package(Path(args.package))
    findings = package.findings + package.readiness(Phase(args.phase))
    for f in findings:
        print(f"{f.level:5} {f.code:11} {f.where}: {f.message}")
    errors = sum(f.level == "ERROR" for f in findings)
    print(f"CLIENT_PACKAGE_{'INVALID' if errors else 'VALID'} phase={args.phase} errors={errors} warnings={len(findings) - errors}")
    return 1 if errors else 0


def cmd_compile(args) -> int:
    package = Package(Path(args.package))
    errors = [f for f in package.findings if f.level == "ERROR"]
    if errors:
        print(f"CLIENT_PACKAGE_INVALID errors={len(errors)}; run validate")
        return 1
    out = Path(args.out)
    out.mkdir(parents=True, exist_ok=True)
    text = json.dumps(package.compiled().model_dump(), indent=2, sort_keys=True) + "\n"
    (out / "package.json").write_text(text)
    media_dir = package.path("media.index")
    for row in package.media:
        if not row["file"].startswith("https://"):
            target = out / "media" / row["file"]
            target.parent.mkdir(parents=True, exist_ok=True)
            source = media_dir.parent / row["file"]
            if source.is_file():
                shutil.copyfile(source, target)
            else:
                target.write_bytes(PLACEHOLDER_PNG)
    print(f"wrote {out / 'package.json'} sha256={hashlib.sha256(text.encode()).hexdigest()}")
    for d in package.compiled().defaulted:
        print(f"DEFAULTED {d['item']}: {d['default']}")
    return 0


def cmd_runbook(args) -> int:
    package = Package(Path(args.package))
    if package.index is None:
        print("CLIENT_PACKAGE_INVALID; run validate")
        return 1
    pack = yaml.safe_load((BUNDLE / "packs" / package.index.pack / "pack.yaml").read_text())
    stack, d = pack["stack"], args.deploy_dir.rstrip("/")
    lines = [
        f"# Runbook: {package.index.business} ({package.index.pack} pack). One command per call; stop at the first failure.",
        "# $WP is the wp command with --path and --url from the environment binding.",
        "# preflight", "$WP core version", "$WP plugin list --format=json", "$WP theme list --status=active --format=json",
        "# backup", f"$WP db export {d}/backup-pre-apply.sql",
        "# provision",
    ]
    for plugin in stack["plugins"]:
        if plugin.get("required") and plugin.get("version"):
            lines.append(f"$WP plugin install {plugin['slug']} --version={plugin['version']} --activate")
    parent = stack["parent_theme"]
    lines += [
        f"$WP theme install {parent['slug']} --version={parent['version']}",
        "# child theme and kit plugins: install the packages from the build phase here",
        "# apply", f"$WP eval-file {d}/apply-package.php {d}/package.json dry-run", f"$WP eval-file {d}/apply-package.php {d}/package.json",
        "# verify", f"$WP eval-file {d}/verify-package.php {d}/package.json",
    ]
    print("\n".join(lines))
    return 0


def main(argv: list[str] | None = None) -> int:
    parser = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    sub = parser.add_subparsers(dest="command", required=True)
    v = sub.add_parser("validate"); v.add_argument("package"); v.add_argument("--phase", default="stage", choices=[p.value for p in Phase]); v.set_defaults(run=cmd_validate)
    c = sub.add_parser("compile"); c.add_argument("package"); c.add_argument("--out", required=True); c.set_defaults(run=cmd_compile)
    r = sub.add_parser("runbook"); r.add_argument("package"); r.add_argument("--deploy-dir", required=True); r.set_defaults(run=cmd_runbook)
    args = parser.parse_args(argv)
    return args.run(args)


if __name__ == "__main__":
    raise SystemExit(main())
