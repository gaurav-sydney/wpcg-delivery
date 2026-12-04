"""Write the JSON schemas of the client package and site factory contracts to contracts/schemas/. `--check` fails if
any is out of date."""
from __future__ import annotations

import json
from pathlib import Path
import sys

HERE = Path(__file__).resolve().parent
sys.path.insert(0, str(HERE))
from client_package_contracts import MODELS as PACKAGE_MODELS  # noqa: E402
from site_factory_contracts import MODELS as FACTORY_MODELS  # noqa: E402  (DP-022 W1)

MODELS = PACKAGE_MODELS + FACTORY_MODELS
OUT = HERE / "schemas"


def rendered() -> dict[str, str]:
    return {f"{m.__name__}.schema.json": json.dumps(m.model_json_schema(), indent=2, sort_keys=True) + "\n" for m in MODELS}


def main(argv: list[str]) -> int:
    want = rendered()
    if "--check" in argv:
        stale = sorted(n for n, text in want.items() if not (OUT / n).is_file() or (OUT / n).read_text() != text)
        extra = sorted(p.name for p in OUT.glob("*.schema.json") if p.name not in want)
        if stale or extra:
            print(f"CLIENT_PACKAGE_SCHEMAS_STALE: regenerate with python3 {Path(__file__).name}: {stale + extra}")
            return 1
        print(f"CLIENT_PACKAGE_SCHEMAS_CURRENT: {len(want)}")
        return 0
    OUT.mkdir(exist_ok=True)
    for n, text in want.items():
        (OUT / n).write_text(text)
    print(f"wrote {len(want)} schemas to {OUT}")
    return 0


if __name__ == "__main__":
    raise SystemExit(main(sys.argv[1:]))
