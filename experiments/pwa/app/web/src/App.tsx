import { useCallback, useEffect, useState } from "react";
import pack from "../../pack/wpcg.json";
import { at, BASE } from "./base";
import { OpenContext, type ItemHint } from "./nav";
import { currentRead, loadAlerts, unreadCount } from "./alerts";
import { badgeText, showBadge } from "./badge";
import { takeInstallAsk } from "./install";
import { InstallCard } from "./InstallCard";
import { Alerts } from "./screens/Alerts";
import { Approvals } from "./screens/Approvals";
import { Submit } from "./screens/Submit";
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
// The bell opens /app/alerts: the alerts list and this phone's switches (Gaurav, 18 Dec: notifications).
const ALERTS = at("alerts");
const alertsNow = () => location.pathname.replace(/\/$/, "") === ALERTS;
// The approval journey's two screens (P-WPCG-8): /app/approvals for committee votes, /app/submit for members.
const EXTRA = { approvals: at("approvals"), submit: at("submit") } as const;
type Extra = keyof typeof EXTRA;
const EXTRA_TITLE: Record<Extra, string> = { approvals: "Committee votes", submit: "Submit" };
const extraNow = (): Extra | null => (Object.keys(EXTRA) as Extra[]).find((k) => location.pathname.replace(/\/$/, "") === EXTRA[k]) ?? null;
interface Entry { tab?: string; hint?: ItemHint; inApp?: boolean; scroll?: number }
const entry = (): Entry => (history.state && typeof history.state === "object" ? (history.state as Entry) : {});
function viewNow(): { url: string; hint?: ItemHint } | null {
  if (location.pathname.replace(/\/$/, "") !== VIEW) return null;
  const u = new URLSearchParams(location.search).get("u");
  return u && /^https?:\/\//i.test(u) ? { url: u, hint: entry().hint } : null;
}

export default function App() {
  const [tab, setTab] = useState(() => (viewNow() ? entry().tab ?? "now" : extraNow() ? "more" : tabFor(location.pathname)));
  const [view, setView] = useState(viewNow);
  const [alerts, setAlerts] = useState(alertsNow);
  const [extra, setExtra] = useState(extraNow);
  const [unread, setUnread] = useState(0);
  // Arrived from the website's "Get the WPCG app" bar: the install card leads Now until it is closed.
  const [installAsk, setInstallAsk] = useState(takeInstallAsk);
  // The bell's number and the app icon's are the same: alerts on this phone not yet opened in the bell.
  const counted = useCallback((n: number) => {
    setUnread(n);
    showBadge(n);
  }, []);
  const checkUnread = useCallback(() => {
    loadAlerts().then((list) => counted(unreadCount(list, currentRead(list))), () => undefined);
  }, [counted]);
  useEffect(() => {
    checkUnread();
    // A new alert while the app is open, or coming back to it later.
    const onMsg = (e: MessageEvent) => (e.data && e.data.type === "wpcg-alert" ? checkUnread() : undefined);
    const onShow = () => (document.visibilityState === "visible" ? checkUnread() : undefined);
    navigator.serviceWorker?.addEventListener("message", onMsg);
    document.addEventListener("visibilitychange", onShow);
    return () => {
      navigator.serviceWorker?.removeEventListener("message", onMsg);
      document.removeEventListener("visibilitychange", onShow);
    };
  }, [checkUnread]);

  useEffect(() => {
    const onPop = () => {
      const v = viewNow();
      setView(v);
      setAlerts(alertsNow());
      setExtra(extraNow());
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
    if (view || alerts || extra || location.pathname !== urlFor(t.path)) history.pushState({ tab: id }, "", urlFor(t.path));
    setView(null);
    setAlerts(false);
    setExtra(null);
    setTab(id);
    scrollTo(0, 0);
  }

  const open = useCallback(
    (url: string, hint?: ItemHint) => {
      if (!/^https?:\/\//i.test(url)) return;
      history.replaceState({ ...entry(), tab, scroll: scrollY }, "");
      history.pushState({ tab, hint, inApp: true } satisfies Entry, "", `${VIEW}?u=${encodeURIComponent(url)}`);
      setView({ url, hint });
      setAlerts(false);
      setExtra(null);
      scrollTo(0, 0);
    },
    [tab],
  );

  // Back from an item: the browser's own Back when the app opened it; otherwise (a shared link) the tab it belongs to.
  const back = () => (entry().inApp ? history.back() : go(tab));

  function openAlerts() {
    if (alerts) return;
    history.pushState({ tab, inApp: true } satisfies Entry, "", ALERTS);
    setView(null);
    setAlerts(true);
    setExtra(null);
    scrollTo(0, 0);
  }

  function openExtra(id: Extra) {
    if (extra === id) return;
    history.pushState({ tab, inApp: true } satisfies Entry, "", EXTRA[id]);
    setView(null);
    setAlerts(false);
    setExtra(id);
    scrollTo(0, 0);
  }

  const label = pack.tabs.find((t) => t.id === tab)?.label ?? "";
  return (
    <OpenContext.Provider value={open}>
      <div className={view ? "app viewing" : "app"}>
        <header>
          <img src={at("icon-192.png")} alt="" width={32} height={32} />
          <span>{alerts ? "Alerts" : extra ? EXTRA_TITLE[extra] : tab === "now" ? pack.shortName : label}</span>
          <button className="bell" aria-label={unread ? `Alerts, ${unread} unread` : "Alerts"} aria-current={alerts ? "page" : undefined} onClick={openAlerts}>
            <TabIcon id="bell" />
            {unread ? <span className="bell-count" aria-hidden="true">{badgeText(unread)}</span> : null}
          </button>
        </header>
        <main>
          {alerts && !view ? <Alerts onCount={counted} /> : null}
          {extra === "approvals" && !view && !alerts ? <Approvals /> : null}
          {extra === "submit" && !view && !alerts ? <Submit /> : null}
          {view ? <Detail key={view.url} url={view.url} hint={view.hint} back={back} /> : null}
          {installAsk && !view && !alerts && !extra && tab === "now" ? <InstallCard lead onClose={() => setInstallAsk(false)} /> : null}
          {!view && !alerts && !extra && tab === "now" ? <Now go={go} /> : null}
          {!view && !alerts && !extra && tab === "events" ? <Events /> : null}
          {!view && !alerts && !extra && tab === "directory" ? <Find /> : null}
          {!view && !alerts && !extra && tab === "deals" ? <Deals /> : null}
          {/* Ask stays mounted, so the agent and its conversation survive a tab change or an opened item. */}
          <div hidden={!!view || alerts || !!extra || tab !== "ask"}>
            <Ask />
          </div>
          {!view && !alerts && !extra && tab === "more" ? <More go={go} openExtra={openExtra} /> : null}
        </main>
        <nav aria-label="Main">
          {pack.tabs.map((t) => (
            <button key={t.id} className={t.id === tab && !alerts && !extra ? "on" : ""} aria-current={t.id === tab && !view && !alerts && !extra ? "page" : undefined} onClick={() => go(t.id)}>
              <TabIcon id={t.id} />
              <span>{t.label}</span>
            </button>
          ))}
        </nav>
      </div>
    </OpenContext.Provider>
  );
}
