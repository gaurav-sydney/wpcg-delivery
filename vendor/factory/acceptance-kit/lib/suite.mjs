// Compose a delivery's suite from the kit's layers: base, then the suite's stack, domain and packs, then the
// delivery's own features. Values (page paths, manifest location and so on) merge the same way, the delivery last.
import fs from "node:fs";
import path from "node:path";
import { fileURLToPath, pathToFileURL } from "node:url";
import YAML from "yaml";

import { parseFeature } from "./gherkin.mjs";
import { readTags } from "./tags.mjs";

export const KIT_DIR = path.resolve(path.dirname(fileURLToPath(import.meta.url)), "..");

export function readYaml(file) {
  return YAML.parse(fs.readFileSync(file, "utf8")) ?? {};
}

export function kitInfo(kitDir = KIT_DIR) {
  return readYaml(path.join(kitDir, "kit.yaml"));
}

/** The layer folders a composition uses, in order. */
export function layerDirs(composition, kitDir = KIT_DIR) {
  const dirs = [{ level: "base", name: "base", dir: path.join(kitDir, "layers/base") }];
  const add = (level, name) => {
    const dir = path.join(kitDir, "layers", level, name);
    if (!fs.existsSync(path.join(dir, "layer.yaml"))) throw new Error(`the kit has no ${level} layer "${name}"`);
    dirs.push({ level, name, dir });
  };
  if (composition.stack) add("stack", composition.stack);
  if (composition.domain) add("domain", composition.domain);
  for (const pack of composition.packs ?? []) add("pack", pack);
  return dirs;
}

function featureFiles(dir) {
  if (!fs.existsSync(dir)) return [];
  return fs.readdirSync(dir).filter((f) => f.endsWith(".feature")).sort().map((f) => path.join(dir, f));
}

/**
 * Load a delivery's suite.yaml and everything it composes.
 *
 * :param suiteFile: path to the delivery's tests/acceptance/suite.yaml.
 * :return: {suite, kit, layers, values, steps, scenarios, errors, warnings}
 */
export async function loadSuite(suiteFile, kitDir = KIT_DIR) {
  const errors = [];
  const warnings = [];
  const suiteDir = path.dirname(path.resolve(suiteFile));
  const suite = readYaml(suiteFile);
  const kit = kitInfo(kitDir);
  for (const key of ["kit", "delivery", "composition", "targets"]) {
    if (!suite[key]) errors.push(`suite.yaml has no ${key}`);
  }
  const want = String(suite.kit ?? "");
  const have = String(kit.version).split(".").slice(0, 2).join(".");
  if (want && want !== have) {
    errors.push(`the suite pins kit ${want} but this checkout has kit ${kit.version}`);
  }
  let layers = [];
  try {
    layers = layerDirs(suite.composition ?? {}, kitDir);
  } catch (e) {
    errors.push(e.message);
  }
  layers.push({ level: "delivery", name: suite.delivery ?? "delivery", dir: suiteDir, own: true });

  const values = { pages: {}, selectors: {} };
  const steps = [];
  const scenarios = [];
  for (const layer of layers) {
    const meta = layer.own ? suite : readYaml(path.join(layer.dir, "layer.yaml"));
    layer.status = layer.own ? "delivery" : meta.status;
    for (const key of ["pages", "selectors"]) Object.assign(values[key], meta[key] ?? {});
    for (const [key, value] of Object.entries(meta.values ?? {})) values[key] = value;
    if (!layer.own) {
      const stepsFile = path.join(layer.dir, "steps.mjs");
      if (fs.existsSync(stepsFile)) {
        const mod = await import(pathToFileURL(stepsFile).href);
        for (const step of mod.steps) steps.push({ ...step, layer: `${layer.level}:${layer.name}` });
      }
    }
    for (const file of featureFiles(path.join(layer.dir, "features"))) {
      const shown = layer.own ? path.relative(suiteDir, file) : path.relative(kitDir, file);
      let feature;
      try {
        feature = parseFeature(fs.readFileSync(file, "utf8"), shown);
      } catch (e) {
        errors.push(e.message);
        continue;
      }
      for (const scenario of feature.scenarios) {
        const { fields, errors: tagErrors } = readTags(feature.tags, scenario.tags, layer);
        for (const err of tagErrors) errors.push(`${shown}:${scenario.line} ${scenario.name}: ${err}`);
        scenarios.push({
          id: `${shown}:${scenario.line}`, name: scenario.name, feature: feature.name, file: shown,
          ...fields, steps: [...feature.background, ...scenario.steps],
        });
      }
    }
  }
  return { suite, suiteDir, kit, layers, values, steps, scenarios, errors, warnings };
}

/**
 * Read the delivery's acceptance-criterion ids from its spec, for the coverage line in the report.
 *
 * The suite names one file (file:) or several (files:) and a pattern whose first group is the id.
 *
 * :return: the ids in the order the specs list them, or null when the suite names no source or none is found.
 */
export function specAcs(loaded) {
  const source = loaded.suite.acceptance_criteria;
  if (!source) return null;
  const pattern = new RegExp(source.pattern, "m");
  const ids = [];
  let read = 0;
  for (const name of source.files ?? [source.file]) {
    const file = path.resolve(loaded.suiteDir, name);
    if (!fs.existsSync(file)) {
      loaded.warnings.push(`acceptance_criteria file not found: ${name}`);
      continue;
    }
    read += 1;
    for (const line of fs.readFileSync(file, "utf8").split(/\r?\n/)) {
      const m = line.match(pattern);
      if (m && !ids.includes(m[1])) ids.push(m[1]);
    }
  }
  return read ? ids : null;
}
