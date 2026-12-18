import { useEffect, useMemo, useState, type ReactNode } from "react";
import { downloadCalendar, isSaved, shareItem, SOURCE_NAMES, toggleSaved, type AgentItem } from "../agent/items";
import { itemKey } from "../../../worker/src/screens/items";
import type { ItemHint } from "../nav";
import { setTrialFocus } from "../agent/AgentTrial";
import type { ItemView, ItemsScreen } from "../types";
import { day, when } from "../format";
import { useScreen } from "../useScreen";
import { Loading, TabIcon } from "../ui";

// One item inside the app: picture, title, the key facts, the post's words, and what the visitor can do with it.
// Everything comes from what the site already gives the app (see worker/src/screens/items.ts); a fact the site does
// not give is left out. "View on website" stays as a small link for anything the app does not show.

const KIND_LABEL: Record<string, string> = {
  event: "Event",
  place: "Local business",
  listing: "Local business",
  deal: "Member deal",
  news: "News",
  program: "Program",
  page: "Page",
};

interface Shown {
  source: "WPCG" | "WPSC";
  kind: string;
  title: string;
  url: string;
  image: string;
  body: string;
  facts: { icon: string; label: string; value: string; line?: string }[];
  start?: string;
  end?: string;
  where?: string;
  website?: string;
  claim?: string;
}

/** "2026-11-27 15:00:00" -> "2026-11-27T15:00" (or the date alone at midnight), the shape the calendar file takes. */
function isoStart(v?: string): string | undefined {
  const m = String(v ?? "").match(/^(\d{4}-\d{2}-\d{2})(?:[T ](\d{2}:\d{2}))?/);
  if (!m) return undefined;
  return m[2] && m[2] !== "00:00" ? `${m[1]}T${m[2]}` : m[1];
}

const money = (cost: string) => (/^\$?0+(\.0+)?$/.test(cost) || /^free$/i.test(cost) ? "Free" : /^\d/.test(cost) ? `$${cost}` : cost);

function fromItem(i: ItemView): Shown {
  const facts: Shown["facts"] = [];
  if (i.kind === "event") {
    if (i.start) facts.push({ icon: "clock", label: "When", value: when(i.start, i.end ?? "") });
    if (i.venue || i.address) facts.push({ icon: "pin", label: "Where", value: i.venue || i.address || "", line: i.venue && i.address && i.address !== i.venue ? i.address : undefined });
    if (i.cost) facts.push({ icon: "ticket", label: "Cost", value: money(i.cost) });
  } else if (i.kind === "place") {
    if (i.category) facts.push({ icon: "tag", label: "Category", value: i.category });
    if (i.address || i.area) facts.push({ icon: "pin", label: "Where", value: i.address || i.area || "" });
  } else if (i.kind === "deal") {
    if (i.business) facts.push({ icon: "business", label: "Business", value: i.business, line: i.category });
    if (i.discount) facts.push({ icon: "deals", label: "Offer", value: i.discount });
    if (i.ends) facts.push({ icon: "clock", label: "Ends", value: day(i.ends) });
  } else if (i.kind === "news" && i.date) {
    facts.push({ icon: "events", label: "Posted", value: day(i.date) });
  }
  const where = [i.venue, i.address].filter(Boolean).join(", ");
  return { source: "WPCG", kind: i.kind, title: i.title, url: i.url, image: i.image, body: i.body, facts, start: i.kind === "event" ? isoStart(i.start) : undefined, end: isoStart(i.end), where, website: i.website, claim: i.claim };
}

function fromHint(h: ItemHint): Shown {
  const facts: Shown["facts"] = [];
  if (h.when) facts.push({ icon: "clock", label: "When", value: h.when });
  if (h.where) facts.push({ icon: "pin", label: "Where", value: h.where });
  return { source: h.source ?? "WPCG", kind: h.kind ?? "page", title: h.title, url: h.url, image: "", body: h.detail ?? "", facts, start: h.start, end: h.end, where: h.where };
}

/** The post's words as text: paragraphs, "## " headings and "- " lists. Never drawn as HTML. */
export function Body({ text }: { text: string }) {
  const blocks: ReactNode[] = [];
  let list: string[] = [];
  const flush = () => {
    if (list.length) blocks.push(<ul key={blocks.length}>{list.map((l, i) => <li key={i}>{l}</li>)}</ul>);
    list = [];
  };
  for (const raw of text.split(/\n+/)) {
    const line = raw.trim();
    if (!line) continue;
    if (/^[-*•]\s+/.test(line)) {
      list.push(line.replace(/^[-*•]\s+/, ""));
      continue;
    }
    flush();
    if (/^#{1,6}\s+/.test(line)) blocks.push(<h3 key={blocks.length}>{line.replace(/^#+\s+/, "")}</h3>);
    else blocks.push(<p key={blocks.length}>{line}</p>);
  }
  flush();
  return blocks.length ? <div className="detail-text">{blocks}</div> : null;
}

function Hero({ image, title }: { image: string; title: string }) {
  if (image) return <img className="detail-hero" src={image} alt="" />;
  const hue = [...title].reduce((h, c) => (h * 31 + c.charCodeAt(0)) % 4, 0);
  return (
    <div className={`detail-hero initial t${hue}`} aria-hidden="true">
      {title.replace(/[^A-Za-z0-9]/g, "").charAt(0).toUpperCase() || "•"}
    </div>
  );
}

export function Detail({ url, hint, back }: { url: string; hint?: ItemHint; back: () => void }) {
  const { data, error } = useScreen<ItemsScreen>("items");
  const item = useMemo(() => {
    const key = itemKey(url);
    return (Array.isArray(data?.items) ? data.items : []).find((i) => itemKey(i.url) === key) ?? null;
  }, [data, url]);
  const shown = item ? fromItem(item) : hint && data ? fromHint(hint) : null;
  const agentItem: AgentItem | null = shown
    ? { source: shown.source, kind: shown.kind === "place" ? "listing" : shown.kind, title: shown.title, url: shown.url, start: shown.start, end: shown.end, where: shown.where || undefined }
    : null;
  // Staging experiment (P-WPCG-7): the agent trial can see the item you last opened ("is this free?").
  useEffect(() => {
    if (shown) setTrialFocus({ title: shown.title, url: shown.url, kind: shown.kind === "place" ? "business" : shown.kind, when: shown.start });
  }, [shown?.url, shown?.title]); // eslint-disable-line react-hooks/exhaustive-deps
  const [saved, setSaved] = useState(() => isSaved(url));
  const [note, setNote] = useState("");
  useEffect(() => {
    const sync = () => setSaved(isSaved(url));
    sync();
    document.addEventListener("wpcg-app:changed", sync);
    return () => document.removeEventListener("wpcg-app:changed", sync);
  }, [url]);

  const backButton = (
    <button className="detail-back" onClick={back} aria-label="Back">
      <TabIcon id="back" />
    </button>
  );

  if (!data) return <Loading error={error} />;
  if (!shown || !agentItem) {
    return (
      <div className="detail">
        {backButton}
        <div className="empty">
          <strong>Not in the app yet</strong>
          <span>The app doesn't have this page's details. You can read it on the website.</span>
          <div className="empty-action">
            <a className="primary" href={url} target="_blank" rel="noopener">View on website</a>
          </div>
        </div>
      </div>
    );
  }

  return (
    <article className={`detail detail-${shown.kind}`}>
      <div className="detail-media">
        <Hero image={shown.image} title={shown.title} />
        {backButton}
      </div>
      <div className="detail-card">
        <span className={`detail-kind src-${shown.source.toLowerCase()}`}>
          {KIND_LABEL[shown.kind] ?? shown.kind}
          {shown.source === "WPSC" ? ` · ${SOURCE_NAMES.WPSC}` : ""}
        </span>
        <h1 className="detail-title">{shown.title}</h1>
        {shown.facts.length ? (
          <ul className="facts">
            {shown.facts.map((f) => (
              <li key={f.label}>
                <span className="fact-icon"><TabIcon id={f.icon} /></span>
                <span className="fact-text">
                  <span className="fact-label">{f.label}</span>
                  <span className="fact-value">{f.value}</span>
                  {f.line ? <span className="fact-line">{f.line}</span> : null}
                </span>
              </li>
            ))}
          </ul>
        ) : null}

        <div className="detail-actions">
          {shown.start ? (
            <button className="primary" onClick={() => downloadCalendar(agentItem)}>
              <TabIcon id="calendar" /> Add to calendar
            </button>
          ) : shown.website && /^https?:\/\//i.test(shown.website) ? (
            <a className="primary" href={shown.website} target="_blank" rel="noopener">
              <TabIcon id="globe" /> {shown.kind === "deal" ? "Business website" : "Their website"}
            </a>
          ) : null}
          <button className="secondary" onClick={() => toggleSaved(agentItem)} aria-pressed={saved}>
            {saved ? "Saved ✓" : "Save"}
          </button>
          <button
            className="secondary"
            onClick={async () => {
              const r = await shareItem(agentItem);
              setNote(r === "copied" ? "Link copied" : r === "failed" ? "Couldn't share" : "");
            }}
          >
            Share
          </button>
        </div>
        {note ? <p className="small muted">{note}</p> : null}

        {shown.kind === "deal" ? (
          <div className="claim">
            <strong>How to claim</strong>
            {shown.claim ? <Body text={shown.claim} /> : null}
            <span className="small">Members get the offer code on the WPCG website.</span>
          </div>
        ) : null}

        <Body text={shown.body} />

        <a className="detail-site" href={shown.url} target="_blank" rel="noopener">
          View on website <span aria-hidden="true">›</span>
        </a>
      </div>
    </article>
  );
}
