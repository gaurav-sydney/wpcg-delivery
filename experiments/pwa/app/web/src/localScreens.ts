// The WordPress binding of the template's screen source. On Hostinger there is no Worker, so the site writes one
// filtered index every 15 minutes (the wpcg-app must-use plugin) and the phone builds each screen from it with the
// same pure screen functions the Worker uses. Ask already downloads that index, so this costs no extra download,
// and there is one copy of the screen code, not a second one in PHP.
//
// It plugs into the template's screen client as its `fetcher`: requests for /api/screens/<name>?rev= are answered
// here with the template's envelope, or { unchanged } when the phone's copy is current; anything else goes to the
// network. The revision is the index's ETag plus Sydney's date plus the screen code's shape, so a new day or a
// changed screen function redraws even when the site did not change.
import { SCREEN_FUNCTIONS } from "../../worker/src/screens/index.ts";
import { sydneyDate } from "../../worker/src/sydney.ts";
import { SHAPE } from "../../worker/src/wpcg.ts";
import type { HomePicks, PartnerIndex, ScreenName, SiteIndex } from "../../worker/src/types.ts";

/** What the site serves at api/index: the filtered site index, with the partner's news beside it. */
export type ServedIndex = SiteIndex & { partner?: PartnerIndex | null; home?: HomePicks | null };

export interface LocalScreensOptions {
  /** Where the filtered index is served (/app/api/index). */
  indexUrl: string;
  fetcher?: typeof fetch;
  now?: () => Date;
  /** The index is asked for again after this long (it is revalidated by ETag, so usually a 304). */
  reuseMs?: number;
}

const json = (body: unknown, status = 200) => new Response(JSON.stringify(body), { status, headers: { "content-type": "application/json" } });

export function localScreens(o: LocalScreensOptions): typeof fetch {
  const net = o.fetcher ?? ((...a: Parameters<typeof fetch>) => fetch(...a));
  const now = o.now ?? (() => new Date());
  const reuse = o.reuseMs ?? 3000;
  let held: { at: number; got: Promise<{ rev: string; index: ServedIndex }> } | null = null;

  function load() {
    if (held && Date.now() - held.at < reuse) return held.got;
    const got = net(o.indexUrl, { cache: "no-cache", headers: { accept: "application/json" } }).then(async (res) => {
      if (!res.ok) throw new Error(`HTTP ${res.status}`);
      const body = (await res.json()) as ServedIndex;
      const rev = (res.headers.get("etag") || body.fetchedAt || "").replace(/^W\//, "").replace(/"/g, "");
      return { rev, index: body };
    });
    held = { at: Date.now(), got };
    got.catch(() => (held = null));
    return got;
  }

  return (async (input: RequestInfo | URL, init?: RequestInit) => {
    const url = new URL(typeof input === "string" ? input : input instanceof URL ? input.href : input.url, "http://local");
    const m = url.pathname.match(/\/api\/screens\/([a-z_]+)$/);
    if (!m) return net(input, init);
    const name = m[1] as ScreenName;
    const draw = SCREEN_FUNCTIONS[name];
    if (!draw) return json({ error: "No such screen." }, 404);
    const { rev: indexRev, index } = await load();
    const today = sydneyDate(now());
    const rev = `${indexRev}.${today}.${SHAPE}`;
    if (url.searchParams.get("rev") === rev) return json({ unchanged: true, rev });
    const data = draw({ index, partner: index.partner ?? null, today, home: index.home ?? null });
    return json({ screen: name, rev, data, builtAt: index.fetchedAt });
  }) as typeof fetch;
}
