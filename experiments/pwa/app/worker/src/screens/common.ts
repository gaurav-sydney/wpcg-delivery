// Small helpers shared by the screen functions. Every screen function is pure: index in, screen JSON out.
import type { IndexPage, IndexRecord, SiteIndex } from "../types";

/** The first page whose path ends with one of the slugs. */
export function pageBySlug(index: SiteIndex, slugs: string[]): IndexPage | null {
  for (const slug of slugs) {
    const found = index.pages.find((p) => new RegExp(`/${slug}/?$`).test(p.url));
    if (found) {
      return found;
    }
  }
  return null;
}

/** A page as a link, or null. */
export function link(page: IndexPage | null): { title: string; url: string } | null {
  return page ? { title: page.title, url: page.url } : null;
}

/** HTML entities the WordPress REST output can carry ("Shopping &amp; Retail"). */
export function decode(text: unknown): string {
  return String(text ?? "")
    .replace(/&amp;/g, "&")
    .replace(/&#0?39;|&#8217;|&rsquo;/g, "’")
    .replace(/&#8211;|&ndash;/g, "–")
    .replace(/&#8212;|&mdash;/g, "—")
    .replace(/&quot;|&#8220;|&#8221;/g, '"')
    .replace(/&lt;/g, "<")
    .replace(/&gt;/g, ">")
    .replace(/&nbsp;/g, " ");
}

/** The first readable sentence of page text, without markdown headings or list marks. */
export function firstLine(text: unknown, max = 160): string {
  const lines = String(text ?? "")
    .split(/\n+/)
    .map((l) => l.trim())
    .filter((l) => l && !l.startsWith("#"));
  const line = (lines[0] ?? "").replace(/^[-*]\s+/, "");
  return line.length > max ? line.slice(0, max - 1).trimEnd() + "…" : line;
}

/** A string field of a record, decoded. */
export function str(row: IndexRecord, field: string): string {
  return decode(row[field] ?? "");
}

/** Comma lists in the index ("Markets, Family") as an array. */
export function list(value: unknown): string[] {
  return decode(value)
    .split(/,\s*/)
    .map((s) => s.trim())
    .filter(Boolean);
}
