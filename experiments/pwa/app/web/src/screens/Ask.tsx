import { useEffect, useState } from "react";
import { AgentCards } from "../agent/AgentCards";
import { AgentPanel } from "../agent/AgentPanel";
import { AgentTrial } from "../agent/AgentTrial";
import { agentWasStarted, savedItems } from "../agent/items";
import pack from "../../../pack/wpcg.json";
import { itemLink, useOpen } from "../nav";
import { itemKey } from "../../../worker/src/screens/items";
import { useScreen } from "../useScreen";
import type { ItemsScreen } from "../types";
import { Picture } from "../ui";
// The website assistant's own answer code, copied at build by scripts/copy-ask.mjs. It reads the index from
// /api/index (set in App), so the app answers exactly as the website's assistant does, with no model.
// @ts-expect-error plain JS module with no types
import { SiteAnswer } from "../ask/vendor/site-answer.js";

interface Answer {
  found: boolean;
  lead: string;
  items: { text: string; url?: string }[];
  links: { title: string; url: string }[];
  contact: { url: string } | null;
}

// Ask has two modes. Quick answers need no AI key: the website assistant's own rule-based answers. The agent runs on
// the visitor's own key and asks WPCG and WPSC (see agent/AgentPanel). Saved items show in both.
// Staging experiment (P-WPCG-7): a third mode, "Agent trial", is the AG-UI agent shared with the website's chat.
// It shows only where the trial plugin answers (WPCG staging); on live the switch stays as it was.
const trialHere = () => typeof location !== "undefined" && location.host === new URL(pack.sites.staging.wpcg).host;

export function Ask() {
  const [mode, setMode] = useState<"quick" | "agent" | "trial">(() => (trialHere() && /[?&]agui\b/.test(location.search) ? "trial" : agentWasStarted() ? "agent" : "quick"));
  const trial = trialHere();
  const [saved, setSaved] = useState(() => savedItems());
  useEffect(() => {
    const sync = () => setSaved(savedItems());
    document.addEventListener("wpcg-app:changed", sync);
    return () => document.removeEventListener("wpcg-app:changed", sync);
  }, []);
  return (
    <div className="ask">
      <div className={trial ? "segmented three" : "segmented"} role="tablist" aria-label="How to ask">
        <button role="tab" aria-selected={mode === "quick"} className={mode === "quick" ? "on" : ""} onClick={() => setMode("quick")}>
          Quick answers
        </button>
        <button role="tab" aria-selected={mode === "agent"} className={mode === "agent" ? "on" : ""} onClick={() => setMode("agent")}>
          Agent
        </button>
        {trial ? (
          <button role="tab" aria-selected={mode === "trial"} className={mode === "trial" ? "on" : ""} onClick={() => setMode("trial")}>
            Agent trial
          </button>
        ) : null}
      </div>
      <div hidden={mode !== "quick"}>
        <QuickAnswers />
      </div>
      <div hidden={mode !== "agent"}>
        <AgentPanel />
      </div>
      {trial ? (
        <div hidden={mode !== "trial"}>
          <AgentTrial visible={mode === "trial"} />
        </div>
      ) : null}
      {saved.length ? <AgentCards title="Saved" items={saved} /> : null}
    </div>
  );
}

function QuickAnswers() {
  const open = useOpen();
  // Gaurav, 18 Dec: answers lost their pictures. Each answer item that is a page the app knows gets that page's picture.
  const known = useScreen<ItemsScreen>("items").data;
  const pictureFor = (url: string) => {
    const key = itemKey(url);
    return (Array.isArray(known?.items) ? known.items : []).find((i) => itemKey(i.url) === key) ?? null;
  };
  const [question, setQuestion] = useState("");
  const [turns, setTurns] = useState<{ q: string; a: Answer | null; failed?: boolean }[]>([]);
  const [busy, setBusy] = useState(false);

  async function ask(q: string) {
    const text = q.trim();
    if (!text || busy) return;
    setQuestion("");
    setBusy(true);
    setTurns((t) => [...t, { q: text, a: null }]);
    try {
      const a = (await SiteAnswer.answer(text)) as Answer;
      setTurns((t) => t.map((x, i) => (i === t.length - 1 ? { q: text, a } : x)));
    } catch {
      setTurns((t) => t.map((x, i) => (i === t.length - 1 ? { q: text, a: null, failed: true } : x)));
    } finally {
      setBusy(false);
    }
  }

  return (
    <div className="quick">
      {turns.length === 0 ? (
        <div className="intro">
          <strong>Ask about Wentworth Point</strong>
          <span className="muted">Instant answers from the WPCG website about events, local businesses and member deals. No AI key needed.</span>
          <div className="suggestions">
            {pack.starters.map((s) => (
              <button key={s} className="suggestion" onClick={() => ask(s)}>
                {s}
                <span aria-hidden="true">›</span>
              </button>
            ))}
          </div>
        </div>
      ) : null}
      {turns.map((t, i) => (
        <div key={i} className="turn">
          <p className="q">{t.q}</p>
          {t.failed ? (
            <p className="a">I couldn't read the website just now. Try again when you're online.</p>
          ) : !t.a ? (
            <p className="a muted">Looking…</p>
          ) : (
            <div className="a">
              <p>{t.a.lead}</p>
              {t.a.items.length ? (
                <ul className="answer-items">
                  {t.a.items.map((it, j) => {
                    const found = it.url ? pictureFor(it.url) : null;
                    return (
                      <li key={j}>
                        {it.url ? (
                          <a className="answer-item" {...itemLink(open, it.url)}>
                            <span className="answer-thumb"><Picture image={found?.image || ""} name={found?.title || it.text} /></span>
                            <span>{it.text}</span>
                          </a>
                        ) : (
                          it.text
                        )}
                      </li>
                    );
                  })}
                </ul>
              ) : null}
              {t.a.links.map((l) => (
                <a key={l.url} className="website" href={l.url} target="_blank" rel="noopener">
                  {l.title}
                </a>
              ))}
              {!t.a.found && t.a.contact ? (
                <a className="website" href={t.a.contact.url} target="_blank" rel="noopener">
                  Contact the team
                </a>
              ) : null}
            </div>
          )}
        </div>
      ))}
      <form
        className="ask-box"
        onSubmit={(e) => {
          e.preventDefault();
          ask(question);
        }}
      >
        <input type="text" aria-label="Your question" placeholder="Ask about events, deals or businesses" value={question} onChange={(e) => setQuestion(e.target.value)} />
        <button className="primary" disabled={busy || !question.trim()}>
          Ask
        </button>
      </form>
    </div>
  );
}
