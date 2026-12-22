// Admin MCP steps: speak MCP (streamable HTTP, JSON-RPC) to a delivery's per-tenant servers. Every step needs only
// http, so it runs anywhere the site answers: CI, the VPS, or the hosting account itself.
// Keys come from KIT_KEY_<ROLE> ("user:app-password"); on a twin target from the twin token "twin:<role>".
import { execFileSync } from "node:child_process";
import path from "node:path";
import { NotRun } from "../../../lib/runner.mjs";

const PROTOCOL = "2025-06-18";

function servers(ctx) {
  const s = ctx.values.mcp_servers;
  if (!s || !Object.keys(s).length) throw new Error("the suite names no mcp_servers");
  return s;
}

function keyFor(ctx, role) {
  const env = process.env[`KIT_KEY_${role.toUpperCase()}`];
  if (env) return env;
  if (String(ctx.target).startsWith("twin")) return `twin:${role}`;
  throw new NotRun(`no key for role ${role} on target ${ctx.target} (set KIT_KEY_${role.toUpperCase()})`);
}

function authHeader(key) {
  if (key.startsWith("twin:")) return `Bearer ${key}`;
  return `Basic ${Buffer.from(key).toString("base64")}`;
}

async function rpc(ctx, body, { auth = ctx.mcp?.auth, session = ctx.mcp?.session, route = ctx.mcp?.route } = {}) {
  const headers = { "content-type": "application/json", accept: "application/json, text/event-stream" };
  if (auth) headers.authorization = auth;
  if (session) headers["mcp-session-id"] = session;
  const r = await ctx.fetch(route, { method: "POST", headers, body: JSON.stringify(body) });
  const text = await r.text();
  let json = null;
  const line = text.trim().startsWith("{") ? text : (text.split("\n").find((l) => l.startsWith("data:")) ?? "").slice(5);
  try { json = line ? JSON.parse(line) : null; } catch { json = null; }
  return { status: r.status, json, text, session: r.headers.get("mcp-session-id") };
}

async function connect(ctx, tenant, role) {
  const route = servers(ctx)[tenant];
  if (!route) throw new Error(`the suite names no MCP server for tenant ${tenant}`);
  const auth = role && role !== "visitor" ? authHeader(keyFor(ctx, role)) : null;
  const found = ctx.mcp?.found ?? {};
  const saved = ctx.mcp?.saved ?? null;
  ctx.mcp = { tenant, role, route, auth, session: null, tools: null, last: null, saved, found };
  const init = await rpc(ctx, { jsonrpc: "2.0", id: 1, method: "initialize",
    params: { protocolVersion: PROTOCOL, capabilities: {}, clientInfo: { name: "fractedge-acceptance-kit", version: "1" } } });
  ctx.mcp.initStatus = init.status;
  if (init.status !== 200) return init;
  ctx.mcp.session = init.session;
  await rpc(ctx, { jsonrpc: "2.0", method: "notifications/initialized" });
  return init;
}

function category(ctx) {
  return (ctx.values.mcp_categories ?? {})[ctx.mcp.tenant] ?? "";
}

function shortName(ctx, name) {
  const p = `${category(ctx)}-`;
  return p !== "-" && name.startsWith(p) ? name.slice(p.length) : name;
}

async function listTools(ctx) {
  const r = await rpc(ctx, { jsonrpc: "2.0", id: 2, method: "tools/list" });
  if (r.status !== 200 || !r.json?.result) throw new Error(`tools/list answered ${r.status}: ${r.text.slice(0, 200)}`);
  ctx.mcp.tools = r.json.result.tools;
  return ctx.mcp.tools;
}

function fill(ctx, raw) {
  return raw.replace(/\{saved\}/g, String(ctx.mcp.saved ?? 0)).replace(/\{found:([^}]+)\}/g, (_, k) => {
    if (!(k in ctx.mcp.found)) throw new Error(`no item "${k}" was found earlier in the scenario`);
    return String(ctx.mcp.found[k]);
  });
}

function answer(json) {
  const r = json?.result;
  if (!r) return { error: json?.error?.message ?? "no result", data: null };
  const text = (r.content ?? []).map((c) => c.text ?? "").join(" ");
  let data = r.structuredContent ?? null;
  if (!data) { try { data = JSON.parse(text); } catch { data = null; } }
  return { error: r.isError ? (text || "error") : null, data, text };
}

async function call(ctx, tool, args, fullName = false) {
  if (!ctx.mcp?.session) throw new Error("not connected to an MCP server");
  const name = fullName ? tool : `${category(ctx)}-${tool}`;
  const r = await rpc(ctx, { jsonrpc: "2.0", id: 3, method: "tools/call", params: { name, arguments: args } });
  ctx.mcp.last = { status: r.status, ...answer(r.json), raw: r.text };
  if (ctx.mcp.last.data?.record_id && ctx.mcp.last.data?.saved) ctx.mcp.saved = ctx.mcp.last.data.record_id;
  return ctx.mcp.last;
}

function items(ctx) {
  const d = ctx.mcp.last?.data;
  if (!d || !Array.isArray(d.items)) throw new Error(`the answer has no items: ${(ctx.mcp.last?.text ?? ctx.mcp.last?.raw ?? "").slice(0, 200)}`);
  return d.items;
}

export const steps = [
  {
    pattern: /^I am signed in to the "([a-z0-9-]+)" MCP server as "([a-z_]+)"$/, needs: "http",
    async run(ctx, tenant, role) {
      const r = await connect(ctx, tenant, role);
      if (r.status !== 200) throw new Error(`initialize answered ${r.status}: ${r.text.slice(0, 200)}`);
    },
  },
  {
    pattern: /^I am signed in to the first MCP server as its first admin role$/, needs: "http",
    async run(ctx) {
      const [tenant] = Object.keys(servers(ctx));
      const role = (ctx.values.mcp_admin_roles ?? {})[tenant];
      if (!role) throw new Error("the suite names no mcp_admin_roles for its first server");
      const r = await connect(ctx, tenant, role);
      if (r.status !== 200) throw new Error(`initialize answered ${r.status}`);
    },
  },
  {
    pattern: /^I connect to the "([a-z0-9-]+)" MCP server as "([a-z_]+)"$/, needs: "http",
    async run(ctx, tenant, role) { await connect(ctx, tenant, role); },
  },
  {
    pattern: /^the connection is refused with status (\d+)$/, needs: "http",
    async run(ctx, status) {
      if (String(ctx.mcp?.initStatus) !== status) throw new Error(`initialize answered ${ctx.mcp?.initStatus}, not ${status}`);
    },
  },
  {
    pattern: /^every MCP server refuses a caller with no key$/, needs: "http",
    async run(ctx) {
      for (const [tenant, route] of Object.entries(servers(ctx))) {
        const r = await rpc(ctx, { jsonrpc: "2.0", id: 1, method: "initialize", params: { protocolVersion: PROTOCOL, capabilities: {}, clientInfo: { name: "kit", version: "1" } } }, { auth: null, session: null, route });
        if (r.status !== 401) throw new Error(`${tenant} (${route}) answered ${r.status} with no key, not 401`);
      }
    },
  },
  {
    pattern: /^I list the tools$/, needs: "http",
    run: (ctx) => listTools(ctx),
  },
  {
    pattern: /^the tools are exactly "([^"]+)"$/, needs: "http",
    async run(ctx, list) {
      const want = list.split(/,\s*/).sort();
      const got = (ctx.mcp.tools ?? await listTools(ctx)).map((t) => shortName(ctx, t.name)).sort();
      if (JSON.stringify(want) !== JSON.stringify(got)) throw new Error(`tools are ${got.join(", ")}; expected ${want.join(", ")}`);
    },
  },
  {
    pattern: /^the tools include "([^"]+)"$/, needs: "http",
    async run(ctx, list) {
      const got = new Set((ctx.mcp.tools ?? await listTools(ctx)).map((t) => shortName(ctx, t.name)));
      const missing = list.split(/,\s*/).filter((t) => !got.has(t));
      if (missing.length) throw new Error(`missing tools: ${missing.join(", ")} (have ${[...got].join(", ")})`);
    },
  },
  {
    pattern: /^the tools do not include "([^"]+)"$/, needs: "http",
    async run(ctx, list) {
      const got = new Set((ctx.mcp.tools ?? await listTools(ctx)).map((t) => shortName(ctx, t.name)));
      const present = list.split(/,\s*/).filter((t) => got.has(t));
      if (present.length) throw new Error(`tools that should be hidden are listed: ${present.join(", ")}`);
    },
  },
  {
    pattern: /^every write tool has a confirm input$/, needs: "http",
    async run(ctx) {
      const bad = (ctx.mcp.tools ?? []).filter((t) => /(save|trash|end|submit|vote|set)-/.test(shortName(ctx, t.name)))
        .filter((t) => !t.inputSchema?.properties?.confirm);
      if (bad.length) throw new Error(`write tools without confirm: ${bad.map((t) => t.name).join(", ")}`);
    },
  },
  {
    pattern: /^I call "([a-z0-9-]+)" with (\{.*\})$/, needs: "http",
    async run(ctx, tool, json) { await call(ctx, tool, JSON.parse(fill(ctx, json))); },
  },
  {
    pattern: /^I call the tool "([a-z0-9-]+)" by its full name with (\{.*\})$/, needs: "http",
    async run(ctx, tool, json) { await call(ctx, tool, JSON.parse(fill(ctx, json)), true); },
  },
  {
    pattern: /^I call "([a-z0-9-]+)"$/, needs: "http",
    async run(ctx, tool) { await call(ctx, tool, {}); },
  },
  {
    pattern: /^the answer is a preview with changes$/, needs: "http",
    async run(ctx) {
      const { error, data, text } = ctx.mcp.last;
      if (error) throw new Error(`refused: ${error.slice(0, 200)}`);
      if (!data || data.saved !== false || !Array.isArray(data.changes) || !data.changes.length) throw new Error(`not a preview with changes: ${String(text).slice(0, 200)}`);
    },
  },
  {
    pattern: /^the answer is saved$/, needs: "http",
    async run(ctx) {
      const { error, data, text } = ctx.mcp.last;
      if (error) throw new Error(`refused: ${error.slice(0, 300)}`);
      if (!data || data.saved !== true) throw new Error(`not saved: ${String(text).slice(0, 200)}`);
    },
  },
  {
    pattern: /^the call is refused with "([a-z_]+)"$/, needs: "http",
    async run(ctx, code) {
      const { error, text, status } = ctx.mcp.last;
      if (!error) throw new Error(`the call was not refused: ${String(text).slice(0, 200)}`);
      if (!error.includes(code)) throw new Error(`refused, but not with ${code}: ${error.slice(0, 200)} (http ${status})`);
    },
  },
  {
    pattern: /^the answer lists items$/, needs: "http",
    async run(ctx) { if (!items(ctx).length) throw new Error("the answer lists no items"); },
  },
  {
    pattern: /^every item in the answer belongs to "([a-z0-9-]+)"$/, needs: "http",
    async run(ctx, tenant) {
      const wrong = items(ctx).filter((i) => i.tenant !== tenant);
      if (wrong.length) throw new Error(`items of another tenant: ${wrong.map((i) => `${i.id} ${i.title} (${i.tenant})`).join("; ")}`);
    },
  },
  {
    pattern: /^the answer lists "([^"]+)"$/, needs: "http",
    async run(ctx, title) {
      if (!items(ctx).some((i) => String(i.title).includes(title))) throw new Error(`"${title}" is not in the answer`);
    },
  },
  {
    pattern: /^the answer does not list "([^"]+)"$/, needs: "http",
    async run(ctx, title) {
      if (items(ctx).some((i) => String(i.title).includes(title))) throw new Error(`"${title}" is in the answer`);
    },
  },
  {
    pattern: /^the answer lists a change by "([a-z0-9-]+)"$/, needs: "http",
    async run(ctx, tool) {
      if (!items(ctx).some((i) => String(i.tool).endsWith(tool))) throw new Error(`no change by ${tool} in the answer`);
    },
  },
  {
    pattern: /^I note the item "([^"]+)" as "([a-z0-9-]+)"$/, needs: "http",
    async run(ctx, title, key) {
      const hit = items(ctx).find((i) => String(i.title).includes(title));
      if (!hit) throw new Error(`"${title}" is not in the answer`);
      ctx.mcp.found[key] = hit.id;
    },
  },
  {
    pattern: /^the saved item has "([a-z_]+)" equal to "([^"]*)"$/, needs: "http",
    async run(ctx, field, value) {
      const item = ctx.mcp.last?.data?.item;
      if (!item) throw new Error("the answer has no item");
      const v = Array.isArray(item[field]) ? item[field].join(",") : String(item[field]);
      if (v !== value) throw new Error(`${field} is "${v}", not "${value}"`);
    },
  },
  {
    pattern: /^the saved item's "([a-z_]+)" includes "([^"]*)"$/, needs: "http",
    async run(ctx, field, value) {
      const item = ctx.mcp.last?.data?.item;
      const v = item?.[field];
      if (!(Array.isArray(v) ? v.includes(value) : String(v).includes(value))) throw new Error(`${field} is ${JSON.stringify(v)}; it does not include ${value}`);
    },
  },
  {
    pattern: /^the answer's changes name only "([^"]+)"$/, needs: "http",
    async run(ctx, list) {
      const want = list.split(/,\s*/).sort();
      const got = [...new Set((ctx.mcp.last?.data?.changes ?? []).map((c) => c.field))].sort();
      if (JSON.stringify(want) !== JSON.stringify(got)) throw new Error(`changes name ${got.join(", ")}; expected ${want.join(", ")}`);
    },
  },
  {
    pattern: /^the answer's event is "([a-z.]+)"$/, needs: "http",
    async run(ctx, ev) {
      const got = ctx.mcp.last?.data?.event;
      if (got !== ev) throw new Error(`event is ${got}, not ${ev}`);
    },
  },
  {
    pattern: /^my key is refused by the REST route "([^"]+)"$/, needs: "http",
    async run(ctx, route) {
      const r = await ctx.fetch(route, { headers: { authorization: ctx.mcp.auth } });
      if (r.status < 400) throw new Error(`${route} answered ${r.status} to an assistant key`);
    },
  },
  {
    pattern: /^my key is refused by the "([a-z0-9-]+)" MCP server$/, needs: "http",
    async run(ctx, tenant) {
      const route = servers(ctx)[tenant];
      const r = await rpc(ctx, { jsonrpc: "2.0", id: 1, method: "initialize", params: { protocolVersion: PROTOCOL, capabilities: {}, clientInfo: { name: "kit", version: "1" } } }, { auth: ctx.mcp.auth, session: null, route });
      if (r.status < 400 && !(r.json?.error)) {
        // signed in, but the server may still offer no tools to this role
        const s = r.session;
        const l = await rpc(ctx, { jsonrpc: "2.0", id: 2, method: "tools/list" }, { auth: ctx.mcp.auth, session: s, route });
        const n = l.json?.result?.tools?.length ?? 0;
        if (n) throw new Error(`the ${tenant} server lists ${n} tools to this key`);
      }
    },
  },
  {
    pattern: /^the page does not show "([^"]+)"$/, needs: "browser",
    async run(ctx, text) {
      const page = await ctx.page();
      await page.waitForLoadState("networkidle").catch(() => {});
      const body = await page.innerText("body");
      if (body.toLowerCase().includes(text.toLowerCase())) throw new Error(`the page shows "${text}"`);
    },
  },
  {
    pattern: /^I press "([^"]+)" on "([^"]+)"$/, needs: "browser",
    async run(ctx, label, rowText) {
      const page = await ctx.page();
      const row = page.locator(".row", { hasText: rowText }).first();
      await row.waitFor();
      await row.getByRole("button", { name: label }).click();
      await page.waitForLoadState("networkidle").catch(() => {});
    },
  },
  {
    pattern: /^the command "([^"]+)" passes$/, needs: "http",
    async run(ctx, cmd) {
      if (!ctx.values.repo_root) throw new NotRun("the suite names no repo_root for local commands");
      const root = path.resolve(process.cwd(), String(ctx.values.repo_root));   // relative to where the kit runs
      try {
        execFileSync("/bin/sh", ["-c", cmd], { cwd: root, stdio: "pipe", timeout: 120000 });
      } catch (e) {
        throw new Error(`${cmd} failed: ${String(e.stdout ?? "").slice(-400)} ${String(e.stderr ?? "").slice(-200)}`);
      }
    },
  },
];
