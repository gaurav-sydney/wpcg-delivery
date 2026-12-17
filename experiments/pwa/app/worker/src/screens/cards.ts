// Record -> card shapes the app draws. Field names here are the app's contract with the Worker.
import type { IndexRecord, PartnerNews, SiteIndex } from "../types";
import { datePart } from "../sydney";
import { decode, firstLine, list, str } from "./common";

export interface EventCard {
  id: string;
  name: string;
  url: string;
  start: string;
  end: string;
  venue: string;
  address: string;
  cost: string;
  free: boolean;
  categories: string[];
  summary: string;
  image: string;
}

export interface OfferCard {
  id: string;
  name: string;
  url: string;
  business: string;
  offer: string;
  discount: string;
  category: string;
  details: string;
  starts: string;
  ends: string;
  /** The home page's deals have a picture; the index's offers do not. */
  image?: string;
}

export interface ListingCard {
  id: string;
  name: string;
  url: string;
  categories: string[];
  area: string;
  summary: string;
  website: string;
  image: string;
}

export interface NewsItem {
  title: string;
  url: string;
  date: string;
  summary: string;
}

export function eventCard(row: IndexRecord, index: SiteIndex): EventCard {
  const venue = str(row, "venue");
  const place = (index.records.venues ?? []).find((v) => decode(v.name) === venue);
  const cost = str(row, "cost");
  return {
    id: String(row.id ?? row.url),
    name: decode(row.name),
    url: row.url,
    start: String(row.start ?? ""),
    end: String(row.end ?? row.start ?? ""),
    venue,
    address: place ? str(place, "address") : "",
    cost,
    free: /^\$?0+(\.0+)?$/.test(cost) || /^free$/i.test(cost),
    categories: list(row.categories),
    summary: str(row, "summary"),
    image: str(row, "image"),
  };
}

export function offerCard(row: IndexRecord): OfferCard {
  return {
    id: String(row.id ?? row.url),
    name: decode(row.name),
    url: row.url,
    business: str(row, "business"),
    offer: str(row, "offer"),
    discount: str(row, "discount"),
    category: str(row, "category"),
    details: str(row, "details"),
    starts: datePart(row.starts),
    ends: datePart(row.ends),
  };
}

export function listingCard(row: IndexRecord): ListingCard {
  const categories = list(row.category);
  return {
    id: String(row.id ?? row.url),
    name: decode(row.name),
    url: row.url,
    // A listing filed under every category says nothing about itself, as on the website assistant.
    categories: categories.length > 2 ? [] : categories,
    area: str(row, "area"),
    summary: str(row, "summary"),
    website: str(row, "website"),
    image: str(row, "image"),
  };
}

/** News from both indexes, one entry per address, newest first. */
export function newsItems(index: SiteIndex, partner: PartnerNews[]): NewsItem[] {
  const byUrl = new Map<string, NewsItem>();
  for (const p of index.pages.filter((page) => page.kind === "News")) {
    byUrl.set(p.url, { title: decode(p.title), url: p.url, date: datePart(p.published || p.updated), summary: firstLine(p.text) });
  }
  for (const n of partner) {
    if (!n.url || !n.title) {
      continue;
    }
    const known = byUrl.get(n.url);
    byUrl.set(n.url, {
      title: decode(n.title),
      url: n.url,
      date: known?.date || datePart(n.date),
      summary: firstLine(decode(n.summary)) || known?.summary || "",
    });
  }
  return [...byUrl.values()].sort((a, b) => b.date.localeCompare(a.date) || a.title.localeCompare(b.title));
}
