import { useState } from "react";
import type { EventCard, EventsScreen } from "../types";
import { icsFor, timeOf, when } from "../format";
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

function addToCalendar(e: EventCard) {
  const blob = new Blob([icsFor(e)], { type: "text/calendar" });
  const a = document.createElement("a");
  a.href = URL.createObjectURL(blob);
  a.download = `${e.name.replace(/[^\w]+/g, "-").toLowerCase() || "event"}.ics`;
  a.click();
  setTimeout(() => URL.revokeObjectURL(a.href), 1000);
}

export function EventDetail({ event, close }: { event: EventCard; close: () => void }) {
  return (
    <div className="sheet" role="dialog" aria-label={event.name}>
      <button className="link back" onClick={close}>
        ‹ Back
      </button>
      {event.image ? <img className="hero" src={event.image} alt="" /> : null}
      <h2>{event.name}</h2>
      <p className="when">{when(event.start, event.end)}</p>
      {event.venue ? (
        <p>
          {event.venue}
          {event.address ? <span className="muted"> · {event.address}</span> : null}
        </p>
      ) : null}
      <p>{event.free ? "Free" : event.cost ? `Cost: $${event.cost.replace(/^\$/, "")}` : null}</p>
      {event.summary ? <p>{event.summary}</p> : null}
      <div className="actions">
        <button className="primary" onClick={() => addToCalendar(event)}>
          Add to calendar
        </button>
        <WebsiteLink page={{ url: event.url, title: "this event" }} label="Open on the website" />
      </div>
    </div>
  );
}

export function Events() {
  const { data, error } = useScreen<EventsScreen>("events");
  const [category, setCategory] = useState<string | null>(null);
  const [open, setOpen] = useState<EventCard | null>(null);
  if (!data) return <Loading error={error} />;
  if (open) return <EventDetail event={open} close={() => setOpen(null)} />;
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
