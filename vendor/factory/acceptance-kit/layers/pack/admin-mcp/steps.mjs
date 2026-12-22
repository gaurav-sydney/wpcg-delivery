// L4 tool pack: admin MCP. Steps that act as a client's AI assistant on the site's admin MCP server (WordPress
// Abilities served through the MCP Adapter), with the assistant account's own key: an application password from the
// environment, ADMIN_MCP_USER and ADMIN_MCP_KEY. The key is never written to a repo, a report or a log.
// Every write goes the way an assistant does it: a preview first, then the same call with confirm: true.
// Values: admin_mcp_path (the server's REST path) and admin_mcp_tool_prefix (the tools' MCP name prefix).
import fs from "node:fs";
import path from "node:path";
import zlib from "node:zlib";

import { NotRun } from "../../../lib/runner.mjs";
import { execFileSync } from "node:child_process";

let MCP_PATH = "/wp-json/fx-admin/mcp";
let PREFIX = "";
const TOOL = (name) => `${PREFIX}${name}`;

function creds() {
  const user = process.env.ADMIN_MCP_USER;
  const key = process.env.ADMIN_MCP_KEY;
  if (!user || !key) throw new NotRun("needs ADMIN_MCP_USER and ADMIN_MCP_KEY (the assistant account's key) in the environment");
  return { user, key: key.replace(/\s+/g, "") };
}

function basic(user, key) {
  return "Basic " + Buffer.from(`${user}:${key}`).toString("base64");
}

/** A JSON-RPC answer from a JSON or event-stream body. */
async function rpcBody(r) {
  const text = await r.text();
  if ((r.headers.get("content-type") || "").includes("text/event-stream")) {
    const data = text.split(/\r?\n/).filter((l) => l.startsWith("data:")).map((l) => l.slice(5).trim()).filter(Boolean);
    return data.length ? JSON.parse(data[data.length - 1]) : null;
  }
  return text ? JSON.parse(text) : null;
}

class Mcp {
  constructor(ctx, user, key) {
    this.ctx = ctx;
    this.auth = basic(user, key);
    this.session = null;
    this.protocol = "2025-06-18";
    this.id = 0;
  }

  async post(body, { auth = this.auth } = {}) {
    const headers = {
      "content-type": "application/json",
      accept: "application/json, text/event-stream",
      authorization: auth,
      "mcp-protocol-version": this.protocol,
      "x-fx-actor": "FRACTEDGE acceptance kit",
    };
    if (this.session) headers["mcp-session-id"] = this.session;
    const r = await this.ctx.fetch(MCP_PATH, { method: "POST", headers, body: JSON.stringify(body) });
    return r;
  }

  async connect() {
    const r = await this.post({
      jsonrpc: "2.0", id: ++this.id, method: "initialize",
      params: { protocolVersion: this.protocol, capabilities: {}, clientInfo: { name: "fractedge-acceptance-kit", version: "0.1" } },
    });
    if (r.status !== 200) throw new Error(`initialize answered ${r.status}`);
    this.session = r.headers.get("mcp-session-id");
    const body = await rpcBody(r);
    if (!body?.result) throw new Error(`initialize gave no result: ${JSON.stringify(body).slice(0, 200)}`);
    if (body.result.protocolVersion) this.protocol = body.result.protocolVersion;
    await this.post({ jsonrpc: "2.0", method: "notifications/initialized" });
    return body.result;
  }

  async rpc(method, params) {
    const r = await this.post({ jsonrpc: "2.0", id: ++this.id, method, params });
    const body = await rpcBody(r);
    return { status: r.status, body };
  }

  async tools() {
    const { body } = await this.rpc("tools/list", {});
    if (!body?.result?.tools) throw new Error(`tools/list failed: ${JSON.stringify(body).slice(0, 200)}`);
    return body.result.tools.map((t) => t.name);
  }

  /** Calls a tool; returns {ok, data, error}. */
  async call(name, args = {}) {
    const { status, body } = await this.rpc("tools/call", { name: TOOL(name), arguments: args });
    if (body?.error) return { ok: false, error: body.error.message || JSON.stringify(body.error), status };
    const res = body?.result;
    if (!res) return { ok: false, error: `no result (HTTP ${status})`, status };
    let data = res.structuredContent;
    if (!data && Array.isArray(res.content)) {
      const text = res.content.find((c) => c.type === "text")?.text;
      try { data = text ? JSON.parse(text) : null; } catch { data = text; }
    }
    if (res.isError) return { ok: false, error: typeof data === "string" ? data : JSON.stringify(data), status };
    return { ok: true, data, status };
  }

  async must(name, args) {
    const r = await this.call(name, args);
    if (!r.ok) throw new Error(`${name} failed: ${String(r.error).slice(0, 300)}`);
    return r.data;
  }

  /** Preview, check it saves nothing, then confirm. Returns the saved answer. */
  async save(name, args) {
    const preview = await this.must(name, args);
    if (preview.saved !== false) throw new Error(`${name} saved without confirm: ${JSON.stringify(preview).slice(0, 200)}`);
    if (preview.preview === false) return preview; // nothing to change
    const saved = await this.must(name, { ...args, confirm: true });
    if (saved.saved !== true) throw new Error(`${name} did not save: ${JSON.stringify(saved).slice(0, 300)}`);
    return saved;
  }
}

function mcp(ctx) {
  if (!ctx.mcp) throw new Error("not connected: start the scenario with \"the assistant is connected to the club admin MCP server\"");
  return ctx.mcp;
}

const list = (s) => s.split(",").map((x) => x.trim()).filter(Boolean);

/** A small PNG (24x24, one colour), made here so the test needs no file. */
function testPng() {
  const w = 24, h = 24;
  const crcTable = Array.from({ length: 256 }, (_, n) => {
    let c = n;
    for (let k = 0; k < 8; k++) c = c & 1 ? 0xedb88320 ^ (c >>> 1) : c >>> 1;
    return c >>> 0;
  });
  const crc = (buf) => {
    let c = 0xffffffff;
    for (const b of buf) c = crcTable[(c ^ b) & 0xff] ^ (c >>> 8);
    return (c ^ 0xffffffff) >>> 0;
  };
  const chunk = (type, data) => {
    const len = Buffer.alloc(4); len.writeUInt32BE(data.length);
    const td = Buffer.concat([Buffer.from(type), data]);
    const c = Buffer.alloc(4); c.writeUInt32BE(crc(td));
    return Buffer.concat([len, td, c]);
  };
  const ihdr = Buffer.alloc(13);
  ihdr.writeUInt32BE(w, 0); ihdr.writeUInt32BE(h, 4); ihdr[8] = 8; ihdr[9] = 2;
  const row = Buffer.concat([Buffer.from([0]), Buffer.alloc(w * 3, 0)]);
  for (let x = 0; x < w; x++) { row[1 + x * 3] = 11; row[2 + x * 3] = 37; row[3 + x * 3] = 69; }
  const raw = Buffer.concat(Array.from({ length: h }, () => row));
  return Buffer.concat([
    Buffer.from([0x89, 0x50, 0x4e, 0x47, 0x0d, 0x0a, 0x1a, 0x0a]),
    chunk("IHDR", ihdr), chunk("IDAT", zlib.deflateSync(raw)), chunk("IEND", Buffer.alloc(0)),
  ]);
}

async function findInPages(m, tool, args, match) {
  for (let page = 1; page <= 50; page++) {
    const d = await m.must(tool, { ...args, page, per_page: 5 });
    const rows = d.items ?? d.posts ?? d.jobs ?? [];
    const hit = rows.find(match);
    if (hit) return hit;
    if (!d.next_page) return null;
  }
  return null;
}

function checkPaging(d, label) {
  for (const k of ["page", "per_page", "total", "pages"]) {
    if (typeof d[k] !== "number") throw new Error(`${label}: no "${k}" in the answer`);
  }
  if (!("next_page" in d)) throw new Error(`${label}: no "next_page" in the answer`);
}

async function checkTwoPages(m, tool, args, label, rowsOf) {
  const one = await m.must(tool, { ...args, page: 1, per_page: 2 });
  checkPaging(one, label);
  const rows1 = rowsOf(one);
  if (rows1.length > 2) throw new Error(`${label}: asked for 2 a page, got ${rows1.length}`);
  if (one.total > 2) {
    if (one.next_page !== 2) throw new Error(`${label}: ${one.total} records but next_page is ${one.next_page}`);
    const two = await m.must(tool, { ...args, page: 2, per_page: 2 });
    const ids1 = new Set(rows1.map((r) => r.id ?? r.post_id ?? r.job_id));
    if (rowsOf(two).some((r) => ids1.has(r.id ?? r.post_id ?? r.job_id))) throw new Error(`${label}: page 2 repeats page 1`);
  } else if (one.next_page !== null) {
    throw new Error(`${label}: one page only but next_page is ${one.next_page}`);
  }
}


// ---- Per-tenant servers (wpcg-delivery #15, 22 Dec 2026): one MCP server per tenant, a key per role ----
// Admin MCP steps: speak MCP (streamable HTTP, JSON-RPC) to a delivery's per-tenant servers. Every step needs only
// http, so it runs anywhere the site answers: CI, the VPS, or the hosting account itself.
// Keys come from KIT_KEY_<ROLE> ("user:app-password"); on a twin target from the twin token "twin:<role>".

const PROTOCOL = "2025-06-18";

function tenantServers(ctx) {
  const s = ctx.values.mcp_servers;
  if (!s || !Object.keys(s).length) throw new NotRun("the suite names no per-tenant mcp_servers");
  return s;
}

function tKeyFor(ctx, role) {
  const env = process.env[`KIT_KEY_${role.toUpperCase()}`];
  if (env) return env;
  if (String(ctx.target).startsWith("twin")) return `twin:${role}`;
  throw new NotRun(`no key for role ${role} on target ${ctx.target} (set KIT_KEY_${role.toUpperCase()})`);
}

function tAuth(key) {
  if (key.startsWith("twin:")) return `Bearer ${key}`;
  return `Basic ${Buffer.from(key).toString("base64")}`;
}

async function tRpc(ctx, body, { auth = ctx.mcp?.auth, session = ctx.mcp?.session, route = ctx.mcp?.route } = {}) {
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

async function tConnect(ctx, tenant, role) {
  const route = tenantServers(ctx)[tenant];
  if (!route) throw new Error(`the suite names no MCP server for tenant ${tenant}`);
  const auth = role && role !== "visitor" ? tAuth(tKeyFor(ctx, role)) : null;
  const found = ctx.mcp?.found ?? {};
  const saved = ctx.mcp?.saved ?? null;
  ctx.mcp = { tenant, role, route, auth, session: null, tools: null, last: null, saved, found };
  const init = await tRpc(ctx, { jsonrpc: "2.0", id: 1, method: "initialize",
    params: { protocolVersion: PROTOCOL, capabilities: {}, clientInfo: { name: "fractedge-acceptance-kit", version: "1" } } });
  ctx.mcp.initStatus = init.status;
  if (init.status !== 200) return init;
  ctx.mcp.session = init.session;
  await tRpc(ctx, { jsonrpc: "2.0", method: "notifications/initialized" });
  return init;
}

function tCategory(ctx) {
  return (ctx.values.mcp_categories ?? {})[ctx.mcp.tenant] ?? "";
}

function tShort(ctx, name) {
  const p = `${tCategory(ctx)}-`;
  return p !== "-" && name.startsWith(p) ? name.slice(p.length) : name;
}

async function tListTools(ctx) {
  const r = await tRpc(ctx, { jsonrpc: "2.0", id: 2, method: "tools/list" });
  if (r.status !== 200 || !r.json?.result) throw new Error(`tools/list answered ${r.status}: ${r.text.slice(0, 200)}`);
  ctx.mcp.tools = r.json.result.tools;
  return ctx.mcp.tools;
}

function tFill(ctx, raw) {
  return raw.replace(/\{saved\}/g, String(ctx.mcp.saved ?? 0)).replace(/\{found:([^}]+)\}/g, (_, k) => {
    if (!(k in ctx.mcp.found)) throw new Error(`no item "${k}" was found earlier in the scenario`);
    return String(ctx.mcp.found[k]);
  });
}

function tAnswer(json) {
  const r = json?.result;
  if (!r) return { error: json?.error?.message ?? "no result", data: null };
  const text = (r.content ?? []).map((c) => c.text ?? "").join(" ");
  let data = r.structuredContent ?? null;
  if (!data) { try { data = JSON.parse(text); } catch { data = null; } }
  return { error: r.isError ? (text || "error") : null, data, text };
}

async function tCall(ctx, tool, args, fullName = false) {
  if (!ctx.mcp?.session) throw new Error("not connected to an MCP server");
  const name = fullName ? tool : `${tCategory(ctx)}-${tool}`;
  const r = await tRpc(ctx, { jsonrpc: "2.0", id: 3, method: "tools/call", params: { name, arguments: args } });
  ctx.mcp.last = { status: r.status, ...tAnswer(r.json), raw: r.text };
  if (ctx.mcp.last.data?.record_id && ctx.mcp.last.data?.saved) ctx.mcp.saved = ctx.mcp.last.data.record_id;
  return ctx.mcp.last;
}

function tItems(ctx) {
  const d = ctx.mcp.last?.data;
  if (!d || !Array.isArray(d.items)) throw new Error(`the answer has no items: ${(ctx.mcp.last?.text ?? ctx.mcp.last?.raw ?? "").slice(0, 200)}`);
  return d.items;
}

export const steps = [
  {
    pattern: /^the assistant is connected to the club admin MCP server$/, needs: "http",
    async run(ctx) {
      const { user, key } = creds();
      MCP_PATH = ctx.values.admin_mcp_path ?? MCP_PATH;
      PREFIX = ctx.values.admin_mcp_tool_prefix ?? PREFIX;
      ctx.mcp = new Mcp(ctx, user, key);
      await ctx.mcp.connect();
    },
  },
  {
    pattern: /^the assistant's tools include "([^"]+)"$/, needs: "http",
    async run(ctx, names) {
      const have = new Set(await mcp(ctx).tools());
      const missing = list(names).filter((n) => !have.has(TOOL(n)));
      if (missing.length) throw new Error(`missing tools: ${missing.join(", ")}`);
    },
  },
  {
    pattern: /^the assistant's tools leave out "([^"]+)"$/, needs: "http",
    async run(ctx, names) {
      const have = new Set(await mcp(ctx).tools());
      const shown = list(names).filter((n) => have.has(TOOL(n)));
      if (shown.length) throw new Error(`tools that should be hidden are listed: ${shown.join(", ")}`);
    },
  },
  {
    pattern: /^calling "([^"]+)" is refused$/, needs: "http",
    async run(ctx, name) {
      const r = await mcp(ctx).call(name, { plan_id: 1, price: 1 });
      if (r.ok) throw new Error(`${name} ran for the assistant: ${JSON.stringify(r.data).slice(0, 200)}`);
    },
  },
  {
    pattern: /^the assistant's key is refused at "([^"]+)"$/, needs: "http",
    async run(ctx, p) {
      const { user, key } = creds();
      const r = await ctx.fetch(p, { headers: { authorization: basic(user, key) } });
      if (r.status !== 401 && r.status !== 403) throw new Error(`${p} answered ${r.status} for the assistant's key`);
    },
  },
  {
    pattern: /^the assistant's key can't write to "([^"]+)"$/, needs: "http",
    async run(ctx, p) {
      const { user, key } = creds();
      const r = await ctx.fetch(p, {
        method: "POST",
        headers: { authorization: basic(user, key), "content-type": "application/json" },
        body: JSON.stringify({ title: "[test] Muse should not write here", status: "draft" }),
      });
      if (r.status !== 401 && r.status !== 403) throw new Error(`POST ${p} answered ${r.status} for the assistant's key`);
    },
  },
  {
    pattern: /^the assistant's key is refused by XML-RPC$/, needs: "http",
    async run(ctx) {
      const { user, key } = creds();
      const esc = (v) => v.replace(/&/g, "&amp;").replace(/</g, "&lt;");
      const body = `<?xml version="1.0"?><methodCall><methodName>wp.getUsersBlogs</methodName><params><param><value>${esc(user)}</value></param><param><value>${esc(key)}</value></param></params></methodCall>`;
      const r = await ctx.fetch("/xmlrpc.php", { method: "POST", headers: { "content-type": "text/xml" }, body });
      const text = await r.text();
      if (r.status < 400 && !/faultCode/.test(text)) throw new Error("XML-RPC accepted the assistant's key");
    },
  },
  {
    pattern: /^the assistant's key doesn't sign in through "([^"]+)"$/, needs: "http",
    async run(ctx, p) {
      const { user, key } = creds();
      const r = await ctx.fetch(p, {
        method: "POST",
        redirect: "manual",
        headers: { "content-type": "application/x-www-form-urlencoded", cookie: "wordpress_test_cookie=WP%20Cookie%20check" },
        body: new URLSearchParams({ log: user, pwd: key, testcookie: "1" }).toString(),
      });
      const cookies = (r.headers.getSetCookie?.() || [r.headers.get("set-cookie") || ""]).join(";");
      if (/wordpress_logged_in/.test(cookies)) throw new Error(`${p} signed the assistant in with its key`);
    },
  },
  {
    pattern: /^a wrong key is refused by the club admin MCP server$/, needs: "http",
    async run(ctx) {
      const { user } = creds();
      const r = await mcp(ctx).post(
        { jsonrpc: "2.0", id: 999, method: "tools/list", params: {} },
        { auth: basic(user, "abcd efgh ijkl mnop qrst uvwx") },
      );
      if (r.status !== 401 && r.status !== 403) throw new Error(`a wrong key got ${r.status}`);
    },
  },
  {
    pattern: /^each content type in "([^"]+)" lists one page at a time with a total$/, needs: "http",
    async run(ctx, types) {
      for (const type of list(types)) {
        await checkTwoPages(mcp(ctx), "list-content", { type }, type, (d) => d.items);
      }
    },
  },
  {
    pattern: /^news posts list one page at a time with a total$/, needs: "http",
    async run(ctx) {
      await checkTwoPages(mcp(ctx), "list-posts", {}, "news posts", (d) => d.posts);
    },
  },
  {
    pattern: /^jobs list one page at a time with a total$/, needs: "http",
    async run(ctx) {
      await checkTwoPages(mcp(ctx), "list-jobs", {}, "jobs", (d) => d.jobs);
    },
  },
  {
    pattern: /^the gallery lists its albums$/, needs: "http",
    async run(ctx) {
      const d = await mcp(ctx).must("list-gallery", {});
      if (!Array.isArray(d.albums) || !d.albums.length) throw new Error("no albums listed");
    },
  },
  {
    pattern: /^newsletters list their editions$/, needs: "http",
    async run(ctx) {
      const d = await mcp(ctx).must("list-newsletters", {});
      if (!Array.isArray(d.editions) || !d.editions.length) throw new Error("no editions listed");
    },
  },
  {
    pattern: /^the assistant asks to add a "([^"]+)" record titled "([^"]+)" without confirming$/, needs: "http",
    async run(ctx, type, title) {
      ctx.answer = await mcp(ctx).must("save-content", { type, fields: { title }, status: "draft" });
    },
  },
  {
    pattern: /^the answer is a preview with the changes$/, needs: "http",
    async run(ctx) {
      const a = ctx.answer;
      if (!a || a.preview !== true || a.saved !== false || !a.changes || !Object.keys(a.changes).length) {
        throw new Error(`not a preview: ${JSON.stringify(a).slice(0, 200)}`);
      }
    },
  },
  {
    pattern: /^no "([^"]+)" record titled "([^"]+)" exists$/, needs: "http",
    async run(ctx, type, title) {
      const hit = await findInPages(mcp(ctx), "list-content", { type, search: title }, (r) => r.title === title);
      if (hit) throw new Error(`a preview saved a record: ${hit.id}`);
    },
  },
  {
    pattern: /^the assistant adds a draft "([^"]+)" record with '(.+)'$/, needs: "http",
    async run(ctx, type, json) {
      const fields = JSON.parse(json);
      const saved = await mcp(ctx).save("save-content", { type, fields, status: "draft" });
      ctx.record = { type, id: saved.record_id, expect: fields };
      ctx.answer = saved;
    },
  },
  {
    pattern: /^the assistant adds a draft "([^"]+)" record with '(.+)' and the picture as "([^"]+)"$/, needs: "http",
    async run(ctx, type, json, field) {
      if (!ctx.picture) throw new Error("no picture uploaded in this scenario");
      const fields = { ...JSON.parse(json), [field]: ctx.picture };
      const saved = await mcp(ctx).save("save-content", { type, fields, status: "draft" });
      ctx.record = { type, id: saved.record_id, expect: fields };
    },
  },
  {
    pattern: /^the new record is listed when paging through "([^"]+)"$/, needs: "http",
    async run(ctx, type) {
      const hit = await findInPages(mcp(ctx), "list-content", { type, status: "draft" }, (r) => r.id === ctx.record.id);
      if (!hit) throw new Error(`record ${ctx.record.id} not found in any page of ${type}`);
      if (hit.status !== "draft") throw new Error(`record ${ctx.record.id} is ${hit.status}, not a draft`);
    },
  },
  {
    pattern: /^the assistant changes the record with '(.+)'$/, needs: "http",
    async run(ctx, json) {
      const change = JSON.parse(json);
      ctx.answer = await mcp(ctx).save("save-content", { type: ctx.record.type, item_id: ctx.record.id, fields: change });
      ctx.record.expect = { ...ctx.record.expect, ...change };
    },
  },
  {
    pattern: /^the record shows the change$/, needs: "http",
    async run(ctx) {
      const d = await mcp(ctx).must("list-content", { type: ctx.record.type, item_id: ctx.record.id });
      const f = d.items[0].fields;
      for (const [k, v] of Object.entries(ctx.record.expect)) {
        if (String(f[k]) !== String(v)) throw new Error(`${k} is ${JSON.stringify(f[k])}, expected ${JSON.stringify(v)}`);
      }
      if (d.items[0].status !== "draft") throw new Error(`the change made it ${d.items[0].status}`);
    },
  },
  {
    pattern: /^the change was saved to the change log$/, needs: "http",
    async run(ctx) {
      if (!(ctx.answer?.log_id > 0)) throw new Error(`no change log entry: ${JSON.stringify(ctx.answer).slice(0, 200)}`);
    },
  },
  {
    pattern: /^the assistant uploads a small test picture with alt text "([^"]+)"$/, needs: "http",
    async run(ctx, alt) {
      const saved = await mcp(ctx).save("upload-image", {
        data_base64: testPng().toString("base64"), filename: "muse-acceptance-test.png", alt, title: alt,
      });
      ctx.picture = saved.record_id;
      if (!(ctx.picture > 0)) throw new Error("no image id");
    },
  },
  {
    pattern: /^the record's "([^"]+)" is the uploaded picture$/, needs: "http",
    async run(ctx, field) {
      const d = await mcp(ctx).must("list-content", { type: ctx.record.type, item_id: ctx.record.id });
      const v = d.items[0].fields[field];
      if (v?.image_id !== ctx.picture) throw new Error(`${field} is ${JSON.stringify(v)}, expected image ${ctx.picture}`);
    },
  },
  {
    pattern: /^the assistant writes a draft news post titled "([^"]+)" with the picture$/, needs: "http",
    async run(ctx, title) {
      const saved = await mcp(ctx).save("save-post", {
        title, content: "This is a test post written by the acceptance kit through the assistant's key.",
        excerpt: "Test post.", image_id: ctx.picture, status: "draft",
      });
      ctx.post = saved.record_id;
    },
  },
  {
    pattern: /^the post is listed when paging through news posts$/, needs: "http",
    async run(ctx) {
      const hit = await findInPages(mcp(ctx), "list-posts", { status: "draft" }, (r) => r.post_id === ctx.post);
      if (!hit) throw new Error(`post ${ctx.post} not found in any page`);
    },
  },
  {
    pattern: /^the assistant changes the post's title to "([^"]+)"$/, needs: "http",
    async run(ctx, title) {
      await mcp(ctx).save("save-post", { post_id: ctx.post, title });
    },
  },
  {
    pattern: /^the post shows the title "([^"]+)" and the picture$/, needs: "http",
    async run(ctx, title) {
      const d = await mcp(ctx).must("list-posts", { post_id: ctx.post });
      const p = d.posts[0];
      if (p.title !== title) throw new Error(`title is "${p.title}"`);
      if (p.image_id !== ctx.picture) throw new Error(`image is ${p.image_id}, expected ${ctx.picture}`);
      if (p.status !== "draft") throw new Error(`post is ${p.status}, not a draft`);
    },
  },
  {
    pattern: /^the post's author is "([^"]+)"$/, needs: "http",
    async run(ctx, name) {
      const d = await mcp(ctx).must("list-posts", { post_id: ctx.post });
      const author = d.posts?.[0]?.author;
      if (author !== name) throw new Error(`the post's author is "${author}", not "${name}"`);
    },
  },
  {
    pattern: /^the assistant adds the picture to the gallery album "([^"]+)"$/, needs: "http",
    async run(ctx, album) {
      ctx.answer = await mcp(ctx).save("add-gallery-photos", { album, image_ids: [ctx.picture] });
    },
  },
  {
    pattern: /^the assistant adds the picture to the gallery album "([^"]+)" again$/, needs: "http",
    async run(ctx, album) {
      ctx.answer = await mcp(ctx).must("add-gallery-photos", { album, image_ids: [ctx.picture] });
    },
  },
  {
    pattern: /^the gallery lists the album "([^"]+)" with the picture$/, needs: "http",
    async run(ctx, album) {
      const d = await mcp(ctx).must("list-gallery", {});
      const a = d.albums.find((x) => x.title === album);
      if (!a) throw new Error(`no album "${album}"`);
      if (!a.image_ids.includes(ctx.picture)) throw new Error(`album has ${a.image_ids.join(", ")}, not ${ctx.picture}`);
    },
  },
  {
    pattern: /^the answer says there is nothing to change$/, needs: "http",
    async run(ctx) {
      if (ctx.answer?.saved !== false || !/nothing to change/i.test(ctx.answer?.message ?? "")) {
        throw new Error(`expected "nothing to change": ${JSON.stringify(ctx.answer).slice(0, 200)}`);
      }
    },
  },
  {
    pattern: /^replacing the latest newsletter's summary shows a preview and saves nothing$/, needs: "http",
    async run(ctx) {
      const m = mcp(ctx);
      const before = await m.must("list-newsletters", {});
      const latest = before.editions[0];
      const p = await m.must("replace-newsletter", { key: latest.key, summary: `${latest.summary} (test preview)` });
      if (p.preview !== true || p.saved !== false) throw new Error(`not a preview: ${JSON.stringify(p).slice(0, 200)}`);
      const after = await m.must("list-newsletters", {});
      if (after.editions[0].summary !== latest.summary) throw new Error("the preview changed the newsletter");
    },
  },
  {
    pattern: /^"([^"]+)" at (\d+) px wide shows the site header and footer with nothing wider than the window$/, needs: "browser",
    async run(ctx, p, width) {
      const page = await ctx.page();
      await page.setViewportSize({ width: Number(width), height: 900 });
      const r = await page.goto(ctx.url(p), { waitUntil: "load" });
      if (!r || r.status() >= 400) throw new Error(`${p} answered ${r?.status()}`);
      const out = await page.evaluate(() => ({
        header: !!document.querySelector("header"),
        footer: !!document.querySelector("footer"),
        wide: document.documentElement.scrollWidth - window.innerWidth,
        php: /(Fatal error|Warning:|Notice:|Deprecated:)/.test(document.body.innerText),
      }));
      const dir = process.env.FRACTEDGE_SCREENSHOT_DIR;
      if (dir) {
        fs.mkdirSync(dir, { recursive: true });
        const name = `${ctx.target}-${p.replace(/[^a-z0-9]+/gi, "-").replace(/^-|-$/g, "") || "home"}-${width}.png`;
        await page.screenshot({ path: path.join(dir, name), fullPage: false });
      }
      if (!out.header || !out.footer) throw new Error(`${p}: header ${out.header}, footer ${out.footer}`);
      if (out.wide > 1) throw new Error(`${p} is ${out.wide} px wider than a ${width} px window`);
      if (out.php) throw new Error(`${p} shows a PHP message`);
    },
  },
  // ---- per-tenant steps ----
  {
    pattern: /^I am signed in to the "([a-z0-9-]+)" MCP server as "([a-z_]+)"$/, needs: "http",
    async run(ctx, tenant, role) {
      const r = await tConnect(ctx, tenant, role);
      if (r.status !== 200) throw new Error(`initialize answered ${r.status}: ${r.text.slice(0, 200)}`);
    },
  },
  {
    pattern: /^I am signed in to the first MCP server as its first admin role$/, needs: "http",
    async run(ctx) {
      const [tenant] = Object.keys(tenantServers(ctx));
      const role = (ctx.values.mcp_admin_roles ?? {})[tenant];
      if (!role) throw new Error("the suite names no mcp_admin_roles for its first server");
      const r = await tConnect(ctx, tenant, role);
      if (r.status !== 200) throw new Error(`initialize answered ${r.status}`);
    },
  },
  {
    pattern: /^I connect to the "([a-z0-9-]+)" MCP server as "([a-z_]+)"$/, needs: "http",
    async run(ctx, tenant, role) { await tConnect(ctx, tenant, role); },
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
      for (const [tenant, route] of Object.entries(tenantServers(ctx))) {
        const r = await tRpc(ctx, { jsonrpc: "2.0", id: 1, method: "initialize", params: { protocolVersion: PROTOCOL, capabilities: {}, clientInfo: { name: "kit", version: "1" } } }, { auth: null, session: null, route });
        if (r.status !== 401) throw new Error(`${tenant} (${route}) answered ${r.status} with no key, not 401`);
      }
    },
  },
  {
    pattern: /^I list the tools$/, needs: "http",
    run: (ctx) => tListTools(ctx),
  },
  {
    pattern: /^the tools are exactly "([^"]+)"$/, needs: "http",
    async run(ctx, list) {
      const want = list.split(/,\s*/).sort();
      const got = (ctx.mcp.tools ?? await tListTools(ctx)).map((t) => tShort(ctx, t.name)).sort();
      if (JSON.stringify(want) !== JSON.stringify(got)) throw new Error(`tools are ${got.join(", ")}; expected ${want.join(", ")}`);
    },
  },
  {
    pattern: /^the tools include "([^"]+)"$/, needs: "http",
    async run(ctx, list) {
      const got = new Set((ctx.mcp.tools ?? await tListTools(ctx)).map((t) => tShort(ctx, t.name)));
      const missing = list.split(/,\s*/).filter((t) => !got.has(t));
      if (missing.length) throw new Error(`missing tools: ${missing.join(", ")} (have ${[...got].join(", ")})`);
    },
  },
  {
    pattern: /^the tools do not include "([^"]+)"$/, needs: "http",
    async run(ctx, list) {
      const got = new Set((ctx.mcp.tools ?? await tListTools(ctx)).map((t) => tShort(ctx, t.name)));
      const present = list.split(/,\s*/).filter((t) => got.has(t));
      if (present.length) throw new Error(`tools that should be hidden are listed: ${present.join(", ")}`);
    },
  },
  {
    pattern: /^every write tool has a confirm input$/, needs: "http",
    async run(ctx) {
      const bad = (ctx.mcp.tools ?? []).filter((t) => /(save|trash|end|submit|vote|set)-/.test(tShort(ctx, t.name)))
        .filter((t) => !t.inputSchema?.properties?.confirm);
      if (bad.length) throw new Error(`write tools without confirm: ${bad.map((t) => t.name).join(", ")}`);
    },
  },
  {
    pattern: /^I call "([a-z0-9-]+)" with (\{.*\})$/, needs: "http",
    async run(ctx, tool, json) { await tCall(ctx, tool, JSON.parse(tFill(ctx, json))); },
  },
  {
    pattern: /^I call the tool "([a-z0-9-]+)" by its full name with (\{.*\})$/, needs: "http",
    async run(ctx, tool, json) { await tCall(ctx, tool, JSON.parse(tFill(ctx, json)), true); },
  },
  {
    pattern: /^I call "([a-z0-9-]+)"$/, needs: "http",
    async run(ctx, tool) { await tCall(ctx, tool, {}); },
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
    async run(ctx) { if (!tItems(ctx).length) throw new Error("the answer lists no items"); },
  },
  {
    pattern: /^every item in the answer belongs to "([a-z0-9-]+)"$/, needs: "http",
    async run(ctx, tenant) {
      const wrong = tItems(ctx).filter((i) => i.tenant !== tenant);
      if (wrong.length) throw new Error(`items of another tenant: ${wrong.map((i) => `${i.id} ${i.title} (${i.tenant})`).join("; ")}`);
    },
  },
  {
    pattern: /^the answer lists "([^"]+)"$/, needs: "http",
    async run(ctx, title) {
      if (!tItems(ctx).some((i) => String(i.title).includes(title))) throw new Error(`"${title}" is not in the answer`);
    },
  },
  {
    pattern: /^the answer does not list "([^"]+)"$/, needs: "http",
    async run(ctx, title) {
      if (tItems(ctx).some((i) => String(i.title).includes(title))) throw new Error(`"${title}" is in the answer`);
    },
  },
  {
    pattern: /^the answer lists a change by "([a-z0-9-]+)"$/, needs: "http",
    async run(ctx, tool) {
      if (!tItems(ctx).some((i) => String(i.tool).endsWith(tool))) throw new Error(`no change by ${tool} in the answer`);
    },
  },
  {
    pattern: /^I note the item "([^"]+)" as "([a-z0-9-]+)"$/, needs: "http",
    async run(ctx, title, key) {
      const hit = tItems(ctx).find((i) => String(i.title).includes(title));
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
      const route = tenantServers(ctx)[tenant];
      const r = await tRpc(ctx, { jsonrpc: "2.0", id: 1, method: "initialize", params: { protocolVersion: PROTOCOL, capabilities: {}, clientInfo: { name: "kit", version: "1" } } }, { auth: ctx.mcp.auth, session: null, route });
      if (r.status < 400 && !(r.json?.error)) {
        // signed in, but the server may still offer no tools to this role
        const s = r.session;
        const l = await tRpc(ctx, { jsonrpc: "2.0", id: 2, method: "tools/list" }, { auth: ctx.mcp.auth, session: s, route });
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
      // Wait for the call the press starts: a load state already reached resolves at once (found in CI, 22 Dec).
      const answered = page.waitForResponse((r) => r.request().method() !== "GET", { timeout: 10000 }).catch(() => {});
      await row.getByRole("button", { name: label }).click();
      await answered;
      await page.waitForTimeout(100);   // let the page render the answer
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
