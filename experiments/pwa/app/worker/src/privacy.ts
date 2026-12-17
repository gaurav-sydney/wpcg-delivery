// What leaves the index for the app. Each record type keeps only the fields listed here, and every
// free-text value has email addresses and Australian phone numbers taken out. The plugin already leaves
// contact details out of records; this is the second fence, because page text can still hold them.
import type { IndexPage, IndexRecord, SiteIndex } from "./types";

const FIELDS: Record<string, string[]> = {
  events: ["id", "name", "url", "start", "end", "venue", "cost", "categories", "summary", "image"],
  venues: ["id", "name", "url", "address"],
  listings: ["id", "name", "url", "category", "area", "tags", "website", "summary", "image"],
  partner_offers: ["id", "name", "url", "business", "offer", "discount", "deal_type", "category", "details", "starts", "ends", "status"],
  plans: ["id", "name", "price", "price_label", "period", "checkout_url", "url"],
  event_categories: ["id", "name", "url", "description"],
  listing_categories: ["id", "name", "url", "description"],
  news_categories: ["id", "name", "url", "description"],
};

const EMAIL = /[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}/gi;
// Landlines and mobiles (+61 2 9xxx xxxx, (02) 9xxx xxxx, 04xx xxx xxx) and 1300/1800 numbers.
const PHONE = /(?:\+?61[\s-]?\(?0?|\(?0)[2-478]\)?(?:[\s-]?\d){8}\b|\b1[38]00(?:[\s-]?\d){6}\b/g;
const SCHEMES = /\b(?:mailto|tel):\S*/gi;

/** Free text with contact details replaced by a pointer to the website. */
export function scrub(text: string): string {
  return text
    .replace(SCHEMES, "")
    .replace(EMAIL, "(on the website)")
    .replace(PHONE, "(on the website)");
}

/** True when text still holds something that looks like an email address or phone number. */
export function hasContact(text: string): boolean {
  EMAIL.lastIndex = 0;
  PHONE.lastIndex = 0;
  return EMAIL.test(text) || PHONE.test(text);
}

function clean(value: unknown): unknown {
  if (typeof value === "string") {
    return scrub(value);
  }
  if (Array.isArray(value)) {
    return value.map(clean);
  }
  return value;
}

function keep(row: IndexRecord, fields: string[]): IndexRecord {
  const out: Record<string, unknown> = {};
  for (const field of fields) {
    if (row[field] !== undefined && row[field] !== "") {
      out[field] = clean(row[field]);
    }
  }
  return out as IndexRecord;
}

function page(p: IndexPage): IndexPage {
  return {
    url: p.url,
    title: scrub(String(p.title ?? "")),
    ...(p.kind ? { kind: p.kind } : {}),
    ...(p.updated ? { updated: p.updated } : {}),
    ...(p.published ? { published: p.published } : {}),
    text: scrub(String(p.text ?? "")),
  };
}

/**
 * The index the app keeps: known record types with their allowed fields, page text scrubbed.
 * Ask searches this copy, so the website assistant's search and answers run unchanged on it.
 */
export function publicIndex(index: SiteIndex): SiteIndex {
  const records: Record<string, IndexRecord[]> = {};
  for (const [collection, fields] of Object.entries(FIELDS)) {
    records[collection] = (index.records[collection] ?? []).map((row) => keep(row, fields));
  }
  return {
    source: index.source,
    site: index.site,
    fetchedAt: index.fetchedAt,
    generator: index.generator,
    contact: index.contact ?? null,
    links: index.links ?? {},
    pages: index.pages.map(page),
    records,
  };
}
