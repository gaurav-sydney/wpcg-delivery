// Opening a screen on the phone (generalised from HomeBase apps/web/src/ui/Shell.tsx callTool): draw the kept copy
// now, ask the server with that copy's revision whether it changed, and redraw only when it did. A change from this
// phone drops every kept copy, queues the command and sends it.

import type { Command, CommandResult, ScreenEnvelope } from "../contracts.ts";
import type { KeptStore } from "./kept.ts";
import type { Outbox, SendCommand } from "./outbox.ts";

export interface ScreenClientOptions {
  kept: KeptStore;
  outbox: Outbox;
  send: SendCommand;
  fetcher?: typeof fetch;
  base?: string;
  /** Called with a screen's newer data after a background check found a change. */
  onChange?: (screen: string, data: unknown) => void;
  /** A copy the server confirmed this recently is not checked again (HomeBase: 3 s). */
  recheckMs?: number;
}

export function createScreenClient(o: ScreenClientOptions) {
  const fetcher = o.fetcher ?? fetch;
  const base = o.base ?? "";
  const recheck = o.recheckMs ?? 3000;
  const checkedAt = new Map<string, number>();
  const key = (screen: string) => `screen:${screen}`;

  async function ask(screen: string, have?: string): Promise<{ unchanged: true; rev: string } | ScreenEnvelope> {
    const q = have ? `?rev=${encodeURIComponent(have)}` : "";
    const res = await fetcher(`${base}/api/screens/${encodeURIComponent(screen)}${q}`, { headers: { accept: "application/json" } });
    if (!res.ok) throw new Error(`HTTP ${res.status}`);
    return (await res.json()) as { unchanged: true; rev: string } | ScreenEnvelope;
  }

  return {
    /** The screen's data: from the phone when it holds a fresh copy (checked in the background), else from the server. */
    async open(screen: string): Promise<unknown> {
      const k = key(screen);
      const local = await o.kept.get(k);
      if (local) {
        if (Date.now() - (checkedAt.get(k) ?? 0) > recheck) {
          checkedAt.set(k, Date.now());
          const g = o.kept.generation();
          void ask(screen, local.rev)
            .then((r) => {
              if (g !== o.kept.generation()) return;
              if ("unchanged" in r) return o.kept.put(k, { ...local, at: Date.now() });
              o.kept.put(k, { rev: r.rev, data: r.data, at: Date.now() });
              o.onChange?.(screen, r.data);
            })
            .catch(() => undefined);
        }
        return local.data;
      }
      const g = o.kept.generation();
      const r = await ask(screen);
      if ("unchanged" in r) throw new Error("The server answered unchanged to a first read.");
      if (g === o.kept.generation()) {
        o.kept.put(k, { rev: r.rev, data: r.data, at: Date.now() });
        checkedAt.set(k, Date.now());
      }
      return r.data;
    },
    /** A change: queued with its key, every kept copy dropped, then the queue is sent. */
    async act(command: Omit<Command, "id"> & { id?: string }): Promise<{ queued: Command; settled: CommandResult[]; left: number }> {
      const queued = o.outbox.add(command);
      o.kept.drop();
      const r = await o.outbox.flush(o.send);
      return { queued, ...r };
    },
    /** Sends anything still waiting (call on load and on the browser's "online" event). */
    flush: () => o.outbox.flush(o.send),
  };
}
