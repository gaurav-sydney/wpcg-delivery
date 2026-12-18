// Kept screens (harvested from HomeBase apps/worker/src/readmodel.ts, C0 part 2).
//
// One stored JSON per screen. Opening a screen reads one row; the screen is built from the records only when
// that row is missing or out of date. A row is out of date when:
//   - anything in its scope changed since it was built (the scope's epoch moved on), or
//   - its stamp changed (the port decides: app version, migration count, the hour or the day).
// Records stay the truth: rows can always be thrown away and built again, and `checkScreens` proves it.

import type { Caller, ScreenAnswer } from "../contracts.ts";
import { revisionOf } from "../contracts.ts";

export interface ScreenHead {
  /** The scope's current epoch. */
  epoch: number;
  /** The kept row, or null when there is none. `data` is null when the head was read without it. */
  row: { stamp: string; epoch: number; rev: string; data: string | null } | null;
}

/** Where kept screens live. The D1 adapter keeps them in a table; tests keep them in memory. */
export interface ScreenRowStore {
  /** One read: the scope's epoch and the row's head, with the row's data when `withData`. */
  head(caller: Caller, key: string, withData: boolean): Promise<ScreenHead | null>;
  /** The row's data alone (used only when the phone holds an older copy). */
  data(caller: Caller, key: string): Promise<string | null>;
  keep(caller: Caller, key: string, row: { stamp: string; epoch: number; rev: string; data: string }): Promise<void>;
  /** Every kept key for this caller, for the check. */
  keys(caller: Caller): Promise<string[]>;
}

export type Build = () => Promise<{ ok: true; value: unknown } | { ok: false; status: 400 | 404 | 500; error: string }>;
export type Opened = ScreenAnswer | { ok: false; status: 400 | 404 | 500; error: string };

/**
 * Opens a kept screen: one read when its row is current. `have` is the revision the phone holds; when it still
 * matches, the answer is `unchanged`. Otherwise the screen is built, kept and sent.
 */
export async function openKeptScreen(store: ScreenRowStore, caller: Caller, key: string, stamp: string, have: string | undefined, build: Build): Promise<Opened> {
  let head: ScreenHead | null = null;
  try {
    head = await store.head(caller, key, !have);
  } catch {
    head = null; // No table yet: build without keeping.
  }
  const row = head?.row ?? null;
  const current = head && row && row.stamp === stamp && row.epoch === head.epoch;
  if (current && have && row!.rev === have) return { unchanged: true, rev: have };
  if (current && !have && row!.data) return { envelope: { screen: key, rev: row!.rev, data: JSON.parse(row!.data) } };
  if (current && have) {
    const data = await store.data(caller, key);
    if (data) return { envelope: { screen: key, rev: row!.rev, data: JSON.parse(data) } };
  }
  const built = await build();
  if (!built.ok) return built;
  const text = JSON.stringify(built.value);
  const rev = revisionOf(text);
  if (head) await store.keep(caller, key, { stamp, epoch: head.epoch, rev, data: text });
  return rev === have ? { unchanged: true, rev } : { envelope: { screen: key, rev, data: built.value, builtAt: new Date().toISOString() } };
}

/**
 * The check: builds each current row again and compares. A row that differs is replaced and reported, which
 * means a write forgot to move the epoch on. Rows already out of date are skipped; they rebuild when opened.
 */
export async function checkScreens(
  store: ScreenRowStore,
  caller: Caller,
  stampFor: (key: string) => string,
  buildFor: (key: string) => Build,
): Promise<{ checked: string[]; differ: string[]; outOfDate: string[] }> {
  const checked: string[] = [];
  const differ: string[] = [];
  const outOfDate: string[] = [];
  for (const key of await store.keys(caller)) {
    const head = await store.head(caller, key, true);
    const row = head?.row;
    if (!head || !row) continue;
    const stamp = stampFor(key);
    if (row.stamp !== stamp || row.epoch !== head.epoch) {
      outOfDate.push(key);
      continue;
    }
    const built = await buildFor(key)();
    if (!built.ok) continue;
    const text = JSON.stringify(built.value);
    checked.push(key);
    if (text !== row.data) {
      differ.push(key);
      await store.keep(caller, key, { stamp, epoch: head.epoch, rev: revisionOf(text), data: text });
    }
  }
  return { checked, differ, outOfDate };
}
