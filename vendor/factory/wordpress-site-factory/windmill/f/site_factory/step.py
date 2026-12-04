# extra_requirements:
# annotated-types==0.8.0
# pydantic==2.14.2
# pydantic-core==2.50.2
# pyyaml==6.0.3
# typing-extensions==4.16.0
# typing-inspection==0.4.4
"""One step of f/site_factory/build_site (FE-106): check out the commit and run the site factory's own lifecycle.py
for that step. No second copy of the logic lives here. A STOPPED result fails the step with its reason (access,
unreachable or technical), so the run resumes from this step once the cause is fixed."""
import json
import os
import subprocess
import sys
import tempfile

import wmill
from f.adlc.checks import checkout

LIFECYCLE = "capabilities/experience/wordpress-site-factory/tools/lifecycle.py"


def run(repo: str, env: dict, *args: str) -> dict:
    p = subprocess.run([sys.executable, LIFECYCLE, *args], cwd=repo, env=env, capture_output=True, text=True, timeout=1800)
    try:
        result = json.loads(p.stdout)
    except ValueError:
        raise RuntimeError(f"technical: lifecycle.py {args[0]} printed no result (exit {p.returncode}): "
                           f"{(p.stdout + p.stderr)[-1500:]}") from None
    if result.get("status") != "DONE":
        raise RuntimeError(result.get("reason") or json.dumps(result))
    return result


def main(commit: str, business: str = "wpsc", step: str = "build"):
    key = wmill.get_variable("f/site_factory/sandbox_ssh_key")
    if not key:
        raise RuntimeError("access: Windmill variable f/site_factory/sandbox_ssh_key is empty")
    with tempfile.TemporaryDirectory() as repo, tempfile.TemporaryDirectory() as home:
        checkout(commit, repo, wmill.get_variable("f/adlc/github_token"))
        # The job's own environment (its PYTHONPATH carries the requirements), minus Windmill's token.
        env = {k: v for k, v in os.environ.items() if k != "WM_TOKEN"} | {"HOME": home, "FE_SANDBOX_SSH_KEY": key}
        if step == "build":   # compile and upload share one folder, so they are one step
            out = os.path.join(home, "compiled")
            compiled = run(repo, env, "compile", "--business", business, "--out", out)
            uploaded = run(repo, env, "upload", "--business", business, "--out", out)
            return {"commit": commit, "compile": compiled, "upload": uploaded}
        return {"commit": commit, **run(repo, env, step, "--business", business)}
