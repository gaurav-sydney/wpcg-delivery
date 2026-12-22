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
// Hosting caches these files for a week, so each relative import carries this build's id (a hash of all the source):
// a new build means new addresses, and a visitor never mixes old and new files.
const build = createHash("sha256");
for (const f of files) {
  build.update(f).update(readFileSync(join(src, f)));
}
const id = build.digest("hex").slice(0, 10);
for (const f of files) {
  if (f.endsWith(".js")) {
    const text = readFileSync(join(src, f), "utf8").replace(/(from\s+"\.\/[a-z-]+\.js)"/g, `$1?v=${id}"`);
    writeFileSync(join(out, f), text);
  } else {
    copyFileSync(join(src, f), join(out, f));
  }
}
const sums = ["fx-agui-trial.php", ...files.map((f) => `fx-agui-trial/${f}`)].map((rel) => {
  const hash = createHash("sha256").update(readFileSync(join(root, "wordpress/mu-plugins", rel))).digest("hex");
  return `${hash}  ./${rel}`;
});
writeFileSync(join(root, "wordpress/mu-plugins/SHA256SUMS"), `${sums.join("\n")}\n`);
console.log(`Copied ${files.length} files to wordpress/mu-plugins/fx-agui-trial/ (build ${id})`);
