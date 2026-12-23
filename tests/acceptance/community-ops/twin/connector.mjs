#!/usr/bin/env node
// The connector stand-in (#51, F-109): plays n8n's two flows against the twin, through the same door and key n8n will use.
// It holds no rule: it moves a mail in, and turns "wants booking_link" into a booking on a pretend TidyCal.
//
//   connector.mjs mail 01 [--copy demo]          mail-in: hand mock mail 01 to wpcg/intake
//   connector.mjs bookings [--twice] [--expect N] class-booking: deliver the waiting decisions; --twice delivers each one
//                                                 again, as a retry would; --expect fails unless N bookings were made
import { execFileSync } from "node:child_process";
import fs from "node:fs";
import os from "node:os";
import path from "node:path";
import { fileURLToPath } from "node:url";

const ROOT = path.resolve(path.dirname(fileURLToPath(import.meta.url)), "../../../..");
const BASE = process.env.TWIN_URL ?? "http://127.0.0.1:8787";
const [cmd, ...rest] = process.argv.slice(2);
const opt = (n) => { const i = rest.indexOf(n); return i < 0 ? undefined : rest[i + 1]; };

const headers = { "content-type": "application/json", authorization: "Bearer twin:wpcg_connector" };
let session;
async function rpc(method, params) {
  const r = await fetch(`${BASE}/wp-json/wpcg/mcp`, { method: "POST", headers: { ...headers, ...(session ? { "mcp-session-id": session } : {}) }, body: JSON.stringify({ jsonrpc: "2.0", id: 1, method, params }) });
  session = r.headers.get("mcp-session-id") ?? session;
  return (await r.json()).result;
}
async function call(tool, args) {
  if (!session) await rpc("initialize", {});
  const r = await rpc("tools/call", { name: `wpcg-admin-${tool}`, arguments: args });
  if (r.isError) throw new Error(`${tool}: ${r.content[0].text}`);
  return r.structuredContent;
}

const fail = (m) => { console.error(m); process.exit(1); };

if (cmd === "mail") {
  const dir = path.join(ROOT, "design/community-ops/mock/mail");
  const { mail } = JSON.parse(fs.readFileSync(path.join(dir, fs.readdirSync(dir).find((f) => f.startsWith(rest[0]))), "utf8"));
  const copy = opt("--copy");
  if (copy) for (const k of ["message_id", "thread_ref"]) mail[k] = mail[k].replace("@", `.${copy}@`);
  const out = await call("intake", { channel: "email", mail, confirm: true });
  console.log(`${out.item.title}: ${out.item.status}${out.item.missing.length ? `, open: ${out.item.missing.join(", ")}` : ""} (#${out.item.id})`);
} else if (cmd === "bookings") {
  const decisions = await (await fetch(`${BASE}/__outbox`)).json();
  const file = path.join(fs.mkdtempSync(path.join(os.tmpdir(), "decisions-")), "decisions.json");
  fs.writeFileSync(file, JSON.stringify(decisions));
  execFileSync("python3", [path.join(ROOT, "capabilities/content/interest-to-publish/tests/verify_contracts.py"), "--decisions", file], { stdio: "inherit" });
  const tidycal = new Map(); let created = 0;
  // The provision step as n8n has it (read 24 Dec): find the booking type by slug, else create it; answer booking_id and booking_url.
  const provision = ({ unique_id }) => {
    const slug = `wpcg-class-${unique_id.toLowerCase()}`;
    if (!tidycal.has(slug)) { tidycal.set(slug, `${1000 + tidycal.size}`); created++; }
    return { booking_id: tidycal.get(slug), booking_url: `https://tidycal.example/${slug}` };
  };
  for (const d of decisions) for (let turn = 0; turn < (rest.includes("--twice") ? 2 : 1); turn++) {
    for (const b of d.bookings ?? []) {
      const made = provision({ ...b, request_id: d.delivery_id });
      const out = await call("attach-booking", { id: d.submission_id, unique_id: b.unique_id, booking_ref: made.booking_id, booking_url: made.booking_url, confirm: true });
      if (turn === 1 && (out.event || out.changes[0].field !== "(none)")) fail(`the second delivery of ${d.delivery_id} changed something`);
    }
    await fetch(`${BASE}/__outbox/ack`, { method: "POST", headers, body: JSON.stringify({ delivery_id: d.delivery_id }) });
  }
  console.log(`${decisions.length} decision(s) delivered, ${created} booking(s) made`);
  if (opt("--expect") !== undefined && created !== Number(opt("--expect"))) fail(`expected ${opt("--expect")} booking(s)`);
} else fail("use: connector.mjs mail <number> [--copy name] | bookings [--twice] [--expect N]");
