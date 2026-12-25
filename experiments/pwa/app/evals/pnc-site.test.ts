// The P&C site (P-WPCG-14, 21 Dec 2026): which WPCG home sections it keeps and the P&C words they get.
// Criteria AC-BS7 and AC-BS8 in experiments/pwa/PNC-SITE.md. Needs php on the PATH.
import { describe, expect, test } from "vitest";
import { execFileSync } from "node:child_process";
import { fileURLToPath } from "node:url";

const PHP = fileURLToPath(new URL("./pnc-site.php", import.meta.url));
const run = (input: unknown) => JSON.parse(execFileSync("php", [PHP, JSON.stringify(input)], { encoding: "utf8" }));

// Shortened copies of the WPCG home page's own markup (page 1699, 21 Dec 2026).
const HERO = `<!-- wp:group {"align":"full","className":"wpcg-v2-hero","style":{"background":{"backgroundImage":{"url":"https://wpcg.example/wp-content/uploads/2025/03/bridge.jpg","id":136,"source":"file"},"backgroundSize":"cover"}}} -->
<div class="wp-block-group alignfull wpcg-v2-hero"><p class="wpcg-v2-eyebrow">WENTWORTH POINT, NSW</p>
<h1 class="wp-block-heading wpcg-v2-title">Wentworth Point Community Hub</h1>
<p><strong><a href="https://wpcg.example/about-us/" title="Home V2">An initiative of Wentworth Point Community Group →</a></strong></p>
<p class="wpcg-v2-lead">Local news, events, classes, deals, services and useful community information.</p>
<div class="wp-block-button"><a class="wp-block-button__link" href="https://wpcg.example/join-wpcg/">Become a Member</a></div>
<!-- wp:social-links -->
<ul class="wp-block-social-links"><!-- wp:social-link {"url":"https://www.instagram.com/wentworthpointcg/","service":"instagram"} /--></ul>
<!-- /wp:social-links --></div>
<!-- /wp:group -->`;
const EVENTS = `<div id="whats-on"><p class="wpcg-v2-section-label">UPCOMING EVENTS</p><h2>What’s on in Wentworth Point</h2>
<p>Community events, festivals and local activities happening next.</p>
<!-- wp:shortcode -->
[wpcg_event_cards_v2 limit="3" exclude_category="class, Workshop" more_url="/events/" title=""]
<!-- /wp:shortcode --></div>`;
const NEWS = `<p class="wpcg-v2-section-label">COMMUNITY NEWS</p><h2>Latest from the peninsula</h2>[wpcg_post_cards limit="3"]
<!-- wp:html -->
<section class="wpcg-latest-newsletter"><h3>Community Newsletter — Latest</h3><p>Catch up on local stories, upcoming events, community initiatives</p></section>
<style>.wpcg-latest-newsletter{display:grid}</style>
<!-- /wp:html --></div>`;

describe("P&C site", () => {
  test("PS-E1 (AC-BS7): only the hero, events and news sections of the WPCG home page are kept", () => {
    const r = run({
      sections: [
        ["wpcg-v2-hero", "", "WENTWORTH POINT, NSW"],
        ["", "", "WORKING WITH OUR COMMUNITY WPCG works alongside local organisations"],
        ["wpcg-v2-floating-wrap", "", "WHAT'S HAPPENING NOW [wpcg_portal_stats]"],
        ["wpcg-v2-section", "whats-on", "UPCOMING EVENTS What’s on"],
        ["wpcg-v2-section wpcg-v2-section-soft", "", "CLASSES & ACTIVITIES"],
        ["wpcg-v2-section", "", "LOCAL DEALS"],
        ["wpcg-v2-section wpcg-v2-section-soft", "", "EXPLORE WENTWORTH POINT The Local Guide"],
        ["", "", "QUICK ACTIONS What would you like to do?"],
        ["wpcg-v2-section wpcg-v2-section-soft", "", "COMMUNITY NEWS Latest from the peninsula FROM OUR NEWSLETTER Catch up on local stories, upcoming events, community initiatives"],
        ["wpcg-v2-section", "", "FIND LOCAL Businesses around Wentworth Point"],
        ["", "", "STAY CONNECTED"],
        ["", "", ""],
      ],
      words: [],
    });
    expect(r.sections).toEqual(["hero", "", "", "events", "", "", "", "", "news", "", "", ""]);
  });

  test("PS-E2 (AC-BS8): the hero says P&C, links WPCG and the P&C app, drops WPCG's social links and uses a P&C photo", () => {
    const [hero] = run({ sections: [], words: [["hero", HERO, "https://wpcg.example/wp-content/uploads/2025/05/pc-bbq.jpg"]] }).words;
    expect(hero).toContain("WENTWORTH POINT PUBLIC SCHOOL");
    expect(hero).toContain("Your P&amp;C Hub");
    expect(hero).toContain('href="https://wpcg.example/"');
    expect(hero).toContain("Powered by Wentworth Point Community Group →");
    expect(hero).toContain('href="/app/">Get the P&amp;C app');
    expect(hero).toContain('"url":"https://wpcg.example/wp-content/uploads/2025/05/pc-bbq.jpg"');
    expect(hero).not.toMatch(/Community Hub|Become a Member|instagram|bridge\.jpg|join-wpcg/);
  });

  test("PS-E3 (AC-BS8): events show the P&C's own cards; news gets P&C words; no photo keeps WPCG's", () => {
    const [events, news, hero] = run({ sections: [], words: [["events", EVENTS, ""], ["news", NEWS, ""], ["hero", HERO, ""]] }).words;
    expect(events).toContain('[wpcg_pnc_event_cards limit="3" more_url="/events/" title=""]');
    expect(events).not.toContain("wpcg_event_cards_v2");
    expect(events).toContain("What’s on at our school");
    expect(news).toContain("Latest from the P&amp;C");
    expect(news).toContain("[wpcg_post_cards");
    expect(news).not.toMatch(/wpcg-latest-newsletter|Community Newsletter/);
    expect(news).toContain("</div>");
    expect(hero).toContain("bridge.jpg");
  });
  test("PS-E4 (AC-BS8): the home page's description and share previews say what the P&C site is, not WPCG's home text", () => {
    const { share } = run({
      sections: [], words: [],
      share: { "og:description": "WENTWORTH POINT, NSW Wentworth Point Community Hub WORKING WITH OUR COMMUNITY", "og:title": "Wentworth Point Public School P&C", "twitter:description": "WENTWORTH POINT, NSW" },
    });
    expect(share["og:description"]).toBe("Events, news and fundraising for our school community, from the Wentworth Point Public School P&C.");
    expect(share["twitter:description"]).toBe(share["og:description"]);
    expect(share["og:title"]).toBe("Wentworth Point Public School P&C");
  });
  test("PS-E5 (AC-BS1): the P&C site asks search engines not to list it, even on its home page", () => {
    const { robots } = run({ sections: [], words: [], robots: { noindex: "", nofollow: "", "max-image-preview": "max-image-preview:large" } });
    expect(robots).toEqual({ noindex: "noindex", nofollow: "nofollow", "max-image-preview": "max-image-preview:large" });
  });
  test("PS-E6 (AC-BS8): the hero uses the chosen stock photo once it is on the server, else the newest P&C post's picture", () => {
    const hero = (has: boolean) => run({ sections: [], words: [], hero: [has, "https://site.example/wp-content/uploads", "https://site.example/post-photo.jpg"] }).hero;
    expect(hero(true).file).toBe("wpcg-app/brand/pnc/hero-pexels-8457621.jpg");
    expect(hero(true).pick).toBe("https://site.example/wp-content/uploads/wpcg-app/brand/pnc/hero-pexels-8457621.jpg");
    expect(hero(false).pick).toBe("https://site.example/post-photo.jpg");
  });
  test("PS-E7 (bug, 22 Dec 2026): on staging the P&C site's app links and ?wpcg_brand=pnc open the P&C app at /pnc-app/, not the WPCG app", () => {
    const r = run({
      sections: [], words: [["hero", HERO, "", "/pnc-app/"]],
      app_path: ["preview", "host", ""],
      redirect: [["preview", "pnc", "/app/"], ["preview", "pnc", "/app/events"], ["preview", "", "/app/"], ["host", "pnc", "/app/"], ["", "pnc", "/app/"], ["preview", "pnc", "/events/"]],
    });
    expect(r.words[0]).toContain('href="/pnc-app/">Get the P&amp;C app');
    expect(r.app_path).toEqual(["/pnc-app/", "/app/", "/app/"]);
    expect(r.redirect).toEqual(["/pnc-app/", "/pnc-app/events", "", "", "", ""]);
  });
});
