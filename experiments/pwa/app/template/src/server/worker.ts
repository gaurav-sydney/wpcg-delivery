// The template's Worker: a few routes over one data port, and static assets for everything else.
//
//   GET  /api/screens/:name[?rev=R]   one screen. With ?rev and no change: {"unchanged": true, "rev": R}.
//                                     With If-None-Match and no change: 304. Server-Timing carries the read count.
//   POST /api/commands                one command, applied once by its id. 405 when the port only reads.
//   GET  /api/push                    {"configured", "publicKey"} for the phone's subscribe step.
//   POST /api/push/subscribe          a browser PushSubscription.toJSON().
//   POST /api/push/unsubscribe        {"endpoint"}.
//
// Routes in HomeBase (/api/tools, /api/ui) and in the WPCG experiment (/api/screens) both fold into these two:
// a screen read and a command. Anything a pack needs beyond them is its own route, added in the delivery.

import type { Caller, DataPort } from "../contracts.ts";
import { isScreenName, parseCommand } from "../contracts.ts";
import { parseSubscription, type PushConfig } from "./push.ts";

export interface WorkerSetup<E> {
  /** A port for this request. `timing` returns the Server-Timing value once the request is done. */
  port(env: E): { port: DataPort; timing?: () => string };
  /** Who is asking. Return null to answer 401. A public app returns a fixed public caller. */
  caller(request: Request, env: E): Caller | null | Promise<Caller | null>;
  push?(env: E): PushConfig | null;
}

const JSON_TYPE = "application/json; charset=utf-8";

function json(body: unknown, status = 200, headers: Record<string, string> = {}): Response {
  return new Response(JSON.stringify(body), { status, headers: { "content-type": JSON_TYPE, "x-content-type-options": "nosniff", ...headers } });
}
const problem = (status: number, error: string) => json({ error }, status, { "cache-control": "no-store" });

/** Builds the fetch handler. `assets` serves the built app shell (the Workers static assets binding). */
export function createPwaWorker<E extends { ASSETS?: Fetcher }>(setup: WorkerSetup<E>) {
  async function fetchHandler(request: Request, env: E): Promise<Response> {
    const url = new URL(request.url);
    if (!url.pathname.startsWith("/api/")) {
      return env.ASSETS ? env.ASSETS.fetch(request) : problem(404, "Not found.");
    }
    const caller = await setup.caller(request, env);
    if (!caller) return problem(401, "Sign in to use this app.");
    const { port, timing } = setup.port(env);
    const withTiming = (res: Response) => {
      const t = timing?.();
      if (t) res.headers.set("server-timing", t);
      return res;
    };

    const screen = url.pathname.match(/^\/api\/screens\/([^/]+)$/);
    if (screen && request.method === "GET") {
      const name = decodeURIComponent(screen[1]!);
      if (!isScreenName(name) || !port.screens.some((s) => s === name || name.startsWith(`${s}:`))) return problem(404, "No such screen.");
      const etagHave = request.headers.get("if-none-match")?.replace(/^W\//, "").replace(/"/g, "") || undefined;
      const have = url.searchParams.get("rev") ?? etagHave;
      try {
        const r = await port.screen(name, caller, have && have.length <= 40 ? have : undefined);
        if ("unchanged" in r) {
          const headers = { etag: `"${r.rev}"`, "cache-control": "no-cache" };
          return withTiming(url.searchParams.has("rev") ? json(r, 200, headers) : new Response(null, { status: 304, headers }));
        }
        return withTiming(json(r.envelope, 200, { etag: `"${r.envelope.rev}"`, "cache-control": "no-cache" }));
      } catch (error) {
        return withTiming(problem(502, `The screen could not be built: ${(error as Error).message}`));
      }
    }

    if (url.pathname === "/api/commands" && request.method === "POST") {
      if (!port.apply) return problem(405, "This app only reads.");
      const parsed = parseCommand(await request.json().catch(() => null));
      if (!parsed.ok) return problem(400, parsed.error);
      const r = await port.apply(parsed.command, caller);
      return withTiming(json(r, r.ok ? 200 : r.status, { "cache-control": "no-store" }));
    }

    if (url.pathname.startsWith("/api/push")) {
      const push = setup.push?.(env) ?? null;
      if (url.pathname === "/api/push" && request.method === "GET")
        return json({ configured: !!push?.vapid, publicKey: push?.vapid?.publicKey ?? null }, 200, { "cache-control": "no-store" });
      if (!push?.vapid) return problem(409, "Alerts aren't set up on the server yet.");
      const body = await request.json().catch(() => null);
      if (url.pathname === "/api/push/subscribe" && request.method === "POST") {
        const target = parseSubscription(body, push.allowLocal);
        if (!target) return problem(400, "That isn't a push subscription.");
        await push.store.put(caller, target);
        return json({ ok: true });
      }
      if (url.pathname === "/api/push/unsubscribe" && request.method === "POST") {
        const endpoint = (body as { endpoint?: unknown } | null)?.endpoint;
        if (typeof endpoint === "string" && endpoint.length <= 1000) await push.store.remove(endpoint);
        return json({ ok: true });
      }
    }

    if (request.method !== "GET" && request.method !== "POST") return problem(405, "Not allowed.");
    return problem(404, "Not found.");
  }

  return {
    fetch: fetchHandler,
    async scheduled(_event: ScheduledController, env: E, ctx: ExecutionContext) {
      const { port } = setup.port(env);
      if (port.refresh) ctx.waitUntil(port.refresh());
    },
  };
}
