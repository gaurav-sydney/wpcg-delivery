// The assistant plugin's own test copy of the site index (read, never edited), plus one record and one page that
// carry contact details, so the privacy check has something to remove.
import { readFileSync } from "node:fs";
import { fileURLToPath } from "node:url";

const FIXTURE = fileURLToPath(new URL("../../../../capabilities/agentic-web/community-assistant/plugin/fx-agentic-wpcg/assistant/tests/fixtures/site-content.json", import.meta.url));

export function siteIndex() {
  const index = JSON.parse(readFileSync(FIXTURE, "utf8"));
  index.records.events.push({ id: "x1", name: "Carols night", url: "https://example.org/events/carols/", start: "2026-12-20 18:00:00", end: "2026-12-20 20:00:00", summary: "RSVP to hello@example.org or call 0412 345 678.", organiser_email: "hello@example.org" });
  index.pages.push({ url: "https://example.org/contact/", title: "Contact", text: "Call (02) 9123 4567 or mailto:team@example.org" });
  return index;
}

export const partnerIndex = { generated: "2026-12-05T00:00:00Z", collections: { news: [{ title: "Peninsula park upgrade", url: "https://example.org/news/park/", date: "2026-12-10", summary: "Works start in January." }] } };

/** A KVNamespace in memory that counts reads. */
export function memoryKV() {
  const map = new Map<string, { value: string; metadata?: unknown }>();
  const kv = {
    reads: 0,
    map,
    async get(key: string, type?: string) {
      kv.reads++;
      const v = map.get(key)?.value ?? null;
      return v !== null && type === "json" ? JSON.parse(v) : v;
    },
    async getWithMetadata(key: string) {
      kv.reads++;
      const e = map.get(key);
      return { value: e?.value ?? null, metadata: e?.metadata ?? null };
    },
    async put(key: string, value: string, opts?: { metadata?: unknown }) {
      map.set(key, { value, metadata: opts?.metadata });
    },
    async delete(key: string) {
      map.delete(key);
    },
    async list({ prefix = "" } = {}) {
      return { keys: [...map.keys()].filter((k) => k.startsWith(prefix)).map((name) => ({ name })), list_complete: true };
    },
  };
  return kv;
}

/** fetch for the two index addresses. */
export const fetcher = (site: unknown) =>
  (async (url: string | URL | Request) => new Response(JSON.stringify(String(url).includes("agentify") ? partnerIndex : site))) as typeof fetch;
