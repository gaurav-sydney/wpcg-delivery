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
import { createOffers } from "../../../../capabilities/content/interest-to-publish/rules/offers.mjs";

const HERE = path.dirname(fileURLToPath(import.meta.url));
const ROOT = path.resolve(HERE, "../../../..");
const arg = (name, dflt) => { const i = process.argv.indexOf(name); return i > 0 ? process.argv[i + 1] : dflt; };
const PORT = Number(arg("--port", process.env.TWIN_PORT ?? 8787));
const DATA = path.resolve(ROOT, arg("--data", "design/community-ops/mock/data.json"));
const contract = JSON.parse(fs.readFileSync(path.join(HERE, "contract.json"), "utf8"));
// Offers by email (#51): the capability's own rules run here; the twin supplies the store and the reader port, which
// answers with the reading recorded for each mock mail. "<m01.copy@x>" is a new copy of mail "<m01@x>".
const MAIL = path.join(ROOT, "design/community-ops/mock/mail");
const readings = Object.fromEntries(fs.readdirSync(MAIL).filter((f) => f.endsWith(".json")).map((f) => JSON.parse(fs.readFileSync(path.join(MAIL, f), "utf8"))).map((m) => [m.mail.message_id, m.reading]));
if (process.env.TWIN_READINGS) Object.assign(readings, JSON.parse(fs.readFileSync(process.env.TWIN_READINGS, "utf8")));   // other readings by message id, kept out of the repo
const readMail = (mail) => readings[mail.message_id.replace(/^<([^.@>]+)\.[^@>]*@/, "<$1@")] ?? { is_offer: false, type: null, title: null, answers: {} };
let offers;
let db;
const reset = () => { db = JSON.parse(fs.readFileSync(DATA, "utf8")); db.change = db.change ?? []; db.photo = db.photo ?? []; db.nextId = 20000;
  offers = createOffers({ db, config: contract.entry_points, read: readMail, nextId: () => db.nextId++, refuse: (code, msg) => { throw new Refused(code, msg); } }); };
reset();

const today = () => new Date().toISOString().slice(0, 10);
// Event photos (#39): the mock data's clock fixes "now" for the photo window (R-M4), so scenarios don't age.
const now = () => (db.clock ? new Date(db.clock) : new Date());
const PHOTO_TYPES = ["image/jpeg", "image/png", "image/webp", "image/heic"];
const PHOTO_MAX_BYTES = 10 * 1024 * 1024;
const COMMITTEE = ["wpcg_admin", "administrator"];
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
    if (p.type === "array" && !Array.isArray(v)) throw new Refused("invalid_input", `${k} must be a list`);
    if (p.type === "array" && p.minItems !== undefined && v.length < p.minItems) throw new Refused("invalid_input", `${k} needs at least ${p.minItems}`);
    if (p.type === "array" && p.maxItems !== undefined && v.length > p.maxItems) throw new Refused("invalid_input", `${k} takes at most ${p.maxItems}`);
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
  // Event photos (#39): the entry point's own guards (R-S3, R-M4); the engine's rule is unchanged.
  if (g.has("signed_in") && (!role || role === "visitor")) throw new Refused("forbidden");
  if (g.has("terms_accepted") && input.accept_terms !== true) throw new Refused("terms_required");
  if (g.has("photo_limits")) for (const ph of input.photos ?? []) {
    if (!PHOTO_TYPES.includes(ph?.type)) throw new Refused("invalid_input", `${ph?.title ?? "a file"} is not a JPEG, PNG, WebP or HEIC photo`);
    if (!(Number(ph?.size) > 0) || Number(ph.size) > PHOTO_MAX_BYTES) throw new Refused("invalid_input", `${ph?.title ?? "a photo"} is over 10 MB`);
  }
  if (g.has("photos_open")) {
    const ev = (db.event ?? []).find((e) => e.id === input.event_id);
    const closes = ev && new Date(new Date(ev.end ?? ev.start).getTime() + 7 * 864e5);
    if (!ev || tenantOf(ev, "event") !== "wpcg" || ev.status !== "publish" || now() > closes) throw new Refused("photos_closed");
  }
  if (g.has("committee_or_own")) {
    const sub = (db.submission ?? []).find((x) => x.id === input.submission_id);
    if (!sub) throw new Refused("not_found");
    if (!COMMITTEE.includes(role) && sub.submitted_by !== userOf(role).login) throw new Refused("forbidden");
  }
  const list = db[tool.item] ?? [];
  const find = (id) => { const it = list.find((x) => x.id === id); if (!it) throw new Refused("not_found"); return it; };
  const confirm = input.confirm === true;
  switch (tool.kind) {
    case "list": {
      let items = list;
      if (g.has("tenant_items_only")) items = items.filter((i) => tenantOf(i, tool.item) === tool.server);
      if (g.has("own_items_only")) items = items.filter((i) => i.submitted_by === userOf(role).login);
      if (tool.item === "submission" && tool.name === "list-pending") items = items.filter((i) => i.status === (input.status ?? "review"));
      if (tool.item === "photo") {
        if (input.submission_id) items = items.filter((i) => i.submission_id === input.submission_id);
        if (input.event_id) items = items.filter((i) => i.event_id === input.event_id);
        if (g.has("published_only")) items = items.filter((i) => i.status === "published");
      }
      if (input.search) items = items.filter((i) => JSON.stringify(i).toLowerCase().includes(input.search.toLowerCase()));
      if (input.status && input.status !== "any") items = items.filter((i) => i.status === input.status);
      if (input.status === "any" || !input.status) items = items.filter((i) => i.status !== "trash");
      if (tool.item === "deal" && input.scope && input.scope !== "all") items = items.filter((i) => (input.scope === "current") === (i.current && i.end_date >= today()));
      if (tool.item === "event" && input.scope && input.scope !== "all") items = items.filter((i) => (input.scope === "upcoming") === (i.start >= new Date().toISOString()));
      return page(items, input);
    }
    case "log": return page(db.change.filter((c) => c.tenant === tool.server), { per_page: input.limit ?? 10 });
    case "get": return { item: tool.item === "submission_detail" ? offers.detail(input.id) : find(input.id) };
    case "passthrough": return { item: { id: input.id, tier: find(input.id).tier } };
    case "save": {
      if (tool.name === "settle") return offers.settle(input);
      if (tool.name === "attach-booking") return offers.attachBooking(input);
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
      if (tool.name === "intake") return offers.intake(input);
      const type = tool.sets?.type ?? input.type;   // an entry point fixes its type (event photos, #39)
      const photos = input.photos ?? [];
      const ev = input.event_id ? (db.event ?? []).find((e) => e.id === input.event_id) : null;
      const title = input.title ?? (ev ? `${ev.title}: ${photos.length} photo${photos.length === 1 ? "" : "s"}` : undefined);
      const item = { id: db.nextId++, type, title, status: "review", submitted_by: userOf(role).login,
        submitted_at: new Date().toISOString(), votes_for: 0, votes_against: 0, threshold: 3 };
      const ch = [{ field: "type", from: null, to: type }, { field: "title", from: null, to: title }];
      if (photos.length) ch.push({ field: "photos", from: null, to: photos.length });
      if (!confirm) return { saved: false, preview: true, changes: ch, item, event: null };
      db.submission.push(item);
      for (const ph of photos) {   // the media port's private store (R-M1): nothing is public yet
        const n = db.photo.length % 7 + 1;
        db.photo.push({ id: db.nextId++, submission_id: item.id, event_id: input.event_id, title: ph.title ?? `photo-${db.photo.length + 1}.jpg`,
          url: `/mock/photos/p${n}.svg`, thumb: `/mock/photos/p${n}.svg`, status: "private", uploaded_by: item.submitted_by });
      }
      return { saved: true, preview: false, record_id: item.id, changes: ch, item, event: tool.emits?.always ?? null };
    }
    case "vote": {
      const item = find(input.id);
      const field = input.vote === "approve" ? "votes_for" : "votes_against";
      const ch = [{ field, from: item[field], to: item[field] + 1 }];
      if (!confirm) return { saved: false, preview: true, changes: ch, item, event: null };
      if (item.status !== "review") throw new Refused("invalid_input", item.status === "needs_details" ? "this offer still has open details" : "this item is already decided");
      item[field] += 1;
      if (item.votes_for >= item.threshold) item.status = "approved";
      else if (item.votes_against >= item.threshold) item.status = "rejected";   // the same line both ways (engine AC-R2)
      // The gallery-publish job (#45), run in place: approved photos are published; rejected ones stay private (R-M2, R-M3).
      if (item.status === "approved") for (const ph of db.photo.filter((x) => x.submission_id === item.id)) ph.status = "published";
      const decided = item.status === "approved" || item.status === "rejected";
      if (decided) offers.onDecided(item.id);   // publish, or ask the connector first (R-S7)
      if (db.offers[item.id]) return { saved: true, preview: false, record_id: item.id, changes: ch, item: offers.detail(item.id), event: decided ? tool.emits?.decided : null };
      return { saved: true, preview: false, record_id: item.id, changes: ch, item, event: decided ? tool.emits?.decided : null };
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
    // The decision outbox (#51): what WordPress would post to n8n. The stand-in connector reads and acknowledges it here.
    if (url.pathname === "/__outbox" && req.method === "GET") return send(res, 200, db.outbox.filter((d) => !d.delivered).map((d) => d.message));
    if (url.pathname === "/__outbox/ack" && req.method === "POST") {
      const { delivery_id: id } = await body(req);
      for (const d of db.outbox) if (d.message.delivery_id === id) d.delivered = true;
      return send(res, 200, { ok: true });
    }
    if (url.pathname === "/mock/mail.json") return send(res, 200, fs.readdirSync(MAIL).filter((f) => f.endsWith(".json")).sort().map((f) => JSON.parse(fs.readFileSync(path.join(MAIL, f), "utf8"))));
    if (/^\/app\/(offers(\/\d+)?|e\/\d+)\/?$/.test(url.pathname)) {   // offers by email (#51): the committee's screens and the public class page
      res.writeHead(200, { "content-type": "text/html; charset=utf-8" });
      const boot = {};   // one JSON per screen, in the page
      const evId = Number(url.pathname.match(/^\/app\/e\/(\d+)/)?.[1]);
      const ev = (db.event ?? []).find((e) => e.id === evId && e.status === "publish" && tenantOf(e, "event") === "wpcg");
      if (ev) boot.event = { event: ev, class: offers.publicClass(ev.id) };
      if (/^\/app\/offers\/?$/.test(url.pathname) && COMMITTEE.includes(roleFrom(req, url))) {
        const of = (status) => db.submission.filter((s) => s.status === status).map((s) => offers.detail(s.id));
        boot.offers = { open: of("needs_details"), review: of("review") };
      }
      const data = JSON.stringify(boot).replace(/</g, "\\u003c");
      return res.end(fs.readFileSync(path.join(ROOT, "design/community-ops/wireframes/offers.html"), "utf8").replace('<script>\n"use strict";', () => `<script>window.__BOOT__ = ${data};</script>\n<script>\n"use strict";`));
    }
    // Event photos (#39): the clickthrough screens, their kit and mock photos, and a stand-in for the public app index.
    if (/^\/app\/(e\/\d+\/(photos|gallery)|committee)\/?$/.test(url.pathname)) {
      res.writeHead(200, { "content-type": "text/html; charset=utf-8" });
      return res.end(fs.readFileSync(path.join(ROOT, "design/community-ops/wireframes/event-photos.html")));
    }
    const asset = url.pathname.match(/^\/(mock\/photos|wireframes\/kit)\/([a-z0-9.-]+)$/);
    if (asset) {
      const base = asset[1] === "mock/photos" ? "design/community-ops/mock/photos" : "design/community-ops/wireframes/kit";
      const file = path.join(ROOT, base, asset[2]);
      if (!fs.existsSync(file)) return send(res, 404, { code: "not_found" });
      const type = { svg: "image/svg+xml", css: "text/css", js: "text/javascript" }[asset[2].split(".").pop()] ?? "application/octet-stream";
      res.writeHead(200, { "content-type": type });
      return res.end(fs.readFileSync(file));
    }
    const pub = url.pathname.match(/^\/app\/api\/events\/(\d+)$/);
    if (pub && req.method === "GET") {   // what the public index gives a visitor: the event and its published photos only
      const ev = (db.event ?? []).find((e) => e.id === Number(pub[1]) && e.status === "publish" && tenantOf(e, "event") === "wpcg");
      if (!ev) return send(res, 404, { code: "not_found" });
      const closes = new Date(new Date(ev.end ?? ev.start).getTime() + 7 * 864e5);
      return send(res, 200, { event: ev, class: offers.publicClass(ev.id), photos_open: now() <= closes, photos: db.photo.filter((p) => p.event_id === ev.id && p.status === "published") });
    }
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
