// F-116 (#95, #96): the settings decide who approves, by what rule and what is open, on a real throwaway WordPress. The code
// is never changed between steps, only config.json and the committee sheet (a stand-in, invented people).
import fs from "node:fs";
import { RUN, SITE, api, config, done, log, mails, ok, php, screen, seed, sql, step } from "./lib.mjs";
const { ana, ben, mia, sam } = seed.users;
const can = () => php(`echo implode(",", wpcg_appr_committee_ids());`);
const vote = (who, id, v = "approve") => api(who, "vote", { id, vote: v });
const item = async (id, who = "ana") => (await api(who, `offer?id=${id}`)).body.item;
const people = (rows) => fs.writeFileSync(`${RUN}/people.json`, typeof rows === "string" ? rows : JSON.stringify({ contract: 1, people: rows.map(([email, role = "Committee Member", status = "Approved"]) => ({ email, role, status })) }));
const hourly = () => php(`do_action("wpcg_appr_hourly");`);
const mark = (id, on = true) => php(`get_userdata(${id})->${on ? "add" : "remove"}_role("wpcg_committee");`);
const row = (n) => [`${n}@example.test`];
const offer = (title) => Number(php(`$d=wp_date("Y-m-d", time()+40*DAY_IN_SECONDS); $r=wpcg_offer_create("website", sha1("${title}"), array("type"=>"class","title"=>"${title}","offered_by"=>array("name"=>"Olive Organiser","reply_to"=>"olive@example.test"),"questions"=>array(),"answers"=>array("date"=>array("value"=>$d),"sessions"=>array("value"=>array(array("label"=>"${title}","start"=>"10:00","end"=>"11:00","about"=>""))),"venue"=>array("value"=>"Library room"),"description"=>array("value"=>"About it."),"organiser"=>array("value"=>"Bay Makers"),"capacity"=>array("value"=>12),"registration"=>array("value"=>array("mode"=>"tidycal","to"=>"")))), 0, "${title}"); echo $r["item"]["id"];`));

await step("AC-C1", async () => {
  const open = async () => [(await fetch(`${SITE}/?rest_route=/wpcg-offers/v1/form`, { method: "POST", headers: { "content-type": "application/json" }, body: "{}" })).status, (await api("ana", "session")).body.committee, php(`echo implode(",", array_filter(array("email","form","members","views","announce"), "wpcg_appr_door"));`)];
  ok("AC-C1 with its own file the site is open as the file says", JSON.stringify(await open()) === '[403,true,"email,form,members,views,announce"]', await open());
  for (const [what, more, less] of [["a file made for another site", { "site.host": "wentworthpointcommunitygroup.com.au" }], ["a setting missing", {}, ["voting.rule"]], ["a wrong value", { "approvers.from": "whoever" }]]) {
    config(more, less); const o = await open();
    ok(`AC-C1 ${what}: every door is closed and nobody can vote`, o[0] === 404 && o[1] === false && o[2] === "" && (await vote("ana", seed.waiting)).status === 403, o);
  }
  config({ "doors.open": ["email"] }); const o = await open(); ok("AC-C1 the same code with live's doors opens only the mail door", o[0] === 404 && o[1] === true && o[2] === "email", o);
  const key = "k".repeat(40); php(`$p=get_option("wpcg_appr_private"); $p["mail_step"]=hash("sha256","${key}"); update_option("wpcg_appr_private",$p,false);`);
  const mail = async (k) => (await fetch(`${SITE}/?rest_route=/wpcg-offers/v1/intake`, { method: "POST", headers: { "content-type": "application/json", "x-wpcg-intake-key": k }, body: "{}" })).status;
  const was = [await mail(key), await mail("w".repeat(40))]; config({ "doors.open": ["form"] }); ok("AC-C1 with the mail door closed a mail is neither taken nor lost", was.join() === "422,401" && (await mail(key)) === 503, was);
  config({ "test.marked": false, "mail.subject_prefix": "" }); const id = offer("Pottery"); const m = mails().at(-1);
  ok("AC-C1 and without the test marks, nothing says test", !/test/i.test(m.subject) && sql(`select is_test from wp_wpcg_appr_items where id=${id}`) === "0", m.subject);
  config();
});
await step("AC-C4", async () => {
  config({ "voting.rule": "any_one" }); const id = offer("Origami"); ok("AC-C4 any one: the mail says so", /Any one of the committee decides/.test(mails().at(-1).message), mails().at(-1).message);
  await vote("ben", id); ok("AC-C4 any one: the first vote decides", (await item(id)).status === "approved");
  config({ "voting.rule": "everyone" }); const e = offer("Weaving"); await vote("ana", e); const half = (await item(e)).status; await vote("ben", e, "reject");
  ok("AC-C4 everyone: one yes isn't enough, and one no ends it", half === "review" && (await item(e)).status === "rejected", half); config();
});
await step("AC-C9", async () => {
  config({ "voting.rule": "more_than_half" }); const id = offer("Knitting"); await vote("ana", id);
  config({ "voting.rule": "any_one" }); mark(mia);
  let i = await item(id); ok("AC-C9 a rule changed later doesn't touch an open vote", i.status === "review" && i.needed === 2 && i.committee === 2, i);
  const late = await vote("mia", id); ok("AC-C9 someone who joined later can't vote on it", late.status === 403 && /before you joined/.test(late.body.error), late);
  const s = await screen("mia", id); ok("AC-C9 and their screen says why, with no buttons", /Opened before you joined/.test(s.says()) && !s.has("Approve"), s.says()); s.close();
  mark(ben, false); ok("AC-C9 someone taken off can't vote from that moment", (await vote("ben", id)).status === 403);
  i = await item(id); ok("AC-C9 a vote too few can finish says so", i.stuck === true, i);
  const a = await screen("ana", id); await a.tap("Start the vote again"); i = await item(id);
  ok("AC-C9 started again, today's rule and people decide it", /The vote is open again/.test(a.says()) && i.approvals === 0 && i.committee === 2 && i.needed === 1 && !i.stuck, [a.says(), i]); a.close();
  ok("AC-C9 a vote that can be finished can't be started again", (await api("ana", "move", { id, to: "vote_again" })).status === 409);
  mark(mia, false); mark(ben); config();
});
await step("AC-C5", async () => {
  const id = offer("Drumming"); config({ "approvers.from": "only" });
  ok("AC-C5 one setting: only the named account approves", can() === String(ana), can());
  const b = await screen("ben"); ok("AC-C5 the others are told it is for the committee", /isn't on the committee/.test(b.says()) && (await vote("ben", id)).status === 403, b.says()); b.close();
  const one = offer("Juggling"); ok("AC-C5 the mail says that their vote decides, and goes to nobody else", /Your vote decides/.test(mails().at(-1).message) && mails().filter((m) => /Juggling/.test(m.subject)).every((m) => m.to === "ana@example.test"));
  await vote("ana", one); ok("AC-C5 and that one vote decides", (await item(one)).status === "approved");
  php(`$p=get_option("wpcg_appr_private"); $p["president"]="sam@example.test"; update_option("wpcg_appr_private",$p,false);`);
  ok("AC-C5 an account no administrator has marked decides nothing, whatever its address", can() === "" && (await vote("sam", id)).status === 403, can());
  php(`$p=get_option("wpcg_appr_private"); $p["president"]="ana@example.test"; update_option("wpcg_appr_private",$p,false);`);
  config(); ok("AC-C5 the setting back, the others are back", can() === `${ana},${ben}`, can());
});
await step("AC-C6", async () => {
  config({ "approvers.from": "sheet" }); php(`wpcg_appr_key("approvers", true);`); mark(ben, false);
  people([row("ana"), row("ben"), row("sam"), ["nobody@example.test"], ["mia@example.test", "Guest Author"], [""]]); hourly();
  ok("AC-C6 a row counts only with an account here that an administrator has marked", can() === String(ana), can());
  ok("AC-C6 nobody gets in by opening an account with an address that is on the sheet", (await vote("sam", seed.waiting)).status === 403);
  mark(ben); hourly(); ok("AC-C6 marked once, they are in", can() === `${ana},${ben}`, can());
  sql(`update wp_users set user_email='ben-new@example.test' where ID=${ben}`); ok("AC-C6 an account that changes its address is out until the sheet says so", can() === String(ana), can());
  sql(`update wp_users set user_email='ben@example.test' where ID=${ben}`);
});
await step("AC-C7", async () => {
  for (const [what, body] of [["down", "down"], ["empty", []], ["without its columns", JSON.stringify({ contract: 1, people: [{ name: "Ana" }] })], ["with nobody who may vote", [["ana@example.test", "President", "Pending"]]]]) { people(body); hourly(); ok(`AC-C7 the sheet ${what}: the same people as before`, can() === `${ana},${ben}`, can()); }
  const n = mails().length; hourly(); ok("AC-C7 nobody is bothered at once", mails().length === n);
  php(`$p=get_option("wpcg_appr_people"); $p["good_at"]-=30*HOUR_IN_SECONDS; update_option("wpcg_appr_people",$p,false);`); hourly(); hourly();
  ok("AC-C7 after a day without it the approvers hear so, once", mails().slice(n).filter((m) => /sheet can't be used/.test(m.subject)).length === 2, mails().slice(n).map((m) => m.subject));
});
await step("AC-C8", async () => {
  const n = mails().length; people([row("ana")]); hourly(); const l = log(0, "approvers").map((x) => x[1]);
  ok("AC-C8 a change on the sheet is in the log, by account number", can() === String(ana) && new RegExp(`no longer: accounts ${ben}\\.`).test(l.at(-1)), l);
  ok("AC-C8 and both of them hear it", mails().slice(n).filter((m) => /Who can approve has changed/.test(m.subject)).map((m) => m.to).sort().join() === "ana@example.test,ben@example.test", mails().slice(n));
  config({ "approvers.from": "sheet", "voting.rule": "any_one" }); hourly(); const c = log(0, "config").map((x) => x[1]);
  ok("AC-C8 a changed setting is in the log, from what to what", /voting\.rule: "more_than_half" to "any_one"/.test(c.at(-1)), c);
  ok("AC-C8 the log holds no address", !/@example/.test(sql(`select group_concat(detail) from wp_wpcg_appr_log where action in ('approvers','config','vote opened')`)));
  config();
});
await step("AC-C11", async () => {
  const left = (id) => sql(`select offered_by from wp_wpcg_appr_offers where item_id=${id}`);
  sql(`update wp_wpcg_appr_items set decided_at=decided_at - interval 13 month where id=${seed.turned}`); sql(`update wp_wpcg_appr_offers set event_date='2025-01-10' where item_id=${seed.turned}`);
  hourly(); ok("AC-C11 at 0 months nothing is erased by itself", /olive@/.test(left(seed.turned)));
  config({ "privacy.keep_months": 12 }); hourly(); ok("AC-C11 at 12, an offer finished 13 months ago loses its organiser's details", !/olive@/.test(left(seed.turned)) && /kept 12 months/.test(log(seed.turned, "erased")[0]?.[1] ?? ""), left(seed.turned));
  ok("AC-C11 what is still running keeps them", /olive@/.test(left(seed.booked)) && /olive@/.test(left(seed.waiting))); config();
});
done();
