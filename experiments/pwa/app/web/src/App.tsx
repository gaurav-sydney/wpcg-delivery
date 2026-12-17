import { useEffect, useState } from "react";
import pack from "../../pack/wpcg.json";
import { Ask } from "./screens/Ask";
import { Deals } from "./screens/Deals";
import { Events } from "./screens/Events";
import { Find } from "./screens/Find";
import { More } from "./screens/More";
import { Now } from "./screens/Now";

// The Ask screen's answer code looks here for the index; the Worker serves the filtered copy.
(globalThis as { FX_AGENTIC_WPCG?: object }).FX_AGENTIC_WPCG = { contentUrl: "/api/index" };

const tabFor = (path: string) => pack.tabs.find((t) => t.path === path)?.id ?? "now";

export default function App() {
  const [tab, setTab] = useState(() => tabFor(location.pathname));

  useEffect(() => {
    const onPop = () => setTab(tabFor(location.pathname));
    addEventListener("popstate", onPop);
    if ("serviceWorker" in navigator) navigator.serviceWorker.register("/sw.js").catch(() => undefined);
    return () => removeEventListener("popstate", onPop);
  }, []);

  function go(id: string) {
    const t = pack.tabs.find((x) => x.id === id);
    if (!t) return;
    if (location.pathname !== t.path) history.pushState(null, "", t.path);
    setTab(id);
    scrollTo(0, 0);
  }

  const label = pack.tabs.find((t) => t.id === tab)?.label ?? "";
  return (
    <div className="app">
      <header>
        <img src="/icon-192.png" alt="" width={32} height={32} />
        <span>{tab === "now" ? pack.shortName : label}</span>
      </header>
      <main>
        {tab === "now" ? <Now go={go} /> : null}
        {tab === "events" ? <Events /> : null}
        {tab === "directory" ? <Find /> : null}
        {tab === "deals" ? <Deals /> : null}
        {tab === "ask" ? <Ask /> : null}
        {tab === "more" ? <More /> : null}
      </main>
      <nav>
        {pack.tabs.map((t) => (
          <button key={t.id} className={t.id === tab ? "on" : ""} aria-current={t.id === tab ? "page" : undefined} onClick={() => go(t.id)}>
            {t.label}
          </button>
        ))}
      </nav>
    </div>
  );
}
