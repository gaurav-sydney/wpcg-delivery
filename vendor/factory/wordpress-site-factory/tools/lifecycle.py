"""Build a business's WordPress site on the factory's sandbox (FE-106, step A2).

    lifecycle.py run       --business <key>          every step below, in order
    lifecycle.py compile   --business <key> --out <dir>
    lifecycle.py upload    --business <key> --out <dir>
    lifecycle.py provision --business <key>
    lifecycle.py apply     --business <key>
    lifecycle.py verify    --business <key>
    lifecycle.py selftest  --business <key> [--only <wp folder>]   the modules' own self-tests (DP-022 W7)

The Windmill flow f/site_factory/build_site runs the same subcommands, one per step, so a failed run resumes from the
step that failed. Only three things stop a run: missing access (no key), an unreachable host, or a step that crashes.
Missing content never does: it is defaulted, and every step prints what was defaulted (DEFAULTED and WARN lines).

The target is the `local` binding in delivery/fractedge/environment/SYSTEMS.yaml (the sandbox): host, port, user,
WordPress path and site URL come from there. The SSH key is FE_SANDBOX_SSH_KEY (a path or the key itself), else
~/.ssh/fe_sandbox_ed25519. Its value is never printed.
"""
from __future__ import annotations

import argparse
import contextlib
import json
import os
import re
import shutil
import subprocess
import sys
import tempfile
import time
import zipfile
from pathlib import Path

import yaml

BUNDLE = Path(__file__).resolve().parents[1]
REPO = BUNDLE.parents[2]
BINDING = REPO / "delivery/fractedge/environment/SYSTEMS.yaml"
sys.path.insert(0, str(BUNDLE / "tools"))
import client_package  # noqa: E402

KIT = [BUNDLE / "lib/wp/themes/base", BUNDLE / "lib/wp/plugins/content", BUNDLE / "lib/wp/plugins/desk"]


def pack_modules(pack_name: str) -> list[Path]:
    """The industry pack's own modules (DP-022 W7): pack.yaml `modules`, relative to the pack's folder."""
    pack_root = BUNDLE / "packs" / pack_name
    return [pack_root / home for home in yaml.safe_load((pack_root / "pack.yaml").read_text()).get("modules", [])]


def modules(business: str) -> list[Path]:
    """Every module a business's site installs, in install order: the kit, then its pack's modules."""
    pack_name = yaml.safe_load((package_dir(business) / "package.yaml").read_text())["pack"]
    return KIT + pack_modules(pack_name)


class Stop(RuntimeError):
    """One of the three reasons a run may stop: access, reachability or a technical fault. The message names it."""


# A caller may point a business at a package outside delivery/ (DP-022 W3 runs the bundle's fixture package).
PACKAGES: dict[str, Path] = {}


def package_dir(business: str) -> Path:
    if business in PACKAGES:
        return PACKAGES[business]
    hits = sorted(REPO.glob(f"delivery/{business}/capabilities/*/*/client/package.yaml"))
    if not hits:
        raise Stop(f"technical: no client package for business {business!r} (delivery/{business}/capabilities/*/*/client)")
    return hits[0].parent


def target() -> dict:
    binding = next(b for b in yaml.safe_load(BINDING.read_text())["bindings"] if b["environment_id"] == "local")
    s = binding["settings"]
    m = re.search(r"(\S+)@([\d.]+|[\w.-]+) port (\d+)", s["deploy_channel"])
    if not m:
        raise Stop(f"technical: deploy_channel not understood in {BINDING.name}: {s['deploy_channel']}")
    user, host, port = m.groups()
    return {"user": user, "host": host, "port": port, "path": s["wordpress_path"], "url": s["site_url"],
            "deploy": f"/home/{user}/fe-deploy"}


def key_file() -> str:
    value = os.environ.get("FE_SANDBOX_SSH_KEY", "")
    if "PRIVATE KEY" in value:
        handle = tempfile.NamedTemporaryFile("w", delete=False, prefix="fe-key-")
        handle.write(value.strip() + "\n")
        handle.close()
        os.chmod(handle.name, 0o600)
        return handle.name
    path = Path(value or Path.home() / ".ssh/fe_sandbox_ed25519").expanduser()
    if not path.is_file():
        raise Stop("access: no sandbox SSH key (set FE_SANDBOX_SSH_KEY, or ~/.ssh/fe_sandbox_ed25519)")
    return str(path)


def _opts(t: dict, port_flag: str) -> list[str]:
    return [port_flag, t["port"], "-i", key_file(), "-o", "IdentitiesOnly=yes", "-o", "BatchMode=yes",
            "-o", "StrictHostKeyChecking=accept-new", "-o", "ConnectTimeout=20"]


def _retry(cmd: list[str], what: str, attempts: int = 3) -> str:
    """SSH steps retry: exit 255 (connection) is retried; any other non-zero is a technical fault."""
    for n in range(1, attempts + 1):
        p = subprocess.run(cmd, capture_output=True, text=True, timeout=900)
        if p.returncode == 0:
            return p.stdout
        if p.returncode != 255 or n == attempts:
            out = (p.stdout + p.stderr).strip()
            kind = "unreachable" if p.returncode == 255 else "technical"
            raise Stop(f"{kind}: {what} exited {p.returncode}: {out[-1500:]}")
        time.sleep(5 * n)
    raise AssertionError


def ssh(t: dict, command: str, what: str) -> str:
    return _retry(["ssh", *_opts(t, "-p"), f"{t['user']}@{t['host']}", command], what)


def wp(t: dict, args: str, what: str) -> str:
    return ssh(t, f"wp --path={t['path']} --url={t['url']} {args}", what)


# ---- steps
def compile_step(business: str, out: Path) -> dict:
    pkg = package_dir(business)
    package = client_package.Package(pkg)
    errors = [f for f in package.findings if f.level == "ERROR"]
    if errors:
        raise Stop("technical: package is unreadable: " + "; ".join(f"{f.code} {f.where}: {f.message}" for f in errors))
    if out.exists():
        shutil.rmtree(out)
    with contextlib.redirect_stdout(sys.stderr):
        failed = client_package.main(["compile", str(pkg), "--out", str(out)])
    if failed:
        raise Stop("technical: compile failed")
    kit = out / "kit"
    kit.mkdir()
    brand = client_package.Brand.model_validate(json.loads((out / "package.json").read_text()).get("brand") or {})
    for module in modules(business):
        meta = json.loads((module / "module.yaml").read_text())
        src = module / meta["source"] / meta["wp_slug"]
        with zipfile.ZipFile(kit / f"{meta['wp_slug']}.zip", "w", zipfile.ZIP_DEFLATED) as z:
            for f in sorted(src.rglob("*")):
                if f.is_file():
                    z.write(f, f"{meta['wp_slug']}/{f.relative_to(src)}")
            if meta["kind"] == "wordpress-theme":   # DP-022 W7: the client's brand, built into the theme
                for name, text in client_package.brand_files(brand).items():
                    # a fixed time, so the same brand gives the same zip bytes (the package sha256 is repeatable)
                    info = zipfile.ZipInfo(f"{meta['wp_slug']}/{name}", date_time=(1980, 1, 1, 0, 0, 0))
                    info.compress_type, info.external_attr = zipfile.ZIP_DEFLATED, 0o644 << 16
                    z.writestr(info, text)
        tests = module / meta["test"] if meta.get("test") else None
        for test in sorted(tests.glob("*.php")) if tests else []:   # DP-022 W7: shipped for `selftest`
            (out / "selftests" / meta["wp_slug"]).mkdir(parents=True, exist_ok=True)
            shutil.copyfile(test, out / "selftests" / meta["wp_slug"] / test.name)
    for name in ("apply-package.php", "verify-package.php"):
        shutil.copyfile(BUNDLE / "pipeline/wp" / name, out / name)
    compiled = json.loads((out / "package.json").read_text())
    return {"step": "compile", "business": business, "package": str(pkg.relative_to(REPO)),
            "defaulted": compiled.get("defaulted", []),
            "warnings": [f"{f.code} {f.where}: {f.message}" for f in package.findings + package.readiness(client_package.Phase.STAGE)
                         if f.level == "WARN"]}


def upload_step(business: str, out: Path) -> dict:
    t = target()
    dest = f"{t['deploy']}/{business}"
    ssh(t, f"rm -rf {dest} && mkdir -p {dest}", "prepare the deploy folder")
    _retry(["scp", "-r", *_opts(t, "-P"), *[str(p) for p in sorted(out.iterdir())], f"{t['user']}@{t['host']}:{dest}/"],
           "copy the compiled package")
    listing = ssh(t, f"cd {dest} && find . -type f | sort", "read back the deploy folder")
    return {"step": "upload", "dest": dest, "files": listing.split()}


def pack_stack(business: str) -> dict:
    pack_name = yaml.safe_load((package_dir(business) / "package.yaml").read_text())["pack"]
    return yaml.safe_load((BUNDLE / "packs" / pack_name / "pack.yaml").read_text())["stack"]


def backup(t: dict, business: str) -> str:
    """A database dump on the server; returns its path."""
    path = f"/home/{t['user']}/fe-sandbox-backups/{business}-{time.strftime('%Y%m%dT%H%M%SZ', time.gmtime())}.sql"
    ssh(t, f"mkdir -p /home/{t['user']}/fe-sandbox-backups", "prepare the backup folder")
    # `wp db export` needs proc_open, which this host disables; mysqldump with a mode-600 option file instead. The
    # credentials are read and used on the server only; nothing of them is printed or returned.
    w = f"wp --path={t['path']}"
    ssh(t, f'set -e; f=$(mktemp); chmod 600 "$f"; printf "[client]\\nuser=%s\\npassword=%s\\nhost=%s\\n" '
           f'"$({w} config get DB_USER)" "$({w} config get DB_PASSWORD)" "$({w} config get DB_HOST)" > "$f"; '
           f'mysqldump --defaults-extra-file="$f" --no-tablespaces "$({w} config get DB_NAME)" > {path}; rm -f "$f"; '
           f'test -s {path}', "back up the database")
    return path


def install_pinned(t: dict, kind: str, slug: str, version: str, extra: str, done: list, warnings: list) -> None:
    """The pack's pinned version; when WordPress.org no longer serves it, the latest, recorded as a warning."""
    try:
        wp(t, f"{kind} install {slug} --version={version} --force {extra}", f"install {kind} {slug}")
        done.append(f"{kind} {slug} {version}")
    except Stop as exc:
        if "find the requested" not in str(exc):
            raise
        wp(t, f"{kind} install {slug} --force {extra}", f"install {kind} {slug} (latest)")
        have = wp(t, f"{kind} get {slug} --field=version", f"read {slug}'s version").strip()
        done.append(f"{kind} {slug} {have}")
        warnings.append(f"WARN pinned {kind} {slug} {version} is not on WordPress.org; installed {have}")


def install_stack(t: dict, stack: dict, done: list, warnings: list) -> None:
    """The pack's required pinned plugins (activated) and its parent theme."""
    for plugin in stack["plugins"]:
        if plugin.get("required") and plugin.get("version"):
            install_pinned(t, "plugin", plugin["slug"], plugin["version"], "--activate", done, warnings)
    parent = stack["parent_theme"]
    install_pinned(t, "theme", parent["slug"], parent["version"], "", done, warnings)


def provision_step(business: str) -> dict:
    """The pack's stack and the kit, as the runbook lists them. Idempotent: present at the pinned version is left alone."""
    t = target()
    dest = f"{t['deploy']}/{business}"
    stack = pack_stack(business)
    done = [f"backup {backup(t, business)}"]
    warnings: list[str] = []
    install_stack(t, stack, done, warnings)
    plugins = []
    for module in modules(business):
        meta = json.loads((module / "module.yaml").read_text())
        kind = "theme" if meta["kind"] == "wordpress-theme" else "plugin"
        wp(t, f"{kind} install {dest}/kit/{meta['wp_slug']}.zip --force", f"install kit {meta['wp_slug']}")
        if kind == "theme":
            wp(t, f"theme activate {meta['wp_slug']}", f"activate {meta['wp_slug']}")
        else:
            plugins.append(meta["wp_slug"])
        done.append(f"kit {meta['wp_slug']} {meta['version']}")
    # DP-022 W7: every module's plugin in one activation, so no module runs its first init (the desk makes its pages
    # then) before the pack that configures it is active.
    if plugins:
        wp(t, "plugin activate " + " ".join(plugins), "activate the kit and pack plugins")
    return {"step": "provision", "done": done, "warnings": warnings}


def _eval(business: str, script: str, what: str, extra: str = "") -> dict:
    t = target()
    dest = f"{t['deploy']}/{business}"
    # The script's own exit status is echoed, so the full PASS/FAIL/WARN output is read whatever it returns.
    out = ssh(t, f"wp --path={t['path']} --url={t['url']} eval-file {dest}/{script} {dest}/package.json{extra} 2>&1; "
                 f"echo FX_EXIT=$?", what)
    code = int(re.search(r"FX_EXIT=(\d+)", out).group(1))
    lines = [line for line in out.splitlines() if line.split(" ", 1)[0] in ("PASS", "FAIL", "WARN", "SKIP", "PLAN")]
    counts = {k: sum(line.startswith(k + " ") for line in lines) for k in ("PASS", "FAIL", "WARN", "SKIP")}
    result = {"step": what, "exit": code, "counts": counts, "fail": [l for l in lines if l.startswith("FAIL")],
              "warn": [l for l in lines if l.startswith(("WARN", "SKIP"))]}
    if code:
        raise Stop(f"technical: {what} exited {code}; FAIL lines: {result['fail'][:20] or out[-800:]}")
    return result


def apply_step(business: str, dry: bool = False) -> dict:
    if dry:
        return _eval(business, "apply-package.php", "apply (dry run)", " dry-run")
    return _eval(business, "apply-package.php", "apply")


def verify_step(business: str) -> dict:
    result = _eval(business, "verify-package.php", "verify")
    result["site_url"] = target()["url"]
    return result


def selftest_step(business: str, only: str | None = None) -> dict:
    """DP-022 W7: run the modules' own self-tests that compile shipped (selftests/<wp_slug>/*.php), each with
    `wp eval-file`. Each prints PASS, FAIL or SKIP per check. Not part of `run`: some checks need test users or
    records a fresh site lacks. `only` limits it to one module's WordPress folder name."""
    t = target()
    dest = f"{t['deploy']}/{business}"
    listing = ssh(t, f"cd {dest} && find selftests -name '*.php' 2>/dev/null | sort", "list the shipped self-tests")
    results = []
    for rel in listing.split():
        if only and rel.split("/")[1] != only:
            continue
        out = ssh(t, f"wp --path={t['path']} --url={t['url']} eval-file {dest}/{rel} 2>&1; echo FX_EXIT=$?", f"self-test {rel}")
        lines = [line for line in out.splitlines() if line.split(" ", 1)[0] in ("PASS", "FAIL", "SKIP")]
        counts = {k: sum(line.startswith(k + " ") for line in lines) for k in ("PASS", "FAIL", "SKIP")}
        results.append({"test": rel, "counts": counts, "lines": lines})
    total = {k: sum(r["counts"][k] for r in results) for k in ("PASS", "FAIL", "SKIP")}
    return {"step": "selftest", "counts": total, "tests": results}


def run(business: str) -> dict:
    out = Path(tempfile.mkdtemp(prefix=f"fe-site-{business}-"))
    steps = [compile_step(business, out), upload_step(business, out), provision_step(business), apply_step(business),
             verify_step(business)]
    return {"business": business, "site_url": target()["url"], "steps": steps}


def run_phases(a: argparse.Namespace) -> int:
    import phases
    if a.package:
        PACKAGES[a.business] = a.package.resolve()
    receipts = a.receipts or REPO / f"delivery/{a.business}/environment/receipts"
    sandbox = phases.SandboxExecutor(BINDING.parent / "receipts")
    ctx = phases.Context(
        business=a.business,
        bindings_file=(a.bindings or REPO / f"delivery/{a.business}/environment/SYSTEMS.yaml").resolve(),
        executors={"claude-code-vps": sandbox},
        force_executor=phases.TwinExecutor() if a.executor == "twin" else None)
    try:
        receipt = phases.run_to(ctx, a.to, receipts)
    except Stop as exc:
        print(json.dumps({"status": "STOPPED", "reason": str(exc)}))
        return 1
    print(json.dumps(receipt, indent=1))
    if a.evidence:
        # W6: filed only for a DONE run that went through the sandbox's local run; never from a twin
        if receipt["status"] != "DONE" or sandbox.last is None:
            print(f"evidence not written: the run is {receipt['status']} or did not run on the local environment",
                  file=sys.stderr)
            return 2 if receipt["status"] != "DONE" else 1
        a.evidence.parent.mkdir(parents=True, exist_ok=True)
        a.evidence.write_text(json.dumps(phases.local_evidence(receipt, sandbox.last), indent=1) + "\n")
        print(f"evidence {a.evidence}", file=sys.stderr)
    return 0 if receipt["status"] == "DONE" else 2


def main(argv: list[str] | None = None) -> int:
    ap = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    ap.add_argument("step", choices=["run", "compile", "upload", "provision", "apply", "verify", "selftest"])
    ap.add_argument("--only", help="selftest: one module's WordPress folder name")
    ap.add_argument("--business", required=True)
    ap.add_argument("--out", type=Path, help="compile and upload: the compiled folder")
    ap.add_argument("--to", help="run: walk the manifest's phases up to this one (DP-022 W4, tools/phases.py)")
    ap.add_argument("--executor", choices=["twin"], help="run --to: every executor phase uses this adapter")
    ap.add_argument("--package", type=Path, help="run --to: a client package folder outside delivery/")
    ap.add_argument("--bindings", type=Path, help="run --to: the business's SYSTEMS.yaml (default delivery/<key>/environment)")
    ap.add_argument("--receipts", type=Path, help="run --to: where the lifecycle receipt goes")
    ap.add_argument("--evidence", type=Path,
                    help="run --to: on a DONE run through the local environment, file its evidence here (DP-022 W6)")
    a = ap.parse_args(argv)
    if a.step == "run" and a.to:
        return run_phases(a)
    try:
        if a.step == "run":
            result = run(a.business)
        elif a.step in ("compile", "upload"):
            if not a.out:
                raise Stop("technical: --out is required for compile and upload")
            result = (compile_step if a.step == "compile" else upload_step)(a.business, a.out)
        elif a.step == "selftest":
            result = selftest_step(a.business, a.only)
        else:
            result = {"provision": provision_step, "apply": apply_step, "verify": verify_step}[a.step](a.business)
    except Stop as exc:
        print(json.dumps({"status": "STOPPED", "reason": str(exc)}))
        return 1
    print(json.dumps({"status": "DONE", **result}, indent=1))
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
