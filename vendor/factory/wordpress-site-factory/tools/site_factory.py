#!/usr/bin/env python3
"""Validate the WordPress site factory's own descriptors (DP-022 W1).

    python3 capabilities/experience/wordpress-site-factory/tools/site_factory.py validate
    python3 .../site_factory.py validate --pipeline <deploy-pipeline.yaml> --manifest <site-factory.yaml>
    python3 .../site_factory.py validate-binding <SYSTEMS.yaml> [--phase <phase>]     (DP-022 W2)
    python3 .../site_factory.py validate-site-request <request.yaml> --kind create|remove --binding <SYSTEMS.yaml>  (W3B)

Loads design/site-factory.yaml, every industry pack under packs/ and design/deploy-pipeline.yaml through the typed
contracts in contracts/site_factory_contracts.py, then checks the rules that span files: a pipeline stage names a phase
the manifest declares, and every pack on disk is the one the manifest lists. Prints SITE_FACTORY_VALID or one line
per problem and SITE_FACTORY_INVALID. `validate` also loads the binding template (design/SYSTEMS.template.yaml).

validate-binding loads a business's environment bindings through SiteEnvironmentBindings: a secret value is refused (a
binding holds secret references only), and each binding must hold the settings its environment names in the manifest.
With --phase, the environment that phase reads must have a binding. Prints ENVIRONMENT_BINDING_VALID or one line per
problem and ENVIRONMENT_BINDING_INVALID. Read only: it writes nothing and needs no WordPress.
"""
from __future__ import annotations

import argparse
import sys
from pathlib import Path

import yaml
from pydantic import BaseModel, ValidationError

BUNDLE = Path(__file__).resolve().parents[1]
sys.path.insert(0, str(BUNDLE / "contracts"))
from site_factory_contracts import (DeployPipeline, IndustryPack, SiteEnvironmentBindings, SiteFactory,  # noqa: E402
                                    SiteRequest, binding_problems, cross_check, site_request_problems)

MANIFEST = BUNDLE / "design" / "site-factory.yaml"
PIPELINE = BUNDLE / "design" / "deploy-pipeline.yaml"
BINDING_TEMPLATE = BUNDLE / "design" / "SYSTEMS.template.yaml"


def load(path: Path, model: type[BaseModel], problems: list[str]):
    """The file through its model, or None with each validation error as a problem naming the file."""
    try:
        return model.model_validate(yaml.safe_load(path.read_text()))
    except FileNotFoundError:
        problems.append(f"{rel(path)}: missing")
    except yaml.YAMLError as exc:
        problems.append(f"{rel(path)}: not YAML: {str(exc).splitlines()[0]}")
    except ValidationError as exc:
        for e in exc.errors():
            where = ".".join(str(p) for p in e["loc"]) or "(file)"
            problems.append(f"{rel(path)}: {where}: {e['msg']}")
    return None


def rel(path: Path) -> str:
    try:
        return path.resolve().relative_to(BUNDLE).as_posix()
    except ValueError:
        return str(path)


def validate(manifest_path: Path, pipeline_path: Path) -> tuple[list[str], str]:
    problems: list[str] = []
    manifest = load(manifest_path, SiteFactory, problems)
    pipeline = load(pipeline_path, DeployPipeline, problems)
    packs_on_disk = sorted(rel(p) for p in (BUNDLE / "packs").glob("*/pack.yaml"))
    packs = {}
    if manifest is not None:
        for ref in manifest.packs:
            path = BUNDLE / ref.source
            if path.is_file():
                pack = load(path, IndustryPack, problems)
                if pack is not None:
                    packs[ref.id] = pack
    if manifest is not None and pipeline is not None:
        # a pack whose file exists but failed its model has its errors above; don't report it missing as well
        invalid = {f"pack {r.id}: {r.source} is missing" for r in manifest.packs
                   if r.id not in packs and (BUNDLE / r.source).is_file()}
        problems += [p for p in cross_check(manifest, packs, pipeline, packs_on_disk) if p not in invalid]
    if manifest is not None:
        problems += validate_binding(manifest_path, BINDING_TEMPLATE)
    summary = (f"manifest={manifest.factory_id if manifest else '-'} phases={len(manifest.phases) if manifest else 0} "
               f"packs={len(packs)} stages={len(pipeline.stages) if pipeline else 0}")
    return problems, summary


def validate_binding(manifest_path: Path, binding_path: Path, phase: str | None = None) -> list[str]:
    problems: list[str] = []
    manifest = load(manifest_path, SiteFactory, problems)
    doc = load(binding_path, SiteEnvironmentBindings, problems)
    if manifest is not None and doc is not None:
        problems += [f"{rel(binding_path)}: {p}" for p in binding_problems(manifest, doc, phase)]
    return problems


def validate_site_request(request_path: Path, kind: str, binding_path: Path, environment: str = "local") -> list[str]:
    """W3B: the request through SiteRequest, then admitted against the sandbox binding. A remove request must name a
    site in the result of a create request beside it (a site the factory created)."""
    problems: list[str] = []
    request = load(request_path, SiteRequest, problems)
    doc = load(binding_path, SiteEnvironmentBindings, problems)
    if request is None or doc is None:
        return problems
    created = set()
    for other in sorted(request_path.parent.glob("*.yaml")):
        prior = load(other, SiteRequest, [])
        if prior is not None and prior.kind == "create" and prior.result is not None:
            created.add(prior.result.domain)
    return [f"{rel(request_path)}: {p}" for p in site_request_problems(request, kind, doc.binding(environment), created)]


def main(argv: list[str] | None = None) -> int:
    ap = argparse.ArgumentParser(description=__doc__.split("\n\n")[0])
    sub = ap.add_subparsers(dest="cmd", required=True)
    v = sub.add_parser("validate", help="load the manifest, every pack and the pipeline through the contracts")
    v.add_argument("--manifest", type=Path, default=MANIFEST)
    v.add_argument("--pipeline", type=Path, default=PIPELINE)
    b = sub.add_parser("validate-binding", help="load a business's SYSTEMS.yaml bindings; check them against the manifest")
    b.add_argument("binding", type=Path)
    b.add_argument("--phase", help="the phase about to run: the environment it reads must have a binding")
    b.add_argument("--manifest", type=Path, default=MANIFEST)
    r = sub.add_parser("validate-site-request", help="load a sandbox site request; admit it against the sandbox binding")
    r.add_argument("request", type=Path)
    r.add_argument("--kind", choices=["create", "remove"], required=True)
    r.add_argument("--binding", type=Path, required=True, help="the business's SYSTEMS.yaml holding the sandbox binding")
    r.add_argument("--environment", default="local")
    a = ap.parse_args(argv)
    if a.cmd == "validate-site-request":
        problems = validate_site_request(a.request, a.kind, a.binding, a.environment)
        for p in problems:
            print(f"ERROR {p}")
        print(f"SITE_REQUEST_{'REFUSED' if problems else 'ADMITTED'}: {rel(a.request)} kind={a.kind}"
              + (f" problems={len(problems)}" if problems else ""))
        return 1 if problems else 0
    if a.cmd == "validate-binding":
        problems = validate_binding(a.manifest, a.binding, a.phase)
        for p in problems:
            print(f"ERROR {p}")
        print(f"ENVIRONMENT_BINDING_{'INVALID' if problems else 'VALID'}: {rel(a.binding)}"
              + (f" problems={len(problems)}" if problems else ""))
        return 1 if problems else 0
    problems, summary = validate(a.manifest, a.pipeline)
    for p in problems:
        print(f"ERROR {p}")
    print(f"SITE_FACTORY_{'INVALID' if problems else 'VALID'}: {summary}" + (f" problems={len(problems)}" if problems else ""))
    return 1 if problems else 0


if __name__ == "__main__":
    raise SystemExit(main())
