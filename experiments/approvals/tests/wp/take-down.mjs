// F-113, story 1 (issue 62): a committee member takes something published off the site, back to draft, and can put it back.
import { api, done, log, mails, ok, php, postOf, screen, seed, step, visit, votes, SITE } from "./lib.mjs";
const link = async (id) => (await api("ana", `offer?id=${id}`)).body.item?.link;
const live = {}; for (const k of ["class", "booked", "post"]) live[k] = await link(seed[k]);
const sentBefore = mails().length;
const takeDown = async (who, id, reason) => { const s = await screen(who, id); await s.tap("Take it off the site"); await s.fill("reason", reason); await s.tap("Take it off"); return s; };
let door, backDoor;

await step("AC-B1", async () => {
  const before = votes(seed.class), s = await screen("ana", seed.class);
  await s.tap("Take it off the site");
  ok("AC-B1 it asks for a reason first", !s.can("Take it off") || (await s.tap("Take it off"), postOf(seed.posts.class).status === "publish"));
  s.close();
  const t = await takeDown("ana", seed.class, "Wrong date on the flyer"); door = t.sent.at(-1);
  ok("AC-B1 the page is back to draft", postOf(seed.posts.class).status === "draft", postOf(seed.posts.class));
  ok("AC-B1 a visitor no longer finds it", (await visit(live.class)).status === 404);
  ok("AC-B1 the screen says so, with the reason", /Off the site/.test(t.says()) && /Wrong date on the flyer/.test(t.says()) && !t.has("See it live"), t.says());
  const { body } = await api("ben", `offer?id=${seed.class}`), i = body.item;
  ok("AC-B1 the item says who, when and why", i.status === "taken_down" && i.takenDown?.by === "ana" && i.takenDown?.reason === "Wrong date on the flyer" && /^\d{4}-\d\d-\d\d \d\d:\d\d/.test(i.takenDown?.at) && i.link === "", { status: i.status, takenDown: i.takenDown, link: i.link });
  const l = log(seed.class, "taken down");
  ok("AC-B2 the log has it once, by whom and why", l.length === 1 && l[0][0] === String(seed.users.ana) && l[0][1].includes("Wrong date on the flyer"), l);
  ok("AC-B2 the votes and the answers are kept", votes(seed.class) === before && i.offer?.answers?.venue?.value === "Library room");
  t.close();
});
await step("AC-B3", async () => {
  const again = await api("ben", door.route, door.body);
  ok("AC-B3 a second try changes nothing", again.status === 409 && log(seed.class, "taken down").length === 1, again);
  const to = (id) => JSON.parse(JSON.stringify(door.body).replace(new RegExp(`:${seed.class}(?=[,}])`), `:${id}`));
  for (const [who, want] of [["sam", 403], ["mia", 403], ["", 403]]) { const r = await api(who, door.route, to(seed.post)); ok(`AC-B3 ${who || "a visitor"} is refused`, r.status === want && postOf(seed.posts.post).status === "publish", r); }
  const blank = JSON.parse(JSON.stringify(to(seed.post)).replace("Wrong date on the flyer", "   ")), b = await api("ana", door.route, blank);
  ok("AC-B3 no reason, no change", b.status >= 400 && b.status < 500 && postOf(seed.posts.post).status === "publish", b);
  for (const k of ["waiting", "turned"]) { const r = await api("ana", door.route, to(seed[k])); ok(`AC-B3 only something published: ${k}`, r.status === 409 && log(seed[k], "taken down").length === 0, r); }
  const w = await screen("ana", seed.turned); ok("AC-B3 the button is only on something published", !w.has("Take it off the site") && !w.has("Put it back")); w.close();
});
await step("AC-B4", async () => {
  const before = votes(seed.class), text = postOf(seed.posts.class).content, s = await screen("ben", seed.class);
  await s.tap("Put it back"); if (s.has("Put it back on the site")) await s.tap("Put it back on the site"); backDoor = s.sent.at(-1);
  php(`wpcg_offer_again(${seed.class});`);   // it goes back with its booking page, right after the answer (F-114)
  const v = await visit(live.class), p = postOf(seed.posts.class);
  ok("AC-B4 the same page is back at the same address", p.status === "publish" && v.status === 200 && v.url === live.class && p.content === text, { p, status: v.status });
  ok("AC-B4 no new vote was needed or made", votes(seed.class) === before);
  const l = log(seed.class, "put back"); ok("AC-B4 that is in the log too, by whom", l.length === 1 && l[0][0] === String(seed.users.ben), l);
  const i = (await api("ana", `offer?id=${seed.class}`)).body.item; ok("AC-B4 it reads as live again", i.status === "approved" && i.link === live.class && !i.takenDown, i);
  ok("AC-B4 putting back twice changes nothing", (await api("ben", backDoor.route, backDoor.body)).status === 409 && log(seed.class, "put back").length === 1); s.close();
});
await step("AC-B5", async () => {
  const text = postOf(seed.posts.booked).content; (await takeDown("ben", seed.booked, "The room is gone")).close();
  php(`wpcg_offer_book(${seed.booked}); do_action("wpcg_appr_hourly");`);
  ok("AC-B5 the booking step and the hourly job leave it off", postOf(seed.posts.booked).status === "draft");
  const s = await screen("ana", seed.booked); await s.tap("Put it back"); if (s.has("Put it back on the site")) await s.tap("Put it back on the site"); s.close();
  php(`wpcg_offer_again(${seed.booked});`);
  ok("AC-B5 back with its one booking link, nothing added", postOf(seed.posts.booked).status === "publish" && postOf(seed.posts.booked).content === text);
});
await step("AC-B6", async () => {
  const s = await takeDown("ana", seed.post, "The author asked"); s.close();
  ok("AC-B6 a member's guest post too, not only offers from outside", postOf(seed.posts.post).status === "draft" && (await visit(live.post)).status === 404);
  const l = await screen("ana"); ok("AC-B7 the list shows what is off the site", /Decided/.test(l.says()) && /Harbour walk/.test(l.says()) && /Off the site/.test(l.says()), l.says()); l.close();
  const b = await screen("ben", seed.post); await b.tap("Put it back"); if (b.has("Put it back on the site")) await b.tap("Put it back on the site"); b.close();
  ok("AC-B6 and back again", postOf(seed.posts.post).status === "publish" && (await visit(live.post)).status === 200);
  const told = mails().slice(sentBefore).flatMap((m) => [m.to].flat()).filter((to) => !/^(ana|ben)@/.test(to)); ok("AC-B7 nobody outside the committee is told", told.length === 0, told);
});
done();
