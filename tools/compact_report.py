#!/usr/bin/env python3
"""Make a compact copy of an acceptance-kit result file for the evidence folder (steps and noise left out).

  python3 tools/compact_report.py <lean.json> [--note TEXT] [--out FILE] [--marker]
--marker prints it between BEGIN/END lines so tools/fetch_ci_report.py can lift it from a CI job log
(artifact downloads are not reachable from every workspace).
"""
import json
import sys

MARK = "FRACTEDGE-EVIDENCE-REPORT"


def compact(d: dict, note: str | None) -> dict:
    for k in ("layers", "composition", "browser", "base_url"):
        d.pop(k, None)
    if note:
        d["note"] = note
    d["scenarios"] = [{k: v for k, v in dict(name=s["name"], layer=s["layer"], kind=s["kind"], acs=s["acs"],
                                              status=s["status"], reason=s.get("reason") or None).items() if v is not None}
                      for s in d["scenarios"]]
    return d


if __name__ == "__main__":
    a = sys.argv[1:]
    note = a[a.index("--note") + 1] if "--note" in a else None
    d = compact(json.load(open(a[0])), note)
    text = json.dumps(d, indent=1)
    if "--out" in a:
        open(a[a.index("--out") + 1], "w").write(text + "\n")
    elif "--marker" in a:
        print(f"BEGIN {MARK}\n{json.dumps(d)}\nEND {MARK}")
    else:
        print(text)
