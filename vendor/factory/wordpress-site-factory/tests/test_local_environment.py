"""DP-022 W3: the local environment run on the sandbox, against the bundle's fixture package.

The ssh layer is faked (lifecycle._retry), so the order of remote steps, the guard and the receipt are checked without
a network. The live run is one smoke test, skipped with its reason unless FE_W3_LIVE=1 and the sandbox binding is
PROVEN (the loop's settings refuse ssh until W3A's settings change lands).
"""
from __future__ import annotations

import json
import os
import sys
from pathlib import Path

import pytest
import yaml

BUNDLE = Path(__file__).resolve().parents[1]
sys.path.insert(0, str(BUNDLE / "pipeline/local"))
sys.path.insert(0, str(BUNDLE / "tools"))
import lifecycle  # noqa: E402
import local_environment as le  # noqa: E402

SANDBOX = lifecycle.REPO / "delivery/fractedge/environment/SYSTEMS.yaml"
FIXTURE_PACKAGE = BUNDLE / "tests/fixtures/example-site/client"
VERIFY = "eval-file /home/u140733743/fe-deploy/example-site/verify-package.php"


class FakeHost:
    def __init__(self, fail_on: str | None = None, verify_fail: bool = False):
        self.commands: list[str] = []
        self.fail_on = fail_on
        self.verify_fail = verify_fail

    def __call__(self, cmd: list[str], what: str, attempts: int = 3) -> str:
        line = " ".join(cmd)
        self.commands.append(line)
        if self.fail_on and self.fail_on in line:
            raise lifecycle.Stop(f"technical: {what} exited 1: fake failure")
        if "core version" in line:
            return "6.8.1\n"
        if "--field=version" in line:
            return "1.0\n"
        if "find . -type f" in line:
            return "./package.json\n"
        if "verify-package.php" in line:
            return ("FAIL page home\n" if self.verify_fail else "PASS page home\n") + "FX_EXIT=0\n"
        if "eval-file" in line:
            return "PLAN create home\nFX_EXIT=0\n" if "dry-run" in line else "PASS page home\nFX_EXIT=0\n"
        return ""

    def index(self, needle: str, start: int = 0) -> int:
        return next(i for i, c in enumerate(self.commands) if i >= start and needle in c)


@pytest.fixture
def host(monkeypatch, tmp_path):
    key = tmp_path / "key"
    key.write_text("not a key")
    monkeypatch.setenv("FE_SANDBOX_SSH_KEY", str(key))
    fake = FakeHost()
    monkeypatch.setattr(lifecycle, "_retry", fake)
    monkeypatch.setattr(lifecycle, "BINDING", SANDBOX)
    monkeypatch.setitem(lifecycle.PACKAGES, "example-site", FIXTURE_PACKAGE)
    return fake


def test_refuses_a_binding_that_is_not_the_sandbox(tmp_path, capsys, monkeypatch):
    monkeypatch.setattr(lifecycle, "BINDING", lifecycle.BINDING)  # main() rebinds it; restore it for later tests
    fixture = BUNDLE / "tests/fixtures/environment-binding.yaml"
    assert le.main(["--business", "example-site", "--binding", str(fixture), "--plan"]) == 2
    assert json.loads(capsys.readouterr().out)["status"] == "REFUSED"
    doc = yaml.safe_load(SANDBOX.read_text())
    doc["bindings"][0]["system_id"] = "hermes-live-site"
    other = tmp_path / "SYSTEMS.yaml"
    other.write_text(yaml.safe_dump(doc))
    assert "not the sandbox" in le.sandbox_refusal(other)
    doc["bindings"][0]["system_id"] = "fractedge-sandbox-x"
    doc["bindings"][0]["state"] = "DOCUMENTED"
    other.write_text(yaml.safe_dump(doc))
    assert "not PROVEN" in le.sandbox_refusal(other)


def test_plan_changes_nothing(host, capsys):
    assert le.main(["--business", "example-site", "--package", str(FIXTURE_PACKAGE), "--plan"]) == 0
    assert json.loads(capsys.readouterr().out)["status"] == "PLAN"
    assert host.commands == []


def test_run_order_receipt_and_reset_after(host, tmp_path):
    receipt = le.run("example-site", tmp_path)
    assert receipt["verdict"] == "PASS", receipt["lines"]
    c = host
    backup = c.index("mysqldump")
    assert backup < c.index("site empty"), "backup before the reset"
    assert c.index("plugin install wp-club-manager --version=2.4.0") > c.index("site empty")
    dry = c.index("apply-package.php /home/u140733743/fe-deploy/example-site/package.json dry-run")
    real = c.index("apply-package.php /home/u140733743/fe-deploy/example-site/package.json 2>&1")
    verify = c.index(VERIFY)
    assert c.index("site empty") < c.index("scp") < dry < real < verify
    assert c.index("site empty", verify) > verify, "reset again after verify"
    saved = json.loads(Path(receipt["receipt"]).read_text())
    assert len(saved["package_sha256"]) == 64
    assert saved["site_url"] == "https://aquamarine-starling-280851.hostingersite.com"
    assert saved["story"] == "DP-022 W3"


def test_failure_skips_the_rest_and_still_resets(host, tmp_path):
    host.fail_on = "package.json 2>&1"  # the real apply
    receipt = le.run("example-site", tmp_path)
    assert receipt["verdict"] == "FAIL"
    assert any(l.startswith("FAIL apply:") for l in receipt["lines"])
    assert "SKIP verify: an earlier step failed" in receipt["lines"]
    assert "PASS reset (after)" in receipt["lines"]
    assert not any(VERIFY in c for c in host.commands)


def test_a_verify_fail_line_fails_the_run(host, tmp_path):
    host.verify_fail = True
    assert le.run("example-site", tmp_path)["verdict"] == "FAIL"


def test_reset_removes_unpinned_folders_without_wp_delete(host, monkeypatch):
    """The host disables proc_open, which `wp plugin|theme delete` needs (W6's first live run, 20 Nov 2026)."""
    root = "/home/u140733743/domains/aquamarine-starling-280851.hostingersite.com/public_html/wp-content"
    answers = {"plugin list --fields=name,status": ("name,status\nwp-club-manager,inactive\nhostinger-reach,inactive\n"
                                                    "hostinger-preview-domain,must-use\n"),
               "plugin path hostinger-reach --dir": f"{root}/plugins/hostinger-reach\n"}
    base = FakeHost.__call__

    def call(self, cmd, what, attempts=3):
        line = " ".join(cmd)
        for needle, out in answers.items():
            if needle in line:
                self.commands.append(line)
                return out
        return base(self, cmd, what, attempts)

    monkeypatch.setattr(FakeHost, "__call__", call)
    t = lifecycle.target()
    assert le.remove_unpinned(t, "plugin", ["wp-club-manager"]) == ["hostinger-reach"]
    assert any(f"rm -rf -- '{root}/plugins/hostinger-reach'" in c for c in host.commands)
    assert not any(" delete " in c for c in host.commands), "never wp plugin delete"
    answers["plugin path hostinger-reach --dir"] = "/home/u140733743\n"
    with pytest.raises(lifecycle.Stop, match="not under"):
        le.remove_unpinned(t, "plugin", ["wp-club-manager"])


def test_the_reset_does_not_load_the_site_s_own_theme_or_plugins(host, tmp_path):
    """DP-022 W7 slice 3d: a child theme with a fatal error, left by one run, stopped the next run's reset (and its
    preflight) with "Cannot redeclare". The reset is how a run recovers, so until the parent theme is active and the
    plugins are off, its wp calls skip the site's code."""
    le.run("example-site", tmp_path)
    c = host.commands
    first_install = host.index("plugin install")
    for needle in ("core version", "site empty", "plugin deactivate --all", "theme activate kadence"):
        line = c[host.index(needle)]
        assert host.index(needle) < first_install, f"{needle} runs before the stack is installed"
        assert "--skip-plugins --skip-themes" in line, f"{needle} loads the site's code: {line}"
    import phases
    phases.SandboxExecutor(tmp_path).preflight("local", {})
    assert all("--skip-plugins --skip-themes" in l for l in c[-2:]), "the preflight reads without loading the site"


# ---- DP-022 W7: the pack's modules, one activation, shipped self-tests
def test_the_pack_modules_install_after_the_kit(host):
    names = [p.name for p in lifecycle.modules("example-site")]
    assert names[:3] == ["base", "content", "desk"] and names[3:] == ["sports-club"]
    assert {"fx-content", "fx-desk", "fx-sports-club"} <= set(le.kit_modules("example-site"))


def test_provision_activates_every_plugin_in_one_call_after_all_installs(host):
    lifecycle.provision_step("example-site")
    installs = [i for i, c in enumerate(host.commands) if "/kit/" in c and ".zip --force" in c]
    activate = host.index("plugin activate fx-content fx-desk fx-sports-club")
    assert len(installs) == 4 and max(installs) < activate
    assert not any("/kit/" in c and "--activate" in c for c in host.commands), "no module activates on its own"


def test_compile_ships_each_module_s_self_tests(host, tmp_path):
    out = tmp_path / "out"
    lifecycle.compile_step("example-site", out)
    assert sorted(p.name for p in (out / "kit").iterdir()) == ["fx-content.zip", "fx-desk.zip", "fx-sports-club.zip",
                                                               "wpsc-kadence.zip"]
    assert (out / "selftests/fx-sports-club/selftest-desk.php").is_file()
    assert (out / "selftests/wpsc-kadence/wpsc-selftest-stage-4.php").is_file()


def test_selftest_counts_each_shipped_test(host, monkeypatch):
    def fake_ssh(t, command, what):
        if "find selftests" in command:
            return "selftests/fx-sports-club/selftest-desk.php\nselftests/wpsc-kadence/stage-4.php\n"
        return "PASS  page home\nFAIL  render home\nSKIP  no user\nnoise\nFX_EXIT=0\n"
    monkeypatch.setattr(lifecycle, "ssh", fake_ssh)
    result = lifecycle.selftest_step("example-site")
    assert result["counts"] == {"PASS": 2, "FAIL": 2, "SKIP": 2}
    only = lifecycle.selftest_step("example-site", "fx-sports-club")
    assert [r["test"] for r in only["tests"]] == ["selftests/fx-sports-club/selftest-desk.php"]


@pytest.mark.skipif(os.environ.get("FE_W3_LIVE") != "1",
                    reason="live sandbox run: set FE_W3_LIVE=1 where ssh to the sandbox is allowed (W3A settings)")
def test_live_sandbox_run(tmp_path):
    if le.sandbox_refusal(SANDBOX):
        pytest.skip(le.sandbox_refusal(SANDBOX))
    lifecycle.PACKAGES["example-site"] = FIXTURE_PACKAGE
    receipt = le.run("example-site", lifecycle.REPO / "delivery/fractedge/environment/receipts")
    assert receipt["verdict"] == "PASS", receipt["lines"]
