// Machine to picture: XState reads each machine, xstate/graph lists its states and arrows, and Mermaid lays them out and draws them.
// No layout is set by hand. view.yaml only says which moves stay out of the picture and which get a shorter word; the table keeps them all.
// Usage: node diagrams.mjs <folder with node_modules: xstate, mermaid, yaml> [--svg]
import {createRequire} from 'module'; import fs from 'fs'; import path from 'path'; import {pathToFileURL, fileURLToPath} from 'url';
const lib = path.resolve(process.argv[2]), req = createRequire(path.join(lib, 'x.js'));
const {createMachine} = req('xstate'), {toDirectedGraph} = req('xstate/graph'), YAML = req('yaml');
const HERE = path.dirname(fileURLToPath(import.meta.url)), D = [path.join(HERE, '..'), path.join(HERE, '../../design/community-ops/workflows')].find(d => fs.existsSync(path.join(d, 'workflows.yaml')));
const view = YAML.parse(fs.readFileSync(path.join(D, 'view.yaml'), 'utf8'));
const tone = {needs_input: 'ask', ready: 'ask', done: 'done', closed: 'done', skipped: 'away', cancelled: 'away', failed: 'away'};
fs.mkdirSync(path.join(D, 'diagrams'), {recursive: true});
export const out = {};
for (const f of fs.readdirSync(path.join(D, 'machines')).sort()) {
  const id = f.split('.')[0], json = JSON.parse(fs.readFileSync(path.join(D, 'machines', f), 'utf8'));
  const guards = {}; for (const s of Object.values(json.states)) for (const t of Object.values(s.on || {}).flat()) if (t.guard) guards[t.guard] = () => true;
  const g = toDirectedGraph(createMachine(json, {guards})), key = n => n.stateNode.key, shown = new Set();
  view[id].forEach((v, i) => {
    const nodes = g.children.filter(n => !v.states || v.states.includes(key(n))), arrows = {}, hit = new Set();
    for (const n of nodes) for (const e of n.edges) {
      if (!e.transition.target) continue;
      const m = e.transition.eventType, k = `${key(n)}>${e.target.key}`;
      if (!nodes.some(x => key(x) === e.target.key)) continue;
      const h = (v.hide || []).find(x => x === m || x === `${m}:${k}`); if (h) { hit.add(h); continue; }
      (arrows[k] ||= new Set()).add((v.say || {})[m] ?? e.transition.meta.label);
    }
    for (const h of v.hide || []) if (!hit.has(h)) throw new Error(`${id}: ${h} hides nothing`);
    for (const k of Object.keys(v.edge || {})) if (!arrows[k]) throw new Error(`${id}: no arrow ${k}`);
    const L = ['stateDiagram-v2', '  direction TB'];
    for (const n of nodes) if (key(n) !== 'none') { L.push(`  state "${n.stateNode.meta.label}" as ${key(n)}_`); shown.add(key(n)); }
    for (const [k, says] of Object.entries(arrows)) { const [a, b] = k.split('>'), t = (v.edge || {})[k] ? [v.edge[k]] : [...says].filter(Boolean); L.push(`  ${a === 'none' ? '[*]' : a + '_'} --> ${b}_${t.length ? ': ' + t.join(', ') : ''}`); }
    L.push('  classDef ask fill:#ede1a0,color:#3b3208,stroke:#b39b2f', '  classDef done fill:#2e3975,color:#ffffff,stroke:#2e3975', '  classDef away fill:#ffffff,color:#4d5a70,stroke:#a9b4c6', '  classDef wait fill:#e4edf7,color:#11223d,stroke:#8fb2d6');
    if (nodes.some(n => n.stateNode.meta.standing === 'new')) L.push('  classDef fresh stroke:#b8322a,stroke-dasharray:5 4,stroke-width:2px');
    for (const n of nodes) { const m = n.stateNode.meta; if (key(n) === 'none') continue; L.push(`  class ${key(n)}_ ${tone[m.phase] || 'wait'}`); if (m.standing === 'new') L.push(`  class ${key(n)}_ fresh`); }
    const name = view[id].length > 1 ? `${id}-${i + 1}` : id;
    out[name] = L.join('\n') + '\n'; fs.writeFileSync(path.join(D, 'diagrams', name + '.mmd'), out[name]);
  });
  for (const n of g.children) if (key(n) !== 'none' && !shown.has(key(n))) throw new Error(`${id}: ${key(n)} is in no picture`);
}
{ // how the five hand on to each other: from hands_on in the map
  const map = YAML.parse(fs.readFileSync(path.join(D, 'workflows.yaml'), 'utf8')), v = view.all, L = ['flowchart TB'], by = {};
  for (const w of map.workflows) L.push(`  ${w.id}["${w.name}"]`);
  for (const h of map.hands_on) { const k = `${h.from.split('.')[0]}>${h.to.split('.')[0]}`; (by[k] ||= []).push(h); }
  for (const k of Object.keys(v.say)) if (!by[k]) throw new Error(`no hand-on ${k}`);
  for (const k of Object.keys(by)) { const [a, b] = k.split('>'); if (!(k in v.say)) throw new Error(`all: say what ${k} hands on`); L.push(`  ${a} ${v.say[k] ? `-->|${v.say[k]}|` : '-->'} ${b}`); }
  L.push('  classDef w fill:#2e3975,color:#ffffff,stroke:#2e3975', '  classDef main fill:#ede1a0,color:#3b3208,stroke:#b39b2f', `  class ${map.workflows.map(w => w.id).filter(x => x !== v.main).join(',')} w`, `  class ${v.main} main`);
  out.all = L.join('\n') + '\n'; fs.writeFileSync(path.join(D, 'diagrams', 'all.mmd'), out.all);
}
if (process.argv.includes('--svg')) {
  const {launch} = await import(pathToFileURL(path.join(lib, 'br.mjs')));
  const b = await launch(), p = await b.newPage({viewport: {width: 390, height: 900}});
  await p.setContent('<body></body>'); await p.addScriptTag({path: path.join(lib, 'node_modules/mermaid/dist/mermaid.min.js')});
  for (const [id, text] of Object.entries(out)) {
    const r = await p.evaluate(async ([id, text]) => { mermaid.initialize({startOnLoad: false, theme: 'neutral', fontFamily: 'Arial, Helvetica, sans-serif', flowchart: {nodeSpacing: 26, rankSpacing: 40, padding: 12, useMaxWidth: true}, state: {nodeSpacing: 18, rankSpacing: 34, padding: 6, useMaxWidth: true}, themeVariables: {fontSize: '14px'}}); const {svg} = await mermaid.render('d-' + id, text); document.body.innerHTML = svg; const s = document.querySelector('svg'); return {svg, box: s.getAttribute('viewBox')}; }, [id, text]);
    fs.writeFileSync(path.join(D, 'diagrams', id + '.svg'), r.svg); console.log(id, r.box);
    await p.screenshot({path: `/tmp/${id}.png`, fullPage: true});
  }
  await b.close();
}
