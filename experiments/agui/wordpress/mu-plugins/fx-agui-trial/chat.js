// The AG-UI chat surface: one renderer for every front end (the website's chat widget and the app's Ask screen).
// It knows nothing about how the agent works. It sends a RunAgentInput, reads the AG-UI events that come back and
// draws them: streamed text, a progress line per tool call, cards (the WPCG chatbot's own component set), a Yes /
// Not now card when a run stops on an interrupt, and what the agent knows the visitor has open (shared state).
//
// mountChat(root, { surface: "site" | "app", configUrl, getFocus?, openPage? })

import { BrowserAgent } from "./agent.js?v=da2436fff8";
import { EventType, ThreadStore } from "./events.js?v=da2436fff8";
import { demoModel } from "./demo.js?v=da2436fff8";
import { openAiCompatible, providerFor } from "./llm.js?v=da2436fff8";
import { toolLabel, wpcgInstructions, wpcgTools } from "./tools.js?v=da2436fff8";

const KEY_STORE = "fx-agui-llm";

function h(tag, className, text) {
  const node = document.createElement(tag);
  if (className) {
    node.className = className;
  }
  if (text !== undefined) {
    node.textContent = text;
  }
  return node;
}

function addCss(href, id) {
  if (!document.getElementById(id)) {
    const link = h("link");
    link.id = id;
    link.rel = "stylesheet";
    link.href = href;
    document.head.appendChild(link);
  }
}

function readSetup() {
  try {
    return JSON.parse(localStorage.getItem(KEY_STORE) || sessionStorage.getItem(KEY_STORE) || "null");
  } catch {
    return null;
  }
}

function saveSetup(setup, remember) {
  localStorage.removeItem(KEY_STORE);
  sessionStorage.removeItem(KEY_STORE);
  if (setup) {
    (remember ? localStorage : sessionStorage).setItem(KEY_STORE, JSON.stringify(setup));
  }
}

/** Everything the agent and the cards need from the site: index, component set and the site's form endpoints. */
async function loadSite(config) {
  const base = config.pluginUrl;
  // "?agui" keeps these module instances apart from the chatbot's own, so loading this index never changes the
  // chatbot's.
  const [{ SiteSearch }, { SiteAnswer }, components] = await Promise.all([
    import(`${base}site-actions.js?agui`), import(`${base}site-answer.js?agui`), import(`${base}components/components.js?agui`),
  ]);
  const resp = await fetch(config.contentUrl, { credentials: "omit" });
  if (!resp.ok) {
    throw new Error(`The website index is unavailable (HTTP ${resp.status}).`);
  }
  const snapshot = await resp.json();
  SiteSearch.useSnapshot(snapshot);
  if (config.today) {
    const [y, m, d] = config.today.split("-").map(Number);
    SiteSearch.now = () => new Date(y, m - 1, d, 12);
  }
  const plans = ((snapshot.records || {}).plans || []).map((p) => ({ ...p }));
  try {
    const options = SiteAnswer.memberships(snapshot).options || [];
    for (const plan of plans) {
      const match = options.find((o) => Number(String(o.price).replace(/[^\d.]/g, "").replace(/\.$/, "")) === Number(plan.price));
      if (match) {
        Object.assign(plan, { label: match.name, who: match.who, perks: match.perks });
      }
    }
  } catch {
    // The plans still show with the index's names.
  }
  const post = async (url, payload) => {
    const r = await fetch(url, { method: "POST", headers: { "Content-Type": "application/json" }, credentials: "same-origin", body: JSON.stringify(payload) });
    const data = await r.json().catch(() => ({}));
    if (!r.ok || data.ok !== true) {
      throw new Error(data.message || `the website answered ${r.status}`);
    }
    return data;
  };
  const forms = config.forms && typeof config.forms === "object" ? config.forms : {};
  const actions = {};
  if (config.leadUrl) {
    actions.submitLead = (payload) => post(config.leadUrl, payload);
  }
  if (config.formUrl && Object.keys(forms).length) {
    actions.submitForm = (id, payload) => post(config.formUrl + encodeURIComponent(id), payload);
  }
  if (config.subscribeUrl) {
    actions.subscribe = (payload) => post(config.subscribeUrl, payload);
  }
  const sameHost = (url) => {
    try {
      const u = new URL(url, location.href);
      return /^https?:$/.test(u.protocol) && u.host === location.host ? u.href : "";
    } catch {
      return "";
    }
  };
  const componentCtx = {
    document,
    enabled: ["event_card", "listing_card", "plan_options", "subscribe_form", "intake_form", "lead_form"],
    forms,
    records: { ...(snapshot.records || {}), plans },
    // The app's index also carries what the home page features (its deals are fresher than the index's offers).
    home: snapshot.home && typeof snapshot.home === "object" ? snapshot.home : null,
    today: config.today || SiteSearch.today(),
    sameHost,
    formatDate: (v) => SiteAnswer.when(v),
    formatTime: (v) => new Date(String(v).replace(" ", "T")).toLocaleTimeString("en-AU", { hour: "numeric", minute: "2-digit" }),
    consentText: "I agree to send these details to Wentworth Point Community Group so they can reply to me by email.",
    subscribeTitle: "Get the WPCG newsletter",
    subscribeIntro: "What's happening in Wentworth Point, in your inbox. Unsubscribe any time.",
    subscribeConsent: "Yes, send me the WPCG newsletter by email.",
    actions,
  };
  return { SiteSearch, components, componentCtx, today: componentCtx.today };
}

/** The component a confirmed action opens (the same forms the chatbot shows). */
function actionSpecs(action, forms) {
  const contribute = Object.prototype.hasOwnProperty.call(forms, "contribute");
  switch (action) {
    case "join": return [{ type: "plan_options" }];
    case "newsletter": return [{ type: "subscribe_form" }];
    case "volunteer": return contribute ? [{ type: "intake_form", form: "contribute" }] : [{ type: "lead_form", purpose: "volunteer" }];
    case "offer_class": return contribute ? [{ type: "intake_form", form: "contribute", preselect: ["Class"] }] : [{ type: "lead_form", purpose: "enquiry" }];
    case "submit_deal": return contribute ? [{ type: "intake_form", form: "contribute", preselect: ["Business deal"] }] : [{ type: "lead_form", purpose: "partner" }];
    case "list_business": return Object.prototype.hasOwnProperty.call(forms, "list_your_business") ? [{ type: "intake_form", form: "list_your_business" }] : [{ type: "lead_form", purpose: "partner" }];
    case "enquiry": return [{ type: "lead_form", purpose: "enquiry" }];
    default: return [];
  }
}

export async function mountChat(root, options) {
  const surface = options.surface === "app" ? "app" : "site";
  const config = await (await fetch(options.configUrl, { credentials: "same-origin" })).json();
  addCss(`${config.pluginUrl}components/components.css?v=${encodeURIComponent(config.version || "")}`, "fx-agui-components-css");
  addCss(`${config.trialUrl}chat.css?v=${encodeURIComponent(config.trialVersion || "")}`, "fx-agui-chat-css");

  root.textContent = "";
  root.classList.add("fx-agui", `fx-agui-${surface}`);
  const head = h("div", "fx-agui-head");
  const badge = h("span", "fx-agui-badge", "Agent trial · AG-UI");
  const setupBtn = h("button", "fx-agui-link", "AI key");
  setupBtn.type = "button";
  head.append(badge, setupBtn);
  const setupBox = h("div", "fx-agui-setup");
  const focusLine = h("p", "fx-agui-focus");
  focusLine.hidden = true;
  const log = h("div", "fx-agui-log");
  log.setAttribute("aria-live", "polite");
  const starters = h("div", "fx-agui-starters");
  const form = h("form", "fx-agui-input");
  const input = h("input");
  input.type = "text";
  input.placeholder = "Ask about events, local businesses, deals…";
  input.setAttribute("aria-label", "Your question");
  const send = h("button", "fx-agui-send", "Send");
  form.append(input, send);
  const trace = h("details", "fx-agui-trace");
  const traceSummary = h("summary", "", "AG-UI events (0)");
  const traceList = h("ol");
  trace.append(traceSummary, traceList);
  root.append(head, setupBox, focusLine, log, starters, form, trace);

  let site;
  try {
    site = await loadSite(config);
  } catch (error) {
    log.append(h("p", "fx-agui-error", `The agent couldn't load the website index: ${error.message}`));
    return null;
  }

  // The model: the visitor's own key, or the scripted demo.
  let setup = readSetup();
  function model() {
    if (setup && setup.demo) {
      return demoModel();
    }
    if (setup && setup.key) {
      return openAiCompatible({ key: setup.key, model: setup.model || undefined });
    }
    return null;
  }
  function drawSetup(open) {
    setupBox.textContent = "";
    setupBox.hidden = !open;
    const m = model();
    badge.textContent = m ? `Agent trial · AG-UI · ${m.label}` : "Agent trial · AG-UI";
    if (!open) {
      return;
    }
    setupBox.append(h("p", "", "Your own AI key runs this agent in your browser. It is kept only in this browser, on this site, and sent only to the provider it belongs to."));
    const key = h("input");
    key.type = "password";
    key.placeholder = "Paste an Anthropic, OpenAI, OpenRouter, Google or Groq key";
    key.autocomplete = "off";
    key.setAttribute("aria-label", "AI key");
    const modelIn = h("input");
    modelIn.type = "text";
    modelIn.placeholder = "Model (optional)";
    modelIn.value = (setup && setup.model) || "";
    modelIn.setAttribute("aria-label", "Model");
    const hint = h("p", "fx-agui-small", "");
    key.addEventListener("input", () => {
      const p = providerFor(key.value);
      hint.textContent = p ? `${p.label}; default model ${p.model}.` : key.value ? "Not a key I recognise." : "";
    });
    const rememberWrap = h("label", "fx-agui-small");
    const remember = h("input");
    remember.type = "checkbox";
    remember.checked = true;
    rememberWrap.append(remember, " Remember on this device (the website chat and the app share it)");
    const row = h("div", "fx-agui-row");
    const save = h("button", "fx-agui-primary", "Use my key");
    save.type = "button";
    save.addEventListener("click", () => {
      if (!providerFor(key.value)) {
        hint.textContent = "Paste a key from one of the providers listed.";
        return;
      }
      setup = { key: key.value.trim(), model: modelIn.value.trim() };
      saveSetup(setup, remember.checked);
      drawSetup(false);
      refreshAgent();
    });
    const demo = h("button", "", "Try the demo (no AI)");
    demo.type = "button";
    demo.addEventListener("click", () => {
      setup = { demo: true };
      saveSetup(setup, true);
      drawSetup(false);
      refreshAgent();
    });
    const forget = h("button", "fx-agui-link", "Forget key");
    forget.type = "button";
    forget.addEventListener("click", () => {
      setup = null;
      saveSetup(null);
      drawSetup(true);
      refreshAgent();
    });
    row.append(save, demo, forget);
    setupBox.append(key, modelIn, hint, rememberWrap, row);
  }
  setupBtn.addEventListener("click", () => drawSetup(setupBox.hidden));

  let agent = null;
  function refreshAgent() {
    const llm = model();
    agent = llm ? new BrowserAgent({ llm, tools: wpcgTools(site), instructions: (s) => wpcgInstructions(s, site.today) }) : null;
    send.disabled = !agent;
    input.disabled = !agent;
    input.placeholder = agent ? "Ask about events, local businesses, deals…" : "Add your AI key (or try the demo) to start";
  }
  drawSetup(!setup);
  refreshAgent();

  const store = new ThreadStore({ surface, focus: null, shown: [] });
  function syncFocus() {
    const focus = options.getFocus ? options.getFocus() : null;
    store.state.surface = surface;
    store.state.focus = focus && focus.title ? focus : null;
    showFocus();
  }
  function showFocus() {
    const f = store.state.focus;
    focusLine.hidden = !f;
    focusLine.textContent = f ? `The agent can see you have open: ${f.title}` : "";
  }
  syncFocus();

  for (const q of (surface === "app" ? ["What's on this week?", "Find a local painter", "Any member deals?", "I'd like to join WPCG"] : ["What's on this week?", "Is this event free?", "Find a local painter", "I'd like to join WPCG"])) {
    const b = h("button", "", q);
    b.type = "button";
    b.addEventListener("click", () => ask(q));
    starters.append(b);
  }

  let events = 0;
  function traceEvent(evt) {
    events += 1;
    traceSummary.textContent = `AG-UI events (${events})`;
    const extra = evt.toolCallName || evt.stepName || (evt.outcome && evt.outcome.type) || (evt.delta && typeof evt.delta === "string" ? JSON.stringify(evt.delta.slice(0, 24)) : "") || (evt.type === "STATE_DELTA" ? evt.delta.map((d) => `${d.op} ${d.path}`).join(", ") : "");
    traceList.append(h("li", "", `${evt.type}${extra ? ` · ${extra}` : ""}`));
    while (traceList.childElementCount > 80) {
      traceList.firstElementChild.remove();
    }
  }

  let busy = false;
  async function ask(text) {
    const q = String(text || "").trim();
    if (!q || busy || !agent) {
      return;
    }
    input.value = "";
    starters.hidden = true;
    log.append(h("div", "fx-agui-msg fx-agui-user", q));
    syncFocus();
    await play(store.userInput(q));
  }

  // One run: read its events and draw them.
  async function play(runInput) {
    busy = true;
    send.disabled = true;
    const bubbles = new Map();
    const calls = new Map();
    const thinking = h("p", "fx-agui-thinking", "Thinking…");
    log.append(thinking);
    let finished = null;
    try {
      for await (const evt of agent.run(runInput)) {
        store.apply(evt);
        traceEvent(evt);
        switch (evt.type) {
          case EventType.TEXT_MESSAGE_START: {
            const b = h("div", "fx-agui-msg fx-agui-bot");
            bubbles.set(evt.messageId, b);
            log.insertBefore(b, thinking);
            break;
          }
          case EventType.TEXT_MESSAGE_CONTENT:
            bubbles.get(evt.messageId)?.append(evt.delta);
            break;
          case EventType.TOOL_CALL_START: {
            const row = h("div", "fx-agui-tool");
            calls.set(evt.toolCallId, { name: evt.toolCallName, args: "", row });
            if (evt.toolCallName !== "request_action") {
              row.textContent = `⋯ ${toolLabel(evt.toolCallName)}`;
              log.insertBefore(row, thinking);
            }
            break;
          }
          case EventType.TOOL_CALL_ARGS: {
            const c = calls.get(evt.toolCallId);
            if (c) {
              c.args += evt.delta;
            }
            break;
          }
          case EventType.TOOL_CALL_END: {
            const c = calls.get(evt.toolCallId);
            if (!c) {
              break;
            }
            try {
              c.parsed = JSON.parse(c.args || "{}");
            } catch {
              c.parsed = {};
            }
            if (c.name === "show_cards") {
              // Generative UI: the cards are drawn from the tool call itself, through the component set.
              const { specs } = site.components.validateAll((c.parsed.cards || []).slice(0, 4), { ...site.componentCtx, enabled: ["event_card", "listing_card"] });
              const node = site.components.renderAll(specs, site.componentCtx);
              c.row.textContent = "";
              c.row.className = "fx-agui-cards";
              if (node) {
                c.row.append(node);
                wireCardLinks(node);
              }
            } else if (c.name !== "request_action") {
              c.row.textContent = `⋯ ${toolLabel(c.name, c.parsed)}`;
            }
            break;
          }
          case EventType.TOOL_CALL_RESULT: {
            const c = calls.get(evt.toolCallId);
            if (c && c.name !== "show_cards" && c.name !== "request_action") {
              c.row.textContent = `✓ ${toolLabel(c.name, c.parsed)}`;
              c.row.classList.add("done");
            }
            break;
          }
          case EventType.STATE_SNAPSHOT:
          case EventType.STATE_DELTA:
            showFocus();
            break;
          case EventType.RUN_FINISHED:
            finished = evt;
            break;
          case EventType.RUN_ERROR:
            log.insertBefore(h("p", "fx-agui-error", `The agent stopped: ${evt.message}`), thinking);
            break;
          default:
            break;
        }
        log.scrollTop = log.scrollHeight;
      }
    } finally {
      thinking.remove();
      busy = false;
      send.disabled = !agent;
    }
    if (finished && finished.outcome && finished.outcome.type === "interrupt") {
      for (const it of finished.outcome.interrupts) {
        confirmCard(it, calls.get(it.toolCallId));
      }
    }
    log.scrollTop = log.scrollHeight;
  }

  // Human in the loop: a run that stopped on an interrupt waits here for Yes or Not now, then a new run resumes.
  function confirmCard(interrupt, call) {
    const args = (call && call.parsed) || {};
    const card = h("div", "fx-agui-confirm");
    card.append(h("strong", "", interrupt.message || "Go ahead?"));
    if (args.why) {
      card.append(h("p", "fx-agui-small", args.why));
    }
    const row = h("div", "fx-agui-row");
    const yes = h("button", "fx-agui-primary", "Yes");
    const no = h("button", "", "Not now");
    yes.type = "button";
    no.type = "button";
    row.append(yes, no);
    card.append(row);
    log.append(card);
    const answer = async (approved) => {
      yes.disabled = true;
      no.disabled = true;
      card.classList.add("answered");
      row.replaceWith(h("p", "fx-agui-small", approved ? "You said yes." : "You said not now."));
      let done = "";
      if (approved) {
        done = act(args, card);
      }
      await play(store.input({ resume: [{ interruptId: interrupt.id, status: approved ? "resolved" : "cancelled", payload: { approved, done } }] }));
    };
    yes.addEventListener("click", () => answer(true));
    no.addEventListener("click", () => answer(false));
    yes.focus();
  }

  // The confirmed action: show the site's own form in the chat, or open a page. Nothing is sent from here: a form
  // sends only when the visitor fills it in and presses its button.
  function act(args, card) {
    if (args.action === "open_page") {
      const url = site.componentCtx.sameHost(args.url || "");
      if (!url) {
        return "That page isn't on the WPCG website, so it wasn't opened.";
      }
      if (options.openPage) {
        options.openPage(url);
      } else {
        window.open(url, "_blank", "noopener");
      }
      return "The page is open.";
    }
    const { specs, dropped } = site.components.validateAll(actionSpecs(args.action, site.componentCtx.forms), site.componentCtx);
    const node = site.components.renderAll(specs, site.componentCtx);
    if (node) {
      card.after(node);
      wireCardLinks(node);
      return `The ${args.action.replace("_", " ")} form is open in the chat. Nothing is sent until the visitor fills it in and presses its button.`;
    }
    return `That form isn't available here (${dropped.join("; ") || "no form"}).`;
  }

  // In the app, a card's own page opens in the app's detail screen.
  function wireCardLinks(node) {
    if (!options.openPage) {
      return;
    }
    node.addEventListener("click", (e) => {
      const a = e.target.closest && e.target.closest("a[href]");
      if (a && site.componentCtx.sameHost(a.href) && !/checkout|\/join/.test(a.href) && !a.closest("form")) {
        e.preventDefault();
        options.openPage(a.href);
      }
    });
  }

  form.addEventListener("submit", (e) => {
    e.preventDefault();
    ask(input.value);
  });
  return { ask, store, refreshFocus: syncFocus };
}
