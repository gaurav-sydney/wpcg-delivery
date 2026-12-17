// The WPCG app's own agent tools (PWA experiment X1, not in the PRD).
// agent-manifest.json loads this module through "actions.module"; each name in "actions.agentTools" becomes a
// website_<name> tool. Reads use WPCG's own index (the same search the website assistant uses, copied in at build
// as site-search.js). Saved items and followed topics stay in this phone's storage. Nothing here writes to a website:
// partner sign-ups and enquiries go through the partner's own agent and window.
import { SiteSearch } from "./site-search.js";

/** Hosts a card may link to: the two staging sites and the two live sites. Any other link is dropped. */
export const CARD_HOSTS = [
  "darkorchid-swallow-433462.hostingersite.com",
  "staging.wentworthpointsportsclub.com.au",
  "wentworthpointcommunitygroup.com.au",
  "www.wentworthpointcommunitygroup.com.au",
  "wentworthpointsportsclub.com.au",
  "www.wentworthpointsportsclub.com.au",
];

export const SOURCES = ["WPCG", "WPSC"];
export const KINDS = ["event", "program", "deal", "news", "listing", "page", "receipt"];
const STAMP = /^\d{4}-\d{2}-\d{2}(T\d{2}:\d{2})?$/;
const SAVED = "wpcg-app:saved";
const TOPICS = "wpcg-app:topics";
const MAX_SAVED = 50;
const MAX_TOPICS = 20;

const ITEM_SCHEMA = {
  type: "object",
  additionalProperties: false,
  required: ["source", "kind", "title", "url"],
  properties: {
    source: { type: "string", enum: SOURCES, description: "Whose fact this is: WPCG or WPSC." },
    kind: { type: "string", enum: KINDS },
    title: { type: "string", minLength: 1, maxLength: 140 },
    url: { type: "string", minLength: 8, maxLength: 500, description: "The page link copied from a result." },
    when: { type: "string", maxLength: 120, description: "The date or time as the result words it." },
    start: { type: "string", maxLength: 16, description: "ISO start such as 2026-12-20T10:00, only when a result gives it." },
    end: { type: "string", maxLength: 16, description: "ISO end, only when a result gives it." },
    where: { type: "string", maxLength: 140 },
    detail: { type: "string", maxLength: 300 },
  },
};

export class AppActions {
  /** Storage, replaceable in tests. */
  static store = typeof localStorage !== "undefined" ? localStorage : null;

  static async registerActions(actions) {
    // The app sets the index address before the agent starts; this is the same default for safety.
    if (!globalThis.FX_AGENTIC_WPCG) {
      globalThis.FX_AGENTIC_WPCG = { contentUrl: new URL("../api/index", import.meta.url).href };
    }
    const snapshot = await SiteSearch.load();
    actions.register(AppActions.searchAction());
    actions.register(AppActions.recordsAction(Object.keys(snapshot.records || {})));
    actions.register(AppActions.showAction());
    actions.register(AppActions.saveAction());
    actions.register(AppActions.removeAction());
    actions.register(AppActions.savedAction());
    actions.register(AppActions.followAction());
    actions.register(AppActions.unfollowAction());
    actions.register(AppActions.calendarAction());
    actions.register(AppActions.shareAction());
  }

  static searchAction() {
    return {
      name: "search_community",
      description: "Search WPCG's own website index: pages, events, venues, local business listings, partner offers and news. Returns passages with page titles and URLs, the contact page and today's date. Every fact here is WPCG's.",
      effect: "read",
      inputSchema: {
        type: "object",
        additionalProperties: false,
        required: ["query"],
        properties: {
          query: { type: "string", minLength: 1, maxLength: 200 },
          limit: { type: "integer", minimum: 1, maximum: 10 },
        },
      },
      execute: (args) => SiteSearch.search(args),
    };
  }

  static recordsAction(collections) {
    return {
      name: "community_records",
      description: "List one collection from WPCG's index, such as events (when: upcoming, past or all), listings or partner_offers. Returns up to 40 records with links and today's date.",
      effect: "read",
      inputSchema: {
        type: "object",
        additionalProperties: false,
        required: ["collection"],
        properties: {
          collection: { type: "string", enum: collections.length ? collections : ["events"] },
          when: { type: "string", enum: ["upcoming", "past", "all"] },
        },
      },
      execute: (args) => SiteSearch.records(args),
    };
  }

  static showAction() {
    return {
      name: "show",
      description: "Show up to 8 results as cards on the visitor's screen, each labelled with its source (WPCG or WPSC) and linking to its page. Copy every field from tool results; leave out what a result does not give.",
      effect: "read",
      inputSchema: {
        type: "object",
        additionalProperties: false,
        required: ["items"],
        properties: {
          title: { type: "string", maxLength: 80, description: "A short heading for the cards." },
          items: { type: "array", minItems: 1, maxItems: 8, items: ITEM_SCHEMA },
        },
      },
      execute: (args) => AppActions.show(args.items, { title: args.title }),
    };
  }

  static saveAction() {
    return {
      name: "save_item",
      description: "Save one item to the visitor's Saved list on this phone. Nothing leaves the phone.",
      effect: "write",
      inputSchema: { type: "object", additionalProperties: false, required: ["item"], properties: { item: ITEM_SCHEMA } },
      execute: (args) => AppActions.save(args.item),
    };
  }

  static removeAction() {
    return {
      name: "remove_saved_item",
      description: "Remove a saved item, by its url, from the Saved list on this phone.",
      effect: "write",
      inputSchema: { type: "object", additionalProperties: false, required: ["url"], properties: { url: { type: "string", maxLength: 500 } } },
      execute: (args) => AppActions.remove(args.url),
    };
  }

  static savedAction() {
    return {
      name: "show_saved_items",
      description: "List the visitor's saved items and followed topics, and show the saved items as cards.",
      effect: "read",
      inputSchema: { type: "object", additionalProperties: false, properties: {} },
      execute: () => AppActions.showSaved(),
    };
  }

  static followAction() {
    return {
      name: "follow_topic",
      description: "Follow a topic, such as 'markets' or 'junior football', on this phone. The app offers followed topics as quick questions.",
      effect: "write",
      inputSchema: { type: "object", additionalProperties: false, required: ["topic"], properties: { topic: { type: "string", minLength: 2, maxLength: 40 } } },
      execute: (args) => AppActions.follow(args.topic),
    };
  }

  static unfollowAction() {
    return {
      name: "unfollow_topic",
      description: "Stop following a topic on this phone.",
      effect: "write",
      inputSchema: { type: "object", additionalProperties: false, required: ["topic"], properties: { topic: { type: "string", minLength: 1, maxLength: 40 } } },
      execute: (args) => AppActions.unfollow(args.topic),
    };
  }

  static calendarAction() {
    return {
      name: "add_to_calendar",
      description: "Show one event with its Add to calendar button for the visitor to tap. Needs start from a result.",
      effect: "read",
      inputSchema: { type: "object", additionalProperties: false, required: ["item"], properties: { item: ITEM_SCHEMA } },
      execute: (args) => {
        if (!args.item.start || !STAMP.test(args.item.start)) {
          return { ok: false, reason: "This item has no start date and time from its source, so it cannot go in a calendar." };
        }
        return AppActions.show([args.item], { title: "Add to your calendar", focus: "calendar" });
      },
    };
  }

  static shareAction() {
    return {
      name: "share_item",
      description: "Show one item with its Share button for the visitor to tap.",
      effect: "read",
      inputSchema: { type: "object", additionalProperties: false, required: ["item"], properties: { item: ITEM_SCHEMA } },
      execute: (args) => AppActions.show([args.item], { title: "Share", focus: "share" }),
    };
  }

  /**
   * Check one item before it reaches the screen: a known source and kind, a title, and a link on a known site.
   *
   * :return: {item} or {reason}.
   */
  static clean(raw) {
    if (!raw || typeof raw !== "object") return { reason: "not an item" };
    if (!SOURCES.includes(raw.source)) return { reason: "unknown source" };
    if (!KINDS.includes(raw.kind)) return { reason: "unknown kind" };
    const title = String(raw.title || "").trim().slice(0, 140);
    if (!title) return { reason: "no title" };
    let url;
    try {
      url = new URL(String(raw.url));
    } catch {
      return { reason: `"${title}" has no valid link` };
    }
    if (url.protocol !== "https:" || !CARD_HOSTS.includes(url.hostname) || url.username || url.password) {
      return { reason: `"${title}" links outside the WPCG and WPSC sites` };
    }
    const item = { source: raw.source, kind: raw.kind, title, url: url.href };
    for (const [key, max] of [["when", 120], ["where", 140], ["detail", 300]]) {
      const value = typeof raw[key] === "string" ? raw[key].trim().slice(0, max) : "";
      if (value) item[key] = value;
    }
    for (const key of ["start", "end"]) {
      if (typeof raw[key] === "string" && STAMP.test(raw[key])) item[key] = raw[key];
    }
    return { item };
  }

  static show(items, { title, focus } = {}) {
    const shown = [];
    const dropped = [];
    for (const raw of items || []) {
      const { item, reason } = AppActions.clean(raw);
      if (item) shown.push(item);
      else dropped.push(reason);
    }
    if (!shown.length) {
      return { ok: false, reason: `Nothing could be shown: ${dropped.join("; ")}.` };
    }
    AppActions.emit("wpcg-app:show", { title: title || "", items: shown, focus: focus || "" });
    return { ok: true, shown: shown.length, dropped: dropped.length ? dropped : undefined };
  }

  static read(key) {
    try {
      const value = JSON.parse(AppActions.store?.getItem(key) || "[]");
      return Array.isArray(value) ? value : [];
    } catch {
      return [];
    }
  }

  static write(key, value) {
    if (!AppActions.store) return false;
    try {
      AppActions.store.setItem(key, JSON.stringify(value));
    } catch {
      return false;
    }
    AppActions.emit("wpcg-app:changed", {});
    return true;
  }

  static save(raw) {
    const { item, reason } = AppActions.clean(raw);
    if (!item) return { ok: false, reason };
    const saved = AppActions.read(SAVED).filter((s) => s.url !== item.url);
    saved.unshift({ ...item, savedAt: new Date().toISOString() });
    if (!AppActions.write(SAVED, saved.slice(0, MAX_SAVED))) return { ok: false, reason: "This phone's storage is not available." };
    return { ok: true, saved: item.title, count: Math.min(saved.length, MAX_SAVED) };
  }

  static remove(url) {
    const saved = AppActions.read(SAVED);
    const left = saved.filter((s) => s.url !== url);
    if (left.length === saved.length) return { ok: false, reason: "No saved item has that link." };
    AppActions.write(SAVED, left);
    return { ok: true, count: left.length };
  }

  static showSaved() {
    const saved = AppActions.read(SAVED);
    const topics = AppActions.read(TOPICS);
    if (saved.length) AppActions.emit("wpcg-app:show", { title: "Saved", items: saved.slice(0, 8), focus: "" });
    return { ok: true, count: saved.length, items: saved.map(({ source, kind, title, when, url }) => ({ source, kind, title, when, url })), topics };
  }

  static follow(topic) {
    const name = String(topic).trim().toLowerCase();
    const topics = AppActions.read(TOPICS).filter((t) => t !== name);
    topics.unshift(name);
    if (!AppActions.write(TOPICS, topics.slice(0, MAX_TOPICS))) return { ok: false, reason: "This phone's storage is not available." };
    return { ok: true, topics: topics.slice(0, MAX_TOPICS) };
  }

  static unfollow(topic) {
    const name = String(topic).trim().toLowerCase();
    const topics = AppActions.read(TOPICS);
    if (!topics.includes(name)) return { ok: false, reason: "That topic is not followed." };
    const left = topics.filter((t) => t !== name);
    AppActions.write(TOPICS, left);
    return { ok: true, topics: left };
  }

  static emit(name, detail) {
    if (typeof document !== "undefined") document.dispatchEvent(new CustomEvent(name, { detail }));
  }
}

export const registerActions = AppActions.registerActions;
