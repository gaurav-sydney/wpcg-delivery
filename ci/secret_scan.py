#!/usr/bin/env python3
"""Fail if a secret value is committed. Names are fine; values are not (lane rule: names only in files).

  python3 ci/secret_scan.py <path> [<path> ...]      exit 1 and list path:line:rule for each finding (never the value)

Looks for private keys, GitHub/Stripe/OpenAI/Anthropic/AWS/Slack tokens, WordPress application passwords, and
NAME=value assignments where NAME says password/secret/token/key and the value is a literal, not a placeholder
(<...>, $VAR, ${{ secrets.X }}, ***). vendor/, .git/ and node_modules/ are skipped. A line holding a value that is
public on purpose can carry the marker 'secret-scan: allow'.
"""
from __future__ import annotations

import dataclasses
import math
import pathlib
import re
import sys

SKIP_DIRS = {".git", "node_modules", "vendor", "__pycache__", "dist", ".pytest_cache"}
MAX_BYTES = 2_000_000
RULES = [
    ("private-key", re.compile(r"-----BEGIN [A-Z ]*PRIVATE KEY-----")),
    ("github-token", re.compile(r"\b(gh[pousr]_[A-Za-z0-9]{30,}|github_pat_[A-Za-z0-9_]{40,})\b")),
    ("stripe-key", re.compile(r"\b[sr]k_(test|live)_[A-Za-z0-9]{16,}\b")),
    ("llm-api-key", re.compile(r"\bsk-(proj-|ant-[a-z0-9]+-)?[A-Za-z0-9_\-]{30,}")),
    ("aws-key", re.compile(r"\bAKIA[0-9A-Z]{16}\b")),
    ("slack-token", re.compile(r"\bxox[abprs]-[A-Za-z0-9-]{10,}|hooks\.slack\.com/services/T[A-Z0-9]+/B[A-Z0-9]+/[A-Za-z0-9]+")),
    ("wp-app-password", re.compile(r"(?i)(password|pass|pwd)[\"']?\s*[:=]\s*[\"']?[A-Za-z0-9]{4}( [A-Za-z0-9]{4}){5}\b")),
]
ASSIGN = re.compile(
    r"(?i)\b([A-Z0-9_]*(PASSWORD|PASSWD|SECRET|TOKEN|API_?KEY|PRIVATE_KEY|ACCESS_KEY)[A-Z0-9_]*)[\"']?\s*[:=]\s*"
    r"[\"']?([^\s\"'#,;)]{12,})")
NOT_A_SECRET_NAME = re.compile(r"(?i)(_URL|_URI|_HELP\w*|_REF|_NAME|_VARIABLE|_PATH|_ID|_FILE|^max_tokens|^input_tokens|"
                               r"^output_tokens|^tokens)$")
LITERAL = re.compile(r"^[A-Za-z0-9+=_\-]{16,}$")
PLACEHOLDER = re.compile(r"^(<.*|\$.*|\{\{.*|\*+.*|x{4,}.*|redacted.*|example.*|changeme.*|demo[-_].*|fake[-_].*|dummy[-_].*|none|null|true|false|"
                         r"secrets\..*|env\..*|os\.environ.*|getenv.*|process\.env.*|.*\(.*|.*\[.*|.*\.\.\..*|"
                         r"[A-Z][A-Z0-9_]+)$", re.I)


@dataclasses.dataclass(frozen=True)
class Finding:
    path: pathlib.Path
    line: int
    rule: str

    def __str__(self) -> str:
        return f"{self.path}:{self.line}: {self.rule}"


def _files(paths):
    for p in paths:
        p = pathlib.Path(p)
        if p.is_file():
            yield p
            continue
        for f in sorted(p.rglob("*")):
            if f.is_file() and not (set(f.relative_to(p).parts[:-1]) & SKIP_DIRS):
                yield f


def _entropy(s: str) -> float:
    return -sum(s.count(c) / len(s) * math.log2(s.count(c) / len(s)) for c in set(s))


def scan_text(text: str):
    for i, line in enumerate(text.splitlines(), 1):
        if "secret-scan: allow" in line:
            continue
        for rule, rx in RULES:
            if rx.search(line):
                yield i, rule
                break
        else:
            for m in ASSIGN.finditer(line):
                name, value = m.group(1), m.group(3)
                if NOT_A_SECRET_NAME.search(name) or PLACEHOLDER.match(value) or not LITERAL.match(value):
                    continue
                if re.search(r"[0-9]", value) and re.search(r"[A-Za-z]", value) and _entropy(value) >= 3.0:
                    yield i, "assigned-secret"
                    break


def scan(paths) -> list[Finding]:
    out = []
    for f in _files(paths):
        try:
            if f.stat().st_size > MAX_BYTES:
                continue
            data = f.read_bytes()
        except OSError:
            continue
        if b"\0" in data[:4096]:
            continue
        for line, rule in scan_text(data.decode("utf-8", "replace")):
            out.append(Finding(f, line, rule))
    return out


def main(argv) -> int:
    findings = scan(argv or ["."])
    for f in findings:
        print(f"SECRET VALUE? {f}")
    print(f"secret scan: {len(findings)} findings" if findings else "secret scan: no secret values found")
    return 1 if findings else 0


if __name__ == "__main__":
    sys.exit(main(sys.argv[1:]))
