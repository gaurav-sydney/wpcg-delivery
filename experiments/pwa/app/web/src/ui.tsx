import type { ReactNode } from "react";

export const Card = ({ children, href }: { children: ReactNode; href?: string }) =>
  href ? (
    <a className="card" href={href} target="_blank" rel="noopener">
      {children}
    </a>
  ) : (
    <div className="card">{children}</div>
  );

export const Section = ({ title, children, more }: { title: string; children: ReactNode; more?: { label: string; onClick: () => void } }) => (
  <section>
    <div className="section-head">
      <h2>{title}</h2>
      {more ? (
        <button className="link" onClick={more.onClick}>
          {more.label}
        </button>
      ) : null}
    </div>
    {children}
  </section>
);

export const Empty = ({ children }: { children: ReactNode }) => <p className="empty">{children}</p>;

export const Loading = ({ error }: { error: string | null }) => <p className="empty">{error ?? "Loading…"}</p>;

export const WebsiteLink = ({ page, label }: { page: { url: string; title?: string } | null; label?: string }) =>
  page ? (
    <a className="website" href={page.url} target="_blank" rel="noopener">
      {label ?? `Open ${page.title ?? "the page"} on the website`}
    </a>
  ) : null;
