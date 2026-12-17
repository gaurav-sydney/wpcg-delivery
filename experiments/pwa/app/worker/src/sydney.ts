// Event and offer dates in the index are written in Sydney time with no zone (gap G7), so "today" is Sydney's.

const DATE = new Intl.DateTimeFormat("en-CA", { timeZone: "Australia/Sydney", year: "numeric", month: "2-digit", day: "2-digit" });

/** Sydney's date for a moment, as YYYY-MM-DD. */
export function sydneyDate(now: Date): string {
  return DATE.format(now);
}

/** The date part of an index time ("2026-12-19 17:00:00" -> "2026-12-19"). */
export function datePart(value: unknown): string {
  return String(value ?? "").slice(0, 10);
}
