// Agentic-web pack steps: the site's agent manifest, and the Agentic Web Challenge's own conformance checker
// (cognizant-ai-labs/agentic-web, conformance/check_site.mjs), run as it ships. The checker is never copied
// into the kit: AGENTIC_WEB_DIR (default ~/src/agentic-web) names the challenge checkout to run.
import { spawn } from "node:child_process";
import fs from "node:fs";
import os from "node:os";
import path from "node:path";

import { NotRun } from "../../../lib/runner.mjs";

function manifestPath(ctx) {
  const p = ctx.values.agent_manifest;
  if (!p) throw new Error("the suite names no agent_manifest value");
  return p;
}

function checker() {
  const dir = process.env.AGENTIC_WEB_DIR || path.join(os.homedir(), "src/agentic-web");
  const script = path.join(dir, "conformance/check_site.mjs");
  if (!fs.existsSync(script)) throw new NotRun(`needs the challenge checker: ${script} not found (set AGENTIC_WEB_DIR)`);
  return script;
}

function runChecker(ctx, extra) {
  const script = checker();
  const site = ctx.url(ctx.values.agent_site ?? "/");
  const local = ["localhost", "127.0.0.1", "[::1]"].includes(new URL(site).hostname);
  const args = [script, site, ...extra, ...(local ? ["--local-site"] : [])];
  return new Promise((resolve, reject) => {
    const child = spawn(process.execPath, args, { cwd: path.dirname(path.dirname(script)), env: process.env });
    let out = "";
    child.stdout.on("data", (d) => { out += d; });
    child.stderr.on("data", (d) => { out += d; });
    const timer = setTimeout(() => child.kill("SIGKILL"), 10 * 60 * 1000);
    child.on("error", reject);
    child.on("close", (code) => {
      clearTimeout(timer);
      if (code === 0) return resolve();
      const tail = out.trim().split("\n").filter((l) => /FAIL|ERROR|DOWN|verdict|Result/i.test(l)).slice(-8).join(" / ");
      reject(new Error(`the challenge checker exited ${code}${tail ? `: ${tail}` : ""}`));
    });
  });
}

/**
 * Where a network URL's manifest lives, the way the agentify runtime resolves a peer (engine.js resolveRemote):
 * the network URL's folder plus agent-manifest.json. So .../agentify/agent/wpsc_club_agent reads
 * .../agentify/agent/agent-manifest.json and runs the network named wpsc_club_agent from it.
 */
export function manifestForNetwork(networkUrl) {
  const target = new URL(networkUrl);
  const name = target.pathname.split("/").filter(Boolean).pop();
  return { name, manifest: new URL("./agent-manifest.json", target).href };
}

async function readManifest(ctx, p, origin) {
  const init = { redirect: "follow", ...(origin ? { headers: { origin } } : {}) };
  const r = await ctx.fetch(p, init);
  if (r.status >= 400) throw new Error(`${p} answered ${r.status}`);
  let manifest;
  try {
    manifest = JSON.parse(await r.text());
  } catch {
    throw new Error(`${p} is not JSON`);
  }
  return { r, manifest };
}

function checkNetworks(p, manifest, wanted) {
  const networks = manifest.networks;
  if (!Array.isArray(networks) || !networks.length) throw new Error(`${p} lists no networks`);
  for (const [i, n] of networks.entries()) {
    const missing = ["name", "front_man", "hocon"].filter((f) => typeof n?.[f] !== "string" || !n[f].trim());
    if (missing.length) throw new Error(`network ${i} lacks ${missing.join(", ")}`);
  }
  if (wanted && !networks.some((n) => n.name === wanted)) {
    throw new Error(`${p} has no network named ${wanted} (it has ${networks.map((n) => n.name).join(", ")})`);
  }
}

function checkCors(p, r, origin) {
  const allow = r.headers.get("access-control-allow-origin");
  if (allow !== "*" && allow !== origin) throw new Error(`${p} has no CORS header for other sites (got ${allow})`);
}

const READER = "https://reader.example";

export const steps = [
  {
    pattern: /^the site publishes its agent manifest$/, needs: "http",
    async run(ctx) {
      const p = manifestPath(ctx);
      const { manifest } = await readManifest(ctx, p);
      checkNetworks(p, manifest, ctx.values.agent_network);
    },
  },
  {
    pattern: /^other sites can read the agent manifest$/, needs: "http",
    async run(ctx) {
      const p = manifestPath(ctx);
      const { r } = await readManifest(ctx, p, READER);
      checkCors(p, r, READER);
    },
  },
  {
    // A partner's network URL as partners configure it (for example AutomationWorker's partner-targets.yaml).
    pattern: /^the partner network "([^"]+)" is published and other sites can read it$/, needs: "http",
    async run(ctx, networkUrl) {
      const { name, manifest: p } = manifestForNetwork(networkUrl);
      const { r, manifest } = await readManifest(ctx, p, READER);
      checkCors(p, r, READER);
      checkNetworks(p, manifest, name);
    },
  },
  {
    pattern: /^the challenge's file check passes$/, needs: "cli",
    run: (ctx) => runChecker(ctx, ["--files-only"]),
  },
  {
    pattern: /^the challenge's page check passes$/, needs: "cli",
    run(ctx) {
      const chrome = process.env.CHROME || process.env.FRACTEDGE_PW_EXECUTABLE;
      if (!chrome) throw new NotRun("needs Chrome for the challenge's page check: set CHROME (browser.env does)");
      return runChecker(ctx, ["--chrome", chrome]);
    },
  },
];
