// Speed checks: hold every screen to a read and size budget (HomeBase C0 targets: at most 10 reads per screen,
// most screens 1 to 3). A delivery's eval opens each screen once and calls checkBudget on what came back.

import type { ScreenBudget } from "../contracts.ts";
import { DEFAULT_BUDGET } from "../contracts.ts";

/** Reads the trip count out of a Server-Timing header written by `serverTiming` (meter.ts) or `kvTiming`. */
export function readsFromTiming(header: string | null): number | null {
  const m = header?.match(/(\d+) (?:trips|reads)/);
  return m ? Number(m[1]) : null;
}

/** "kv;desc=\"1 reads\"" for a port that reads KV rather than a database. */
export const kvTiming = (reads: number, ms = 0) => `kv;desc="${reads} reads";dur=${ms}`;

export interface BudgetResult {
  screen: string;
  reads: number | null;
  bytes: number;
  ok: boolean;
  why: string[];
}

/** One screen against its budget. A missing read count fails: a screen that can't say what it read isn't checked. */
export function checkBudget(screen: string, timing: string | null, body: string, budget: ScreenBudget = DEFAULT_BUDGET): BudgetResult {
  const reads = readsFromTiming(timing);
  const bytes = new TextEncoder().encode(body).length;
  const why: string[] = [];
  if (reads === null) why.push("no read count in Server-Timing");
  else if (reads > budget.reads) why.push(`${reads} reads, budget ${budget.reads}`);
  if (bytes > budget.bytes) why.push(`${bytes} bytes, budget ${budget.bytes}`);
  return { screen, reads, bytes, ok: why.length === 0, why };
}
