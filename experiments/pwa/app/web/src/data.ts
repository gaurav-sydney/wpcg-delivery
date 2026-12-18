// The phone side of the template: kept copies in IndexedDB, background rechecks by revision. Read-only, so the
// template's send queue never has anything in it.
import { createKeptStore } from "../../template/src/client/kept.ts";
import { createOutbox } from "../../template/src/client/outbox.ts";
import { createScreenClient } from "../../template/src/client/screens.ts";
import { at } from "./base";
import { localScreens } from "./localScreens";

const memory = new Map<string, string>();
const storage = { getItem: (k: string) => memory.get(k) ?? null, setItem: (k: string, v: string) => void memory.set(k, v) };
const listeners = new Set<(screen: string, data: unknown) => void>();

// WPCG data changes a few times a day, so a copy from any day may be drawn while the server is asked.
const kept = createKeptStore({ dbName: "wpcg-app", fresh: () => true });

export const screens = createScreenClient({
  kept,
  outbox: createOutbox(storage),
  send: async () => null,
  // Hosting binding: on the WordPress site the phone builds screens from the site's filtered index.
  fetcher: localScreens({ indexUrl: at("api/index") }),
  onChange: (screen, data) => listeners.forEach((l) => l(screen, data)),
});

/** Called when a background check found newer data for a screen that is already drawn. */
export function onScreenChange(listener: (screen: string, data: unknown) => void) {
  listeners.add(listener);
  return () => listeners.delete(listener);
}
