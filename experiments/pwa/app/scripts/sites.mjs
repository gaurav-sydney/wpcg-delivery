// Writes the website addresses the app's agent uses from the one config in pack/wpcg.json ("target" and "sites"),
// so moving the app from the staging sites to the live ones is one line in the pack and a rebuild. It sets:
//   web/public/agent/agent-manifest.json        allowed_peers (the two partner agents the visitor can consent to)
//   web/public/agent/wpcg_app_assistant.network.json   the WPCG and WPSC agent addresses (link labels and tools)
//   web/public/agent/sites.js                   the hosts a card may link to
// Run by `npm run build` and `npm run evals`. Prints what it set; changes nothing else in those files.
import { readFileSync, writeFileSync } from "node:fs";
import { dirname, join } from "node:path";
import { fileURLToPath } from "node:url";

const here = dirname(fileURLToPath(import.meta.url));
const agentDir = join(here, "../web/public/agent");
const pack = JSON.parse(readFileSync(join(here, "../pack/wpcg.json"), "utf8"));
const target = process.env.WPCG_APP_TARGET || pack.target;
const sites = pack.sites?.[target];
const origin = (u) => {
  const url = new URL(u);
  if (url.protocol !== "https:") throw new Error(`sites.${target}: ${u} is not https`);
  return url.origin;
};
if (!sites?.wpcg || !sites?.wpsc) throw new Error(`pack/wpcg.json has no sites.${target} with wpcg and wpsc`);
const wpcg = origin(sites.wpcg);
const wpsc = origin(sites.wpsc);

// The partner agents' paths on each site (the Agentify plugin); only the site part changes between targets.
const AGENTS = { wpcg: "/wp-content/plugins/agentify/agent/wpcg_community_agent", wpsc: "/wp-content/plugins/agentify/agent/wpsc_club_agent" };
const agentUrl = { wpcg: wpcg + AGENTS.wpcg, wpsc: wpsc + AGENTS.wpsc };

// Text edits, not a re-serialise, so the files keep their own layout. The descriptions name the target too.
const named = (text) => text.replace(/\b(staging|live) agents\b/g, `${target} agents`);
const manifestPath = join(agentDir, "agent-manifest.json");
let manifest = readFileSync(manifestPath, "utf8").replace(/"allowed_peers": \[[^\]]*\]/, `"allowed_peers": [\n    "${wpcg}",\n    "${wpsc}"\n  ]`);
manifest = named(manifest);
if (JSON.stringify(JSON.parse(manifest).allowed_peers) !== JSON.stringify([wpcg, wpsc])) throw new Error("agent-manifest.json: allowed_peers not set");
writeFileSync(manifestPath, manifest);

// Any address ending in an agent's path gets this target's site in front of it, wherever it is in the network.
const networkPath = join(agentDir, "wpcg_app_assistant.network.json");
let network = readFileSync(networkPath, "utf8");
for (const key of ["wpcg", "wpsc"]) {
  network = network.replace(new RegExp(`https://[a-z0-9.-]+${AGENTS[key].replace(/\//g, "\\/")}`, "gi"), agentUrl[key]);
}
network = named(network);
JSON.parse(network);
writeFileSync(networkPath, network);

// A site at its own domain (example.com.au) is also reached with www; a subdomain is not.
const ownDomain = (h) => h.replace(/\.(com|org|net)(\.au)?$/, "").split(".").length === 1;
// Hosts from every target in the pack, so the same build works on staging and on live (Gaurav, 18 Dec: the app goes on
// live WPCG too, and stays on staging). The agent's peers and site addresses are still this target's.
const allOrigins = Object.values(pack.sites).flatMap((t) => [origin(t.wpcg), origin(t.wpsc)]);
const hosts = [...new Set([wpcg, wpsc, ...allOrigins].flatMap((o) => {
  const h = new URL(o).hostname.replace(/^www\./, "");
  return ownDomain(h) ? [h, `www.${h}`] : [h];
}))];
writeFileSync(
  join(agentDir, "sites.js"),
  `// Written by scripts/sites.mjs from pack/wpcg.json (target "${target}"). Edit the pack, not this file.\n` +
    `export const TARGET = ${JSON.stringify(target)};\n` +
    `export const SITES = ${JSON.stringify({ wpcg, wpsc })};\n` +
    `/** Hosts a card may link to: the pack's sites (this target's first), with and without www. Any other link is dropped. */\n` +
    `export const CARD_HOSTS = ${JSON.stringify(hosts)};\n`,
);
console.log(`Sites (${target}): WPCG ${wpcg}, WPSC ${wpsc}`);
