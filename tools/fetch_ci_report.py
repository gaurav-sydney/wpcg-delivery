#!/usr/bin/env python3
"""Lift the compact acceptance report a CI job printed (compact_report.py --marker) into the evidence folder.

  python3 tools/fetch_ci_report.py <job-name> <commit> <out.json>     # needs gh
"""
import json
import re
import subprocess
import sys

REPO = "gaurav-sydney/wpcg-delivery"
name, sha, out = sys.argv[1:4]
runs = json.loads(subprocess.check_output(["gh", "api", f"repos/{REPO}/commits/{sha}/check-runs"]))["check_runs"]
job = next(r for r in runs if r["name"] == name and r["conclusion"] in ("success", "failure"))
log = subprocess.check_output(["gh", "api", f"repos/{REPO}/actions/jobs/{job['id']}/logs"], text=True)
m = re.search(r"BEGIN FRACTEDGE-EVIDENCE-REPORT\s*\n(?:\S+Z )?(\{.*\})\s*\n(?:\S+Z )?END FRACTEDGE-EVIDENCE-REPORT", log)
if not m:
    sys.exit(f"no report in job {job['id']} log")
d = json.loads(m.group(1))
d["note"] = f"CI job {name} ({job['id']}) on commit {sha[:7]}; compact copy, steps left out."
open(out, "w").write(json.dumps(d, indent=1) + "\n")
print(f"wrote {out}: {d['verdict']} {d['summary']}")
