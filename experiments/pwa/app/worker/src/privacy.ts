// What leaves the index for the app. Each record type keeps only the fields listed here, and every free-text value
// has email addresses and Australian phone numbers taken out (the template's privacy fence, template/adapters/privacy.ts).
// The plugin already leaves contact details out of records; this is the second fence, because page text can still
// hold them. Pages are WPCG-specific (the assistant's index has them beside records), so they are handled here.
import { hasContact, keepCollections, scrub } from "../../template/adapters/privacy.ts";
import type { IndexPage, IndexRecord, SiteIndex } from "./types";

export { hasContact, scrub };

export const FIELDS: Record<string, string[]> = {
  events: ["id", "name", "url", "start", "end", "venue", "cost", "categories", "summary", "image"],
  venues: ["id", "name", "url", "address"],
  listings: ["id", "name", "url", "category", "area", "tags", "website", "summary", "image"],
  partner_offers: ["id", "name", "url", "business", "offer", "discount", "deal_type", "category", "details", "starts", "ends", "status"],
  plans: ["id", "name", "price", "price_label", "period", "checkout_url", "url"],
  event_categories: ["id", "name", "url", "description"],
  listing_categories: ["id", "name", "url", "description"],
  news_categories: ["id", "name", "url", "description"],
};

/**
 * The home-page block's lists and fields (wpcg_app_home_fields in wordpress/mu-plugins/wpcg-app/filter.php, which
 * applies them; only the WordPress binding has this block). Change both together.
 */
export const HOME_FIELDS: Record<string, string[]> = {
  stats: ["id", "label", "count", "note", "url"],
  events: ["id", "name", "url", "start", "end", "venue", "address", "cost", "image", "body"],
  classes: ["id", "name", "url", "start", "end", "venue", "address", "cost", "image", "body"],
  deals: ["id", "title", "business", "category", "discount", "ends", "url", "website", "image", "body", "claim"],
  featured: ["id", "name", "url", "category", "address", "website", "image", "body"],
  news: ["title", "url", "date", "image", "body"],
  guide: ["title", "url", "icon"],
  actions: ["label", "url"],
  pictures: ["url", "image"],
};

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
  return {
    source: index.source,
    site: index.site,
    fetchedAt: index.fetchedAt,
    generator: index.generator,
    contact: index.contact ?? null,
    links: index.links ?? {},
    pages: index.pages.map(page),
    records: keepCollections(index.records, { fields: FIELDS }) as Record<string, IndexRecord[]>,
  };
}
