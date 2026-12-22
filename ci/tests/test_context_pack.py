"""AC-C3: the lane's context pack is in the repo, complete, and holds secret names only, never values."""
import pathlib
import re
import subprocess
import sys

import yaml

REPO = pathlib.Path(__file__).resolve().parents[2]
sys.path.insert(0, str(REPO / "ci"))

import secret_scan  # noqa: E402

PACK = ["context/README.md", "context/runbooks/DEPLOY.md", "context/environments.yaml", "context/secrets.md",
        "context/skills/wpcg-lane/SKILL.md"]   # AC-C3 names .claude/skills/: see the note at the top of that file


def test_ac_c3_pack_files_exist():
    missing = [p for p in PACK if not (REPO / p).is_file()]
    assert not missing, missing


def test_ac_c3_secret_scan_over_the_pack_finds_no_values():
    assert secret_scan.scan([REPO / "context"]) == []
    r = subprocess.run([sys.executable, str(REPO / "ci/secret_scan.py"), "context"], cwd=REPO)
    assert r.returncode == 0


def test_ac_c3_secret_scan_catches_planted_values(tmp_path):
    # Built at run time so no secret-shaped literal sits in the repo.
    planted = {
        "gh.md": "token: " + "ghp_" + "A1b2C3d4E5f6G7h8I9j0K1l2M3n4O5p6Q7r8",
        "key.txt": "-----BEGIN " + "OPENSSH PRIVATE KEY-----\nabc\n",
        "env.md": "WP_WPCG_STAGING_APP_PASSWORD=" + "abcd efgh ijkl mnop qrst uvwx",
        "stripe.yaml": "key: " + "sk_" + "test_" + "51Habcdefghijklmnopqrstuvwx",
        "openai.md": "sk-" + "proj-" + "abcdefghijklmnopqrstuvwxyz0123456789",
    }
    for name, text in planted.items():
        (tmp_path / name).write_text(text)
    found = {f.path.name for f in secret_scan.scan([tmp_path])}
    assert found == set(planted), found
    r = subprocess.run([sys.executable, str(REPO / "ci/secret_scan.py"), str(tmp_path)], capture_output=True)
    assert r.returncode == 1


def test_ac_c3_names_and_placeholders_are_not_values(tmp_path):
    (tmp_path / "ok.md").write_text(
        "HOSTINGER_SSH_KEY (GitHub environment secret)\nWP_WPCG_STAGING_APP_PASSWORD=<in Hostinger hPanel>\n"
        "password: ${{ secrets.X }}\nkey: \"$HOSTINGER_SSH_KEY\"\n")
    assert secret_scan.scan([tmp_path]) == []


def test_ac_c3_every_secret_the_repo_uses_is_documented():
    doc = (REPO / "context/secrets.md").read_text()
    used = set()
    for wf in [*(REPO / ".github/workflows").glob("*.yml"), *(REPO / "deploy/ci").glob("*.yml")]:
        used |= set(re.findall(r"secrets\.([A-Z0-9_]+)", wf.read_text()))
    envs = yaml.safe_load((REPO / "context/environments.yaml").read_text())
    for env in envs["environments"].values():
        used |= set(env.get("secrets", []))
    used.discard("GITHUB_TOKEN")
    missing = sorted(s for s in used if s not in doc)
    assert not missing, f"context/secrets.md does not name {missing}"
    for name in used:
        row = next(l for l in doc.splitlines() if name in l and l.startswith("|"))
        assert row.count("|") >= 5, f"{name}: needs name, used by, where it lives"


def test_ac_c3_runbook_commands_exist():
    runbook = (REPO / "context/runbooks/DEPLOY.md").read_text()
    for rel in ["deploy/release.sh", "deploy/wpdeploy.py", "ci/run_tests.py"]:
        assert rel in runbook, f"DEPLOY.md never mentions {rel}"
        assert (REPO / rel).is_file()
    for section in ["## Deploy to staging", "## Verify", "## Roll back", "## Deploy to prod"]:
        assert section in runbook


def test_ac_c3_index_links_resolve():
    index = (REPO / "context/README.md").read_text()
    for link in re.findall(r"\]\(([^)#]+)\)", index):
        if "://" in link:
            continue
        assert (REPO / "context" / link).resolve().exists(), link
