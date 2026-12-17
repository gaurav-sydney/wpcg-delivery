// Shapes of the two public indexes the app reads, and of what it keeps in KV.

/** A page in the assistant's index (site-content.json, E1). */
export interface IndexPage {
  url: string;
  title: string;
  kind?: string;
  updated?: string;
  published?: string;
  text?: string;
}

/** One structured record; fields beyond these vary by collection. */
export interface IndexRecord {
  id?: string;
  name: string;
  url: string;
  [field: string]: unknown;
}

/** The assistant's public index, as the fx-agentic-wpcg plugin writes it. */
export interface SiteIndex {
  source?: string;
  site?: string;
  fetchedAt?: string;
  generator?: string;
  contact?: { title?: string; url: string } | null;
  links?: Record<string, string>;
  pages: IndexPage[];
  records: Record<string, IndexRecord[]>;
}

/** A news item from the partner index (agentify/v1/index, E2). */
export interface PartnerNews {
  id?: string;
  title: string;
  url: string;
  date?: string;
  summary?: string;
}

/** The partner index; only its news is used in X0. */
export interface PartnerIndex {
  generated?: string;
  collections?: { news?: PartnerNews[] };
}

/** Bookkeeping kept beside the screens. */
export interface BuildMeta {
  rev: string;
  builtAt: string;
  sourceBuilt: string;
  partnerBuilt: string;
  today: string;
  counts: Record<string, number>;
}

export const SCREENS = ["now", "events", "directory", "deals", "news", "join", "more"] as const;
export type ScreenName = (typeof SCREENS)[number];
