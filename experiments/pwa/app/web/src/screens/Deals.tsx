import type { DealsScreen, OfferCard } from "../types";
import { day } from "../format";
import { useScreen } from "../useScreen";
import { Empty, Loading, Section, Thumb, WebsiteLink } from "../ui";
import { itemLink, useOpen } from "../nav";

export function DealRow({ offer }: { offer: OfferCard }) {
  const open = useOpen();
  return (
    <a className="card row" {...itemLink(open, offer.url)}>
      <Thumb name={offer.business || offer.name} image={offer.image} />
      <span className="row-text">
        {offer.discount ? <span className="badge">{offer.discount}</span> : null}
        <strong>{offer.business || offer.name}</strong>
        <span className="muted">{[offer.business ? offer.name : "", offer.ends ? `Until ${day(offer.ends)}` : ""].filter(Boolean).join(" · ")}</span>
        {offer.offer ? <span>{offer.offer}</span> : null}
      </span>
      <span className="chev" aria-hidden="true">›</span>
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
