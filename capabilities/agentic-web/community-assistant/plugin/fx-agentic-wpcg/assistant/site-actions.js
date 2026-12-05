// WPCG Assistant read actions over site-content.json, the community website's search index.
// Built from the agentify-website "content snapshot" template (templates/content-actions.js),
// with passage-level BM25 ranking, structured records and a Contact-page fallback.
// The WordPress plugin fx-agentic-wpcg writes the index and rebuilds it when content changes.
// Every action is a read: nothing here changes the site.

/**
 * Words that carry no meaning for search.
 */
const STOPWORDS = new Set(("a an and are as at be by can do does for from has have how i if in is it its me my of on or " +
  "our so that the their there this to us was we what when where which who why will with you your about any " +
  "get got there's tell please wpcg wentworth point community group much many need want know like would could " +
  "should also just some").split(" "));

/**
 * Community words a visitor uses for the same thing.
 */
const SYNONYMS = {
  cost: ["price", "fee", "ticket"], price: ["cost", "fee"], fee: ["price", "cost"], free: ["cost"],
  event: ["festival", "market", "workshop", "meetup"], events: ["event"], happening: ["event"], festival: ["event"],
  market: ["event", "stall"], workshop: ["event", "class"], class: ["workshop", "course"], meetup: ["event"],
  ticket: ["event", "rsvp", "register"], rsvp: ["ticket", "register"],
  business: ["listing", "directory", "service"], businesses: ["listing", "directory"], service: ["listing", "directory"],
  shop: ["listing", "retail"], shops: ["listing", "retail"], local: ["directory", "listing"], directory: ["listing"],
  tradie: ["trade", "listing", "service"], trades: ["trade", "listing"], plumber: ["plumbing"], plumbing: ["plumber"],
  painter: ["painting"], painting: ["painter"], electrician: ["electrical"], cleaner: ["cleaning"], cleaning: ["cleaner"],
  restaurant: ["food", "dining", "cafe"], cafe: ["food", "dining", "coffee"], food: ["dining", "restaurant", "cafe"], eat: ["food", "dining"],
  doctor: ["health", "medical", "gp"], gp: ["doctor", "medical", "health"], dentist: ["dental", "health"], gym: ["fitness", "health"],
  deal: ["offer", "discount"], deals: ["offer", "discount"], discount: ["offer", "deal"], offer: ["deal", "discount"], coupon: ["offer", "discount", "code"],
  partner: ["offer", "sponsor"], sponsor: ["partner"], news: ["post", "update"], update: ["news"], newsletter: ["news", "subscribe"],
  join: ["membership", "member", "sign"], member: ["membership", "join"], membership: ["join", "member"], subscribe: ["newsletter"],
  volunteer: ["help", "join"], donate: ["donation", "fundraiser"], donation: ["donate", "fundraiser"], fundraiser: ["donation"],
  contact: ["email", "phone"], kid: ["family", "children"], kids: ["family", "children"], children: ["family", "kid"],
  bus: ["transport", "ferry", "getting"], ferry: ["transport", "getting"], train: ["transport", "getting"],
  school: ["education", "family"], childcare: ["education", "family"],
};

/**
 * Pages about legal terms rank lower unless the visitor asks about them.
 */
const LEGAL_PAGE = /privacy|terms-and-conditions|refund-policy/;
const LEGAL_QUERY = /privacy|terms|condition|refund|policy|legal|data/i;

/**
 * Readable names for each record collection.
 */
const COLLECTION_LABELS = {
  events: "Event", venues: "Venue", listings: "Directory listing", partner_offers: "Partner offer",
  event_categories: "Event category", listing_categories: "Directory category", news_categories: "News category",
};

const PASSAGE_CHARS = 700;
const EXCERPT_CHARS = 600;
const MIN_COVERAGE = 0.5;

/**
 * Answers visitor questions from the community website's own content.
 */
export class SiteSearch {
  static snapshot = null;
  static index = null;
  static now = () => new Date();

  /**
   * Register the read actions with the runtime.
   *
   * :param actions: The runtime registry facade with a register(definition) method.
   */
  static async registerActions(actions) {
    const snapshot = await SiteSearch.load();
    actions.register(SiteSearch.searchAction());
    actions.register(SiteSearch.recordsAction(Object.keys(snapshot.records || {})));
  }

  /**
   * Use a snapshot already in memory (tests under Node).
   *
   * :param snapshot: The parsed site-content.json.
   */
  static useSnapshot(snapshot) {
    SiteSearch.snapshot = Promise.resolve(snapshot);
    SiteSearch.index = null;
  }

  /**
   * Load the index once and reuse it.
   *
   * :return: A promise for the parsed site-content.json.
   */
  static load() {
    if (!SiteSearch.snapshot) {
      SiteSearch.snapshot = SiteSearch.fetchSnapshot();
    }
    return SiteSearch.snapshot;
  }

  /**
   * Fetch the index from the address the plugin printed, or the default uploads path.
   *
   * :return: The parsed snapshot.
   * :raises Error: When the index cannot be loaded.
   */
  static async fetchSnapshot() {
    const configured = globalThis.FX_AGENTIC_WPCG && globalThis.FX_AGENTIC_WPCG.contentUrl;
    const origin = typeof location !== "undefined" ? location.origin : "http://localhost:8080";
    const url = configured || new URL("/wp-content/uploads/fx-agentic-wpcg/site-content.json", origin).href;
    const response = await fetch(url, { credentials: "omit" });
    if (!response.ok) {
      throw new Error(`The website index is unavailable: HTTP ${response.status}.`);
    }
    return response.json();
  }

  /**
   * Describe the search action.
   *
   * :return: The action definition.
   */
  static searchAction() {
    return {
      name: "search_site_content",
      description: "Search the Wentworth Point Community Group website: every public page plus events, venues, local business and service directory listings, partner offers and news. Call it first for any question about the community group or the local area. Returns the best matching passages, each with its page title and URL, plus the Contact page, today's date and the index date. found is false when nothing on the website matches.",
      effect: "read",
      inputSchema: {
        type: "object",
        additionalProperties: false,
        required: ["query"],
        properties: {
          query: {
            type: "string",
            minLength: 1,
            maxLength: 200,
            description: "Key words from the visitor's question, such as \"painter\" or \"markets this weekend\".",
          },
          limit: {
            type: "integer",
            minimum: 1,
            maximum: 8,
            description: "How many passages to return. Leave out for 5.",
          },
        },
      },
      execute: SiteSearch.search,
    };
  }

  /**
   * Describe the records action.
   *
   * :param collections: The record collection names in the index.
   * :return: The action definition.
   */
  static recordsAction(collections) {
    return {
      name: "get_site_records",
      description: "List structured records from the community website, for questions that need a whole list or exact values: events (start, end, venue, organiser, cost, categories), venues (address), directory listings (category, area, website), partner offers (business, offer, discount, dates, status) and the event, directory and news categories. For events, when picks upcoming or recent ones. Each record has the URL of the page that shows it.",
      effect: "read",
      inputSchema: {
        type: "object",
        additionalProperties: false,
        required: ["collection"],
        properties: {
          collection: {
            type: "string",
            enum: collections.length ? collections : ["none"],
            description: "Which collection to list.",
          },
          id: {
            type: "string",
            maxLength: 40,
            description: "One record id from an earlier result. Leave out for the whole collection.",
          },
          when: {
            type: "string",
            enum: ["upcoming", "recent", "all"],
            description: "Events only: upcoming (ending today or later, soonest first), recent (already over, newest first) or all. Leave out for all.",
          },
        },
      },
      execute: SiteSearch.records,
    };
  }

  /**
   * Find the passages that best match the query.
   *
   * :param args: The validated arguments with query and optional limit.
   * :return: The matching passages with links, the contact page and the dates.
   */
  static async search(args) {
    const snapshot = await SiteSearch.load();
    const index = SiteSearch.buildIndex(snapshot);
    const terms = SiteSearch.expand(SiteSearch.tokens(args.query));
    const own = terms.filter((entry) => entry.weight === 1).map((entry) => entry.term);
    const scored = [];
    for (const passage of index.passages) {
      // A passage must contain at least half of the visitor's own words (synonyms aside), so
      // one stray word such as "park" in "parking" does not count as an answer.
      // With one or two words, every word must match: "weather tomorrow" must not find "weather" alone.
      // With one or two words, a part match counts only when a matched word is in the page title:
      // "winter season" may find "2026 Winter Season", but "weather tomorrow" must not find "weather" in passing.
      const share = SiteSearch.coverage(passage, own);
      if (share < MIN_COVERAGE || (own.length <= 2 && share < 1 && !own.some((term) => passage.titleTerms.has(term)))) {
        continue;
      }
      let score = SiteSearch.bm25(index, passage, terms);
      if (LEGAL_PAGE.test(passage.url) && !LEGAL_QUERY.test(args.query)) {
        score *= 0.3;
      }
      if (score > 0) {
        scored.push({ passage, score });
      }
    }
    scored.sort((left, right) => right.score - left.score);
    const best = scored.length ? scored[0].score : 0;
    const limit = args.limit || 5;
    const results = [];
    const perUrl = new Map();
    for (const { passage, score } of scored) {
      // Keep results useful: weak tail matches and more than two passages from one page add noise.
      if (score < best * 0.25 || results.length >= limit) {
        break;
      }
      const count = perUrl.get(passage.url) || 0;
      if (count >= 2) {
        continue;
      }
      perUrl.set(passage.url, count + 1);
      results.push({
        title: passage.title,
        url: passage.url,
        kind: passage.kind,
        excerpt: passage.text.slice(0, EXCERPT_CHARS),
      });
    }
    return {
      ok: true,
      found: results.length > 0,
      results: results,
      contact: snapshot.contact || null,
      today: SiteSearch.today(),
      indexedAt: snapshot.fetchedAt,
      note: results.length ? undefined : "Nothing on the community website matches. Tell the visitor and give the contact page link.",
    };
  }

  /**
   * Return one collection's records, or one record by id.
   *
   * :param args: The validated arguments with collection, optional id and when.
   * :return: The records with links, the contact page and the dates.
   */
  static async records(args) {
    const snapshot = await SiteSearch.load();
    let rows = ((snapshot.records || {})[args.collection] || []).slice();
    if (args.id !== undefined) {
      rows = rows.filter((row) => row.id === args.id);
    }
    if (args.collection === "events" && args.when && args.when !== "all") {
      const upcoming = SiteSearch.upcomingEvents(rows);
      rows = args.when === "upcoming" ? upcoming : SiteSearch.pastEvents(rows);
    }
    // Tool results are limited to 64 KB, so cap large collections.
    return {
      ok: true,
      collection: args.collection,
      count: rows.length,
      truncated: rows.length > 40,
      records: rows.slice(0, 40),
      contact: snapshot.contact || null,
      today: SiteSearch.today(),
      indexedAt: snapshot.fetchedAt,
    };
  }

  /**
   * Events that end today or later, soonest first.
   *
   * :param rows: Event records with start and end as "YYYY-MM-DD HH:MM:SS".
   * :return: The upcoming events.
   */
  static upcomingEvents(rows) {
    const today = SiteSearch.isoDate(SiteSearch.now());
    return rows
      .filter((row) => String(row.end || row.start || "").slice(0, 10) >= today)
      .sort((left, right) => String(left.start).localeCompare(String(right.start)));
  }

  /**
   * Events that are over, newest first.
   *
   * :param rows: Event records.
   * :return: The past events.
   */
  static pastEvents(rows) {
    const today = SiteSearch.isoDate(SiteSearch.now());
    return rows
      .filter((row) => String(row.end || row.start || "").slice(0, 10) < today)
      .sort((left, right) => String(right.start).localeCompare(String(left.start)));
  }

  /**
   * Split pages into passages and turn each record into one, then count terms for BM25.
   *
   * :param snapshot: The parsed site-content.json.
   * :return: The passages, document frequencies and average length.
   */
  static buildIndex(snapshot) {
    if (SiteSearch.index && SiteSearch.index.snapshot === snapshot) {
      return SiteSearch.index;
    }
    const passages = [];
    for (const page of snapshot.pages || []) {
      for (const text of SiteSearch.split(page.text || "")) {
        passages.push({ title: page.title, url: page.url, kind: page.kind || "Page", text: text });
      }
    }
    for (const [collection, rows] of Object.entries(snapshot.records || {})) {
      const label = COLLECTION_LABELS[collection] || collection;
      for (const row of rows) {
        const facts = Object.entries(row)
          .filter(([key]) => !["id", "name", "url"].includes(key))
          .map(([key, value]) => `${key.replace(/_/g, " ")}: ${value}`)
          .join("; ");
        passages.push({ title: row.name, url: row.url, kind: label, text: `${label}: ${row.name}${facts ? ". " + facts : ""}` });
      }
    }
    const df = new Map();
    let total = 0;
    for (const passage of passages) {
      passage.terms = SiteSearch.counts(SiteSearch.tokens(passage.text));
      passage.titleTerms = new Set(SiteSearch.tokens(`${passage.title} ${passage.kind}`));
      passage.length = [...passage.terms.values()].reduce((sum, n) => sum + n, 0) || 1;
      total += passage.length;
      for (const term of new Set([...passage.terms.keys(), ...passage.titleTerms])) {
        df.set(term, (df.get(term) || 0) + 1);
      }
    }
    SiteSearch.index = { snapshot, passages, df, avgLength: passages.length ? total / passages.length : 1 };
    return SiteSearch.index;
  }

  /**
   * Split page text into passages of about PASSAGE_CHARS, each led by its section heading.
   *
   * :param text: The page text, with "## " headings and "- " list items on their own lines.
   * :return: The passages.
   */
  static split(text) {
    const passages = [];
    let heading = "";
    let current = "";
    const flush = () => {
      const body = current.trim();
      if (body) {
        passages.push(heading && !body.startsWith(heading) ? `${heading}: ${body}` : body);
      }
      current = "";
    };
    for (const raw of text.split(/\n+/)) {
      const line = raw.trim();
      if (!line) {
        continue;
      }
      if (line.startsWith("## ")) {
        flush();
        heading = line.slice(3).trim();
        current = heading + "\n";
        continue;
      }
      if (current.length + line.length > PASSAGE_CHARS && current.length > 120) {
        flush();
      }
      current += line + "\n";
    }
    flush();
    return passages;
  }

  /**
   * BM25 score of one passage, with a bonus for words in its title.
   *
   * :param index: The built index.
   * :param passage: One passage.
   * :param terms: The expanded query terms, each with a weight.
   * :return: The score; 0 means no match.
   */
  static bm25(index, passage, terms) {
    const k1 = 1.2;
    const b = 0.75;
    const n = index.passages.length;
    let score = 0;
    for (const { term, weight } of terms) {
      const tf = passage.terms.get(term) || 0;
      const inTitle = passage.titleTerms.has(term);
      if (!tf && !inTitle) {
        continue;
      }
      const df = index.df.get(term) || 0;
      const idf = Math.log(1 + (n - df + 0.5) / (df + 0.5));
      const body = tf ? (tf * (k1 + 1)) / (tf + k1 * (1 - b + (b * passage.length) / index.avgLength)) : 0;
      score += weight * idf * (body + (inTitle ? 1.5 : 0));
    }
    return score;
  }

  /**
   * Share of the visitor's own words that a passage contains, in its text, title or kind.
   * A synonym of a word counts for that word.
   *
   * :param passage: One passage.
   * :param own: The visitor's own query terms.
   * :return: A number from 0 to 1; 1 when the query has no words.
   */
  static coverage(passage, own) {
    if (!own.length) {
      return 1;
    }
    let hits = 0;
    for (const term of own) {
      const options = [term, ...(SYNONYMS[term] || []).map(SiteSearch.stem)];
      if (options.some((option) => passage.terms.has(option) || passage.titleTerms.has(option))) {
        hits += 1;
      }
    }
    return hits / own.length;
  }

  /**
   * Lowercase words without accents, stopwords or common endings.
   *
   * :param text: Any text.
   * :return: The search terms.
   */
  static tokens(text) {
    const words = String(text).toLowerCase().normalize("NFKD").replace(/[̀-ͯ]/g, "").split(/[^\p{L}\p{N}$]+/u);
    const terms = [];
    for (const word of words) {
      if (word.length < 2 || STOPWORDS.has(word)) {
        continue;
      }
      terms.push(SiteSearch.stem(word));
    }
    return terms;
  }

  /**
   * Strip plural and verb endings so "sessions" finds "session" and "coaching" finds "coach".
   *
   * :param word: A lowercase word.
   * :return: Its stem.
   */
  static stem(word) {
    if (/^\d/.test(word) || word.length <= 3) {
      return word;
    }
    if (word.endsWith("ies") && word.length > 4) {
      return word.slice(0, -3) + "y";
    }
    if (word.endsWith("ing") && word.length > 5) {
      return word.slice(0, -3);
    }
    if (word.endsWith("es") && /(ches|shes|xes|sses)$/.test(word)) {
      return word.slice(0, -2);
    }
    if (word.endsWith("s") && !word.endsWith("ss") && word.length > 3) {
      return word.slice(0, -1);
    }
    return word;
  }

  /**
   * Add community synonyms to the query at half weight.
   *
   * :param terms: The query terms.
   * :return: The terms with weights.
   */
  static expand(terms) {
    const out = new Map();
    for (const term of terms) {
      out.set(term, 1);
    }
    for (const term of terms) {
      for (const synonym of SYNONYMS[term] || []) {
        const stemmed = SiteSearch.stem(synonym);
        if (!out.has(stemmed)) {
          out.set(stemmed, 0.5);
        }
      }
    }
    return [...out].map(([term, weight]) => ({ term, weight }));
  }

  /**
   * Count each term.
   *
   * :param terms: The terms.
   * :return: A map of term to count.
   */
  static counts(terms) {
    const map = new Map();
    for (const term of terms) {
      map.set(term, (map.get(term) || 0) + 1);
    }
    return map;
  }

  /**
   * Today's date and weekday in the visitor's browser, so the agent can say what is "this weekend".
   *
   * :return: For example "Saturday 2026-12-05".
   */
  static today() {
    const now = SiteSearch.now();
    const weekday = ["Sunday", "Monday", "Tuesday", "Wednesday", "Thursday", "Friday", "Saturday"][now.getDay()];
    return `${weekday} ${SiteSearch.isoDate(now)}`;
  }

  /**
   * A local date as YYYY-MM-DD.
   *
   * :param date: A Date.
   * :return: The date string.
   */
  static isoDate(date) {
    const pad = (n) => String(n).padStart(2, "0");
    return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`;
  }
}

// The runtime calls the module's registerActions export.
export const registerActions = SiteSearch.registerActions;
