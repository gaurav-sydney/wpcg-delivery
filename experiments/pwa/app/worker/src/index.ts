// WPCG PWA experiment, X0, on the journey PWA template (template/, copied from the factory; see ../../template.json).
// A read-only app over the website assistant's public index: no secrets, no sign-in, nothing written to the site.
//
// Template routes: /api/screens/:name (one KV read, ETag, ?rev= answers "unchanged"), /api/commands (405: read-only),
// /api/push (not set up in X0). WPCG routes added here: /api/index (Ask's copy of the index, raw) and /api/health.
import { createPwaWorker } from "../../template/src/server/worker.ts";
import { publicIndexPort, type BuildMeta } from "../../template/adapters/public-index.ts";
import { filter, screens, sourcesFor, SHAPE, today, USER_AGENT } from "./wpcg";

export interface Env {
  SCREENS: KVNamespace;
  ASSETS?: Fetcher;
  /** Overrides for local runs against a test file; production reads the pack's addresses. */
  INDEX_URL?: string;
  PARTNER_URL?: string;
  /** Local runs only: pin "now" (an ISO time) so screens match a fixed test file. */
  NOW?: string;
}

const PUBLIC = { scopeId: "public" };
const JSON_TYPE = "application/json; charset=utf-8";

export function portFor(env: Env, fetcher?: typeof fetch) {
  return publicIndexPort({
    id: "wpcg-app",
    kv: env.SCREENS,
    sources: sourcesFor(env),
    filter,
    screens,
    today,
    shape: SHAPE,
    userAgent: USER_AGENT,
    ...(fetcher ? { fetcher } : {}),
    ...(env.NOW ? { now: () => new Date(env.NOW!) } : {}),
  });
}

const app = createPwaWorker<Env>({
  port(env) {
    const port = portFor(env);
    return { port, timing: port.timing };
  },
  caller: () => PUBLIC,
});

function problem(status: number, message: string): Response {
  return new Response(JSON.stringify({ error: message }), { status, headers: { "content-type": JSON_TYPE, "cache-control": "no-store" } });
}

export async function handle(request: Request, env: Env): Promise<Response> {
  const url = new URL(request.url);
  if (request.method === "GET" && (url.pathname === "/api/index" || url.pathname === "/api/health")) {
    const port = portFor(env);
    try {
      if (url.pathname === "/api/index") {
        const r = await port.screen("ask_index", PUBLIC);
        if (!("envelope" in r)) return problem(500, "No index.");
        const etag = `"${r.envelope.rev}"`;
        const headers = { "content-type": JSON_TYPE, "cache-control": "no-cache", etag, "server-timing": port.timing() };
        if (request.headers.get("if-none-match") === etag) return new Response(null, { status: 304, headers });
        return new Response(JSON.stringify(r.envelope.data), { headers });
      }
      const meta = (await env.SCREENS.get("meta", "json")) as BuildMeta | null;
      const health = await env.SCREENS.get("screen:health", "json");
      return new Response(JSON.stringify({ ok: Boolean(meta), ...(meta ?? {}), ...((health as object) ?? {}) }), { headers: { "content-type": JSON_TYPE, "cache-control": "no-store" } });
    } catch (error) {
      return problem(502, `The community website's index could not be read: ${(error as Error).message}`);
    }
  }
  return app.fetch(request, env);
}

export default {
  fetch: handle,
  scheduled: app.scheduled,
} satisfies ExportedHandler<Env>;
