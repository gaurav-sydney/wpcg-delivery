#!/usr/bin/env python3
"""What a visitor of a site sees, before and after a release (AC-L6). Reads public pages only, signed in as nobody.

  python3 visitor-view.py look https://site before.json      every page the home page links to and the sitemaps list, the
                                                             menus, the feed, and the app as a stranger gets it
  python3 visitor-view.py compare before.json after.json     exit 0: the same; exit 1: what changed, one line each

Take two looks a minute apart first: what differs between those moves by itself, and compare leaves it out with --moves a b.
"""
import concurrent.futures as cf, html, json, re, sys, urllib.error, urllib.request
from urllib.parse import urljoin, urlsplit

MOST = 400
APP = ["/app/"]   # the new addresses (/app/offers and the rest) are linked from nowhere and are left out


def get(url):
    try:
        with urllib.request.urlopen(urllib.request.Request(url, headers={"User-Agent": "visitor-view", "Cache-Control": "no-cache"}), timeout=40) as r:
            return r.status, r.read().decode("utf-8", "replace")
    except urllib.error.HTTPError as e:
        return e.code, e.read().decode("utf-8", "replace")
    except OSError as e:
        return 0, type(e).__name__


def seen(body):
    """The words, links, pictures and form addresses of a page, without what changes on each visit (scripts, keys, dates of the cache)."""
    b = re.sub(r"(?is)<!--.*?-->|<(script|style|noscript|template)\b.*?</\1>", " ", body)
    b = re.sub(r"(?i)<input[^>]+type=[\"']hidden[\"'][^>]*>", " ", b)
    links = sorted({re.sub(r"[?&](_wpnonce|nonce|ver|v|t)=[^&\"']*", "", x) for _, x in re.findall(r"(?i)<(?:a|img|form)\b[^>]*?\b(href|src|action)=[\"']([^\"'#]+)", b)})
    return {"words": " ".join(html.unescape(re.sub(r"<[^>]+>", " ", b)).split()), "links": links}


def look(site, out):
    site = site.rstrip("/"); host = urlsplit(site).netloc; code, home = get(site + "/"); maps, pages = ["/sitemap.xml"], set()
    ours = lambda u: urlsplit(u).netloc == host and not re.search(r"/wp-(admin|login|json)|\.(jpe?g|png|webp|pdf|zip|ics)$|[?&](ical|add-to-cart|outlook)", u)
    tried = set()
    while maps and len(tried) < 40:
        m = urljoin(site, maps.pop()); tried.add(m); locs = re.findall(r"<loc>(?:<!\[CDATA\[)?\s*([^<\]\s]+)", get(m)[1])
        maps += [u for u in locs if u.endswith(".xml") and u not in tried]; pages |= {u for u in locs if not u.endswith(".xml") and ours(u)}
    listed = sorted(pages); linked = {urljoin(site + "/", x) for x in seen(home)["links"]}
    todo = sorted({site + "/"} | {u for u in linked if ours(u)} | pages)[:MOST] + [site + p for p in APP]
    with cf.ThreadPoolExecutor(4) as pool:
        got = dict(zip(todo, pool.map(get, todo)))
    nav = re.findall(r"(?is)<(?:nav|header|footer)\b.*?</(?:nav|header|footer)>", home)
    feed = re.findall(r"<guid[^>]*>([^<]+)", get(site + "/feed/")[1])
    d = {"site": site, "sitemap": listed, "menus": sorted({x for n in nav for x in seen(n)["links"]}), "feed": feed, "robots": get(site + "/robots.txt")[1],
         "pages": {u.removeprefix(site): {"status": s, **seen(b)} for u, (s, b) in got.items()}}
    json.dump(d, open(out, "w"), indent=1, ensure_ascii=False); print(f"{len(d['pages'])} pages, {len(listed)} in the sitemaps, {len(feed)} in the feed -> {out}")
    if code != 200 or not listed:
        sys.exit("this look is not complete: the home page or the sitemap did not answer")


def changes(a, b):
    out = {}
    for k in ("sitemap", "menus", "feed"):
        for x in sorted(set(a[k]) ^ set(b[k])): out[f"{k} {x}"] = "gone" if x in a[k] else "new"
    if a["robots"] != b["robots"]: out["robots.txt"] = "changed"
    for p in sorted(set(a["pages"]) | set(b["pages"])):
        x, y = a["pages"].get(p), b["pages"].get(p)
        if not x or not y: out[f"page {p}"] = "new" if y else "gone"; continue
        if x["status"] != y["status"]: out[f"status {p}"] = f"{x['status']} -> {y['status']}"
        if x["words"] != y["words"]: out[f"words {p}"] = "changed"
        if x["links"] != y["links"]: out[f"links {p}"] = ", ".join(sorted(set(x["links"]) ^ set(y["links"])))[:200] or "order"
    return out


if __name__ == "__main__":
    a = sys.argv[1:]
    if len(a) == 3 and a[0] == "look": look(a[1], a[2])
    elif len(a) in (3, 6) and a[0] == "compare":
        read = lambda f: json.load(open(f)); moves = changes(read(a[4]), read(a[5])) if len(a) == 6 else {}
        new = {k: v for k, v in changes(read(a[1]), read(a[2])).items() if k not in moves}
        for k in moves: print(f"moves by itself: {k}")
        for k, v in new.items(): print(f"CHANGED {k}: {v}")
        print("a visitor sees the same" if not new else f"{len(new)} changes"); sys.exit(1 if new else 0)
    else: sys.exit(__doc__)
