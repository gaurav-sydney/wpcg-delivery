// Drives the throwaway site the way people do: signed-in browsers (jsdom) on the committee's screen, and a visitor.
import fs from "node:fs";
import { execFileSync } from "node:child_process";
import { createRequire } from "node:module";
const { JSDOM } = createRequire(process.env.NODE_PATH + "/x.js")("jsdom");
export const RUN = process.env.WPCG_RUN, SITE = `http://127.0.0.1:${process.env.WPCG_PORT}`;
export const seed = JSON.parse(fs.readFileSync(`${RUN}/seed.json`, "utf8"));
export const sql = (q) => execFileSync("mariadb", ["--no-defaults", "-uroot", "-S", `${RUN}/db.sock`, "-N", "-B", "wp", "-e", q], { encoding: "utf8" }).trim();
export const php = (code) => execFileSync("php", ["-r", `$_SERVER["HTTP_HOST"]="127.0.0.1:${process.env.WPCG_PORT}";$_SERVER["REQUEST_URI"]="/";require getenv("WPCG_RUN")."/site/wp-load.php";${code}`], { encoding: "utf8" });
export const mails = () => (fs.existsSync(`${RUN}/mail.jsonl`) ? fs.readFileSync(`${RUN}/mail.jsonl`, "utf8").trim().split("\n").filter(Boolean).map(JSON.parse) : []);
export const postOf = (id) => { const [status, content] = [sql(`select post_status from wp_posts where ID=${id}`), sql(`select md5(post_content) from wp_posts where ID=${id}`)]; return { status, content }; };
export const log = (item, action) => sql(`select user_id, detail from wp_wpcg_appr_log where item_id=${item} and action='${action}'`).split("\n").filter(Boolean).map((l) => l.split("\t"));
/** The site's config with these settings changed, as a deploy would put it there. Everything else stays as in config/ci.json. */
const conf = `${RUN}/site/wp-content/mu-plugins/wpcg-approvals/config.json`, ci = fs.readFileSync(conf, "utf8");
export const config = (more = {}, less = []) => { const c = { ...JSON.parse(ci), ...more }; for (const k of less) delete c[k]; fs.writeFileSync(conf, JSON.stringify(c)); };
export const votes = (item) => sql(`select user_id, vote, updated_at from wp_wpcg_appr_votes where item_id=${item} order by user_id`);
export const visit = async (url) => { const r = await fetch(url, { redirect: "follow" }); return { status: r.status, text: await r.text(), url: r.url }; };

const jars = {};
export async function signIn(name) {
  if (!name) return "";
  if (jars[name]) return jars[name];
  const r = await fetch(`${SITE}/wp-login.php`, { method: "POST", redirect: "manual", headers: { cookie: "wordpress_test_cookie=WP%20Cookie%20check", "content-type": "application/x-www-form-urlencoded" }, body: new URLSearchParams({ log: name, pwd: "pw", testcookie: "1" }) });
  return (jars[name] = r.headers.getSetCookie().map((c) => c.split(";")[0]).join("; "));
}
export async function api(name, route, body, method) {
  const cookie = await signIn(name);
  const nonce = name ? (await (await fetch(`${SITE}/app/api/approvals/session`, { headers: { cookie } })).json()).nonce : "x";
  const r = await fetch(`${SITE}/app/api/approvals/${route}`, { method: method ?? (body ? "POST" : "GET"), headers: { cookie, "content-type": "application/json", "x-wpcg-nonce": nonce }, body: body ? JSON.stringify(body) : undefined });
  return { status: r.status, body: await r.json().catch(() => ({})) };
}
const visible = (e) => { for (let n = e; n && n.nodeType === 1; n = n.parentElement) if (n.hidden || n.style.display === "none" || (n.classList.contains("fx-sheet") && n.dataset.state !== "open")) return false; return true; };
const clean = (s) => s.replace(/\s+/g, " ").trim();
/** The committee's screen in a browser: what it says, its buttons by their words, and every request it sends. */
export async function screen(name, id) {
  const cookie = await signIn(name), sent = []; let going = 0, broken = "";
  const html = await (await fetch(`${SITE}/app/offers${id ? `/${id}` : ""}`, { headers: { cookie } })).text();
  const { window } = new JSDOM(html, { url: `${SITE}/app/offers${id ? `/${id}` : ""}`, runScripts: "dangerously", pretendToBeVisual: true, beforeParse(w) {
    w.scrollTo = () => {}; w.matchMedia ??= () => ({ matches: false, addEventListener() {}, addListener() {} });
    w.fetch = async (u, o = {}) => { going++; try { if (broken === "offline") throw new TypeError("Failed to fetch"); if (o.method === "POST") sent.push({ route: String(u).split("/approvals/")[1], body: JSON.parse(o.body) }); const h = { ...o.headers, cookie: broken === "signedout" ? "" : cookie }; if (broken === "nonce" && o.method === "POST") { h["X-WPCG-Nonce"] = "old"; broken = ""; } return await fetch(new URL(u, SITE), { method: o.method, body: o.body, headers: h }); } finally { setTimeout(() => going--, 30); } };
  } });
  const doc = window.document;
  const quiet = async () => { await new Promise((r) => setTimeout(r, 40)); while (going) await new Promise((r) => setTimeout(r, 20)); };
  const button = (words) => [...doc.querySelectorAll("button, a")].find((b) => clean(b.textContent) === words && visible(b));
  return { sent, says: () => clean([...doc.querySelectorAll("#app *")].filter((e) => visible(e) && !["SCRIPT", "STYLE"].includes(e.tagName)).map((e) => [...e.childNodes].filter((n) => n.nodeType === 3).map((n) => n.data).join(" ")).join(" ")),
    has: (words) => !!button(words), can: (words) => !!button(words) && !button(words).disabled,
    /** What goes wrong from now on: "nonce" (the next request's proof is a day old), "offline" or "signedout". */
    break: (how) => { broken = how; }, tapLast: async (words) => { const b = [...doc.querySelectorAll("button, a")].filter((x) => clean(x.textContent) === words && visible(x)).at(-1); if (!b) throw new Error(`no button "${words}"`); b.click(); await quiet(); },
    tap: async (words) => { const b = button(words); if (!b) throw new Error(`no button "${words}" on the screen`); b.click(); await quiet(); },
    fill: async (words, text) => { const f = [...doc.querySelectorAll("textarea, input")].find((e) => visible(e) && new RegExp(words, "i").test([e.getAttribute("aria-label"), e.placeholder, e.closest("label")?.textContent, e.id && doc.querySelector(`label[for="${e.id}"]`)?.textContent].join(" "))); if (!f) throw new Error(`no field "${words}"`); f.value = text; f.dispatchEvent(new window.Event("input", { bubbles: true })); f.dispatchEvent(new window.Event("change", { bubbles: true })); await quiet(); },
    close: () => window.close() };
}
let failed = 0, n = 0; const bad = [];
export const ok = (id, good, saw) => { n++; failed += good ? 0 : 1; if (!good) bad.push(`${id} (saw ${JSON.stringify(saw ?? "").slice(0, 90)})`); console.log(`${good ? "PASS" : "FAIL"} ${id}${good || saw === undefined ? "" : `  (saw ${typeof saw === "string" ? saw.slice(0, 300) : JSON.stringify(saw).slice(0, 300)})`}`); };
/** A step that breaks fails its criterion and lets the next criteria run. */
export const step = async (id, fn) => { try { await fn(); } catch (e) { ok(`${id} stopped`, false, e.message); } };
export const done = () => { console.log(`\n${n - failed} passed, ${failed} failed${bad.length ? `: ${bad.join("; ")}` : ""}`); process.exit(failed ? 1 : 0); };
