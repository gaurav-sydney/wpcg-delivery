#!/usr/bin/env python3
"""Library modules under lib/: fingerprint a module's source and package it as the zip the pipeline deploys.

    python3 lib_module.py hash <module dir>                    print the source tree's sha256
    python3 lib_module.py package <module dir> [--out <dir>]   write <wp_slug>-<version>.zip and its .sha256

A module is a folder with module.yaml (see lib/README.md). Its source is <source>/<wp_slug>, exactly as WordPress
installs it. The tree sha256 is taken over every file's path and bytes, so any edit shows. Packaging is
deterministic (sorted entries, fixed timestamps), and a version that is already packaged with different bytes is
refused: a released version is never rebuilt. Needs no WordPress.
"""
import argparse
import hashlib
import json
import sys
import zipfile
from pathlib import Path

REPO = Path(__file__).resolve().parents[4]
FIXED_TIME = (1980, 1, 1, 0, 0, 0)


def descriptor(module: Path) -> dict:
    return json.loads((module / "module.yaml").read_text())


def source_dir(module: Path) -> Path:
    d = descriptor(module)
    return module / d["source"] / d["wp_slug"]


def source_files(module: Path) -> list[Path]:
    root = source_dir(module)
    if not root.is_dir():
        raise SystemExit(f"{root} is missing")
    return sorted(p for p in root.rglob("*") if p.is_file())


def tree_sha256(module: Path) -> str:
    root, digest = source_dir(module), hashlib.sha256()
    for path in source_files(module):
        digest.update(f"{path.relative_to(root).as_posix()}\t{hashlib.sha256(path.read_bytes()).hexdigest()}\n".encode())
    return digest.hexdigest()


def package(module: Path, out: Path | None = None) -> Path:
    d = descriptor(module)
    out = out or REPO / "dist/lib" / d["group"] / d["artifact"] / d["version"]
    out.mkdir(parents=True, exist_ok=True)
    target = out / f"{d['wp_slug']}-{d['version']}.zip"
    staged = target.with_name(target.name + ".tmp")
    root = source_dir(module)
    with zipfile.ZipFile(staged, "w", zipfile.ZIP_DEFLATED) as z:
        for path in source_files(module):
            info = zipfile.ZipInfo(f"{d['wp_slug']}/{path.relative_to(root).as_posix()}", date_time=FIXED_TIME)
            info.compress_type, info.external_attr = zipfile.ZIP_DEFLATED, 0o644 << 16
            z.writestr(info, path.read_bytes())
    sha = hashlib.sha256(staged.read_bytes()).hexdigest()
    if target.exists() and hashlib.sha256(target.read_bytes()).hexdigest() != sha:
        staged.unlink()
        raise SystemExit(f"{target.name} already exists with different bytes; change the version instead of rebuilding it")
    staged.replace(target)
    target.with_name(target.name + ".sha256").write_text(f"{sha}  {target.name}\n")
    return target


def main(argv: list[str] | None = None) -> int:
    ap = argparse.ArgumentParser(description=__doc__.splitlines()[0])
    sub = ap.add_subparsers(dest="command", required=True)
    sub.add_parser("hash").add_argument("module", type=Path)
    p = sub.add_parser("package")
    p.add_argument("module", type=Path)
    p.add_argument("--out", type=Path)
    args = ap.parse_args(argv)
    if args.command == "hash":
        print(tree_sha256(args.module))
    else:
        target = package(args.module, args.out)
        print(f"{target}  {target.with_name(target.name + '.sha256').read_text().split()[0]}")
    return 0


if __name__ == "__main__":
    sys.exit(main())
