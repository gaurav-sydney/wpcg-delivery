import { useEffect, useState } from "react";
import { GROUPS, loadAlerts, markSeen, needsHomeScreenHint, pushState, savedGroups, sendTest, setGroups, turnOff, turnOn, type Alert, type PushState } from "../alerts";
import { day } from "../format";
import { itemLink, useOpen } from "../nav";
import { Empty, Loading, Section, TabIcon } from "../ui";

// The bell's screen (Gaurav, 18 Dec): the alerts that went out, newest first, and this phone's switches. One list on
// the site feeds both, so someone who never turns push on still sees every alert here.

function AlertRow({ a }: { a: Alert }) {
  const open = useOpen();
  const inner = (
    <>
      <span className="alert-icon"><TabIcon id={a.group === "deals" ? "deals" : a.group === "businesses" ? "business" : a.group === "news" ? "newsletter" : "events"} /></span>
      <span className="list-text">
        <strong>{a.title}</strong>
        {a.message ? <span>{a.message}</span> : null}
        <span className="alert-when">{a.at ? day(a.at) : ""}</span>
      </span>
    </>
  );
  return a.url && !/\.pdf(\?|$)/i.test(a.url) ? (
    <a className="list-row alert-row" {...itemLink(open, a.url)}>{inner}</a>
  ) : a.url ? (
    <a className="list-row alert-row" href={a.url} target="_blank" rel="noopener">{inner}</a>
  ) : (
    <div className="list-row alert-row">{inner}</div>
  );
}

function PushCard() {
  const [state, setState] = useState<PushState | null>(null);
  const [groups, setLocal] = useState<string[]>(savedGroups);
  const [busy, setBusy] = useState(false);
  const [note, setNote] = useState<string | null>(null);

  useEffect(() => {
    pushState().then(setState, () => setState("unsupported"));
  }, []);

  const run = async (fn: () => Promise<void>, done: string) => {
    setBusy(true);
    setNote(null);
    try {
      await fn();
      setNote(done);
      setState(await pushState());
    } catch (e) {
      setNote(e instanceof Error ? e.message : String(e));
    } finally {
      setBusy(false);
    }
  };

  const toggle = (id: string) => {
    const next = groups.includes(id) ? groups.filter((g) => g !== id) : [...groups, id];
    setLocal(next);
    if (state === "on") run(() => setGroups(next), "Saved.");
  };

  if (state === null) return null;
  if (state === "needs-home-screen" || (state === "unsupported" && needsHomeScreenHint())) {
    return (
      <Empty title="Add the app to your Home Screen first">
        On iPhone, alerts work once the app is on your Home Screen. Tap Share, then Add to Home Screen, and open WPCG from there.
      </Empty>
    );
  }
  if (state === "unsupported") return <Empty title="Alerts aren't available here">This browser can't show alerts. You'll still see every alert in the list below.</Empty>;

  return (
    <div className="card push-card">
      <strong>{state === "on" ? "Alerts are on for this phone" : "Get alerts on this phone"}</strong>
      <span className="push-line">
        {state === "blocked" ? "Alerts are blocked for this app. You can allow them in your phone's settings." : "Nothing is sent between 9 PM and 8 AM."}
      </span>
      <div className="switches">
        {GROUPS.map((g) => (
          <label key={g.id} className="switch-row">
            <span>
              <strong>{g.label}</strong>
              <span>{g.line}</span>
            </span>
            <input type="checkbox" role="switch" checked={groups.includes(g.id)} disabled={busy || state === "blocked"} onChange={() => toggle(g.id)} />
          </label>
        ))}
      </div>
      <div className="card-actions">
        {state === "off" ? (
          <button className="primary" disabled={busy || groups.length === 0} onClick={() => run(() => turnOn(groups), "Alerts are on. Try a test alert.")}>
            Turn on alerts
          </button>
        ) : null}
        {state === "on" ? (
          <>
            <button className="primary" disabled={busy} onClick={() => run(sendTest, "Test sent. It should arrive in a few seconds.")}>
              Send me a test alert
            </button>
            <button className="secondary" disabled={busy} onClick={() => run(turnOff, "Alerts are off for this phone.")}>
              Turn off
            </button>
          </>
        ) : null}
      </div>
      {note ? <span className="push-note" role="status">{note}</span> : null}
    </div>
  );
}

export function Alerts({ onSeen }: { onSeen: () => void }) {
  const [alerts, setAlerts] = useState<Alert[] | null>(null);
  const [error, setError] = useState<string | null>(null);
  useEffect(() => {
    loadAlerts().then(
      (list) => {
        setAlerts(list);
        if (list[0]) markSeen(list[0].id);
        onSeen();
      },
      (e: Error) => setError(e.message),
    );
  }, [onSeen]);
  return (
    <>
      <PushCard />
      <Section title="Recent alerts">
        {alerts === null ? (
          <Loading error={error} />
        ) : alerts.length === 0 ? (
          <Empty title="No alerts yet">New events, deals, businesses and news will show here as they're added.</Empty>
        ) : (
          <div className="list-rows">
            {alerts.map((a) => (
              <AlertRow key={a.id} a={a} />
            ))}
          </div>
        )}
      </Section>
    </>
  );
}
