#!/usr/bin/env node
// The contract twin (#16, AC-Y5): a stand-in for the WordPress MCP servers, built only from the design
// (twin/contract.json, compiled by tools/design_check.py --build) and the mock data. It holds no domain code: each
// tool's behaviour comes from its kind and the guards the contract names. The acceptance suite runs on it before
// any server code exists, so a scenario that is wrong about the design fails here first.
//
//   node tests/acceptance/community-ops/twin/twin.mjs [--port 8787] [--data design/community-ops/mock/data.json]
//
// Keys: "Authorization: Bearer twin:<role>". No key on an MCP route answers 401, like WordPress.
import http from "node:http";
import fs from "node:fs";
import path from "node:path";
import crypto from "node:crypto";
import { fileURLToPath } from "node:url";

const HERE = path.dirname(fileURLToPath(import.meta.url));
const ROOT = path.resolve(HERE, "../../../..");
const arg = (name, dflt) => { const i = process.argv.indexOf(name); return i > 0 ? process.argv[i + 1] : dflt; };
const PORT = Number(arg("--port", process.env.TWIN_PORT ?? 8787));
const DATA = path.resolve(ROOT, arg("--data", "design/community-ops/mock/data.json"));
const contract = JSON.parse(fs.readFileSync(path.join(HERE, "contract.json"), "utf8"));
let db;
const reset = () => { db = JSON.parse(fs.readFileSync(DATA, "utf8")); db.change = db.change ?? []; db.nextId = 20000; };
reset();

const today = () => new Date().toISOString().slice(0, 10);
const yesterday = () => new Date(Date.now() - 864e5).toISOString().slice(0, 10);
const byServer = (s) => contract.tools.filter((t) => t.server === s);
const toolByName = (s, mcpName) => byServer(s).find((t) => `${contract.servers[s].category}-${t.name}` === mcpName);
const anyTool = (mcpName) => contract.tools.find((t) => `${contract.servers[t.server].category}-${t.name}` === mcpName);
const userOf = (role) => (db.users ?? []).find((u) => u.role === role) ?? { login: `twin-${role}`, role };
const tenantOf = (item, kind) => item.tenant ?? (["post", "event"].includes(kind) ? "wpcg" : "wpcg");
const PNC = contract.tenants.pnc;

class Refused extends Error { constructor(code, msg) { super(`${code}: ${msg ?? contract.errors[code] ?? code}`); this.code = code; } }

function validate(tool, input) {
  const s = tool.input_schema;
  for (const k of Object.keys(input)) if (!(k in s.properties)) throw new Refused("invalid_input", `unknown input ${k}`);
  for (const k of s.required ?? []) if (input[k] === undefined) throw new Refused("invalid_input", `${k} is required`);
  for (const [k, v] of Object.entries(input)) {
    const p = s.properties[k] ?? {};
    if (p.enum && !p.enum.includes(v)) throw new Refused("invalid_input", `${k} must be one of ${p.enum.join(", ")}`);
    if (p.type === "integer" && !Number.isInteger(v)) throw new Refused("invalid_input", `${k} must be a whole number`);
    if (p.type === "boolean" && typeof v !== "boolean") throw new Refused("invalid_input", `${k} must be true or false`);
    if (p.type === "string" && typeof v !== "string") throw new Refused("invalid_input", `${k} must be text`);
    if (p.maxLength && String(v).length > p.maxLength) throw new Refused("invalid_input", `${k} is too long`);
  }
}

function owned(tool, item) {
  const t = tenantOf(item, tool.item);
  if (t !== tool.server) throw new Refused("not_owned");
}

function changes(before, input) {
  return Object.entries(input).filter(([k]) => !["confirm", "id"].includes(k))
    .filter(([k, v]) => JSON.stringify(before?.[k]) !== JSON.stringify(v))
    .map(([field, to]) => ({ field, from: before?.[field] ?? null, to }));
}

function log(tool, role, item, before) {
  db.change.unshift({ id: db.nextId++, tool: `${tool.server}/${tool.name}`, record: `${tool.item}:${item.id}`, title: item.title,
    tenant: tool.server, user: userOf(role).login, at: new Date().toISOString(), before: before ?? null, after: item });
}

function page(items, input) {
  const per = input.per_page ?? 20, p = input.page ?? 1;
  return { items: items.slice((p - 1) * per, p * per), total: items.length, page: p, pages: Math.max(1, Math.ceil(items.length / per)) };
}

function run(tool, input, role) {
  validate(tool, input);
  const g = new Set(tool.guards);
  if (g.has("member_only") && role === "wpcg_user") throw new Refused("not_member");
  const list = db[tool.item] ?? [];
  const find = (id) => { const it = list.find((x) => x.id === id); if (!it) throw new Refused("not_found"); return it; };
  const confirm = input.confirm === true;
  switch (tool.kind) {
    case "list": {
      let items = list;
      if (g.has("tenant_items_only")) items = items.filter((i) => tenantOf(i, tool.item) === tool.server);
      if (g.has("own_items_only")) items = items.filter((i) => i.submitted_by === userOf(role).login);
      if (tool.item === "submission" && tool.name === "list-pending") items = items.filter((i) => i.status === "review");
      if (input.search) items = items.filter((i) => JSON.stringify(i).toLowerCase().includes(input.search.toLowerCase()));
      if (input.status && input.status !== "any") items = items.filter((i) => i.status === input.status);
      if (input.status === "any" || !input.status) items = items.filter((i) => i.status !== "trash");
      if (tool.item === "deal" && input.scope && input.scope !== "all") items = items.filter((i) => (input.scope === "current") === (i.current && i.end_date >= today()));
      if (tool.item === "event" && input.scope && input.scope !== "all") items = items.filter((i) => (input.scope === "upcoming") === (i.start >= new Date().toISOString()));
      return page(items, input);
    }
    case "log": return page(db.change.filter((c) => c.tenant === tool.server), { per_page: input.limit ?? 10 });
    case "get": return { item: find(input.id) };
    case "passthrough": return { item: { id: input.id, tier: find(input.id).tier } };
    case "save": {
      const before = input.id ? find(input.id) : null;
      if (before && g.has("owned_by_tenant")) owned(tool, before);
      if (!before) for (const k of tool.required_new ?? []) if (input[k] === undefined) throw new Refused("invalid_input", `${k} is required for a new item`);
      if (g.has("category_allowed") && input.category && !PNC.category_allow_list.includes(input.category)) throw new Refused("category_not_allowed");
      const given = Object.fromEntries(Object.entries(input).filter(([k]) => k !== "confirm"));
      if (tool.name === "set-listing-featured") { delete given.featured; given.tier = input.featured ? "featured" : "basic"; }
      const item = { ...(before ?? { id: db.nextId++, status: "draft" }), ...given };
      if (tool.item === "post" || tool.item === "event") item.tenant = tool.sets?.tenant_tag ?? tool.server;
      if (tool.sets?.category) item.categories = [input.category ?? tool.sets.category];
      else if (tool.item === "post") item.categories = input.category ? [input.category] : (before?.categories ?? ["community-news"]);
      if (tool.sets?.organiser) item.organiser = "Wentworth Point Public School P&C Assoc";
      if (tool.item === "deal") item.current = (item.status === "publish") && (item.end_date ?? "9999") >= today();
      delete item.category;
      const ch = changes(before, given);
      if (!confirm) return { saved: false, preview: true, changes: ch.length ? ch : [{ field: "(none)", from: null, to: null }], item, event: null };
      if (before) Object.assign(before, item); else list.push(item);
      log(tool, role, item, before && { ...before });
      const event = item.status === "publish" ? tool.emits?.publish ?? null : null;
      return { saved: true, preview: false, record_id: item.id, changes: ch, item, event };
    }
    case "trash": case "end": {
      const item = find(input.id);
      if (g.has("owned_by_tenant")) owned(tool, item);
      const to = tool.kind === "trash" ? { status: "trash" } : { end_date: yesterday(), current: false };
      const ch = Object.entries(to).map(([field, v]) => ({ field, from: item[field], to: v }));
      if (!confirm) return { saved: false, preview: true, changes: ch, item: { ...item, ...to }, event: null };
      const before = { ...item };
      Object.assign(item, to);
      log(tool, role, item, before);
      return { saved: true, preview: false, record_id: item.id, changes: ch, item, event: tool.emits?.always ?? null };
    }
    case "submit": {
      const item = { id: db.nextId++, type: input.type, title: input.title, status: "review", submitted_by: userOf(role).login,
        submitted_at: new Date().toISOString(), votes_for: 0, votes_against: 0, threshold: 3 };
      const ch = [{ field: "type", from: null, to: input.type }, { field: "title", from: null, to: input.title }];
      if (!confirm) return { saved: false, preview: true, changes: ch, item, event: null };
      db.submission.push(item);
      return { saved: true, preview: false, record_id: item.id, changes: ch, item, event: tool.emits?.always ?? null };
    }
    case "vote": {
      const item = find(input.id);
      const field = input.vote === "approve" ? "votes_for" : "votes_against";
      const ch = [{ field, from: item[field], to: item[field] + 1 }];
      if (!confirm) return { saved: false, preview: true, changes: ch, item, event: null };
      item[field] += 1;
      if (item.votes_for >= item.threshold) item.status = "approved";
      return { saved: true, preview: false, record_id: item.id, changes: ch, item, event: item.status === "approved" ? tool.emits?.decided : null };
    }
  }
  throw new Refused("invalid_input", `kind ${tool.kind}`);
}

function roleFrom(req, url) {
  const a = req.headers.authorization ?? "";
  if (a.startsWith("Bearer twin:")) return a.slice(12);
  const as = req.headers["x-twin-as"] ?? url.searchParams.get("as");
  return as || null;
}

const sessions = new Set();
function send(res, status, body, headers = {}) {
  res.writeHead(status, { "content-type": "application/json", ...headers });
  res.end(typeof body === "string" ? body : JSON.stringify(body));
}

async function body(req) { let s = ""; for await (const c of req) s += c; return s ? JSON.parse(s) : {}; }

function mcp(server, role, msg, res, session) {
  const r = contract.roles[role];
  if (!role || role === "visitor" || !r) return send(res, 401, { code: "rest_not_logged_in", message: "You are not signed in." });
  if (r.key_scope && r.key_scope !== server) return send(res, 403, { code: "rest_forbidden", message: "This key opens only its own server." });
  const reply = (result) => send(res, 200, { jsonrpc: "2.0", id: msg.id, result });
  if (msg.method === "initialize") {
    const sid = crypto.randomUUID(); sessions.add(sid);
    return send(res, 200, { jsonrpc: "2.0", id: msg.id, result: { protocolVersion: "2025-06-18", capabilities: { tools: {} }, serverInfo: { name: `twin-${server}`, version: "1" } } }, { "mcp-session-id": sid });
  }
  if (msg.method === "notifications/initialized") return send(res, 202, "");
  if (!sessions.has(session)) return send(res, 400, { jsonrpc: "2.0", id: msg.id, error: { code: -32600, message: "no session" } });
  if (msg.method === "tools/list") {
    const tools = byServer(server).filter((t) => t.access.includes(role))
      .map((t) => ({ name: `${contract.servers[server].category}-${t.name}`, description: `${t.kind} ${t.item}`, inputSchema: t.input_schema, outputSchema: t.output_schema }));
    return reply({ tools });
  }
  if (msg.method === "tools/call") {
    const name = msg.params?.name;
    const err = (e) => reply({ isError: true, content: [{ type: "text", text: e.message }] });
    const tool = toolByName(server, name);
    if (!tool) return err(anyTool(name) ? new Refused("wrong_tenant") : new Refused("invalid_input", `no tool ${name}`));
    if (!tool.access.includes(role)) return err(new Refused("forbidden"));
    try {
      const out = run(tool, msg.params?.arguments ?? {}, role);
      return reply({ content: [{ type: "text", text: JSON.stringify(out) }], structuredContent: out });
    } catch (e) { return e instanceof Refused ? err(e) : err(new Error(`error: ${e.message}`)); }
  }
  return send(res, 200, { jsonrpc: "2.0", id: msg.id, error: { code: -32601, message: "method not found" } });
}

const server = http.createServer(async (req, res) => {
  const url = new URL(req.url, `http://${req.headers.host}`);
  try {
    const m = url.pathname.match(/^\/wp-json\/(wpcg|pnc)\/mcp\/?$/);
    if (m && req.method === "POST") return mcp(m[1], roleFrom(req, url), await body(req), res, req.headers["mcp-session-id"]);
    const ab = url.pathname.match(/^\/wp-json\/wp-abilities\/v1\/abilities\/([a-z-]+)\/([a-z-]+)\/run\/?$/);
    if (ab && (req.method === "POST" || req.method === "GET")) {   // the same route WordPress serves the Manage screen from
      const role = roleFrom(req, url);
      const server = Object.keys(contract.servers).find((s) => contract.servers[s].category === ab[1]);
      const tool = server && byServer(server).find((t) => t.name === ab[2]);
      if (!role) return send(res, 401, { code: "rest_not_logged_in", message: "You are not signed in." });
      if (!tool || !tool.access.includes(role)) return send(res, 403, { code: "forbidden", message: "forbidden" });
      // As WordPress: a read-only ability runs by GET only, its input in the query (input[k]=v); a write by POST.
      if ((req.method === "GET") === tool.writes) {
        return send(res, 405, tool.writes ? { code: "rest_ability_invalid_method", message: "Abilities that perform updates require POST method." }
          : { code: "rest_ability_invalid_method", message: "Read-only abilities require GET method." });
      }
      const fromQuery = () => {
        const input = {};
        for (const [k, v] of url.searchParams) {
          const m2 = k.match(/^input\[([a-z_]+)\]$/);
          if (m2) input[m2[1]] = tool.input_schema.properties[m2[1]]?.type === "integer" ? Number(v) : tool.input_schema.properties[m2[1]]?.type === "boolean" ? v === "true" : v;
        }
        return input;
      };
      try { return send(res, 200, run(tool, req.method === "GET" ? fromQuery() : (await body(req)).input ?? {}, role)); }
      catch (e) { return send(res, 400, { code: e.code ?? "error", message: e.message }); }
    }
    if (url.pathname === "/wp-json/wp/v2/users/me") {
      const role = roleFrom(req, url);
      if (!role) return send(res, 401, { code: "rest_not_logged_in" });
      if (contract.roles[role]?.key_scope) return send(res, 403, { code: "fx_key_scope", message: "This key opens only its MCP server." });
      return send(res, 200, { id: 1, name: userOf(role).login });
    }
    if (url.pathname === "/__reset" && req.method === "POST") { reset(); return send(res, 200, { reset: true }); }
    if (/^\/(pnc-)?app\/manage\/?$/.test(url.pathname)) {
      res.writeHead(200, { "content-type": "text/html; charset=utf-8" });
      return res.end(fs.readFileSync(path.join(ROOT, "design/community-ops/wireframes/manage.html")));
    }
    if (url.pathname === "/") {
      res.writeHead(200, { "content-type": "text/html; charset=utf-8" });
      return res.end('<!doctype html><html lang="en"><meta name="viewport" content="width=device-width"><title>Contract twin</title><h1>Contract twin: community operations</h1><p>A mock of design/community-ops/contract.yaml.</p></html>');
    }
    send(res, 404, { code: "rest_no_route" });
  } catch (e) { send(res, 500, { message: String(e.message) }); }
});
server.listen(PORT, "127.0.0.1", () => console.log(`contract twin on http://127.0.0.1:${PORT}/ (${contract.tools.length} tools)`));
