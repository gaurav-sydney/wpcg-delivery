import { useEffect, useState } from "react";
import { itemLink, useOpen } from "../nav";
import { downloadCalendar, isSaved, shareItem, SOURCE_NAMES, toggleSaved, type AgentItem } from "./items";

/** One card: who it's from, the facts its source gave, and what the visitor can do with it. */
export function AgentCard({ item, focus }: { item: AgentItem; focus?: string }) {
  const [saved, setSaved] = useState(() => isSaved(item.url));
  const [note, setNote] = useState("");
  const open = useOpen();
  useEffect(() => {
    const sync = () => setSaved(isSaved(item.url));
    document.addEventListener("wpcg-app:changed", sync);
    return () => document.removeEventListener("wpcg-app:changed", sync);
  }, [item.url]);

  return (
    <div className={`card agent-card${focus ? " focus" : ""}`}>
      <span className={`src src-${item.source.toLowerCase()}`} title={SOURCE_NAMES[item.source]}>
        {item.source} · {item.kind}
      </span>
      <a className="agent-title" {...itemLink(open, item.url, item)}>
        <strong>{item.title}</strong>
        <span className="chev" aria-hidden="true">›</span>
      </a>
      {item.when ? <span className="when">{item.when}</span> : null}
      {item.where ? <span className="muted">{item.where}</span> : null}
      {item.detail ? <span className="small">{item.detail}</span> : null}
      <div className="card-actions">
        <button className="link" onClick={() => toggleSaved(item)} aria-pressed={saved}>
          {saved ? "Saved ✓" : "Save"}
        </button>
        {item.start ? (
          <button className={`link${focus === "calendar" ? " strong" : ""}`} onClick={() => downloadCalendar(item)}>
            Add to calendar
          </button>
        ) : null}
        <button
          className={`link${focus === "share" ? " strong" : ""}`}
          onClick={async () => {
            const r = await shareItem(item);
            setNote(r === "copied" ? "Link copied" : r === "failed" ? "Couldn't share" : "");
          }}
        >
          Share
        </button>
        <a className="link" {...itemLink(open, item.url, item)}>
          Open
        </a>
        {note ? <span className="small muted">{note}</span> : null}
      </div>
    </div>
  );
}

export function AgentCards({ title, items, focus }: { title?: string; items: AgentItem[]; focus?: string }) {
  return (
    <div className="agent-cards">
      {title ? <h2>{title}</h2> : null}
      {items.map((item) => (
        <AgentCard key={item.url + (item.start ?? "")} item={item} focus={focus} />
      ))}
    </div>
  );
}
