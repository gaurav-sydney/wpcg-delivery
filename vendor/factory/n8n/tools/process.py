#!/usr/bin/env python3
"""n8n by script (DP-032), the verbs of factory/windmill/tools/process.py.

    python3 factory/n8n/tools/process.py validate    <name>.contract.yaml
    python3 factory/n8n/tools/process.py deploy-test <name>.contract.yaml [--live]   validate, deploy, publish, probe
    python3 factory/n8n/tools/process.py probe       <name>.contract.yaml [--live]
    python3 factory/n8n/tools/process.py capture     <workflow name> <out.workflow.json> --live
    python3 factory/n8n/tools/process.py all         [--live]                         validate every subflow found

Without --live everything runs on the n8n twin. Prints one JSON line of evidence per subflow.
"""
from __future__ import annotations

import argparse
import json
import sys
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parent))
import n8n_lib  # noqa: E402


def main(argv: list[str] | None = None) -> int:
    ap = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    ap.add_argument("verb", choices=["validate", "deploy-test", "probe", "capture", "all"])
    ap.add_argument("target", nargs="?")
    ap.add_argument("out", nargs="?", type=Path)
    ap.add_argument("--live", action="store_true")
    a = ap.parse_args(argv)
    if a.verb == "capture":
        if not (a.target and a.out and a.live):
            ap.error("capture needs <workflow name> <out file> --live")
        print(json.dumps({"captured": str(n8n_lib.capture(a.target, n8n_lib.client(True), a.out))}))
        return 0
    targets = n8n_lib.find_subflows() if a.verb == "all" else [Path(a.target)]
    failed = 0
    for path in targets:
        sub = n8n_lib.load(path)
        if a.verb in ("validate", "all"):
            problems = n8n_lib.validate(sub)
            print(json.dumps({"subflow": sub.name, "valid": not problems, "problems": problems}))
            failed += bool(problems)
        elif a.verb == "probe":
            print(json.dumps(n8n_lib.probe(sub, live=a.live)))
        else:
            evidence = n8n_lib.deploy(sub, n8n_lib.client(a.live))
            evidence["probe"] = n8n_lib.probe(sub, live=a.live)["answer"]
            print(json.dumps(evidence))
    return 1 if failed else 0


if __name__ == "__main__":
    raise SystemExit(main())
