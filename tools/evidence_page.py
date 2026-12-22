#!/usr/bin/env python3
"""Build one shareable HTML page: the Archify drawing (light and dark SVG from `archify export-svg`) above EVIDENCE.md.

  python3 tools/evidence_page.py <light.svg> <dark.svg> <out.html>
Only the drawing and the generated evidence go in; nothing is typed by hand.
"""
from __future__ import annotations

import html
import re
import sys
from pathlib import Path

ROOT = Path(__file__).resolve().parent.parent
EVIDENCE = ROOT / "design/community-ops/EVIDENCE.md"


def inline(t: str) -> str:
    t = html.escape(t, quote=False)
    t = re.sub(r"\*\*(.+?)\*\*", lambda m: f'<b class="v-{m.group(1)}">{m.group(1)}</b>', t)
    t = re.sub(r"`([^`]+)`", r"<code>\1</code>", t)
    return re.sub(r"\[([^\]]+)\]\((https://[^)\s]+)\)", r'<a href="\2">\1</a>', t)


def md(text: str) -> str:
    out, rows = [], []

    def flush():
        if rows:
            head, body = rows[0], [r for r in rows[2:]]
            out.append('<div class="scroll"><table class="stack"><thead><tr>' + "".join(f"<th>{inline(c)}</th>" for c in head)
                       + "</tr></thead><tbody>" + "".join("<tr>" + "".join(f"<td>{inline(c)}</td>" for c in r) + "</tr>" for r in body)
                       + "</tbody></table></div>")
            rows.clear()

    for line in text.splitlines():
        if line.startswith("|"):
            rows.append([c.strip() for c in line.strip().strip("|").split(" | ")])
            continue
        flush()
        if line.startswith("## "):
            out.append(f"<h2>{inline(line[3:])}</h2>")
        elif line.startswith("# "):
            continue
        elif line.strip():
            out.append(f"<p>{inline(line)}</p>")
    flush()
    return "\n".join(out)


def svg_body(p: str) -> str:
    s = Path(p).read_text()
    s = re.sub(r"<\?xml[^>]*>\s*", "", s)
    return re.sub(r"<!DOCTYPE[^>]*>\s*", "", s)


def build(light: str, dark: str) -> str:
    ev = EVIDENCE.read_text()
    verdict = re.search(r"^Verdict: (.+)$", ev, re.M).group(1)
    return f"""<!DOCTYPE html><html lang="en"><head><meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>WPCG and P&amp;C community operations: architecture and evidence</title>
<meta name="claude:search" content="An architecture diagram and test evidence for a community group's and a school parents' group's operations tools. The drawing shows domains, a shared engine, MCP servers, an app and assistants per tenant and role; below it a table gives a pass or fail verdict for each design principle and operating rule, from saved test runs.">
<link rel="preconnect" href="https://fonts.googleapis.com"><link href="https://fonts.googleapis.com/css2?family=Libre+Franklin:wght@400;600;800&display=swap" rel="stylesheet">
<style>
:root{{color-scheme:light dark;--bg:light-dark(#fff6f3,#1c1512);--ink:light-dark(#1a1817,#f3ece8);--mute:light-dark(#5b5552,#b9aea8);--teal:light-dark(#0d7680,#5fc3cb);--claret:light-dark(#990f3d,#ff7aa2);--line:light-dark(#e8cfc7,#3a2e29)}}
:root[data-theme=light]{{color-scheme:light}}:root[data-theme=dark]{{color-scheme:dark}}
*{{box-sizing:border-box;min-width:0}}
body{{margin:0;background:var(--bg);color:var(--ink);font:16px/1.55 "Libre Franklin",system-ui,sans-serif;overflow-x:clip}}
main{{max-width:1240px;margin:auto;padding:24px 16px 64px}}
h1{{font-weight:800;font-size:clamp(28px,4.4vw,46px);line-height:1.05;margin:8px 0 10px}}
h2{{font-size:22px;margin:40px 0 10px;border-top:3px solid var(--ink);padding-top:10px}}
.lede{{font-size:18px;color:var(--mute);max-width:70ch}}
.big{{font-size:20px;font-weight:600;color:var(--teal)}}
figure{{margin:20px 0;background:light-dark(#fff,#120d0b);border:1px solid var(--line);border-radius:6px;overflow:auto}}
figure svg{{display:block;width:100%;height:auto;min-width:880px}}
.dark{{display:none}}
@media(prefers-color-scheme:dark){{:root:not([data-theme=light]) .dark{{display:block}}:root:not([data-theme=light]) .light{{display:none}}}}
:root[data-theme=dark] .dark{{display:block}}:root[data-theme=dark] .light{{display:none}}
table{{border-collapse:collapse;width:100%;font-size:14px}}th,td{{text-align:left;vertical-align:top;padding:8px 10px;border-bottom:1px solid var(--line)}}
th{{font-weight:600}}a{{color:var(--teal)}}code{{overflow-wrap:anywhere}}
b.v-pass{{color:var(--teal)}}b.v-fail{{color:var(--claret)}}b.v-partial{{color:#b26b00}}
pre,.scroll{{overflow-x:auto}}
@media(max-width:600px){{table{{font-size:13px}}.stack thead{{display:none}}.stack tr{{display:grid;padding-block:10px}}.stack td{{display:flow-root;border:0;padding:3px 0;padding-inline-start:8em;text-align:start}}.stack td::before{{content:attr(data-l);float:inline-start;width:7.5em;margin-inline-start:-8em;white-space:normal}}.stack td:empty{{display:none}}}}
</style><script>new MutationObserver(()=>{{for(const c of document.querySelectorAll('.stack td:not([data-l])')){{let i=0,p=c;while(p=p.previousElementSibling)i+=p.colSpan;c.dataset.l=c.closest('table').rows[0].cells[i]?.textContent||''}}}}).observe(document,{{childList:true,subtree:true}})</script></head><body><main>
<h1>Community operations for WPCG and the P&amp;C, end to end</h1>
<p class="big">{html.escape(verdict)}</p>
<p class="lede">How the domain design and the factory engine become tools for each tenant and role, reached through the app, the chatbot and assistants over MCP, with notifications as the leaves of each journey. Drawn by Archify from the design files; the verdicts below come from saved test runs.</p>
<figure class="light">{svg_body(light)}</figure>
<figure class="dark">{svg_body(dark)}</figure>
{md(ev)}
</main></body></html>
"""


if __name__ == "__main__":
    light, dark, out = sys.argv[1:4]
    Path(out).write_text(build(light, dark))
    print(f"wrote {out}")
