// FRACTEDGE agent widget: one grounded generate call (decisions D1, D5, D7, D8).
//
// Retrieval happens before this call, on the site, at no cost. This sends one OpenAI-compatible chat completion
// (OpenAI, Anthropic's compatible endpoint, OpenRouter) with the retrieved pages and records, and forces a single
// `reply` function call that carries the answer text, its sources and the components. No tool loop: one call per
// question, capped max_tokens.

import { replyTool, validateAll, cleanText } from "./components.js";

// Small/fast default per provider host (D1). Other providers use the model from the visitor's setup.
export const DEFAULT_MODELS = {
  "api.anthropic.com": "claude-haiku-5-5",
};

function hostOf(url) {
  try {
    return new URL(url).host;
  } catch {
    return "";
  }
}

/**
 * The system prompt: scope, grounding and component rules (site-specific wording comes from config).
 */
export function systemPrompt(config, today) {
  const enabled = config.components || [];
  return [
    `You are ${config.assistantName}, the assistant on the ${config.siteName} website. Today is ${today}.`,
    `Scope: ${config.scope}`,
    "Rules:",
    "- Answer only from the PAGES and RECORDS in the visitor's message. Never invent names, prices, dates, times, venues, discounts or contact details.",
    "- If they do not answer the question, say so briefly, suggest the Contact page, and leave sources empty.",
    `- Out of scope (general knowledge, other organisations, advice): say in one friendly sentence what you can help with instead: ${config.canHelpWith}.`,
    "- Compare dates with today: say whether events are upcoming or past. Never call a past event upcoming.",
    "- Write plain sentences, at most about 90 words. No URLs, record ids, markdown or HTML in the text: links and cards are shown separately.",
    "- When you add components, keep the text to one or two short sentences that answer the question; the cards show the details (times, prices, lists), so never repeat them in the text.",
    "- sources: the URLs of the pages or records you used (at most 3), copied exactly.",
    enabled.length ? `- components: ${componentRules(enabled, config.forms || {}, config.collections || {})}` : "- components: always empty.",
    "- Reply by calling the reply function exactly once.",
  ].join("\n");
}

function componentRules(enabled, forms, collections = {}) {
  const rules = [];
  if (enabled.includes("listing_card")) {
    rules.push("for local businesses or services, add a listing_card per relevant business from the listings records (up to 4)");
  }
  if (enabled.includes("plan_options")) {
    rules.push("when the visitor asks about joining, membership, prices or listing a business as a member, add plan_options (set recommended when one plan clearly fits)");
  }
  if (enabled.includes("subscribe_form")) {
    rules.push("when the visitor wants the newsletter, news or updates by email, add subscribe_form");
  }
  if (enabled.includes("intake_form") && Object.keys(forms).length) {
    const list = Object.entries(forms).map(([id, f]) => `${id} (${f.use})`).join("; ");
    rules.push(`when the visitor wants to do what one of these site forms is for, add one intake_form with that form id, preselect the matching tick-box options and a short prefill_message in their words: ${list}`);
  }
  if (enabled.includes("event_card")) {
    rules.push("for questions about events, add an event_card per relevant event (up to 4; upcoming first, else the most recent)");
  }
  if (enabled.includes("product_card")) {
    rules.push("for products, add a product_card per relevant product (up to 4)");
  }
  if (enabled.includes("record_cards") && Object.keys(collections).length) {
    const list = Object.entries(collections).map(([id, c]) => `${id} (${c.use})`).join("; ");
    rules.push(`for questions about one of these site sections, add record_cards with that collection and the relevant record ids from RECORDS, most relevant first: ${list}`);
  }
  if (enabled.includes("timetable")) {
    rules.push("when the visitor asks when sessions, training or classes run, add timetable (set day if they asked about one day)");
  }
  if (enabled.includes("product_bundle")) {
    rules.push("when the visitor asks for a kit, bundle, set or several products at once, add one product_bundle with one product id per item they asked for (for a complete kit with no items named, pick a sensible starter set from the products) and do not also add product_card for those items. The kit card has an Add all to cart button that puts everything in the visitor's cart in one click: say so positively (for example \"Tap Add all to cart and they go straight into your cart\"), never that you cannot add to the cart");
  }
  if (enabled.includes("cart_summary")) {
    rules.push("after the visitor asks to see the cart or check out, add cart_summary");
  }
  if (enabled.includes("fixture_list")) {
    rules.push("for fixtures, add one fixture_list with the relevant ids");
  }
  if (enabled.includes("lead_form")) {
    rules.push(`when the visitor wants to be contacted or asks something only a person can answer${enabled.includes("intake_form") && Object.keys(forms).length ? ", and no site form above fits," : ""} add one lead_form with the matching purpose and a short prefill_message in the visitor's own words; never add lead_form next to an intake_form`);
  }
  if (enabled.includes("booking_form")) {
    rules.push("for booking requests add one booking_form");
  }
  return `${rules.join("; ")}. Only use ids that appear in RECORDS. Otherwise leave components empty.`;
}

/**
 * The visitor's message: the retrieved context, then the question.
 */
export function userMessage(question, context) {
  const pages = (context.pages || []).map((p, i) => `[${i + 1}] ${p.title} (${p.url})\n${p.text}`).join("\n\n");
  const records = Object.entries(context.records || {})
    .filter(([, rows]) => rows && rows.length)
    .map(([name, rows]) => `${name}:\n${rows.map((r) => JSON.stringify(r)).join("\n")}`)
    .join("\n\n");
  return `PAGES:\n${pages || "(none matched)"}\n\nRECORDS:\n${records || "(none)"}\n\nQUESTION: ${question}`;
}

/**
 * Ask the model once.
 *
 * :param question: The visitor's question.
 * :param context: { pages: [{title, url, text}], records: {collection: [compact rows]} } from the site's retrieval.
 * :param history: Earlier turns as [{role: "user"|"assistant", content}] (text only, the last few).
 * :param llm: { baseUrl, key, model } — the visitor's key from the widget's AI setup.
 * :param config: { siteName, assistantName, scope, canHelpWith, components, maxTokens, timeoutMs, today }.
 * :param componentCtx: The component context (records, enabled, actions) used to validate the specs.
 * :return: { text, sources, specs, dropped, usage, model }.
 */
export async function generate({ question, context, history = [], llm, config, componentCtx, fetchImpl = fetch }) {
  const baseUrl = String(llm.baseUrl || "").replace(/\/$/, "");
  const host = hostOf(baseUrl);
  const model = llm.model || DEFAULT_MODELS[host];
  if (!baseUrl || !model) {
    throw new Error("no AI provider or model configured");
  }
  const tool = replyTool(config.components || [], config.forms || {}, config.collections || {});
  const body = {
    model,
    max_tokens: config.maxTokens || 700,
    messages: [
      { role: "system", content: systemPrompt(config, config.today) },
      ...history.slice(-6),
      { role: "user", content: userMessage(question, context) },
    ],
    tools: [tool],
    tool_choice: { type: "function", function: { name: "reply" } },
  };
  const headers = { "Content-Type": "application/json", Authorization: `Bearer ${llm.key}` };
  if (host === "api.anthropic.com") {
    headers["anthropic-dangerous-direct-browser-access"] = "true";
  }
  const abort = new AbortController();
  const timer = setTimeout(() => abort.abort(), config.timeoutMs || 30000);
  let data;
  try {
    const resp = await fetchImpl(`${baseUrl}/chat/completions`, { method: "POST", headers, body: JSON.stringify(body), signal: abort.signal });
    if (!resp.ok) {
      const detail = await resp.text().catch(() => "");
      throw new Error(`AI provider HTTP ${resp.status} ${cleanText(detail, 160)}`);
    }
    data = await resp.json();
  } finally {
    clearTimeout(timer);
  }
  return parseReply(data, componentCtx, context);
}

/**
 * Turn the provider's response into text, checked sources and validated component specs.
 * A reply without the function call still shows its text; malformed arguments drop the components only.
 */
export function parseReply(data, componentCtx, context) {
  const message = (data && data.choices && data.choices[0] && data.choices[0].message) || {};
  const call = (message.tool_calls || []).find((c) => c.function && c.function.name === "reply");
  let args = null;
  if (call) {
    try {
      args = JSON.parse(call.function.arguments || "{}");
    } catch {
      args = null;
    }
  }
  const text = cleanText((args && args.text) || message.content || "", 1200);
  if (!text) {
    throw new Error("the AI model returned no answer");
  }
  // Sources must be pages or records we gave the model, on this site.
  const allowed = new Set([...(context.pages || []).map((p) => p.url),
    ...Object.values(context.records || {}).flat().map((r) => r && r.url).filter(Boolean)]);
  const sources = [...new Set((args && Array.isArray(args.sources) ? args.sources : []).filter((u) => typeof u === "string" && allowed.has(u)))].slice(0, 3);
  const { specs, dropped } = validateAll(args ? args.components : [], componentCtx);
  if (!args) {
    dropped.push(call ? "reply arguments were not valid JSON" : "the model did not call reply");
  }
  return { text, sources, specs, dropped, usage: data.usage || null, model: data.model || null };
}
