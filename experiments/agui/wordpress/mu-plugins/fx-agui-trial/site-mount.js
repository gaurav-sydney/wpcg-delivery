// The website surface: adds an "Agent trial" tab to the WPCG chatbot's panel and mounts the AG-UI chat there.
// The chatbot itself is not changed: its own tab ("Website assistant") stays as it was.
import { mountChat } from "./chat.js?v=6b8cdf1449";

const config = globalThis.FX_AGUI_TRIAL || {};

function start() {
  const panel = document.querySelector("#assistant-panel");
  const conversation = panel && panel.querySelector(".assistant-conversation");
  if (!panel || !conversation || panel.querySelector(".fx-agui-switch")) {
    return;
  }
  const tabs = document.createElement("div");
  tabs.className = "fx-agui-switch";
  tabs.setAttribute("role", "tablist");
  const mk = (label) => {
    const b = document.createElement("button");
    b.type = "button";
    b.setAttribute("role", "tab");
    b.textContent = label;
    return b;
  };
  const classic = mk("Website assistant");
  const trial = mk("Agent trial");
  tabs.append(classic, trial);
  const box = document.createElement("div");
  box.className = "fx-agui-site-box";
  conversation.before(tabs);
  conversation.after(box);
  let mounted = null;
  const show = async (useTrial) => {
    classic.setAttribute("aria-selected", String(!useTrial));
    trial.setAttribute("aria-selected", String(useTrial));
    conversation.hidden = useTrial;
    box.hidden = !useTrial;
    try {
      localStorage.setItem("fx-agui-tab", useTrial ? "trial" : "classic");
    } catch {
      // Private mode: the tab just isn't remembered.
    }
    if (useTrial && !mounted) {
      mounted = await mountChat(box, { surface: "site", configUrl: config.configUrl, getFocus: () => config.focus || null });
    }
  };
  classic.addEventListener("click", () => show(false));
  trial.addEventListener("click", () => show(true));
  let saved = "trial";
  try {
    saved = localStorage.getItem("fx-agui-tab") || "trial";
  } catch {
    saved = "trial";
  }
  show(saved === "trial");
  // ?agui=open opens the panel straight away, for a link that lands on the trial.
  if (/[?&]agui=open\b/.test(location.search)) {
    document.querySelector("#assistant-launcher")?.click();
  }
}

if (document.readyState === "loading") {
  document.addEventListener("DOMContentLoaded", start);
} else {
  start();
}
