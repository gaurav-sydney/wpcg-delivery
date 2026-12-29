import { useEffect, useState } from "react";
import { linkPhone, mine, session, stateWord, submit, type Field, type Mine, type Session, type SubType } from "../approvals";
import { day } from "../format";
import { Empty, Loading, Section } from "../ui";

// Member submissions (plan P-WPCG-8, sections 3.0 to 3.2): paid members only (Gaurav, 19 Dec: "A"), signed in with
// their website account. Pick a type, fill its form, then Submit. While the site
// opens sending to its approvers only (members.who), anyone else reads that it isn't open yet.

function Input({ f, value, set, error }: { f: Field; value: string; set: (v: string) => void; error?: string }) {
  const common = { value, required: f.required, onChange: (e: { target: { value: string } }) => set(e.target.value) };
  return (
    <label>
      <span>{f.label}{f.required || /optional/i.test(f.label) ? "" : " (optional)"}</span>
      {f.kind === "textarea" ? (
        <textarea {...common} rows={f.rows ?? 4} />
      ) : f.kind === "select" ? (
        <select {...common}>
          <option value="">Choose…</option>
          {(f.options ?? []).map((o) => <option key={o}>{o}</option>)}
        </select>
      ) : (
        <input {...common} type={f.kind === "datetime" ? "datetime-local" : f.kind === "text" ? "text" : f.kind} />
      )}
      {f.hint ? <span className="hint">{f.hint}</span> : null}
      {error ? <span className="err">{error}</span> : null}
    </label>
  );
}

function Form({ s, t, onSent, back }: { s: Session; t: SubType; onSent: (title: string) => void; back: () => void }) {
  const [vals, setVals] = useState<Record<string, string>>({});
  const [file, setFile] = useState<File | null>(null);
  const [errors, setErrors] = useState<Record<string, string>>({});
  const [msg, setMsg] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const fileField = t.fields.find((f) => f.kind === "file");

  const send = async () => {
    if (file && file.size > s.fileMaxMb * 1024 * 1024) {
      setErrors({ file: `Files can be up to ${s.fileMaxMb} MB.` });
      return;
    }
    setBusy(true);
    setMsg(null);
    setErrors({});
    try {
      const r = await submit(s.nonce, t.id, vals, file, "form", s.staging);
      onSent(r.item.title);
    } catch (e) {
      setErrors((e as Error & { fields?: Record<string, string> }).fields ?? {});
      setMsg((e as Error).message);
    } finally {
      setBusy(false);
    }
  };

  return (
    <div>
      <button type="button" className="back link" onClick={back}>‹ All types</button>
      <div className="intro">
        <strong>{t.label}</strong>
        <span className="muted">{t.blurb}</span>
      </div>
      <Section title="Your answers">
        <form className="appr-form" onSubmit={(e) => { e.preventDefault(); send(); }}>
          {t.fields.filter((f) => f.kind !== "file").map((f) => (
            <Input key={f.key} f={f} value={vals[f.key] ?? ""} set={(v) => setVals((x) => ({ ...x, [f.key]: v }))} error={errors[f.key]} />
          ))}
          {fileField ? (
            <label>
              <span>{fileField.label}</span>
              <input type="file" accept="image/*,.pdf,.doc,.docx,.txt" onChange={(e) => setFile(e.target.files?.[0] ?? null)} />
              <span className="hint">Up to {s.fileMaxMb} MB.</span>
              {errors.file ? <span className="err">{errors.file}</span> : null}
            </label>
          ) : null}
          {msg ? <p className={Object.keys(errors).length ? "err" : "muted"}>{msg}</p> : null}
          <div className="actions">
            <button type="submit" className="primary" disabled={busy}>{busy ? "Sending…" : "Submit for approval"}</button>
          </div>
          <span className="hint">The committee reviews every submission. You get an email when it is received and when it is decided.</span>
        </form>
      </Section>
    </div>
  );
}

export function Submit() {
  const [s, setS] = useState<Session | null>(null);
  const [items, setItems] = useState<Mine[]>([]);
  const [error, setError] = useState<string | null>(null);
  const [type, setType] = useState<SubType | null>(null);
  const [sent, setSent] = useState<string | null>(null);
  const [phone, setPhone] = useState<string | null>(null);

  const load = async () => {
    try {
      const me = await session();
      setS(me);
      if (me.signedIn) setItems((await mine()).items);
    } catch (e) {
      setError((e as Error).message);
    }
  };
  useEffect(() => {
    load();
  }, []);

  if (!s) return <Loading error={error} />;
  if (!s.signedIn) {
    return (
      <Empty title="Send something to WPCG" action={<a className="primary" href={s.loginUrl}>Sign in</a>}>
        {s.open ? "Members can send events, classes, guest posts, business listings and deals for the committee to approve. Sign in with your WPCG website account." : "Sending from the app isn't open to members yet."}
      </Empty>
    );
  }
  if (!s.types.length && !s.open) return <Empty title="Not open yet">Sending from the app isn't open to members yet.</Empty>;
  if (!s.types.length) {
    return (
      <div>
        <Empty title="Members only">Submissions are open to paid WPCG members. Join with one of these plans, then come back here.</Empty>
        <div className="appr-types">
          {s.plans.map((p) => (
            <a key={p.id} className="card" href={p.url} target="_blank" rel="noopener">
              <strong>{p.label}</strong>
              <span className="muted">{p.price}</span>
            </a>
          ))}
        </div>
      </div>
    );
  }
  if (type) {
    return (
      <Form
        s={s}
        t={type}
        back={() => setType(null)}
        onSent={(title) => {
          setType(null);
          setSent(title);
          load();
          scrollTo(0, 0);
        }}
      />
    );
  }
  const link = async () => {
    try {
      await linkPhone(s.nonce);
      setPhone("This phone now gets an alert when the committee decides.");
    } catch (e) {
      setPhone((e as Error).message);
    }
  };
  return (
    <div>
      <div className="intro">
        <strong>Send something to WPCG</strong>
        <span className="muted">{s.member ? `${s.member.label} member. ` : ""}The committee reviews every submission before it goes on the site.</span>
      </div>
      {s.staging ? <p className="appr-note">Staging test site. Nothing you send here reaches the live website.</p> : null}
      {sent ? <p className="appr-note">Thanks, “{sent}” is with the committee. We have emailed you a copy.</p> : null}
      <Section title="What would you like to send?">
        <div className="appr-types">
          {s.types.map((t) => (
            <button key={t.id} type="button" className="card" onClick={() => { setType(t); setSent(null); scrollTo(0, 0); }}>
              <strong>{t.label}</strong>
              <span className="muted">{t.blurb}</span>
            </button>
          ))}
        </div>
      </Section>
      <Section title="Your submissions">
        {items.length ? (
          <div className="list-rows">
            {items.map((i) => (
              <div key={i.id} className="list-row">
                <span className="list-text">
                  <strong>{i.title}</strong>
                  <span>{i.typeLabel}, sent {day(i.submitted)}. {stateWord(i)}{i.test ? " (test)" : ""}</span>
                  {i.link ? <a href={i.link} target="_blank" rel="noopener">See it on the site</a> : null}
                </span>
              </div>
            ))}
          </div>
        ) : (
          <Empty>Nothing sent yet.</Empty>
        )}
        <div className="actions">
          <button type="button" className="secondary" onClick={link}>Get alerts on this phone</button>
        </div>
        {phone ? <p className="muted">{phone}</p> : null}
      </Section>
    </div>
  );
}
