// Copies the website assistant's two browser modules (search and rule-based answers) into the app at build time,
// so Ask on the phone answers exactly as the website assistant does. The plugin is read, never edited.
import { copyFileSync, mkdirSync } from "node:fs";
import { dirname, join } from "node:path";
import { fileURLToPath } from "node:url";

const here = dirname(fileURLToPath(import.meta.url));
const from = join(here, "../../../../capabilities/agentic-web/community-assistant/plugin/fx-agentic-wpcg/assistant");
const to = join(here, "../web/src/ask/vendor");
mkdirSync(to, { recursive: true });
for (const f of ["site-actions.js", "site-answer.js"]) copyFileSync(join(from, f), join(to, f));
console.log(`Copied Ask's modules into ${to}`);
