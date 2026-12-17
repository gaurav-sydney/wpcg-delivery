import { useEffect, useState } from "react";
import pack from "../../pack/wpcg.json";
import { at, BASE } from "./base";
import { Ask } from "./screens/Ask";
import { Deals } from "./screens/Deals";
import { Events } from "./screens/Events";
import { Find } from "./screens/Find";
import { More } from "./screens/More";
import { Now } from "./screens/Now";
import { TabIcon } from "./ui";

// The Ask screen's answer code looks here for the index; the site serves the filtered copy.
(globalThis as { FX_AGENTIC_WPCG?: object }).FX_AGENTIC_WPCG = { contentUrl: at("api/index") };

// Tab paths in the pack are relative to the app's folder ("/events" is /app/events on the WordPress site).
const urlFor = (path: string) => at(path);
const tabFor = (path: string) => pack.tabs.find((t) => urlFor(t.path) === path || urlFor(t.path) === path + "/")?.id ?? "now";

export default function App() {
  const [tab, setTab] = useState(() => tabFor(location.pathname));

  useEffect(() => {
    const onPop = () => setTab(tabFor(location.pathname));
    addEventListener("popstate", onPop);
    if ("serviceWorker" in navigator) navigator.serviceWorker.register(at("sw.js"), { scope: BASE }).catch(() => undefined);
    return () => removeEventListener("popstate", onPop);
  }, []);

  function go(id: string) {
    const t = pack.tabs.find((x) => x.id === id);
    if (!t) return;
    if (location.pathname !== urlFor(t.path)) history.pushState(null, "", urlFor(t.path));
    setTab(id);
    scrollTo(0, 0);
  }

  const label = pack.tabs.find((t) => t.id === tab)?.label ?? "";
  return (
    <div className="app">
      <header>
        <img src={at("icon-192.png")} alt="" width={32} height={32} />
        <span>{tab === "now" ? pack.shortName : label}</span>
      </header>
      <main>
        {tab === "now" ? <Now go={go} /> : null}
        {tab === "events" ? <Events /> : null}
        {tab === "directory" ? <Find /> : null}
        {tab === "deals" ? <Deals /> : null}
        {/* Ask stays mounted, so the agent and its conversation survive a tab change. */}
        <div hidden={tab !== "ask"}>
          <Ask />
        </div>
        {tab === "more" ? <More /> : null}
      </main>
      <nav aria-label="Main">
        {pack.tabs.map((t) => (
          <button key={t.id} className={t.id === tab ? "on" : ""} aria-current={t.id === tab ? "page" : undefined} onClick={() => go(t.id)}>
            <TabIcon id={t.id} />
            <span>{t.label}</span>
          </button>
        ))}
      </nav>
    </div>
  );
}
