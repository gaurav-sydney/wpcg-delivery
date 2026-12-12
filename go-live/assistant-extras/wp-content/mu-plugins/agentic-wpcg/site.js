import { boot } from "./runtime/index.js";
import { registerActions } from "./site-actions.js";

export class AssistantMount {
  static GREETING = "I can answer questions about WPCG’s published community listings, events, partner offers, news and local information.";
  static DIALOGS = {};

  static wireStarters() {
    const root = document.querySelector("#assistant");
    if (!root) return;
    const starters = root.querySelector(".assistant-starters");
    const input = root.querySelector("#ns-input");
    const send = root.querySelector("#ns-send");
    const messages = root.querySelector("#ns-msgs");
    if (starters && messages && !starters.dataset.mounted) {
      starters.dataset.mounted = "1";
      starters.classList.add("assistant-suggestions");
      messages.appendChild(starters);
      const keepAtEnd = () => {
        if (messages.lastElementChild !== starters) messages.appendChild(starters);
        if (starters.classList.contains("is-pending")) window.setTimeout(() => starters.classList.remove("is-pending"), 700);
      };
      new MutationObserver(keepAtEnd).observe(messages, { childList: true });
    }
    root.querySelectorAll("[data-starter]").forEach((button) => {
      if (button.dataset.wired === "1") return;
      button.dataset.wired = "1";
      button.addEventListener("click", () => {
        const target = root.querySelector("#ns-input");
        const submit = root.querySelector("#ns-send");
        if (target) target.value = button.dataset.starter || "";
        button.closest(".assistant-suggestions")?.classList.add("is-pending");
        if (submit) submit.click();
        else root.querySelector("#assistant-settings")?.click();
        target?.focus();
      });
    });
    if (!input || !send) return;
  }

  static wireShell() {
    const root = document.querySelector("#assistant");
    const launcher = root?.querySelector("#assistant-launcher");
    const panel = root?.querySelector("#assistant-panel");
    const close = root?.querySelector("#assistant-close");
    const settings = root?.querySelector("#assistant-settings");
    const drawer = root?.querySelector("#assistant-drawer");
    const drawerClose = root?.querySelector("#assistant-drawer-close");
    if (!root || !launcher || !panel || !close || launcher.dataset.wired === "1") return;
    launcher.dataset.wired = "1";
    const setPanel = (open) => {
      panel.hidden = !open;
      launcher.setAttribute("aria-expanded", String(open));
      launcher.classList.toggle("is-open", open);
      if (open) window.setTimeout(() => root.querySelector("#ns-input")?.focus(), 0);
    };
    const setDrawer = (open) => {
      if (!drawer) return;
      drawer.hidden = !open;
      settings?.setAttribute("aria-expanded", String(open));
    };
    launcher.addEventListener("click", (event) => { event.preventDefault(); event.stopPropagation(); setPanel(panel.hidden); });
    close.addEventListener("click", (event) => { event.preventDefault(); event.stopPropagation(); setPanel(false); });
    settings?.addEventListener("click", (event) => { event.preventDefault(); event.stopPropagation(); setDrawer(drawer.hidden); });
    drawerClose?.addEventListener("click", (event) => { event.preventDefault(); event.stopPropagation(); setDrawer(false); });
  }
  static async start() {
    AssistantMount.wireShell();
    AssistantMount.wireStarters();
    const status = document.querySelector("#assistant-status");
    const siteBase = new URL("./", import.meta.url).href;
    try {
      const booted = await boot("#agent-app", {
        originUrl: siteBase,
        sandboxWorkerUrl: new URL("runtime/sandbox-worker.js", siteBase).href,
      });
      await registerActions(booted.actions);
      AssistantMount.engine = booted.engine;
      AssistantMount.wireStarters();
      AssistantMount.wireLauncher();
      status.textContent = booted.engine.byokKey && booted.engine.byokKey !== "demo"
        ? "Assistant connected to this page."
        : "Assistant needs your AI provider key. Add it in AI model settings below.";
      const first = document.querySelector("#ns-msgs .ns-msg.bot");
      if (first && booted.engine.byokKey && booted.engine.byokKey !== "demo") first.textContent = AssistantMount.GREETING;
      return booted.engine;
    } catch (error) {
      status.textContent = "The assistant could not load. You can still use the site directly.";
      console.error("WPCG assistant startup failed", error);
      return null;
    }
  }
}

if (typeof window !== "undefined") await AssistantMount.start();
