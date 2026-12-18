import { useMemo, useState } from "react";
import type { DirectoryScreen } from "../types";
import { itemLink, useOpen } from "../nav";
import { useScreen } from "../useScreen";
import { Empty, iconFor, Loading, PictureCard, Section, TabIcon, WebsiteLink } from "../ui";

// Gaurav, 18 Dec: "The local guide is completely missing. Maybe it can be clubbed with the listings tab, find local
// ... ideally the tiles for local guide and only 6 featured listings and then explore more kind of button". So Find
// local is: the home page's Local Guide tiles, the six featured businesses, then Explore more for every business
// (featured first, then A to Z). A search or a category shows every business that matches.

export function Find() {
  const { data, error } = useScreen<DirectoryScreen>("directory");
  const open = useOpen();
  const [query, setQuery] = useState("");
  const [category, setCategory] = useState<string | null>(null);
  const [all, setAll] = useState(false);
  const filtering = !!query.trim() || !!category;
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
  const featured = data.featured ?? [];
  const guide = data.guide ?? [];
  const everything = filtering || all || !featured.length;
  const list = everything ? shown : featured;
  const featuredUrls = new Set((data.featured ?? []).map((f) => f.url));
  const more = data.listings.length - featured.length;
  return (
    <>
      <input className="search" type="search" aria-label="Search local businesses" placeholder="Search local businesses" value={query} onChange={(e) => setQuery(e.target.value)} />
      {!filtering && guide.length ? (
        <Section title="The Local Guide">
          <div className="guide-grid">
            {guide.map((g) => (
              <a key={g.title} className="guide-tile" {...itemLink(open, g.url || data.guidePage?.url || "")}>
                <span className="guide-icon"><TabIcon id={iconFor(`${g.title} ${g.icon}`)} /></span>
                <span>{g.title}</span>
              </a>
            ))}
          </div>
        </Section>
      ) : null}
      {data.categories.length > 1 && everything ? (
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
      <Section title={filtering ? "Matching businesses" : everything ? "All local businesses" : "Featured businesses"}>
        {list.length ? (
          <div className="grid2">
            {list.map((l) => (
              <PictureCard
                key={l.id}
                url={l.url}
                image={l.image}
                title={l.name}
                line={l.categories.join(", ") || l.area}
                badge={featuredUrls.has(l.url) ? "Featured" : undefined}
              />
            ))}
          </div>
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
        {!everything && more > 0 ? (
          <button className="secondary explore-more" onClick={() => setAll(true)}>
            Explore more local businesses ({more})
          </button>
        ) : null}
      </Section>
      <WebsiteLink page={data.page} label="See the directory on the website" />
    </>
  );
}
