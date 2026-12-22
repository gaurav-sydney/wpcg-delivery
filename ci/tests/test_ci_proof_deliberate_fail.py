"""AC-C1 proof: a deliberately failing test. CI must go red on this commit; the next commit reverts it."""


def test_ac_c1_proof_fails_on_purpose():
    assert 1 + 1 == 3
