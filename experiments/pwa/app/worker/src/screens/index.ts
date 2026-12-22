// One pure function per screen: (index, partner news, Sydney date) -> the JSON that screen draws.
import pack from "../pack";
import type { HomeEvent, HomePicks, PartnerIndex, ScreenName, SiteIndex } from "../types";
import type { EventCard, ListingCard } from "./cards";
import { datePart } from "../sydney";
import { eventCard, listingCard, newsItems, offerCard } from "./cards";
import { firstLine, link, pageBySlug } from "./common";
import { itemKey, items } from "./items";

export interface ScreenInput {
  /** The index after the privacy filter. */
  index: SiteIndex;
  partner: PartnerIndex | null;
  /** Sydney's date, YYYY-MM-DD. */
  today: string;
  /** What the website's home page features (WordPress binding only). */
  home?: HomePicks | null;
}

const L = pack.limits;

function upcoming(input: ScreenInput) {
  return (input.index.records.events ?? [])
    .filter((e) => datePart(e.end || e.start) >= input.today)
    .sort((a, b) => String(a.start).localeCompare(String(b.start)))
    .map((e) => eventCard(e, input.index));
}

function past(input: ScreenInput) {
  return (input.index.records.events ?? [])
    .filter((e) => datePart(e.end || e.start) < input.today)
    .sort((a, b) => String(b.start).localeCompare(String(a.start)))
    .map((e) => eventCard(e, input.index));
}

/** Offers that have not ended by Sydney's date, ending soonest first. */
function currentOffers(input: ScreenInput) {
  return (input.index.records.partner_offers ?? [])
    .filter((o) => o.status !== "ended" && (!o.ends || datePart(o.ends) >= input.today))
    .map(offerCard)
    .sort((a, b) => (a.ends || "9999").localeCompare(b.ends || "9999") || a.name.localeCompare(b.name));
}

function news(input: ScreenInput) {
  return newsItems(input.index, input.partner?.collections?.news ?? []);
}

function pageLine(input: ScreenInput, slugs: string[]) {
  const page = pageBySlug(input.index, slugs);
  return page ? { title: page.title, url: page.url, line: firstLine(page.text) } : null;
}

/**
 * Gaurav, 18 Dec: "we have lost a lot of images". Each news post's and business's own picture, by page (the home
 * block's pictures list), for cards whose index row has none.
 */
export function pictureFor(input: ScreenInput): (url: string, image?: string) => string {
  const map = new Map<string, string>();
  for (const p of input.home?.pictures ?? []) if (p.url && p.image) map.set(itemKey(p.url), p.image);
  return (url, image) => image || map.get(itemKey(url)) || "";
}

/** Whether an event has ended by Sydney's date. */
function isPast(e: { start: string; end?: string }, today: string) {
  return datePart(e.end || e.start) < today;
}

/** A home-page event as an event card, filled in from the index when the index has the same page. */
function homeEventCard(h: HomeEvent, input: ScreenInput): EventCard {
  const row = (input.index.records.events ?? []).find((e) => e.url === h.url);
  const base = row ? eventCard(row, input.index) : null;
  return {
    id: h.id || base?.id || h.url,
    name: h.name || base?.name || "",
    url: h.url,
    start: h.start || base?.start || "",
    end: h.end || base?.end || h.start || "",
    venue: h.venue || base?.venue || "",
    address: base?.address ?? "",
    cost: h.cost || base?.cost || "",
    free: base?.free ?? (/^\$?0+(\.0+)?$/.test(h.cost) || /^free$/i.test(h.cost)),
    categories: base?.categories ?? [],
    summary: base?.summary ?? "",
    image: h.image || base?.image || "",
  };
}

/**
 * Gaurav, 18 Dec: "limit events to last six only". The six latest events: upcoming ones first (soonest first), then
 * the latest past ones (newest first). The home-page block picks them on WordPress; without it, the index does.
 */
function latestEvents(input: ScreenInput): EventCard[] {
  if (input.home?.events?.length) {
    return input.home.events.slice(0, L.events).map((h) => homeEventCard(h, input));
  }
  return [...upcoming(input), ...past(input)].slice(0, L.events);
}

export function events(input: ScreenInput) {
  const latest = latestEvents(input);
  const up = latest.filter((e) => !isPast(e, input.today));
  return {
    upcoming: up,
    past: latest.filter((e) => isPast(e, input.today)),
    categories: [...new Set(up.flatMap((e) => e.categories))].sort(),
    page: link(pageBySlug(input.index, pack.pages.events)),
  };
}

/**
 * The member deals. With the home-page block these are the deals the home page shows (the index's offers can be
 * days old); without it, the index's current offers.
 */
export function deals(input: ScreenInput) {
  const home = input.home?.deals ?? [];
  const current = home.length
    ? home.map((d) => ({ id: d.id, name: d.title, url: d.url, business: d.business, offer: "", discount: d.discount, category: d.category ?? "", details: "", starts: "", ends: datePart(d.ends), image: d.image }))
    : currentOffers(input);
  return { current, page: link(pageBySlug(input.index, pack.pages.deals)) };
}

/**
 * Gaurav, 18 Dec: "listings to featured listing". With the home-page block, Find local lists the featured businesses
 * only, filled in from the index where it has the same page. Without it (the Worker binding has no featured flag),
 * the index's listings are shown.
 */
function featuredListings(input: ScreenInput): ListingCard[] | null {
  const featured = input.home?.featured ?? [];
  if (!featured.length) return null;
  const rows = input.index.records.listings ?? [];
  return featured.map((f) => {
    const row = rows.find((r) => r.url === f.url);
    const base = row ? listingCard(row) : null;
    return {
      id: f.id || base?.id || f.url,
      name: f.name || base?.name || "",
      url: f.url,
      categories: base?.categories.length ? base.categories : f.category ? [f.category] : [],
      area: base?.area ?? "",
      summary: base?.summary ?? "",
      website: base?.website ?? "",
      image: f.image || base?.image || "",
    };
  });
}

/**
 * Gaurav, 18 Dec: Find local is the home page's Local Guide tiles, then the six featured businesses ("featured first and
 * then anything else"), then Explore more for every other business, A to Z. Without the home block (the Worker
 * binding) there are no guide tiles or featured flag, so every business is listed A to Z.
 */
export function directory(input: ScreenInput) {
  const picture = pictureFor(input);
  const featured = (featuredListings(input) ?? []).map((l) => ({ ...l, image: picture(l.url, l.image) }));
  const seen = new Set(featured.map((l) => itemKey(l.url)));
  const rest = (input.index.records.listings ?? [])
    .map(listingCard)
    .filter((l) => !seen.has(itemKey(l.url)))
    .map((l) => ({ ...l, image: picture(l.url, l.image) }))
    .sort((a, b) => a.name.localeCompare(b.name));
  const listings = [...featured, ...rest];
  const counts = new Map<string, number>();
  for (const l of listings) {
    for (const c of l.categories) {
      counts.set(c, (counts.get(c) ?? 0) + 1);
    }
  }
  return {
    featuredOnly: false,
    guide: (input.home?.guide ?? []).filter((g) => g.title),
    featured: featured.slice(0, L.findFeatured),
    featuredCount: featured.length,
    listings,
    categories: [...counts].map(([name, count]) => ({ name, count })).sort((a, b) => a.name.localeCompare(b.name)),
    areas: [...new Set(listings.map((l) => l.area).filter(Boolean))].sort(),
    page: link(pageBySlug(input.index, pack.pages.directory)),
    guidePage: link(pageBySlug(input.index, ["local-guide"])),
  };
}

export function newsScreen(input: ScreenInput) {
  return { items: news(input).slice(0, L.news), page: link(pageBySlug(input.index, pack.pages.news)) };
}

export function join(input: ScreenInput) {
  const page = pageBySlug(input.index, pack.pages.join);
  const perks = String(page?.text ?? "")
    .split(/\n+/)
    .map((l) => l.trim())
    .filter((l) => l.startsWith("- "))
    .map((l) => l.slice(2))
    .slice(0, 8);
  const plans = (input.index.records.plans ?? []).map((p) => ({
    id: String(p.id ?? ""),
    name: String(p.name ?? ""),
    priceLabel: String(p.price_label ?? ""),
    period: String(p.period ?? ""),
    checkoutUrl: String(p.checkout_url || p.url || page?.url || ""),
  }));
  return { plans, perks, page: page ? { title: page.title, url: page.url, line: firstLine(page.text) } : null };
}

export interface NowTile {
  id: string;
  title: string;
  /** One line under the title: a venue, a business or a category. */
  meta: string;
  /** A start date (events, news) or an end date (deals), as the source gives it; the app formats it. */
  date?: string;
  /** A deal's discount label, when it has one. */
  badge?: string;
  url: string;
  image: string;
}

export interface NowStat {
  id: string;
  label: string;
  count: number;
  note: string;
  url: string;
}

/**
 * The Now screen mirrors the website's home page: its total tiles, upcoming events and classes, member deals,
 * featured businesses, latest news and the newsletter card. With no home-page block (the Worker binding), the same
 * sections are drawn from the index, which has no featured flag, so the featured row is left out.
 */
export function now(input: ScreenInput) {
  const home = input.home ?? null;
  const evTile = (e: { id: string; name: string; url: string; start: string; end?: string; venue: string; image: string }): NowTile => ({
    id: e.id,
    title: e.name,
    meta: e.venue,
    date: e.start,
    ...(isPast(e, input.today) ? { badge: "Past" } : {}),
    url: e.url,
    image: e.image,
  });
  const offers = currentOffers(input);
  const up = upcoming(input);
  const listingsCount = (input.index.records.listings ?? []).length;
  const stats: NowStat[] = home?.stats.length
    ? home.stats
    : [
        { id: "events", label: "Upcoming events", count: up.length, note: "", url: "" },
        { id: "deals", label: "Local deals", count: offers.length, note: "", url: "" },
        { id: "businesses", label: "Local businesses", count: listingsCount, note: "", url: "" },
        // A brand app (the P&C app) has no home-page totals of its own; a tile that says 0 tells it nothing.
      ].filter((s) => s.count > 0);
  return {
    from: home ? "home" : "index",
    stats,
    events: latestEvents(input).slice(0, L.nowEvents).map(evTile),
    classes: (home ? home.classes : []).map(evTile),
    deals: home
      ? home.deals.map((d): NowTile => ({ id: d.id, title: d.title, meta: d.business, date: d.ends, badge: d.discount, url: d.url, image: d.image }))
      : offers.slice(0, L.nowDeals).map((o): NowTile => ({ id: o.id, title: o.name, meta: o.business, date: o.ends, badge: o.discount, url: o.url, image: "" })),
    featured: (home ? home.featured.slice(0, L.nowFeatured) : []).map((f): NowTile => ({ id: f.id, title: f.name, meta: f.category, url: f.url, image: pictureFor(input)(f.url, f.image) })),
    news: home
      ? home.news.map((n): NowTile => ({ id: n.url, title: n.title, meta: "", date: n.date, url: n.url, image: pictureFor(input)(n.url, n.image) }))
      : news(input).slice(0, L.nowNews).map((n): NowTile => ({ id: n.url, title: n.title, meta: "", date: n.date, url: n.url, image: pictureFor(input)(n.url) })),
    newsletter: home?.newsletter && (home.newsletter.url || home.newsletter.archive) ? home.newsletter : null,
    join: pageLine(input, pack.pages.join),
  };
}

export function more(input: ScreenInput) {
  return {
    // Gaurav, 18 Dec: the home page's six Quick actions cards ("those 6 cards which is in the homepage section").
    actions: (input.home?.actions ?? []).filter((a) => a.label && a.url),
    getInvolved: pack.getInvolved
      .map((g) => {
        // A brand pack (pack/pnc.json) may give an address outside the WPCG website in place of page slugs.
        const fixed = (g as { url?: string }).url;
        if (fixed) return { label: g.label, blurb: g.blurb, url: fixed };
        const page = pageBySlug(input.index, g.pages);
        return page ? { label: g.label, blurb: g.blurb, url: page.url } : null;
      })
      .filter(Boolean),
    about: pageLine(input, pack.pages.about),
    contact: link(pageBySlug(input.index, pack.pages.contact)) ?? (input.index.contact ? { title: "Contact", url: input.index.contact.url } : null),
    site: input.index.site ?? pack.name,
  };
}

/** Every screen, by the name the app asks for. */
export const SCREEN_FUNCTIONS: Record<ScreenName, (input: ScreenInput) => unknown> = {
  now,
  events,
  directory,
  deals,
  news: newsScreen,
  join,
  more,
  items,
};
