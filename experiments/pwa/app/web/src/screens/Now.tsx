import type { NowScreen, NowStat, NowTile } from "../types";
import { useScreen } from "../useScreen";
import { day, dateParts } from "../format";
import { Loading, Section, TabIcon } from "../ui";

// The Now screen mirrors the website's home page: its totals, events, classes, member deals, featured businesses,
// latest news and newsletter, as picture cards with a title and one line each. Every card opens its page on the site.

const STAT_TAB: Record<string, string> = { events: "events", classes: "events", deals: "deals", businesses: "directory" };
const STAT_ICON: Record<string, string> = { events: "events", classes: "events", deals: "deals", businesses: "directory" };

/** A picture, or a soft panel with the first letter when there is none. */
function Picture({ image, name }: { image: string; name: string }) {
  if (image) return <img className="tile-img" src={image} alt="" loading="lazy" />;
  const hue = [...name].reduce((h, c) => (h * 31 + c.charCodeAt(0)) % 4, 0);
  return (
    <span className={`tile-img initial t${hue}`} aria-hidden="true">
      {name.replace(/[^A-Za-z0-9]/g, "").charAt(0).toUpperCase() || "•"}
    </span>
  );
}

function StatTile({ stat, go }: { stat: NowStat; go: (tab: string) => void }) {
  return (
    <button className={`stat stat-${stat.id}`} onClick={() => go(STAT_TAB[stat.id] ?? "now")} aria-label={`${stat.count} ${stat.label}`}>
      <span className="stat-icon"><TabIcon id={STAT_ICON[stat.id] ?? "more"} /></span>
      <span className="stat-count">{stat.count}</span>
      <span className="stat-label">{stat.label}</span>
    </button>
  );
}

/** A picture card: the picture (with a date chip or badge on it), a title and one line. */
function Tile({ tile, kind, line }: { tile: NowTile; kind: string; line: string }) {
  const d = kind === "event" && tile.date ? dateParts(tile.date) : null;
  return (
    <a className={`tile ${kind}-tile`} href={tile.url} target="_blank" rel="noopener">
      <span className="tile-media">
        <Picture image={tile.image} name={kind === "deal" ? tile.meta || tile.title : tile.title} />
        {d ? (
          <span className="date-chip" aria-hidden="true">
            <span className="dday">{d.day}</span>
            <span className="dmonth">{d.month}</span>
          </span>
        ) : null}
        {kind === "deal" ? <span className="tile-badge">{tile.badge || "Member deal"}</span> : null}
        {kind === "event" && tile.badge ? <span className="tile-badge past">{tile.badge}</span> : null}
      </span>
      <strong className="tile-title">{kind === "deal" ? tile.meta || tile.title : tile.title}</strong>
      {line ? <span className="tile-meta">{line}</span> : null}
    </a>
  );
}

const until = (date?: string) => (date ? `Until ${day(date).replace(/^\S+ /, "")}` : "");

export function Now({ go }: { go: (tab: string) => void }) {
  const { data, error } = useScreen<NowScreen>("now");
  // A copy kept from an older version of the app has another shape; wait for the fresh one instead of failing.
  if (!data || !Array.isArray(data.stats)) return <Loading error={error} />;
  return (
    <div className="now">
      {data.stats.length ? (
        <div className="stats" aria-label="At a glance">
          {data.stats.map((s) => <StatTile key={s.id} stat={s} go={go} />)}
        </div>
      ) : null}

      <Section title={data.events.some((e) => !e.badge) ? "What's on" : "Recent events"} more={{ label: "All events", onClick: () => go("events") }}>
        {data.events.length ? (
          <div className="rail">{data.events.map((e) => <Tile key={e.id} tile={e} kind="event" line={e.meta || day(e.date ?? "")} />)}</div>
        ) : (
          <div className="quiet-card">
            <span>No events yet.</span>
            <button className="secondary" onClick={() => go("events")}>Events</button>
          </div>
        )}
      </Section>

      {data.classes.length ? (
        <Section title="Classes & activities">
          <div className="rail">{data.classes.map((e) => <Tile key={e.id} tile={e} kind="event" line={e.meta || day(e.date ?? "")} />)}</div>
        </Section>
      ) : null}

      {data.deals.length ? (
        <Section title="Member deals" more={{ label: "All deals", onClick: () => go("deals") }}>
          <div className="grid2">{data.deals.map((d) => <Tile key={d.id} tile={d} kind="deal" line={until(d.date) || d.title} />)}</div>
        </Section>
      ) : null}

      {data.featured.length ? (
        <Section title="Featured businesses" more={{ label: "Find local", onClick: () => go("directory") }}>
          <div className="grid2">{data.featured.map((f) => <Tile key={f.id} tile={f} kind="place" line={f.meta} />)}</div>
        </Section>
      ) : null}

      {data.news.length ? (
        <Section title="Latest news" more={{ label: "More", onClick: () => go("more") }}>
          <div className="rail">{data.news.map((n) => <Tile key={n.id} tile={n} kind="news" line={n.date ? day(n.date) : ""} />)}</div>
        </Section>
      ) : null}

      {data.newsletter ? (
        <Section title="Newsletter">
          <div className="newsletter-card">
            {data.newsletter.image ? <img className="cover" src={data.newsletter.image} alt="" loading="lazy" /> : null}
            <div className="nl-text">
              <strong>{data.newsletter.title}</strong>
              <div className="nl-actions">
                {data.newsletter.url ? <a className="primary" href={data.newsletter.url} target="_blank" rel="noopener">Read it</a> : null}
                {data.newsletter.archive ? <a className="secondary" href={data.newsletter.archive} target="_blank" rel="noopener">All issues</a> : null}
              </div>
            </div>
          </div>
        </Section>
      ) : null}

      {data.join ? (
        <a className="join-banner" href={data.join.url} target="_blank" rel="noopener">
          <span className="join-text">
            <strong>Become a member</strong>
            <span>Join WPCG on the website</span>
          </span>
          <span className="join-go" aria-hidden="true">›</span>
        </a>
      ) : null}
    </div>
  );
}
