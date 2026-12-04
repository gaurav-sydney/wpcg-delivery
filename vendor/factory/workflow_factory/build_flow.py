"""The workflow factory's one step (FE-106): write a Windmill flow from a process design work package (DP-023 X6).

    python3 factory/workflow_factory/build_flow.py <work-package.yaml> [--deploy]

The work package names the business and the capability. Its capability bundle holds `process.yaml`, an
ExecutableProcess (model/process.py, DP-031 D1) with content PMO owns: the Windmill workspace and path, the inputs, and
the steps. This core loads and validates the process, builds the flow's input schema, and asks the step-kind registry
(`kinds/`, one file per kind, DP-031 D2) for each step's module. It names no kind: adding one is adding a file there.

Without --deploy it prints the flow JSON. With --deploy it writes the two step scripts and the flow to Windmill through
the factory CLI's Windmill login, replacing what is at the path, and prints the path.
"""
from __future__ import annotations

import argparse
import json
import sys
from pathlib import Path

import yaml

REPO = Path(__file__).resolve().parents[2]
sys.path.insert(0, str(REPO))
sys.path.insert(0, str(Path(__file__).resolve().parent))
import kinds  # noqa: E402
from model.process import ExecutableProcess  # noqa: E402

SCRIPTS = Path(__file__).resolve().parent / "windmill/f/workflow_factory"
JSON_SCHEMA = "https://json-schema.org/draft/2020-12/schema"


def load(work_package: Path) -> tuple[dict, dict]:
    wp = yaml.safe_load(work_package.read_text())
    cap = wp["capability"]
    bundle = REPO / "delivery" / wp["business"] / "capabilities" / cap["domain"] / cap["capability_id"]
    process = bundle / "process.yaml"
    if not process.is_file():
        raise SystemExit(f"technical: no process.yaml in {bundle.relative_to(REPO)}")
    data = yaml.safe_load(process.read_text())
    try:
        ExecutableProcess.model_validate(data)
    except ValueError as exc:
        raise SystemExit(f"technical: {process.relative_to(REPO)} is not an ExecutableProcess: {exc}")
    return wp, data


def module(step: dict) -> dict:
    out = {"id": step["step_id"], "summary": step.get("summary") or step["step_id"], **kinds.build(step)}
    if step.get("retry"):
        out["retry"] = {"constant": {"attempts": int(step["retry"]), "seconds": 20}}
    return out


def flow(wp: dict, process: dict) -> dict:
    props = {name: {"type": spec} if isinstance(spec, str) else spec for name, spec in (process.get("inputs") or {}).items()}
    return {
        "path": process["windmill_path"],
        "summary": process.get("summary") or wp["title"],
        "description": f"Written by the workflow factory from work package {wp['work_package']} (FE-106). Outcome: {wp['outcome']}",
        "schema": {"$schema": JSON_SCHEMA, "type": "object", "properties": props, "order": list(props),
                   "required": [n for n, s in props.items() if s.get("required", True) and "default" not in s]},
        "value": {"modules": [module(s) for s in process["steps"]]},
    }


def deploy(process: dict, definition: dict) -> str:
    sys.path.insert(0, str(REPO / "tools/cli"))
    from factory_cli import specs
    from factory_cli.clients import ApiError, Windmill
    wm = Windmill(specs.load_settings("vps-dev"))
    wm.workspace = process["workspace"]
    for folder in {"workflow_factory", definition["path"].split("/")[1]}:
        try:
            wm.call("POST", "/folders/create", {"name": folder})
        except ApiError:
            pass
    for name in ("call_n8n", "repo_json"):
        path = f"f/workflow_factory/{name}"
        body = {"path": path, "summary": f"Workflow factory: {name}", "description": "FE-106", "language": "python3",
                "content": (SCRIPTS / f"{name}.py").read_text()}
        try:
            body["parent_hash"] = wm.call("GET", f"/scripts/get/p/{path}")["hash"]
        except ApiError:
            pass
        wm.call("POST", "/scripts/create", body)
    path = definition["path"]
    try:
        wm.call("GET", f"/flows/get/{path}")
        wm.call("POST", f"/flows/update/{path}", definition)
    except ApiError:
        wm.call("POST", "/flows/create", definition)
    return f"{process['workspace']}/{path}"


def main(argv: list[str] | None = None) -> int:
    ap = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    ap.add_argument("work_package", type=Path)
    ap.add_argument("--deploy", action="store_true")
    a = ap.parse_args(argv)
    wp, process = load(a.work_package)
    definition = flow(wp, process)
    if a.deploy:
        print(f"deployed {deploy(process, definition)}")
    else:
        print(json.dumps(definition, indent=1))
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
