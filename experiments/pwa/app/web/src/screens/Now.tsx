import type { NowScreen, NowStat, NowTile } from "../types";
import { useScreen } from "../useScreen";
import { day } from "../format";
import { ListRow, Loading, PictureCard, Section, TabIcon } from "../ui";
import { at } from "../base";
import pack from "../../../pack/wpcg.json";

// The Now screen mirrors the website's home page: its totals, events, classes, member deals, featured businesses,
// latest news and newsletter. At most two sideways rows (events, and classes when there are any), each a short preview
// with the next card peeking in and "See all" opening the full list; everything else reads top to bottom.
// Every card opens its item in the app.

const STAT_TAB: Record<string, string> = { events: "events", classes: "events", deals: "deals", businesses: "directory" };
const STAT_ICON: Record<string, string> = { events: "events", classes: "events", deals: "deals", businesses: "directory" };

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
  const name = kind === "deal" ? tile.meta || tile.title : tile.title;
  const badge = kind === "deal" ? tile.badge || "Member deal" : kind === "event" ? tile.badge : "";
  return (
    <PictureCard
      className={`${kind}-tile`}
      url={tile.url}
      image={tile.image}
      title={name}
      line={line}
      date={kind === "event" ? tile.date : undefined}
      badge={badge || undefined}
      badgeTone={kind === "event" && badge ? "past" : undefined}
    />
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

      <Section title={data.events.some((e) => !e.badge) ? "What's on" : "Recent events"} more={{ label: "See all", onClick: () => go("events") }}>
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
        <Section title="Member deals" more={{ label: "See all", onClick: () => go("deals") }}>
          <div className="grid2">{data.deals.map((d) => <Tile key={d.id} tile={d} kind="deal" line={until(d.date) || d.title} />)}</div>
        </Section>
      ) : null}

      {data.featured.length ? (
        <Section title="Featured businesses" more={{ label: "See all", onClick: () => go("directory") }}>
          <div className="grid2">{data.featured.map((f) => <Tile key={f.id} tile={f} kind="place" line={f.meta} />)}</div>
        </Section>
      ) : null}

      {data.news.length ? (
        <Section title="Latest news" more={pack.routes.news ? { label: "See all", onClick: () => go("news"), href: at(pack.routes.news) } : undefined}>
          <div className="list-rows">{data.news.map((n) => <ListRow key={n.id} url={n.url} image={n.image} title={n.title} line={n.date ? day(n.date) : ""} />)}</div>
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
        <button className="join-banner" onClick={() => go("more")}>
          <span className="join-text">
            <strong>Become a member</strong>
            <span>See the plans and pay in a few taps</span>
          </span>
          <span className="join-go" aria-hidden="true">›</span>
        </button>
      ) : null}
    </div>
  );
}
