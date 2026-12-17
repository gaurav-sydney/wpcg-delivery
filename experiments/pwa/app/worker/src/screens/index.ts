// One pure function per screen: (index, partner news, Sydney date) -> the JSON that screen draws.
import pack from "../pack";
import type { HomePicks, PartnerIndex, ScreenName, SiteIndex } from "../types";
import { datePart } from "../sydney";
import { eventCard, listingCard, newsItems, offerCard } from "./cards";
import { firstLine, link, pageBySlug } from "./common";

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

export function events(input: ScreenInput) {
  const up = upcoming(input);
  return {
    upcoming: up,
    past: past(input).slice(0, L.pastEvents),
    categories: [...new Set(up.flatMap((e) => e.categories))].sort(),
    page: link(pageBySlug(input.index, pack.pages.events)),
  };
}

export function deals(input: ScreenInput) {
  return { current: currentOffers(input), page: link(pageBySlug(input.index, pack.pages.deals)) };
}

export function directory(input: ScreenInput) {
  const listings = (input.index.records.listings ?? []).map(listingCard).sort((a, b) => a.name.localeCompare(b.name));
  const counts = new Map<string, number>();
  for (const l of listings) {
    for (const c of l.categories) {
      counts.set(c, (counts.get(c) ?? 0) + 1);
    }
  }
  return {
    listings,
    categories: [...counts].map(([name, count]) => ({ name, count })).sort((a, b) => a.name.localeCompare(b.name)),
    areas: [...new Set(listings.map((l) => l.area).filter(Boolean))].sort(),
    page: link(pageBySlug(input.index, pack.pages.directory)),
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
  const evTile = (e: { id: string; name: string; url: string; start: string; venue: string; image: string }): NowTile => ({
    id: e.id,
    title: e.name,
    meta: e.venue,
    date: e.start,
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
      ];
  return {
    from: home ? "home" : "index",
    stats,
    events: (home ? home.events : up.slice(0, L.nowEvents)).map(evTile),
    classes: (home ? home.classes : []).map(evTile),
    deals: home
      ? home.deals.map((d): NowTile => ({ id: d.id, title: d.title, meta: d.business, date: d.ends, badge: d.discount, url: d.url, image: d.image }))
      : offers.slice(0, L.nowDeals).map((o): NowTile => ({ id: o.id, title: o.name, meta: o.business, date: o.ends, badge: o.discount, url: o.url, image: "" })),
    featured: (home ? home.featured : []).map((f): NowTile => ({ id: f.id, title: f.name, meta: f.category, url: f.url, image: f.image })),
    news: home
      ? home.news.map((n): NowTile => ({ id: n.url, title: n.title, meta: "", date: n.date, url: n.url, image: n.image }))
      : news(input).slice(0, L.nowNews).map((n): NowTile => ({ id: n.url, title: n.title, meta: "", date: n.date, url: n.url, image: "" })),
    newsletter: home?.newsletter && (home.newsletter.url || home.newsletter.archive) ? home.newsletter : null,
    join: pageLine(input, pack.pages.join),
  };
}

export function more(input: ScreenInput) {
  return {
    getInvolved: pack.getInvolved
      .map((g) => {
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
};
