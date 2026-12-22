"""Issue #35, AC-D2: the P&C admin (the app's Manage screen, design/community-ops/wireframes/manage.html, shipped as the
plugin's assets/manage.html) has a Donations tab that lists the P&C donations with amount, date and donor; WPCG's
Manage screen has none (AC-D4). Read-only: no save or remove tool on the tab."""
import re
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
SCREEN = (ROOT / "design/community-ops/wireframes/manage.html").read_text()


def tabs(tenant):
    m = re.search(r'const TABS = tenant === "pnc"\s*\?\s*(\[.*?\])\s*:\s*(\[.*?\]);', SCREEN, re.S)
    assert m, "TABS not found in manage.html"
    return m.group(1) if tenant == "pnc" else m.group(2)


def test_ac_d2_pnc_manage_has_a_read_only_donations_tab():
    assert '["donations", "Donations", "list-donations", null, null]' in tabs("pnc")


def test_ac_d2_a_donation_row_shows_amount_date_and_donor():
    for field in ("amount", "date", "donor"):
        assert re.search(r"i\.%s\b" % field, SCREEN), f"a row does not show {field}"


def test_ac_d4_wpcg_manage_has_no_donations_tab():
    assert "donation" not in tabs("wpcg").lower()
