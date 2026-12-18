import { useEffect, useRef, useState } from "react";
import { useOpen } from "../nav";

// Experiment (P-WPCG-7, staging only): the same AG-UI agent and chat as the website's "Agent trial" tab, loaded from
// the website's must-use plugin fx-agui-trial. One module draws both surfaces; this screen only hands it the app's
// settings, the item the visitor last opened (shared state) and the app's own way of opening a page.
// Where the plugin is not installed (live), this mode says so and changes nothing else.

const MODULE = "/wp-content/mu-plugins/fx-agui-trial/chat.js";
const CONFIG = "/wp-json/fx-agui-trial/v1/config?surface=app";
export const FOCUS_KEY = "fx-agui-focus";

export interface TrialFocus {
  title: string;
  url: string;
  kind: string;
  when?: string;
}

/** The item the visitor has open in the app, for the agent ("is this free?"). Kept for this browser tab only. */
export function setTrialFocus(focus: TrialFocus | null) {
  try {
    if (focus) sessionStorage.setItem(FOCUS_KEY, JSON.stringify(focus));
    else sessionStorage.removeItem(FOCUS_KEY);
  } catch {
    // Private mode: the agent just won't know what is open.
  }
}

function readFocus(): TrialFocus | null {
  try {
    return JSON.parse(sessionStorage.getItem(FOCUS_KEY) || "null");
  } catch {
    return null;
  }
}

interface Mounted {
  refreshFocus: () => void;
}

export function AgentTrial({ visible }: { visible: boolean }) {
  const root = useRef<HTMLDivElement>(null);
  const open = useOpen();
  const openRef = useRef(open);
  openRef.current = open;
  const mounted = useRef<Mounted | null>(null);
  const [state, setState] = useState<"idle" | "loading" | "ready" | "missing">("idle");

  useEffect(() => {
    if (!visible || state !== "idle" || !root.current) return;
    setState("loading");
    (async () => {
      try {
        const probe = await fetch(CONFIG, { credentials: "same-origin" });
        if (!probe.ok) throw new Error(String(probe.status));
        // The plugin's versioned address for this deploy (hosting caches the files for a week); same folder only.
        const config = await probe.json().catch(() => ({}));
        const chat = new URL(String(config.chatUrl || MODULE), location.href);
        const url = chat.origin === location.origin && chat.pathname === MODULE ? chat.pathname + chat.search : MODULE;
        const { mountChat } = await import(/* @vite-ignore */ url);
        mounted.current = await mountChat(root.current, {
          surface: "app",
          configUrl: CONFIG,
          getFocus: readFocus,
          openPage: (url: string) => openRef.current(url),
        });
        setState("ready");
      } catch {
        setState("missing");
      }
    })();
  }, [visible, state]);

  useEffect(() => {
    if (visible) mounted.current?.refreshFocus();
  }, [visible]);

  return (
    <div className="agent-trial">
      {state === "missing" ? (
        <div className="empty">
          <strong>Agent trial isn't on this site</strong>
          <span>This experiment runs on the WPCG staging site only.</span>
        </div>
      ) : null}
      {state === "loading" ? <p className="muted">Starting the agent…</p> : null}
      <div ref={root} />
    </div>
  );
}
