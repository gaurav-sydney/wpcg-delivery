// The 15-minute build: read the site's public indexes, and when they (or Sydney's date) changed,
// write one KV entry per screen plus the filtered index for Ask, all with the same revision.
import pack from "./pack";
import { publicIndex } from "./privacy";
import { SCREEN_FUNCTIONS } from "./screens";
import { sydneyDate } from "./sydney";
import { SCREENS, type BuildMeta, type PartnerIndex, type SiteIndex } from "./types";

export interface Env {
  SCREENS: KVNamespace;
  ASSETS?: Fetcher;
  /** Overrides for local runs against a test file; production reads the pack's addresses. */
  INDEX_URL?: string;
  PARTNER_URL?: string;
  /** Local runs only: pin "now" (an ISO time) so screens match a fixed test file. */
  NOW?: string;
}

/** Bump when a screen function changes shape, so the next run rebuilds even if the site did not change. */
export const SHAPE = "x0-1";

const HEADERS = { accept: "application/json", "user-agent": "wpcg-app/x0 (WPCG PWA experiment; read-only)" };

export class IndexShapeError extends Error {}

/** The site index, checked for the parts the screens need (gap G3). */
export function checkIndex(value: unknown): SiteIndex {
  const index = value as SiteIndex;
  if (!index || typeof index !== "object" || !Array.isArray(index.pages) || !index.records || typeof index.records !== "object") {
    throw new IndexShapeError("The site index has no pages or records block.");
  }
  return index;
}

async function getJson(url: string): Promise<unknown> {
  const response = await fetch(url, { headers: HEADERS });
  if (!response.ok) {
    throw new Error(`${url} answered HTTP ${response.status}.`);
  }
  return response.json();
}

async function hash(text: string): Promise<string> {
  const digest = await crypto.subtle.digest("SHA-256", new TextEncoder().encode(text));
  return [...new Uint8Array(digest)].slice(0, 8).map((b) => b.toString(16).padStart(2, "0")).join("");
}

/** Every screen and the Ask index for one pair of indexes and one Sydney date. Pure apart from hashing. */
export async function render(raw: SiteIndex, partner: PartnerIndex | null, now: Date) {
  const index = publicIndex(raw);
  const today = sydneyDate(now);
  const rev = await hash([SHAPE, raw.fetchedAt ?? "", partner?.generated ?? "", today].join("|"));
  const screens = Object.fromEntries(SCREENS.map((name) => [name, SCREEN_FUNCTIONS[name]({ index, partner, today })]));
  const meta: BuildMeta = {
    rev,
    builtAt: now.toISOString(),
    sourceBuilt: raw.fetchedAt ?? "",
    partnerBuilt: partner?.generated ?? "",
    today,
    counts: Object.fromEntries(Object.entries(raw.records).map(([k, rows]) => [k, rows.length])),
  };
  meta.counts.pages = raw.pages.length;
  meta.counts.partner_news = partner?.collections?.news?.length ?? 0;
  return { rev, index, screens, meta };
}

export type Rendered = Awaited<ReturnType<typeof render>>;

/**
 * Fetch both indexes and write the screens when something changed.
 *
 * :return: What was rendered and whether KV was written.
 */
export async function build(env: Env, options: { force?: boolean } = {}): Promise<{ written: boolean; rendered: Rendered }> {
  const now = env.NOW ? new Date(env.NOW) : new Date();
  const raw = checkIndex(await getJson(env.INDEX_URL || pack.site + pack.indexPath));
  // The partner index only adds news; the app works without it.
  const partner = (await getJson(env.PARTNER_URL || pack.site + pack.partnerIndexPath).catch(() => null)) as PartnerIndex | null;
  const rendered = await render(raw, partner, now);
  const previous = (await env.SCREENS.get("meta", "json")) as BuildMeta | null;
  if (!options.force && previous?.rev === rendered.rev) {
    return { written: false, rendered };
  }
  const metadata = { rev: rendered.rev };
  await Promise.all([
    ...SCREENS.map((name) => env.SCREENS.put(`screen:${name}`, JSON.stringify(rendered.screens[name]), { metadata })),
    env.SCREENS.put("index", JSON.stringify(rendered.index), { metadata }),
  ]);
  // Written last, so a reader never sees a revision whose screens are not all there yet.
  await env.SCREENS.put("meta", JSON.stringify(rendered.meta), { metadata });
  return { written: true, rendered };
}
