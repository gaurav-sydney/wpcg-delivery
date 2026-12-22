import type { ReactNode } from "react";
import { dateParts } from "./format";
import { itemLink, useOpen } from "./nav";

export const Card = ({ children, href }: { children: ReactNode; href?: string }) =>
  href ? (
    <a className="card" href={href} target="_blank" rel="noopener">
      {children}
    </a>
  ) : (
    <div className="card">{children}</div>
  );

// "See all" with an href is a real link (long-press, open in a new tab); a plain tap stays in the app.
export const Section = ({ title, children, more }: { title: string; children: ReactNode; more?: { label: string; onClick: () => void; href?: string } }) => (
  <section>
    <div className="section-head">
      <h2>{title}</h2>
      {more?.href ? (
        <a
          className="link"
          href={more.href}
          onClick={(e) => {
            if (e.metaKey || e.ctrlKey || e.shiftKey || e.altKey || e.button !== 0) return;
            e.preventDefault();
            more.onClick();
          }}
        >
          {more.label}
        </a>
      ) : more ? (
        <button className="link" onClick={more.onClick}>
          {more.label}
        </button>
      ) : null}
    </div>
    {children}
  </section>
);

/** An empty state says what's missing, why, and what the visitor can do next. */
export const Empty = ({ title, children, action }: { title?: string; children: ReactNode; action?: ReactNode }) => (
  <div className="empty">
    {title ? <strong>{title}</strong> : null}
    <span>{children}</span>
    {action ? <div className="empty-action">{action}</div> : null}
  </div>
);

/** Skeleton cards while the index loads, so the layout doesn't jump. */
export const Loading = ({ error }: { error: string | null }) =>
  error ? (
    <Empty title="Can't load right now">{error}</Empty>
  ) : (
    <div aria-busy="true" aria-label="Loading">
      {[0, 1, 2].map((i) => (
        <div key={i} className="card skeleton">
          <span className="bone short" />
          <span className="bone" />
          <span className="bone mid" />
        </div>
      ))}
    </div>
  );

export const WebsiteLink = ({ page, label }: { page: { url: string; title?: string } | null; label?: string }) =>
  page ? (
    <a className="website" href={page.url} target="_blank" rel="noopener">
      {label ?? `Open ${page.title ?? "the page"} on the website`}
      <span aria-hidden="true"> ›</span>
    </a>
  ) : null;

/** A calendar-style date block: the day number is the value, the month and weekday are labels. */
export const DateBlock = ({ value }: { value: string }) => {
  const d = dateParts(value);
  return d ? (
    <span className="date-block" aria-hidden="true">
      <span className="dmonth">{d.month}</span>
      <span className="dday">{d.day}</span>
      <span className="dweek">{d.weekday}</span>
    </span>
  ) : null;
};

/** A picture if the listing has one, else its initial on a colour picked from its name. */
export const Thumb = ({ name, image }: { name: string; image?: string }) => {
  if (image) return <img className="thumb" src={image} alt="" loading="lazy" />;
  const hue = [...name].reduce((h, c) => (h * 31 + c.charCodeAt(0)) % 4, 0);
  return (
    <span className={`thumb initial t${hue}`} aria-hidden="true">
      {name.replace(/[^A-Za-z0-9]/g, "").charAt(0).toUpperCase() || "•"}
    </span>
  );
};

const PATHS: Record<string, string> = {
  now: "M3 10.5 12 3l9 7.5V20a1 1 0 0 1-1 1h-5v-6h-6v6H4a1 1 0 0 1-1-1z",
  events: "M7 3v3M17 3v3M4 8h16M5 5h14a1 1 0 0 1 1 1v13a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V6a1 1 0 0 1 1-1z",
  directory: "M12 21s-7-6.2-7-11.5A7 7 0 0 1 19 9.5C19 14.8 12 21 12 21zM12 12a2.5 2.5 0 1 0 0-5 2.5 2.5 0 0 0 0 5z",
  deals: "M20.6 13.4 13.4 20.6a2 2 0 0 1-2.8 0L3 13V3h10l7.6 7.6a2 2 0 0 1 0 2.8zM7.5 7.5h.01",
  ask: "M21 12a8 8 0 0 1-11.6 7.1L4 20.5l1.4-5A8 8 0 1 1 21 12zM8.5 12h.01M12 12h.01M15.5 12h.01",
  more: "M4 6h16M4 12h16M4 18h16",
  bell: "M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9M10.3 21a1.94 1.94 0 0 0 3.4 0",
  join: "M15 19v-1a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v1M8.5 11a3.5 3.5 0 1 0 0-7 3.5 3.5 0 0 0 0 7zM19 8v6M22 11h-6",
  business: "M3 9l1.5-5h15L21 9M3 9v11h18V9M3 9h18M9 20v-6h6v6",
  newsletter: "M4 5h16a1 1 0 0 1 1 1v12a1 1 0 0 1-1 1H4a1 1 0 0 1-1-1V6a1 1 0 0 1 1-1zM3 7l9 6 9-6",
  contact: "M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z",
  about: "M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18zM12 16v-4M12 8h.01",
  install: "M12 3v12M7 10l5 5 5-5M5 21h14",
  clock: "M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18zM12 7v5l3 2",
  pin: "M12 21s-7-6.2-7-11.5A7 7 0 0 1 19 9.5C19 14.8 12 21 12 21zM12 12a2.5 2.5 0 1 0 0-5 2.5 2.5 0 0 0 0 5z",
  ticket: "M3 9V6a1 1 0 0 1 1-1h16a1 1 0 0 1 1 1v3a3 3 0 0 0 0 6v3a1 1 0 0 1-1 1H4a1 1 0 0 1-1-1v-3a3 3 0 0 0 0-6zM14 5v14",
  tag: "M20.6 13.4 13.4 20.6a2 2 0 0 1-2.8 0L3 13V3h10l7.6 7.6a2 2 0 0 1 0 2.8zM7.5 7.5h.01",
  globe: "M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18zM3 12h18M12 3a14 14 0 0 1 0 18M12 3a14 14 0 0 0 0 18",
  back: "M15 18l-6-6 6-6",
  calendar: "M7 3v3M17 3v3M4 8h16M5 5h14a1 1 0 0 1 1 1v13a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V6a1 1 0 0 1 1-1zM12 11v6M9 14h6",
  share: "M12 3v12M8 7l4-4 4 4M5 13v6a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2v-6",
  school: "M2 9l10-5 10 5-10 5zM6 11v5c3 2.5 9 2.5 12 0v-5M22 9v5",
  food: "M5 3v8a3 3 0 0 0 6 0V3M8 3v18M16 21V3c2.5 1 4 4 4 8h-4",
  health: "M12 20s-8-4.6-8-10.2A4.8 4.8 0 0 1 12 7a4.8 4.8 0 0 1 8 2.8C20 15.4 12 20 12 20z",
  transport: "M6 17V6a3 3 0 0 1 3-3h6a3 3 0 0 1 3 3v11M6 11h12M6 17h12M8 17v3M16 17v3M8.5 14h.01M15.5 14h.01",
  shopping: "M5 8h14l-1 12H6zM9 8V6a3 3 0 0 1 6 0v2",
  park: "M12 21v-6M12 3l-6 8h4l-3 4h10l-3-4h4z",
  class: "M4 5h7a2 2 0 0 1 2 2v13a2 2 0 0 0-2-2H4zM20 5h-7v15M20 5v13h-7",
  search: "M11 18a7 7 0 1 0 0-14 7 7 0 0 0 0 14zM21 21l-5-5",
  guide: "M3 6l6-3 6 3 6-3v15l-6 3-6-3-6 3zM9 3v15M15 6v15",
};

/** An icon for a Local Guide tile or a quick action, from its words or the site's own icon name. */
export function iconFor(words: string): string {
  const w = words.toLowerCase();
  if (/school|family|educat/.test(w)) return "school";
  if (/food|drink|cocktail|utensil|coffee/.test(w)) return "food";
  if (/health|well|heart/.test(w)) return "health";
  if (/getting|transport|bus|ferry|train/.test(w)) return "transport";
  if (/shop|service|bag/.test(w)) return "shopping";
  if (/park|tree|things to do/.test(w)) return "park";
  if (/class/.test(w)) return "class";
  if (/what.s on|event|calendar/.test(w)) return "events";
  if (/deal|offer/.test(w)) return "deals";
  if (/business|list/.test(w)) return "business";
  if (/guide|ask/.test(w)) return "guide";
  return "more";
}

export const TabIcon = ({ id }: { id: string }) => (
  <svg className="tab-icon" viewBox="0 0 24 24" width="24" height="24" aria-hidden="true" fill="none" stroke="currentColor" strokeWidth="1.8" strokeLinecap="round" strokeLinejoin="round">
    <path d={PATHS[id] ?? PATHS.more} />
  </svg>
);

/** A picture, or a soft panel with the first letter when there is none. */
export function Picture({ image, name }: { image?: string; name: string }) {
  if (image) return <img className="tile-img" src={image} alt="" loading="lazy" decoding="async" />;
  const hue = [...name].reduce((h, c) => (h * 31 + c.charCodeAt(0)) % 4, 0);
  return (
    <span className={`tile-img initial t${hue}`} aria-hidden="true">
      {name.replace(/[^A-Za-z0-9]/g, "").charAt(0).toUpperCase() || "•"}
    </span>
  );
}

/** A compact row for a vertical list: a small picture on the left, the title (two lines at most) and one line.
 * Used where a list is read top to bottom, such as the latest news on Now. A tap opens the item in the app. */
export function ListRow({ url, image, title, line }: { url: string; image?: string; title: string; line?: string }) {
  const open = useOpen();
  return (
    <a className="list-row" {...itemLink(open, url)}>
      <span className="list-thumb"><Picture image={image} name={title} /></span>
      <span className="list-text">
        <strong>{title}</strong>
        {line ? <span>{line}</span> : null}
      </span>
    </a>
  );
}

/** A picture card used on every list (Now, Events, Find local, Deals): picture with an optional date chip and badge,
 * a title and one line. A tap opens the item in the app. */
export function PictureCard({ url, image, title, line, date, badge, badgeTone, extra, className }: {
  url: string;
  image?: string;
  title: string;
  line?: string;
  /** Shows a date chip on the picture. */
  date?: string;
  badge?: string;
  badgeTone?: "past";
  extra?: string;
  className?: string;
}) {
  const open = useOpen();
  const d = date ? dateParts(date) : null;
  return (
    <a className={`tile ${className ?? ""}`} {...itemLink(open, url)}>
      <span className="tile-media">
        <Picture image={image} name={title} />
        {d ? (
          <span className="date-chip" aria-hidden="true">
            <span className="dday">{d.day}</span>
            <span className="dmonth">{d.month}</span>
          </span>
        ) : null}
        {badge ? <span className={`tile-badge ${badgeTone ?? ""}`}>{badge}</span> : null}
      </span>
      <strong className="tile-title">{title}</strong>
      {line ? <span className="tile-meta">{line}</span> : null}
      {extra ? <span className="tile-extra">{extra}</span> : null}
    </a>
  );
}
