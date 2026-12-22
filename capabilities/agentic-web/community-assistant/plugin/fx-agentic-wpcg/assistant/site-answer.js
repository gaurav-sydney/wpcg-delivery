// Answers visitor questions straight from the website index, with no AI model and no key.
// Common questions (contact, events, partner offers, the business directory, news, joining,
// newsletters, venues, about) are answered from the community group's records; anything else from
// the best matching page passage. Every answer links to the page, and a question the website does
// not cover gets the Contact page.
//
// Same design as the WPSC Assistant (fx-agentic-wpsc 0.2.2, site-answer.js); the topics are WPCG's.

import { SiteSearch } from "./site-actions.js";

const DAYS = ["sunday", "monday", "tuesday", "wednesday", "thursday", "friday", "saturday"];

/**
 * Words that ask for a directory listing without naming what kind.
 */
const DIRECTORY_FILLER = new Set(["find", "recommend", "recommendation", "looking", "need", "local", "nearby", "near",
  "good", "best", "business", "service", "directory", "listing", "list", "any", "there", "area", "suburb", "around"]);

/**
 * Builds an answer to one question.
 */
export class SiteAnswer {
  /**
   * Topics answered from records, checked in order. Each has a test on the lower-case question.
   */
  static TOPICS = [
    { name: "donate", test: /\b(donat\w*|give (monthly|once|a gift|money)|make a (gift|single gift)|p&c)\b/ },
    { name: "contact", test: /\b(contact|phone|call|ring|email|e-mail|get in touch|reach (you|wpcg|the group))\b|\bwho (do|can) i (talk|speak) to\b/ },
    { name: "venues", test: /\b(venues?|where (are|do|is) (the )?(events?|festivals?|markets?)( held| on)?)\b/ },
    { name: "events", test: /\b(events?|what'?s on|whats on|on this (week(end)?|saturday|sunday)|happening|markets?|festivals?|workshops?|meetups?|fundraisers?|celebrations?|diwali|christmas|carols|tickets?|rsvp)\b/ },
    { name: "offers", test: /\b(offers?|deals?|discounts?|coupons?|vouchers?|promo\w*|partner offers?|local deals|exclusive)\b/ },
    { name: "news", test: /\b(news|latest (posts?|updates?|stories)|announcements?|updates?|blog|articles?)\b/ },
    { name: "business", test: /\b(list|add|register|advertise|promote|feature|submit)\b.{0,12}\b(my|our|a) (business|listing|shop|service|deal|offer)\b|\bget (my business )?listed\b|\bbusiness (membership|options)\b/ },
    { name: "newsletter", test: /\bnewsletters?\b|\bsubscribe\b|\bmailing list\b/ },
    { name: "join", test: /\b(join(ing)?|member(ship)?s?|sign (me )?up|become a member|register with)\b/ },
    { name: "directory", test: /\b(find|recommend\w*|looking for|need an?|local|nearby|business(es)?|services?|directory|listings?|tradies?|trades?(man|people)?|plumb\w*|paint\w*|electric\w*|clean\w*|restaurants?|cafes?|dentists?|doctors?|gp|gyms?|childcare|tutor\w*|hairdress\w*|barbers?|mechanics?|real estate|accountants?|lawyers?|physio\w*|pharmac\w*|shops?)\b/ },
    { name: "about", test: /\b(about (the )?(group|wpcg|you|community group)|who are you|what is (the )?(wpcg|community group)|what does wpcg do|mission)\b/ },
  ];

  /**
   * A-1: a Join page card (or a plan) is a donation, not a membership, when its label says so.
   */
  static DONATION = /\bdonat(e|ion|ions)\b/i;

  /**
   * Kinds of business a visitor may ask for, used to say the directory has none.
   */
  static KINDS = /\b(plumb\w*|paint\w*|electrician|electrical|cleaner|cleaning|restaurants?|cafes?|dentists?|doctors?|gp|gyms?|childcare|tutors?|tutoring|hairdress\w*|barbers?|mechanics?|real estate( agents?)?|accountants?|lawyers?|physio\w*|pharmac\w*|vets?|florists?|bakery|bakeries|butchers?|chemists?|optometrists?|massage|nails?|beauty|yoga|pilates|swim\w*|music lessons?|dance (classes|school)|tradies?|builders?|carpenters?|locksmiths?|gardeners?|removalists?)\b/;

  /**
   * Short common words that never name a business.
   */
  static COMMON = new Set(["the", "and", "for", "you", "any", "are", "there", "how", "can", "what", "where", "who", "with",
    "near", "here", "get", "have", "has", "one", "some", "our", "your", "that", "this", "from", "please", "want", "know"]);

  /**
   * Answer one question.
   *
   * :param question: What the visitor typed.
   * :return: {found, lead, items: [{text, url?}], links: [{title, url}], contact}.
   */
  static async answer(question) {
    const snapshot = await SiteSearch.load();
    const q = String(question || "").toLowerCase();
    const contact = snapshot.contact || null;
    const records = snapshot.records || {};
    const search = await SiteSearch.search({ query: question, limit: 4 });
    // A page or record whose title holds every word of the question beats a topic list:
    // "diwali fundraiser" is about that event's page, not the list of events.
    const own = SiteSearch.tokens(question);
    const named = search.found ? SiteAnswer.findRecord(records, search.results[0]) : null;
    const titled = named && own.length > 0
      && own.every((term) => SiteSearch.tokens(search.results[0].title).includes(term));
    for (const topic of titled ? [] : SiteAnswer.TOPICS) {
      if (!topic.test.test(q)) {
        continue;
      }
      const built = SiteAnswer[topic.name](q, records, snapshot);
      if (built) {
        return SiteAnswer.finish(built, search, contact);
      }
    }
    if (!search.found) {
      return SiteAnswer.notFound(contact, snapshot);
    }
    return SiteAnswer.finish(SiteAnswer.fromResults(search.results, question, records), search, contact);
  }

  /**
   * Answer from the best search result: a record as one readable line, a page as its best lines.
   */
  static fromResults(results, question, records) {
    const top = results[0];
    const links = [{ title: top.title, url: top.url }];
    const record = SiteAnswer.findRecord(records, top);
    if (record) {
      return { lead: SiteAnswer.recordText(record.collection, record.row), items: [], links };
    }
    const sameUrl = results.filter((r) => r.url === top.url).slice(0, 2);
    const parts = sameUrl.map((r) => SiteAnswer.bestLines(r.excerpt, question));
    return {
      lead: parts.map((p) => p.lead).filter(Boolean).join(" "),
      items: parts.flatMap((p) => p.items).slice(0, 6).map((text) => ({ text })),
      links,
    };
  }

  /**
   * The record a search result came from, if it came from one.
   */
  static findRecord(records, result) {
    for (const [collection, rows] of Object.entries(records)) {
      const row = rows.find((r) => r.url === result.url && r.name === result.title);
      if (row && result.kind !== "Page" && result.kind !== "News") {
        return { collection, row };
      }
    }
    return null;
  }

  /**
   * One record as a sentence a visitor can read.
   */
  static recordText(collection, row) {
    switch (collection) {
      case "events":
        return SiteAnswer.event(row).text + ".";
      case "listings":
        return SiteAnswer.listing(row).text + ".";
      case "partner_offers":
        return SiteAnswer.offer(row).text + ".";
      case "venues":
        return `${row.name}${row.address ? ": " + row.address : ""}.`;
      default: {
        const facts = Object.entries(row)
          .filter(([key, value]) => !["id", "name", "url"].includes(key) && value)
          .map(([, value]) => value);
        return `${row.name}${facts.length ? ": " + facts.join(", ") : ""}.`;
      }
    }
  }

  /**
   * Add up to three distinct related links from the search and the contact page.
   */
  static finish(built, search, contact) {
    const links = built.links.slice();
    if (built.alone) {
      return { found: true, lead: built.lead, items: built.items, links, contact };
    }
    const seen = new Set(links.map((link) => link.url));
    for (const result of search.results || []) {
      if (links.length >= 3) {
        break;
      }
      if (!seen.has(result.url)) {
        seen.add(result.url);
        links.push({ title: result.title, url: result.url });
      }
    }
    return { found: true, lead: built.lead, items: built.items, links, contact };
  }

  /**
   * The answer when the website has nothing on the question.
   */
  static notFound(contact, snapshot) {
    const details = SiteAnswer.contactLine(snapshot);
    return {
      found: false,
      lead: "I couldn't find that on the community website. The WPCG team can help you directly.",
      items: details ? [{ text: details }] : [],
      links: contact ? [{ title: "Contact us", url: contact.url }] : [],
      contact,
    };
  }

  /**
   * The line with the group's email or phone on the Contact page, if there is one.
   */
  static contactLine(snapshot) {
    const contact = snapshot.contact;
    const page = contact && (snapshot.pages || []).find((p) => p.url === contact.url);
    if (!page) {
      return "";
    }
    const line = page.text.split(/\n+/).find((l) => /@|\+?\d[\d ]{7,}/.test(l));
    return line ? line.trim() : "";
  }

  /**
   * A page in the index whose path ends with one of the slugs.
   */
  static page(snapshot, ...slugs) {
    for (const slug of slugs) {
      const found = (snapshot.pages || []).find((p) => new RegExp(`/${slug}/?$`).test(p.url));
      if (found) {
        return found;
      }
    }
    return null;
  }

  static contact(q, records, snapshot) {
    const line = SiteAnswer.contactLine(snapshot);
    const contact = snapshot.contact;
    if (!contact) {
      return null;
    }
    return {
      lead: "You can reach the WPCG team here:",
      items: line ? [{ text: line }] : [],
      links: [{ title: "Contact us", url: contact.url }],
      alone: true,
    };
  }

  static events(q, records, snapshot) {
    const events = records.events || [];
    if (!events.length) {
      return null;
    }
    const calendar = (snapshot.links || {}).events;
    const links = calendar ? [{ title: "Events calendar", url: calendar }] : [];
    // An event the visitor named ("diwali", "markets") comes first.
    const generic = new Set(["event", "on", "happen", "week", "weekend", "today", "tonight", "tomorrow", "ticket", "buy",
      "upcoming", "next", "calendar", "coming", "up", "anything", "date", "time", "held", ...DAYS]);
    const wanted = SiteSearch.tokens(q).filter((w) => !generic.has(w) && !/^\d+$/.test(w));
    const matches = (e) => wanted.length && SiteSearch.tokens(`${e.name} ${e.categories || ""}`).some((w) => wanted.includes(w));
    let upcoming = SiteSearch.upcomingEvents(events);
    const recent = SiteSearch.pastEvents(events);
    const range = SiteAnswer.range(q);
    if (range) {
      upcoming = upcoming.filter((e) => String(e.start).slice(0, 10) <= range.to && String(e.end || e.start).slice(0, 10) >= range.from);
    }
    const named = [...upcoming, ...recent].filter(matches);
    if (named.length) {
      const next = named.filter((e) => upcoming.includes(e));
      return {
        lead: next.length ? "On the community calendar:" : "That event is not on the calendar again yet. The last one listed:",
        items: (next.length ? next : named).slice(0, 4).map(SiteAnswer.event),
        links,
      };
    }
    if (upcoming.length) {
      return {
        lead: range ? `Events ${range.label} on the community calendar:` : "Coming up on the community calendar:",
        items: upcoming.slice(0, 6).map(SiteAnswer.event),
        links,
      };
    }
    const when = range ? ` ${range.label}` : "";
    return {
      lead: `No upcoming events${when} are listed on the website yet. Check the events calendar for new ones. The most recent events were:`,
      items: recent.slice(0, 3).map(SiteAnswer.event),
      links,
      alone: true,
    };
  }

  /**
   * The date range a question asks about: today, tomorrow, this weekend, this week or a weekday.
   */
  static range(q) {
    const now = SiteSearch.now();
    const day = (offset) => {
      const d = new Date(now.getFullYear(), now.getMonth(), now.getDate() + offset);
      return SiteSearch.isoDate(d);
    };
    if (/\btoday|tonight\b/.test(q)) {
      return { from: day(0), to: day(0), label: "today" };
    }
    if (/\btomorrow\b/.test(q)) {
      return { from: day(1), to: day(1), label: "tomorrow" };
    }
    if (/\bweekend\b/.test(q)) {
      const toSat = (6 - now.getDay() + 7) % 7;
      const from = now.getDay() === 0 ? day(0) : day(toSat);
      const to = now.getDay() === 0 ? day(0) : day(toSat + 1);
      return { from, to, label: "this weekend" };
    }
    if (/\bthis week\b/.test(q)) {
      return { from: day(0), to: day(6), label: "this week" };
    }
    const named = DAYS.findIndex((d) => new RegExp(`\\b${d}\\b`).test(q));
    if (named >= 0) {
      const offset = (named - now.getDay() + 7) % 7;
      return { from: day(offset), to: day(offset), label: `on ${DAYS[named][0].toUpperCase() + DAYS[named].slice(1)}` };
    }
    return null;
  }

  static event(e) {
    const start = SiteAnswer.when(e.start);
    const bits = [e.venue, e.cost && (/^0+(\.0+)?$/.test(e.cost) ? "free" : e.cost)].filter(Boolean);
    return { text: `${start}: ${e.name}${bits.length ? " (" + bits.join(", ") + ")" : ""}`, url: e.url };
  }

  static offers(q, records, snapshot) {
    const offers = (records.partner_offers || []).filter((o) => o.status !== "ended");
    const page = SiteAnswer.page(snapshot, "exclusive-partners", "local-deals", "community-partners");
    const links = page ? [{ title: page.title, url: page.url }] : [];
    if (!offers.length) {
      const last = (records.partner_offers || []).slice().sort((a, b) => String(b.ends).localeCompare(String(a.ends)))[0];
      return {
        lead: last
          ? `There are no current partner offers on the website. The last one ended on ${SiteAnswer.when(last.ends)}:`
          : "There are no partner offers on the website right now.",
        items: last ? [SiteAnswer.offer(last)] : [],
        links,
        alone: true,
      };
    }
    return {
      lead: "Current partner offers for the Wentworth Point community (see each offer's page for how to claim it):",
      items: offers.map(SiteAnswer.offer),
      links,
      alone: true,
    };
  }

  static offer(o) {
    const what = [o.discount, o.offer].filter(Boolean).join(" ");
    const until = o.ends ? `, until ${SiteAnswer.when(o.ends)}` : "";
    return { text: `${o.business || o.name}: ${what || o.name}${until}`, url: o.url };
  }

  static directory(q, records, snapshot) {
    const listings = records.listings || [];
    if (!listings.length || /\b(list|add|register|advertise|promote|feature)\b.{0,12}\b(my|our|a) (business|listing|shop|service)\b/.test(q)) {
      return null;
    }
    const directory = (snapshot.links || {}).directory;
    const links = directory ? [{ title: "Local business directory", url: directory }] : [];
    const wanted = SiteAnswer.words(q).filter((w) => !DIRECTORY_FILLER.has(w) && !SiteAnswer.COMMON.has(w));
    if (!wanted.length) {
      const counts = new Map();
      for (const l of listings) {
        for (const c of String(l.category || "Other").split(/,\s*/)) {
          counts.set(c, (counts.get(c) || 0) + 1);
        }
      }
      return {
        lead: `The WPCG directory lists ${listings.length} local businesses and services. Ask for a kind, such as "a painter" or "a cafe". By category:`,
        items: [...counts].sort((a, b) => b[1] - a[1]).map(([name, n]) => ({ text: `${name}: ${n}` })),
        links,
        alone: true,
      };
    }
    const hits = listings
      .map((l) => ({ l, score: SiteAnswer.overlap(wanted, l) }))
      .filter((x) => x.score > 0)
      .sort((a, b) => b.score - a.score)
      .map((x) => x.l);
    if (!hits.length) {
      // A trade or shop the directory does not have yet: say so, rather than a page about something else.
      const kind = q.match(SiteAnswer.KINDS);
      if (!kind) {
        return null;
      }
      return {
        lead: `The WPCG directory has no ${kind[0]} listed yet. You can browse every local listing, or ask the WPCG team for a recommendation.`,
        items: [],
        // Not alone: the best matching page (for example the local guide's health page) is added as a link.
        links: [...links, ...(snapshot.contact ? [{ title: "Contact us", url: snapshot.contact.url }] : [])],
      };
    }
    return {
      lead: hits.length === 1 ? "In the WPCG local directory:" : `${hits.length} matches in the WPCG local directory:`,
      items: hits.slice(0, 6).map(SiteAnswer.listing),
      links,
      alone: true,
    };
  }

  /**
   * How well a listing matches the visitor's words: name and category count most.
   */
  static overlap(wanted, l) {
    const strong = new Set(SiteAnswer.words(`${l.name} ${l.category || ""} ${l.tags || ""}`));
    const weak = new Set(SiteAnswer.words(l.summary || ""));
    let score = 0;
    for (const w of wanted) {
      if (strong.has(w)) {
        score += 2;
      } else if (weak.has(w)) {
        score += 1;
      }
    }
    return score;
  }

  static listing(l) {
    // Some listings are filed under every category; that says nothing, so leave it out.
    const category = String(l.category || "").split(/,\s*/).length > 2 ? "" : l.category;
    const bits = [category, l.area].filter(Boolean);
    return { text: `${l.name}${bits.length ? " (" + bits.join(", ") + ")" : ""}`, url: l.url };
  }

  static news(q, records, snapshot) {
    const posts = (snapshot.pages || [])
      .filter((p) => p.kind === "News")
      .sort((a, b) => String(b.published || b.updated).localeCompare(String(a.published || a.updated)))
      .slice(0, 5);
    if (!posts.length) {
      return null;
    }
    const page = SiteAnswer.page(snapshot, "community-news", "blog");
    return {
      lead: "The latest community news on the website:",
      items: posts.map((p) => ({ text: `${SiteAnswer.when(p.published || p.updated)}: ${p.title}`, url: p.url })),
      links: page ? [{ title: page.title, url: page.url }] : [],
    };
  }

  static newsletter(q, records, snapshot) {
    const page = SiteAnswer.page(snapshot, "newsletters", "newsletter", "newsletter-archive");
    if (!page) {
      return null;
    }
    const best = SiteAnswer.bestLines(page.text, "newsletter subscribe sign up");
    const archive = SiteAnswer.page(snapshot, "newsletter-archive");
    return {
      lead: best.lead || "The WPCG newsletter is on its own page.",
      items: best.items.map((text) => ({ text })),
      links: [{ title: page.title, url: page.url }, ...(archive && archive.url !== page.url ? [{ title: archive.title, url: archive.url }] : [])],
    };
  }

  /**
   * The price cards on the Join page: a label line ("GENERAL MEMBER"), a "## $20/year" price,
   * a sentence on who it is for and the "- " list of what it includes. A card whose label names a donation
   * (SiteAnswer.DONATION) has donation: true.
   */
  static cards(snapshot) {
    const page = SiteAnswer.page(snapshot, "join-wpcg", "join");
    if (!page) {
      return { page: null, options: [] };
    }
    const lines = page.text.split(/\n+/).map((l) => l.trim()).filter(Boolean);
    const options = [];
    lines.forEach((line, i) => {
      const price = line.match(/^## (\$\d[\d.,]*\s*(\/\s*\w+|per \w+|one[- ]time)?)/i);
      if (!price || i === 0) {
        return;
      }
      const label = lines[i - 1].replace(/^## /, "");
      const name = label === label.toUpperCase() ? label.toLowerCase().replace(/\b\w/g, (c) => c.toUpperCase()) : label;
      const perks = [];
      let who = "";
      for (const next of lines.slice(i + 1)) {
        if (next.startsWith("## ") || /->$|→$/.test(next)) {
          break;
        }
        if (next.startsWith("- ")) {
          perks.push(next.slice(2));
        } else if (!who && next.length > 30) {
          who = next;
        }
      }
      const amount = price[1].replace(/\s+/g, "").replace(/(\d)(one)/i, "$1 $2");
      options.push({ name, price: amount, who, perks, donation: SiteAnswer.DONATION.test(label) });
    });
    return { page, options };
  }

  /**
   * The membership options on the Join page (its price cards that are not donations).
   */
  static memberships(snapshot) {
    const { page, options } = SiteAnswer.cards(snapshot);
    return { page, options: options.filter((o) => !o.donation) };
  }

  /**
   * Issue #35: the P&C Donation is the P&C's, so it is answered from the index's donation plans, which only the
   * P&C app's index has (its brand cut); WPCG's index and Join page no longer offer it. Each option links to its
   * own checkout.
   */
  static donate(q, records, snapshot) {
    const plans = (records.plans || []).filter((p) => SiteAnswer.DONATION.test(p.name || ""));
    if (!plans.length) {
      return null;
    }
    const who = snapshot.site || "the P&C";
    return {
      lead: `You can give to ${who}, monthly or once (${plans.length} donation option${plans.length > 1 ? "s" : ""}); each opens its secure payment page:`,
      items: plans.map((p) => ({ text: `${p.name}: ${p.price_label}${p.period ? "/" + p.period : " one-time"}.`, url: p.checkout_url || p.url })),
      links: [],
      alone: true,
    };
  }

  static join(q, records, snapshot) {
    const { page, options } = SiteAnswer.memberships(snapshot);
    if (!page) {
      return null;
    }
    if (options.length) {
      const free = /\bfree\b/.test(q);
      return {
        lead: `${free ? "Membership isn't free. " : ""}WPCG has ${options.length} yearly membership${options.length > 1 ? "s" : ""}; you choose one and complete the annual payment when you register:`,
        items: options.map((o) => ({ text: `${o.name}: ${o.price}. ${o.who}${o.perks.length ? " Includes: " + o.perks.join("; ") + "." : ""}`, url: page.url })),
        links: [{ title: page.title, url: page.url }],
        alone: true,
      };
    }
    const best = SiteAnswer.bestLines(page.text, `${q} join member`);
    return {
      lead: best.lead || "You can join WPCG on the website.",
      items: best.items.map((text) => ({ text })),
      links: [{ title: page.title, url: page.url }],
    };
  }

  static business(q, records, snapshot) {
    const { page, options } = SiteAnswer.memberships(snapshot);
    if (!page) {
      return null;
    }
    const option = options.find((o) => /business/i.test(o.name));
    if (option) {
      return {
        lead: `To list your business in the WPCG directory, join as a ${option.name} member (${option.price}). ${option.who}`,
        items: option.perks.map((text) => ({ text })),
        links: [{ title: page.title, url: page.url }, ...((snapshot.links || {}).directory ? [{ title: "Local business directory", url: snapshot.links.directory }] : [])],
        alone: true,
      };
    }
    return {
      lead: "Local businesses can join WPCG to be listed in the directory and share offers with residents.",
      items: [],
      links: [{ title: page.title, url: page.url }],
      alone: true,
    };
  }

  static venues(q, records, snapshot) {
    const venues = records.venues || [];
    if (!venues.length) {
      return null;
    }
    const page = SiteAnswer.page(snapshot, "venues");
    return {
      lead: "Venues used for community events:",
      items: venues.map((v) => ({ text: `${v.name}${v.address ? ": " + v.address : ""}`, url: v.url })),
      links: page ? [{ title: page.title, url: page.url }] : [],
    };
  }

  static about(q, records, snapshot) {
    const page = SiteAnswer.page(snapshot, "about-us", "about", "our-mission");
    if (!page) {
      return null;
    }
    const sentences = page.text.split(/\n+/).map((l) => l.trim()).filter((l) => l.length > 60 && !l.startsWith("- ") && !l.startsWith("## ") && /[.!?]$/.test(l));
    return { lead: sentences.slice(0, 2).join(" "), items: [], links: [{ title: page.title, url: page.url }] };
  }

  /**
   * Lower-case words of three letters or more, without a plural "s".
   */
  static words(text) {
    return String(text).toLowerCase().split(/[^a-z]+/)
      .filter((w) => w.length > 2)
      .map((w) => (w.length > 4 && /[^s]s$/.test(w) ? w.slice(0, -1) : w))
      .map((w) => w.replace(/(ing|er)$/, (end) => (w.length > 6 ? "" : end)));
  }

  /**
   * The line of a passage that shares the most words with the question, a line or two after it,
   * and the list items that follow it. Button-style lines ("Join now →") are dropped.
   */
  static bestLines(text, question) {
    const wanted = new Set(SiteSearch.tokens(question));
    const lines = String(text).split(/\n+/).map((l) => l.trim()).filter((l) => l && l !== "##" && !/(→|->|↓)$/.test(l));
    if (!lines.length) {
      return { lead: "", items: [] };
    }
    let best = 0;
    let bestHits = -1;
    lines.forEach((line, i) => {
      const hits = SiteSearch.tokens(line).filter((t) => wanted.has(t)).length;
      if (hits > bestHits && !line.startsWith("- ")) {
        best = i;
        bestHits = hits;
      }
    });
    const lead = [];
    const items = [];
    for (const line of lines.slice(best)) {
      if (line.startsWith("- ")) {
        items.push(line.slice(2));
      } else if (!items.length && lead.join(" ").length < 220) {
        lead.push(line.replace(/^## /, ""));
      } else {
        break;
      }
    }
    let out = lead.join(" ").replace(/\s+/g, " ");
    if (out.length > 360) {
      out = out.slice(0, 357).replace(/\s+\S*$/, "") + "…";
    }
    return { lead: out, items: items.slice(0, 5) };
  }

  /**
   * "2026-11-21 10:00:00" as "Sat 21 Nov 2026, 10:00 am"; a date alone as "Sat 21 Nov 2026".
   */
  static when(value) {
    const text = String(value || "");
    const date = new Date(text.replace(" ", "T"));
    if (Number.isNaN(date.getTime())) {
      return text;
    }
    const day = date.toLocaleDateString("en-AU", { weekday: "short", day: "numeric", month: "short", year: "numeric" });
    const hasTime = /\d{2}:\d{2}/.test(text) && !/[ T]00:00(:00)?$/.test(text);
    return hasTime ? `${day}, ${date.toLocaleTimeString("en-AU", { hour: "numeric", minute: "2-digit" })}` : day;
  }

  /**
   * Kept for callers written against the WPSC module: a date as "Sat 21 Nov".
   */
  static day(value) {
    return SiteAnswer.when(value);
  }
}
