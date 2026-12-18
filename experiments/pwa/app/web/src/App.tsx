import { useCallback, useEffect, useState } from "react";
import pack from "../../pack/wpcg.json";
import { at, BASE } from "./base";
import { OpenContext, type ItemHint } from "./nav";
import { Ask } from "./screens/Ask";
import { Deals } from "./screens/Deals";
import { Detail } from "./screens/Detail";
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

// An item opens at /app/view?u=<page address>. The tab it was opened from and the card's own facts ride in the
// history entry, so Back returns to that tab and a reload keeps the screen.
const VIEW = at("view");
interface Entry { tab?: string; hint?: ItemHint; inApp?: boolean; scroll?: number }
const entry = (): Entry => (history.state && typeof history.state === "object" ? (history.state as Entry) : {});
function viewNow(): { url: string; hint?: ItemHint } | null {
  if (location.pathname.replace(/\/$/, "") !== VIEW) return null;
  const u = new URLSearchParams(location.search).get("u");
  return u && /^https?:\/\//i.test(u) ? { url: u, hint: entry().hint } : null;
}

export default function App() {
  const [tab, setTab] = useState(() => (viewNow() ? entry().tab ?? "now" : tabFor(location.pathname)));
  const [view, setView] = useState(viewNow);

  useEffect(() => {
    const onPop = () => {
      const v = viewNow();
      setView(v);
      setTab(v ? entry().tab ?? "now" : tabFor(location.pathname));
      const y = entry().scroll;
      // The tab redraws from the phone's kept copy, so wait a moment before putting the scroll back.
      if (!v && typeof y === "number") [40, 200].forEach((ms) => setTimeout(() => scrollTo(0, y), ms));
      else if (v) scrollTo(0, 0);
    };
    addEventListener("popstate", onPop);
    if ("serviceWorker" in navigator) navigator.serviceWorker.register(at("sw.js"), { scope: BASE }).catch(() => undefined);
    return () => removeEventListener("popstate", onPop);
  }, []);

  function go(id: string) {
    const t = pack.tabs.find((x) => x.id === id);
    if (!t) return;
    if (view || location.pathname !== urlFor(t.path)) history.pushState({ tab: id }, "", urlFor(t.path));
    setView(null);
    setTab(id);
    scrollTo(0, 0);
  }

  const open = useCallback(
    (url: string, hint?: ItemHint) => {
      if (!/^https?:\/\//i.test(url)) return;
      history.replaceState({ ...entry(), tab, scroll: scrollY }, "");
      history.pushState({ tab, hint, inApp: true } satisfies Entry, "", `${VIEW}?u=${encodeURIComponent(url)}`);
      setView({ url, hint });
      scrollTo(0, 0);
    },
    [tab],
  );

  // Back from an item: the browser's own Back when the app opened it; otherwise (a shared link) the tab it belongs to.
  const back = () => (entry().inApp ? history.back() : go(tab));

  const label = pack.tabs.find((t) => t.id === tab)?.label ?? "";
  return (
    <OpenContext.Provider value={open}>
      <div className={view ? "app viewing" : "app"}>
        <header>
          <img src={at("icon-192.png")} alt="" width={32} height={32} />
          <span>{tab === "now" ? pack.shortName : label}</span>
        </header>
        <main>
          {view ? <Detail key={view.url} url={view.url} hint={view.hint} back={back} /> : null}
          {!view && tab === "now" ? <Now go={go} /> : null}
          {!view && tab === "events" ? <Events /> : null}
          {!view && tab === "directory" ? <Find /> : null}
          {!view && tab === "deals" ? <Deals /> : null}
          {/* Ask stays mounted, so the agent and its conversation survive a tab change or an opened item. */}
          <div hidden={!!view || tab !== "ask"}>
            <Ask />
          </div>
          {!view && tab === "more" ? <More go={go} /> : null}
        </main>
        <nav aria-label="Main">
          {pack.tabs.map((t) => (
            <button key={t.id} className={t.id === tab ? "on" : ""} aria-current={t.id === tab && !view ? "page" : undefined} onClick={() => go(t.id)}>
              <TabIcon id={t.id} />
              <span>{t.label}</span>
            </button>
          ))}
        </nav>
      </div>
    </OpenContext.Provider>
  );
}
