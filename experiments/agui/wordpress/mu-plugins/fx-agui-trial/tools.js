// WPCG's tools and instructions for the browser agent. Every tool reads the community website's own index (the one
// the WPCG chatbot already uses); nothing here writes. Cards are the chatbot's own component set (components.js),
// and every form or page the agent wants to open waits for the visitor's yes (request_action, a confirm interrupt).

export const ACTIONS = {
  join: { message: "Open the WPCG membership options so you can join?", reason: "open_join_form" },
  newsletter: { message: "Open the WPCG newsletter sign-up?", reason: "open_newsletter_form" },
  volunteer: { message: "Open the WPCG volunteer form?", reason: "open_volunteer_form" },
  offer_class: { message: "Open the WPCG form to offer a class or activity?", reason: "open_contribute_form" },
  submit_deal: { message: "Open the WPCG form to share a business deal?", reason: "open_contribute_form" },
  list_business: { message: "Open the WPCG form to list your business?", reason: "open_listing_form" },
  enquiry: { message: "Open a form to send WPCG an enquiry?", reason: "open_enquiry_form" },
  open_page: { message: "Open this page on the WPCG website?", reason: "open_page" },
};

const CARD_TYPES = ["event_card", "listing_card"];

/** What a surface shows while a tool runs ("Checking this week's events"). Same words on every surface. */
export function toolLabel(name, args = {}) {
  const q = args && typeof args.query === "string" ? args.query.slice(0, 60) : "";
  switch (name) {
    case "search_site": return q ? `Searching the WPCG website for "${q}"` : "Searching the WPCG website";
    case "list_events": return args.when === "this_week" ? "Checking this week's events" : args.when === "past" ? "Checking recent events" : "Checking upcoming events";
    case "find_businesses": return q ? `Looking up local businesses: ${q}` : "Looking up local businesses";
    case "list_deals": return "Checking member deals";
    case "membership_plans": return "Checking membership plans";
    case "show_cards": return "Preparing cards";
    case "request_action": return "Asking you first";
    default: return "Working";
  }
}

const pick = (row, keys) => Object.fromEntries(keys.filter((k) => row && row[k] !== undefined && row[k] !== "").map((k) => [k, k === "summary" ? String(row[k]).slice(0, 180) : row[k]]));
const EVENT_KEYS = ["id", "name", "url", "start", "end", "venue", "cost", "categories", "summary"];
const LISTING_KEYS = ["id", "name", "url", "category", "area", "tags", "summary"];

/**
 * The WPCG tool set.
 *
 * :param data: { SiteSearch (site-actions.js, with its snapshot loaded), components (components.js), componentCtx,
 *   today: "YYYY-MM-DD" }.
 */
export function wpcgTools(data) {
  const { SiteSearch, components, componentCtx } = data;
  const cardSchema = components.replyTool(CARD_TYPES, {}).function.parameters.properties.components;
  const definitions = [
    fn("search_site", "Search the WPCG website's pages, events, businesses, deals and news. Use for any question the other tools don't cover.",
      { query: { type: "string", description: "A few keywords" } }, ["query"]),
    fn("list_events", "List WPCG community events. this_week: the next 7 days; upcoming: from today; past: the most recent past events.",
      { when: { type: "string", enum: ["this_week", "upcoming", "past"] }, query: { type: "string", description: "Optional words to narrow the list, like market or kids" } }, ["when"]),
    fn("find_businesses", "Find local businesses and services in the WPCG directory.", { query: { type: "string", description: "What the visitor needs, like painter or cafe" } }, ["query"]),
    fn("list_deals", "List the current partner offers (member deals).", {}, []),
    fn("membership_plans", "The WPCG membership plans and prices.", {}, []),
    fn("show_cards", "Show events or businesses as cards in the chat. Use ids from tool results only, at most 4 cards.",
      { cards: { ...cardSchema, maxItems: 4 } }, ["cards"]),
    fn("request_action", "Ask the visitor before opening a form or a page for them: joining WPCG, the newsletter, volunteering, offering a class, sharing a deal, listing a business, sending an enquiry, or opening a page (url from tool results). The app shows a Yes / Not now card and you get the answer as this tool's result.",
      { action: { type: "string", enum: Object.keys(ACTIONS) }, url: { type: "string", description: "Only for open_page: a URL from tool results" }, why: { type: "string", description: "One short sentence the visitor sees" } }, ["action"]),
  ];

  const records = () => componentCtx.records || {};
  const today = () => data.today || SiteSearch.today();
  const match = (row, words) => !words.length || words.some((w) => JSON.stringify(row).toLowerCase().includes(w));
  const wordsOf = (q) => String(q || "").toLowerCase().split(/[^a-z0-9]+/).filter((w) => w.length > 2);

  async function run(name, args, state) {
    if (name === "search_site") {
      const out = await SiteSearch.search({ query: String(args.query || ""), limit: 5 });
      return { result: { found: out.found, today: today(), results: out.results.map((r) => ({ title: r.title, url: r.url, kind: r.kind, excerpt: r.excerpt.slice(0, 400) })) } };
    }
    if (name === "list_events") {
      const all = records().events || [];
      let rows;
      if (args.when === "past") {
        rows = SiteSearch.pastEvents(all);
      } else {
        rows = SiteSearch.upcomingEvents(all);
        if (args.when === "this_week") {
          const [y, m, d] = today().split("-").map(Number);
          const last = new Date(Date.UTC(y, m - 1, d + 7)).toISOString().slice(0, 10);
          rows = rows.filter((r) => String(r.start).slice(0, 10) <= last);
        }
      }
      const words = wordsOf(args.query);
      rows = rows.filter((r) => match(r, words)).slice(0, 8);
      return { result: { today: today(), when: args.when, count: rows.length, events: rows.map((r) => pick(r, EVENT_KEYS)) } };
    }
    if (name === "find_businesses") {
      const words = wordsOf(args.query);
      const scored = (records().listings || []).map((r) => ({ r, n: words.filter((w) => JSON.stringify(pick(r, LISTING_KEYS)).toLowerCase().includes(w)).length })).filter((x) => x.n > 0);
      scored.sort((a, b) => b.n - a.n);
      let rows = scored.slice(0, 6).map((x) => pick(x.r, LISTING_KEYS));
      if (!rows.length) {
        const out = await SiteSearch.search({ query: String(args.query || ""), limit: 5 });
        rows = out.results.filter((r) => /directory|listing/i.test(`${r.kind} ${r.url}`)).map((r) => ({ name: r.title, url: r.url, summary: r.excerpt.slice(0, 180) }));
      }
      return { result: { count: rows.length, businesses: rows } };
    }
    if (name === "list_deals") {
      // The app's home-page deals when the index has them (as the app's Deals screen), else the index's current offers.
      const home = (componentCtx.home && componentCtx.home.deals) || [];
      const deals = home.length
        ? home.map((d) => ({ id: d.id, name: d.title, url: d.url, business: d.business, offer: d.title, discount: d.discount, ends: String(d.ends || "").slice(0, 10) }))
        : (records().partner_offers || [])
          .filter((r) => r.status !== "ended" && (!r.ends || String(r.ends).slice(0, 10) >= today()))
          .map((r) => pick(r, ["id", "name", "url", "business", "offer", "discount", "ends", "status"]));
      return { result: { today: today(), deals } };
    }
    if (name === "membership_plans") {
      return { result: { plans: (records().plans || []).map((r) => pick(r, ["id", "label", "name", "price_label", "period", "who", "url"])) } };
    }
    if (name === "show_cards") {
      const { specs, dropped } = components.validateAll((args.cards || []).slice(0, 4), { ...componentCtx, enabled: CARD_TYPES });
      const shown = specs.map((s) => ({ type: s.type, id: s.props.id, name: s.record && s.record.name, url: s.record && s.record.url }));
      return { result: { shown: shown.length, dropped }, delta: [{ op: "replace", path: "/shown", value: shown }], state: { ...state, shown } };
    }
    return { result: { ok: false, error: `No tool called ${name}.` } };
  }

  return {
    definitions,
    run,
    confirm: new Set(["request_action"]),
    interrupt(name, args) {
      const a = ACTIONS[args.action] || ACTIONS.open_page;
      return { reason: a.reason, message: a.message };
    },
  };
}

function fn(name, description, properties, required) {
  return { type: "function", function: { name, description, parameters: { type: "object", properties, required } } };
}

/** The agent's instructions for this run, from the shared state (surface, what the visitor has open, cards shown). */
export function wpcgInstructions(state, today) {
  const surface = state.surface === "app" ? "the WPCG phone app" : "the WPCG website's chat";
  const focus = state.focus && state.focus.title ? `The visitor has this open right now: "${state.focus.title}" (${state.focus.kind || "page"}, ${state.focus.url}). "This", "it" or "this event" means that, unless they say otherwise.` : "The visitor has no particular page open.";
  const shown = (state.shown || []).length ? `Cards already shown: ${state.shown.map((s) => s.name).filter(Boolean).join("; ")}.` : "";
  return [
    `You are the Wentworth Point Community Group (WPCG) agent, answering in ${surface}. Today is ${today}.`,
    focus,
    shown,
    "Scope: WPCG events, local businesses in its directory, member deals, community news, membership, the newsletter and getting involved.",
    "How to work:",
    "- Look things up with the tools before you answer. Never invent names, prices, dates, times, venues, discounts or contact details.",
    "- Show events and businesses as cards with show_cards, using ids from tool results. Don't list in text what the cards show.",
    "- Before opening any form or page for the visitor (joining, newsletter, volunteering, offering a class, sharing a deal, listing a business, an enquiry), call request_action and wait for the answer. Never say a form was opened unless the result says approved.",
    "- Compare dates with today. Never call a past event upcoming.",
    "- Reply in plain sentences, at most about 80 words. No URLs, ids, markdown or HTML: links and cards are shown separately.",
    "- Outside the scope, say in one friendly sentence what you can help with.",
  ].filter(Boolean).join("\n");
}
