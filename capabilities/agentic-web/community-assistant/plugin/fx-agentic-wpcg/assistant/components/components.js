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
  cart_summary: {
    description: "The visitor's current cart with a go-to-checkout button. Show after adding to cart or when the visitor asks about the cart or checkout.",
    props: {},
  },
  lead_form: {
    description: "A short form that sends the visitor's details to the organisation, after the visitor consents. Use when the visitor wants to volunteer, get involved, ask the organisation something it must answer personally, or be contacted.",
    props: {
      purpose: { type: "enum", required: true, values: ["volunteer", "enquiry", "join", "partner", "feedback"] },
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
  if (def.ref && props.ids) {
    spec.records = props.ids.map((id) => findRecord(ctx, def.ref, id)).filter(Boolean);
    if (!spec.records.length) {
      return { ok: false, reason: `no ${def.ref} records for those ids` };
    }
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
    const key = `${result.spec.type}:${result.spec.props.id || (result.spec.props.ids || []).join(",") || result.spec.props.purpose || ""}`;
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
export function replyTool(enabled) {
  const types = enabled.filter((t) => COMPONENTS[t]);
  const itemProps = { type: { type: "string", enum: types, description: types.map((t) => `${t}: ${COMPONENTS[t].description}`).join(" | ") } };
  for (const t of types) {
    for (const [name, rule] of Object.entries(COMPONENTS[t].props)) {
      if (itemProps[name]) {
        if (rule.type === "enum") {
          itemProps[name].enum = [...new Set([...(itemProps[name].enum || []), ...rule.values])];
        }
        continue;
      }
      itemProps[name] = rule.type === "ids" ? { type: "array", items: { type: "string" }, maxItems: rule.max }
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
    for (const r of spec.records) {
      const li = el(ctx, "li");
      li.appendChild(el(ctx, "span", "aw-meta", when(ctx, r.start || r.date, null)));
      li.append(" ");
      li.appendChild(link(ctx, r.url, r.name) || ctx.document.createTextNode(r.name || ""));
      if (r.venue) {
        li.appendChild(el(ctx, "span", "aw-meta", ` · ${r.venue}`));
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
    body.appendChild(el(ctx, "p", "aw-price", r.price || ""));
    body.appendChild(el(ctx, "p", "aw-meta", r.availability || ""));
    if (ctx.actions && ctx.actions.addToCart && r.in_stock !== false) {
      const button = el(ctx, "button", "aw-action aw-primary", "Add to cart");
      button.type = "button";
      button.addEventListener("click", async () => {
        button.disabled = true;
        button.textContent = "Adding…";
        try {
          await ctx.actions.addToCart(r.id);
          button.textContent = "Added";
          ctx.onComponent && ctx.onComponent({ type: "cart_summary", props: {} });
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
        list.appendChild(el(ctx, "li", "", `${item.quantity} × ${cleanText(item.name, 80)} — ${cleanText(String(item.total || ""), 20)}`));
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
  const cardFor = ctx.cardFor || { events: "event_card", products: "product_card" };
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
      raw.push(rule.spec);
    }
  }
  return validateAll(raw.slice(0, 4), ctx).specs;
}
