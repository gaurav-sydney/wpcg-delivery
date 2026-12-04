"""The site factory's lifecycle walked phase by phase (DP-022 W4).

`lifecycle.py run --business <key> --to <phase>` walks the manifest's phases in order (design/site-factory.yaml
`phases`) through one Phase port, stopping at the first REFUSED. Each phase returns a StageResult
(model/stage_contract.py). Repository phases run here: intake validates the client package, build compiles it.
Executor-owned work goes through the Executor port, whose adapters are the sandbox (W3's local environment run over
ssh) and a twin. A missing input, binding or executor is a REFUSED that names it. One lifecycle receipt per run.
"""
from __future__ import annotations

import json
import sys
import tempfile
import time
from dataclasses import dataclass, field
from pathlib import Path
from typing import Callable, Protocol

import yaml

BUNDLE = Path(__file__).resolve().parents[1]
sys.path.insert(0, str(BUNDLE / "tools"))
sys.path.insert(0, str(BUNDLE / "pipeline/local"))
import client_package  # noqa: E402
import lifecycle  # noqa: E402
from lifecycle import Stop  # noqa: E402

sys.path.insert(0, str(lifecycle.REPO))
from model.stage_contract import StageResult  # noqa: E402

MANIFEST = BUNDLE / "design/site-factory.yaml"


def manifest_phases() -> list[dict]:
    return yaml.safe_load(MANIFEST.read_text())["phases"]


def done(phase: str, artefact: str, evidence: list[str]) -> StageResult:
    return StageResult(stage=phase.upper(), status="DONE", artefact_ref=artefact, evidence=tuple(evidence) or ("ok",))


def refused(phase: str, reason: str) -> StageResult:
    return StageResult(stage=phase.upper(), status="REFUSED", reason=reason)


# ---- the Executor port and its adapters
class Executor(Protocol):
    name: str

    def preflight(self, env: str, binding: dict) -> list[str]: ...
    def self_test(self, business: str) -> list[str]: ...
    def deploy(self, business: str, env: str, binding: dict, out: Path) -> list[str]: ...


class SandboxExecutor:
    """The factory's sandbox over ssh: reaches only the `local` environment (W3)."""
    name = "claude-code-vps"

    def __init__(self, receipts: Path):
        self.receipts = receipts
        self.last: dict | None = None   # the last local run's receipt (W6 files it as the business's evidence)

    def _local_only(self, env: str) -> None:
        if env != "local":
            raise Stop(f"access: the sandbox executor reaches only the local environment, not {env}")

    def preflight(self, env: str, binding: dict) -> list[str]:
        self._local_only(env)
        t = lifecycle.target()
        # Access, not the site's health: read without loading its theme or plugins, so a broken module left by an
        # earlier run doesn't refuse the run that would reset it (DP-022 W7 slice 3d).
        version = lifecycle.wp(t, "core version --skip-plugins --skip-themes", "read the WordPress version").strip()
        plugins = lifecycle.wp(t, "plugin list --fields=name,version,status --format=csv --skip-plugins --skip-themes",
                               "read the plugins")
        return [f"wordpress {version}", f"plugins {len(plugins.splitlines()) - 1}", f"site {t['url']}"]

    def self_test(self, business: str) -> list[str]:
        import local_environment
        receipt = local_environment.run(business, self.receipts)
        self.last = receipt
        if receipt["verdict"] != "PASS":
            raise Stop(f"technical: local self-test failed: {receipt['failure']} (receipt {receipt['receipt']})")
        return [f"receipt {receipt['receipt']}", f"package sha256 {receipt['package_sha256']}"]

    def deploy(self, business: str, env: str, binding: dict, out: Path) -> list[str]:
        self._local_only(env)
        return [json.dumps(s) for s in (lifecycle.upload_step(business, out), lifecycle.provision_step(business),
                                        lifecycle.apply_step(business), lifecycle.verify_step(business))]


@dataclass
class TwinExecutor:
    """Records what it was asked and answers as a healthy site would."""
    name: str = "twin"
    calls: list[str] = field(default_factory=list)

    def preflight(self, env: str, binding: dict) -> list[str]:
        self.calls.append(f"preflight {env}")
        return [f"twin preflight {env}"]

    def self_test(self, business: str) -> list[str]:
        self.calls.append(f"self_test {business}")
        return [f"twin self-test {business}: 0 FAIL"]

    def deploy(self, business: str, env: str, binding: dict, out: Path) -> list[str]:
        self.calls.append(f"deploy {business} {env}")
        return [f"twin deploy {business} to {env}: 0 FAIL"]


# ---- the run's context and the Phase port
@dataclass
class Context:
    business: str
    bindings_file: Path                      # the business's SYSTEMS.yaml (staging, production)
    executors: dict[str, Executor]           # by the name a binding's settings.executor gives
    force_executor: Executor | None = None   # --executor twin: every executor phase uses it
    out: Path = field(default_factory=lambda: Path(tempfile.mkdtemp(prefix="fe-lifecycle-")))
    compiled: bool = False

    def binding(self, env: str) -> tuple[dict | None, str]:
        source = lifecycle.BINDING if env == "local" else self.bindings_file
        if not source.is_file():
            return None, f"no {env} binding: {source} does not exist"
        for b in yaml.safe_load(source.read_text()).get("bindings", []):
            if b.get("environment_id") == env:
                return b, ""
        return None, f"no {env} binding in {source}"

    def executor(self, env: str) -> tuple[Executor | None, dict | None, str]:
        binding, why = self.binding(env)
        if binding is None:
            return None, None, why
        if self.force_executor:
            return self.force_executor, binding, ""
        name = binding.get("settings", {}).get("executor")
        if not name:
            return None, binding, f"the {env} binding names no executor"
        if name not in self.executors:
            return None, binding, f"no executor adapter for {name!r} (the {env} binding's executor)"
        return self.executors[name], binding, ""


class Phase(Protocol):
    id: str

    def run(self, ctx: Context) -> StageResult: ...


def _guarded(phase: str, body: Callable[[], StageResult]) -> StageResult:
    try:
        return body()
    except Stop as exc:
        return refused(phase, str(exc))


@dataclass
class Preflight:
    id: str = "preflight"

    def run(self, ctx: Context) -> StageResult:
        executor, binding, why = ctx.executor("local")
        if executor is None:
            return refused(self.id, why)
        return _guarded(self.id, lambda: done(self.id, f"executor {executor.name} on local",
                                               executor.preflight("local", binding)))


@dataclass
class Intake:
    id: str = "intake"

    def run(self, ctx: Context) -> StageResult:
        try:
            pkg = lifecycle.package_dir(ctx.business)
        except Stop as exc:
            return refused(self.id, f"missing input: {exc}")
        package = client_package.Package(pkg)
        errors = [f"{f.code} {f.where}: {f.message}" for f in package.findings if f.level == "ERROR"]
        if errors:
            return refused(self.id, "the client package is invalid: " + "; ".join(errors[:10]))
        warns = [f"WARN {f.code} {f.where}: {f.message}" for f in package.readiness(client_package.Phase.INTAKE)]
        return done(self.id, str(pkg), ["package valid", *warns])


@dataclass
class Build:
    id: str = "build"

    def run(self, ctx: Context) -> StageResult:
        def body() -> StageResult:
            compiled = lifecycle.compile_step(ctx.business, ctx.out)
            ctx.compiled = True
            executor, _, why = ctx.executor("local")
            if executor is None:
                return refused(self.id, why)
            return done(self.id, str(ctx.out), [f"compiled {len(compiled['defaulted'])} defaulted",
                                                *executor.self_test(ctx.business)])
        return _guarded(self.id, body)


@dataclass
class Deploy:
    """stage and promote: the executor bound to the phase's environment installs and verifies the package."""
    id: str
    environment: str

    def run(self, ctx: Context) -> StageResult:
        if not ctx.compiled:
            return refused(self.id, "missing input: no compiled package (build did not run)")
        executor, binding, why = ctx.executor(self.environment)
        if executor is None:
            return refused(self.id, why)
        return _guarded(self.id, lambda: done(self.id, f"{self.environment} via {executor.name}",
                                               executor.deploy(ctx.business, self.environment, binding, ctx.out)))


@dataclass
class Visual:
    """QA's phase: no adapter yet, so it refuses and names what is missing."""
    id: str = "visual"

    def run(self, ctx: Context) -> StageResult:
        return refused(self.id, "no QA executor bound for the visual phase (screenshots and the visual diff)")


def phase_handlers() -> list[Phase]:
    """One handler per manifest phase, in manifest order; a manifest phase without a handler is an error."""
    known: dict[str, Callable[[dict], Phase]] = {
        "preflight": lambda p: Preflight(),
        "intake": lambda p: Intake(),
        "build": lambda p: Build(),
        "stage": lambda p: Deploy("stage", p.get("environment", "staging")),
        "visual": lambda p: Visual(),
        "promote": lambda p: Deploy("promote", p.get("environment", "production")),
    }
    out = []
    for p in manifest_phases():
        if p["id"] not in known:
            raise Stop(f"technical: the manifest's phase {p['id']!r} has no handler in phases.py")
        out.append(known[p["id"]](p))
    return out


def local_evidence(lifecycle_receipt: dict, local: dict) -> dict:
    """DP-022 W6: what a business files as proof that it reproduces on the local environment."""
    rel = lambda p: str(Path(p).resolve().relative_to(lifecycle.REPO)) if Path(p).is_absolute() else str(p)  # noqa: E731
    return {"kind": "lifecycle-local", "story": "DP-022 W6", "at": lifecycle_receipt["at"],
            "business": lifecycle_receipt["business"], "environment": local["environment"],
            "status": lifecycle_receipt["status"], "verdict": local["verdict"], "counts": local["counts"],
            "package_sha256": local["package_sha256"], "kit_modules": local["kit_modules"],
            "site_url": local["site_url"], "lifecycle_receipt": rel(lifecycle_receipt["receipt"]),
            "local_receipt": rel(local["receipt"])}


def run_to(ctx: Context, to: str, receipts: Path) -> dict:
    handlers = phase_handlers()
    ids = [h.id for h in handlers]
    if to not in ids:
        raise Stop(f"technical: unknown phase {to!r}; the manifest's phases are {ids}")
    results = []
    for h in handlers[: ids.index(to) + 1]:
        result = h.run(ctx)
        results.append({"phase": h.id, **result.model_dump(mode="json")})
        if result.status == "REFUSED":
            break
    status = "DONE" if results[-1]["status"] == "DONE" and results[-1]["phase"] == to else "REFUSED"
    receipt = {"kind": "lifecycle-run", "story": "DP-022 W4",
               "at": time.strftime("%Y-%m-%dT%H:%M:%SZ", time.gmtime()), "business": ctx.business, "to": to,
               "status": status, "phases": results}
    receipts.mkdir(parents=True, exist_ok=True)
    path = receipts / f"{time.strftime('%Y%m%dT%H%M%SZ', time.gmtime())}-lifecycle-{ctx.business}-to-{to}.json"
    path.write_text(json.dumps(receipt, indent=1) + "\n")
    receipt["receipt"] = str(path)
    return receipt
