// A small Gherkin reader for the acceptance kit: Feature, Background, Scenario, tags, Given/When/Then/And/But
// and # comments. Scenario Outline, Rule, tables and doc strings are refused with the line number, so a feature
// that needs them fails loudly instead of running half its steps.

const KEYWORDS = ["Given", "When", "Then", "And", "But"];

export class GherkinError extends Error {
  constructor(file, line, message) {
    super(`${file}:${line}: ${message}`);
    this.file = file;
    this.line = line;
  }
}

/**
 * Parse one .feature file's text.
 *
 * :param text: the file's contents.
 * :param file: the path shown in errors and results.
 * :return: {file, name, tags, background: [step], scenarios: [{name, line, tags, steps}]}
 */
export function parseFeature(text, file = "<feature>") {
  const feature = { file, name: null, tags: [], background: [], scenarios: [] };
  let pending = [];
  let current = null; // the step list being filled: background or a scenario's
  let lastKeyword = null;
  text.split(/\r?\n/).forEach((raw, index) => {
    const lineNo = index + 1;
    const line = raw.trim();
    if (!line || line.startsWith("#")) return;
    if (line.startsWith("@")) {
      for (const tag of line.split(/\s+/)) {
        if (tag.startsWith("#")) break;
        if (!/^@\S+$/.test(tag)) throw new GherkinError(file, lineNo, `not a tag: ${tag}`);
        pending.push(tag.slice(1));
      }
      return;
    }
    const block = line.match(/^(Feature|Background|Scenario|Example|Scenario Outline|Scenario Template|Rule|Examples):\s*(.*)$/);
    if (block) {
      const [, kind, name] = block;
      if (["Scenario Outline", "Scenario Template", "Rule", "Examples"].includes(kind)) {
        throw new GherkinError(file, lineNo, `${kind} is not supported by the kit yet; write plain scenarios`);
      }
      if (kind === "Feature") {
        if (feature.name !== null) throw new GherkinError(file, lineNo, "a second Feature in one file");
        feature.name = name;
        feature.tags = pending;
        current = null;
      } else if (kind === "Background") {
        if (feature.name === null) throw new GherkinError(file, lineNo, "Background before Feature");
        if (pending.length) throw new GherkinError(file, lineNo, "a Background takes no tags");
        if (feature.scenarios.length) throw new GherkinError(file, lineNo, "Background after a scenario");
        current = feature.background;
      } else {
        if (feature.name === null) throw new GherkinError(file, lineNo, "Scenario before Feature");
        const scenario = { name, line: lineNo, tags: pending, steps: [] };
        feature.scenarios.push(scenario);
        current = scenario.steps;
      }
      pending = [];
      lastKeyword = null;
      return;
    }
    const step = line.match(/^(Given|When|Then|And|But|\*)\s+(.+)$/);
    if (step) {
      if (current === null) throw new GherkinError(file, lineNo, "a step outside a scenario or background");
      let [, keyword, stepText] = step;
      if (!KEYWORDS.slice(0, 3).includes(keyword)) {
        if (lastKeyword === null) throw new GherkinError(file, lineNo, `${keyword} cannot start a scenario`);
        keyword = lastKeyword;
      }
      lastKeyword = keyword;
      current.push({ keyword, text: stepText, line: lineNo });
      return;
    }
    if (line.startsWith("|") || line.startsWith('"""') || line.startsWith("```")) {
      throw new GherkinError(file, lineNo, "tables and doc strings are not supported by the kit yet");
    }
    if (current === null || (current === feature.background && !feature.background.length)) {
      return; // free description text under Feature: or Background:
    }
    if (current.length === 0) return; // description under Scenario:
    throw new GherkinError(file, lineNo, `not a step: ${line}`);
  });
  if (feature.name === null) throw new GherkinError(file, 1, "no Feature: line");
  if (!feature.scenarios.length) throw new GherkinError(file, 1, "a feature with no scenarios");
  return feature;
}
