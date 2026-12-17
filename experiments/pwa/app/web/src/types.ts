// The screen shapes the Worker builds (worker/src/screens). Kept as types only, so the app bundle has no Worker code.
export type { EventCard, ListingCard, NewsItem, OfferCard } from "../../worker/src/screens/cards";
import type { EventCard, ListingCard, NewsItem, OfferCard } from "../../worker/src/screens/cards";

export type PageLink = { title: string; url: string } | null;
export type PageLine = { title: string; url: string; line: string } | null;

export interface NowScreen { events: EventCard[]; deal: OfferCard | null; news: NewsItem[]; join: PageLine }
export interface EventsScreen { upcoming: EventCard[]; past: EventCard[]; categories: string[]; page: PageLink }
export interface DirectoryScreen { listings: ListingCard[]; categories: { name: string; count: number }[]; areas: string[]; page: PageLink }
export interface DealsScreen { current: OfferCard[]; page: PageLink }
export interface NewsScreen { items: NewsItem[]; page: PageLink }
export interface JoinScreen { plans: { id: string; name: string; priceLabel: string; period: string; checkoutUrl: string }[]; perks: string[]; page: PageLine }
export interface MoreScreen { getInvolved: { label: string; blurb: string; url: string }[]; about: PageLine; contact: PageLink; site: string }
