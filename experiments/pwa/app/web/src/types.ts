// The screen shapes the Worker builds (worker/src/screens). Kept as types only, so the app bundle has no Worker code.
export type { EventCard, ListingCard, NewsItem, OfferCard } from "../../worker/src/screens/cards";
import type { EventCard, ListingCard, NewsItem, OfferCard } from "../../worker/src/screens/cards";

export type PageLink = { title: string; url: string } | null;
export type PageLine = { title: string; url: string; line: string } | null;

export type { NowStat, NowTile } from "../../worker/src/screens/index";
import type { NowStat, NowTile } from "../../worker/src/screens/index";
export interface NowScreen {
  from: "home" | "index";
  stats: NowStat[];
  events: NowTile[];
  classes: NowTile[];
  deals: NowTile[];
  featured: NowTile[];
  news: NowTile[];
  newsletter: { title: string; url: string; image: string; archive: string } | null;
  join: PageLine;
}
export interface EventsScreen { upcoming: EventCard[]; past: EventCard[]; categories: string[]; page: PageLink }
export interface DirectoryScreen { featuredOnly?: boolean; listings: ListingCard[]; categories: { name: string; count: number }[]; areas: string[]; page: PageLink }
export interface DealsScreen { current: OfferCard[]; page: PageLink }
export interface NewsScreen { items: NewsItem[]; page: PageLink }
export interface JoinScreen { plans: { id: string; name: string; priceLabel: string; period: string; checkoutUrl: string }[]; perks: string[]; page: PageLine }
export interface MoreScreen { getInvolved: { label: string; blurb: string; url: string }[]; about: PageLine; contact: PageLink; site: string }
export type { ItemView } from "../../worker/src/screens/items";
import type { ItemView } from "../../worker/src/screens/items";
export interface ItemsScreen { items: ItemView[] }
