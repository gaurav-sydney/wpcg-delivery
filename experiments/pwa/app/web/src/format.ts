// Dates in the index are Sydney times with no zone ("2026-12-12 16:00:00"); they are shown as written.
const DAY = new Intl.DateTimeFormat("en-AU", { weekday: "short", day: "numeric", month: "short", timeZone: "UTC" });
const TIME = new Intl.DateTimeFormat("en-AU", { hour: "numeric", minute: "2-digit", timeZone: "UTC" });

function asUtc(value: string): Date | null {
  const m = value.match(/^(\d{4})-(\d{2})-(\d{2})(?:[ T](\d{2}):(\d{2}))?/);
  return m ? new Date(Date.UTC(+m[1]!, +m[2]! - 1, +m[3]!, +(m[4] ?? 0), +(m[5] ?? 0))) : null;
}

export function day(value: string): string {
  const d = asUtc(value);
  return d ? DAY.format(d) : value;
}

export function when(start: string, end: string): string {
  const s = asUtc(start);
  if (!s) return start;
  const hasTime = /\d{2}:\d{2}/.test(start) && !/00:00(:00)?$/.test(start);
  const e = asUtc(end);
  const endTime = e && /\d{2}:\d{2}/.test(end) && end.slice(0, 10) === start.slice(0, 10) ? `–${TIME.format(e)}` : "";
  return hasTime ? `${DAY.format(s)}, ${TIME.format(s)}${endTime}` : DAY.format(s);
}

const MON = new Intl.DateTimeFormat("en-AU", { month: "short", timeZone: "UTC" });
const WEEKDAY = new Intl.DateTimeFormat("en-AU", { weekday: "short", timeZone: "UTC" });

/** The parts of a date for a date block: "5", "Dec", "Sat". Null when the value isn't a date. */
export function dateParts(value: string): { day: string; month: string; weekday: string } | null {
  const d = asUtc(value);
  return d ? { day: String(d.getUTCDate()), month: MON.format(d).replace(".", ""), weekday: WEEKDAY.format(d) } : null;
}

/** Just the time of an event ("4:30 pm–9:00 pm"), or "" when it has none. */
export function timeOf(start: string, end: string): string {
  const s = asUtc(start);
  if (!s || !/\d{2}:\d{2}/.test(start) || /00:00(:00)?$/.test(start)) return "";
  const e = asUtc(end);
  const endTime = e && /\d{2}:\d{2}/.test(end) && end.slice(0, 10) === start.slice(0, 10) ? `–${TIME.format(e)}` : "";
  return `${TIME.format(s)}${endTime}`;
}

/** An .ics file for one event, made on the phone (nothing is sent anywhere). */
export function icsFor(e: { id: string; name: string; start: string; end: string; venue: string; address: string; url: string }): string {
  const stamp = (v: string) => v.replace(/[-: ]/g, "").slice(0, 13).padEnd(13, "0") + "00";
  const esc = (v: string) => v.replace(/[\\;,]/g, (c) => `\\${c}`).replace(/\n/g, "\\n");
  return [
    "BEGIN:VCALENDAR",
    "VERSION:2.0",
    "PRODID:-//WPCG app//X0//EN",
    "BEGIN:VEVENT",
    `UID:${esc(e.id)}@wpcg-app`,
    `DTSTAMP:${new Date().toISOString().replace(/[-:]/g, "").slice(0, 15)}Z`,
    `DTSTART;TZID=Australia/Sydney:${stamp(e.start).replace(/^(\d{8})(\d{6})$/, "$1T$2")}`,
    `DTEND;TZID=Australia/Sydney:${stamp(e.end || e.start).replace(/^(\d{8})(\d{6})$/, "$1T$2")}`,
    `SUMMARY:${esc(e.name)}`,
    `LOCATION:${esc([e.venue, e.address].filter(Boolean).join(", "))}`,
    `URL:${e.url}`,
    "END:VEVENT",
    "END:VCALENDAR",
  ].join("\r\n");
}
