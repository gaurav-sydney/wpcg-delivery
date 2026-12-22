import type { DealsScreen, OfferCard } from "../types";
import { day } from "../format";
import { useScreen } from "../useScreen";
import { Empty, Loading, PictureCard, Section, WebsiteLink } from "../ui";

/** A member deal as a picture card: the offer's picture, the business, and the end date. */
export function DealRow({ offer }: { offer: OfferCard }) {
  return (
    <PictureCard
      url={offer.url}
      image={offer.image}
      title={offer.business || offer.name}
      line={offer.ends ? `Until ${day(offer.ends)}` : offer.name}
      badge={offer.discount || "Member deal"}
      extra={offer.business && offer.name !== offer.business ? offer.name : undefined}
    />
  );
}

export function Deals() {
  const { data, error } = useScreen<DealsScreen>("deals");
  if (!data) return <Loading error={error} />;
  return (
    <>
      <Section title="Member deals">
        {data.current.length ? <div className="grid2">{data.current.map((o) => <DealRow key={o.id} offer={o} />)}</div> : <Empty>No partner offers are on right now.</Empty>}
      </Section>
      <p className="muted small">Deals are claimed on the website.</p>
      <WebsiteLink page={data.page} label="See partner offers on the website" />
    </>
  );
}
