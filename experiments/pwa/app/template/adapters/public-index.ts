// Read-only data port over public JSON indexes (generalised from wpcg-delivery experiments/pwa/app/worker/src/build.ts,
// draft PR 2): a scheduled run reads the site's public indexes, passes them through the pack's privacy fence, builds
// every screen with the pack's pure screen functions and keeps each in KV with its own revision. Opening a screen is
// one KV read. Nothing is written to the site, no secret is needed, and `apply` is absent, so the Worker answers 405.
//
// For WPCG the indexes are the website assistant's site-content.json (fx-agentic-wpcg) and the partner index
// (agentify/v1/index); both URLs and every field allowlist live in the WPCG pack, not here.

import type { Caller, DataPort, ScreenAnswer } from "../src/contracts.ts";
import { revisionOf } from "../src/contracts.ts";
import { kvTiming } from "../src/server/budget.ts";
import type { SubscriptionStore } from "../src/server/push.ts";
import type { PushTarget } from "../src/server/webpush.ts";

export interface PublicIndexConfig<I> {
  id: string;
  kv: KVNamespace;
  /** Index name -> URL. `required` indexes must load; others may fail and arrive as null. */
  sources: Record<string, { url: string; required?: boolean }>;
  /** The privacy fence: raw indexes in, the only data screens may see out. Pure. */
  filter: (raw: Record<string, unknown | null>) => I;
  /** One pure function per screen: filtered input and today's date (YYYY-MM-DD in the pack's zone) -> screen JSON. */
  screens: Record<string, (input: I, today: string) => unknown>;
  /** Today's date in the pack's time zone. */
  today: (now: Date) => string;
  /** Bump when a screen function changes shape, so the next run rebuilds even if the site did not change. */
  shape: string;
  /** Sent with every fetch; say who reads and that it only reads. */
  userAgent: string;
  fetcher?: typeof fetch;
  /** Local runs only: pin "now". */
  now?: () => Date;
}

export interface BuildMeta {
  rev: string;
  builtAt: string;
  today: string;
  screens: Record<string, string>;
}

const PREFIX = "screen:";

export function publicIndexPort<I>(config: PublicIndexConfig<I>): DataPort & { build(force?: boolean): Promise<{ written: boolean; meta: BuildMeta }>; timing(): string } {
  const fetcher = config.fetcher ?? fetch;
  let reads = 0;

  async function getJson(url: string): Promise<unknown> {
    const res = await fetcher(url, { headers: { accept: "application/json", "user-agent": config.userAgent } });
    if (!res.ok) throw new Error(`${url} answered HTTP ${res.status}.`);
    return res.json();
  }

  /** Pure apart from fetching: every screen for the current indexes and date. */
  async function render(now: Date) {
    const raw: Record<string, unknown | null> = {};
    for (const [name, src] of Object.entries(config.sources)) {
      raw[name] = src.required ? await getJson(src.url) : await getJson(src.url).catch(() => null);
    }
    const input = config.filter(raw);
    const today = config.today(now);
    const screens: Record<string, string> = {};
    for (const [name, fn] of Object.entries(config.screens)) screens[name] = JSON.stringify(fn(input, today));
    const revs = Object.fromEntries(Object.entries(screens).map(([n, text]) => [n, revisionOf(`${config.shape}|${text}`)]));
    const meta: BuildMeta = { rev: revisionOf(JSON.stringify(revs)), builtAt: now.toISOString(), today, screens: revs };
    return { screens, meta };
  }

  async function build(force = false): Promise<{ written: boolean; meta: BuildMeta }> {
    const { screens, meta } = await render(config.now?.() ?? new Date());
    const previous = (await config.kv.get("meta", "json")) as BuildMeta | null;
    if (!force && previous?.rev === meta.rev) return { written: false, meta };
    await Promise.all(Object.entries(screens).map(([name, text]) => config.kv.put(PREFIX + name, text, { metadata: { rev: meta.screens[name], builtAt: meta.builtAt } })));
    // Written last, so a reader never sees a revision whose screens are not all there yet.
    await config.kv.put("meta", JSON.stringify(meta));
    return { written: true, meta };
  }

  return {
    id: config.id,
    screens: Object.keys(config.screens),
    build,
    timing: () => kvTiming(reads),
    refresh: async () => {
      await build();
    },
    async screen(name: string, _caller: Caller, have?: string): Promise<ScreenAnswer> {
      if (!Object.prototype.hasOwnProperty.call(config.screens, name)) throw new Error("No such screen.");
      reads += 1;
      const { value, metadata } = await config.kv.getWithMetadata<{ rev: string; builtAt?: string }>(PREFIX + name);
      if (value !== null && metadata?.rev) {
        if (have === metadata.rev) return { unchanged: true, rev: have };
        return { envelope: { screen: name, rev: metadata.rev, data: JSON.parse(value), ...(metadata.builtAt ? { builtAt: metadata.builtAt } : {}) } };
      }
      // First visit before any scheduled run: build once and answer from that.
      const { meta } = await build(true);
      const text = await config.kv.get(PREFIX + name);
      reads += 1;
      return { envelope: { screen: name, rev: meta.screens[name]!, data: JSON.parse(text ?? "null"), builtAt: meta.builtAt } };
    },
  };
}

/** Push devices for a public app with no sign-in: one KV entry per device. The scope is the app, not a person. */
export function kvSubscriptions(kv: KVNamespace): SubscriptionStore {
  const keyOf = (endpoint: string) => `push:${revisionOf(endpoint)}`;
  return {
    async put(_caller, target) {
      await kv.put(keyOf(target.endpoint), JSON.stringify(target));
    },
    async remove(endpoint) {
      await kv.delete(keyOf(endpoint));
    },
    async list() {
      const out: PushTarget[] = [];
      let cursor: string | undefined;
      do {
        const page = await kv.list({ prefix: "push:", ...(cursor ? { cursor } : {}) });
        for (const k of page.keys) {
          const v = (await kv.get(k.name, "json")) as PushTarget | null;
          if (v) out.push(v);
        }
        cursor = page.list_complete ? undefined : page.cursor;
      } while (cursor);
      return out;
    },
  };
}
