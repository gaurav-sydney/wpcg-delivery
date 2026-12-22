#!/usr/bin/env python3
"""Every business.yaml, domain.yaml and capability.yaml outside vendor/ loads as YAML. Exit 1 on any that doesn't."""
import pathlib
import sys

import yaml

REPO = pathlib.Path(__file__).resolve().parents[1]
bad, n = [], 0
for p in sorted(REPO.rglob("*.yaml")):
    rel = p.relative_to(REPO).as_posix()
    if rel.startswith(("vendor/", ".git/")) or "/node_modules/" in rel or p.name not in ("business.yaml", "domain.yaml", "capability.yaml"):
        continue
    n += 1
    try:
        yaml.safe_load(p.read_text())
    except Exception as e:  # noqa: BLE001 - report every bad file
        bad.append(f"{rel}: {e}")
print("\n".join(bad) or f"{n} manifests load")
sys.exit(1 if bad or n == 0 else 0)
