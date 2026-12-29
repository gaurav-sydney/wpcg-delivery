import { useCallback, useEffect, useState } from "react";
import { linkPhone, pending, session, stateWord, vote, type Item, type Session } from "../approvals";
import { at } from "../base";
import { day } from "../format";
import { Empty, Loading, Section } from "../ui";

// Committee votes (plan P-WPCG-8, section 3.3): the Pending list, each item with its answers and the votes so far,
// Approve or Reject with an optional note. The item's own rule says how many decide it. Undo and "put it on the site"
// are on the item's page under /offers.

function Badge({ item }: { item: Pick<Item, "status" | "test" | "held"> }) {
  return (
    <>
      {item.test ? <span className="appr-badge test">Test</span> : null}
      <span className={`appr-badge ${item.held ? "held" : item.status}`}>{stateWord(item)}</span>
    </>
  );
}

function Progress({ item }: { item: Item }) {
  const w = (n: number) => `${Math.min(100, (n / Math.max(1, item.committee)) * 100)}%`;
  return (
    <>
      <div className="appr-bar" aria-hidden="true">
        <span style={{ width: w(item.approvals) }} />
        <span className="no" style={{ width: w(item.rejections) }} />
      </div>
      <span className="muted">
        {item.approvals} approve, {item.rejections} reject. {item.rule || `${item.needed} of ${item.committee} needed to decide.`}
      </span>
    </>
  );
}

function ItemCard({ item, nonce, onDone }: { item: Item; nonce: string; onDone: (i: Item) => void }) {
  const [note, setNote] = useState("");
  const [busy, setBusy] = useState(false);
  const [err, setErr] = useState<string | null>(null);
  const cast = async (v: "approve" | "reject") => {
    setBusy(true);
    setErr(null);
    try {
      onDone((await vote(nonce, item.id, v, note)).item);
    } catch (e) {
      setErr((e as Error).message);
    } finally {
      setBusy(false);
    }
  };
  return (
    <article className="card" id={`item-${item.id}`} style={{ cursor: "default" }}>
      <div className="appr-head">
        <span className="appr-badge">{item.typeLabel}</span>
        <Badge item={item} />
      </div>
      <strong>{item.title}</strong>
      <span className="muted">
        From {item.from || "a member"}{item.plan ? ` (${item.plan})` : ""}, sent {day(item.submitted)}
      </span>
      {item.image ? <img className="appr-img" src={item.image} alt="" loading="lazy" /> : null}
      <dl className="appr-fields">
        {item.fields.map((f) => (
          <div key={f.label}>
            <dt>{f.label}</dt>
            <dd>{f.value}</dd>
          </div>
        ))}
      </dl>
      {item.fileUrl ? <a className="link" href={item.fileUrl} target="_blank" rel="noopener">Open the attached file</a> : null}
      <Progress item={item} />
      {item.status === "review" ? (
        <>
          <label className="appr-form">
            <span>Note for the committee (optional)</span>
            <input value={note} onChange={(e) => setNote(e.target.value)} maxLength={500} placeholder="Why, or what to change" />
          </label>
          <div className="appr-vote">
            <button type="button" className={`primary${item.myVote === "approve" ? " on" : ""}`} disabled={busy} onClick={() => cast("approve")}>
              {item.myVote === "approve" ? "Approved by you" : "Approve"}
            </button>
            <button type="button" className={`secondary${item.myVote === "reject" ? " on" : ""}`} disabled={busy} onClick={() => cast("reject")}>
              {item.myVote === "reject" ? "Rejected by you" : "Reject"}
            </button>
          </div>
          {item.myVote ? <span className="muted">You can change your vote until the item is decided.</span> : null}
        </>
      ) : (
        <span className="muted">
          {item.held ? "Approved" : stateWord(item)}{item.decided && item.status !== "taken_down" ? ` ${day(item.decided)}` : ""}. {item.held ? "Nobody outside can see it." : ""}
          {item.link ? (
            <>
              {" "}
              <a href={item.link} target="_blank" rel="noopener">See it on the site</a>
            </>
          ) : null}
        </span>
      )}
      {item.status === "approved" || item.status === "taken_down" ? <a className="link" href={at(`offers/${item.id}`)}>Open it</a> : null}
      {err ? <span className="appr-form"><span className="err">{err}</span></span> : null}
    </article>
  );
}

export function Approvals() {
  const [s, setS] = useState<Session | null>(null);
  const [lists, setLists] = useState<{ review: Item[]; decided: Item[] } | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [phone, setPhone] = useState<string | null>(null);

  const load = useCallback(async () => {
    try {
      const me = await session();
      setS(me);
      if (me.committee) setLists(await pending());
    } catch (e) {
      setError((e as Error).message);
    }
  }, []);
  useEffect(() => {
    load();
  }, [load]);

  // An alert opens /app/approvals?item=ID: bring that item into view once the list is drawn.
  useEffect(() => {
    const id = new URLSearchParams(location.search).get("item");
    if (lists && id) setTimeout(() => document.getElementById(`item-${id}`)?.scrollIntoView({ behavior: "smooth", block: "start" }), 60);
  }, [lists]);

  if (!s) return <Loading error={error} />;
  if (!s.signedIn) {
    return (
      <Empty title="Committee votes" action={<a className="primary" href={s.loginCommitteeUrl}>Sign in</a>}>
        Sign in with your WPCG website account to see what is waiting for the committee.
      </Empty>
    );
  }
  if (!s.committee) {
    return <Empty title="Committee votes">This page is for WPCG committee members. Your account is not on the committee.</Empty>;
  }
  if (!lists) return <Loading error={error} />;

  const done = (i: Item) => {
    setLists((l) => {
      if (!l) return l;
      if (i.status === "review") return { ...l, review: l.review.map((x) => (x.id === i.id ? i : x)) };
      return { review: l.review.filter((x) => x.id !== i.id), decided: [i, ...l.decided.filter((x) => x.id !== i.id)] };
    });
  };
  const link = async () => {
    try {
      await linkPhone(s.nonce);
      setPhone("This phone now gets an alert when something needs your vote.");
    } catch (e) {
      setPhone((e as Error).message);
    }
  };

  return (
    <div>
      <div className="intro">
        <strong>Committee votes</strong>
        <span className="muted">
          {lists.review.length ? `${lists.review.length} waiting for a decision.` : "Nothing is waiting for a decision."}
        </span>
      </div>
      {s.staging ? <p className="appr-note">Staging test site. Nothing here reaches the live website; mail goes only to the test accounts.</p> : null}
      <Section title="Waiting for a decision">
        {lists.review.length ? lists.review.map((i) => <ItemCard key={i.id} item={i} nonce={s.nonce} onDone={done} />) : <Empty>All caught up.</Empty>}
      </Section>
      <Section title="Alerts on this phone">
        <p className="muted">Turn on alerts with the bell first, then link this phone to your account.</p>
        <div className="actions">
          <button type="button" className="secondary" onClick={link}>Link this phone</button>
        </div>
        {phone ? <p className="muted">{phone}</p> : null}
      </Section>
      {lists.decided.length ? (
        <Section title="Decided lately">
          {lists.decided.map((i) => <ItemCard key={i.id} item={i} nonce={s.nonce} onDone={done} />)}
        </Section>
      ) : null}
    </div>
  );
}
