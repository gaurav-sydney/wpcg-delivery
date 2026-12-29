// F-124: a site's setting keeps everything the committee approves a private draft, for every type, until somebody puts it on the site.
import fs from "node:fs";
import { api, config, done, log, mails, ok, php, postOf, screen, seed, step, RUN } from "./lib.mjs";
const lines = (f) => (fs.existsSync(`${RUN}/${f}.jsonl`) ? fs.readFileSync(`${RUN}/${f}.jsonl`, "utf8").trim().split("\n").filter(Boolean).map(JSON.parse) : []);
const listed = (id) => lines("booking").filter((c) => c.action === "list" && c.id.startsWith(`wpcg-${id}-`)).length;
const states = (id) => Object.entries(JSON.parse(fs.readFileSync(`${RUN}/tidycal.json`, "utf8"))).filter(([k]) => k.startsWith(`wpcg-${id}-`)).map(([, p]) => p.state).join();
const both = async (id) => { for (const who of ["ana", "ben"]) { const r = await api(who, "vote", { id, vote: "approve" }); if (r.status !== 200) throw new Error(`vote ${id}: ${r.status} ${r.body.error}`); } };
const item = async (id, who = "ana") => (await api(who, `offer?id=${id}`)).body.item;
const jobs = () => php(`do_action("wpcg_appr_hourly"); foreach ([${seed.clay},${seed.member}] as $i) { wpcg_offer_book($i); }`);
/** One more item of a type, sent by the member through the engine itself. */
const send = (type, fields) => JSON.parse(php(`add_filter("wpcg_appr_types", function($t){ $t["${type}"]["who"]="signed_in"; return $t; }); $i=wpcg_appr_submit(${seed.users.sam},"${type}",json_decode('${JSON.stringify(fields)}',true),array("source"=>"form")); echo json_encode(is_wp_error($i)?array("error"=>$i->get_error_message()):array("id"=>(int)$i["id"],"post"=>(int)$i["post_id"]));`));
const day = new Date(Date.now() + 9 * 864e5).toISOString().slice(0, 10);
config({ "publish.to": "draft" });
const dated = send("guest_post", { title: "Garden notes", body: "Body of Garden notes.", publish_on: day }), helper = send("eoi", { role: "Guest Author", title: "Sam", why: "To help" });
const all = { event: [seed.event, seed.posts.event], class: [seed.clay, seed.posts.clay], "member's class": [seed.member, seed.posts.member], "dated post": [dated.id, dated.post] };
const hasRole = () => php(`echo in_array("contributor",(array)get_userdata(${seed.users.sam})->roles,true)?"yes":"no";`);
const told = mails().length, pushed = lines("push").length;

await step("AC-H1", async () => {
  for (const [k, [id, post]] of Object.entries(all)) { await both(id); jobs(); const i = await item(id); ok(`AC-H1 approved, and its page stays a private draft: ${k}`, postOf(post).status === "draft" && i.status === "approved" && i.held === true && i.link === "" && !i.scheduled, { page: postOf(post).status, status: i.status, held: i.held, link: i.link, scheduled: i.scheduled }); }
  ok("AC-H1 the class has its booking page, private, and nothing opened it", /^private(,private)*$/.test(states(seed.clay)) && listed(seed.clay) + listed(seed.member) === 0, states(seed.clay));
  await both(helper.id); ok("AC-H1 a volunteer's role is not given yet", hasRole() === "no" && (await item(helper.id)).held === true, hasRole());
});
await step("AC-H2", async () => {
  jobs(); php(`wp_set_current_user(1); wp_update_post(array("ID"=>${seed.posts.event},"post_status"=>"publish")); wp_update_post(array("ID"=>${dated.post},"post_status"=>"future","post_date"=>"${day} 08:00:00"));`);
  ok("AC-H2 the jobs and WordPress's own Publish leave it a draft", Object.values(all).every(([, p]) => postOf(p).status === "draft"), Object.values(all).map(([, p]) => postOf(p).status));
  php(`$p=wp_insert_post(array("post_type"=>"post","post_title"=>"Editor's own","post_status"=>"publish")); echo get_post_status($p)==="publish"?"":"held";`) === "" ? ok("AC-H2 a page the engine didn't make is left alone", true) : ok("AC-H2 a page the engine didn't make is left alone", false);
});
await step("AC-H3", async () => {
  const s = await screen("ana", seed.event), l = await screen("ana");
  ok("AC-H3 the screen and the list say it is kept as a draft", /Kept as a draft/.test(s.says()) && /Harbour picnic/.test(l.says()) && /Kept as a draft/.test(l.says()) && !s.has("See it live") && !s.has("Put it on the site"), s.says()); s.close(); l.close();
  const said = mails().slice(told).map((m) => `${m.subject} ${m.message}`), rang = lines("push").slice(pushed).map((p) => JSON.stringify(p));
  ok("AC-H3 the decision is still told, and no message says it is live or will be", said.length > 0 && [...said, ...rang].every((t) => !/\b(is|goes|now) live\b|on the (web)?site now/i.test(t)), [...said, ...rang].filter((t) => /live|site now/i.test(t)));
});
await step("AC-H4", async () => {
  config({ "publish.to": "site" }); jobs();
  ok("AC-H4 changing the setting puts nothing out by itself", Object.values(all).every(([, p]) => postOf(p).status === "draft") && listed(seed.clay) === 0 && hasRole() === "no", Object.values(all).map(([, p]) => postOf(p).status));
  const s = await screen("ana", seed.event); await s.tap("Put it on the site"); const door = s.sent.at(-1); s.close();
  ok("AC-H4 one tap puts that one on the site, with no new vote, and it is logged", postOf(seed.posts.event).status === "publish" && log(seed.event, "put on the site").length === 1, postOf(seed.posts.event));
  const to = (id) => JSON.parse(JSON.stringify(door.body).replace(new RegExp(`:${seed.event}(?=[,}])`), `:${id}`));
  for (const who of ["sam", ""]) ok(`AC-H4 ${who || "a visitor"} can't`, (await api(who, door.route, to(seed.clay))).status === 403 && postOf(seed.posts.clay).status === "draft");
  await api("ana", door.route, to(seed.clay)); jobs(); ok("AC-H4 a class goes on the website and TidyCal together", postOf(seed.posts.clay).status === "publish" && states(seed.clay) === "listed", [postOf(seed.posts.clay).status, states(seed.clay)]);
  await api("ana", door.route, to(dated.id)); ok("AC-H4 a dated one waits for its day again", postOf(dated.post).status === "future", postOf(dated.post));
  config({ "publish.to": "draft" }); ok("AC-H4 while it is draft the door is shut", (await api("ana", door.route, to(seed.member))).status === 409);
});
done();
