// The privacy fence for public indexes (harvested from wpcg-delivery experiments/pwa/app/worker/src/privacy.ts,
// draft PR 2, 17 Dec 2026): keep only the fields a pack lists for each collection, and take email addresses,
// phone numbers and mailto:/tel: links out of every free-text value. The site's own plugin should already leave
// contact details out; this is the second fence, because page text can still hold them.

export const EMAIL = /[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}/gi;
/** Australian landlines and mobiles (+61 2 9xxx xxxx, (02) 9xxx xxxx, 04xx xxx xxx) and 1300/1800 numbers. */
export const AU_PHONE = /(?:\+?61[\s-]?\(?0?|\(?0)[2-478]\)?(?:[\s-]?\d){8}\b|\b1[38]00(?:[\s-]?\d){6}\b/g;
const SCHEMES = /\b(?:mailto|tel):\S*/gi;

export interface PrivacyRules {
  /** Collection -> the only fields kept. A collection not listed is dropped whole. */
  fields: Record<string, string[]>;
  /** Patterns replaced in free text. Default: email and Australian phone numbers. */
  patterns?: RegExp[];
  /** What replaces them. */
  replacement?: string;
}

export function scrub(text: string, patterns: RegExp[] = [EMAIL, AU_PHONE], replacement = "(on the website)"): string {
  let out = text.replace(SCHEMES, "");
  for (const p of patterns) out = out.replace(new RegExp(p.source, p.flags.includes("g") ? p.flags : `${p.flags}g`), replacement);
  return out;
}

/** True when text still holds something a pattern matches. */
export function hasContact(text: string, patterns: RegExp[] = [EMAIL, AU_PHONE]): boolean {
  return patterns.some((p) => new RegExp(p.source, p.flags.replace("g", "")).test(text));
}

function clean(value: unknown, rules: PrivacyRules): unknown {
  if (typeof value === "string") return scrub(value, rules.patterns, rules.replacement);
  if (Array.isArray(value)) return value.map((v) => clean(v, rules));
  return value;
}

/** Every listed collection with only its listed fields, all text scrubbed. */
export function keepCollections(records: Record<string, unknown[] | undefined>, rules: PrivacyRules): Record<string, Record<string, unknown>[]> {
  const out: Record<string, Record<string, unknown>[]> = {};
  for (const [collection, fields] of Object.entries(rules.fields)) {
    out[collection] = (records[collection] ?? []).map((row) => {
      const r = (row ?? {}) as Record<string, unknown>;
      const kept: Record<string, unknown> = {};
      for (const f of fields) if (r[f] !== undefined && r[f] !== "") kept[f] = clean(r[f], rules);
      return kept;
    });
  }
  return out;
}
