// The kit's tag rules. Every scenario ends up with one layer (set from where its file lives), one kind, one tier,
// one access (readonly or writes), at least one capability and at least one acceptance-criterion id.
// Feature tags apply to every scenario in the feature; a scenario tag of the same family replaces them.

export const KINDS = ["unit", "api", "integration", "ui-journey", "visual", "data-pack", "content", "agentic", "smoke"];
export const TIERS = ["smoke", "lean", "full"];
export const LAYERS = ["base", "stack", "domain", "pack", "delivery"];

const SINGLE = { kind: KINDS, tier: TIERS, access: ["readonly", "writes"] };

/**
 * Read one scenario's tags into the kit's fields.
 *
 * :param featureTags: the feature's tags, without @.
 * :param scenarioTags: the scenario's tags, without @.
 * :param layer: {level, name} of the layer the file belongs to.
 * :return: {fields, errors} where fields = {layer, kind, tier, access, capabilities, acs, targets, twins, other}.
 */
export function readTags(featureTags, scenarioTags, layer) {
  const errors = [];
  const fields = { layer: `${layer.level}:${layer.name}`, kind: null, tier: null, access: null,
    capabilities: [], acs: [], targets: null, twins: [], other: [] };
  const apply = (tags, fromScenario) => {
    const seen = {};
    for (const tag of tags) {
      if (tag === "readonly" || tag === "writes") {
        if (seen.access) errors.push(`both @${seen.access} and @${tag}`);
        seen.access = tag;
        fields.access = tag;
        continue;
      }
      const m = tag.match(/^([a-z]+):(.+)$/);
      if (!m) { fields.other.push(tag); continue; }
      const [, family, value] = m;
      if (family in SINGLE) {
        if (!SINGLE[family].includes(value)) errors.push(`@${tag}: ${family} must be one of ${SINGLE[family].join(", ")}`);
        if (seen[family]) errors.push(`two @${family}: tags`);
        seen[family] = true;
        fields[family] = value;
      } else if (family === "cap") {
        if (fromScenario && !seen.cap) fields.capabilities = [];
        seen.cap = true;
        fields.capabilities.push(value);
      } else if (family === "ac") {
        if (fromScenario && !seen.ac) fields.acs = [];
        seen.ac = true;
        fields.acs.push(value);
      } else if (family === "targets") {
        fields.targets = value.split("+");
      } else if (family === "twin") {
        fields.twins.push(value);
      } else if (family === "layer") {
        if (value !== fields.layer && value !== layer.level) {
          errors.push(`@layer:${value} but the file lives in layer ${fields.layer}`);
        }
      } else {
        fields.other.push(tag);
      }
    }
  };
  apply(featureTags, false);
  apply(scenarioTags, true);
  for (const family of ["kind", "tier", "access"]) {
    if (!fields[family]) errors.push(`no ${family === "access" ? "@readonly or @writes" : `@${family}:`} tag`);
  }
  if (!fields.capabilities.length) errors.push("no @cap: tag");
  if (!fields.acs.length) errors.push("no @ac: tag");
  if (fields.access === "writes" && !fields.twins.length) {
    // A writing scenario names the twin that stands in for each third party it touches, or says it touches none.
    errors.push("a @writes scenario names its third parties with @twin:<name> (or @twin:none)");
  }
  return { fields, errors };
}

/** True when a scenario of tier `tier` runs in a run of tier `runTier` (smoke < lean < full). */
export function inTier(tier, runTier) {
  return TIERS.indexOf(tier) <= TIERS.indexOf(runTier);
}
