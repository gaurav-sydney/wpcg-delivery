import { useState } from "react";
import type { EventCard, EventsScreen } from "../types";
import { timeOf, when } from "../format";
import { useScreen } from "../useScreen";
import { Empty, Loading, PictureCard, Section, WebsiteLink } from "../ui";

/** An event as a picture card: its picture with the date on it, the name, the time and place, and the price. */
export function EventRow({ event, past }: { event: EventCard; past?: boolean }) {
  const meta = [timeOf(event.start, event.end), event.venue].filter(Boolean).join(" · ");
  const price = event.free ? "Free" : event.cost ? `$${event.cost.replace(/^\$/, "")}` : "";
  return (
    <PictureCard
      className="wide"
      url={event.url}
      image={event.image}
      title={event.name}
      line={meta || when(event.start, event.end)}
      date={event.start}
      badge={past ? "Past" : price || undefined}
      badgeTone={past ? "past" : undefined}
    />
  );
}

export function Events() {
  const { data, error } = useScreen<EventsScreen>("events");
  const [category, setCategory] = useState<string | null>(null);
  if (!data) return <Loading error={error} />;
  const shown = category ? data.upcoming.filter((e) => e.categories.includes(category)) : data.upcoming;
  return (
    <>
      {data.categories.length > 1 ? (
        <div className="chips">
          <button className={category ? "chip" : "chip on"} onClick={() => setCategory(null)}>
            All
          </button>
          {data.categories.map((c) => (
            <button key={c} className={category === c ? "chip on" : "chip"} onClick={() => setCategory(c)}>
              {c}
            </button>
          ))}
        </div>
      ) : null}
      <Section title="Coming up">
        {shown.length ? <div className="tiles">{shown.map((e) => <EventRow key={e.id} event={e} />)}</div> : (
          <Empty
            title="No upcoming events yet"
            action={data.page ? <a className="secondary" href={data.page.url} target="_blank" rel="noopener">Check the events page</a> : null}
          >
            New events show here as soon as WPCG adds them to its website. Past events are below.
          </Empty>
        )}
      </Section>
      {data.past.length ? (
        <Section title="Past events">
          <div className="tiles">{data.past.map((e) => <EventRow key={e.id} event={e} past />)}</div>
        </Section>
      ) : null}
      <WebsiteLink page={data.page} label="See events on the website" />
    </>
  );
}
