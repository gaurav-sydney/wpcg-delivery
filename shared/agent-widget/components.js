// FRACTEDGE agent widget: typed in-chat components (capability experience.agent-widget, decision D5).
//
// Site-agnostic. The model never writes markup or display data: it names a component type from a closed set and
// gives only references (record ids) and a few bounded strings. The widget validates every spec against the schema,
// resolves record references from the site's own index, and builds DOM with textContent only. An unknown or
// malformed spec is dropped and the answer's text and links still show.
//
// A site passes a context:
//   { document, enabled: ["event_card", ...], records: { events: [...], products: [...], fixtures: [...] },
//     actions: { submitLead(payload), addToCart(id), cart() }, checkoutUrl, consentText, sameHost(url) -> url|"",
//     formatDate(value) -> string, labels: {...} }

export const MAX_COMPONENTS = 6;

/**
 * The closed component set (v1). `ref` names the record collection a component's id points into; such components
 * show only data from that record. `props` lists what the model may send, with limits.
 */
export const COMPONENTS = {
  event_card: {
    description: "One event from the site's events records, as a card with date, venue and a link. Use for questions about events, past or upcoming; one card per event (at most 4).",
    ref: "events",
    props: { id: { type: "id", required: true } },
  },
  fixture_list: {
    description: "A list of fixtures (matches) from the fixtures records, by id.",
    ref: "fixtures",
    props: { ids: { type: "ids", required: true, max: 8 }, title: { type: "text", max: 80 } },
  },
  product_card: {
    description: "One product from the products records: image, name, price, availability, add to cart.",
    ref: "products",
    props: { id: { type: "id", required: true } },
  },
  product_bundle: {
    description: "A kit of several products from the products records, shown together with a total and one Add all to cart button. Use when the visitor asks for a kit, bundle, set or several items at once (for example cap, jersey, ball and bottle). Choose one product per item asked for; title like \"Your match-day kit\".",
    ref: "products",
    props: { ids: { type: "ids", required: true, max: 8 }, title: { type: "text", max: 60 } },
  },
  cart_summary: {
    description: "The visitor's current cart with a go-to-checkout button. Show after adding to cart or when the visitor asks about the cart or checkout.",
    props: {},
  },
  listing_card: {
    description: "One business from the site's directory (listings records), as a card with image, category, area, summary and buttons to the listing and the business's website. Use for questions about local businesses or services (up to 4).",
    ref: "listings",
    props: { id: { type: "id", required: true } },
  },
  plan_options: {
    description: "The membership plans side by side, each with its price, what it includes and a Join now button to the site's own checkout. Use when the visitor asks about joining, membership or prices. recommended: the plan id that fits the visitor best, if clear.",
    props: { recommended: { type: "id" } },
  },
  subscribe_form: {
    description: "A newsletter sign-up: email (and first name) with consent. Use when the visitor wants news, updates or the newsletter.",
    props: {},
  },
  intake_form: {
    description: "One of the site's own forms, shown in the chat like a Google Form (form ids and what each is for are listed in the instructions). Use when the visitor wants to do what the form is for.",
    props: { form: { type: "form", required: true }, preselect: { type: "options", max: 4 }, prefill_message: { type: "text", max: 500 } },
  },
  record_cards: {
    description: "Cards for records of one of the site's sections (the sections and what they hold are listed in the instructions), each with the section's own buttons (apply, enquire, register interest, read more). Use for questions about those sections; ids from that section's records, most relevant first (up to 6).",
    props: { collection: { type: "collection", required: true }, ids: { type: "ids", required: true, max: 6 }, title: { type: "text", max: 60 } },
  },
  timetable: {
    description: "The weekly timetable of sessions, grouped by day. Use for questions about when sessions, training or classes run. day: one day to show, if the visitor asked about one.",
    props: { day: { type: "enum", values: ["Monday", "Tuesday", "Wednesday", "Thursday", "Friday", "Saturday", "Sunday"] } },
  },
  lead_form: {
    description: "A short form that sends the visitor's details to the organisation, after the visitor consents. Use when the visitor wants to volunteer, get involved, ask the organisation something it must answer personally, or be contacted.",
    props: {
      purpose: { type: "enum", required: true, values: ["volunteer", "enquiry", "join", "partner", "feedback", "apply"] },
      title: { type: "text", max: 80 },
      intro: { type: "text", max: 240 },
      prefill_message: { type: "text", max: 500 },
    },
  },
  booking_form: {
    description: "Like lead_form, with a preferred date and time, for booking requests (a venue, a class, a session).",
    props: {
      purpose: { type: "enum", required: true, values: ["booking", "class", "venue", "session"] },
      title: { type: "text", max: 80 },
      intro: { type: "text", max: 240 },
      prefill_message: { type: "text", max: 500 },
    },
  },
};

const PURPOSE_TITLES = {
  volunteer: "Volunteer with us", enquiry: "Send an enquiry", join: "Ask about joining", partner: "Partner with us",
  feedback: "Send feedback", booking: "Request a booking", class: "Ask about a class", venue: "Ask about a venue",
  session: "Book a session",
};

/** Plain text only: no control characters, collapsed spaces, cut to `max`. */
export function cleanText(value, max) {
  if (typeof value !== "string") {
    return "";
  }
  const text = value.replace(/[\u0000-\u0008\u000B\u000C\u000E-\u001F\u007F]/g, "").replace(/\s+/g, " ").trim();
  return text.length > max ? `${text.slice(0, max - 1).trimEnd()}…` : text;
}

function findRecord(ctx, collection, id) {
  const rows = (ctx.records || {})[collection] || [];
  return rows.find((row) => String(row.id) === String(id)) || null;
}

/**
 * Check one spec against the schema and the site's records.
 *
 * :return: { ok: true, spec: {type, props, record?, records?} } or { ok: false, reason }.
 */
export function validate(raw, ctx) {
  if (!raw || typeof raw !== "object" || Array.isArray(raw)) {
    return { ok: false, reason: "not an object" };
  }
  const type = raw.type;
  const def = Object.prototype.hasOwnProperty.call(COMPONENTS, type) ? COMPONENTS[type] : null;
  if (!def) {
    return { ok: false, reason: `unknown type ${String(type).slice(0, 40)}` };
  }
  if (ctx.enabled && !ctx.enabled.includes(type)) {
    return { ok: false, reason: `${type} is not enabled on this site` };
  }
  const props = {};
  for (const [name, rule] of Object.entries(def.props)) {
    const value = raw[name] ?? (raw.props && typeof raw.props === "object" ? raw.props[name] : undefined);
    if (value === undefined || value === null || value === "") {
      if (rule.required) {
        return { ok: false, reason: `${type} needs ${name}` };
      }
      continue;
    }
    if (rule.type === "id") {
      if (typeof value !== "string" && typeof value !== "number") {
        return { ok: false, reason: `${name} is not an id` };
      }
      props[name] = String(value).slice(0, 64);
    } else if (rule.type === "ids") {
      if (!Array.isArray(value) || !value.length) {
        return { ok: false, reason: `${name} is not a list of ids` };
      }
      props[name] = value.slice(0, rule.max).map((v) => String(v).slice(0, 64));
    } else if (rule.type === "options") {
      if (!Array.isArray(value)) {
        return { ok: false, reason: `${name} is not a list` };
      }
      props[name] = value.filter((v) => typeof v === "string").slice(0, rule.max).map((v) => cleanText(v, 60));
    } else if (rule.type === "collection") {
      if (typeof value !== "string" || !ctx.cardTemplates || !Object.prototype.hasOwnProperty.call(ctx.cardTemplates, value)) {
        return { ok: false, reason: `no section ${String(value).slice(0, 40)}` };
      }
      props[name] = value;
    } else if (rule.type === "form") {
      if (typeof value !== "string" || !ctx.forms || !Object.prototype.hasOwnProperty.call(ctx.forms, value)) {
        return { ok: false, reason: `no form ${String(value).slice(0, 40)}` };
      }
      props[name] = value;
    } else if (rule.type === "enum") {
      if (!rule.values.includes(value)) {
        return { ok: false, reason: `${name} must be one of ${rule.values.join(", ")}` };
      }
      props[name] = value;
    } else {
      const text = cleanText(value, rule.max);
      if (text) {
        props[name] = text;
      }
    }
  }
  const spec = { type, props };
  if (def.ref && props.id !== undefined) {
    spec.record = findRecord(ctx, def.ref, props.id);
    if (!spec.record) {
      return { ok: false, reason: `no ${def.ref} record ${props.id}` };
    }
  }
  if (type === "record_cards") {
    const rows = (ctx.records || {})[props.collection] || [];
    spec.records = props.ids.map((id) => rows.find((r) => String(r.id) === String(id))).filter(Boolean);
    if (!spec.records.length) {
      return { ok: false, reason: `no ${props.collection} records for those ids` };
    }
  }
  if (type === "timetable") {
    const tt = ctx.timetable;
    spec.records = tt ? ((ctx.records || {})[tt.collection] || []).filter((r) => !props.day || r[tt.day] === props.day) : [];
    if (!spec.records.length) {
      return { ok: false, reason: "no timetable rows" };
    }
  }
  if (def.ref && props.ids) {
    spec.records = props.ids.map((id) => findRecord(ctx, def.ref, id)).filter(Boolean);
    if (!spec.records.length) {
      return { ok: false, reason: `no ${def.ref} records for those ids` };
    }
  }
  if (type === "plan_options") {
    spec.records = ((ctx.records || {}).plans || []).filter((p) => p && (p.checkout_url || (ctx.actions && ctx.actions.submitLead)));
    if (!spec.records.length) {
      return { ok: false, reason: "this site has no plans" };
    }
  }
  if (type === "subscribe_form" && !(ctx.actions && ctx.actions.subscribe)) {
    return { ok: false, reason: "this site has no newsletter sign-up" };
  }
  if (type === "intake_form" && !(ctx.actions && ctx.actions.submitForm)) {
    return { ok: false, reason: "this site takes no form submissions" };
  }
  if (type === "cart_summary" && !(ctx.actions && ctx.actions.cart)) {
    return { ok: false, reason: "this site has no cart" };
  }
  if ((type === "lead_form" || type === "booking_form") && !(ctx.actions && ctx.actions.submitLead)) {
    return { ok: false, reason: "this site takes no form submissions" };
  }
  return { ok: true, spec };
}

/**
 * Validate a list from the model: keep the valid ones (no duplicates, at most MAX_COMPONENTS), report the rest.
 */
export function validateAll(list, ctx) {
  const specs = [];
  const dropped = [];
  const seen = new Set();
  for (const raw of Array.isArray(list) ? list : []) {
    const result = validate(raw, ctx);
    if (!result.ok) {
      dropped.push(result.reason);
      continue;
    }
    const key = `${result.spec.type}:${result.spec.props.collection || ""}:${result.spec.props.id || (result.spec.props.ids || []).join(",") || result.spec.props.purpose || result.spec.props.form || ""}`;
    if (seen.has(key) || specs.length >= MAX_COMPONENTS) {
      continue;
    }
    seen.add(key);
    specs.push(result.spec);
  }
  if (list !== undefined && !Array.isArray(list)) {
    dropped.push("components is not a list");
  }
  return { specs, dropped };
}

/**
 * The function the model calls to reply: its answer text, the source pages it used and the components to show.
 * OpenAI-compatible tool format (OpenAI, Anthropic's compatible endpoint, OpenRouter).
 */
export function replyTool(enabled, forms = {}, collections = {}) {
  const types = enabled.filter((t) => COMPONENTS[t] && (t !== "intake_form" || Object.keys(forms).length)
    && (t !== "record_cards" || Object.keys(collections).length));
  const itemProps = { type: { type: "string", enum: types, description: types.map((t) => `${t}: ${COMPONENTS[t].description}`).join(" | ") } };
  for (const t of types) {
    for (const [name, rule] of Object.entries(COMPONENTS[t].props)) {
      if (itemProps[name]) {
        if (rule.type === "enum") {
          itemProps[name].enum = [...new Set([...(itemProps[name].enum || []), ...rule.values])];
        }
        continue;
      }
      itemProps[name] = rule.type === "collection" ? { type: "string", enum: Object.keys(collections || {}) }
        : rule.type === "form" ? { type: "string", enum: Object.keys(forms || {}) }
        : rule.type === "options" ? { type: "array", items: { type: "string" }, maxItems: rule.max, description: "Options of the form's tick-box question to tick in advance, copied exactly" }
        : rule.type === "ids" ? { type: "array", items: { type: "string" }, maxItems: rule.max }
        : rule.type === "enum" ? { type: "string", enum: rule.values.slice() }
        : { type: "string", ...(rule.max ? { maxLength: rule.max } : {}) };
    }
  }
  return {
    type: "function",
    function: {
      name: "reply",
      description: "Your whole reply to the visitor. Always call this exactly once.",
      parameters: {
        type: "object",
        properties: {
          text: { type: "string", description: "The answer in plain sentences, at most about 90 words. No URLs, ids, markdown or HTML." },
          sources: { type: "array", items: { type: "string" }, description: "URLs of the provided pages or records the answer is based on (at most 3). Empty when nothing matched." },
          components: { type: "array", items: { type: "object", properties: itemProps, required: ["type"] },
            description: "Components to show under the text. Only use ids from the provided records. Leave empty when none fits." },
        },
        required: ["text", "sources", "components"],
      },
    },
  };
}

// ---------------------------------------------------------------------------------------------------------------
// Rendering. Every renderer builds DOM nodes; text goes in with textContent; links pass ctx.sameHost.

function el(ctx, tag, className, text) {
  const node = ctx.document.createElement(tag);
  if (className) {
    node.className = className;
  }
  if (text !== undefined && text !== null && text !== "") {
    node.textContent = String(text);
  }
  return node;
}

function link(ctx, url, text, className) {
  const href = ctx.sameHost(url);
  if (!href) {
    return null;
  }
  const a = el(ctx, "a", className, text);
  a.href = href;
  return a;
}

// A business's own website, from the site's record (never from the model): https only, opens in a new tab.
function external(ctx, url, text, className) {
  let parsed;
  try {
    parsed = new URL(String(url || ""));
  } catch {
    return null;
  }
  if (!/^https?:$/.test(parsed.protocol)) {
    return null;
  }
  const a = el(ctx, "a", className, text);
  a.href = parsed.href;
  a.target = "_blank";
  a.rel = "noopener noreferrer";
  return a;
}

function chips(ctx, values, max) {
  const list = String(values || "").split(",").map((v) => v.trim()).filter(Boolean);
  // A record filed under every category says nothing; show none rather than all.
  if (!list.length || list.length > max) {
    return null;
  }
  const wrap = el(ctx, "div", "aw-chips");
  for (const v of list) {
    wrap.appendChild(el(ctx, "span", "aw-chip", v));
  }
  return wrap;
}

function image(ctx, url, alt) {
  const src = ctx.sameHost(url);
  if (!src) {
    return null;
  }
  const img = el(ctx, "img", "aw-card-img");
  img.src = src;
  img.alt = alt || "";
  img.loading = "lazy";
  return img;
}

function when(ctx, start, end) {
  const fmt = ctx.formatDate || ((v) => String(v || ""));
  const s = fmt(start);
  const sameDay = end && String(end).slice(0, 10) === String(start).slice(0, 10);
  const time = ctx.formatTime || ((v) => String(v).slice(11, 16));
  const e = end && !sameDay ? fmt(end) : (sameDay && String(end).length > 10 && String(end).slice(11, 16) !== String(start).slice(11, 16) ? time(end) : "");
  return e ? `${s} – ${e}` : s;
}

function inStock(r) {
  return r.in_stock !== false && r.in_stock !== "no";
}

function money(ctx, value) {
  const n = Number(value);
  if (!Number.isFinite(n)) {
    return "";
  }
  const symbol = ctx.currencySymbol || "$";
  return `${symbol}${n.toFixed(n % 1 ? 2 : 0)}`;
}

function priceLine(ctx, r) {
  const line = el(ctx, "p", "aw-price");
  const now = r.price_value !== undefined ? money(ctx, r.price_value) : String(r.price || "");
  line.appendChild(ctx.document.createTextNode(now));
  if (r.on_sale === "yes" && r.regular_price && Number(r.regular_price) > Number(r.price_value)) {
    const was = el(ctx, "s", "aw-was", money(ctx, r.regular_price));
    line.append(" ");
    line.appendChild(was);
  }
  return line;
}

async function addToCart(ctx, items) {
  for (const item of items) {
    await ctx.actions.addToCart(item.id, item.quantity || 1);
  }
  if (ctx.onComponent) {
    ctx.onComponent({ type: "cart_summary" });
  }
}

const RENDERERS = {
  event_card(spec, ctx) {
    const r = spec.record;
    const card = el(ctx, "article", "aw-card aw-event");
    const img = image(ctx, r.image, "");
    if (img) {
      card.appendChild(img);
    }
    const body = el(ctx, "div", "aw-card-body");
    const today = ctx.today || "";
    const past = today && String(r.end || r.start || "").slice(0, 10) < today;
    body.appendChild(el(ctx, "span", `aw-badge${past ? " aw-badge-past" : ""}`, past ? "Past event" : "Event"));
    const title = el(ctx, "h4", "aw-card-title");
    title.appendChild(link(ctx, r.url, r.name) || ctx.document.createTextNode(r.name || "Event"));
    body.appendChild(title);
    body.appendChild(el(ctx, "p", "aw-meta", when(ctx, r.start, r.end)));
    const where = [r.venue, r.cost && r.cost !== "0" ? r.cost : r.cost === "0" ? "Free" : ""].filter(Boolean).join(" · ");
    if (where) {
      body.appendChild(el(ctx, "p", "aw-meta", where));
    }
    if (r.summary) {
      body.appendChild(el(ctx, "p", "aw-summary", cleanText(r.summary, 160)));
    }
    const more = link(ctx, r.url, past ? "See what happened" : "Event details", "aw-action");
    if (more) {
      body.appendChild(more);
    }
    card.appendChild(body);
    return card;
  },

  fixture_list(spec, ctx) {
    const box = el(ctx, "section", "aw-card aw-fixtures");
    box.appendChild(el(ctx, "h4", "aw-card-title", spec.props.title || "Fixtures"));
    const list = el(ctx, "ul", "aw-list");
    list.className = "aw-fixtures-list";
    for (const r of spec.records) {
      const li = el(ctx, "li", "aw-fixture");
      const top = el(ctx, "div", "aw-fixture-top");
      top.appendChild(el(ctx, "span", `aw-badge${r.score ? "" : " aw-badge-past"}`, r.score ? "Result" : "Fixture"));
      top.appendChild(el(ctx, "span", "aw-meta", when(ctx, r.start || r.date, null)));
      li.appendChild(top);
      const match = el(ctx, "div", "aw-match");
      if (r.home && r.away) {
        match.appendChild(el(ctx, "span", "aw-team", r.home));
        match.appendChild(el(ctx, "span", "aw-score", r.score ? String(r.score).replace("-", " – ") : "v"));
        match.appendChild(el(ctx, "span", "aw-team aw-team-away", r.away));
      } else {
        match.appendChild(link(ctx, r.url, r.name) || ctx.document.createTextNode(r.name || ""));
      }
      li.appendChild(match);
      const meta = [r.competition, r.venue].filter(Boolean).join(" · ");
      if (meta) {
        li.appendChild(el(ctx, "p", "aw-meta", cleanText(meta, 120)));
      }
      const more = link(ctx, r.url, r.score ? "Match report" : "Match details", "aw-link-small");
      if (more) {
        li.appendChild(more);
      }
      list.appendChild(li);
    }
    box.appendChild(list);
    return box;
  },

  product_card(spec, ctx) {
    const r = spec.record;
    const card = el(ctx, "article", "aw-card aw-product");
    const img = image(ctx, r.image, r.name);
    if (img) {
      card.appendChild(img);
    }
    const body = el(ctx, "div", "aw-card-body");
    const title = el(ctx, "h4", "aw-card-title");
    title.appendChild(link(ctx, r.url, r.name) || ctx.document.createTextNode(r.name || "Product"));
    body.appendChild(title);
    body.appendChild(priceLine(ctx, r));
    body.appendChild(el(ctx, "p", "aw-meta", inStock(r) ? (r.availability || "In stock") : "Out of stock"));
    if (ctx.actions && ctx.actions.addToCart && inStock(r)) {
      const button = el(ctx, "button", "aw-action aw-primary", "Add to cart");
      button.type = "button";
      button.addEventListener("click", async () => {
        button.disabled = true;
        button.textContent = "Adding…";
        try {
          await addToCart(ctx, [{ id: r.id, quantity: 1 }]);
          button.textContent = "Added ✓";
        } catch (error) {
          button.disabled = false;
          button.textContent = "Add to cart";
          body.appendChild(el(ctx, "p", "aw-error", "Couldn't add it to the cart. Try the product page."));
        }
      });
      body.appendChild(button);
    }
    card.appendChild(body);
    return card;
  },

  product_bundle(spec, ctx) {
    const items = spec.records.filter(inStock);
    const box = el(ctx, "section", "aw-card aw-bundle");
    const head = el(ctx, "div", "aw-card-body");
    head.appendChild(el(ctx, "span", "aw-badge", "Kit"));
    head.appendChild(el(ctx, "h4", "aw-card-title", spec.props.title || "Your kit"));
    box.appendChild(head);
    const list = el(ctx, "ul", "aw-bundle-list");
    const chosen = new Map();
    const total = el(ctx, "p", "aw-bundle-total");
    const button = el(ctx, "button", "aw-action aw-primary aw-block", "Add all to cart");
    button.type = "button";
    const update = () => {
      const sum = [...chosen.values()].reduce((acc, r) => acc + (Number(r.price_value) || 0), 0);
      total.textContent = `${chosen.size} item${chosen.size === 1 ? "" : "s"} · Total ${money(ctx, sum)}`;
      button.disabled = chosen.size === 0;
    };
    for (const r of items) {
      chosen.set(String(r.id), r);
      const li = el(ctx, "li", "aw-bundle-item");
      const pick = el(ctx, "input");
      pick.type = "checkbox";
      pick.checked = true;
      pick.id = `aw-b${++formCount}`;
      pick.setAttribute("aria-label", `Include ${r.name}`);
      pick.addEventListener("change", () => {
        if (pick.checked) {
          chosen.set(String(r.id), r);
        } else {
          chosen.delete(String(r.id));
        }
        li.classList.toggle("aw-off", !pick.checked);
        update();
      });
      li.appendChild(pick);
      const img = image(ctx, r.image, "");
      if (img) {
        img.className = "aw-thumb";
        li.appendChild(img);
      }
      const name = el(ctx, "label", "aw-bundle-name");
      name.htmlFor = pick.id;
      name.appendChild(link(ctx, r.url, r.name) || ctx.document.createTextNode(r.name));
      li.appendChild(name);
      li.appendChild(priceLine(ctx, r));
      list.appendChild(li);
    }
    box.appendChild(list);
    const missing = spec.records.length - items.length;
    const foot = el(ctx, "div", "aw-card-body");
    if (missing) {
      foot.appendChild(el(ctx, "p", "aw-meta", `${missing} item${missing === 1 ? " is" : "s are"} out of stock and left out.`));
    }
    foot.appendChild(total);
    const status = el(ctx, "p", "aw-status");
    status.setAttribute("role", "status");
    if (ctx.actions && ctx.actions.addToCart) {
      button.addEventListener("click", async () => {
        button.disabled = true;
        status.textContent = "Adding to your cart…";
        try {
          await addToCart(ctx, [...chosen.values()].map((r) => ({ id: r.id, quantity: 1 })));
          status.textContent = `Added ${chosen.size} item${chosen.size === 1 ? "" : "s"} to your cart.`;
          button.textContent = "Added ✓";
          for (const c of list.querySelectorAll("input")) {
            c.disabled = true;
          }
        } catch (error) {
          button.disabled = false;
          status.textContent = `Couldn't add everything: ${cleanText(String(error.message || error), 140)}. Check your cart.`;
        }
      });
      foot.appendChild(button);
    }
    foot.appendChild(status);
    box.appendChild(foot);
    update();
    return box;
  },

  record_cards(spec, ctx) {
    const t = ctx.cardTemplates[spec.props.collection];
    const value = (field, r) => (typeof field === "function" ? field(r) : field ? r[field] : "");
    const box = el(ctx, "section", "aw-records");
    if (spec.props.title || t.heading) {
      box.appendChild(el(ctx, "h4", "aw-records-title", spec.props.title || t.heading));
    }
    for (const r of spec.records) {
      const card = el(ctx, "article", `aw-card aw-record aw-record-${spec.props.collection.replace(/[^a-z0-9_-]/gi, "")}`);
      const img = t.image ? image(ctx, value(t.image, r), "") : null;
      if (img) {
        card.appendChild(img);
      }
      const body = el(ctx, "div", "aw-card-body");
      const badge = value(t.badge, r);
      if (badge) {
        body.appendChild(el(ctx, "span", "aw-badge", cleanText(String(badge), 30)));
      }
      const title = el(ctx, "h4", "aw-card-title");
      const name = cleanText(String(value(t.title || "name", r) || ""), 100);
      title.appendChild(link(ctx, r.url, name) || ctx.document.createTextNode(name));
      body.appendChild(title);
      const facts = (t.facts || []).map((f) => [f.label, cleanText(String(value(f.field, r) || ""), 120)]).filter(([, v]) => v);
      if (facts.length) {
        const dl = el(ctx, "dl", "aw-facts");
        for (const [label, v] of facts) {
          dl.appendChild(el(ctx, "dt", "", label));
          dl.appendChild(el(ctx, "dd", "", v));
        }
        body.appendChild(dl);
      }
      const summary = value(t.summary, r);
      if (summary) {
        body.appendChild(el(ctx, "p", "aw-summary", cleanText(String(summary), 170)));
      }
      const actions = el(ctx, "div", "aw-actions");
      for (const a of t.actions || []) {
        if (a.when && !a.when(r)) {
          continue;
        }
        if (a.form && ctx.onComponent) {
          const b = el(ctx, "button", `aw-action${a.primary ? " aw-primary" : ""}`, a.label);
          b.type = "button";
          b.addEventListener("click", () => {
            b.disabled = true;
            ctx.onComponent(a.form(r));
          });
          actions.appendChild(b);
        } else if (a.url) {
          const l = link(ctx, value(a.url, r), a.label, `aw-action${a.primary ? " aw-primary" : ""}`);
          if (l) {
            actions.appendChild(l);
          }
        }
      }
      if (actions.childElementCount) {
        body.appendChild(actions);
      }
      card.appendChild(body);
      box.appendChild(card);
    }
    return box;
  },

  timetable(spec, ctx) {
    const tt = ctx.timetable;
    const order = ["Monday", "Tuesday", "Wednesday", "Thursday", "Friday", "Saturday", "Sunday"];
    const box = el(ctx, "section", "aw-card aw-timetable");
    const body = el(ctx, "div", "aw-card-body");
    body.appendChild(el(ctx, "h4", "aw-card-title", spec.props.day ? `${spec.props.day} timetable` : (tt.heading || "Weekly timetable")));
    const byDay = new Map();
    for (const r of spec.records) {
      const d = r[tt.day] || "Other";
      byDay.set(d, [...(byDay.get(d) || []), r]);
    }
    for (const day of [...byDay.keys()].sort((a, b) => order.indexOf(a) - order.indexOf(b))) {
      body.appendChild(el(ctx, "p", "aw-tt-day", day));
      const list = el(ctx, "ul", "aw-tt");
      for (const r of byDay.get(day).sort((a, b) => String(a[tt.start]).localeCompare(String(b[tt.start])))) {
        const li = el(ctx, "li");
        li.appendChild(el(ctx, "span", "aw-tt-time", [r[tt.start], r[tt.end]].filter(Boolean).join("–")));
        const what = el(ctx, "span", "aw-tt-what");
        what.appendChild(link(ctx, r.url, r[tt.name]) || ctx.document.createTextNode(r[tt.name] || ""));
        const meta = (tt.meta || []).map((f) => r[f]).filter(Boolean).join(" · ");
        if (meta) {
          what.appendChild(el(ctx, "span", "aw-meta", ` ${cleanText(meta, 80)}`));
        }
        li.appendChild(what);
        list.appendChild(li);
      }
      body.appendChild(list);
    }
    if (tt.url) {
      const all = link(ctx, tt.url, "Full timetable", "aw-link-small");
      if (all) {
        body.appendChild(all);
      }
    }
    box.appendChild(body);
    return box;
  },

  cart_summary(spec, ctx) {
    const box = el(ctx, "section", "aw-card aw-cart");
    box.appendChild(el(ctx, "h4", "aw-card-title", "Your cart"));
    const status = el(ctx, "p", "aw-meta", "Loading your cart…");
    box.appendChild(status);
    Promise.resolve(ctx.actions.cart()).then((cart) => {
      status.remove();
      const items = (cart && cart.items) || [];
      if (!items.length) {
        box.appendChild(el(ctx, "p", "aw-meta", "Your cart is empty."));
        return;
      }
      const list = el(ctx, "ul", "aw-list");
      for (const item of items) {
        list.appendChild(el(ctx, "li", "", `${item.quantity} × ${cleanText(String(item.name || ""), 80)} — ${cleanText(String(item.total || ""), 20)}`));
      }
      box.appendChild(list);
      box.appendChild(el(ctx, "p", "aw-price", `Total ${cleanText(String(cart.total || ""), 20)}`));
      // Payment is always the store's own checkout page: never card details in chat.
      const go = link(ctx, ctx.checkoutUrl, "Go to checkout", "aw-action aw-primary");
      if (go) {
        box.appendChild(go);
      }
    }).catch(() => {
      status.textContent = "Couldn't load your cart.";
    });
    return box;
  },

  listing_card(spec, ctx) {
    const r = spec.record;
    const card = el(ctx, "article", "aw-card aw-listing");
    const img = image(ctx, r.image, r.name);
    if (img) {
      card.appendChild(img);
    } else {
      const mono = el(ctx, "div", "aw-card-mono", String(r.name || "?").trim().charAt(0).toUpperCase());
      mono.setAttribute("aria-hidden", "true");
      card.appendChild(mono);
    }
    const body = el(ctx, "div", "aw-card-body");
    body.appendChild(el(ctx, "span", "aw-badge", "Local business"));
    const title = el(ctx, "h4", "aw-card-title");
    title.appendChild(link(ctx, r.url, r.name) || ctx.document.createTextNode(r.name || "Business"));
    body.appendChild(title);
    const tags = chips(ctx, r.tags, 3) || chips(ctx, r.category, 2);
    if (tags) {
      body.appendChild(tags);
    }
    if (r.area) {
      body.appendChild(el(ctx, "p", "aw-meta", cleanText(r.area, 80)));
    }
    if (r.summary) {
      body.appendChild(el(ctx, "p", "aw-summary", cleanText(r.summary, 150)));
    }
    const actions = el(ctx, "div", "aw-actions");
    const view = link(ctx, r.url, "View listing", "aw-action aw-primary");
    if (view) {
      actions.appendChild(view);
    }
    const site = external(ctx, r.website, "Website ↗", "aw-action");
    if (site) {
      actions.appendChild(site);
    }
    body.appendChild(actions);
    card.appendChild(body);
    return card;
  },

  plan_options(spec, ctx) {
    const box = el(ctx, "section", "aw-plans");
    for (const p of spec.records) {
      const best = spec.props.recommended && String(p.id) === String(spec.props.recommended);
      const card = el(ctx, "article", `aw-card aw-plan${best ? " aw-plan-best" : ""}`);
      const body = el(ctx, "div", "aw-card-body");
      if (best) {
        body.appendChild(el(ctx, "span", "aw-badge", "Best fit"));
      }
      body.appendChild(el(ctx, "h4", "aw-card-title", p.label || p.name));
      const price = el(ctx, "p", "aw-plan-price");
      price.appendChild(el(ctx, "strong", "", p.price_label || p.price));
      if (p.period) {
        price.appendChild(el(ctx, "span", "aw-meta", ` / ${p.period}`));
      }
      body.appendChild(price);
      if (p.who) {
        body.appendChild(el(ctx, "p", "aw-meta", cleanText(p.who, 140)));
      }
      if (Array.isArray(p.perks) && p.perks.length) {
        const list = el(ctx, "ul", "aw-perks");
        for (const perk of p.perks.slice(0, 5)) {
          list.appendChild(el(ctx, "li", "", cleanText(perk, 90)));
        }
        body.appendChild(list);
      }
      // Payment happens on the site's own checkout page, never in chat. Without online checkout, the visitor
      // registers interest through the site's form.
      const join = p.checkout_url ? link(ctx, p.checkout_url, "Join now", "aw-action aw-primary aw-block") : null;
      if (join) {
        join.setAttribute("aria-label", `Join now: ${p.label || p.name}`);
        body.appendChild(join);
      } else if (ctx.onComponent) {
        const b = el(ctx, "button", "aw-action aw-primary aw-block", "Register interest");
        b.setAttribute("aria-label", `Register interest: ${p.label || p.name}`);
        b.type = "button";
        b.addEventListener("click", () => {
          b.disabled = true;
          ctx.onComponent({ type: "lead_form", purpose: "join", title: `Join: ${p.label || p.name}`, prefill_message: `I'd like to join with the ${p.label || p.name} (${p.price_label || p.price}${p.period ? ` per ${p.period}` : ""}). Please send me the next steps.` });
        });
        body.appendChild(b);
      }
      card.appendChild(body);
      box.appendChild(card);
    }
    return box;
  },

  subscribe_form(spec, ctx) {
    formCount += 1;
    const n = `aw-f${formCount}`;
    const form = el(ctx, "form", "aw-card aw-form aw-subscribe");
    form.noValidate = true;
    form.appendChild(el(ctx, "h4", "aw-card-title", ctx.subscribeTitle || "Get the newsletter"));
    form.appendChild(el(ctx, "p", "aw-meta", ctx.subscribeIntro || "What's happening locally, in your inbox. Unsubscribe any time."));
    const row = el(ctx, "div", "aw-inline");
    const first = el(ctx, "input");
    first.type = "text";
    first.name = "first_name";
    first.placeholder = "First name";
    first.maxLength = 60;
    first.autocomplete = "given-name";
    first.setAttribute("aria-label", "First name");
    const email = el(ctx, "input");
    email.type = "email";
    email.name = "email";
    email.required = true;
    email.placeholder = "Email address";
    email.maxLength = 150;
    email.autocomplete = "email";
    email.setAttribute("aria-label", "Email address");
    row.appendChild(first);
    row.appendChild(email);
    form.appendChild(row);
    const consentWrap = el(ctx, "label", "aw-consent");
    const consent = el(ctx, "input");
    consent.type = "checkbox";
    consent.id = `${n}-consent`;
    consentWrap.htmlFor = consent.id;
    consentWrap.appendChild(consent);
    consentWrap.appendChild(el(ctx, "span", "", ctx.subscribeConsent || "Yes, send me the newsletter by email."));
    form.appendChild(consentWrap);
    const submit = el(ctx, "button", "aw-action aw-primary", "Subscribe");
    submit.type = "submit";
    form.appendChild(submit);
    const status = el(ctx, "p", "aw-status");
    status.setAttribute("role", "status");
    form.appendChild(status);
    form.addEventListener("submit", async (event) => {
      event.preventDefault();
      if (!email.checkValidity() || !email.value.trim()) {
        status.textContent = "Please enter a valid email address.";
        email.focus();
        return;
      }
      if (!consent.checked) {
        status.textContent = "Please tick the box to confirm you want the newsletter.";
        consent.focus();
        return;
      }
      submit.disabled = true;
      status.textContent = "Subscribing…";
      try {
        const result = await ctx.actions.subscribe({ email: email.value, first_name: first.value, consent: true });
        if (!result || result.ok !== true) {
          throw new Error((result && result.message) || "not subscribed");
        }
        form.classList.add("aw-sent");
        for (const c of form.querySelectorAll("input, button")) {
          c.disabled = true;
        }
        status.textContent = result.message || "You're subscribed. Check your inbox to confirm.";
      } catch (error) {
        submit.disabled = false;
        status.textContent = `Sorry, that didn't work: ${cleanText(String(error.message || error), 160)}.`;
      }
    });
    return form;
  },

  intake_form(spec, ctx) {
    return intakeForm(spec, ctx);
  },

  lead_form(spec, ctx) {
    return leadForm(spec, ctx, false);
  },

  booking_form(spec, ctx) {
    return leadForm(spec, ctx, true);
  },
};

let formCount = 0;

function field(ctx, form, id, label, input) {
  const wrap = el(ctx, "label", "aw-field");
  wrap.htmlFor = id;
  wrap.appendChild(el(ctx, "span", "", label));
  input.id = id;
  wrap.appendChild(input);
  form.appendChild(wrap);
  return input;
}

// Question types a site's form may use (Google Forms' common set).
export const QUESTION_TYPES = ["short", "paragraph", "email", "phone", "url", "number", "date", "time", "choice", "checkboxes", "dropdown"];

function question(ctx, q, n) {
  const id = `${n}-${q.id}`;
  const wrap = el(ctx, "div", "aw-q");
  wrap.dataset.q = q.id;
  const label = el(ctx, q.type === "choice" || q.type === "checkboxes" ? "p" : "label", "aw-q-label", q.label);
  if (q.required) {
    const star = el(ctx, "span", "aw-req", " *");
    star.setAttribute("aria-hidden", "true");
    label.appendChild(star);
  }
  wrap.appendChild(label);
  if (q.help) {
    wrap.appendChild(el(ctx, "p", "aw-q-help", q.help));
  }
  let control;
  if (q.type === "choice" || q.type === "checkboxes") {
    const group = el(ctx, "div", "aw-options");
    group.setAttribute("role", q.type === "choice" ? "radiogroup" : "group");
    group.setAttribute("aria-label", q.label);
    (q.options || []).forEach((opt, i) => {
      const o = el(ctx, "label", "aw-option");
      const input = el(ctx, "input");
      input.type = q.type === "choice" ? "radio" : "checkbox";
      input.name = id;
      input.value = opt;
      input.id = `${id}-${i}`;
      o.htmlFor = input.id;
      o.appendChild(input);
      o.appendChild(el(ctx, "span", "", opt));
      group.appendChild(o);
    });
    wrap.appendChild(group);
    control = group;
  } else if (q.type === "dropdown") {
    control = el(ctx, "select");
    const blank = el(ctx, "option", "", "Choose…");
    blank.value = "";
    control.appendChild(blank);
    for (const opt of q.options || []) {
      const o = el(ctx, "option", "", opt);
      o.value = opt;
      control.appendChild(o);
    }
  } else if (q.type === "paragraph") {
    control = el(ctx, "textarea");
    control.rows = 3;
    control.maxLength = q.max || 2000;
  } else {
    control = el(ctx, "input");
    control.type = { short: "text", email: "email", phone: "tel", url: "url", number: "number", date: "date", time: "time" }[q.type] || "text";
    control.maxLength = q.max || 200;
    if (q.type === "number") {
      control.min = "0";
    }
  }
  if (control.tagName !== "DIV") {
    control.id = id;
    control.name = q.id;
    if (q.placeholder) {
      control.placeholder = q.placeholder;
    }
    label.htmlFor = id;
    wrap.appendChild(control);
  }
  return wrap;
}

function answers(form, def) {
  const out = {};
  for (const section of def.sections) {
    for (const q of section.questions) {
      const wrap = form.querySelector(`[data-q="${q.id}"]`);
      if (q.type === "checkboxes") {
        out[q.id] = [...wrap.querySelectorAll("input:checked")].map((i) => i.value);
      } else if (q.type === "choice") {
        out[q.id] = (wrap.querySelector("input:checked") || {}).value || "";
      } else {
        out[q.id] = (wrap.querySelector("input, textarea, select") || {}).value || "";
      }
    }
  }
  return out;
}

function intakeForm(spec, ctx) {
  formCount += 1;
  const n = `aw-f${formCount}`;
  const def = ctx.forms[spec.props.form];
  const form = el(ctx, "form", "aw-card aw-form aw-intake");
  form.noValidate = true;
  const head = el(ctx, "div", "aw-intake-head");
  head.appendChild(el(ctx, "h4", "aw-card-title", def.title));
  if (def.intro) {
    head.appendChild(el(ctx, "p", "aw-meta", def.intro));
  }
  head.appendChild(el(ctx, "p", "aw-q-help", "* Required"));
  form.appendChild(head);
  for (const section of def.sections) {
    const sec = el(ctx, "fieldset", "aw-section");
    if (section.title) {
      sec.appendChild(el(ctx, "legend", "aw-section-title", section.title));
    }
    for (const q of section.questions) {
      sec.appendChild(question(ctx, q, n));
    }
    form.appendChild(sec);
  }
  // A question marked as missing clears as soon as the visitor answers it.
  form.addEventListener("input", (event) => {
    const q = event.target.closest && event.target.closest(".aw-q");
    if (q) {
      q.classList.remove("aw-q-error");
    }
  });
  const firstParagraph = def.sections.flatMap((s) => s.questions).find((q) => q.type === "paragraph");
  for (const value of spec.props.preselect || []) {
    for (const input of form.querySelectorAll(".aw-options input")) {
      if (input.value === value) {
        input.checked = true;
      }
    }
  }
  if (spec.props.prefill_message && firstParagraph) {
    form.querySelector(`[data-q="${firstParagraph.id}"] textarea`).value = spec.props.prefill_message;
  }
  const trap = el(ctx, "input", "aw-trap");
  trap.type = "text";
  trap.name = "website_hp";
  trap.tabIndex = -1;
  trap.autocomplete = "off";
  trap.setAttribute("aria-hidden", "true");
  form.appendChild(trap);
  const consentWrap = el(ctx, "label", "aw-consent");
  const consent = el(ctx, "input");
  consent.type = "checkbox";
  consent.id = `${n}-consent`;
  consentWrap.htmlFor = consent.id;
  consentWrap.appendChild(consent);
  consentWrap.appendChild(el(ctx, "span", "", def.consent || ctx.consentText || "I agree to send these details to the organisation."));
  form.appendChild(consentWrap);
  const submit = el(ctx, "button", "aw-action aw-primary", def.submit || "Submit");
  submit.type = "submit";
  form.appendChild(submit);
  const status = el(ctx, "p", "aw-status");
  status.setAttribute("role", "status");
  form.appendChild(status);
  form.addEventListener("submit", async (event) => {
    event.preventDefault();
    const values = answers(form, def);
    for (const section of def.sections) {
      for (const q of section.questions) {
        const v = values[q.id];
        const empty = Array.isArray(v) ? v.length === 0 : !String(v).trim();
        const wrap = form.querySelector(`[data-q="${q.id}"]`);
        const control = wrap.querySelector("input, textarea, select");
        if ((q.required && empty) || (!empty && control && control.checkValidity && !control.checkValidity())) {
          wrap.classList.add("aw-q-error");
          status.textContent = q.required && empty ? `Please answer: ${q.label}` : `Please check: ${q.label}`;
          (control || wrap).focus();
          return;
        }
        wrap.classList.remove("aw-q-error");
      }
    }
    if (!consent.checked) {
      status.textContent = "Please tick the box to agree before sending.";
      consent.focus();
      return;
    }
    submit.disabled = true;
    status.textContent = "Sending…";
    try {
      const result = await ctx.actions.submitForm(spec.props.form, { answers: values, consent: true, website_hp: trap.value });
      if (!result || result.ok !== true) {
        throw new Error((result && result.message) || "not sent");
      }
      form.classList.add("aw-sent");
      for (const c of form.querySelectorAll("input, textarea, select, button")) {
        c.disabled = true;
      }
      status.textContent = result.message || def.thanks || "Thanks! Your response has been sent.";
    } catch (error) {
      submit.disabled = false;
      status.textContent = `Sorry, it didn't send: ${cleanText(String(error.message || error), 160)}.`;
    }
  });
  return form;
}

function leadForm(spec, ctx, booking) {
  formCount += 1;
  const n = `aw-f${formCount}`;
  const p = spec.props;
  const form = el(ctx, "form", "aw-card aw-form");
  // The form checks itself, so a missing field or consent gets a visible, announced message.
  form.noValidate = true;
  form.appendChild(el(ctx, "h4", "aw-card-title", p.title || PURPOSE_TITLES[p.purpose] || "Get in touch"));
  if (p.intro) {
    form.appendChild(el(ctx, "p", "aw-meta", p.intro));
  }
  const input = (type, name, required, extra = {}) => {
    const i = el(ctx, type === "textarea" ? "textarea" : "input");
    if (type !== "textarea") {
      i.type = type;
    }
    i.name = name;
    i.required = required;
    Object.assign(i, extra);
    return i;
  };
  const name = field(ctx, form, `${n}-name`, "Your name", input("text", "name", true, { maxLength: 100, autocomplete: "name" }));
  const email = field(ctx, form, `${n}-email`, "Email", input("email", "email", true, { maxLength: 150, autocomplete: "email" }));
  const phone = field(ctx, form, `${n}-phone`, "Phone (optional)", input("tel", "phone", false, { maxLength: 30, autocomplete: "tel" }));
  const date = booking ? field(ctx, form, `${n}-date`, "Preferred date and time", input("text", "preferred", false, { maxLength: 80 })) : null;
  const message = field(ctx, form, `${n}-msg`, "Message", input("textarea", "message", true, { maxLength: 2000, rows: 3 }));
  if (p.prefill_message) {
    message.value = p.prefill_message;
  }
  // Bots fill every field; people never see this one.
  const trap = input("text", "website", false, { tabIndex: -1, autocomplete: "off" });
  trap.className = "aw-trap";
  trap.setAttribute("aria-hidden", "true");
  form.appendChild(trap);
  const consentWrap = el(ctx, "label", "aw-consent");
  const consent = input("checkbox", "consent", true);
  consent.id = `${n}-consent`;
  consentWrap.htmlFor = consent.id;
  consentWrap.appendChild(consent);
  consentWrap.appendChild(el(ctx, "span", "", ctx.consentText || "I agree to send these details to the organisation so they can reply to me."));
  form.appendChild(consentWrap);
  const submit = el(ctx, "button", "aw-action aw-primary", "Send");
  submit.type = "submit";
  form.appendChild(submit);
  const status = el(ctx, "p", "aw-status");
  status.setAttribute("role", "status");
  form.appendChild(status);
  form.addEventListener("submit", async (event) => {
    event.preventDefault();
    if (!consent.checked) {
      status.textContent = "Please tick the box to agree before sending.";
      consent.focus();
      return;
    }
    const invalid = [name, email, message].find((control) => control.checkValidity && !control.checkValidity());
    if (invalid) {
      status.textContent = invalid === email ? "Please check your email address." : "Please fill in your name and a message.";
      invalid.focus();
      return;
    }
    submit.disabled = true;
    status.textContent = "Sending…";
    try {
      const result = await ctx.actions.submitLead({
        purpose: p.purpose, name: name.value, email: email.value, phone: phone.value,
        preferred: date ? date.value : "", message: message.value, consent: true, website: trap.value,
      });
      if (!result || result.ok !== true) {
        throw new Error((result && result.message) || "not sent");
      }
      form.classList.add("aw-sent");
      for (const control of form.querySelectorAll("input, textarea, button")) {
        control.disabled = true;
      }
      status.textContent = result.message || "Thanks! Your message has been sent. Someone will reply by email.";
    } catch (error) {
      submit.disabled = false;
      status.textContent = `Sorry, it didn't send: ${cleanText(String(error.message || error), 160)}. You can also use the Contact page.`;
    }
  });
  return form;
}

/**
 * Render validated specs. A renderer that throws is skipped, so one bad component never breaks the answer.
 */
export function renderAll(specs, ctx) {
  const wrap = el(ctx, "div", "aw-components");
  // A component can ask for a follow-up one (after Add to cart: the cart). It goes through validation like any other,
  // and replaces an earlier one of the same type in this answer.
  const local = { ...ctx };
  local.onComponent = (raw) => {
    const result = validate(raw, local);
    if (!result.ok) {
      return;
    }
    const node = RENDERERS[result.spec.type](result.spec, local);
    node.dataset.awType = result.spec.type;
    const old = wrap.querySelector(`[data-aw-type="${result.spec.type}"]`);
    if (old && result.spec.type === "cart_summary") {
      old.replaceWith(node);
    } else {
      wrap.appendChild(node);
    }
    if (ctx.onRendered) {
      ctx.onRendered(node);
    }
  };
  ctx = local;
  for (const spec of specs) {
    try {
      const node = RENDERERS[spec.type](spec, ctx);
      if (node) {
        node.dataset.awType = spec.type;
        wrap.appendChild(node);
      }
    } catch (error) {
      console.warn("agent-widget: component not shown", spec.type, error);
    }
  }
  return wrap.childElementCount ? wrap : null;
}

/**
 * Fallback mode (no model): components by rule. Answer items whose URL is a record in a mapped collection become
 * cards; a question matching a rule becomes that rule's component.
 *
 * :param answer: { items: [{url}] } from the site's retrieval-only answer.
 * :param question: The visitor's question.
 * :param ctx: The component context; ctx.cardFor maps collection -> type (default events -> event_card,
 *   products -> product_card); ctx.rules is [{ test: RegExp, spec }].
 */
export function ruleComponents(answer, question, ctx) {
  const cardFor = ctx.cardFor || { events: "event_card", listings: "listing_card", products: "product_card" };
  const raw = [];
  for (const item of (answer && answer.items) || []) {
    for (const [collection, type] of Object.entries(cardFor)) {
      const row = ((ctx.records || {})[collection] || []).find((r) => r.url && r.url === item.url);
      if (row) {
        raw.push({ type, id: row.id });
        break;
      }
    }
  }
  for (const rule of ctx.rules || []) {
    if (rule.test.test(String(question || ""))) {
      const spec = rule.build ? rule.build(String(question || ""), ctx) : rule.spec;
      // A rule may return one spec or several (for example a card per product named).
      for (const one of Array.isArray(spec) ? spec : spec ? [spec] : []) {
        raw.push(one);
      }
    }
  }
  return validateAll(raw.slice(0, 4), ctx).specs;
}

/**
 * Pick products for a kit from the words of a question (fallback mode and the kit rule).
 *
 * :param question: The visitor's question.
 * :param products: The site's product records.
 * :param synonyms: { word: [product-name words] }, e.g. { ball: ["ball"], soccer: ["ball"], bottle: ["bottle"] }.
 * :param defaults: Product-name words for a complete kit when no item is named, e.g. ["cap", "jersey", "ball", "bottle"].
 * :return: Product ids, one per item asked for, in stock only.
 */
export function pickProducts(question, products, synonyms = {}, defaults = []) {
  const words = String(question || "").toLowerCase().match(/[a-z]+/g) || [];
  const wanted = [];
  for (const w of words) {
    // The word as typed, then its singular forms: hoodies -> hoodie, boxes -> box, scarves -> scarf.
    const forms = [w, w.replace(/s$/, ""), w.replace(/es$/, ""), w.replace(/ves$/, "f")];
    const key = forms.find((f) => synonyms[f]);
    for (const target of key ? synonyms[key] : []) {
      if (!wanted.includes(target)) {
        wanted.push(target);
      }
    }
  }
  const list = wanted.length ? wanted : defaults;
  const ids = [];
  for (const target of list) {
    const hit = products.find((p) => p.in_stock !== "no" && p.in_stock !== false
      && new RegExp(`\\b${target}`, "i").test(p.name) && !ids.includes(String(p.id)));
    if (hit) {
      ids.push(String(hit.id));
    }
  }
  return ids;
}
