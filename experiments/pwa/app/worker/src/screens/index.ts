// One pure function per screen: (index, partner news, Sydney date) -> the JSON that screen draws.
import pack from "../pack";
import type { PartnerIndex, ScreenName, SiteIndex } from "../types";
import { datePart } from "../sydney";
import { eventCard, listingCard, newsItems, offerCard } from "./cards";
import { firstLine, link, pageBySlug } from "./common";

export interface ScreenInput {
  /** The index after the privacy filter. */
  index: SiteIndex;
  partner: PartnerIndex | null;
  /** Sydney's date, YYYY-MM-DD. */
  today: string;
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

export function now(input: ScreenInput) {
  const offers = currentOffers(input)
    .slice()
    .sort((a, b) => (b.starts || "").localeCompare(a.starts || "") || Number(b.id) - Number(a.id));
  return {
    events: upcoming(input).slice(0, L.nowEvents),
    deal: offers[0] ?? null,
    news: news(input).slice(0, L.nowNews),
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
