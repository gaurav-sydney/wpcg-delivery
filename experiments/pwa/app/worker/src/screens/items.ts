// The app's detail screens (Gaurav, 18 Dec: "shouldn't it be fully navigable"). Every event, business, member deal
// and news post the app shows opens inside the app, drawn from what the site already gives it: the home page's
// picks (fresh, with the post's words) and the index (events, listings, offers, news pages). A fact neither has is
// left out; nothing is made up. Join, sign-ups, enquiries and payments stay on the website.
import type { HomeEvent, IndexRecord } from "../types";
import type { ScreenInput } from "./index";
import { datePart } from "../sydney";
import { eventCard, listingCard, offerCard } from "./cards";
import { decode } from "./common";

export type ItemKind = "event" | "place" | "deal" | "news" | "page";

export interface ItemView {
  kind: ItemKind;
  title: string;
  url: string;
  image: string;
  /** The post's words: paragraphs, "## " headings and "- " list lines. The app draws them as text only. */
  body: string;
  // Events
  start?: string;
  end?: string;
  venue?: string;
  address?: string;
  cost?: string;
  // Businesses
  category?: string;
  area?: string;
  website?: string;
  // Deals
  business?: string;
  discount?: string;
  ends?: string;
  /** How to claim, with the offer code taken out (members get it on the website). */
  claim?: string;
  // News
  date?: string;
}

/** One key per page, so http/https, www and a trailing slash do not make two items. */
export function itemKey(url: string): string {
  return String(url ?? "")
    .trim()
    .replace(/^https?:\/\/(www\.)?/i, "")
    .replace(/[?#].*$/, "")
    .replace(/\/+$/, "")
    .toLowerCase();
}

/** Keeps the fields that have a value, so an empty fact never reaches the screen. */
function tidy(item: ItemView): ItemView {
  const out = { ...item } as Record<string, unknown>;
  for (const [k, v] of Object.entries(out)) {
    if (v === undefined || v === null || (typeof v === "string" && !v.trim())) delete out[k];
  }
  return { body: "", image: "", ...out } as ItemView;
}

/** Later values win only where they are not empty. */
function merge(a: ItemView | undefined, b: ItemView): ItemView {
  if (!a) return tidy(b);
  const out: Record<string, unknown> = { ...a };
  for (const [k, v] of Object.entries(tidy(b))) {
    if (typeof v === "string" ? v.trim() : v != null) out[k] = v;
  }
  return out as unknown as ItemView;
}

function fromHomeEvent(h: HomeEvent): ItemView {
  return { kind: "event", title: h.name, url: h.url, image: h.image, body: h.body ?? "", start: h.start, end: h.end, venue: h.venue, address: h.address, cost: h.cost };
}

/** Every item the app can open, keyed by page. The index goes in first and the home page's fresher picks on top. */
export function itemList(input: ScreenInput): ItemView[] {
  const items = new Map<string, ItemView>();
  const put = (item: ItemView) => {
    if (!item.url || !item.title) return;
    const key = itemKey(item.url);
    items.set(key, merge(items.get(key), item));
  };
  const { index, home, partner } = input;

  for (const row of index.records.events ?? []) {
    const e = eventCard(row, index);
    put({ kind: "event", title: e.name, url: e.url, image: e.image, body: e.summary, start: e.start, end: e.end, venue: e.venue, address: e.address, cost: e.cost });
  }
  for (const row of index.records.listings ?? []) {
    const l = listingCard(row);
    put({ kind: "place", title: l.name, url: l.url, image: l.image, body: l.summary, category: l.categories.join(", "), area: l.area, website: l.website });
  }
  for (const row of index.records.partner_offers ?? []) {
    const o = offerCard(row as IndexRecord);
    put({ kind: "deal", title: o.offer || o.name, url: o.url, image: "", body: o.details, business: o.business, discount: o.discount, ends: o.ends, category: o.category });
  }
  for (const p of index.pages.filter((page) => page.kind === "News")) {
    put({ kind: "news", title: decode(p.title), url: p.url, image: "", body: String(p.text ?? ""), date: datePart(p.published || p.updated) });
  }
  for (const n of partner?.collections?.news ?? []) {
    if (!n.url || !n.title) continue;
    const known = items.get(itemKey(n.url));
    put({ kind: "news", title: decode(n.title), url: n.url, image: "", body: known?.body ? "" : decode(n.summary), date: known?.date || datePart(n.date) });
  }

  // Gaurav, 18 Dec: "still not fully navigable". Every other page of the site (the Local Guide pages, About us,
  // Contact) opens in the app with its words; the more specific items above win.
  for (const p of index.pages) {
    if (!p.url || !p.title || items.has(itemKey(p.url))) continue;
    put({ kind: "page", title: decode(p.title), url: p.url, image: "", body: String(p.text ?? "") });
  }

  if (home) {
    for (const h of [...(home.events ?? []), ...(home.classes ?? [])]) put(fromHomeEvent(h));
    for (const d of home.deals ?? []) {
      put({ kind: "deal", title: d.title, url: d.url, image: d.image, body: d.body ?? "", business: d.business, discount: d.discount, ends: datePart(d.ends), category: d.category, website: d.website, claim: d.claim });
    }
    for (const f of home.featured ?? []) {
      put({ kind: "place", title: f.name, url: f.url, image: f.image, body: f.body ?? "", category: items.get(itemKey(f.url))?.category || f.category, address: f.address, website: f.website });
    }
    for (const n of home.news ?? []) put({ kind: "news", title: n.title, url: n.url, image: n.image, body: n.body ?? "", date: datePart(n.date) });
    // Gaurav, 18 Dec: "we have lost a lot of images". Pages with no picture yet take their own one from the home block.
    for (const p of home.pictures ?? []) {
      const item = items.get(itemKey(p.url));
      if (item && !item.image && p.image) items.set(itemKey(p.url), { ...item, image: p.image });
    }
  }
  return [...items.values()];
}

/** The items screen: everything the app can open, for the detail screen to look up by page. */
export function items(input: ScreenInput) {
  return { items: itemList(input) };
}

/** One item by its page address, or null when the app does not have it. */
export function itemFor(input: ScreenInput, url: string): ItemView | null {
  const key = itemKey(url);
  return itemList(input).find((i) => itemKey(i.url) === key) ?? null;
}
