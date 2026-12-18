// Harvested verbatim from HomeBase apps/worker/src/meter.ts (Personal main 9e494f3, 17 Dec 2026), minus the
// HomeBase speed_log writer (recordSpeed), which stays in the delivery. Names no domain word.
//
// Counts what one request asks of D1: every statement run on its own is one trip to the database, and a
// batch is one trip however many statements it holds. The count goes back as a Server-Timing header, so
// Settings can list each screen's reads and time, and evals can hold a screen to a budget.
// With HB_DB_LOG set (local only) each statement's SQL, never its values, is written to the log.
//
// The same read asked twice in one request (same SQL, same values) is answered from the first answer,
// until anything in the request writes; then every remembered read is forgotten. Each caller gets its own
// copy, so a caller that sorts or changes what it got cannot change what the next caller sees.

export interface Meter {
  trips: number;
  statements: number;
  ms: number;
  /** Reads answered from an earlier identical read in the same request. */
  reused: number;
  /** True once anything in the request has written. */
  wrote: boolean;
  log?: string[];
  memo?: Map<string, Promise<unknown>>;
}

export const newMeter = (log = false): Meter => ({ trips: 0, statements: 0, ms: 0, reused: 0, wrote: false, memo: new Map(), ...(log ? { log: [] } : {}) });

type Stmt = D1PreparedStatement & { __sql?: string; __target?: D1PreparedStatement };

const isRead = (sql: string) => /^\s*(SELECT|WITH)\b/i.test(sql) && !/\b(INSERT|UPDATE|DELETE|REPLACE)\b/i.test(sql);

const copy = <T>(v: T): T => (v === null || v === undefined ? v : structuredClone(v));

export function meteredDb(db: D1Database, meter: Meter): D1Database {
  const time = async <T>(sql: string, n: number, write: boolean, run: () => Promise<T>): Promise<T> => {
    const t = Date.now();
    if (write) {
      meter.wrote = true;
      meter.memo?.clear();
    }
    try {
      return await run();
    } finally {
      meter.trips += 1;
      meter.statements += n;
      meter.ms += Date.now() - t;
      meter.log?.push(sql.replace(/\s+/g, " ").slice(0, 160));
    }
  };
  const wrap = (s: Stmt, sql: string, values: unknown[]): D1PreparedStatement =>
    new Proxy(s, {
      get(target, prop, recv) {
        if (prop === "__sql") return sql;
        if (prop === "__target") return target;
        if (prop === "bind") return (...v: unknown[]) => wrap((target.bind as (...a: unknown[]) => Stmt)(...v), sql, v);
        if (prop === "first" || prop === "all" || prop === "run" || prop === "raw")
          return (...a: unknown[]) => {
            const call = () => (target[prop] as (...x: unknown[]) => Promise<unknown>).apply(target, a);
            const read = prop !== "run" && isRead(sql);
            if (!read || !meter.memo) return time(sql, 1, !read, call);
            const key = `${prop}\u0000${JSON.stringify(a)}\u0000${sql}\u0000${JSON.stringify(values)}`;
            const hit = meter.memo.get(key);
            if (hit) {
              meter.reused += 1;
              return hit.then(copy);
            }
            const p = time(sql, 1, false, call);
            meter.memo.set(key, p);
            p.catch(() => meter.memo?.delete(key));
            return p.then(copy);
          };
        const v = Reflect.get(target, prop, recv);
        return typeof v === "function" ? v.bind(target) : v;
      },
    });
  return new Proxy(db, {
    get(target, prop, recv) {
      if (prop === "prepare") return (sql: string) => wrap(target.prepare(sql) as Stmt, sql, []);
      if (prop === "batch")
        return (stmts: Stmt[]) =>
          time(
            `batch(${stmts.length}): ${stmts.map((s) => s.__sql?.match(/(?:FROM|INTO|UPDATE)\s+(\w+)/i)?.[1] ?? "?").join(", ")}`,
            stmts.length,
            stmts.some((s) => !isRead(s.__sql ?? "INSERT")),
            () => target.batch(stmts.map((s) => s.__target ?? s)),
          );
      if (prop === "exec") meter.wrote = true;
      const v = Reflect.get(target, prop, recv);
      return typeof v === "function" ? v.bind(target) : v;
    },
  });
}

/** "db;desc=\"12 trips, 40 statements, 30 reused\";dur=31, total;dur=40" for the Server-Timing header. */
export const serverTiming = (m: Meter, totalMs: number) =>
  `db;desc="${m.trips} trips, ${m.statements} statements, ${m.reused} reused";dur=${m.ms}, total;dur=${totalMs}`;

