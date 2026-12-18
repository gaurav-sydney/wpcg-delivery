// D1 data port: records in D1 are the truth, screens are kept rows (src/server/screens.ts), and a command is applied
// once, in one batch with its log row and the scope's epoch bump. This is HomeBase's C0 design (read_model,
// read_model_epoch, one D1 batch per write, idempotency keys) with the table and column names made configuration,
// so HomeBase can plug its existing tables in when it moves onto the template (step 4) and a new delivery gets
// d1.sql. The pack supplies one builder per screen and one handler per command; nothing here names a domain word.

import type { Caller, Command, CommandResult, DataPort } from "../src/contracts.ts";
import { checkScreens, openKeptScreen, type Build, type ScreenRowStore } from "../src/server/screens.ts";
import type { SubscriptionStore } from "../src/server/push.ts";
import type { PushTarget } from "../src/server/webpush.ts";

export interface D1Tables {
  /** Kept screens: (scope, member_id, key) -> stamp, epoch, revision, data. HomeBase: read_model. */
  screens: string;
  /** One epoch per scope, moved on by every write. HomeBase: read_model_epoch. */
  epochs: string;
  /** Applied command ids per scope. */
  commands: string;
  /** Push devices: id, scope, member_id, endpoint (unique), keys JSON. HomeBase: push_subscription. */
  subscriptions: string;
  /** The scope column in every table. HomeBase: its tenant id column. */
  scope: string;
}

export const DEFAULT_TABLES: D1Tables = { screens: "screen_model", epochs: "screen_epoch", commands: "command_log", subscriptions: "push_subscription", scope: "scope_id" };

export interface BuildContext {
  db: D1Database;
  caller: Caller;
  /** The full screen name asked for, e.g. "item:42" for the "item" builder. */
  name: string;
}

export type CommandHandler = (
  command: Command,
  ctx: { db: D1Database; caller: Caller },
) => Promise<{ ok: true; statements: D1PreparedStatement[]; screens?: string[] } | { ok: false; status: 400 | 403 | 404 | 409 | 422; error: string }>;

export interface D1PortConfig {
  id: string;
  db: D1Database;
  tables?: Partial<D1Tables>;
  /** One builder per screen. A name "item:42" uses the "item" builder. */
  screens: Record<string, (ctx: BuildContext) => Promise<unknown>>;
  /** One handler per op. Leave empty for a read-only D1 app. */
  commands?: Record<string, CommandHandler>;
  /** What else makes a kept row out of date: app version, migration count, the hour or the day. */
  stamp: (key: string, caller: Caller) => string;
}

const IDENT = /^[a-z_][a-z0-9_]{0,62}$/;

function tablesOf(t?: Partial<D1Tables>): D1Tables {
  const tables = { ...DEFAULT_TABLES, ...t };
  for (const [k, v] of Object.entries(tables)) if (!IDENT.test(v)) throw new Error(`D1 table setting ${k} is not a plain name: ${v}`);
  return tables;
}

/** The kept-screen rows in D1: one statement for the head (epoch and row together). */
export function d1ScreenStore(db: D1Database, t: D1Tables): ScreenRowStore {
  const head = (withData: boolean) => `SELECT COALESCE((SELECT epoch FROM ${t.epochs} WHERE ${t.scope} = ?1), 0) AS cur,
    r.stamp AS stamp, r.epoch AS epoch, r.revision AS revision, ${withData ? "r.data" : "NULL"} AS data
    FROM (SELECT 1) LEFT JOIN ${t.screens} r ON r.${t.scope} = ?1 AND r.member_id = ?2 AND r.key = ?3`;
  type Head = { cur: number; stamp: string | null; epoch: number | null; revision: string | null; data: string | null };
  return {
    async head(caller, key, withData) {
      const h = await db.prepare(head(withData)).bind(caller.scopeId, caller.memberId ?? "", key).first<Head>();
      if (!h) return null;
      return { epoch: h.cur, row: h.revision ? { stamp: h.stamp ?? "", epoch: h.epoch ?? -1, rev: h.revision, data: h.data } : null };
    },
    async data(caller, key) {
      const r = await db.prepare(`SELECT data FROM ${t.screens} WHERE ${t.scope} = ? AND member_id = ? AND key = ?`).bind(caller.scopeId, caller.memberId ?? "", key).first<{ data: string }>();
      return r?.data ?? null;
    },
    async keep(caller, key, row) {
      await db
        .prepare(
          `INSERT INTO ${t.screens} (${t.scope}, member_id, key, stamp, epoch, revision, data) VALUES (?1, ?2, ?3, ?4, ?5, ?6, ?7)
           ON CONFLICT (${t.scope}, member_id, key) DO UPDATE SET stamp = excluded.stamp, epoch = excluded.epoch, revision = excluded.revision, data = excluded.data`,
        )
        .bind(caller.scopeId, caller.memberId ?? "", key, row.stamp, row.epoch, row.rev, row.data)
        .run();
    },
    async keys(caller) {
      const { results } = await db.prepare(`SELECT key FROM ${t.screens} WHERE ${t.scope} = ? AND member_id = ? ORDER BY key`).bind(caller.scopeId, caller.memberId ?? "").all<{ key: string }>();
      return results.map((r) => r.key);
    },
  };
}

/** The statement that marks every kept screen in a scope out of date. Put it in the same batch as the write. */
export const moveEpoch = (db: D1Database, t: D1Tables, scopeId: string) =>
  db.prepare(`INSERT INTO ${t.epochs} (${t.scope}, epoch) VALUES (?1, 1) ON CONFLICT (${t.scope}) DO UPDATE SET epoch = epoch + 1`).bind(scopeId);

export function d1Port(config: D1PortConfig): DataPort & { check(caller: Caller): ReturnType<typeof checkScreens> } {
  const t = tablesOf(config.tables);
  const store = d1ScreenStore(config.db, t);
  const builderFor = (name: string) => config.screens[name] ?? config.screens[name.split(":")[0]!];
  const build =
    (name: string, caller: Caller): Build =>
    async () => {
      const b = builderFor(name);
      if (!b) return { ok: false, status: 404, error: "No such screen." };
      try {
        return { ok: true, value: await b({ db: config.db, caller, name }) };
      } catch (error) {
        return { ok: false, status: 500, error: (error as Error).message };
      }
    };

  async function logged(caller: Caller, id: string): Promise<string | null> {
    const r = await config.db.prepare(`SELECT result FROM ${t.commands} WHERE ${t.scope} = ? AND id = ?`).bind(caller.scopeId, id).first<{ result: string }>();
    return r?.result ?? null;
  }

  const port: DataPort & { check(caller: Caller): ReturnType<typeof checkScreens> } = {
    id: config.id,
    screens: Object.keys(config.screens),
    async screen(name, caller, have) {
      const r = await openKeptScreen(store, caller, name, config.stamp(name, caller), have, build(name, caller));
      if ("ok" in r) throw new Error(r.error);
      return r;
    },
    check: (caller) => checkScreens(store, caller, (key) => config.stamp(key, caller), (key) => build(key, caller)),
  };

  if (config.commands && Object.keys(config.commands).length) {
    const handlers = config.commands;
    port.apply = async (command, caller): Promise<CommandResult> => {
      const seen = await logged(caller, command.id);
      if (seen) return { ...(JSON.parse(seen) as CommandResult & { ok: true }), duplicate: true };
      const handler = Object.prototype.hasOwnProperty.call(handlers, command.op) ? handlers[command.op] : undefined;
      if (!handler) return { ok: false, id: command.id, status: 404, error: `No command ${command.op}.` };
      const h = await handler(command, { db: config.db, caller });
      if (!h.ok) return { ok: false, id: command.id, status: h.status, error: h.error };
      const result: CommandResult = { ok: true, id: command.id, duplicate: false, ...(h.screens ? { screens: h.screens } : {}) };
      const log = config.db
        .prepare(`INSERT INTO ${t.commands} (${t.scope}, id, op, member_id, result) VALUES (?, ?, ?, ?, ?)`)
        .bind(caller.scopeId, command.id, command.op, caller.memberId ?? "", JSON.stringify(result));
      try {
        // One batch: the pack's writes, the log row and the epoch move together or not at all.
        await config.db.batch([...h.statements, log, moveEpoch(config.db, t, caller.scopeId)]);
      } catch (error) {
        // Two sends of the same key at once: the second batch fails on the log's key. Answer as a duplicate.
        const again = await logged(caller, command.id);
        if (again) return { ...(JSON.parse(again) as CommandResult & { ok: true }), duplicate: true };
        return { ok: false, id: command.id, status: 500, error: (error as Error).message };
      }
      return result;
    };
  }
  return port;
}

/** Push devices in D1 (HomeBase push_subscription shape). */
export function d1Subscriptions(db: D1Database, tables?: Partial<D1Tables>): SubscriptionStore {
  const t = tablesOf(tables);
  return {
    async put(caller, target) {
      await db
        .prepare(
          `INSERT INTO ${t.subscriptions} (id, ${t.scope}, member_id, endpoint, keys) VALUES (?1, ?2, ?3, ?4, ?5)
           ON CONFLICT (endpoint) DO UPDATE SET ${t.scope} = excluded.${t.scope}, member_id = excluded.member_id, keys = excluded.keys`,
        )
        .bind(crypto.randomUUID(), caller.scopeId, caller.memberId ?? "", target.endpoint, JSON.stringify({ p256dh: target.p256dh, auth: target.auth }))
        .run();
    },
    async remove(endpoint) {
      await db.prepare(`DELETE FROM ${t.subscriptions} WHERE endpoint = ?`).bind(endpoint).run();
    },
    async list(caller) {
      const q = caller.memberId
        ? db.prepare(`SELECT endpoint, keys FROM ${t.subscriptions} WHERE ${t.scope} = ? AND member_id = ?`).bind(caller.scopeId, caller.memberId)
        : db.prepare(`SELECT endpoint, keys FROM ${t.subscriptions} WHERE ${t.scope} = ?`).bind(caller.scopeId);
      const { results } = await q.all<{ endpoint: string; keys: string }>();
      return results.map((r): PushTarget => ({ endpoint: r.endpoint, ...(JSON.parse(r.keys) as { p256dh: string; auth: string }) }));
    },
  };
}
