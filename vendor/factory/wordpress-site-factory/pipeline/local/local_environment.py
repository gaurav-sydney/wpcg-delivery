"""The local environment of the WordPress site factory: one checked-in run on the sandbox (DP-022 W3, decision D5).

    local_environment.py --business <key> [--package <client dir>] [--binding <SYSTEMS.yaml>] [--receipts <dir>] [--plan]

In order: refuse unless the binding's `local` environment is the factory's sandbox; back up and reset the sandbox to
the pack's WordPress version with the pack's pinned public plugins; compile and upload the package; provision; apply
as a dry run, then for real; verify; write a receipt with the package's sha256 and the site URL; reset the sandbox
again (also after a failure). Each step prints PASS, FAIL or SKIP. `--plan` prints the steps and changes nothing.

Every remote step is FE-106's `tools/lifecycle.py`; this script adds only the guard, the resets, the dry run and the
receipt, so there is one copy of the deploy logic. Exit: 0 PASS, 1 FAIL, 2 REFUSED.
"""
from __future__ import annotations

import argparse
import hashlib
import json
import sys
import tempfile
import time
from pathlib import Path

import yaml

BUNDLE = Path(__file__).resolve().parents[2]
sys.path.insert(0, str(BUNDLE / "tools"))
import lifecycle  # noqa: E402
from lifecycle import Stop  # noqa: E402

RECEIPTS = lifecycle.REPO / "delivery/fractedge/environment/receipts"
SANDBOX_BUSINESS = "fractedge"
SANDBOX_PREFIX = "fractedge-sandbox"
STEPS = ["guard", "reset", "compile", "upload", "provision", "apply (dry run)", "apply", "verify", "receipt", "reset"]


def sandbox_refusal(binding_file: Path) -> str | None:
    """None when the binding's `local` environment is the factory's sandbox; otherwise why the run is refused."""
    doc = yaml.safe_load(binding_file.read_text())
    if doc.get("business") != SANDBOX_BUSINESS:
        return f"binding is {doc.get('business')!r}'s, not the factory's own ({SANDBOX_BUSINESS})"
    local = [b for b in doc.get("bindings", []) if b.get("environment_id") == "local"]
    if not local:
        return "binding has no local environment"
    b = local[0]
    if not str(b.get("system_id", "")).startswith(SANDBOX_PREFIX):
        return f"local system {b.get('system_id')!r} is not the sandbox ({SANDBOX_PREFIX}-*)"
    if b.get("state") != "PROVEN":
        return f"sandbox binding state is {b.get('state')!r}, not PROVEN (W3A's access receipt)"
    if "full reset" not in str(b.get("settings", {}).get("mutation_authority", "")):
        return "binding's mutation_authority does not allow a full reset"
    return None


def package_sha256(out: Path) -> str:
    """One digest over the compiled package: every file's relative path and bytes, in path order."""
    h = hashlib.sha256()
    for f in sorted(p for p in out.rglob("*") if p.is_file()):
        h.update(f.relative_to(out).as_posix().encode() + b"\0")
        h.update(f.read_bytes())
    return h.hexdigest()


def kit_modules(business: str) -> dict[str, str]:
    """The kit modules' versions this run installs, then its pack's (W8 compares a second business's run against
    them)."""
    out = {}
    for module in lifecycle.modules(business):
        meta = json.loads((module / "module.yaml").read_text())
        out[meta["wp_slug"]] = str(meta["version"])
    return out


def remove_unpinned(t: dict, kind: str, keep: list[str]) -> list[str]:
    """Delete every plugin or theme not in `keep`, by removing its folder.

    `wp plugin|theme delete` calls WP_CLI::launch, which needs proc_open; the sandbox host disables it (found by W6's
    first live run, 20 Nov 2026). Each folder comes from `wp <kind> path --dir` and must sit under the site's
    wp-content/<kind>s, so nothing outside the site is touched. Must-use plugins and drop-ins are the host's and are
    skipped (`wp plugin path` cannot find them either).
    """
    listing = lifecycle.wp(t, f"{kind} list --fields=name,status --format=csv", f"list the {kind}s")
    removed = []
    for row in listing.splitlines()[1:]:
        name, _, status = row.partition(",")
        if not name or name in keep or status.strip() in ("must-use", "dropin"):
            continue
        folder = lifecycle.wp(t, f"{kind} path {name} --dir", f"find {kind} {name}'s folder").strip()
        root = f"{t['path'].rstrip('/')}/wp-content/{kind}s/"
        if not folder.startswith(root) or folder.rstrip("/") == root.rstrip("/") or ".." in folder:
            raise Stop(f"technical: {kind} {name}'s folder {folder!r} is not under {root}")
        lifecycle.ssh(t, f"rm -rf -- '{folder}'", f"delete {kind} {name}")
        removed.append(name)
    return removed


def reset(t: dict, business: str, stack: dict) -> dict:
    """Back up, empty the content, and leave only the pack's WordPress version, pinned plugins and parent theme."""
    done = [f"backup {lifecycle.backup(t, business)}"]
    warnings: list[str] = []

    # The reset is how a run recovers, so it must not load the site's own code: a broken theme or plugin left by an
    # earlier run would stop it (DP-022 W7 slice 3d: "Cannot redeclare" in the child theme stopped two resets).
    def bare(args: str, what: str) -> str:
        return lifecycle.wp(t, f"{args} --skip-plugins --skip-themes", what)

    wanted = str(stack["wordpress"])
    have = bare("core version", "read the WordPress version").strip()
    if not have.startswith(wanted):
        try:
            bare(f"core update --version={wanted} --force", f"set WordPress to {wanted}")
            have = wanted
        except Stop as exc:
            if not str(exc).startswith("technical"):
                raise
            warnings.append(f"WARN WordPress {wanted} could not be installed; kept {have}")
    done.append(f"wordpress {have}")
    bare("site empty --yes --uploads", "empty the site's content")
    pinned = [p["slug"] for p in stack["plugins"] if p.get("required") and p.get("version")]
    bare("plugin deactivate --all", "deactivate every plugin")
    parent = stack["parent_theme"]["slug"]
    try:  # away from the child theme before anything loads it; on a new site the parent is not installed yet
        bare(f"theme activate {parent}", "activate the parent theme")
    except Stop as exc:
        if not str(exc).startswith("technical"):
            raise
    done.append("plugins removed: " + (", ".join(remove_unpinned(t, "plugin", pinned)) or "none"))
    lifecycle.install_stack(t, stack, done, warnings)
    lifecycle.wp(t, f"theme activate {parent}", "activate the parent theme")
    done.append("themes removed: " + (", ".join(remove_unpinned(t, "theme", [parent])) or "none"))
    return {"step": "reset", "done": done, "warnings": warnings}


def run(business: str, receipts: Path) -> dict:
    t = lifecycle.target()
    stack = lifecycle.pack_stack(business)
    out = Path(tempfile.mkdtemp(prefix=f"fe-local-{business}-"))
    plan = [
        ("reset", lambda: reset(t, business, stack)),
        ("compile", lambda: lifecycle.compile_step(business, out)),
        ("upload", lambda: lifecycle.upload_step(business, out)),
        ("provision", lambda: lifecycle.provision_step(business)),
        ("apply (dry run)", lambda: lifecycle.apply_step(business, dry=True)),
        ("apply", lambda: lifecycle.apply_step(business)),
        ("verify", lambda: lifecycle.verify_step(business)),
    ]
    steps: list[dict] = []
    lines: list[str] = ["PASS guard: the local binding is the factory's sandbox"]
    failure = None
    sha = None
    for name, step in plan:
        if failure:
            lines.append(f"SKIP {name}: an earlier step failed")
            continue
        try:
            result = step()
        except Stop as exc:
            failure = f"{name}: {exc}"
            lines.append(f"FAIL {failure}")
            continue
        steps.append(result)
        if name == "compile":
            sha = package_sha256(out)
        if name == "verify" and result["counts"].get("FAIL"):
            failure = f"verify: {result['counts']['FAIL']} FAIL"
            lines.append(f"FAIL {failure}")
        else:
            lines.append(f"PASS {name}" + (f" sha256={sha}" if name == "compile" else ""))
    try:
        final = reset(t, business, stack)
        lines.append("PASS reset (after)")
    except Stop as exc:
        final = {"step": "reset", "error": str(exc)}
        lines.append(f"FAIL reset (after): {exc}")
        failure = failure or f"reset after the run: {exc}"
    verified = next((s for s in steps if s.get("step") == "verify"), None)
    receipt = {
        "kind": "local-environment-run", "story": "DP-022 W3",
        "at": time.strftime("%Y-%m-%dT%H:%M:%SZ", time.gmtime()),
        "business": business, "environment": "local", "package": str(lifecycle.package_dir(business)),
        "package_sha256": sha, "site_url": t["url"],
        "counts": verified["counts"] if verified else None, "kit_modules": kit_modules(business),
        "verdict": "FAIL" if failure else "PASS", "failure": failure,
        "steps": steps + [final], "lines": lines,
    }
    receipts.mkdir(parents=True, exist_ok=True)
    path = receipts / f"{time.strftime('%Y%m%dT%H%M%SZ', time.gmtime())}-local-environment-{business}.json"
    path.write_text(json.dumps(receipt, indent=1) + "\n")
    receipt["receipt"] = str(path)
    return receipt


def main(argv: list[str] | None = None) -> int:
    ap = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    ap.add_argument("--business", required=True)
    ap.add_argument("--package", type=Path, help="a client package folder outside delivery/ (the bundle's fixture)")
    ap.add_argument("--binding", type=Path, default=lifecycle.BINDING)
    ap.add_argument("--receipts", type=Path, default=RECEIPTS)
    ap.add_argument("--plan", action="store_true", help="print the steps; change nothing")
    a = ap.parse_args(argv)
    if a.package:
        lifecycle.PACKAGES[a.business] = a.package.resolve()
    lifecycle.BINDING = a.binding.resolve()
    refusal = sandbox_refusal(lifecycle.BINDING)
    if refusal:
        print(json.dumps({"status": "REFUSED", "reason": refusal}))
        return 2
    if a.plan:
        t = lifecycle.target()
        print(json.dumps({"status": "PLAN", "business": a.business, "site_url": t["url"],
                          "host": f"{t['user']}@{t['host']}:{t['port']}", "steps": STEPS}, indent=1))
        return 0
    receipt = run(a.business, a.receipts)
    for line in receipt["lines"]:
        print(line, file=sys.stderr)
    print(json.dumps({"status": receipt["verdict"], "receipt": receipt["receipt"],
                      "package_sha256": receipt["package_sha256"], "failure": receipt["failure"]}, indent=1))
    return 0 if receipt["verdict"] == "PASS" else 1


if __name__ == "__main__":
    raise SystemExit(main())
