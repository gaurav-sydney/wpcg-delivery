// F-122 (issue 127): after a yes, a volunteer's role goes to the volunteer, not to whoever sent the offer in.
import { api, done, ok, php, seed, sql, step } from "./lib.mjs";
const u = seed.users;
const roles = (id) => JSON.parse(php(`echo wp_json_encode(array_values(get_userdata(${id})->roles));`));
const account = (name) => Number(php(`echo wp_insert_user(array("user_login"=>"${name}","user_pass"=>"pw","user_email"=>"${name}@example.test","role"=>"subscriber"));`));
/** Sent through the engine, as every door does. Open to any signed-in person here, because the throwaway site sells no plans. */
const send = (from, more = {}) => JSON.parse(php(`add_filter("wpcg_appr_types",function($t){$t["eoi"]["who"]="signed_in";return $t;});
  $r=wpcg_appr_submit(${from},"eoi",json_decode('${JSON.stringify({ role: "Guest Author", title: "Vera Volunteer", why: "I like to write.", ...more })}',true),array("source"=>"agent"));
  echo wp_json_encode(is_wp_error($r)?array("error"=>$r->get_error_code(),"fields"=>$r->get_error_data()["fields"]??null):$r);`));
const yes = async (item) => { for (const who of ["ana", "ben"]) await api(who, "vote", { id: Number(item.id), vote: "approve" }); const [status, outcome] = sql(`select status, outcome from wp_wpcg_appr_items where id=${item.id}`).split("\t"); return { status, outcome }; };
const count = () => sql("select count(*) from wp_wpcg_appr_items");
const writers = () => sql("select group_concat(user_id order by user_id) from wp_usermeta where meta_key='wp_capabilities' and meta_value like '%contributor%'");

await step("AC-A19", async () => {
  const vera = account("vera"), was = roles(u.ana);
  const item = send(u.ana, { for_email: "Vera@example.test" });
  const seen = await api("ben", `item?id=${item.id}`);
  ok("AC-A19 the committee sees whose offer it is before it votes", seen.body.item?.fields.some((f) => /vera@example\.test/i.test(f.value)), seen.body);
  const d = await yes(item);
  ok("AC-A19 sent for somebody else, that person's own account gets the role", d.status === "approved" && roles(vera).includes("contributor"), { d, roles: roles(vera) });
  ok("AC-A19 and the one who sent it does not", JSON.stringify(roles(u.ana)) === JSON.stringify(was), roles(u.ana));
});
await step("AC-A19 no account", async () => {
  const before = writers(), people = sql("select count(*) from wp_users"), d = await yes(send(u.ana, { for_email: "nobody.yet@example.test" }));
  ok("AC-A19 with no account yet, nobody gets the role", d.status === "approved" && writers() === before, { d, writers: writers() });
  ok("AC-A19 and no account is made", sql("select count(*) from wp_users") === people);
  ok("AC-A19 the decision says that no role was given, without the address", /no role given/.test(d.outcome) && !/example\.test/.test(d.outcome), d.outcome);
});
await step("AC-A19 later account", async () => {
  const item = send(u.ana, { for_email: "late@example.test" }), late = account("late"); await yes(item);
  ok("AC-A19 an account made before the yes counts", roles(late).includes("contributor"), roles(late));
});
await step("AC-A19 bad address", async () => {
  const before = count(), r = send(u.ana, { for_email: "vera at example" });
  ok("AC-A19 an address that isn't one is refused, not taken as the sender's own offer", r.error === "fields" && !!r.fields?.for_email && count() === before, r);
});
await step("AC-A20", async () => {
  const item = send(u.mia), d = await yes(item);
  ok("AC-A20 sent by the volunteer, the volunteer gets the role", d.status === "approved" && d.outcome === "gave role contributor" && roles(u.mia).includes("contributor"), { d, roles: roles(u.mia) });
  await yes(send(u.sam, { for_email: "sam@example.test" }));
  ok("AC-A20 their own address given is still their own offer", roles(u.sam).includes("contributor"), roles(u.sam));
});
await step("AC-A20 form", async () => {
  const keys = (id) => JSON.parse(php(`add_filter("wpcg_appr_types",function($t){$t["eoi"]["who"]="signed_in";return $t;}); foreach(wpcg_appr_types_for(${id}) as $t){ if("eoi"===$t["id"]) echo wp_json_encode(array_column($t["fields"],"key")); }`)).join();
  ok("AC-A20 the volunteer's form asks what it asked before", keys(u.mia) === "role,title,why,experience", keys(u.mia));
  ok("AC-A19 the committee's form also asks whose offer it is", keys(u.ana) === "role,title,why,experience,for_email", keys(u.ana));
});
done();
