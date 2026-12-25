// Every event-photos criterion (#71-#79) had a check on the private WordPress copy, and it passed. Run it after
// `SCREENS=1 sh tools/wp_private_copy.sh`, which leaves its verdicts in $WORK. A check that is dropped, or that never
// ran, fails here, so a criterion can't quietly lose its test.
import test from "node:test";
import assert from "node:assert/strict";
import { existsSync, readFileSync } from "node:fs";
import { join } from "node:path";

const WORK = process.env.WORK || "/tmp/wpcg-private-copy";
const read = (file) => { const f = join(WORK, file); return existsSync(f) ? JSON.parse(readFileSync(f, "utf8")) : []; };
const verdicts = [...read("results.json"), ...read("screens-results.json")];
const CRITERIA = `AC-Q1 AC-Q2 AC-Q3 AC-Q4 AC-Q5 AC-Q6 AC-Q7 AC-Q8 AC-Q9 AC-Q10 AC-Q11 AC-Q12 AC-Q13 AC-Q15 AC-Q16 AC-Q17
AC-Q19 AC-Q20 AC-Q21 AC-Q22 AC-Q23 AC-Q24 AC-Q25 AC-Q26 AC-Q27 AC-Q28`.split(/\s+/);

for (const ac of CRITERIA) test(ac, () => {
  const mine = verdicts.filter((v) => v[1] === ac);
  assert.ok(mine.length, `${ac}: no check ran on the private WordPress copy`);
  assert.deepEqual(mine.filter((v) => v[0] !== "PASS"), []);
});
