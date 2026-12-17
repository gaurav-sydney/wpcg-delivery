import type { JoinScreen, MoreScreen, NewsItem, NewsScreen } from "../types";
import { day } from "../format";
import { useScreen } from "../useScreen";
import { Card, Loading, Section, WebsiteLink } from "../ui";

export function NewsRow({ item }: { item: NewsItem }) {
  return (
    <Card href={item.url}>
      {item.date ? <span className="when">{day(item.date)}</span> : null}
      <strong>{item.title}</strong>
      {item.summary ? <span className="muted">{item.summary}</span> : null}
    </Card>
  );
}

function Install() {
  const standalone = typeof window !== "undefined" && (window.matchMedia("(display-mode: standalone)").matches || (navigator as { standalone?: boolean }).standalone);
  if (standalone) return null;
  const ios = typeof navigator !== "undefined" && /iphone|ipad|ipod/i.test(navigator.userAgent);
  return (
    <Section title="Add to your home screen">
      <p>
        {ios
          ? "In Safari, tap Share, then Add to Home Screen."
          : "In your browser's menu, choose Install app or Add to Home screen."}
      </p>
    </Section>
  );
}

export function More() {
  const more = useScreen<MoreScreen>("more");
  const news = useScreen<NewsScreen>("news");
  const join = useScreen<JoinScreen>("join");
  if (!more.data) return <Loading error={more.error} />;
  return (
    <>
      {join.data && (join.data.plans.length || join.data.page) ? (
        <Section title="Join WPCG">
          {join.data.perks.length ? (
            <ul className="perks">
              {join.data.perks.map((p) => (
                <li key={p}>{p}</li>
              ))}
            </ul>
          ) : null}
          {join.data.plans.map((p) => (
            <Card key={p.id || p.name} href={p.checkoutUrl}>
              <strong>{p.name}</strong>
              <span className="muted">{[p.priceLabel, p.period].filter(Boolean).join(" · ")}</span>
            </Card>
          ))}
          <p className="muted small">Joining and paying happen on the website.</p>
        </Section>
      ) : null}
      {news.data?.items.length ? (
        <Section title="News">
          {news.data.items.map((n) => <NewsRow key={n.url} item={n} />)}
          <WebsiteLink page={news.data.page} label="All news on the website" />
        </Section>
      ) : null}
      {more.data.getInvolved.length ? (
        <Section title="Get involved">
          {more.data.getInvolved.map((g) => (
            <Card key={g.label} href={g.url}>
              <strong>{g.label}</strong>
              <span className="muted">{g.blurb}</span>
            </Card>
          ))}
        </Section>
      ) : null}
      <Install />
      <Section title="About">
        {more.data.about ? <p>{more.data.about.line}</p> : null}
        <WebsiteLink page={more.data.about} label="About WPCG on the website" />
        <WebsiteLink page={more.data.contact} label="Contact the team" />
        <p className="muted small">An experimental app. Everything here comes from the WPCG website.</p>
      </Section>
    </>
  );
}
