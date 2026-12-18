// Journey PWA template: the contracts every part shares (candidate, harvested from HomeBase, 17 Dec 2026).
//
// A delivery's app is three things over these contracts:
//   - a data port: "give me this screen's JSON" and, optionally, "apply this command once";
//   - a domain pack: its screens, its components and its branding (no code in this template names a domain word);
//   - this template: shell, phone cache, send queue, push, renderer resolution and speed checks.
//
// The port decides where truth lives (D1 records, a WordPress index, anything else). The template never reads a
// record directly: screens arrive as JSON with a revision, and changes leave as commands with an idempotency key.

/** A screen as the server sends it: one JSON per screen, with the revision the phone sends back. */
export interface ScreenEnvelope<D = unknown> {
  /** The screen's name in the pack, e.g. "now", "events" or "item:hub:bills". */
  screen: string;
  /** Short, opaque revision of `data`. The same data always has the same revision. */
  rev: string;
  data: D;
  /** When the server built this copy (ISO time). */
  builtAt?: string;
}

/** What opening a screen answers: the screen, or "unchanged" when the phone already holds this revision. */
export type ScreenAnswer<D = unknown> = { envelope: ScreenEnvelope<D> } | { unchanged: true; rev: string };

/** A change, sent from the phone at most once however often it is retried. */
export interface Command {
  /** Idempotency key, made on the phone when the person acts (a UUID). The server applies a key once. */
  id: string;
  /** What to do, named in the domain pack, e.g. "mark_paid". */
  op: string;
  /** The record or screen it is about, when there is one. */
  target?: string;
  input: Record<string, unknown>;
  /** The revision the person was looking at. A port may refuse a command made against an older one. */
  baseRev?: string;
  /** When the person acted (ISO time on the phone). */
  madeAt?: string;
}

/** What applying a command answers. `duplicate` is true when the key had been applied before. */
export type CommandResult =
  | { ok: true; id: string; duplicate: boolean; rev?: string; screens?: string[] }
  | { ok: false; id: string; status: 400 | 403 | 404 | 405 | 409 | 422 | 500; error: string };

/** Who is asking. Ports that serve the public ignore it; ports with records scope every read and write by it. */
export interface Caller {
  /** The tenant: a household, a club, a community group. */
  scopeId: string;
  /** The person, when the app knows them. */
  memberId?: string;
}

/**
 * The data port. Every delivery plugs one in; the template's Worker and client talk only to this.
 * `apply` is absent on a read-only port, and the Worker then answers 405 to every command.
 */
export interface DataPort {
  readonly id: string;
  readonly screens: readonly string[];
  /** Opens one screen. `have` is the revision the phone holds; answer `unchanged` when it still matches. */
  screen(name: string, caller: Caller, have?: string): Promise<ScreenAnswer>;
  /** Applies one command once. Absent when the port only reads. */
  apply?(command: Command, caller: Caller): Promise<CommandResult>;
  /** Scheduled refresh (a cron tick): rebuild what went out of date. Optional. */
  refresh?(): Promise<void>;
}

/** A component in a domain pack's closed catalogue. The template resolves names and props; the pack draws. */
export interface ComponentSpec<P = Record<string, unknown>> {
  /** One line, so a person or an agent can tell what it shows. */
  description: string;
  /** Returns the props cleaned, or an error. Never throws. */
  check(props: unknown): { ok: true; props: P } | { ok: false; error: string };
}

export type Catalogue = Record<string, ComponentSpec>;

/** One block of a screen: a component name and its props. A screen's data may hold a list of these. */
export interface Block {
  component: string;
  props: unknown;
}

/** Speed budget per screen: database trips (or KV reads) per open, and the JSON size the phone downloads. */
export interface ScreenBudget {
  reads: number;
  bytes: number;
}

export const DEFAULT_BUDGET: ScreenBudget = { reads: 3, bytes: 64_000 };

const NAME = /^[a-z][a-z0-9_:-]{0,79}$/;
const OP = /^[a-z][a-z0-9_]{0,59}$/;

/** True for a screen name the template will route. */
export const isScreenName = (s: unknown): s is string => typeof s === "string" && NAME.test(s);

/** Checks a command from the wire. Returns the command or the reason it isn't one. */
export function parseCommand(value: unknown): { ok: true; command: Command } | { ok: false; error: string } {
  const v = value as Partial<Command> | null;
  if (!v || typeof v !== "object") return { ok: false, error: "A command is a JSON object." };
  if (typeof v.id !== "string" || v.id.length < 8 || v.id.length > 64 || !/^[A-Za-z0-9_-]+$/.test(v.id))
    return { ok: false, error: "A command needs an id of 8 to 64 letters, digits, - or _." };
  if (typeof v.op !== "string" || !OP.test(v.op)) return { ok: false, error: "A command needs an op in snake_case." };
  if (v.target !== undefined && (typeof v.target !== "string" || v.target.length > 120)) return { ok: false, error: "target is a short string." };
  if (!v.input || typeof v.input !== "object" || Array.isArray(v.input)) return { ok: false, error: "input is a JSON object." };
  if (v.baseRev !== undefined && (typeof v.baseRev !== "string" || v.baseRev.length > 40)) return { ok: false, error: "baseRev is a short string." };
  const command: Command = { id: v.id, op: v.op, input: v.input as Record<string, unknown> };
  if (v.target !== undefined) command.target = v.target;
  if (v.baseRev !== undefined) command.baseRev = v.baseRev;
  if (typeof v.madeAt === "string") command.madeAt = v.madeAt.slice(0, 40);
  return { ok: true, command };
}

/** FNV-1a over the JSON text, plus its length: a short revision the phone can send back (HomeBase readmodel.ts). */
export function revisionOf(text: string): string {
  let h = 0x811c9dc5;
  for (let i = 0; i < text.length; i++) {
    h ^= text.charCodeAt(i);
    h = Math.imul(h, 0x01000193) >>> 0;
  }
  return `${h.toString(36)}${text.length.toString(36)}`;
}
