"""AC-WF4: the machines and the PRD page of WPCG's core workflows come out the same when they are generated again (#148)."""
import subprocess, sys
from pathlib import Path
ROOT = Path(__file__).resolve().parents[2]
MADE = [*sorted((ROOT / "design/community-ops/workflows/machines").glob("*.json")), ROOT / "specs/community-ops/WORKFLOWS.md"]

def test_workflows_regenerate_the_same():
    before = {p: p.read_bytes() for p in MADE}
    try:
        for s in ("machines.py", "build.py"):
            subprocess.run([sys.executable, str(ROOT / "tools/workflows" / s)], check=True, capture_output=True)
        changed = [p.name for p in MADE if p.read_bytes() != before[p]]
    finally:
        for p, b in before.items(): p.write_bytes(b)
    assert len(MADE) == 6 and not changed, f"made by hand or out of date: {changed}"
