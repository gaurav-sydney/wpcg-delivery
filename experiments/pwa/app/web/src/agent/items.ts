// Cards the agent shows (website_show in web/public/agent/site-actions.js), and what the visitor can do with them.
// Saved items and followed topics stay in this phone's storage, under the same keys the agent's tools use.

export interface AgentItem {
  source: "WPCG" | "WPSC";
  kind: string;
  title: string;
  url: string;
  when?: string;
  start?: string;
  end?: string;
  where?: string;
  detail?: string;
  savedAt?: string;
}

export interface ShowDetail {
  title: string;
  items: AgentItem[];
  focus: "" | "calendar" | "share";
}

export const SAVED = "wpcg-app:saved";
export const TOPICS = "wpcg-app:topics";
export const SOURCE_NAMES: Record<string, string> = { WPCG: "Wentworth Point Community Group", WPSC: "Wentworth Point Sports Club" };

const read = <T,>(key: string): T[] => {
  try {
    const v = JSON.parse(localStorage.getItem(key) || "[]");
    return Array.isArray(v) ? v : [];
  } catch {
    return [];
  }
};

const write = (key: string, value: unknown) => {
  try {
    localStorage.setItem(key, JSON.stringify(value));
  } catch {
    return;
  }
  document.dispatchEvent(new CustomEvent("wpcg-app:changed"));
};

export const savedItems = () => read<AgentItem>(SAVED);
export const topics = () => read<string>(TOPICS);
export const isSaved = (url: string) => savedItems().some((s) => s.url === url);

export function toggleSaved(item: AgentItem) {
  const saved = savedItems();
  if (saved.some((s) => s.url === item.url)) write(SAVED, saved.filter((s) => s.url !== item.url));
  else write(SAVED, [{ ...item, savedAt: new Date().toISOString() }, ...saved].slice(0, 50));
}

export const unfollow = (topic: string) => write(TOPICS, topics().filter((t) => t !== topic));

const esc = (s: string) => s.replace(/\\/g, "\\\\").replace(/;/g, "\\;").replace(/,/g, "\\,").replace(/\r?\n/g, "\\n");
const stamp = (iso: string) => iso.replace(/[-:]/g, "") + (iso.length === 16 ? "00" : "");
const nextDay = (date: string) => {
  const d = new Date(date + "T00:00:00Z");
  d.setUTCDate(d.getUTCDate() + 1);
  return d.toISOString().slice(0, 10).replace(/-/g, "");
};

/**
 * One calendar entry for an item with a start from its source. Times are Sydney times, as the sites give them.
 * No end is made up: an entry without one from the source has no end.
 *
 * :return: The .ics text, or null when the item has no start.
 */
export function calendarFile(item: AgentItem, now = new Date()): string | null {
  if (!item.start || !/^\d{4}-\d{2}-\d{2}(T\d{2}:\d{2})?$/.test(item.start)) return null;
  const timed = item.start.length === 16;
  const lines = [
    "BEGIN:VCALENDAR",
    "VERSION:2.0",
    "PRODID:-//WPCG app//EN",
    "BEGIN:VEVENT",
    `UID:${encodeURIComponent(item.url + "#" + item.start)}@wpcg-app`,
    `DTSTAMP:${now.toISOString().replace(/[-:]/g, "").slice(0, 15)}Z`,
    timed ? `DTSTART;TZID=Australia/Sydney:${stamp(item.start)}` : `DTSTART;VALUE=DATE:${item.start.replace(/-/g, "")}`,
  ];
  if (item.end && item.end.length === item.start.length && item.end >= item.start) {
    lines.push(timed ? `DTEND;TZID=Australia/Sydney:${stamp(item.end)}` : `DTEND;VALUE=DATE:${nextDay(item.end)}`);
  } else if (!timed) {
    lines.push(`DTEND;VALUE=DATE:${nextDay(item.start)}`);
  }
  lines.push(`SUMMARY:${esc(item.title)}`);
  if (item.where) lines.push(`LOCATION:${esc(item.where)}`);
  lines.push(`URL:${item.url}`, `DESCRIPTION:${esc(`From ${SOURCE_NAMES[item.source] ?? item.source}. ${item.url}`)}`, "END:VEVENT", "END:VCALENDAR");
  return lines.join("\r\n") + "\r\n";
}

export function downloadCalendar(item: AgentItem) {
  const ics = calendarFile(item);
  if (!ics) return;
  const a = document.createElement("a");
  a.href = URL.createObjectURL(new Blob([ics], { type: "text/calendar" }));
  a.download = (item.title.replace(/[^\w ]+/g, "").trim().slice(0, 40) || "event") + ".ics";
  a.click();
  setTimeout(() => URL.revokeObjectURL(a.href), 10000);
}

/** Share with the phone's own share sheet, or copy the link where there is none. */
export async function shareItem(item: AgentItem): Promise<"shared" | "copied" | "failed"> {
  const text = `${item.title}${item.when ? " · " + item.when : ""} (${item.source})`;
  try {
    if (navigator.share) {
      await navigator.share({ title: item.title, text, url: item.url });
      return "shared";
    }
    await navigator.clipboard.writeText(`${text} ${item.url}`);
    return "copied";
  } catch {
    return "failed";
  }
}

// Saving AI settings, or coming back from a provider's sign-in, reloads the page: the agent starts again by itself
// when it was started in this tab.
const STARTED = "wpcg-app:agent-started";
export const agentWasStarted = () => {
  try {
    return sessionStorage.getItem(STARTED) === "1";
  } catch {
    return false;
  }
};
export const markAgentStarted = () => {
  try {
    sessionStorage.setItem(STARTED, "1");
  } catch {
    return;
  }
};
