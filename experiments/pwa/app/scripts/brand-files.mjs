// Brand apps (21 Dec 2026): after `PACK=<id> astro build`, writes the files that carry the brand outside the page:
// the manifest (name, colours) and the service worker's settings (its cache name and notification name). A brand
// without the agent drops the agent's files, and a brand with a logo drops the WPCG icons: the site draws the
// brand's own icons from its logo (wordpress/mu-plugins/wpcg-app/brands.php), so a failure shows as a missing icon,
// never as the WPCG one. Usage: node scripts/brand-files.mjs <pack id> <built folder>
import { readFileSync, rmSync, writeFileSync } from "node:fs";
import { join } from "node:path";

const [id, out] = process.argv.slice(2);
if (!id || !out) throw new Error("usage: brand-files.mjs <pack id> <built folder>");
const pack = JSON.parse(readFileSync(new URL(`../pack/${id}.json`, import.meta.url), "utf8"));
const manifest = JSON.parse(readFileSync(join(out, "manifest.webmanifest"), "utf8"));
Object.assign(manifest, { name: pack.name, short_name: pack.shortName, description: pack.description, theme_color: pack.brand.navy });
writeFileSync(join(out, "manifest.webmanifest"), JSON.stringify(manifest, null, 2) + "\n");
if (id !== "wpcg") {
  const config = readFileSync(join(out, "pwa-config.js"), "utf8")
    .replace(/cache: "[^"]+"/, `cache: "${id}-app-1"`)
    .replace(/name: "[^"]+"/, `name: ${JSON.stringify(pack.shortName)}`);
  writeFileSync(join(out, "pwa-config.js"), config);
}
if (!pack.agent) rmSync(join(out, "agent"), { recursive: true, force: true });
if (pack.logo) for (const f of ["icon-192.png", "icon-512.png", "icon-maskable-512.png", "apple-touch-icon.png"]) rmSync(join(out, f), { force: true });
console.log(`brand files written for ${id} in ${out}`);
