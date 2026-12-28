import { useEffect, useState } from "react";
import { session, tiles } from "../approvals";
import type { JoinScreen, MoreScreen } from "../types";
import { at } from "../base";
import { useScreen } from "../useScreen";
import { iconFor, Loading, Section, TabIcon } from "../ui";
import { itemLink, useOpen, type OpenItem } from "../nav";
import { InstallCard } from "../InstallCard";
import pack from "../../../pack/wpcg.json";

// Gaurav, 18 Dec: More loses its news section ("only news comes off"). The join call to action is one picture-led card
// with the plans as the site lists them. Gaurav, 18 Dec: each plan goes straight to that plan's payment page on the
// WPCG website (the checkout address the site's membership plugin gives), not to the join page. Issue #35: the card's
// words come from the pack, so the P&C app shows its P&C Donation options as a donation. Get involved, add to home screen,
// about and contact stay. The AI key settings live in Ask.

/** An icon for each Get involved action, by what its label says. */
function actionIcon(label: string) {
  const l = label.toLowerCase();
  if (l.includes("join")) return "join";
  if (l.includes("business")) return "business";
  if (l.includes("deal") || l.includes("offer")) return "deals";
  if (l.includes("newsletter")) return "newsletter";
  if (l.includes("contact")) return "contact";
  return "more";
}

/** The tab an address on the site belongs to (its events page goes to Events, its Local Guide to Find local), if any. */
function tabFor(url: string): string | null {
  const path = (() => {
    try {
      return new URL(url, location.href).pathname.replace(/^\/+|\/+$/g, "");
    } catch {
      return "";
    }
  })();
  if (pack.pages.events.includes(path)) return "events";
  if (path === "local-guide" || pack.pages.directory.includes(path)) return "directory";
  if (pack.pages.deals.includes(path)) return "deals";
  return null;
}

/** Whether an address is a page of a site the app knows (WPCG or WPSC), so it opens in the app. */
function onSite(url: string) {
  try {
    const host = new URL(url, location.href).host.replace(/^www\./, "");
    const sites = Object.values(pack.sites).flatMap((s) => Object.values(s)).map((u) => new URL(u).host.replace(/^www\./, ""));
    return host === location.host.replace(/^www\./, "") || sites.includes(host);
  } catch {
    return false;
  }
}

/** A small card with an icon, a title and one or two lines. A page of the site opens in the app; a form elsewhere
 * (a booking site or a sign-up form) opens in the browser. */
function ActionTile({ href, icon, title, line, open, go }: { href: string; icon: string; title: string; line: string; open: OpenItem; go: (tab: string) => void }) {
  const tab = tabFor(href);
  const inner = (
    <>
      <span className="action-icon"><TabIcon id={icon} /></span>
      <strong>{title}</strong>
      {line ? <span className="action-line">{line}</span> : null}
    </>
  );
  if (tab) {
    return (
      <a className={`action-tile action-${icon}`} href={href} onClick={(e) => { e.preventDefault(); go(tab); }}>
        {inner}
      </a>
    );
  }
  if (onSite(href)) {
    return (
      <a className={`action-tile action-${icon}`} {...itemLink(open, href)}>
        {inner}
      </a>
    );
  }
  return (
    <a className={`action-tile action-${icon}`} href={href} target="_blank" rel="noopener">
      {inner}
    </a>
  );
}


/** Send something and Committee votes, only for who may use them (AC-I3): anyone else sees More as it was. */
const OWN = {
  submit: { icon: "calendar", title: "Send something", line: "Events, classes, posts, listings and deals, for the committee to approve" },
  approvals: { icon: "share", title: "Committee votes", line: "Approve or reject what is sent in" },
} as const;

export function More({ go, openExtra }: { go: (tab: string) => void; openExtra: (id: keyof typeof OWN) => void }) {
  const [own, setOwn] = useState<(keyof typeof OWN)[]>([]);
  useEffect(() => {
    if (!pack.routes.unknownToNow) session().then((s) => setOwn(tiles(s)), () => undefined);
  }, []);
  const open = useOpen();
  const more = useScreen<MoreScreen>("more");
  const join = useScreen<JoinScreen>("join");
  if (!more.data) return <Loading error={more.error} />;
  const joinUrl = join.data?.page?.url || join.data?.plans[0]?.checkoutUrl || "";
  // The join card is the Join action and About has the Contact tile, so neither is repeated in the grid.
  // Gaurav, 18 Dec: the home page's six Quick actions cards, as the home page lists them; the pack's list without them.
  const homeActions = more.data.actions ?? [];
  const actions = homeActions.length
    ? homeActions.map((a) => ({ label: a.label, blurb: "", url: a.url }))
    : more.data.getInvolved.filter(
        (g) => !(joinUrl && /^join/i.test(g.label)) && !(more.data?.contact && /^contact/i.test(g.label)),
      );
  return (
    <div className="join-page">
      {join.data && joinUrl ? (
        <section className="join-hero" aria-label={`${pack.copy.joinEyebrow}: ${pack.shortName}`}>
          <span className="join-art" aria-hidden="true">
            <img src={at("icon-192.png")} alt="" width={88} height={88} />
          </span>
          <div className="join-body">
            <span className="join-eyebrow">{pack.copy.joinEyebrow}</span>
            <h2>{pack.copy.joinTitle}</h2>
            <p>{pack.copy.joinLead}</p>
            {join.data.plans.length ? (
              <div className="join-plans">
                {join.data.plans.map((p) => (
                  <a
                    key={p.id || p.name}
                    className="plan"
                    href={p.checkoutUrl || joinUrl}
                    target="_blank"
                    rel="noopener"
                  >
                    <span className="plan-name">{p.name}</span>
                    <strong>{p.priceLabel}</strong>
                    <span>{p.period ? `per ${p.period}` : "\u00a0"}</span>
                    <span className="plan-pay">Pay {p.priceLabel} ›</span>
                  </a>
                ))}
              </div>
            ) : (
              <a className="primary join-cta" href={joinUrl} target="_blank" rel="noopener">
                {pack.copy.joinCta}
              </a>
            )}
            <span className="join-note">{pack.copy.joinNote}</span>
          </div>
        </section>
      ) : null}
      {actions.length ? (
        <Section title={homeActions.length ? "What would you like to do?" : "Get involved"}>
          <div className="grid2">
            {actions.map((g) => <ActionTile key={g.label} href={g.url} icon={homeActions.length ? iconFor(g.label) : actionIcon(g.label)} title={g.label} line={g.blurb} open={open} go={go} />)}
          </div>
        </Section>
      ) : null}
      {own.length ? (
        <Section title="Members and committee">
          <div className="grid2">
            {own.map((id) => (
              <a key={id} className="action-tile action-more" href={at(id)} onClick={(e) => { e.preventDefault(); openExtra(id); }}>
                <span className="action-icon"><TabIcon id={OWN[id].icon} /></span>
                <strong>{OWN[id].title}</strong>
                <span className="action-line">{OWN[id].line}</span>
              </a>
            ))}
          </div>
        </Section>
      ) : null}
      <InstallCard />
      <Section title={pack.copy.aboutTitle}>
        <div className="grid2">
          {more.data.about ? <ActionTile href={more.data.about.url} icon="about" title="About us" line="Who we are" open={open} go={go} /> : null}
          {more.data.contact ? <ActionTile href={more.data.contact.url} icon="contact" title="Contact the team" line="Questions, ideas or volunteering" open={open} go={go} /> : null}
        </div>
        <p className="muted small">{pack.copy.sourceNote}</p>
        {pack.poweredBy.url ? (
          <a className="powered-by" href={pack.poweredBy.url} target="_blank" rel="noopener">
            {pack.poweredBy.label}
          </a>
        ) : null}
      </Section>
    </div>
  );
}
