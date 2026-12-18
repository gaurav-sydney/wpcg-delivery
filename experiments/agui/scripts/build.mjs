// Copies the shared agent module into the staging must-use plugin folder (wordpress/mu-plugins/fx-agui-trial/) and
// writes SHA256SUMS so a deploy can be checked file by file.
import { createHash } from "node:crypto";
import { copyFileSync, mkdirSync, readdirSync, readFileSync, rmSync, writeFileSync } from "node:fs";
import { join } from "node:path";

const root = new URL("..", import.meta.url).pathname;
const src = join(root, "src");
const out = join(root, "wordpress/mu-plugins/fx-agui-trial");
rmSync(out, { recursive: true, force: true });
mkdirSync(out, { recursive: true });
const files = readdirSync(src).filter((f) => /\.(js|css)$/.test(f)).sort();
for (const f of files) {
  copyFileSync(join(src, f), join(out, f));
}
const sums = ["fx-agui-trial.php", ...files.map((f) => `fx-agui-trial/${f}`)].map((rel) => {
  const hash = createHash("sha256").update(readFileSync(join(root, "wordpress/mu-plugins", rel))).digest("hex");
  return `${hash}  ./${rel}`;
});
writeFileSync(join(root, "wordpress/mu-plugins/SHA256SUMS"), `${sums.join("\n")}\n`);
console.log(`Copied ${files.length} files to wordpress/mu-plugins/fx-agui-trial/`);
