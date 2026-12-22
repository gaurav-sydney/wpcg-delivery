// In-app navigation to an item's detail screen (Gaurav, 18 Dec: "shouldn't it be fully navigable"). Cards keep
// their page address as href, so long-press and copy still give the website link; a tap opens the item in the app.
import { createContext, useContext, type MouseEvent } from "react";

/** What a card already knows about an item. The detail screen uses it when the app's own data does not have the page
 * (an item the agent found on the sports club's site, say). */
export interface ItemHint {
  source?: "WPCG" | "WPSC";
  kind?: string;
  title: string;
  url: string;
  when?: string;
  start?: string;
  end?: string;
  where?: string;
  detail?: string;
}

export type OpenItem = (url: string, hint?: ItemHint) => void;

export const OpenContext = createContext<OpenItem>((url) => {
  window.open(url, "_blank", "noopener");
});

export const useOpen = () => useContext(OpenContext);

/** href and onClick for a link that opens the item in the app. A modified click (new tab) still goes to the page. */
export function itemLink(open: OpenItem, url: string, hint?: ItemHint) {
  return {
    href: url,
    onClick: (e: MouseEvent) => {
      if (e.metaKey || e.ctrlKey || e.shiftKey || e.altKey || e.button !== 0) return;
      e.preventDefault();
      open(url, hint);
    },
  };
}
