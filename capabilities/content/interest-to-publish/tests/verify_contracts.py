#!/usr/bin/env python3
"""AC-O12 (#51, F-109): every message across the connector boundary fits its typed contract.

    python3 verify_contracts.py                       the mock mails, their recorded readings, and each reading's expect block
    python3 verify_contracts.py --decisions FILE      also a list of submission.decided/1 messages (the twin's connector passes them)
    python3 verify_contracts.py --readings FILE       the eval: judge other readings ({"01": {...}, ...}) against each mail's expect

The expect block is what must be true of any good reading of that mail, so it also judges a model's readings, not only the
recorded ones. It says what must be there and what must be left out (nothing guessed).
"""
from __future__ import annotations

import argparse
import json
import sys
from pathlib import Path

from jsonschema import Draft202012Validator

HERE = Path(__file__).resolve().parents[1]
MAIL = HERE.parents[2] / "design/community-ops/mock/mail"
schema = {n: Draft202012Validator(json.loads((HERE / f"contracts/{n}.schema.json").read_text()))
          for n in ("mail-received", "offer-reading", "submission-decided", "booking-attached")}


def errors(kind: str, doc) -> list[str]:
    return [f"{'/'.join(map(str, e.path)) or 'top'}: {e.message[:140]}" for e in schema[kind].iter_errors(doc)]


def judge(reading: dict, expect: dict) -> list[str]:
    """Differences between a reading and what must be true of it."""
    out, a = [], reading.get("answers", {})
    val = lambda k: (a.get(k) or {}).get("value")
    for k in ("is_offer", "type"):
        if k in expect and reading.get(k) != expect[k]:
            out.append(f"{k} is {reading.get(k)!r}, expected {expect[k]!r}")
    if "date" in expect and val("date") != expect["date"]:
        out.append(f"date is {val('date')!r}, expected {expect['date']}")
    if "date_options" in expect and ((a.get("date") or {}).get("options") != expect["date_options"] or val("date")):
        out.append(f"date options are {a.get('date')}, expected a choice of {expect['date_options']}")
    if "sessions" in expect and len(val("sessions") or []) != expect["sessions"]:
        out.append(f"{len(val('sessions') or [])} sessions, expected {expect['sessions']}")
    if "registration_mode" in expect and (val("registration") or {}).get("mode") != expect["registration_mode"]:
        out.append(f"registration is {val('registration')}, expected {expect['registration_mode']}")
    unconfirmed = {k for k, v in a.items() if v.get("confirmed") is False}
    for k in expect.get("unconfirmed", []):
        if k not in unconfirmed:
            out.append(f"{k} should be unconfirmed")
    for k in unconfirmed - set(expect.get("unconfirmed", [])) - {"date"}:
        out.append(f"{k} is marked unconfirmed, but the mail settles it")
    for k in expect.get("absent", []):
        if k in a:
            out.append(f"{k} was filled in, but the mail doesn't say it: {a[k]}")
    return out


ap = argparse.ArgumentParser()
ap.add_argument("--decisions", type=Path)
ap.add_argument("--readings", type=Path)
args = ap.parse_args()
findings: list[str] = []
files = sorted(MAIL.glob("*.json"))
other = json.loads(args.readings.read_text()) if args.readings else None
for f in files:
    m = json.loads(f.read_text())
    findings += [f"{f.name} mail: {e}" for e in errors("mail-received", m["mail"])]
    reading = other.get(f.name[:2]) if other is not None else m["reading"]
    if reading is None:
        findings.append(f"{f.name}: no reading given")
        continue
    bad = [f"{f.name} reading: {e}" for e in errors("offer-reading", reading)] + [f"{f.name} reading: {e}" for e in judge(reading, m["expect"])]
    findings += bad
    if other is not None:
        print(f"{'FAIL' if bad else 'PASS'} {f.name}")
n = 0
if args.decisions:
    for d in json.loads(args.decisions.read_text()):
        n += 1
        findings += [f"decision {d.get('submission_id')}: {e}" for e in errors("submission-decided", d)]
        if "booking_link" in d.get("wants", []) and "bookings" not in d:
            findings.append(f"decision {d.get('submission_id')}: wants a booking link but carries no booking")
for x in findings:
    print("FINDING", x)
print(f"contracts: {len(findings)} finding(s); {len(files)} mails, {n} decisions")
sys.exit(1 if findings else 0)
