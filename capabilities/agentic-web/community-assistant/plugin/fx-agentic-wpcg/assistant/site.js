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
      if (AssistantMount.modelReady()) {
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
      AssistantMount.ask(text);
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
      AssistantMount.render(bubble, await SiteAnswer.answer(text), note);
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
