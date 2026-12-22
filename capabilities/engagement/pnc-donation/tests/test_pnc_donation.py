"""CI tests for the P&C Donation plans (issue #26). Runs the PHP unit tests (tests/unit.php) and checks the config.

Each test names its acceptance criterion. The staging half is tests/staging-check.php (wp eval-file on staging).
"""
import pathlib
import shutil
import subprocess

HERE = pathlib.Path(__file__).resolve().parent
CAP = HERE.parent


def _config():
    cfg = {}
    for line in (CAP / "config" / "pnc-donation.yaml").read_text().splitlines():
        if ":" in line and line[:1].isalpha():
            k, v = line.split(":", 1)
            v = v.strip()
            if v.startswith('"'):
                v = v[1 : v.index('"', 1)]
            else:
                v = v.split(" #")[0].strip()
            cfg[k.strip()] = v
    return cfg


def test_ac_n1_monthly_plan_config():
    c = _config()
    assert c["monthly_name"] == "P&C Donation (monthly)"
    assert c["monthly_billing"] == "monthly"
    assert float(c["monthly_price"]) > 0


def test_ac_n2_one_time_plan_config():
    c = _config()
    assert c["one_time_name"] == "P&C Donation (one-time)"
    assert c["one_time_billing"] == "lifetime"  # ProfilePress "One-time purchase"
    assert float(c["one_time_price"]) > 0


def test_ac_n5_offline_test_payment_only():
    assert _config()["test_payment_method"] == "bank_transfer"


def test_ac_n6_config_is_staging_only():
    c = _config()
    assert c["environment"] == "staging"
    assert c["staging_host"] == "darkorchid-swallow-433462.hostingersite.com"
    assert "wentworthpointcommunitygroup" not in (CAP / "config" / "pnc-donation.yaml").read_text()


def test_ac_n1_to_ac_n6_php_unit():
    assert shutil.which("php"), "php is not installed: the AC-N1..AC-N6 PHP unit tests (tests/unit.php) need php on PATH"
    r = subprocess.run(["php", str(HERE / "unit.php")], capture_output=True, text=True)
    print(r.stdout)
    assert r.returncode == 0, r.stdout + r.stderr
    for ac in ("AC-N1", "AC-N2", "AC-N3", "AC-N4", "AC-N5", "AC-N6", "AC-D4"):
        assert f"PASS {ac}" in r.stdout
