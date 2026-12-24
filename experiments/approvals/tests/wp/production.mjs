// F-115 (issues 81 to 85): what production quality adds to offer a class, on a real throwaway WordPress.
import fs from "node:fs";
import { api, done, log, mails, ok, php, postOf, screen, seed, sql, step, RUN } from "./lib.mjs";
const pushes = () => (fs.existsSync(`${RUN}/push.jsonl`) ? fs.readFileSync(`${RUN}/push.jsonl`, "utf8").trim().split("\n").map(JSON.parse) : []);
const vote = async (id) => { const r = []; for (const who of ["ana", "ben"]) r.push(await api(who, "vote", { id, vote: "approve" })); php(`wpcg_offer_book(${id});`); return r; };
const item = async (id) => (await api("ana", `offer?id=${id}`)).body.item;
const day = (n) => php(`echo wp_date("Y-m-d", time()+${n}*DAY_IN_SECONDS);`);
const hourly = () => php(`do_action("wpcg_appr_hourly");`);
const age = (id, h) => { sql(`update wp_wpcg_appr_log set created_at=created_at - interval ${h} hour where item_id=${id}`); sql(`update wp_wpcg_appr_items set created_at=created_at - interval ${h} hour, decided_at=decided_at - interval ${h} hour where id=${id}`); };
const since = (n) => mails().slice(n);
// A mail through the engine's own door, forwarded by ana's mailbox.
const mail = (id, thread, text, subject = "Kites", from = '"Kit Sample" <kit@kites.example>') => JSON.parse(php(`update_option("wpcg_offer_sponsors", array("ana@example.test"=>${seed.users.ana})); $r=wpcg_offer_mail_in(json_decode(base64_decode("${Buffer.from(JSON.stringify({ message_id: id, thread_ref: thread, forwarded_by: "ana@example.test", sender_checked: true, subject, text, from, received_at: new Date().toISOString() })).toString("base64")}"),true)); echo wp_json_encode(is_wp_error($r)?array("error"=>$r->get_error_code()):array("id"=>(int)$r["item"]["id"],"status"=>$r["item"]["status"]));`));
let kites;

await step("AC-K8", async () => {
  const gone = await screen("ana", 99999); ok("AC-K8 a link to an offer that is gone says so, and shows the list", /isn't here any more/.test(gone.says()) && /Ready to vote/.test(gone.says()), gone.says()); gone.close();
  const s = await screen("ana", seed.waiting); s.break("nonce"); await s.tap("Approve"); await s.tapLast("Approve");
  ok("AC-K8 left open overnight: it signs its request again by itself", (await item(seed.waiting)).approvals === 1 && /Vote saved/.test(s.says()), s.says());
  s.break("offline"); await s.tap("Reject"); await s.tapLast("Reject"); ok("AC-K8 no connection: plain words", /No connection/.test(s.says()) && !/fetch/i.test(s.says()), s.says());
  s.break("signedout"); await s.tap("Reject"); await s.tapLast("Reject"); ok("AC-K8 signed out: it says so, with the way back in", /signed out/i.test(s.says()) && s.has("Sign in"), s.says()); s.close();
});
await step("AC-K9", async () => {
  const hash = php(`global $wpdb; $wpdb->insert(wpcg_notice_push_table(), array("endpoint_hash"=>sha1("https://push.example.test/a"),"endpoint"=>"https://push.example.test/a")); echo $wpdb->insert_id;`), n = pushes().length;
  const r = await api("ana", "link-push", { endpoint: "https://push.example.test/a" });
  ok("AC-K9 linking a phone sends it one test alert at once", !!hash && r.body.sent === true && pushes().length === n + 1 && /Alerts work/.test(JSON.stringify(pushes().at(-1))), r);
  sql(`update wp_wpcg_app_push set fails=0`); fs.writeFileSync(`${RUN}/push-is-down`, "1"); const d = await api("ana", "link-push", { endpoint: "https://push.example.test/a" }); fs.rmSync(`${RUN}/push-is-down`);
  ok("AC-K9 and says when the phone didn't take it", d.status === 200 && d.body.sent === false, d);
});
await step("AC-K6", async () => {
  kites = mail("<k1@x>", "<k1@x>", `Hi,\n\nI would like to run a kite class for beginners at Peninsula Park on ${day(40)}, 10:00 to 11:00 am. Max 12 people. We make a small kite and fly it together.\n\nThanks,\nKit Sample`);
  const i = await item(kites.id); ok("AC-K6 their own name waits for a tick before the vote", i.offer?.open.some((n) => n.key === "organiser" && n.value === "Kit Sample"), i.offer?.open);
  const s = await screen("ana", seed.waiting); ok("AC-K6 the committee sees who the page will name", /Run by/.test(s.says()) && /Bay Makers/.test(s.says()), s.says()); s.close();
});
await step("AC-K2", async () => {
  const a = await item(kites.id), answers = Object.fromEntries(a.offer.open.filter((n) => n.blocks).map((n) => [n.key, n.key === "registration" ? { mode: "tidycal" } : n.value]));
  const r = await api("ana", "settle", { id: kites.id, answers }); ok("AC-K2 settled", r.body.item?.status === "review", r);
  const n = mails().length; mail("<k2@x>", "<k1@x>", "Hi, one more thing: could we start later?\n\nKit"); const said = since(n).map((m) => m.subject + " " + m.message).join("\n");
  ok("AC-K2 written again while it waits for the vote: the words fit", /wrote again/i.test(said) && /waiting for the vote/.test(said) && !/0 detail/.test(said) && !/start later/.test(said), said);
  const s = await screen("ana", kites.id); ok("AC-K2 and the offer shows that they wrote", /They wrote again/.test(s.says()), s.says()); s.close();
  const twice = mails().length; mail("<k2@x>", "<k1@x>", "Hi, one more thing: could we start later?\n\nKit"); ok("AC-K2 the same mail twice says nothing twice", mails().length === twice);
});
await step("AC-K3", async () => {
  sql(`update wp_wpcg_appr_items set created_at=created_at - interval 90 hour where id=${kites.id}`); let n = mails().length; hourly();
  ok("AC-K3 the wait for a vote counts from when it could be voted on", !since(n).some((m) => /Reminder/.test(m.subject) && /[Kk]ite/.test(m.subject)), since(n).map((m) => m.subject));
  age(kites.id, 60); n = mails().length; hourly(); hourly();
  ok("AC-K3 then one reminder, once", since(n).filter((m) => /Reminder/.test(m.subject) && m.to === "ana@example.test" && /[Kk]ite/.test(m.subject + m.message)).length === 1, since(n).map((m) => m.subject));
  const v = mail("<v1@x>", "<v1@x>", "Hello, I used to teach watercolour and would like to run a class for older residents some time.\n\nPat", "Watercolour", "Pat <pat@seniors.example>"); age(v.id, 60); n = mails().length; hourly(); hourly();
  ok("AC-K3 an offer nobody settled gets one too", since(n).filter((m) => /Still to settle/.test(m.subject) && m.to === "ana@example.test").length === 1, since(n).map((m) => m.subject));
  fs.writeFileSync(`${RUN}/tidycal-is.json`, JSON.stringify({ times: "wrong" })); await vote(seed.clay); age(seed.clay, 60); const p = pushes().length; hourly(); hourly(); fs.writeFileSync(`${RUN}/tidycal-is.json`, "{}");
  ok("AC-K3 and a class still waiting for its booking time", pushes().slice(p).filter((x) => /Still needs its booking time/.test(x.title)).length === 1, pushes().slice(p));
});
await step("AC-K4", async () => {
  sql(`update wp_wpcg_appr_items set fields=replace(fields, '${day(30)}', '2026-01-10') where id=${seed.robots}`);
  const r = await vote(seed.robots); ok("AC-K4 a class whose day has passed can't be voted through", r[0].status === 409 && /has passed/.test(r[0].body.error) && postOf(seed.posts.robots).status === "pending", r[0]);
  const no = await api("ana", "vote", { id: seed.robots, vote: "reject" }); ok("AC-K4 it can still be turned down", no.status === 200, no);
  sql(`update wp_wpcg_appr_items set fields=replace(fields, '${day(30)}', '2026-01-10') where id=${seed.clay}`); php(`wpcg_offer_book(${seed.clay});`);
  const s = await screen("ana", seed.clay); ok("AC-K4 approved, then its day passed: it says so, and the way on", /has passed/.test(s.says()) && s.has("Change the details") && postOf(seed.posts.clay).status === "pending", s.says()); s.close();
});
await step("AC-K5", async () => {
  const n = seed.posts.class; await api("ana", "move", { id: seed.class, to: "take_down", reason: "The hub is shut" }); php(`wpcg_offer_sync(${seed.class});`);
  const s = await screen("ben", seed.class); await s.tap("Change the details"); await s.tap("Change"); ok("AC-K5 a class taken off can be changed without going public first", (await item(seed.class)).status === "needs_details" && postOf(n).status === "draft", s.says()); s.close();
  const i = await item(seed.class), a = i.offer.answers, answers = Object.fromEntries(i.offer.open.filter((x) => x.blocks).map((x) => [x.key, x.key === "registration" ? { mode: "tidycal" } : a[x.key].value])); answers.date = day(50);
  await api("ana", "settle", { id: seed.class, answers }); await vote(seed.class);
  ok("AC-K5 voted on again, it is live on its new day, on the same page", postOf(n).status === "publish" && sql(`select meta_value from wp_postmeta where post_id=${n} and meta_key='_EventStartDate'`).startsWith(day(50)), postOf(n));
});
await step("AC-K11", async () => {
  const n = mails().length; await api("ben", "vote", { id: kites.id, vote: "reject" }); await api("ana", "vote", { id: kites.id, vote: "reject" });
  const m = since(n).find((x) => x.to === "ana@example.test"); ok("AC-K11 who forwarded it hears that the organiser hasn't been told", !!m && /Not going ahead/.test(m.subject) && /hasn't been told/.test(m.message) && !/Thank you for sending/.test(m.message), m);
  ok("AC-K11 no mail asks for a reply nobody reads", !mails().some((x) => /reply to this email/i.test(x.message)));
  ok("AC-K11 nobody outside is written to", !mails().some((x) => /example$/.test(x.to)), mails().map((x) => x.to));
});
await step("AC-K7", async () => {
  const run = (what, who) => JSON.parse(php(`$all=apply_filters("wp_privacy_personal_data_${what}s", array()); echo wp_json_encode(call_user_func($all["wpcg-offers"]["callback"], "${who}", 1));`));
  const x = run("exporter", "KIT@kites.example"); ok("AC-K7 WordPress's export finds what is held about one person", x.done && x.data.length === 1 && /Kit Sample/.test(JSON.stringify(x.data)), x);
  const e = run("eraser", "kit@kites.example"); const left = sql(`select concat_ws(' ', i.title, i.fields, o.offered_by, o.answers, o.questions, o.organiser, p.post_content) from wp_wpcg_appr_items i join wp_wpcg_appr_offers o on o.item_id=i.id left join wp_posts p on p.ID=i.post_id where i.id=${kites.id}`);
  ok("AC-K7 and its erase takes it out of a finished offer", e.items_removed && !e.items_retained && !/kit sample|kites\.example/i.test(left), [e, left]);
  const k = run("eraser", "olive@example.test"); ok("AC-K7 a class still running is kept, and it says which", k.items_retained && /Sunrise yoga/.test(k.messages.join()) && /olive@/.test(sql(`select offered_by from wp_wpcg_appr_offers where item_id=${seed.booked}`)), k);
  ok("AC-K7 the log says it was erased, not what", log(kites.id, "erased").length === 1 && !/kit/i.test(log(kites.id, "erased")[0][1] ?? ""));
});
await step("AC-K10", async () => {
  const at = php(`$t=static function(){ wp_cache_flush(); return (int)$GLOBALS["wpdb"]->get_var("select option_value from wp_options where option_name like '_transient_timeout_wpcg_offer_n_%' order by option_id desc limit 1"); }; wpcg_offer_under("t",3); $a=$t(); sleep(2); wpcg_offer_under("t",3); $b=$t(); wpcg_offer_under("t",3); echo $a," ",$b," ",wpcg_offer_under("t",3)?"open":"shut";`).split(" ");
  ok("AC-K10 the limit's hour starts with the first and isn't pushed on by the next", Number(at[0]) > 0 && at[0] === at[1] && at[2] === "shut", at);
});
done();
