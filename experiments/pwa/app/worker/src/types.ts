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

/**
 * What the website's home page features, read from WordPress by the must-use plugin (wordpress/mu-plugins/wpcg-app/
 * home.php) and served beside the index. Only the WordPress binding has it; without it Now is drawn from the index.
 */
export interface HomePicks {
  stats: { id: string; label: string; count: number; note: string; url: string }[];
  events: HomeEvent[];
  classes: HomeEvent[];
  deals: HomeDeal[];
  featured: { id: string; name: string; url: string; category: string; image: string; address?: string; website?: string; body?: string }[];
  news: { title: string; url: string; date: string; image: string; body?: string }[];
  newsletter: { title: string; url: string; image: string; archive: string } | null;
  /** Added 18 Dec: the home page's Local Guide tiles (icon is the site's icon name, e.g. fas_school). */
  guide?: { title: string; url: string; icon: string }[];
  /** Added 18 Dec: the home page's six Quick actions cards. */
  actions?: { label: string; url: string }[];
  /** Added 18 Dec: each news post's and business's own picture, by page. */
  pictures?: { url: string; image: string }[];
}

export interface HomeEvent {
  id: string;
  name: string;
  url: string;
  start: string;
  /** Added 18 Dec; a kept older index may lack it. */
  end?: string;
  venue: string;
  cost: string;
  image: string;
  /** Added 18 Dec for the detail screen; a kept older index may lack them. */
  address?: string;
  body?: string;
}

/** A member deal on the home page. body, claim, category and website were added 18 Dec (never the offer code). */
export interface HomeDeal {
  id: string;
  title: string;
  business: string;
  discount: string;
  ends: string;
  url: string;
  image: string;
  category?: string;
  website?: string;
  body?: string;
  claim?: string;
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

export const SCREENS = ["now", "events", "directory", "deals", "news", "join", "more", "items"] as const;
export type ScreenName = (typeof SCREENS)[number];
