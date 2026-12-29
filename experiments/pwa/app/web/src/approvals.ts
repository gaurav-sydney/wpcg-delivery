// The approval journey's calls (wpcg-approvals mu-plugin, plan P-WPCG-8). Same address as the app, so the website's
// own sign-in cookie carries over; POSTs carry the nonce from session.
import { at } from "./base";

export interface Field { key: string; label: string; kind: "text" | "textarea" | "datetime" | "date" | "url" | "email" | "select" | "file"; required?: boolean; options?: string[]; hint?: string; rows?: number }
export interface SubType { id: string; label: string; blurb: string; fields: Field[] }
export interface Plan { id: number; label: string; price: string; url: string }
export interface Session {
  signedIn: boolean; name: string; committee: boolean; member: { id: number; label: string } | null; types: SubType[];
  nonce: string; loginUrl: string; loginCommitteeUrl: string; plans: Plan[]; fileMaxMb: number; open: boolean; staging: boolean;
}
export interface Item {
  id: number; type: string; typeLabel: string; status: "review" | "approved" | "rejected" | "taken_down"; held?: boolean; rule?: string; title: string; summary: string;
  fields: { label: string; value: string }[]; image: string; fileUrl: string; from: string; plan: string; test: boolean;
  submitted: string; decided: string | null; outcome: string; approvals: number; rejections: number; committee: number;
  needed: number; myVote: "" | "approve" | "reject"; link: string;
}
export interface Mine { id: number; typeLabel: string; title: string; status: Item["status"]; submitted: string; decided: string | null; link: string; test: boolean; held?: boolean }

const API = (p: string) => at("api/approvals/" + p);

async function read<T>(res: Response): Promise<T> {
  const data = (await res.json().catch(() => ({}))) as T & { error?: string; fields?: Record<string, string> };
  if (!res.ok) {
    const e = new Error(data.error || "The site didn't answer. Try again in a moment.") as Error & { fields?: Record<string, string> };
    e.fields = data.fields;
    throw e;
  }
  return data;
}

const get = <T,>(p: string) => fetch(API(p), { credentials: "same-origin", headers: { accept: "application/json" }, cache: "no-store" }).then((r) => read<T>(r));
const post = <T,>(p: string, nonce: string, body: unknown) =>
  fetch(API(p), { method: "POST", credentials: "same-origin", headers: { "content-type": "application/json", "x-wpcg-nonce": nonce }, body: JSON.stringify(body) }).then((r) => read<T>(r));

export const session = () => get<Session>("session");
export const pending = () => get<{ review: Item[]; decided: Item[] }>("pending");
export const mine = () => get<{ items: Mine[] }>("mine");
export const vote = (nonce: string, id: number, v: "approve" | "reject", note: string) => post<{ item: Item }>("vote", nonce, { id, vote: v, note });

export function submit(nonce: string, type: string, fields: Record<string, string>, file: File | null, source: "form", test: boolean) {
  const fd = new FormData();
  fd.append("data", JSON.stringify({ type, fields, source, test }));
  if (file) fd.append("file", file);
  return fetch(API("submit"), { method: "POST", credentials: "same-origin", headers: { "x-wpcg-nonce": nonce }, body: fd }).then((r) => read<{ item: Item }>(r));
}

/** Links this phone's alerts (already turned on in the bell) to the signed-in account, for committee and submitter alerts. */
export async function linkPhone(nonce: string): Promise<void> {
  if (!("serviceWorker" in navigator)) throw new Error("This browser can't take alerts.");
  const sub = await (await navigator.serviceWorker.ready).pushManager.getSubscription();
  if (!sub) throw new Error("Turn on alerts for this phone first: tap the bell at the top.");
  await post("link-push", nonce, { endpoint: sub.endpoint });
}

/** What an item is right now, in the words the screens use: a kept draft is never called live (F-124). */
export function stateWord(i: { status: string; held?: boolean }): string {
  if (i.status === "taken_down") return "Off the site";
  if (i.status === "approved") return i.held ? "Kept as a draft" : "Approved";
  return i.status === "rejected" ? "Not accepted" : "With the committee";
}

/** Who is looking, in short; nothing for a stranger. */
export interface Who { signedIn: boolean; committee: boolean; types: { id: string }[] }
export const who = () => get<{ me?: Who }>("menu").then((r) => r.me);

/** The screens this person may open from More: only who may send, and only who may vote (AC-I3). */
export function tiles(s: Who | null | undefined): ("submit" | "approvals")[] {
  if (!s?.signedIn) return [];
  return [...(s.types.length ? (["submit"] as const) : []), ...(s.committee ? (["approvals"] as const) : [])];
}
