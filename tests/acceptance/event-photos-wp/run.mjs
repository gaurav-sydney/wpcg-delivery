// Event photos on a private WordPress copy (tools/wp_private_copy.sh starts it). HTTP from outside, as a phone would,
// with WP-CLI only to look inside (Drive calls, mail, files). Each check names its acceptance criterion (#71-#79).
import { execSync, execFileSync } from "node:child_process";
import { readFileSync, writeFileSync, mkdtempSync } from "node:fs";
import { tmpdir } from "node:os";
import { join } from "node:path";
import { randomUUID } from "node:crypto";

const BASE = process.env.BASE, SEED = JSON.parse(readFileSync(process.env.SEED, "utf8"));
const [WPBIN, ...WPARGS] = process.env.WPCLI.split(" ");
const wp = (php) => execFileSync(WPBIN, [...WPARGS, "eval", php], { encoding: "utf8" }).trim();
const results = [];
const check = async (ac, name, fn) => {
  try { await fn(); results.push(["PASS", ac, name]); } catch (e) { results.push(["FAIL", ac, name, String(e.message || e).slice(0, 300)]); }
};
const eq = (a, b, what) => { if (a !== b) throw new Error(`${what}: expected ${JSON.stringify(b)}, got ${JSON.stringify(a)}`); };
const ok = (v, what) => { if (!v) throw new Error(what); };

// A small JPEG made by PHP's GD, so the server's real-type check sees a real photo.
const dir = mkdtempSync(join(tmpdir(), "photos-"));
const jpeg = (name, w = 800, h = 600) => {
  const f = join(dir, name);
  execSync(`php -r '$i=imagecreatetruecolor(${w},${h}); imagefilledrectangle($i,0,0,${w},${h},imagecolorallocate($i,30,40,90)); imagejpeg($i, "${f}", 85);'`);
  return f;
};

class Client {
  constructor() { this.jar = {}; this.nonce = ""; }
  cookie() { return Object.entries(this.jar).map(([k, v]) => `${k}=${v}`).join("; "); }
  keep(r) { for (const c of r.headers.getSetCookie?.() || []) { const [kv] = c.split(";"); const i = kv.indexOf("="); this.jar[kv.slice(0, i)] = kv.slice(i + 1); } }
  async req(path, opts = {}) {
    const r = await fetch(BASE + path, { redirect: "manual", ...opts, headers: { cookie: this.cookie(), ...(this.nonce ? { "X-WPCG-Nonce": this.nonce } : {}), origin: BASE, ...(opts.headers || {}) } });
    this.keep(r); return r;
  }
  async json(path, opts) { const r = await this.req(path, opts); const b = await r.json().catch(() => ({})); return { status: r.status, body: b, headers: r.headers }; }
  async login(user) {
    this.jar.wordpress_test_cookie = "WP%20Cookie%20check";
    const body = new URLSearchParams({ log: user, pwd: "private-copy-only", "wp-submit": "Log In", testcookie: "1", redirect_to: BASE + "/" });
    const r = await this.req("/wp-login.php", { method: "POST", body, headers: { "content-type": "application/x-www-form-urlencoded" } });
    ok(r.status === 302, `login ${user}: status ${r.status}`);
    this.nonce = (await this.json("/app/api/photos/session")).body.nonce; ok(this.nonce, `no nonce for ${user}`);
    return this;
  }
  async send(eventId, files, { terms = true, key = "" } = {}) {
    const fd = new FormData();
    fd.append("event_id", String(eventId)); fd.append("accept_terms", terms ? "true" : "false");
    for (const f of files) fd.append("photos[]", new Blob([readFileSync(f)], { type: "image/jpeg" }), f.split("/").pop());
    return this.json("/app/api/photos/submit", { method: "POST", body: fd, headers: key ? { "X-WPCG-Upload-Key": key } : {} });
  }
  post(path, data) { return this.json(path, { method: "POST", body: JSON.stringify(data), headers: { "content-type": "application/json" } }); }
}

const visitor = new Client();
const guest = await new Client().login("guest1");
const other = await new Client().login("guest2");
const committee = await new Client().login("committee1");
const photoIds = (itemId) => JSON.parse(wp(`global $wpdb; echo wp_json_encode(array_map("intval", $wpdb->get_col($wpdb->prepare("SELECT id FROM {$wpdb->prefix}wpcg_photos WHERE item_id = %d ORDER BY id", ${itemId}))));`));
// Configuration lives in the engine's settings (option wpcg_appr_settings): key photos, and the door photos.
const photosConfig = (patch) => wp(`$s = get_option("wpcg_appr_settings", array()); $s["photos"] = array_merge((array) ($s["photos"] ?? array()), json_decode(${JSON.stringify(JSON.stringify(patch))}, true)); foreach ($s["photos"] as $k => $v) if (null === $v) unset($s["photos"][$k]); update_option("wpcg_appr_settings", $s, false);`);
const doors = (list) => wp(`$s = get_option("wpcg_appr_settings", array()); $s["doors"] = json_decode(${JSON.stringify(JSON.stringify(list))}, true); update_option("wpcg_appr_settings", $s, false);`);
const driveCalls = () => JSON.parse(wp('echo wp_json_encode(get_option("pc_drive_calls", array()));'));

// Baseline: what staging already showed (S2 #43).
let first;
await check("AC-M1", "a visitor cannot send photos", async () => { eq((await visitor.send(SEED.open, [jpeg("v.jpg")])).status, 403, "status"); });
await check("AC-M2", "no terms is refused", async () => { eq((await guest.send(SEED.open, [jpeg("t.jpg")], { terms: false })).body.code, "terms_required", "code"); });
await check("AC-M3", "a closed event is refused", async () => { eq((await guest.send(SEED.closed, [jpeg("c.jpg")])).body.code, "photos_closed", "code"); });

// P1 #71: slow phones.
await check("AC-Q4", "the server answers without waiting for Drive, and the copy is made afterwards", async () => {
  wp('delete_option("pc_drive_calls");');
  const r = await guest.send(SEED.open, [jpeg("a1.jpg"), jpeg("a2.jpg")], { key: randomUUID() });
  eq(r.status, 200, `status (${JSON.stringify(r.body).slice(0, 200)})`); first = r.body.record_id;
  const mine = (c) => c.action === "store" && photoIds(first).includes(Number(c.photo_id));
  eq(driveCalls().filter(mine).length, 0, "Drive stores during the request");
  wp("do_action('wpcg_photos_drive_push');");
  eq(driveCalls().filter(mine).length, 2, "Drive stores after the push");
});
await check("AC-Q3", "the same upload sent twice makes one submission", async () => {
  const key = randomUUID(), f = jpeg("d1.jpg");
  const a = await guest.send(SEED.open, [f], { key }), b = await guest.send(SEED.open, [f], { key });
  eq(a.status, 200, "first"); eq(b.status, 200, "second"); eq(b.body.record_id, a.body.record_id, "same submission");
});

// P2 #72: who sees waiting photos.
await check("AC-Q5", "another signed-in user cannot see someone else's waiting photos", async () => {
  const pid = photoIds(first)[0];
  eq((await other.json(`/app/api/photos/list?submission_id=${first}`)).status, 403, "list");
  eq((await other.req(`/app/api/photos/thumb/${pid}`)).status, 403, "thumb");
  eq((await guest.req(`/app/api/photos/thumb/${pid}`)).status, 200, "the sender sees it");
});
await check("AC-Q6", "private thumbnails are never kept by a shared cache", async () => {
  const r = await guest.req(`/app/api/photos/thumb/${photoIds(first)[0]}`);
  ok(/no-store/.test(r.headers.get("cache-control") || "") && /private/.test(r.headers.get("cache-control") || ""), `cache-control: ${r.headers.get("cache-control")}`);
});
await check("AC-Q21", "the small thumbnail is made at upload", async () => {
  const pid = photoIds(first)[0];
  eq(wp(`global $wpdb; $k = $wpdb->get_var("SELECT store_key FROM {$wpdb->prefix}wpcg_photos WHERE id = ${pid}"); echo file_exists(wpcg_photos_store()->root() . "/thumbs/" . $k . "-480.jpg") ? "yes" : "no";`), "yes", "thumb on disk");
});

// Approve the first upload, as the committee.
if (!first) { for (const r of results) console.log(r.join(" | ")); console.log("\nno upload to go on with"); process.exit(1); }
const vote = await committee.post("/app/api/photos/vote", { id: first, vote: "approve" });
const published = photoIds(first);

// P3 #73: taking a photo down.
await check("AC-Q10", "someone not on the committee cannot remove a photo", async () => {
  eq((await guest.post("/app/api/photos/remove", { photo_id: published[0], reason: "mine" })).status, 403, "status");
});
await check("AC-Q7", "the committee removes one photo with a reason; it leaves the gallery and its web copy is deleted", async () => {
  eq(vote.body?.item?.status, "approved", "approved first");
  const file = wp(`global $wpdb; $a = (int) $wpdb->get_var("SELECT attachment_id FROM {$wpdb->prefix}wpcg_photos WHERE id = ${published[0]}"); echo (string) get_attached_file($a);`);
  ok(file, "web copy exists before");
  const r = await committee.post("/app/api/photos/remove", { photo_id: published[0], reason: "A parent asked" });
  eq(r.status, 200, "status");
  const g = (await visitor.json(`/app/api/photos/gallery?event_id=${SEED.open}`)).body.items.map((p) => p.id);
  ok(!g.includes(published[0]) && g.includes(published[1]), `gallery: ${g}`);
  eq(wp(`echo file_exists(${JSON.stringify(file)}) ? "yes" : "no";`), "no", "web copy file");
  ok(/A parent asked/.test(wp(`global $wpdb; echo $wpdb->get_var("SELECT detail FROM {$wpdb->prefix}wpcg_appr_log WHERE item_id = ${first} ORDER BY id DESC LIMIT 1");`)), "log line");
});
await check("AC-Q8", "the committee puts a removed photo back", async () => {
  eq((await committee.post("/app/api/photos/restore", { photo_id: published[0] })).status, 200, "status");
  ok((await visitor.json(`/app/api/photos/gallery?event_id=${SEED.open}`)).body.items.some((p) => p.id === published[0]), "back in the gallery");
});
await check("AC-Q9", "a signed-in person asks for a photo to come down; the committee is told", async () => {
  wp(`delete_option("pc_mail"); delete_transient("wpcg_photos_asks_${SEED.other}");`);   // five asks a day: start the day afresh
  eq((await visitor.post("/app/api/photos/report", { photo_id: published[1], reason: "That is me" })).status, 403, "visitor");
  const r = await other.post("/app/api/photos/report", { photo_id: published[1], reason: "That is me" });
  eq(r.status, 200, "status");
  const mail = JSON.parse(wp('echo wp_json_encode(get_option("pc_mail", array()));'));
  ok(mail.some((m) => m.to.includes("committee1@example.invalid") && /take.?down|remove/i.test(m.subject)), `mail: ${JSON.stringify(mail)}`);
});

// P4 #74: terms.
await check("AC-Q11", "the terms text and version come from the site's settings", async () => {
  const t = (await visitor.json(`/app/api/photos/event/${SEED.open}`)).body.terms || {};
  ok(t.version === "photos-terms-test-1" && /Test terms/.test(t.text) && t.draft === false, `terms: ${JSON.stringify(t)}`);
});
await check("AC-Q12", "each upload records the terms version and when it was agreed", async () => {
  const f = JSON.parse(wp(`echo wpcg_appr_get(${first})["fields"];`));
  ok(f.terms_version && f.terms_at, `fields: ${JSON.stringify(f)}`);
});
await check("AC-Q13", "off staging, uploads are refused until real terms are set", async () => {
  photosConfig({ terms: null });
  try { eq((await guest.send(SEED.open, [jpeg("l.jpg")])).body.code, "terms_not_set", "code"); }
  finally { photosConfig({ terms: { version: "photos-terms-test-1", text: "Test terms for the private copy.\nYou may share these photos." } }); }
});

// Config, not code (12-factor): what differs between staging and live is a setting.
await check("AC-Q24", "photo limits come from the settings", async () => {
  photosConfig({ max_photos: 1 });
  try {
    eq((await guest.json("/app/api/photos/session")).body.limits?.max, 1, "session limit");
    eq((await guest.send(SEED.open, [jpeg("m1.jpg"), jpeg("m2.jpg")])).body.code, "invalid_input", "two photos");
  } finally { photosConfig({ max_photos: null }); }
});
await check("AC-Q25", "a site where the photos door is shut takes no uploads and says so", async () => {
  doors([]);
  try {
    eq((await visitor.json(`/app/api/photos/event/${SEED.open}`)).body.site_open, false, "event says shut");
    eq((await guest.send(SEED.open, [jpeg("d.jpg")])).body.code, "not_open", "code");
  } finally { doors(["photos"]); }
});
await check("AC-Q26", "staging takes uploads with the draft terms, marked as a draft", async () => {
  photosConfig({ terms: null }); doors([]); wp('update_option("pc_staging", 1);');
  try {
    const t = (await visitor.json(`/app/api/photos/event/${SEED.open}`)).body.terms || {};
    eq(t.draft, true, "draft");
    eq((await guest.send(SEED.open, [jpeg("st.jpg")], { key: randomUUID() })).status, 200, "upload on staging");
  } finally { wp('delete_option("pc_staging");'); doors(["photos"]); photosConfig({ terms: { version: "photos-terms-test-1", text: "Test terms for the private copy.\nYou may share these photos." } }); }
});
await check("AC-Q27", "who may ask for a take-down is a setting", async () => {
  photosConfig({ who_may_ask: "nobody" });
  try { eq((await other.post("/app/api/photos/report", { photo_id: published[1], reason: "x" })).status, 403, "status"); }
  finally { photosConfig({ who_may_ask: null }); }
});
await check("AC-Q28", "who may send is a setting: members only refuses a free account", async () => {
  photosConfig({ who_may_send: "members" });
  try { eq((await guest.send(SEED.open, [jpeg("w.jpg")])).body.code, "forbidden", "code"); }
  finally { photosConfig({ who_may_send: null }); }
});

// P9 #79: [TEST] once.
await check("AC-Q20", "a test upload's mail subject says [TEST] once", async () => {
  // On staging the test events are themselves called [TEST] ..., and the engine adds its own [TEST] to the subject.
  wp(`update_option("pc_staging", 1); delete_option("pc_mail"); wp_update_post(array("ID" => ${SEED.open}, "post_title" => "[TEST] Carols by the bay"));`);
  try {
    await guest.send(SEED.open, [jpeg("s.jpg")], { key: randomUUID() });
    const subjects = JSON.parse(wp('echo wp_json_encode(wp_list_pluck(get_option("pc_mail", array()), "subject"));'));
    ok(subjects.length, "no mail"); for (const s of subjects) ok(!/\[TEST\].*\[TEST\]/.test(s), `subject: ${s}`);
  } finally { wp(`delete_option("pc_staging"); wp_update_post(array("ID" => ${SEED.open}, "post_title" => "Carols by the bay"));`); }
});

const pass = results.filter((r) => r[0] === "PASS").length;
for (const r of results) console.log(r.join(" | "));
console.log(`\n${pass} passed, ${results.length - pass} failed`);
writeFileSync(join(process.env.WORK, "results.json"), JSON.stringify(results, null, 1));
process.exit(results.length === pass ? 0 : 1);
