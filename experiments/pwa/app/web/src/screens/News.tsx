import type { NewsScreen } from "../types";
import { day } from "../format";
import { useScreen } from "../useScreen";
import { Empty, ListRow, Loading, Section } from "../ui";

// The all-posts page (the P&C app's /news, 22 Dec 2026): every news post the app has, newest first, each opening in
// the app. Now's Latest news shows the newest few and "See all" comes here. Only a pack with routes.news has it.
export function News() {
  const { data, error } = useScreen<NewsScreen>("news");
  if (!data || !Array.isArray(data.items)) return <Loading error={error} />;
  return (
    <Section title="All news">
      {data.items.length ? (
        <div className="list-rows">{data.items.map((n) => <ListRow key={n.url} url={n.url} title={n.title} line={n.date ? day(n.date) : ""} />)}</div>
      ) : (
        <Empty title="No news yet">New posts show here as soon as they are published.</Empty>
      )}
    </Section>
  );
}
