// F-113, story 3 (issue 62): the administrator the settings name undoes anything the committee approved, at any time, alone.
import fs from "node:fs";
import { api, config, done, log, ok, php, postOf, screen, seed, step, votes, RUN } from "./lib.mjs";
const tidy = () => JSON.parse(fs.readFileSync(`${RUN}/tidycal.json`, "utf8")), of = (id) => Object.entries(tidy()).filter(([k]) => k.startsWith(`wpcg-${id}-`));
const states = (id) => of(id).map(([, p]) => p.state).join();
const both = async (id) => { for (const who of ["ana", "ben"]) await api(who, "vote", { id, vote: "approve" }); };
// ada is the site's administrator and not on the committee; max is another administrator.
php(`foreach (array("ada","max") as $n) { wp_insert_user(array("user_login"=>$n,"user_pass"=>"pw","user_email"=>$n."@example.test","role"=>"administrator")); } update_option("wpcg_appr_private", array("site_admin"=>"ada@example.test") + (array)get_option("wpcg_appr_private"), false);`);
const helper = (who) => Number(php(`add_filter("wpcg_appr_types", function($t){ $t["eoi"]["who"]="signed_in"; return $t; }); echo (int)wpcg_appr_submit(${seed.users[who]},"eoi",array("role"=>"Guest Author","title"=>"${who}","why"=>"To help"),array("source"=>"form"))["id"];`));
const has = (who) => php(`echo in_array("contributor",(array)get_userdata(${seed.users[who]})->roles,true)?"yes":"no";`);
const on = { "undo.who": ["@site_admin"] }; config(on);
const undo = async (who, id, why) => { const s = await screen(who, id); await s.tap("Undo"); await s.fill("reason", why); await s.tap("Undo it"); return s; };
const later = () => php(`do_action("wpcg_appr_hourly"); foreach ([${seed.class},${seed.clay}] as $i) { wpcg_offer_book($i); }`);
let door; const to = (id) => JSON.parse(JSON.stringify(door.body).replace(new RegExp(`:${seed.class}(?=[,}])`), `:${id}`));

await step("AC-B11", async () => {
  const t = tidy(); for (const k of Object.keys(t)) if (k.startsWith(`wpcg-${seed.class}-`)) t[k].bookings = 3; fs.writeFileSync(`${RUN}/tidycal.json`, JSON.stringify(t));
  const before = votes(seed.class), s = await undo("ada", seed.class, "Trying it out"); door = s.sent.at(-1);
  ok("AC-B11 on the site: off again by the administrator alone, with no new vote", postOf(seed.posts.class).status === "draft" && votes(seed.class) === before && /Trying it out/.test(s.says()), postOf(seed.posts.class)); s.close();
  const l = log(seed.class, "taken down"), ada = php(`echo get_user_by("login","ada")->ID;`); ok("AC-B11 it says who, when and why", l.length === 1 && l[0][0] === ada && l[0][1].includes("Trying it out"), l);
  ok("AC-B11 waiting for its day: off too", (await api("ada", door.route, to(seed.later))).status === 200 && postOf(seed.posts.later).status === "draft", postOf(seed.posts.later));
  fs.writeFileSync(`${RUN}/tidycal-is.json`, JSON.stringify({ times: "wrong" })); await both(seed.clay); later(); fs.writeFileSync(`${RUN}/tidycal-is.json`, "{}");
  ok("AC-B11 approved and waiting for its booking page: off too", (await api("ada", door.route, to(seed.clay))).status === 200 && postOf(seed.posts.clay).status === "draft", postOf(seed.posts.clay));
  config({ ...on, "publish.to": "draft" }); await both(seed.event); ok("AC-B11 kept as a draft: off too", (await api("ada", door.route, to(seed.event))).status === 200 && log(seed.event, "taken down").length === 1); config(on);
});
await step("AC-B12", async () => {
  later(); ok("AC-B12 every booking page is out of use, and nothing opens one again", states(seed.class) === "withdrawn" && states(seed.clay) === "withdrawn" && postOf(seed.posts.clay).status === "draft", [states(seed.class), states(seed.clay)]);
  ok("AC-B12 people who booked are kept, and counted for him", of(seed.class).every(([, p]) => p.bookings === 3) && (await api("ada", `offer?id=${seed.class}`)).body.item.takenDown?.bookings === 3, (await api("ada", `offer?id=${seed.class}`)).body.item?.takenDown);
  const a = helper("sam"); await both(a); const got = has("sam"); await api("ada", door.route, to(a)); ok("AC-B12 a role this approval gave is taken back", got === "yes" && has("sam") === "no", [got, has("sam")]);
  php(`wp_insert_user(array("user_login"=>"vera","user_pass"=>"pw","user_email"=>"vera@example.test","role"=>"subscriber"));`); const vera = () => php(`echo in_array("contributor",(array)get_user_by("login","vera")->roles,true)?"yes":"no";`);
  const v = Number(php(`add_filter("wpcg_appr_types", function($t){ $t["eoi"]["who"]="signed_in"; return $t; }); echo (int)wpcg_appr_submit(${seed.users.ana},"eoi",array("role"=>"Guest Author","title"=>"Vera","why"=>"To help","for_email"=>"vera@example.test"),array("source"=>"form"))["id"];`));
  await both(v); const gave = vera(); php(`get_userdata(${seed.users.ana})->add_role("contributor");`); await api("ada", door.route, to(v)); ok("AC-B12 sent for somebody else: taken back from the volunteer, and the sender keeps their own", gave === "yes" && vera() === "no" && has("ana") === "yes", [gave, vera(), has("ana")]);
  php(`get_userdata(${seed.users.mia})->add_role("contributor");`); const b = helper("mia"); await both(b); await api("ada", door.route, to(b)); ok("AC-B12 a role the person had before stays", has("mia") === "yes");
});
await step("AC-B13", async () => {
  for (const who of ["max", "sam", ""]) ok(`AC-B13 ${{ max: "another administrator", sam: "a signed-in person" }[who] ?? "a visitor"} is refused`, (await api(who, door.route, to(seed.post))).status === 403 && postOf(seed.posts.post).status === "publish");
  const v = await api("ada", "vote", { id: seed.waiting, vote: "approve" }), n = votes(seed.waiting); ok("AC-B13 undo gives no right to approve", v.status === 403 && n === "", [v.status, n]);
  ok("AC-B13 what is not decided, or was turned down, has nothing to undo", (await api("ada", door.route, to(seed.waiting))).status === 409 && (await api("ada", door.route, to(seed.turned))).status === 409);
  ok("AC-B13 a second try, or no reason, changes nothing", (await api("ada", door.route, to(seed.class))).status === 409 && (await api("ada", door.route, JSON.parse(JSON.stringify(to(seed.post)).replace("Trying it out", " ")))).status === 422 && log(seed.class, "taken down").length === 1);
});
await step("AC-B14", async () => {
  config({ ...on, "publish.to": "draft" }); const s = await screen("ada", seed.class); await s.tap("Put it back"); if (s.has("Put it back on the site")) await s.tap("Put it back on the site"); s.close(); later();
  ok("AC-B14 put back while the setting says draft: approved again, and still a draft", postOf(seed.posts.class).status === "draft" && states(seed.class) !== "listed" && (await api("ana", `offer?id=${seed.class}`)).body.item.held === true, [postOf(seed.posts.class).status, states(seed.class)]);
  const day = new Date(Date.now() + 9 * 864e5).toISOString().slice(0, 10), d = JSON.parse(php(`add_filter("wpcg_appr_types", function($t){ $t["guest_post"]["who"]="signed_in"; return $t; }); $i=wpcg_appr_submit(${seed.users.sam},"guest_post",array("title"=>"Garden notes","body"=>"Notes.","publish_on"=>"${day}"),array("source"=>"form")); echo json_encode(array((int)$i["id"],(int)$i["post_id"]));`));
  await both(d[0]); await api("ada", door.route, to(d[0])); config(on); const r = await api("ada", "move", { id: d[0], to: "put_back" });
  ok("AC-B14 one that was only ever a draft, put back once the setting says site, still waits for its day", r.status === 200 && postOf(d[1]).status === "future", [r.status, r.body.error, postOf(d[1]).status]);
});
done();
