// Demo model: a scripted stand-in for an AI model, so the trial can be clicked through (and tested) without a key.
// It picks tools by keyword and words its replies from the tool results. It is not an AI and says so in the chat.

const wait = (ms) => new Promise((r) => setTimeout(r, ms));

function lastUserIndex(messages) {
  for (let i = messages.length - 1; i >= 0; i -= 1) {
    if (messages[i].role === "user") {
      return i;
    }
  }
  return -1;
}

function call(name, args) {
  return { name, args: JSON.stringify(args) };
}

/** Decide the next move from the conversation: a list of tool calls, or the reply text. */
export function demoMove(messages) {
  const u = lastUserIndex(messages);
  const question = u >= 0 ? String(messages[u].content || "") : "";
  const q = question.toLowerCase();
  const since = messages.slice(u + 1);
  const results = since.filter((m) => m.role === "tool").map((m) => {
    try {
      return JSON.parse(m.content);
    } catch {
      return {};
    }
  });
  const called = since.filter((m) => m.role === "assistant").flatMap((m) => m.tool_calls || []).map((c) => c.function.name);
  const system = String((messages[0] && messages[0].content) || "");
  const focus = (system.match(/has this open right now: "([^"]+)"/) || [])[1] || "";
  const focusKind = (system.match(/has this open right now: "[^"]+" \(([a-z]+),/) || [])[1] || "";

  const action = /\b(join|membership|become a member)\b/.test(q) ? "join"
    : /\b(newsletter|subscribe)\b/.test(q) ? "newsletter"
    : /\b(volunteer|help out)\b/.test(q) ? "volunteer" : "";
  if (action) {
    if (!called.includes("request_action")) {
      return { text: "I can open that for you here.", calls: [call("request_action", { action, why: "So you can do it right here." })] };
    }
    const answer = results[results.length - 1] || {};
    return { text: answer.approved ? "Done, it's open above. Nothing is sent or paid until you choose and finish it yourself." : "No problem. Ask me any time." };
  }

  const eventsQ = /\b(event|events|on this|what's on|whats on|happening|market|weekend|week)\b/.test(q);
  const bizQ = /\b(painter|plumber|cafe|restaurant|business|businesses|local|electrician|cleaner|gym|barber|find)\b/.test(q);
  const dealQ = /\b(deal|deals|offer|offers|discount)\b/.test(q);
  const focusQ = focus && /\b(this|it|free|cost|when|where)\b/.test(q) && !/\b(this|next) (week|weekend)\b|what'?s on/.test(q);

  if (focusQ) {
    if (focusKind === "event") {
      // The open event, from the calendar, shown as its card: the agent answers about what the visitor is looking at.
      if (!called.includes("list_events")) {
        return { calls: [call("list_events", { when: "upcoming", query: focus })] };
      }
      const ev = ((results.find((x) => x.events) || {}).events || [])[0];
      if (ev && !called.includes("show_cards")) {
        return { calls: [call("show_cards", { cards: [{ type: "event_card", id: String(ev.id) }] })] };
      }
      if (ev) {
        const price = /\bfree\b/i.test(JSON.stringify(ev)) ? "The listing says it's free." : "The listing doesn't give a price, so the event page is the place to check.";
        return { text: `That's the event you have open. ${price}` };
      }
    }
    if (!called.includes("search_site")) {
      return { calls: [call("search_site", { query: focus })] };
    }
    const r = ((results.find((x) => x.results) || {}).results || [])[0] || null;
    return { text: r ? `From the website page "${r.title}": ${r.excerpt.slice(0, 220)}` : `I couldn't find more about "${focus}" on the website.` };
  }
  if (eventsQ) {
    const when = /\b(week|weekend|this)\b/.test(q) ? "this_week" : /\b(past|recent|last)\b/.test(q) ? "past" : "upcoming";
    if (!called.includes("list_events")) {
      return { calls: [call("list_events", { when })] };
    }
    const list = results.find((r) => r.events) || { events: [] };
    if (!called.includes("show_cards") && list.events.length) {
      return { calls: [call("show_cards", { cards: list.events.slice(0, 3).map((e) => ({ type: "event_card", id: String(e.id) })) })] };
    }
    if (!list.events.length) {
      return when === "this_week" ? { calls: [call("list_events", { when: "upcoming" })] } : { text: "There's nothing on the events calendar for that right now." };
    }
    return { text: `${list.events.length === 1 ? "One event" : `${list.events.length} events`} from the WPCG calendar, soonest first. Tap a card for the details.` };
  }
  if (bizQ) {
    const words = q.replace(/\b(find|me|a|an|the|local|please|any|is|there)\b/g, " ").trim().split(/\s+/).filter(Boolean).slice(0, 3).join(" ") || "business";
    if (!called.includes("find_businesses")) {
      return { calls: [call("find_businesses", { query: words })] };
    }
    const list = results.find((r) => r.businesses) || { businesses: [] };
    const withIds = list.businesses.filter((b) => b.id);
    if (!called.includes("show_cards") && withIds.length) {
      return { calls: [call("show_cards", { cards: withIds.slice(0, 3).map((b) => ({ type: "listing_card", id: String(b.id) })) })] };
    }
    return { text: list.businesses.length ? "These are in the WPCG business directory." : "I couldn't find that in the WPCG business directory." };
  }
  if (dealQ) {
    if (!called.includes("list_deals")) {
      return { calls: [call("list_deals", {})] };
    }
    const deals = (results[0] && results[0].deals) || [];
    return { text: deals.length ? `Member deals right now: ${deals.map((d) => { const what = d.offer || d.discount || d.name; return what && what !== d.business ? `${d.business} (${what})` : d.business; }).join("; ")}.` : "There are no member deals listed right now." };
  }
  if (!called.includes("search_site")) {
    return { calls: [call("search_site", { query: question.slice(0, 80) })] };
  }
  const top = (results[0] && results[0].results && results[0].results[0]) || null;
  return { text: top ? `The website's "${top.title}" page says: ${top.excerpt.slice(0, 220)}` : "I couldn't find that on the WPCG website. The Contact page is the best place to ask." };
}

export function demoModel({ delayMs = 25 } = {}) {
  return {
    label: "Demo (scripted, no AI)",
    model: "demo",
    async *stream(messages) {
      await wait(delayMs * 4);
      const move = demoMove(messages);
      if (move.text) {
        for (const piece of move.text.match(/.{1,12}(\s|$)|.{1,12}/g) || []) {
          await wait(delayMs);
          yield { text: piece };
        }
      }
      (move.calls || []).forEach((c, index) => { c.index = index; });
      for (const c of move.calls || []) {
        yield { toolCall: { index: c.index, id: undefined, name: c.name, args: "" } };
        const half = Math.ceil(c.args.length / 2);
        yield { toolCall: { index: c.index, args: c.args.slice(0, half) } };
        yield { toolCall: { index: c.index, args: c.args.slice(half) } };
      }
      yield { done: { finishReason: move.calls ? "tool_calls" : "stop", usage: null } };
    },
  };
}
