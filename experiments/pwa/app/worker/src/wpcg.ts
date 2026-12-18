// The WPCG domain pack for the journey PWA template: where the data comes from, the privacy fence, and one pure
// function per screen. Everything WPCG-specific is here and in pack/wpcg.json; template/ is the factory's copy.
import pack from "./pack";
import { publicIndex } from "./privacy";
import { SCREEN_FUNCTIONS } from "./screens";
import { sydneyDate } from "./sydney";
import { SCREENS, type PartnerIndex, type SiteIndex } from "./types";

/** Bump when a screen function changes shape, so the next run rebuilds even if the site did not change. */
export const SHAPE = "x1-10";

export const USER_AGENT = "wpcg-app/x0 (WPCG PWA experiment; read-only)";

export class IndexShapeError extends Error {}

/** The site index, checked for the parts the screens need (gap G3). */
export function checkIndex(value: unknown): SiteIndex {
  const index = value as SiteIndex;
  if (!index || typeof index !== "object" || !Array.isArray(index.pages) || !index.records || typeof index.records !== "object") {
    throw new IndexShapeError("The site index has no pages or records block.");
  }
  return index;
}

/** The WPCG site of the configured target (pack "target" and "sites"): staging now, live after a one-line change. */
export function siteUrl(): string {
  const sites = pack.sites as Record<string, { wpcg: string; wpsc: string }>;
  return (sites[pack.target] ?? sites.staging).wpcg.replace(/\/$/, "");
}

/** The two public indexes: the assistant's (required) and the partner index (adds news; the app works without it). */
export function sourcesFor(env: { INDEX_URL?: string; PARTNER_URL?: string }) {
  return {
    site: { url: env.INDEX_URL || siteUrl() + pack.indexPath, required: true },
    partner: { url: env.PARTNER_URL || siteUrl() + pack.partnerIndexPath },
  };
}

export interface WpcgInput {
  raw: SiteIndex;
  index: SiteIndex;
  partner: PartnerIndex | null;
}

/** The privacy fence: only the filtered index and the partner's news reach the screens. */
export function filter(raw: Record<string, unknown | null>): WpcgInput {
  const site = checkIndex(raw.site);
  const partner = (raw.partner ?? null) as PartnerIndex | null;
  return { raw: site, index: publicIndex(site), partner: partner?.collections?.news ? { generated: partner.generated, collections: { news: partner.collections.news } } : null };
}

/** Today in Sydney: event and offer dates in the index are Sydney times with no zone (gap G7). */
export const today = sydneyDate;

/** Every screen the app opens, plus Ask's copy of the index and the health counts. */
export const screens: Record<string, (input: WpcgInput, today: string) => unknown> = {
  ...Object.fromEntries(SCREENS.map((name) => [name, (input: WpcgInput, day: string) => SCREEN_FUNCTIONS[name]({ index: input.index, partner: input.partner, today: day })])),
  ask_index: (input) => input.index,
  health: (input) => {
    const counts: Record<string, number> = Object.fromEntries(Object.entries(input.raw.records).map(([k, rows]) => [k, rows.length]));
    counts.pages = input.raw.pages.length;
    counts.partner_news = input.partner?.collections?.news?.length ?? 0;
    return { sourceBuilt: input.raw.fetchedAt ?? "", partnerBuilt: input.partner?.generated ?? "", counts };
  },
};
