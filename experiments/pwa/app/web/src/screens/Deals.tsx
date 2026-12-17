import type { DealsScreen, OfferCard } from "../types";
import { day } from "../format";
import { useScreen } from "../useScreen";
import { Empty, Loading, Section, WebsiteLink } from "../ui";

export function DealRow({ offer }: { offer: OfferCard }) {
  return (
    <a className="card" href={offer.url} target="_blank" rel="noopener">
      {offer.discount ? <span className="badge">{offer.discount}</span> : null}
      <strong>{offer.name}</strong>
      <span className="muted">{[offer.business, offer.ends ? `Until ${day(offer.ends)}` : ""].filter(Boolean).join(" · ")}</span>
      {offer.offer ? <span>{offer.offer}</span> : null}
    </a>
  );
}

export function Deals() {
  const { data, error } = useScreen<DealsScreen>("deals");
  if (!data) return <Loading error={error} />;
  return (
    <>
      <Section title="Member deals">
        {data.current.length ? data.current.map((o) => <DealRow key={o.id} offer={o} />) : <Empty>No partner offers are on right now.</Empty>}
      </Section>
      <p className="muted small">Deals are claimed on the website.</p>
      <WebsiteLink page={data.page} label="See partner offers on the website" />
    </>
  );
}
