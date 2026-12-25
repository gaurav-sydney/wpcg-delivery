// F-114 (issue 64): a class is on the website and TidyCal together, or on neither, and stays in step.
import fs from "node:fs";
import { api, done, log, ok, php, postOf, screen, seed, sql, step, visit, RUN } from "./lib.mjs";
const pages = () => { try { return JSON.parse(fs.readFileSync(`${RUN}/tidycal.json`, "utf8")); } catch { return {}; } };
const calls = () => (fs.existsSync(`${RUN}/booking.jsonl`) ? fs.readFileSync(`${RUN}/booking.jsonl`, "utf8").trim().split("\n").map(JSON.parse) : []);
const of = (id) => Object.entries(pages()).filter(([k]) => k.startsWith(`wpcg-${id}-`)).map(([, p]) => p);
const states = (id) => of(id).map((p) => p.state).join();
const is = (x) => fs.writeFileSync(`${RUN}/tidycal-is.json`, JSON.stringify(x));
const vote = async (id) => { for (const who of ["ana", "ben"]) await api(who, "vote", { id, vote: "approve" }); php(`wpcg_offer_book(${id});`); };
const web = (k) => postOf(seed.posts[k]).status;
const item = async (id) => (await api("ana", `offer?id=${id}`)).body.item;
const settle = (id) => php(`wpcg_offer_sync(${id});`);

await step("AC-J1", async () => {
  is({ times: "wrong" }); await vote(seed.robots);
  ok("AC-J1 while TidyCal offers other times it is on neither", web("robots") === "pending" && states(seed.robots) === "private,private", [web("robots"), states(seed.robots)]);
  const s = await screen("ana", seed.robots); ok("AC-J1 the screen says which times to set", /Set the booking time/.test(s.says()) && /website and TidyCal together/.test(s.says()), s.says());
  is({ refuse: "list:2" }); await s.tap("Check again");
  ok("AC-J1 one page can't be opened: the other is closed again and the website stays off", web("robots") === "pending" && !/listed/.test(states(seed.robots)), [web("robots"), states(seed.robots)]);
  s.close(); is({}); php(`add_filter("wp_insert_post_empty_content", function($e,$a){ return ($a["ID"]??0)==${seed.posts.robots} && $a["post_status"]==="publish" ? true : $e; }, 10, 2); wpcg_offer_book(${seed.robots});`);
  ok("AC-J1 the website can't take it: both pages are closed again", web("robots") === "pending" && states(seed.robots) === "withdrawn,withdrawn", [web("robots"), states(seed.robots)]);
  php(`wpcg_offer_book(${seed.robots});`);
  ok("AC-J1 both ready: both open, one page a session, and the class is public", web("robots") === "publish" && states(seed.robots) === "listed,listed", [web("robots"), states(seed.robots)]);
  const v = await visit((await item(seed.robots)).link);
  ok("AC-J5 the page has both links and, beside them, the ticked number", (v.text.match(/book\.example\.test\/wpcg-/g) || []).length === 2 && v.text.includes("You can also text 0491 570 156") && !v.text.includes("Book online") && !v.text.includes("olive@"), v.text);
});
await step("AC-J2", async () => {
  const n = calls().length; await vote(seed.event); const i = await item(seed.event);
  ok("AC-J2 an event is public at once, with no booking call", web("event") === "publish" && calls().length === n && !i.offer?.booking, [web("event"), calls().length - n]);
  await api("ana", "move", { id: seed.event, to: "take_down", reason: "Rain" }); ok("AC-J2 taken off, still no call", web("event") === "draft" && calls().length === n);
  await api("ana", "move", { id: seed.event, to: "put_back" }); ok("AC-J2 back at once, still no call", web("event") === "publish" && calls().length === n, web("event"));
  await vote(seed.member); ok("AC-J1 a class a member sent in the app gets its page too", web("member") === "publish" && states(seed.member) === "listed" && of(seed.member)[0].places === 20, of(seed.member));
});
await step("AC-J3", async () => {
  await vote(seed.clay); ok("AC-J5 no number where none was ticked", !(await visit((await item(seed.clay)).link)).text.includes("You can also"));
  const s = await screen("ana", seed.clay); await s.tap("Correct the name or places"); await s.fill("Name", "Clay bowls and mugs"); await s.fill("Places", "9"); await s.tap("Save on both"); s.close();
  ok("AC-J3 a new name and places are on both", /mugs$/.test(sql(`select post_title from wp_posts where ID=${seed.posts.clay}`)) && of(seed.clay)[0].title === "Clay bowls and mugs" && of(seed.clay)[0].places === 9 && states(seed.clay) === "listed" && web("clay") === "publish", of(seed.clay));
  is({ refuse: "prepare:2" }); const r = await api("ana", "amend", { id: seed.robots, title: "Robot day" }); is({});
  ok("AC-J3 one page refuses: nothing changed anywhere", r.status === 502 && of(seed.robots).every((p) => /^Robot morning/.test(p.title)) && /Robot morning$/.test(sql(`select post_title from wp_posts where ID=${seed.posts.robots}`)), of(seed.robots));
  const all = pages(); all[`wpcg-${seed.clay}-1`].bookings = 4; fs.writeFileSync(`${RUN}/tidycal.json`, JSON.stringify(all)); await api("ana", "booked", { id: seed.clay });
  ok("AC-J3 not fewer places than people booked", (await api("ana", "amend", { id: seed.clay, capacity: 3 })).status === 422);
  ok("AC-J3 only the committee", (await api("mia", "amend", { id: seed.clay, title: "Mine" })).status === 403 && (await api("", "booked", { id: seed.clay })).status !== 200);
  php(`wp_update_post(array("ID"=>${seed.posts.clay},"post_title"=>"Clay for all"));`); settle(seed.clay);
  ok("AC-J3 a name changed on the website reaches TidyCal", of(seed.clay)[0].title === "Clay for all" && (await item(seed.clay)).title === "Clay for all", of(seed.clay));
  const c = await screen("ana", seed.clay); await c.tap("Change anything else"); ok("AC-J6 it says how many have booked first", /4 people booked/.test(c.says()) && web("clay") === "publish", c.says()); c.close();
  php(`$d=wp_date("Y-m-d",time()+44*DAY_IN_SECONDS); update_post_meta(${seed.posts.clay},"_EventStartDate","$d 15:00:00"); update_post_meta(${seed.posts.clay},"_EventEndDate","$d 16:00:00");`); settle(seed.clay);
  const i = await item(seed.clay); ok("AC-J3 a day changed on the website: off both, back to the committee with the new time", web("clay") === "draft" && states(seed.clay) === "withdrawn" && i.status === "needs_details" && i.offer.answers.sessions.value[0].start === "15:00", [web("clay"), states(seed.clay), i.status]);
  ok("AC-J4 the four bookings are still there", of(seed.clay)[0].bookings === 4);
  const a = i.offer.answers; await api("ana", "settle", { id: seed.clay, answers: Object.fromEntries(i.offer.open.filter((n) => n.blocks).map((n) => [n.key, n.key === "registration" ? { mode: "tidycal" } : a[n.key].value])) }); await vote(seed.clay);
  ok("AC-J3 voted on again, it is on both at the new time, on the same page", web("clay") === "publish" && states(seed.clay) === "listed" && Number(sql(`select post_id from wp_wpcg_appr_items where id=${seed.clay}`)) === seed.posts.clay && Object.keys(pages()).filter((k) => k.startsWith(`wpcg-${seed.clay}-`)).length === 1, [web("clay"), states(seed.clay)]);
});
await step("AC-J4", async () => {
  const s = await screen("ana", seed.robots); await s.tap("Take it off the site"); ok("AC-J6 taking it off says who has booked", /Nobody has booked yet/.test(s.says()), s.says()); await s.fill("reason", "The hub is shut"); await s.tap("Take it off"); s.close(); settle(seed.robots);
  ok("AC-J4 taken off: both pages closed, none deleted", web("robots") === "draft" && states(seed.robots) === "withdrawn,withdrawn", states(seed.robots));
  await api("ben", "move", { id: seed.robots, to: "put_back" }); php(`wpcg_offer_again(${seed.robots});`);
  ok("AC-J4 put back: both open again and public", web("robots") === "publish" && states(seed.robots) === "listed,listed", [web("robots"), states(seed.robots)]);
  is({ refuse: "withdraw:1" }); php(`wp_trash_post(${seed.posts.robots});`); settle(seed.robots);
  ok("AC-J4 binned in WordPress while TidyCal is down: the one it could close is closed", web("robots") === "trash" && states(seed.robots) === "listed,withdrawn", states(seed.robots));
  is({}); php(`do_action("wpcg_appr_hourly");`); ok("AC-J4 the hourly look closes the other", states(seed.robots) === "withdrawn,withdrawn", states(seed.robots));
  php(`wp_update_post(array("ID"=>${seed.posts.class},"post_status"=>"draft"));`); settle(seed.class); const shut = states(seed.class);
  is({ times: "wrong" }); php(`wp_update_post(array("ID"=>${seed.posts.class},"post_status"=>"publish")); wpcg_offer_again(${seed.class});`);
  ok("AC-J4 published in WordPress on its own: held until TidyCal is right", shut === "withdrawn" && web("class") === "pending" && states(seed.class) === "withdrawn", [shut, web("class"), states(seed.class)]);
  is({}); php(`wpcg_offer_book(${seed.class});`); ok("AC-J4 then both", web("class") === "publish" && states(seed.class) === "listed");
  ok("AC-J1 every call carried the key, and none names a delete", calls().every((c) => c.key && ["look", "prepare", "list", "withdraw"].includes(c.action)));
  ok("AC-J4 the log says what happened", log(seed.robots, "booking").length > 4);
});
done();
