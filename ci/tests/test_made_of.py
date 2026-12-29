"""AC-PF1: business.yaml says what the site is made of, and every place it names is really here."""
import pathlib

import yaml

ROOT = pathlib.Path(__file__).resolve().parents[2]


def test_ac_pf1_every_place_named_is_here():
    """AC-PF1. A file nobody made yet is left out of the block, so a place that finds nothing is a mistake."""
    made_of = yaml.safe_load((ROOT / "business.yaml").read_text())["composition"]
    places = [f["place"] for f in made_of["files"].values() if "place" in f]
    places += [made_of["identity"]["journeys"], made_of["environment"], *made_of["operating"]]
    assert made_of["parent"] and places
    assert [p for p in places if not any(ROOT.glob(p))] == []
