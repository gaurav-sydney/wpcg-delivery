// WPCG PWA experiment, X0: a read-only app over the assistant's public index. No secrets, no writes to the site.
// Routes: /api/screens/:name (one KV read), /api/index (Ask's copy), /api/health. Everything else is static assets.
import { build, type Env } from "./build";
import { SCREENS, type BuildMeta, type ScreenName } from "./types";

const JSON_TYPE = "application/json; charset=utf-8";
const CACHE = "public, max-age=60, stale-while-revalidate=600";

function send(body: string | null, rev: string, request: Request, status = 200): Response {
  const etag = `"${rev}"`;
  const headers = { "content-type": JSON_TYPE, "cache-control": CACHE, etag, "x-content-type-options": "nosniff" };
  if (request.headers.get("if-none-match") === etag) {
    return new Response(null, { status: 304, headers });
  }
  return new Response(body, { status, headers });
}

function problem(status: number, message: string): Response {
  return new Response(JSON.stringify({ error: message }), { status, headers: { "content-type": JSON_TYPE, "cache-control": "no-store" } });
}

/** One KV read; on the very first visit, before any cron run, build once and answer from that. */
async function entry(env: Env, key: string, pick: (r: Awaited<ReturnType<typeof build>>["rendered"]) => unknown, request: Request) {
  const { value, metadata } = await env.SCREENS.getWithMetadata<{ rev: string }>(key);
  if (value !== null && metadata?.rev) {
    return send(value, metadata.rev, request);
  }
  const { rendered } = await build(env);
  return send(JSON.stringify(pick(rendered)), rendered.rev, request);
}

export async function handle(request: Request, env: Env): Promise<Response> {
  const url = new URL(request.url);
  if (request.method !== "GET" && request.method !== "HEAD") {
    return problem(405, "This app only reads.");
  }
  const screen = url.pathname.match(/^\/api\/screens\/([a-z]+)$/);
  try {
    if (screen) {
      const name = screen[1] as ScreenName;
      if (!SCREENS.includes(name)) {
        return problem(404, "No such screen.");
      }
      return await entry(env, `screen:${name}`, (r) => r.screens[name], request);
    }
    if (url.pathname === "/api/index") {
      return await entry(env, "index", (r) => r.index, request);
    }
    if (url.pathname === "/api/health") {
      const meta = (await env.SCREENS.get("meta", "json")) as BuildMeta | null;
      return new Response(JSON.stringify({ ok: Boolean(meta), ...(meta ?? {}) }), { headers: { "content-type": JSON_TYPE, "cache-control": "no-store" } });
    }
  } catch (error) {
    return problem(502, `The community website's index could not be read: ${(error as Error).message}`);
  }
  if (url.pathname.startsWith("/api/")) {
    return problem(404, "Not found.");
  }
  return env.ASSETS ? env.ASSETS.fetch(request) : problem(404, "Not found.");
}

export default {
  fetch: handle,
  async scheduled(_event: ScheduledController, env: Env, ctx: ExecutionContext) {
    ctx.waitUntil(build(env).then(() => undefined));
  },
} satisfies ExportedHandler<Env>;
