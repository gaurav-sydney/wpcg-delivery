import { useMemo, useState } from "react";
import type { DirectoryScreen, ListingCard } from "../types";
import { useScreen } from "../useScreen";
import { Empty, Loading, Section, Thumb, WebsiteLink } from "../ui";

function ListingDetail({ listing, close }: { listing: ListingCard; close: () => void }) {
  return (
    <div className="sheet" role="dialog" aria-label={listing.name}>
      <button className="link back" onClick={close}>
        ‹ Back
      </button>
      {listing.image ? <img className="hero" src={listing.image} alt="" /> : null}
      <h2>{listing.name}</h2>
      <p className="muted">{[listing.categories.join(", "), listing.area].filter(Boolean).join(" · ")}</p>
      {listing.summary ? <p>{listing.summary}</p> : null}
      <div className="actions">
        <a className="primary" href={listing.url} target="_blank" rel="noopener">
          Open on the website
        </a>
        {listing.website ? (
          <a className="website" href={listing.website} target="_blank" rel="noopener">
            Business website
          </a>
        ) : null}
      </div>
    </div>
  );
}

export function Find() {
  const { data, error } = useScreen<DirectoryScreen>("directory");
  const [query, setQuery] = useState("");
  const [category, setCategory] = useState<string | null>(null);
  const [open, setOpen] = useState<ListingCard | null>(null);
  const shown = useMemo(() => {
    if (!data) return [];
    const q = query.trim().toLowerCase();
    return data.listings.filter(
      (l) =>
        (!category || l.categories.includes(category)) &&
        (!q || [l.name, l.summary, l.area, ...l.categories].join(" ").toLowerCase().includes(q)),
    );
  }, [data, query, category]);
  if (!data) return <Loading error={error} />;
  if (open) return <ListingDetail listing={open} close={() => setOpen(null)} />;
  return (
    <>
      <input className="search" type="search" aria-label="Search local businesses" placeholder={data.featuredOnly ? "Search featured businesses" : "Search local businesses"} value={query} onChange={(e) => setQuery(e.target.value)} />
      {data.categories.length > 1 ? (
        <div className="chips">
          <button className={category ? "chip" : "chip on"} onClick={() => setCategory(null)}>
            All
          </button>
          {data.categories.map((c) => (
            <button key={c.name} className={category === c.name ? "chip on" : "chip"} onClick={() => setCategory(c.name)}>
              {c.name} ({c.count})
            </button>
          ))}
        </div>
      ) : null}
      <Section title={data.featuredOnly ? "Featured businesses" : "Local businesses"}>
        {shown.length ? (
          shown.map((l) => (
            <button key={l.id} className="card row" onClick={() => setOpen(l)}>
              <Thumb name={l.name} image={l.image} />
              <span className="row-text">
                <strong>{l.name}</strong>
                <span className="muted one-line">{l.categories.join(", ") || l.area}</span>
              </span>
              <span className="chev" aria-hidden="true">›</span>
            </button>
          ))
        ) : (
          <Empty
            title="No match"
            action={
              <button className="secondary" onClick={() => { setQuery(""); setCategory(null); }}>
                Clear search
              </button>
            }
          >
            Try another word, or ask in the Ask tab.
          </Empty>
        )}
      </Section>
      <WebsiteLink page={data.page} label="See the directory on the website" />
    </>
  );
}
