import { useEffect, useRef, useState } from "react";
import { at } from "../base";
import { AgentCards } from "./AgentCards";
import { agentWasStarted, markAgentStarted, topics, unfollow, type ShowDetail } from "./items";

// The agent: the agentic-web browser runtime in web/public/agent, loaded only when the visitor starts it. It runs on
// the visitor's own AI key (kept in this browser), asks before contacting the WPCG or WPSC agent, and shows its
// answers as cards here through website_show.
type Engine = { byokKey?: string; mockLLM?: boolean };

const STARTERS = ["What's on at WPCG this month?", "What junior programs does the sports club run?", "Find a local painter", "Show my saved items"];

function ask(question: string) {
  const input = document.querySelector<HTMLTextAreaElement | HTMLInputElement>("#ns-input");
  const send = document.querySelector<HTMLButtonElement>("#ns-send");
  if (!input || !send) return;
  input.value = question;
  input.dispatchEvent(new Event("input", { bubbles: true }));
  send.click();
}

export function AgentPanel() {
  const root = useRef<HTMLDivElement>(null);
  const [state, setState] = useState<"idle" | "loading" | "ready" | "failed">("idle");
  const [engine, setEngine] = useState<Engine | null>(null);
  const [shown, setShown] = useState<ShowDetail[]>([]);
  const [followed, setFollowed] = useState<string[]>(() => topics());

  useEffect(() => {
    const onShow = (e: Event) => setShown((s) => [(e as CustomEvent<ShowDetail>).detail, ...s].slice(0, 6));
    const onChange = () => setFollowed(topics());
    document.addEventListener("wpcg-app:show", onShow);
    document.addEventListener("wpcg-app:changed", onChange);
    return () => {
      document.removeEventListener("wpcg-app:show", onShow);
      document.removeEventListener("wpcg-app:changed", onChange);
    };
  }, []);

  useEffect(() => {
    if (agentWasStarted()) void start();
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, []);

  async function start() {
    if (!root.current || state === "loading" || state === "ready") return;
    setState("loading");
    markAgentStarted();
    try {
      const base = new URL(at("agent/"), location.origin).href;
      const runtime = await import(/* @vite-ignore */ base + "runtime/index.js");
      const booted = await runtime.boot(root.current, { originUrl: base, sandboxWorkerUrl: base + "runtime/sandbox-worker.js" });
      setEngine(booted.engine);
      setState("ready");
    } catch (error) {
      console.error("The agent could not start", error);
      setState("failed");
    }
  }

  const hasKey = !!engine && (engine.mockLLM || (!!engine.byokKey && engine.byokKey !== "demo"));
  return (
    <div className="agent">
      {state === "idle" || state === "failed" ? (
        <div className="card start-card">
          <strong>Agent with your own AI key</strong>
          <span className="small">
            Asks the community group and the sports club for you, with your OK each time, and shows answers as cards you can save, add to your calendar or share. Your key stays in this browser.
          </span>
          {state === "failed" ? <span className="small">The agent couldn't start. Quick answers still work.</span> : null}
          <div className="actions">
            <button className="primary" onClick={start}>
              Start the agent
            </button>
          </div>
        </div>
      ) : null}
      {state === "loading" ? <p className="muted status-line">Starting the agent…</p> : null}
      {state === "ready" ? (
        <>
          <p className="muted small status-line">
            {hasKey
              ? "Your AI key is connected. Answers show as cards above the chat."
              : "Add your own AI key in ⚙ AI model settings below the chat to start. It stays in this browser."}
          </p>
          <div className="chips">
            {[...STARTERS, ...followed.map((t) => `What's new about ${t}?`)].map((q) => (
              <button key={q} className="chip" onClick={() => ask(q)}>
                {q}
              </button>
            ))}
          </div>
          {followed.length ? (
            <p className="small muted">
              Following:{" "}
              {followed.map((t) => (
                <button key={t} className="chip" onClick={() => unfollow(t)} title="Stop following">
                  {t} ✕
                </button>
              ))}
            </p>
          ) : null}
          {shown.map((s, i) => (
            <AgentCards key={shown.length - i} title={s.title} items={s.items} focus={s.focus} />
          ))}
        </>
      ) : null}
      <div id="agent-app" ref={root} hidden={state !== "ready" && state !== "loading"}>
        <div data-ns-slot="header"></div>
        <div className="assistant-panels">
          <div data-ns-slot="chat"></div>
          <div data-ns-slot="agents"></div>
        </div>
        <div data-ns-slot="settings"></div>
      </div>
    </div>
  );
}
