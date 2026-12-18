import { defineConfig } from "astro/config";
import react from "@astrojs/react";

// The app lives in a folder of the WordPress site (/app/ on Hostinger, served by the wpcg-app must-use plugin).
// APP_BASE=/ builds it for a site root instead, such as the Cloudflare Worker binding.
const base = process.env.APP_BASE || "/app/";

export default defineConfig({ integrations: [react()], outDir: "./dist", base, build: { format: "file" } });
