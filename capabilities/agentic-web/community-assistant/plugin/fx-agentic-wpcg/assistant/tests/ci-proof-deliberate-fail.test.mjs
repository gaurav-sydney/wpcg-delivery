// AC-C1 proof: a deliberately failing test. CI must go red on this commit; the next commit reverts it.
import test from "node:test";
import assert from "node:assert/strict";
test("AC-C1 proof: this test fails on purpose", () => assert.equal(1 + 1, 3));
