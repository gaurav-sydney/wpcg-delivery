// Mounts the WPCG Assistant in the floating launcher the plugin prints in the page footer.
// Based on the agentify-website templates/site.js. The assistant only reads, so it has no
// confirmation dialogs of its own; any partner action gets the runtime's dialog.

/**
 * Boots the browser runtime in the launcher panel.
 */
export class AssistantMount {
  /**
   * The first chat message.
   */
  static GREETING = "Hi! Ask me about Wentworth Point Community Group: local events, businesses and services, partner offers, community news, newsletters or joining WPCG. I answer from the community website and give you the page link.";

  /**
   * No irreversible actions: this assistant only reads.
   */
  static DIALOGS = {};

  /**
   * The last few turns of a model conversation (text only), sent with the next question.
   */
  static history = [];

  /**
   * Wire the launcher, boot the runtime and report the result in the status line.
   *
   * Visitors need no AI key: without one, every question is answered straight from the website
   * index (site-answer.js). With a key the AI model answers, and if the model fails the visitor
   * gets the website answer instead of an error.
   *
   * :return: The runtime engine, or null when boot failed.
   */
  static async start() {
    AssistantMount.wireShell();
    AssistantMount.wireAnswers();
    const status = document.querySelector("#assistant-status");
    const siteBase = new URL("./", import.meta.url).href;
    try {
      // Load the runtime here, so a missing or broken runtime is reported too.
      const { boot } = await import("./runtime/index.js");
      const booted = await boot("#agent-app", {
        originUrl: siteBase,
        sandboxWorkerUrl: new URL("runtime/sandbox-worker.js", siteBase).href,
      });
      AssistantMount.engine = booted.engine;
      AssistantMount.defaultConsent = booted.engine.onConsent;
      booted.engine.onConsent = AssistantMount.consent;
    } catch (error) {
      // The website answers still work without the runtime.
      console.error("WPCG assistant runtime failed; answering from the website only", error);
      AssistantMount.engine = null;
      AssistantMount.basicChat();
    }
    AssistantMount.wireStarters();
    AssistantMount.watchModelErrors();
    AssistantMount.greet();
    if (status) {
      status.textContent = "Ready. Answers come straight from the community website.";
    }
    return AssistantMount.engine;
  }

  /**
   * True when the visitor saved their own AI key, so the AI model should answer.
   */
  static modelReady() {
    const engine = AssistantMount.engine;
    return !!engine && (engine.mockLLM || (!!engine.byokKey && engine.byokKey !== "demo"));
  }

  /**
   * Answer from the website before the runtime sees the question, unless the visitor has an AI key.
   * Listeners run in the capture phase on the document, so they fire before the runtime's own.
   */
  static wireAnswers() {
    if (document.documentElement.dataset.fxAnswers === "1") {
      return;
    }
    document.documentElement.dataset.fxAnswers = "1";
    const take = (event) => {
      const mode = AssistantMount.mode();
      const viaModel = mode === "experimental" && AssistantMount.modelReady();
      if (AssistantMount.modelReady() && mode !== "retrieval" && !viaModel) {
        return;
      }
      event.preventDefault();
      event.stopImmediatePropagation();
      const input = document.querySelector("#ns-input");
      const text = (input?.value || "").trim();
      if (!text) {
        return;
      }
      input.value = "";
      // Once the chat starts, the welcome text gives its room to the answers and cards.
      document.querySelector("#assistant")?.classList.add("has-chat");
      if (viaModel) {
        AssistantMount.askModel(text);
      } else {
        AssistantMount.ask(text);
      }
    };
    document.addEventListener("click", (event) => {
      if (event.target.closest && event.target.closest("#ns-send")) {
        take(event);
      }
    }, true);
    document.addEventListener("keydown", (event) => {
      if (event.target.id === "ns-input" && event.key === "Enter" && !event.isComposing && event.keyCode !== 229) {
        take(event);
      }
    }, true);
  }

  /**
   * Show the visitor's question and the website's answer.
   *
   * :param text: The question.
   * :param note: Optional line shown above the answer.
   * :param replace: Optional bubble to fill instead of adding a new one.
   */
  static async ask(text, note = "", replace = null) {
    const messages = document.querySelector("#ns-msgs");
    if (!messages) {
      return;
    }
    if (!replace) {
      const mine = document.createElement("div");
      mine.className = "ns-msg user";
      mine.textContent = text;
      messages.appendChild(mine);
    }
    const bubble = replace || document.createElement("div");
    bubble.className = "ns-msg bot fx-answer";
    bubble.textContent = "Looking on the community website…";
    if (!replace) {
      messages.appendChild(bubble);
    }
    messages.scrollTop = messages.scrollHeight;
    try {
      const { SiteAnswer } = await import("./site-answer.js");
      const answer = await SiteAnswer.answer(text);
      AssistantMount.render(bubble, answer, note);
      if (AssistantMount.mode() !== "standard") {
        await AssistantMount.addRuleCards(bubble, answer, text);
      }
    } catch (error) {
      console.error("WPCG website answer failed", error);
      bubble.textContent = "Sorry, I can't search the website right now. Please use the Contact page: ";
      const link = document.createElement("a");
      link.href = "/contact/";
      link.textContent = "Contact us";
      bubble.appendChild(link);
    }
    messages.scrollTop = messages.scrollHeight;
  }

  /**
   * Fill a bubble with an answer: a lead line, a list (each item linked to its page) and related links.
   */
  static render(bubble, answer, note) {
    bubble.textContent = "";
    if (note) {
      const small = document.createElement("p");
      small.className = "fx-answer-note";
      small.textContent = note;
      bubble.appendChild(small);
    }
    const lead = document.createElement("p");
    lead.textContent = answer.lead;
    bubble.appendChild(lead);
    if (answer.items.length) {
      const list = document.createElement("ul");
      for (const item of answer.items) {
        const li = document.createElement("li");
        const href = AssistantMount.safeUrl(item.url);
        if (href) {
          const a = document.createElement("a");
          a.href = href;
          a.textContent = item.text;
          li.appendChild(a);
        } else {
          li.textContent = item.text;
        }
        list.appendChild(li);
      }
      bubble.appendChild(list);
    }
    const links = answer.links.map((l) => ({ ...l, href: AssistantMount.safeUrl(l.url) })).filter((l) => l.href);
    if (links.length) {
      const more = document.createElement("p");
      more.className = "fx-answer-links";
      more.append(answer.found ? "More on the website: " : "");
      links.forEach((l, i) => {
        if (i) {
          more.append(" · ");
        }
        const a = document.createElement("a");
        a.href = l.href;
        a.textContent = l.title;
        more.appendChild(a);
      });
      bubble.appendChild(more);
    }
  }

  /**
   * The site's assistant mode (agent-widget D4): "standard", "experimental" or "retrieval".
   */
  static mode() {
    const config = globalThis.FX_AGENTIC_WPCG || {};
    return ["experimental", "retrieval"].includes(config.mode) ? config.mode : "standard";
  }

  /**
   * The visitor's AI setup from the widget's settings: provider URL, key and model.
   * A known provider without a chosen model uses its small default (D1).
   */
  static async llm() {
    const engine = AssistantMount.engine;
    const key = engine && engine.byokKey;
    if (!key || key === "demo") {
      return null;
    }
    const { providerForApiKey } = await import("./runtime/ui.js");
    const { DEFAULT_MODELS } = await import("./components/generate.js");
    const preset = providerForApiKey(key);
    const baseUrl = engine.routerOverride || (preset && preset.router) || "";
    let host = "";
    try {
      host = new URL(baseUrl).host;
    } catch {
      return null;
    }
    // Saving a key records the provider's preset model as if chosen; only a different model is the visitor's choice.
    const chosen = engine.modelOverride && !(preset && engine.modelOverride === preset.model) ? engine.modelOverride : "";
    const model = chosen || DEFAULT_MODELS[host] || (preset && preset.model) || "";
    return baseUrl && model ? { baseUrl, key, model } : null;
  }

  /**
   * What the components may show and do on this site.
   */
  static async componentContext() {
    const { SiteSearch } = await import("./site-actions.js");
    const { SiteAnswer } = await import("./site-answer.js");
    const snapshot = await SiteSearch.load();
    const config = globalThis.FX_AGENTIC_WPCG || {};
    const forms = config.forms && typeof config.forms === "object" ? config.forms : {};
    const post = (url, payload) => AssistantMount.submitLead(url, payload);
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
    return {
      document,
      enabled: config.components || ["event_card", "lead_form"],
      forms,
      records: { ...(snapshot.records || {}), plans: AssistantMount.plans(snapshot, SiteAnswer) },
      today: config.today || SiteSearch.today(),
      sameHost: AssistantMount.safeUrl,
      formatDate: (value) => SiteAnswer.when(value),
      formatTime: (value) => new Date(String(value).replace(" ", "T")).toLocaleTimeString("en-AU", { hour: "numeric", minute: "2-digit" }),
      consentText: "I agree to send these details to Wentworth Point Community Group so they can reply to me by email.",
      subscribeTitle: "Get the WPCG newsletter",
      subscribeIntro: "What's happening in Wentworth Point, in your inbox. Unsubscribe any time.",
      subscribeConsent: "Yes, send me the WPCG newsletter by email.",
      // Fallback (no model): the same actions by rule.
      rules: [
        { test: /\b(offer|teach|run|host|start)\b.*\b(class|classes|workshop|activity|course|lessons?)\b|\b(class|classes|workshop|course|lessons?)\b.*\b(offer|teach|run|host)\b/i, spec: { type: "intake_form", form: "contribute", preselect: ["Class"] } },
        { test: /\b(submit|share|offer|add|post|give)\b.*\b(deals?|discounts?)\b|\b(deals?|discounts?)\b.*\b(submit|share|offer|add|post)\b/i, spec: { type: "intake_form", form: "contribute", preselect: ["Business deal"] } },
        { test: /\b(list|add|register|include)\b.*\b(my|our|a) (business|shop|store|cafe|restaurant|company)\b/i, spec: { type: "intake_form", form: "list_your_business" } },
        { test: /\b(volunteer\w*|help out|get involved|lend a hand|contribute|guest post)\b/i, spec: { type: "intake_form", form: "contribute" } },
        { test: /\b(join|membership|become a member|sign me up|member(ship)? (fee|cost|price))\b/i, spec: { type: "plan_options" } },
        { test: /\b(newsletter|subscribe|mailing list|updates by email|email updates)\b/i, spec: { type: "subscribe_form" } },
      ],
      actions,
    };
  }

  /**
   * Membership and donation plans from the index, with the Join page's own wording (name, who it suits, benefits)
   * matched by price and kind: a donation plan only takes a donation card's wording, a membership plan a
   * membership card's. Donation plans get donation: true.
   */
  static plans(snapshot, SiteAnswer) {
    const rows = ((snapshot.records || {}).plans || []).map((p) => ({ ...p }));
    const isDonation = (text) => (SiteAnswer.DONATION || /\bdonat(e|ion|ions)\b/i).test(String(text || ""));
    let options = [];
    try {
      options = (SiteAnswer.cards ? SiteAnswer.cards(snapshot) : SiteAnswer.memberships(snapshot)).options || [];
    } catch {
      options = [];
    }
    for (const plan of rows) {
      plan.donation = isDonation(plan.name);
      const amount = Number(plan.price);
      const match = options.find((o) => Boolean(o.donation) === plan.donation
        && Number(String(o.price).replace(/[^\d.]/g, "").replace(/\.$/, "")) === amount);
      if (match) {
        plan.label = match.name;
        plan.who = match.who;
        plan.perks = match.perks;
      }
    }
    return rows;
  }

  /**
   * Send a lead or booking form to the plugin's endpoint (one email to the group, after consent).
   */
  static async submitLead(url, payload) {
    const resp = await fetch(url, {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      credentials: "same-origin",
      body: JSON.stringify(payload),
    });
    const data = await resp.json().catch(() => ({}));
    if (!resp.ok || data.ok !== true) {
      throw new Error(data.message || `the website answered ${resp.status}`);
    }
    return data;
  }

  /**
   * Fallback mode: cards by rule under a website answer (no model).
   */
  static async addRuleCards(bubble, answer, question) {
    try {
      const { ruleComponents, renderAll } = await import("./components/components.js");
      const ctx = await AssistantMount.componentContext();
      const node = renderAll(ruleComponents(answer, question, ctx), ctx);
      if (node) {
        bubble.appendChild(node);
      }
    } catch (error) {
      console.warn("WPCG assistant: cards not shown", error);
    }
  }

  /**
   * What the model sees: the best passages for the question and compact site records.
   */
  static async modelContext(question) {
    const { SiteSearch } = await import("./site-actions.js");
    const { SiteAnswer } = await import("./site-answer.js");
    const snapshot = await SiteSearch.load();
    const search = await SiteSearch.search({ query: question, limit: 6 });
    // The website's own answer (topic rules: memberships, offers, directory, events) is free and often exact.
    const site = await SiteAnswer.answer(question).catch(() => null);
    const pick = (row, keys) => Object.fromEntries(keys.filter((k) => row[k]).map((k) => [k, k === "summary" ? String(row[k]).slice(0, 160) : row[k]]));
    const records = snapshot.records || {};
    const pages = search.results.map((r) => ({ title: r.title, url: r.url, text: r.excerpt }));
    if (site && site.found) {
      const first = site.items.find((i) => i.url) || site.links[0];
      if (first && first.url) {
        pages.unshift({ title: "What the website says", url: first.url,
          text: [site.lead, ...site.items.map((i) => `- ${i.text}${i.url ? ` (${i.url})` : ""}`)].join("\n").slice(0, 1500) });
      }
    }
    const events = [...SiteSearch.upcomingEvents(records.events || []), ...SiteSearch.pastEvents(records.events || []).slice(0, 10)];
    const q = String(question).toLowerCase();
    const directory = SiteAnswer.KINDS.test(q) || /\b(business(es)?|directory|listing|local|shop|store|service|recommend|find|near|where can i|who (can|does)|cafe|restaurant|trade)/.test(q);
    const places = /\b(venue|where|address|located|location|park|hall|centre|center|get there|parking)\b/.test(q);
    if (snapshot.contact && !pages.some((p) => p.url === snapshot.contact.url)) {
      pages.push({ title: snapshot.contact.title || "Contact", url: snapshot.contact.url, text: "The group's contact page." });
    }
    return {
      pages,
      records: {
        events: events.map((r) => pick(r, ["id", "name", "url", "start", "end", "venue", "cost", "categories"])),
        // Listings and venues only when the question is about them (D8: keep each call small).
        listings: directory ? (records.listings || []).map((r) => pick(r, ["id", "name", "url", "tags", "area"])) : [],
        partner_offers: (records.partner_offers || []).map((r) => pick(r, ["id", "name", "url", "business", "offer", "discount", "ends", "status"])),
        plans: (records.plans || []).map((r) => pick(r, ["id", "name", "price_label", "period", "url"])),
        venues: places ? (records.venues || []).map((r) => pick(r, ["id", "name", "url", "address"])) : [],
      },
    };
  }

  /**
   * Experimental mode with a visitor key: one grounded model call that returns the answer, its sources and typed
   * components (agent-widget D1, D5, D7). On any model failure the visitor gets the website answer instead.
   */
  static async askModel(text) {
    const messages = document.querySelector("#ns-msgs");
    if (!messages) {
      return;
    }
    const mine = document.createElement("div");
    mine.className = "ns-msg user";
    mine.textContent = text;
    messages.appendChild(mine);
    const bubble = document.createElement("div");
    bubble.className = "ns-msg bot fx-answer fx-model";
    bubble.textContent = "Thinking…";
    messages.appendChild(bubble);
    messages.scrollTop = messages.scrollHeight;
    try {
      const [{ generate }, llm, context, ctx] = await Promise.all([
        import("./components/generate.js"), AssistantMount.llm(), AssistantMount.modelContext(text), AssistantMount.componentContext(),
      ]);
      if (!llm) {
        throw new Error("no AI setup");
      }
      const config = globalThis.FX_AGENTIC_WPCG || {};
      const reply = await generate({
        question: text,
        context,
        history: AssistantMount.history,
        llm,
        componentCtx: ctx,
        config: {
          siteName: "Wentworth Point Community Group (WPCG)",
          assistantName: "the WPCG Assistant",
          scope: "Wentworth Point Community Group: its events, the local business directory, partner offers, community news, newsletters, membership and how to get involved.",
          canHelpWith: "WPCG events, local businesses in the directory, partner offers, community news, membership and volunteering",
          components: ctx.enabled,
          forms: Object.fromEntries(Object.entries(ctx.forms).map(([id, f]) => [id, { use: f.use }])),
          today: ctx.today,
          maxTokens: 700,
        },
      });
      await AssistantMount.guarantee(reply, text, ctx);
      AssistantMount.renderModel(bubble, reply, context, ctx);
      AssistantMount.history.push({ role: "user", content: text }, { role: "assistant", content: reply.text });
      AssistantMount.history = AssistantMount.history.slice(-6);
      if (reply.dropped.length) {
        console.info("WPCG assistant: components not shown:", reply.dropped);
      }
    } catch (error) {
      console.error("WPCG assistant model answer failed", error);
      await AssistantMount.ask(text, "The AI model didn't respond, so here is what the community website says.", bubble);
    }
    messages.scrollTop = messages.scrollHeight;
  }

  /**
   * Clear site actions never depend on the model's choice: when the question matches a site rule (join, newsletter,
   * offer a class, submit a deal, list a business, volunteer), that component is shown and its options ticked, in
   * addition to what the model chose.
   */
  static async guarantee(reply, question, ctx) {
    const { ruleComponents, MAX_COMPONENTS } = await import("./components/components.js");
    for (const rule of ruleComponents({ items: [] }, question, ctx)) {
      const same = reply.specs.find((s) => s.type === rule.type && (s.props.form || "") === (rule.props.form || ""));
      if (same) {
        if (rule.props.preselect) {
          same.props.preselect = [...new Set([...(same.props.preselect || []), ...rule.props.preselect])];
        }
      } else if (reply.specs.length < MAX_COMPONENTS) {
        reply.specs.push(rule);
      }
    }
  }

  /**
   * Show a model reply: the text, the components, then the source links.
   */
  static renderModel(bubble, reply, context, ctx) {
    bubble.textContent = "";
    for (const para of reply.text.split(/\n{2,}/)) {
      const p = document.createElement("p");
      p.textContent = para;
      bubble.appendChild(p);
    }
    import("./components/components.js").then(({ renderAll }) => {
      const node = renderAll(reply.specs, ctx);
      if (node) {
        bubble.insertBefore(node, bubble.querySelector(".fx-answer-links"));
      }
    });
    const titles = new Map([...context.pages.map((p) => [p.url, p.title]),
      ...Object.values(context.records).flat().map((r) => [r.url, r.name])]);
    const links = reply.sources.map((url) => ({ url: AssistantMount.safeUrl(url), title: titles.get(url) || "Source" })).filter((l) => l.url);
    if (links.length) {
      const more = document.createElement("p");
      more.className = "fx-answer-links";
      more.append(links.length > 1 ? "Sources: " : "Source: ");
      links.forEach((l, i) => {
        if (i) {
          more.append(" · ");
        }
        const a = document.createElement("a");
        a.href = l.url;
        a.textContent = l.title;
        more.appendChild(a);
      });
      bubble.appendChild(more);
    }
  }

  /**
   * Only web links on this site go into answers.
   */
  static safeUrl(url) {
    try {
      const parsed = new URL(url, location.href);
      return /^https?:$/.test(parsed.protocol) && parsed.host === location.host ? parsed.href : "";
    } catch {
      return "";
    }
  }

  /**
   * When a visitor with a key gets a model error ("⚠️ LLM HTTP 502 …"), answer from the website instead.
   */
  static watchModelErrors() {
    const messages = document.querySelector("#ns-msgs");
    if (!messages || messages.dataset.fxWatch === "1") {
      return;
    }
    messages.dataset.fxWatch = "1";
    new MutationObserver((changes) => {
      for (const change of changes) {
        for (const node of change.addedNodes) {
          if (node.nodeType !== 1 || !node.classList.contains("bot") || node.classList.contains("fx-answer")) {
            continue;
          }
          if (!/^⚠️/.test(node.textContent || "")) {
            continue;
          }
          const asked = [...messages.querySelectorAll(".ns-msg.user")].pop();
          if (asked) {
            AssistantMount.ask(asked.textContent, "The AI model didn't respond, so here is what the community website says.", node);
          }
        }
      }
    }).observe(messages, { childList: true });
  }

  /**
   * A plain chat box for when the runtime cannot load, so website answers still work.
   */
  static basicChat() {
    const slot = document.querySelector('#agent-app [data-ns-slot="chat"]');
    if (!slot || document.querySelector("#ns-msgs")) {
      return;
    }
    slot.innerHTML = '<div class="ns-msgs" id="ns-msgs"><div class="ns-msg bot"></div></div>'
      + '<div class="ns-inputbar"><input id="ns-input" class="ns-input" placeholder="Ask about events, local businesses, offers…" aria-label="Your question" /><button id="ns-send" class="ns-send" type="button">Send</button></div>';
  }

  /**
   * Replace the runtime's general first chat message with GREETING.
   */
  static greet() {
    const first = document.querySelector("#ns-msgs .ns-msg.bot");
    if (first) {
      first.textContent = AssistantMount.GREETING;
    }
  }

  /**
   * Show the runtime's consent card for a partner site and keep focus sensible.
   *
   * :param info: What the card shows.
   * :return: "allow", "always" or "decline".
   */
  static async consent(info) {
    const answer = AssistantMount.defaultConsent(info);
    const cards = document.querySelectorAll("#ns-msgs .ns-consent");
    const card = cards[cards.length - 1];
    const title = card ? card.querySelector(".ns-consent-title") : null;
    if (title) {
      card.setAttribute("role", "group");
      card.setAttribute("aria-label", title.textContent);
      title.tabIndex = -1;
      title.focus();
    }
    const decision = await answer;
    if (document.activeElement === document.body || document.activeElement === null) {
      document.querySelector("#ns-input")?.focus();
    }
    return decision;
  }

  /**
   * Open and close the launcher panel and the AI settings drawer.
   */
  static wireShell() {
    const root = document.querySelector("#assistant");
    const launcher = root?.querySelector("#assistant-launcher");
    const panel = root?.querySelector("#assistant-panel");
    const close = root?.querySelector("#assistant-close");
    const settings = root?.querySelector("#assistant-settings");
    const drawer = root?.querySelector("#assistant-drawer");
    const drawerClose = root?.querySelector("#assistant-drawer-close");
    if (!root || !launcher || !panel || !close || launcher.dataset.wired === "1") {
      return;
    }
    launcher.dataset.wired = "1";
    const setPanel = (open) => {
      panel.hidden = !open;
      launcher.setAttribute("aria-expanded", String(open));
      launcher.classList.toggle("is-open", open);
      if (open) {
        window.setTimeout(() => root.querySelector("#ns-input")?.focus(), 0);
      }
    };
    const setDrawer = (open) => {
      if (!drawer) {
        return;
      }
      drawer.hidden = !open;
      settings?.setAttribute("aria-expanded", String(open));
    };
    launcher.addEventListener("click", (event) => { event.preventDefault(); event.stopPropagation(); setPanel(panel.hidden); });
    close.addEventListener("click", (event) => { event.preventDefault(); event.stopPropagation(); setPanel(false); });
    settings?.addEventListener("click", (event) => { event.preventDefault(); event.stopPropagation(); setDrawer(drawer.hidden); });
    drawerClose?.addEventListener("click", (event) => { event.preventDefault(); event.stopPropagation(); setDrawer(false); });
    document.addEventListener("keydown", (event) => {
      if (event.key === "Escape" && !panel.hidden) {
        setPanel(false);
        launcher.focus();
      }
    });
  }

  /**
   * Put the starter questions in the chat and send one when clicked.
   */
  static wireStarters() {
    const root = document.querySelector("#assistant");
    if (!root) {
      return;
    }
    const starters = root.querySelector(".assistant-starters");
    const messages = root.querySelector("#ns-msgs");
    if (starters && messages && !starters.dataset.mounted) {
      starters.dataset.mounted = "1";
      starters.classList.add("assistant-suggestions");
      messages.appendChild(starters);
      new MutationObserver(() => {
        if (messages.lastElementChild !== starters) {
          messages.appendChild(starters);
        }
      }).observe(messages, { childList: true });
    }
    root.querySelectorAll("[data-starter]").forEach((button) => {
      if (button.dataset.wired === "1") {
        return;
      }
      button.dataset.wired = "1";
      button.addEventListener("click", () => {
        const input = root.querySelector("#ns-input");
        const send = root.querySelector("#ns-send");
        if (input) {
          input.value = button.dataset.starter || "";
        }
        if (send) {
          send.click();
        } else {
          root.querySelector("#assistant-settings")?.click();
        }
        input?.focus();
      });
    });
  }
}

// Boot only in a browser. Node tests import this file.
if (typeof window !== "undefined") {
  await AssistantMount.start();
}
