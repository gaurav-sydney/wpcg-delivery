"""Runs the acceptance kit's own tests (tests/*.test.mjs) from pytest, for CI and the trace graph (TR13).

The Node tests parse and plan every kit feature file below with the kit's own reader, so each one is executed
on every PR that touches the kit (.github/workflows/acceptance-kit.yml). A new layer feature must be added to
LAYER_FEATURES, which keeps this list and the kit's folders in step.
"""
import shutil
import subprocess
from pathlib import Path

KIT = Path(__file__).resolve().parents[1]

LAYER_FEATURES = [
    "layers/base/features/site-basics.feature",
    "layers/domain/community-group/features/community-essentials.feature",
    "layers/domain/publication/features/journal.feature",
    "layers/domain/sports-club/features/club-essentials.feature",
    "layers/pack/agentic-web/features/agent-manifest.feature",
    "layers/pack/newsletter/features/sign-up.feature",
    "layers/stack/astro/features/astro.feature",
    "layers/stack/wordpress/features/wordpress.feature",
]
FIXTURE_FEATURES = ["tests/fixtures/example/features/example.feature"]


def test_every_kit_feature_is_listed():
    found = sorted(str(p.relative_to(KIT)) for p in KIT.glob("layers/**/*.feature"))
    assert found == sorted(LAYER_FEATURES)
    assert all((KIT / f).is_file() for f in FIXTURE_FEATURES)


def test_the_kit_node_tests_pass():
    node = shutil.which("node")
    assert node, "the kit needs Node 20 or later"
    assert (KIT / "node_modules").is_dir(), "run npm ci in the kit folder first"
    tests = sorted(str(p.relative_to(KIT)) for p in (KIT / "tests").glob("*.test.mjs"))
    run = subprocess.run([node, "--test", *tests], cwd=KIT, capture_output=True, text=True, timeout=300)
    assert run.returncode == 0, run.stdout[-4000:] + run.stderr[-2000:]
