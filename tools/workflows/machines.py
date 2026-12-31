"""workflows.yaml to one XState v5 machine for each workflow, as plain JSON: machines/<id>.machine.json. Nothing about the map is typed here."""
import json
from pathlib import Path
import yaml
HERE = Path(__file__).resolve().parent
D = next(d for d in (HERE.parent, HERE.parents[1] / "design/community-ops/workflows") if (d / "workflows.yaml").exists())
M = yaml.safe_load((D / "workflows.yaml").read_text())
(D / "machines").mkdir(exist_ok=True)
for w in M["workflows"]:
    states = {"none": {"meta": {"label": "New"}, "on": {}}}
    for s in w["states"]:
        states[s["id"]] = {"meta": {k: s[k] for k in ("label", "phase", "standing") } | {"end": bool(s.get("end"))}, "on": {}}
    for m in w["moves"]:
        meta = {"label": m["label"], "by": m["by"], "standing": m["standing"]}
        for a in m["from"]:
            if not m.get("to"): t = {"meta": meta}                       # stays: an event with no target
            elif len(m["to"]) == 1: t = {"target": m["to"][0], "meta": meta}
            else:
                n = len(m["to"]); assert len(m["when"]) == n, (w["id"], m["id"])
                t = [{"target": x, "guard": c, "meta": meta} for x, c in zip(m["to"], m["when"]) if x != a]
            states[a]["on"][m["id"]] = t
    for s in states.values():
        if not s["on"]:
            del s["on"]
            if s["meta"].get("end"): s["type"] = "final"
    (D / f"machines/{w['id']}.machine.json").write_text(json.dumps({"id": w["id"], "initial": "none", "states": states}, indent=1, ensure_ascii=False) + "\n")
    print(w["id"], len(states) - 1, "states", len(w["moves"]), "moves")
