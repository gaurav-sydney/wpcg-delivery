#!/usr/bin/env node
// Run a delivery's acceptance suite.
//
//   node run.mjs --suite <delivery>/tests/acceptance/suite.yaml [--target live] [--tier lean]
//                [--dry-run] [--allow-writes] [--out <folder>] [--timeout <ms>]
//
// Exit codes: 0 green (or a clean dry run), 1 red (a failure or an undefined step), 2 a suite error,
// 3 partial or not run (some scenarios need a browser or tool that is not here).
import fs from "node:fs";
import path from "node:path";

import { openBrowser } from "./lib/browser.mjs";
import { renderMarkdown, run } from "./lib/runner.mjs";
import { loadSuite, specAcs } from "./lib/suite.mjs";
import { TIERS } from "./lib/tags.mjs";

function parseArgs(argv) {
  const opts = { target: "live", tier: "lean", dryRun: false, allowWrites: false, out: null, timeoutMs: 20000 };
  for (let i = 0; i < argv.length; i++) {
    const a = argv[i];
    const next = () => {
      if (i + 1 >= argv.length) throw new Error(`${a} needs a value`);
      return argv[++i];
    };
    if (a === "--suite") opts.suite = next();
    else if (a === "--target") opts.target = next();
    else if (a === "--tier") opts.tier = next();
    else if (a === "--out") opts.out = next();
    else if (a === "--timeout") opts.timeoutMs = Number(next());
    else if (a === "--dry-run") opts.dryRun = true;
    else if (a === "--allow-writes") opts.allowWrites = true;
    else throw new Error(`unknown argument ${a}`);
  }
  if (!opts.suite) throw new Error("--suite is required");
  if (!TIERS.includes(opts.tier)) throw new Error(`--tier must be one of ${TIERS.join(", ")}`);
  if (opts.allowWrites && opts.target === "live") throw new Error("--allow-writes is refused on live");
  return opts;
}

export async function main(argv) {
  let opts;
  try {
    opts = parseArgs(argv);
  } catch (e) {
    console.error(`acceptance-kit: ${e.message}`);
    return 2;
  }
  const loaded = await loadSuite(opts.suite);
  const acs = specAcs(loaded);
  for (const w of loaded.warnings) console.error(`warning: ${w}`);
  if (loaded.errors.length) {
    for (const e of loaded.errors) console.error(`error: ${e}`);
    return 2;
  }
  const { browser, label } = opts.dryRun ? { browser: null, label: "none (dry run)" } : await openBrowser();
  let results;
  try {
    results = await run(loaded, { ...opts, browser, browserLabel: label, specAcs: acs });
  } catch (e) {
    console.error(`acceptance-kit: ${e.message}`);
    return 2;
  } finally {
    if (browser) await browser.close().catch(() => {});
  }
  const out = opts.out ?? path.join(loaded.suiteDir, "reports", opts.target);
  fs.mkdirSync(out, { recursive: true });
  const stem = `${opts.tier}${opts.dryRun ? "-dry-run" : ""}`;
  fs.writeFileSync(path.join(out, `${stem}.json`), JSON.stringify(results, null, 2) + "\n");
  const md = renderMarkdown(results);
  fs.writeFileSync(path.join(out, `${stem}.md`), md);
  console.log(md);
  console.log(`Report: ${path.join(out, `${stem}.json`)}`);
  if (opts.dryRun) return results.summary.undefined ? 1 : 0;
  return { green: 0, red: 1 }[results.verdict] ?? 3;
}

if (import.meta.url === `file://${process.argv[1]}` || process.argv[1]?.endsWith("acceptance-kit/run.mjs")) {
  process.exitCode = await main(process.argv.slice(2));
}
