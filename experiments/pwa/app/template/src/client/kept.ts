// The phone cache (harvested from HomeBase apps/web/src/ui/kept.ts, C0 part 2): the screens this phone last saw,
// kept in IndexedDB, so a screen draws at once from here while the server is asked, in the background, whether
// it changed. A copy is used only while `fresh` says so, and every copy is dropped the moment anything is changed
// from this phone, so a screen never shows what was true before a tap. Without IndexedDB it keeps copies in memory.

export interface Kept {
  rev: string;
  data: unknown;
  at: number;
}

export interface KeptOptions {
  /** IndexedDB database name, e.g. the pack id. */
  dbName: string;
  /** Whether a copy may still be drawn. Default: saved today, by this phone's clock. */
  fresh?: (key: string, kept: Kept, now: Date) => boolean;
  /** Keys that survive `drop()` (layouts and other things no tap can change). Default: none. */
  survives?: (key: string) => boolean;
}

const STORE = "kept";

export const sameDay = (_key: string, k: Kept, now: Date) => {
  const a = new Date(k.at);
  return a.getFullYear() === now.getFullYear() && a.getMonth() === now.getMonth() && a.getDate() === now.getDate();
};

export function createKeptStore(options: KeptOptions) {
  const fresh = options.fresh ?? sameDay;
  const survives = options.survives ?? (() => false);
  const mem = new Map<string, Kept>();
  let db: Promise<IDBDatabase | null> | null = null;
  let loaded: Promise<void> | null = null;
  /** Moves on each time copies are dropped, so an answer asked for before a change is never kept after it. */
  let generation = 0;

  function openDb(): Promise<IDBDatabase | null> {
    if (db) return db;
    db = new Promise((done) => {
      try {
        if (typeof indexedDB === "undefined") return done(null);
        const req = indexedDB.open(options.dbName, 1);
        req.onupgradeneeded = () => req.result.createObjectStore(STORE);
        req.onsuccess = () => done(req.result);
        req.onerror = () => done(null);
        req.onblocked = () => done(null);
      } catch {
        done(null);
      }
    });
    return db;
  }

  function load(): Promise<void> {
    if (loaded) return loaded;
    const g = generation;
    loaded = openDb().then(
      (d) =>
        new Promise<void>((done) => {
          if (!d) return done();
          try {
            const req = d.transaction(STORE, "readonly").objectStore(STORE).openCursor();
            req.onsuccess = () => {
              const c = req.result;
              if (!c) return done();
              const key = String(c.key);
              if (!mem.has(key) && (g === generation || survives(key))) mem.set(key, c.value as Kept);
              c.continue();
            };
            req.onerror = () => done();
          } catch {
            done();
          }
        }),
    );
    return loaded;
  }

  const write = (fn: (s: IDBObjectStore) => void) =>
    void openDb().then((d) => {
      if (!d) return;
      try {
        fn(d.transaction(STORE, "readwrite").objectStore(STORE));
      } catch {
        /* a full or closed store only costs the next draw its head start */
      }
    });

  return {
    generation: () => generation,
    async get(key: string, now = new Date()): Promise<Kept | undefined> {
      await load();
      const k = mem.get(key);
      return k && fresh(key, k, now) ? k : undefined;
    },
    put(key: string, k: Kept): void {
      mem.set(key, k);
      write((s) => s.put(k, key));
    },
    /** Something changed from this phone: forget every copy except the ones that survive. */
    drop(): void {
      generation++;
      for (const key of [...mem.keys()]) if (!survives(key)) mem.delete(key);
      write((s) => {
        const req = s.openCursor();
        req.onsuccess = () => {
          const c = req.result;
          if (!c) return;
          if (!survives(String(c.key))) c.delete();
          c.continue();
        };
      });
    },
  };
}

export type KeptStore = ReturnType<typeof createKeptStore>;
