import type { NowScreen } from "../types";
import { useScreen } from "../useScreen";
import { Card, Empty, Loading, Section } from "../ui";
import { EventRow } from "./Events";
import { DealRow } from "./Deals";
import { NewsRow } from "./More";

export function Now({ go }: { go: (tab: string) => void }) {
  const { data, error } = useScreen<NowScreen>("now");
  if (!data) return <Loading error={error} />;
  return (
    <>
      <Section title="Coming up" more={{ label: "All events", onClick: () => go("events") }}>
        {data.events.length ? data.events.map((e) => <EventRow key={e.id} event={e} />) : (
          <Empty
            title="Nothing coming up yet"
            action={
              <>
                <button className="secondary" onClick={() => go("events")}>See past events</button>
                <button className="secondary" onClick={() => go("ask")}>Ask a question</button>
              </>
            }
          >
            New events show here as soon as WPCG adds them.
          </Empty>
        )}
      </Section>
      {data.deal ? (
        <Section title="Member deal" more={{ label: "All deals", onClick: () => go("deals") }}>
          <DealRow offer={data.deal} />
        </Section>
      ) : null}
      {data.news.length ? (
        <Section title="Latest news" more={{ label: "More news", onClick: () => go("more") }}>
          {data.news.map((n) => <NewsRow key={n.url} item={n} />)}
        </Section>
      ) : null}
      {data.join ? (
        <Section title="Join WPCG">
          <Card href={data.join.url}>
            <strong>{data.join.title}</strong>
            {data.join.line ? <span className="muted">{data.join.line}</span> : null}
          </Card>
        </Section>
      ) : null}
    </>
  );
}
