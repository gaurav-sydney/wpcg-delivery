#!/usr/bin/env python3
"""Deploy WPCG's WordPress units from a deploy tag, verify, and roll back by redeploying the previous tag (AC-C2).

The deploy workflow (.github/workflows/deploy.yml) runs this; so can a delivery session for staging. It needs only
this repo, the SSH variables in context/environments.yaml (hosting.ssh_env), node 22 and python 3.12.

  python3 deploy/wpdeploy.py resolve  --tag deploy/staging/<id>            env, commit and previous tag (checks prod is on main)
  python3 deploy/wpdeploy.py deploy   --tag deploy/staging/<id> [--dry-run] [--zip <built zip>] [--source <dir>] [--rollback]
  python3 deploy/wpdeploy.py verify   --tag deploy/staging/<id>
  python3 deploy/wpdeploy.py rollback --tag deploy/staging/<id> [--only-if-changed <marker>]   redeploy the tag before it
  python3 deploy/wpdeploy.py status   --env staging                       what the host says is deployed

Tags are made by deploy/release.sh. A deploy tag is pushed before anything changes; the deploy is the tag.
Prod only runs inside the wpcg-prod GitHub environment job (Gaurav approves); everywhere else it is refused.
"""
from __future__ import annotations

import argparse
import dataclasses
import json
import os
import pathlib
import re
import shlex
import subprocess
import sys
import tempfile
import time
import urllib.request

import yaml

REPO = pathlib.Path(__file__).resolve().parents[1]
ENVIRONMENTS = REPO / "context/environments.yaml"
REMOTE = REPO / "deploy/remote/deploy-plugin.sh"
TAG_RX = re.compile(r"^(?:refs/tags/)?deploy/(staging|prod)/([A-Za-z0-9._-]+)$")


class DeployError(Exception):
    pass


@dataclasses.dataclass(frozen=True)
class Env:
    name: str
    github_environment: str
    tag_prefix: str
    host: str
    url: str
    wp_path: str
    state_dir: str
    backup_dir: str
    keep_backups: int
    licensed_plugins: tuple


@dataclasses.dataclass(frozen=True)
class Unit:
    slug: str
    source: str
    version_file: str
    build: str
    dist: str
    post_deploy: tuple
    verify: dict


def _config(path=ENVIRONMENTS) -> dict:
    return yaml.safe_load(pathlib.Path(path).read_text())


def load_environments(path=ENVIRONMENTS) -> dict[str, Env]:
    out = {}
    for name, e in _config(path)["environments"].items():
        out[name] = Env(name, e["github_environment"], e["tag_prefix"], e["host"], e["url"].rstrip("/"), e["wp_path"],
                        e["state_dir"], e["backup_dir"], int(e.get("keep_backups", 10)), tuple(e.get("licensed_plugins", [])))
    return out


def load_units(path=ENVIRONMENTS) -> list[Unit]:
    return [Unit(u["slug"], u["source"], u["version_file"], u["build"], u["dist"], tuple(u.get("post_deploy", [])),
                 u.get("verify", {})) for u in _config(path)["units"]]


def parse_tag(tag: str) -> str:
    m = TAG_RX.match(tag or "")
    if not m:
        raise DeployError(f"{tag!r} is not a deploy tag: use deploy/staging/<id> or deploy/prod/<id>")
    return m.group(1)


def short_tag(tag: str) -> str:
    return tag.removeprefix("refs/tags/")


def previous_tag(tags_oldest_first: list[str], tag: str) -> str | None:
    tag = short_tag(tag)
    prefix = tag.rsplit("/", 1)[0] + "/"
    same = [t for t in tags_oldest_first if t.startswith(prefix)]
    if tag in same:
        i = same.index(tag)
        return same[i - 1] if i > 0 else None
    return same[-1] if same else None


def version_tuple(v: str) -> tuple:
    return tuple(int(x) if x.isdigit() else x for x in re.split(r"[.\-+]", v))


def check_version(new: str, running: str, rollback: bool) -> None:
    if running in ("", "none") or rollback:
        return
    if version_tuple(new) < version_tuple(running):
        raise DeployError(f"{new} is a downgrade from {running}: roll back with 'wpdeploy.py rollback' instead")


def check_not_licensed(slug: str, env: Env) -> None:
    if slug in env.licensed_plugins:
        raise DeployError(f"{slug} is a licensed (paid) plugin: deploys never install it on {env.name}")


def check_may_deploy(target: Env, tag: str, env=None) -> None:
    """env: the process environment (os.environ by default)."""
    env = os.environ if env is None else env
    tag_env = parse_tag(tag)
    if tag_env != target.name:
        raise DeployError(f"tag {tag} is for {tag_env}, not {target.name}")
    if target.name == "prod" and not (env.get("GITHUB_ACTIONS") == "true"
                                      and env.get("WPCG_DEPLOY_ENVIRONMENT") == target.github_environment):
        raise DeployError("prod deploys run only in the wpcg-prod GitHub environment job, after Gaurav approves; "
                          "push a deploy/prod/<id> tag on a main commit with deploy/release.sh prod")


def tag_on_origin(tag: str) -> bool:
    try:
        return bool(_git("ls-remote", "--tags", "origin", "refs/tags/" + short_tag(tag)))
    except subprocess.CalledProcessError:
        return False


def check_pushed(target: Env, tag: str, on_origin: bool, rehearsal: bool) -> None:
    """The deploy is the tag: it must be on GitHub before anything changes. Only a staging rehearsal (a delivery
    session proving the scripts when it cannot push tags) may use a local tag, and its id must say rehearsal-."""
    if on_origin:
        return
    if not rehearsal:
        raise DeployError(f"{short_tag(tag)} is not on origin: push the tag first (deploy/release.sh); the deploy is the tag")
    if target.name == "prod":
        raise DeployError("no rehearsals on prod")
    if not short_tag(tag).split("/", 2)[2].startswith("rehearsal-"):
        raise DeployError("a rehearsal tag must be named deploy/staging/rehearsal-<id>")


def verified_tag_name(staging_tag: str) -> str:
    return "verified/staging/" + short_tag(staging_tag).split("/", 2)[2]


def check_verified_on_staging(commit: str, tags_at_commit: list[str]) -> None:
    """Production gate: the same commit passed a staging deploy and verify (CI tags it verified/staging/<id>)."""
    if not any(t.startswith("verified/staging/") for t in tags_at_commit):
        raise DeployError(f"{commit[:7]} was never verified on staging (no verified/staging/* tag on it): "
                          "deploy it to staging first")


def unit_version(unit: Unit, source: pathlib.Path) -> str:
    m = re.search(r"^\s*\*\s*Version:\s*(\S+)", (source / unit.version_file).read_text(), re.M)
    if not m:
        raise DeployError(f"no Version: header in {unit.version_file}")
    return m.group(1)


def remote_script() -> str:
    return REMOTE.read_text()


def remote_args(env: Env, tag: str, commit: str, slug: str, version: str, zip_path: str, rollback: bool,
                post_deploy=()) -> list[str]:
    return [env.name, env.host, env.wp_path, slug, version, zip_path, short_tag(tag), commit, env.state_dir,
            env.backup_dir, str(env.keep_backups), "1" if rollback else "0", *post_deploy]


def _git(*args, cwd=REPO) -> str:
    return subprocess.run(["git", *args], cwd=cwd, check=True, capture_output=True, text=True).stdout.strip()


def deploy_tags() -> list[str]:
    """Every deploy tag, oldest first (by the tag's creation time)."""
    try:
        out = _git("tag", "--list", "deploy/*", "--sort=creatordate")
    except (subprocess.CalledProcessError, FileNotFoundError):   # not a git checkout (an exported tree): no tags
        return []
    return [t for t in out.splitlines() if TAG_RX.match(t)]


def tag_commit(tag: str) -> str | None:
    try:
        return _git("rev-parse", "--verify", "--quiet", short_tag(tag) + "^{commit}")
    except subprocess.CalledProcessError:
        return None


# ---- SSH ---------------------------------------------------------------------------------------------------------

def _ssh_base(scp=False) -> list[str]:
    missing = [v for v in ("HSSH_USER", "HSSH_HOST", "HSSH_PORT", "HSSH_KEY") if not os.environ.get(v)]
    if missing:
        raise DeployError(f"{', '.join(missing)} not set. On the VPS: set -a; . ~/.config/agentic-web-lab/hostinger.env; "
                          "set +a. In CI: the GitHub environment secrets HOSTINGER_SSH_* (context/secrets.md).")
    port_flag = "-P" if scp else "-p"
    return ["-o", "BatchMode=yes", "-o", "ConnectTimeout=30", "-o", "StrictHostKeyChecking=yes",
            "-o", f"UserKnownHostsFile={REPO / 'deploy/known_hosts'}", "-o", "IdentitiesOnly=yes",
            "-i", os.path.expanduser(os.environ["HSSH_KEY"]), port_flag, os.environ["HSSH_PORT"]]


def _target() -> str:
    return f"{os.environ['HSSH_USER']}@{os.environ['HSSH_HOST']}"


def ssh(command: str, stdin: str | None = None, check=True) -> subprocess.CompletedProcess:
    for attempt in range(3):   # the shared host sometimes drops a connection (22 Dec 2026); retry the connection only
        r = subprocess.run(["ssh", *_ssh_base(), _target(), command], input=stdin, text=True, capture_output=True)
        if r.returncode != 255:
            break
        time.sleep(10 * (attempt + 1))
    if check and r.returncode != 0:
        raise DeployError(f"ssh {command.split()[0]} failed ({r.returncode}): {r.stdout[-2000:]}{r.stderr[-2000:]}")
    return r


def scp(local: pathlib.Path, remote: str) -> None:
    subprocess.run(["scp", "-q", *_ssh_base(scp=True), str(local), f"{_target()}:{remote}"], check=True)


# ---- commands ----------------------------------------------------------------------------------------------------

def resolve(tag: str) -> dict:
    env_name = parse_tag(tag)
    commit = tag_commit(tag)
    if env_name == "prod":
        if not commit:
            raise DeployError(f"{tag} does not exist")
        try:
            _git("merge-base", "--is-ancestor", commit, "origin/main")
        except subprocess.CalledProcessError:
            raise DeployError(f"{tag} ({commit[:7]}) is not on main: prod deploys only merged commits") from None
        check_verified_on_staging(commit, _git("tag", "--points-at", commit).splitlines())
    env = load_environments()[env_name]
    return {"env": env_name, "github_environment": env.github_environment, "url": env.url, "tag": short_tag(tag),
            "commit": commit or "", "previous": previous_tag(deploy_tags(), tag) or ""}


def build(unit: Unit, source: pathlib.Path, run) -> pathlib.Path:
    version = unit_version(unit, source)
    try:
        run(["bash", str(source / unit.build)], check=True)
    except subprocess.CalledProcessError as e:
        raise DeployError(f"build failed ({unit.build}, exit {e.returncode}): nothing on the site changed") from None
    z = source / unit.dist / f"{unit.slug}-{version}.zip"
    if not z.is_file():
        raise DeployError(f"build did not write {z}")
    return z


def deploy(tag: str, *, source: pathlib.Path, zip_path: str | None, dry_run: bool, rollback: bool,
           changed_marker: str | None, run=subprocess.run, rehearsal: bool = False) -> int:
    env = load_environments()[parse_tag(tag)]
    check_may_deploy(env, tag)
    commit = tag_commit(tag) or ""
    if not dry_run and not commit:
        raise DeployError(f"{tag} does not exist: push the tag first (deploy/release.sh); the deploy is the tag")
    if not dry_run:
        check_pushed(env, tag, tag_on_origin(tag), rehearsal)
    if not dry_run and zip_path is None and _git("rev-parse", "HEAD", cwd=source) != commit:
        raise DeployError(f"{source} is not at {tag} ({commit[:7]}): check the tag out there, or pass --source")
    same_env = [t for t in deploy_tags() if t.startswith(env.tag_prefix)]
    if not rollback and same_env and short_tag(tag) in same_env and short_tag(tag) != same_env[-1]:
        rollback = True   # redeploying an earlier tag is a rollback: an older version is expected
        print(f"{short_tag(tag)} is not the newest {env.name} tag ({same_env[-1]}): treated as a rollback")
    for unit in load_units():
        check_not_licensed(unit.slug, env)
        version = unit_version(unit, source)
        steps = [
            f"guard: refuse unless {env.wp_path} is {env.host} ({env.name})",
            f"version: {unit.slug} {version}; refuse a downgrade" + (" (rollback: allowed)" if rollback else ""),
            f"backup: DB dump and the current {unit.slug} to ~/{env.backup_dir}/<time>-<tag>/ with SHA256SUMS",
            f"install: wp plugin install {unit.slug}-{version}.zip --force --activate",
            *[f"post-deploy: wp {c}" for c in unit.post_deploy],
            "caches: LiteSpeed purge, object cache flush (allowed to fail with a note)",
            f"record: ~/{env.state_dir}/current.json and history.jsonl",
            f"verify: WP-CLI version and record; {env.url}/ loads {unit.verify.get('page_contains', '').format(version=version)}",
            "rollback if verify fails: redeploy the previous deploy tag (wpdeploy.py rollback)",
        ]
        print(f"{'DRY RUN: ' if dry_run else ''}deploy {tag} ({commit[:12] or 'tag not created yet'}) to {env.name} {env.url}")
        for i, s in enumerate(steps, 1):
            print(f"  {i}. {s}")
        if dry_run:
            continue
        z = pathlib.Path(zip_path) if zip_path else build(unit, source, run)
        remote_zip = f"{env.state_dir}/incoming-{unit.slug}-{version}-{commit[:12]}.zip"
        ssh(f"mkdir -p {shlex.quote(env.state_dir)} && chmod 700 {shlex.quote(env.state_dir)}")
        scp(z, remote_zip)
        args = remote_args(env, tag, commit, unit.slug, version, f"$HOME/{remote_zip}", rollback, unit.post_deploy)
        cmd = "bash -s -- " + " ".join(shlex.quote(a) if not a.startswith("$HOME/") else '"$HOME/' + a[6:] + '"' for a in args)
        r = ssh(cmd, stdin=remote_script(), check=False)
        print(r.stdout, end="")
        print(r.stderr, end="", file=sys.stderr)
        if "WPDEPLOY CHANGING" in r.stdout and changed_marker:
            pathlib.Path(changed_marker).write_text(tag + "\n")
        if r.returncode != 0 or "WPDEPLOY DONE" not in r.stdout:
            raise DeployError(f"deploy of {unit.slug} to {env.name} failed (exit {r.returncode})")
    return 0


def _http(url: str) -> tuple[int, str, str]:
    req = urllib.request.Request(url, headers={"User-Agent": "wpcg-deploy-verify/1", "Cache-Control": "no-cache"})
    try:
        with urllib.request.urlopen(req, timeout=60) as resp:
            return resp.status, resp.headers.get("Content-Type", ""), resp.read().decode("utf-8", "replace")
    except urllib.error.HTTPError as e:
        return e.code, e.headers.get("Content-Type", ""), ""


def verify(tag: str, source: pathlib.Path, attempts: int = 4) -> int:
    env = load_environments()[parse_tag(tag)]
    failures = []
    for unit in load_units():
        version = unit_version(unit, source)
        checks = []
        r = ssh(f"wp --path=\"$HOME/{env.wp_path}\" plugin get {shlex.quote(unit.slug)} --fields=version,status --format=json; "
                f"echo; cat \"$HOME/{env.state_dir}/current.json\"", check=False)
        lines = [l for l in r.stdout.splitlines() if l.strip().startswith("{")]
        info = json.loads(lines[0]) if lines else {}
        rec = json.loads(lines[1]) if len(lines) > 1 else {}
        checks.append((f"{unit.slug} version on the site is {version}", info.get("version") == version, info.get("version")))
        checks.append((f"{unit.slug} is active", info.get("status") == "active", info.get("status")))
        checks.append(("the host records this tag as deployed", rec.get("tag") == short_tag(tag), rec.get("tag")))
        want = unit.verify.get("page_contains", "").format(version=version)
        for attempt in range(attempts):   # page caches settle after the purge
            code, _, body = _http(f"{env.url}/?wpcg-verify={int(time.time())}")
            if code == 200 and want in body:
                break
            time.sleep(15)
        checks.append((f"{env.url}/ returns 200 and loads {want}", code == 200 and want in body, f"HTTP {code}"))
        if unit.verify.get("get_json"):
            code, ctype, body = _http(env.url + unit.verify["get_json"])
            try:
                ok = code == 200 and isinstance(json.loads(body), dict)
            except ValueError:
                ok = False
            checks.append((f"{unit.verify['get_json']} is JSON", ok, f"HTTP {code} {ctype}"))
        for name, ok, seen in checks:
            print(f"{'PASS' if ok else 'FAIL'} {name}: {seen}")
            if not ok:
                failures.append(name)
    print(f"verify {tag}: " + ("ALL PASS" if not failures else f"{len(failures)} FAILED"))
    return 1 if failures else 0


def rollback(tag: str, only_if_changed: str | None, run=subprocess.run, rehearsal: bool = False) -> int:
    if only_if_changed and not pathlib.Path(only_if_changed).exists():
        print(f"nothing on the site changed for {tag}: nothing to roll back")
        return 0
    prev = previous_tag(deploy_tags(), tag)
    if not prev:
        raise DeployError(f"no deploy tag before {tag} in {parse_tag(tag)}: restore by hand from the backup "
                          "(context/runbooks/DEPLOY.md, 'Restore from a backup')")
    print(f"rolling back {parse_tag(tag)}: redeploying {prev} (the tag before {short_tag(tag)})")
    with tempfile.TemporaryDirectory(prefix="wpcg-rollback-") as tmp:
        wt = pathlib.Path(tmp) / "src"
        _git("worktree", "add", "--detach", str(wt), prev)
        try:
            deploy(prev, source=wt, zip_path=None, dry_run=False, rollback=True, changed_marker=None, run=run,
                   rehearsal=rehearsal)
            return verify(prev, wt)
        finally:
            _git("worktree", "remove", "--force", str(wt))


def status(env_name: str) -> int:
    env = load_environments()[env_name]
    r = ssh(f"cat \"$HOME/{env.state_dir}/current.json\" 2>/dev/null || echo '{{}}'; tail -n 5 \"$HOME/{env.state_dir}/history.jsonl\" 2>/dev/null", check=False)
    print(r.stdout, end="")
    return 0


def main(argv=None, runner=subprocess.run) -> int:
    run = runner
    ap = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    sub = ap.add_subparsers(dest="cmd", required=True)
    for name in ("resolve", "deploy", "verify", "rollback"):
        p = sub.add_parser(name)
        p.add_argument("--tag", required=True)
        p.add_argument("--source", default=str(REPO), help="checkout to build from (default: this repo)")
    sub.choices["resolve"].add_argument("--github-output", action="store_true")
    d = sub.choices["deploy"]
    d.add_argument("--dry-run", action="store_true")
    d.add_argument("--zip")
    d.add_argument("--rollback", action="store_true", help="allow an older version (redeploying an earlier tag)")
    d.add_argument("--changed-marker", help="file written once the site starts changing (CI uses it for rollback)")
    sub.choices["rollback"].add_argument("--only-if-changed", help="marker file from deploy --changed-marker")
    for name in ("deploy", "rollback"):
        sub.choices[name].add_argument("--rehearsal", action="store_true",
                                       help="staging only: allow a local deploy/staging/rehearsal-<id> tag (not pushed)")
    s = sub.add_parser("status")
    s.add_argument("--env", required=True, choices=["staging", "prod"])
    a = ap.parse_args(argv)
    try:
        if a.cmd == "resolve":
            out = resolve(a.tag)
            for k, v in out.items():
                print(f"{k}={v}")
            if a.github_output and os.environ.get("GITHUB_OUTPUT"):
                with open(os.environ["GITHUB_OUTPUT"], "a") as f:
                    f.writelines(f"{k}={v}\n" for k, v in out.items())
            return 0
        if a.cmd == "deploy":
            return deploy(a.tag, source=pathlib.Path(a.source).resolve(), zip_path=a.zip, dry_run=a.dry_run,
                          rollback=a.rollback, changed_marker=a.changed_marker, run=run, rehearsal=a.rehearsal)
        if a.cmd == "verify":
            return verify(a.tag, pathlib.Path(a.source).resolve())
        if a.cmd == "rollback":
            return rollback(a.tag, a.only_if_changed, run=run, rehearsal=a.rehearsal)
        return status(a.env)
    except DeployError as e:
        print(f"wpdeploy: {e}", file=sys.stderr)
        return 1


if __name__ == "__main__":
    sys.exit(main())
