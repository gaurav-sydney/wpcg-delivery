import { defineConfig } from "astro/config";
import react from "@astrojs/react";
import { fileURLToPath } from "node:url";

// The app lives in a folder of the WordPress site (/app/ on Hostinger, served by the wpcg-app must-use plugin).
// APP_BASE=/ builds it for a site root instead, such as the Cloudflare Worker binding.
const base = process.env.APP_BASE || "/app/";
// Brand apps (21 Dec 2026): PACK=<id> builds the same app with pack/<id>.json in place of pack/wpcg.json (every
// import of the pack resolves to it), and APP_OUT puts that build in its own folder. scripts/build-brands.sh.
const packId = (process.env.PACK || "wpcg").replace(/[^a-z0-9-]/g, "");
const packFile = fileURLToPath(new URL(`../pack/${packId}.json`, import.meta.url));
const alias = packId === "wpcg" ? [] : [{ find: /^.*\/pack\/wpcg\.json$/, replacement: packFile }];

export default defineConfig({ integrations: [react()], outDir: process.env.APP_OUT || "./dist", base, build: { format: "file" }, vite: { resolve: { alias } } });
