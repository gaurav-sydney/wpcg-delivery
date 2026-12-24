// F-113, story 2 (issue 63): an approved item waiting for its publish date can be taken back too, and its sender sees a fair word.
import { api, done, log, ok, php, postOf, screen, seed, sql, step, votes } from "./lib.mjs";
const tap = async (who, id, ...taps) => { const s = await screen(who, id); for (const t of taps) Array.isArray(t) ? await s.fill(...t) : await s.tap(t); return s; };
const down = (who, id, why) => tap(who, id, "Take it off the site", ["reason", why], "Take it off");
const back = async (who, id) => { const s = await tap(who, id, "Put it back"); if (s.has("Put it back on the site")) await s.tap("Put it back on the site"); return s; };
const when = () => sql(`select post_date from wp_posts where ID=${seed.posts.later}`);
const due = when(), day = due.slice(0, 10);

await step("AC-B8", async () => {
  const { body } = await api("ana", `offer?id=${seed.later}`); ok("AC-B8 an approved item says the day it goes live", body.item.status === "approved" && body.item.scheduled === day && body.item.link === "", body.item);
  const l = await screen("ana"); ok("AC-B8 the list shows it as scheduled", /New year note/.test(l.says()) && /Scheduled/.test(l.says()), l.says()); l.close();
  const s = await down("ana", seed.later, "Hold for the sponsor"); ok("AC-B8 it is taken back before its day", postOf(seed.posts.later).status === "draft" && /Off the site/.test(s.says()), postOf(seed.posts.later)); s.close();
  php(`wp_publish_post_check: check_and_publish_future_post(${seed.posts.later});`); ok("AC-B8 its day passing does not publish it", postOf(seed.posts.later).status === "draft");
});
await step("AC-B9", async () => {
  const before = votes(seed.later); (await back("ben", seed.later)).close();
  ok("AC-B9 put back before the day: scheduled for the same day again", postOf(seed.posts.later).status === "future" && when() === due, { ...postOf(seed.posts.later), when: when() });
  (await down("ben", seed.later, "Once more")).close();
  sql(`update wp_wpcg_appr_items set fields=replace(fields,'${day}','2026-01-05') where id=${seed.later}`); sql(`update wp_posts set post_date='2026-01-05 08:00:00', post_date_gmt='2026-01-04 21:00:00' where ID=${seed.posts.later}`);
  (await back("ana", seed.later)).close();
  ok("AC-B9 put back after the day: live at once", postOf(seed.posts.later).status === "publish", postOf(seed.posts.later));
  ok("AC-B9 with no new vote", votes(seed.later) === before && log(seed.later, "put back").length === 2);
  const { body } = await api("ana", `offer?id=${seed.later}`); ok("AC-B9 and it no longer says scheduled", !body.item.scheduled && !!body.item.link, body.item);
});
await step("AC-B10", async () => {
  (await down("ana", seed.post, "Complaint from a neighbour")).close();
  const mine = await api("mia", "mine"), one = await api("mia", `item?id=${seed.post}`), text = JSON.stringify([mine.body, one.body]);
  ok("AC-B10 the sender sees it is off the site", mine.body.items.find((i) => i.id === seed.post)?.status === "taken_down" && one.body.item?.status === "taken_down");
  ok("AC-B10 the sender does not see the reason or who did it", !/Complaint/.test(text) && !/"by"/.test(text), text);
  const c = await api("ben", `item?id=${seed.post}`); ok("AC-B10 the committee does", c.body.item?.takenDown?.reason === "Complaint from a neighbour", c.body.item);
});
done();
