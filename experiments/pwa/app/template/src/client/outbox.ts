// The send queue (generalised from HomeBase apps/web/src/lib/ticks.ts and the outbox in PRD v0.35 §2.6):
// a change is sent at once; if the phone is offline it waits in storage and goes before the next read or on
// reconnect. Each command carries an idempotency key made when the person acted, so a retry after a lost answer
// is applied once. Storage and the network call are passed in, so tests run the same code without a browser.

import type { Command, CommandResult } from "../contracts.ts";

export interface OutboxStore {
  getItem(key: string): string | null;
  setItem(key: string, value: string): void;
}

/** Sends one command. Answers the result, or null when the network failed and it should wait. */
export type SendCommand = (command: Command) => Promise<CommandResult | null>;

export function createOutbox(store: OutboxStore, key = "pwa:outbox") {
  const read = (): Command[] => {
    try {
      const v = JSON.parse(store.getItem(key) ?? "[]");
      return Array.isArray(v) ? (v as Command[]) : [];
    } catch {
      return [];
    }
  };
  const save = (list: Command[]) => store.setItem(key, JSON.stringify(list));

  return {
    pending: read,
    /** Adds a command, made now with a fresh key unless it already has one. Same key twice is kept once. */
    add(command: Omit<Command, "id"> & { id?: string }): Command {
      const full: Command = { ...command, id: command.id ?? crypto.randomUUID(), madeAt: command.madeAt ?? new Date().toISOString() };
      const list = read();
      if (!list.some((c) => c.id === full.id)) list.push(full);
      save(list);
      return full;
    },
    /**
     * Sends every waiting command in order. A command leaves the queue when the server answered at all (applied,
     * a duplicate, or refused for good); it stays when the network failed, and so do the ones after it, so order
     * holds. Returns what was settled and how many are left.
     */
    async flush(send: SendCommand): Promise<{ settled: CommandResult[]; left: number }> {
      const list = read();
      const settled: CommandResult[] = [];
      while (list.length) {
        const r = await send(list[0]!);
        if (!r) break;
        settled.push(r);
        list.shift();
        save(list);
      }
      return { settled, left: list.length };
    },
  };
}

export type Outbox = ReturnType<typeof createOutbox>;

/** A send over fetch to the template Worker. 5xx and network failures wait; any other answer settles. */
export const fetchSend =
  (fetcher: typeof fetch, base = ""): SendCommand =>
  async (command) => {
    try {
      const res = await fetcher(`${base}/api/commands`, { method: "POST", headers: { "content-type": "application/json" }, body: JSON.stringify(command) });
      if (res.status >= 500) return null;
      const body = (await res.json().catch(() => null)) as CommandResult | { error?: string } | null;
      if (body && "ok" in body) return body;
      return { ok: false, id: command.id, status: (res.status as 400) || 400, error: (body as { error?: string } | null)?.error ?? `HTTP ${res.status}` };
    } catch {
      return null;
    }
  };
