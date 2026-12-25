// The rules of an offer that arrives by email (#51, F-108, F-109; R-S4 to R-S7): what is open, who settles it, when it can be
// voted on, what approval does, and what a connector is asked for. Pure functions over a small store, no HTTP and no mail.
// One copy: the contract twin imports it and the standalone clickthrough inlines it. The WordPress engine ports it (#52, #53).
//
// Nothing here is about classes, robots or TidyCal by name: a type's open details (`needs`) and what it waits for
// (`schedulable`) are rows in entry-points.yaml, compiled into contract.json.

/**
 * @param db      {submission[], event[], post[], offers{}, outbox[], sponsors{}, clock}
 * @param config  contract.entry_points: {channels, needs_catalogue, types}
 * @param read    port: mail -> offer.reading/1 (recorded readings on the twin, one forced model call in production)
 * @param nextId  () -> number
 * @param refuse  (code, message?) -> never
 */
export function createOffers({ db, config, read, nextId, refuse }) {
  db.offers = db.offers ?? {};
  db.outbox = db.outbox ?? [];
  const now = () => (db.clock ? new Date(db.clock) : new Date());
  const sydneyDay = (d) => new Intl.DateTimeFormat("en-CA", { timeZone: "Australia/Sydney" }).format(d);
  // A Sydney wall-clock time with its own offset (+11:00 in summer, +10:00 in winter).
  const sydneyTime = (local) => {
    const name = new Intl.DateTimeFormat("en", { timeZone: "Australia/Sydney", timeZoneName: "longOffset" }).formatToParts(new Date(`${local}:00+10:00`)).find((x) => x.type === "timeZoneName").value;
    return `${local}:00${name.replace("GMT", "")}`;
  };
  const row = (id) => db.submission.find((s) => s.id === id) ?? refuse("not_found");
  const given = (a) => a && a.value !== undefined && a.value !== null && a.value !== "" && !(Array.isArray(a.value) && !a.value.length);
  const settled = (a) => given(a) && a.confirmed !== false;

  /** What is still open, from the type's needs and the answers so far. The only place that decides it. */
  function openOf(type, answers) {
    return (config.types[type]?.needs ?? []).flatMap((key) => {
      const need = config.needs_catalogue[key];
      const a = answers[key];
      if (settled(a) || (need.only_if_given && !a)) return [];
      return [{ key, ask: need.ask, kind: need.kind, blocks: need.blocks !== false, options: a?.options ?? null, value: a?.value ?? null, note: a?.note ?? null,
        owner: a ? (need.owner_if_unconfirmed ?? "wpcg") : need.owner }];
    });
  }

  function span(answers) {
    const day = settled(answers.date) ? answers.date.value : null;
    const slots = given(answers.sessions) ? answers.sessions.value : [];
    if (!day || !slots.length) return { starts: null, ends: null };
    return { starts: `${day}T${slots.map((s) => s.start).sort()[0]}`, ends: `${day}T${slots.map((s) => s.end).sort().at(-1)}` };
  }

  function detail(id) {
    const s = row(id);
    const o = db.offers[id] ?? { source: "app", offered_by: null, answers: {}, questions: [], updates: [], booking: null, link: null };
    const open = s.status === "needs_details" || s.status === "review" ? openOf(s.type, o.answers) : [];
    return { id: s.id, type: s.type, title: s.title, status: s.status, source: o.source, submitted_by: s.submitted_by, offered_by: o.offered_by,
      answers: o.answers, missing: open.filter((n) => n.blocks).map((n) => n.key), open, questions: o.questions, updates: o.updates, ...span(o.answers),
      booking: o.booking, votes_for: s.votes_for, votes_against: s.votes_against, threshold: s.threshold, link: o.link };
  }

  const saved = (id, changes, event = null) => ({ saved: true, preview: false, record_id: id, changes: changes.length ? changes : [{ field: "(none)", from: null, to: null }], item: detail(id), event });

  /** Moves on when nothing that blocks is open. Returns the event, or null. */
  function advance(id) {
    const s = row(id);
    if (s.status !== "needs_details" || detail(id).missing.length) return null;
    s.status = "review";
    return "community.submission.ready";
  }

  /** wpcg/intake: one mail in. */
  function intake({ mail, channel, confirm }) {
    for (const k of ["message_id", "thread_ref", "forwarded_by", "subject", "text"]) if (typeof mail?.[k] !== "string") refuse("invalid_input", `the mail has no ${k}`);
    const sponsor = (db.sponsors ?? {})[mail.forwarded_by.toLowerCase()];
    if (!sponsor || mail.sender_checked !== true) refuse("not_sponsored");
    const known = Object.entries(db.offers).find(([, o]) => o.thread_ref === mail.thread_ref);
    if (known) return follow(Number(known[0]), mail, confirm);

    const r = read(mail);
    if (!r?.is_offer || !config.channels[channel].types.includes(r.type)) refuse("not_an_offer");
    const open = openOf(r.type, r.answers).filter((n) => n.blocks);
    const status = open.length ? "needs_details" : "review";
    const changes = [{ field: "type", from: null, to: r.type }, { field: "title", from: null, to: r.title }, { field: "status", from: null, to: status }];
    if (!confirm) return { saved: false, preview: true, changes, item: null, event: null };
    const s = { id: nextId(), type: r.type, title: r.title, status, submitted_by: sponsor, submitted_at: mail.received_at ?? now().toISOString(), votes_for: 0, votes_against: 0, threshold: 3 };
    db.submission.push(s);
    db.offers[s.id] = { source: channel, thread_ref: mail.thread_ref, messages: [mail.message_id], offered_by: r.offered_by ?? null, answers: structuredClone(r.answers),
      questions: r.questions ?? [], updates: [], booking: null, link: null };
    return saved(s.id, changes, "community.submission.received");
  }

  /** A later mail in the same conversation (R-S6), or the same mail again. */
  function follow(id, mail, confirm) {
    const o = db.offers[id]; const s = row(id);
    if (o.messages.includes(mail.message_id)) return saved(id, []);
    const r = read(mail);
    const openKeys = new Set(s.status === "needs_details" ? openOf(s.type, o.answers).map((n) => n.key) : []);
    const fills = Object.entries(r?.answers ?? {}).filter(([k, a]) => openKeys.has(k) && given(a));
    const changes = fills.map(([k, a]) => ({ field: k, from: o.answers[k]?.value ?? o.answers[k]?.options ?? null, to: a.value }));
    if (s.status !== "needs_details") changes.push({ field: "updates", from: o.updates.length, to: o.updates.length + 1 });
    if (!confirm) return { saved: false, preview: true, changes, item: detail(id), event: null };
    o.messages.push(mail.message_id);
    for (const [k, a] of fills) o.answers[k] = structuredClone(a);
    o.updates.push({ at: mail.received_at ?? now().toISOString(), subject: mail.subject, filled: fills.map(([k]) => k) });
    return saved(id, changes, advance(id));
  }

  const HHMM = /^([01]\d|2[0-3]):[0-5]\d$/;
  const CHECK = {
    date: (v) => typeof v === "string" && /^\d{4}-\d{2}-\d{2}$/.test(v) && !Number.isNaN(Date.parse(`${v}T00:00:00Z`)) && new Date(`${v}T00:00:00Z`).toISOString().startsWith(v) && v >= sydneyDay(now()),
    sessions: (v) => Array.isArray(v) && v.length > 0 && v.every((x) => HHMM.test(x?.start) && HHMM.test(x?.end) && x.start < x.end),
    registration: (v) => ["tidycal", "link", "text", "email", "none"].includes(v?.mode) && (["tidycal", "none"].includes(v.mode) || Boolean(v.to)),
    text: (v) => typeof v === "string" && v.trim().length > 0,
    number: (v) => Number.isInteger(v) && v > 0 && v < 1000,
    file: (v) => typeof v === "string" && v.trim().length > 0,
  };

  /** wpcg/settle: the committee answers what is open. */
  function settle({ id, answers, confirm }) {
    const s = row(id); const o = db.offers[id];
    if (!o || s.status !== "needs_details") refuse("invalid_input", "this submission has nothing left to settle");
    const open = new Map(openOf(s.type, o.answers).map((n) => [n.key, n]));
    const entries = Object.entries(answers ?? {});
    if (!entries.length) refuse("invalid_input", "no answers given");
    for (const [k, v] of entries) {
      if (!open.has(k)) refuse("invalid_input", `${k} is not open`);
      if (!CHECK[open.get(k).kind](v)) refuse("invalid_input", k === "date" ? "date must be a real day from today on, as YYYY-MM-DD" : `${k} is not a valid answer`);
    }
    const changes = entries.map(([k, v]) => ({ field: k, from: o.answers[k]?.value ?? o.answers[k]?.options ?? null, to: v }));
    if (!confirm) return { saved: false, preview: true, changes, item: detail(id), event: null };
    for (const [k, v] of entries) o.answers[k] = { value: v };
    return saved(id, changes, advance(id));
  }

  /** What approval waits for: a schedulable type has its booking page first, and goes public with it (#64). */
  function wantsOf(s) {
    const o = db.offers[s.id];
    if (!o || s.status !== "approved") return [];
    return config.types[s.type]?.schedulable ? ["booking_link"] : [];
  }

  /** Called once, when the vote decides. Publishes, or asks the connector first; tells the outbox either way. */
  function onDecided(id) {
    const s = row(id); const o = db.offers[id];
    const wants = wantsOf(s);
    const d = { event: "community.submission.decided", delivery_id: `d-${id}`, submission_id: id, type: s.type, status: s.status, decided_at: now().toISOString(), wants };
    if (wants.includes("booking_link")) {
      const a = o.answers; const many = a.sessions.value.length > 1;
      const mins = (t) => Number(t.slice(0, 2)) * 60 + Number(t.slice(3));
      d.bookings = a.sessions.value.map((x, i) => ({ unique_id: `${id}-${i + 1}`, title: many ? `${s.title}: ${x.label}` : s.title, provider_name: a.organiser.value, class_date: a.date.value,
        start_time: x.start, duration_minutes: mins(x.end) - mins(x.start), max_participants: a.capacity?.value ?? null }));
      o.booking = { state: "waiting", slots: d.bookings.map((b) => ({ unique_id: b.unique_id, ref: null, url: null })) };
    } else if (o && s.status === "approved") publish(s, o);
    db.outbox.push({ message: d, delivered: false });
  }

  // A schedulable type has its booking page; anything else said about joining is the other way (#64).
  const ALSO = { text: (r) => `You can also text ${r.to} to register.`, email: (r) => `You can also email ${r.to} to register.`, link: (r) => `You can also register at ${r.to}` };
  const JOIN = { text: (r) => `Text ${r.to} to register.`, email: (r) => `Email ${r.to} to register.`, link: (r) => `Register at ${r.to}.`, tidycal: () => "", none: () => "Just turn up." };

  function publish(s, o) {
    const a = o.answers; const id = nextId();
    if (config.types[s.type].publish === "post") {
      db.post.push({ id, title: s.title, content: a.body.value, excerpt: a.author_line?.value ?? "", status: "publish", date: now().toISOString(), categories: ["guest-post"], tenant: "wpcg", link: `/app/n/${id}` });
      o.link = `/app/n/${id}`;
      return;
    }
    const t = span(a);
    const lines = [a.description.value, ...(a.sessions.value.length > 1 ? a.sessions.value.map((x) => `${x.start} to ${x.end}, ${x.label}: ${x.about}`) : []),
      config.types[s.type].schedulable ? "Book online." : "",
      a.registration ? (config.types[s.type].schedulable ? ALSO : JOIN)[a.registration.value.mode]?.(a.registration.value) : ""].filter(Boolean);
    db.event.push({ id, title: s.title, description: lines.join("\n"), start: sydneyTime(t.starts), end: sydneyTime(t.ends), venue: a.venue.value, organiser: a.organiser.value, status: "publish", tenant: "wpcg", link: `/app/e/${id}` });
    o.link = `/app/e/${id}`; o.event_id = id;
  }

  /** wpcg/attach-booking: one session's link comes back. The item is published when every session has its link. A repeat changes nothing. */
  function attachBooking({ id, unique_id, booking_ref, booking_url, confirm }) {
    const s = row(id); const o = db.offers[id];
    const slot = o?.booking?.slots.find((x) => x.unique_id === unique_id);
    if (!slot) refuse("not_waiting");
    if (slot.ref) return slot.ref === booking_ref ? saved(id, []) : refuse("not_waiting");
    if (!/^https:\/\//.test(booking_url)) refuse("invalid_input", "booking_url must be an https address");
    const changes = [{ field: "booking", from: "waiting", to: booking_url }];
    if (!confirm) return { saved: false, preview: true, changes, item: detail(id), event: null };
    Object.assign(slot, { ref: booking_ref, url: booking_url });
    if (o.booking.slots.some((x) => !x.ref)) return saved(id, changes);
    o.booking.state = "attached";
    publish(s, o);
    return saved(id, changes, "community.event.published");
  }

  /** What the public class page may show. No offered_by, no notes, no questions. */
  function publicClass(eventId) {
    const o = Object.values(db.offers).find((x) => x.event_id === eventId);
    if (!o) return null;
    const r = o.answers.registration?.value ?? null;
    const urls = o.booking?.slots.map((x) => x.url) ?? [];
    return { sessions: o.answers.sessions.value.map((x, i) => ({ ...x, book: urls[i] ?? null })), cost: o.answers.cost?.value ?? null, description: o.answers.description.value,
      registration: r && { mode: r.mode, to: r.mode === "tidycal" ? urls[0] ?? null : r.to ?? null, note: r.mode === "tidycal" ? null : r.note ?? null } };
  }

  return { intake, settle, attachBooking, onDecided, detail, publicClass };
}
