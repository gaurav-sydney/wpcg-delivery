import type { ReactNode } from "react";
import { dateParts } from "./format";

export const Card = ({ children, href }: { children: ReactNode; href?: string }) =>
  href ? (
    <a className="card" href={href} target="_blank" rel="noopener">
      {children}
    </a>
  ) : (
    <div className="card">{children}</div>
  );

export const Section = ({ title, children, more }: { title: string; children: ReactNode; more?: { label: string; onClick: () => void } }) => (
  <section>
    <div className="section-head">
      <h2>{title}</h2>
      {more ? (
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
};

export const TabIcon = ({ id }: { id: string }) => (
  <svg className="tab-icon" viewBox="0 0 24 24" width="24" height="24" aria-hidden="true" fill="none" stroke="currentColor" strokeWidth="1.8" strokeLinecap="round" strokeLinejoin="round">
    <path d={PATHS[id] ?? PATHS.more} />
  </svg>
);
