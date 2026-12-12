const API = new URL("/wp-json/wp/v2/", typeof location !== "undefined" ? location.origin : "http://localhost:8080").href;
const cache = new Map();

function text(value) {
  return String(value ?? "").replace(/<[^>]*>/g, " ").replace(/\s+/g, " ").trim();
}

async function get(path) {
  if (cache.has(path)) return cache.get(path);
  const pending = fetch(`${API}${path}`).then(async (response) => {
    if (!response.ok) throw new Error(`Public WordPress REST returned HTTP ${response.status} for ${path}`);
    return response.json();
  });
  cache.set(path, pending);
  try { return await pending; } catch (error) { cache.delete(path); throw error; }
}

function records(items) {
  return items.slice(0, 50).map((item) => ({
    id: item.id,
    slug: item.slug,
    title: text(item.title?.rendered ?? item.name ?? item.title),
    date: item.date ?? null,
    link: item.link ?? null,
    excerpt: text(item.excerpt?.rendered ?? "").slice(0, 300),
    content: text(item.content?.rendered ?? "").slice(0, 700),
    status: item.status ?? "publish",
  }));
}

function readAction(name, description, execute) {
  return {
    name,
    description,
    effect: "read",
    inputSchema: { type: "object", properties: {}, additionalProperties: false },
    execute,
  };
}

export function registerActions(actions) {
  actions.register(readAction(
    "get_directory_listings",
    "Read published WPCG community directory listings. Call this for local business or service questions. It returns public listing fields only and cannot create, edit or claim a listing.",
    async () => ({ ok: true, listings: records(await get("at_biz_dir?status=publish&per_page=30")) }),
  ));
  actions.register(readAction(
    "get_events",
    "Read published WPCG community events. Call this for event dates, venues and descriptions. It returns published event records only and cannot register, buy tickets or edit an event.",
    async () => ({ ok: true, events: records(await get("tribe_events?status=publish&per_page=30&orderby=date&order=asc")) }),
  ));
  actions.register(readAction(
    "get_partner_offers",
    "Read published WPCG partner offers. Call this for currently published community deals or partner information. It returns public offers only and cannot redeem or purchase an offer.",
    async () => ({ ok: true, offers: records(await get("wpcg_partner_offer?status=publish&per_page=30")) }),
  ));
  actions.register(readAction(
    "get_published_news",
    "Read published WPCG community news. Call this for recent announcements and updates. It returns published posts only.",
    async () => ({ ok: true, posts: records(await get("posts?status=publish&per_page=30&orderby=date&order=desc")) }),
  ));
  actions.register(readAction(
    "get_community_pages",
    "Read published WPCG pages for community services, local guide, contact and partner information. It returns public page content only; it cannot access member records, registrations or payments.",
    async () => ({ ok: true, pages: records(await get("pages?status=publish&per_page=30")) }),
  ));
}
