import { useState } from "react";
import type { EventCard, EventsScreen } from "../types";
import { timeOf, when } from "../format";
import { useOpen } from "../nav";
import { useScreen } from "../useScreen";
import { DateBlock, Empty, Loading, Section, WebsiteLink } from "../ui";

export function EventRow({ event, onOpen }: { event: EventCard; onOpen?: (e: EventCard) => void }) {
  const meta = [timeOf(event.start, event.end), event.venue].filter(Boolean).join(" · ");
  const price = event.free ? "Free" : event.cost ? `$${event.cost.replace(/^\$/, "")}` : "";
  const body = (
    <>
      <DateBlock value={event.start} />
      <span className="row-text">
        <strong>{event.name}</strong>
        {meta ? <span className="muted">{meta}</span> : null}
        {price ? <span className="tag">{price}</span> : null}
      </span>
    </>
  );
  return onOpen ? (
    <button className="card row" onClick={() => onOpen(event)} aria-label={`${event.name}, ${when(event.start, event.end)}`}>
      {body}
    </button>
  ) : (
    <a className="card row" href={event.url} target="_blank" rel="noopener" aria-label={`${event.name}, ${when(event.start, event.end)}`}>
      {body}
    </a>
  );
}

export function Events() {
  const { data, error } = useScreen<EventsScreen>("events");
  const [category, setCategory] = useState<string | null>(null);
  const open = useOpen();
  if (!data) return <Loading error={error} />;
  const setOpen = (e: EventCard) => open(e.url);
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
        {shown.length ? shown.map((e) => <EventRow key={e.id} event={e} onOpen={setOpen} />) : (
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
          {data.past.map((e) => <EventRow key={e.id} event={e} onOpen={setOpen} />)}
        </Section>
      ) : null}
      <WebsiteLink page={data.page} label="See events on the website" />
    </>
  );
}
