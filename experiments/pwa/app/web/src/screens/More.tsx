import type { JoinScreen, MoreScreen } from "../types";
import { at } from "../base";
import { useScreen } from "../useScreen";
import { Loading, Section, TabIcon } from "../ui";

// Gaurav, 18 Dec: More loses its news section ("only news comes off"). The join call to action is one picture-led card
// with the plans as the site lists them and one button to WPCG's own join page. Get involved, add to home screen,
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

/** A small card with an icon, a title and one or two lines. */
function ActionTile({ href, icon, title, line }: { href: string; icon: string; title: string; line: string }) {
  return (
    <a className={`action-tile action-${icon}`} href={href} target="_blank" rel="noopener">
      <span className="action-icon"><TabIcon id={icon} /></span>
      <strong>{title}</strong>
      {line ? <span className="action-line">{line}</span> : null}
    </a>
  );
}

function Install() {
  const standalone = typeof window !== "undefined" && (window.matchMedia("(display-mode: standalone)").matches || (navigator as { standalone?: boolean }).standalone);
  if (standalone) return null;
  const ios = typeof navigator !== "undefined" && /iphone|ipad|ipod/i.test(navigator.userAgent);
  return (
    <div className="install-card">
      <span className="action-icon"><TabIcon id="install" /></span>
      <span className="install-text">
        <strong>Add to your home screen</strong>
        <span>{ios ? "In Safari, tap Share, then Add to Home Screen." : "In your browser's menu, choose Install app or Add to Home screen."}</span>
      </span>
    </div>
  );
}

export function More() {
  const more = useScreen<MoreScreen>("more");
  const join = useScreen<JoinScreen>("join");
  if (!more.data) return <Loading error={more.error} />;
  const joinUrl =
    join.data?.page?.url || join.data?.plans[0]?.checkoutUrl || "";
  // The join card above is the Join action, so it is not repeated in the grid.
  const actions = more.data.getInvolved.filter((g) => !(joinUrl && /^join/i.test(g.label)));
  return (
    <div className="join-page">
      {join.data && joinUrl ? (
        <section className="join-hero" aria-label="Join WPCG">
          <span className="join-art" aria-hidden="true">
            <img src={at("icon-192.png")} alt="" width={88} height={88} />
          </span>
          <div className="join-body">
            <span className="join-eyebrow">Membership</span>
            <h2>Be part of Wentworth Point</h2>
            <p>
              Support WPCG and stay connected with your local community, its
              events, member deals and news.
            </p>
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
                    <strong>{p.priceLabel}</strong>
                    <span>
                      {[p.name, p.period ? `per ${p.period}` : ""]
                        .filter(Boolean)
                        .join(" · ")}
                    </span>
                  </a>
                ))}
              </div>
            ) : null}
            {joinUrl ? (
              <a
                className="primary join-cta"
                href={joinUrl}
                target="_blank"
                rel="noopener"
              >
                Join WPCG
              </a>
            ) : null}
            <span className="join-note">
              You join and pay on the WPCG website.
            </span>
          </div>
        </section>
      ) : null}
      {actions.length ? (
        <Section title="Get involved">
          <div className="grid2">
            {actions.map((g) => <ActionTile key={g.label} href={g.url} icon={actionIcon(g.label)} title={g.label} line={g.blurb} />)}
          </div>
        </Section>
      ) : null}
      <Install />
      <Section title="About WPCG">
        {more.data.about?.line ? <p className="about-line">{more.data.about.line}</p> : null}
        <div className="grid2">
          {more.data.about ? <ActionTile href={more.data.about.url} icon="about" title="About us" line="Who we are" /> : null}
          {more.data.contact ? <ActionTile href={more.data.contact.url} icon="contact" title="Contact the team" line="Questions, ideas or volunteering" /> : null}
        </div>
        <p className="muted small">An experimental app. Everything here comes from the WPCG website.</p>
      </Section>
    </div>
  );
}
