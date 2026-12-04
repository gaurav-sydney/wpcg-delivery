# Website L1 template

The structure of an L1 (what and why) for a website the factory builds from a logo and a short interview. Worked
example: [WPSC website L1](../../../../delivery/wpsc/specs/website/L1.md), written backwards from the 11 Nov 2026
staging build.

Status: IDEA. Derived from one site. The fixed lists named below (personality words, look directions, type pairings,
template families) are not yet defined; whether they belong here or in each industry pack is an open decision.

L1 stays vendor-neutral: it names capabilities, never products. The industry pack binds products at L2.

## 1. Sections

Sections 1 and 2 are new. Sections 3 to 14 are the existing L1 structure with the Experience lens rows made explicit.
An answer that is not known is an open question (OQ-n), never a guess.

| # | Section | What to record | Fixed choices | What the factory derives from it |
|---|---|---|---|---|
| 0 | Header | Status, business id, lens (Experience), industry pack, owner who approves | Pack from the pack list | Which pack supplies default pages, content types and roles |
| 1 | Capture | What the client handed over: logo files and formats, interview date and who was interviewed, existing site or social pages, existing copy and photos, each with a source id | none | The source list; what is a placeholder from day one |
| 2 | Brand brief | Purpose in one sentence. Audiences, each with the one action the site wants from them. Three to five personality words. Voice rules and words to avoid. Look direction. Colours taken from the logo. Imagery rule. | Personality words, look direction and type pairing are picked from fixed lists | Colour tokens, type pairing, template family, button and panel style, moodboard image prompts, tone of draft copy |
| 3 | Scope | Increment goal in one sentence; in; out | none | What is built now and what waits |
| 4 | Decision register | D-n: a decisive statement ("will"), reason, source | none | Rules the build and every later change obey |
| 5 | Capability map | Theme, feature group, feature (F-n), priority 1 to 3. Site features first, then integrations as subscribed capabilities (calendar, forms, chatbot, social, lead-generation content, newsletter, payments, login) | Integration list from the factory's capability catalogue | Which pack sections are switched on; which capability bundles the business subscribes to |
| 6 | Audiences, tasks and navigation | Top tasks per audience; primary navigation; page inventory with the purpose of each page and the action it ends on | Page pattern from the pack | Sitemap, menus, the call to action on each page |
| 7 | Content model and owners | Each content type, where its record lives, who maintains it, whether seed content is dummy | Content types from the pack; additions are decisions | Content types, editing sections, seed records, what blocks go-live |
| 8 | Roles | Who edits what without the admin area; who holds the admin area | Roles from the pack | Logins, editing sections per role |
| 9 | Context | Actors, surrounding systems, C4 context diagram | none | Integration boundaries |
| 10 | Lens essentials | The ten Experience rows: brand and theme, information architecture, UX journeys with click targets, component inventory, content model, SEO, structured data, accessibility, performance, analytics | none | Targets the L2 detail and the tests are written against |
| 11 | Acceptance criteria | One or more AC-n per feature, each observable on the site | none | The verify stage and the visual regression baseline |
| 12 | Constraints and targets | Real numbers only | none | Test thresholds |
| 13 | Open questions | OQ-n, with what each one blocks | none | The placeholder list; the go-live gate |
| 14 | Sources | SRC-n | none | Traceability |

## 2. Derivation map: from L1 answer to client package

Each row is one hand-off from the L1 to the client package ([client-package.yaml](client-package.yaml)).

| L1 answer | Becomes | Client package item | Approved by |
|---|---|---|---|
| Logo colours, look direction, type pairing (section 2) | Colour tokens with contrast pairs, fonts, radii, spacing | brand.tokens, brand.fonts | Owner, at the design gate |
| Logo files (section 1) | Site identity, favicon, social image | brand.logos | Client |
| Voice rules, personality (section 2) | Guidelines; tone of every drafted heading and intro | brand.guidelines, content.pages | Client |
| Imagery rule (section 2) | Generated moodboard images in named slots, each marked placeholder until the client supplies a photo with usage rights | media.index | Client, per image |
| Audiences and actions, page inventory (section 6) | Pages, parents, the call to action on each | site.pages | Owner |
| Primary navigation (section 6) | Menus and their locations | site.menus | Owner |
| Content model (section 7) | Seed records per content type | content.records, content.posts | Client, before go-live |
| Contact and legal facts (sections 1, 13) | Details record, legal pages | org.details, org.legal | Client |
| SEO and structured data rows (section 10) | Site name, tagline, organisation entity, social profiles | site.seo | Owner |
| Acceptance criteria and targets (sections 11, 12) | Checks run at verify; review widths | tests.acceptance | Owner |
| Integrations (section 5) | A subscription to each capability bundle, and the slot on the site where it appears | The business's capability list, not the client package | Owner |

Two rules keep the derivation repeatable:

1. A model step picks from the fixed lists and gives its reason. Plain code turns the pick into tokens and files.
2. Anything the interview cannot supply (prices, names, hours, legal facts, real photos) is created as a placeholder
   with the question the client must answer. Placeholders can be staged. They block go-live.

## 3. Gates

One design gate: the owner and the client review one page showing palette, type, sitemap, moodboard and three sample
sections, and approve or change it. Everything before it is derivation; everything after it is assembly. This is the
intake gate of [site-factory.yaml](site-factory.yaml).

## 4. The interview (about 20 minutes)

Each question fills one field in section 2, 5, 6 or 7. Offer the fixed choices; write the answer in the client's words.

1. In one sentence, what is this website for?
2. Who are the three groups you most want to reach?
3. For each group, what is the one thing you want them to do on the site?
4. Pick three to five words for how the organisation sounds (from the list). Which words would you never use?
5. Show two or three sites you like and one you dislike. What about each?
6. Which colours in your logo are yours to use everywhere, and which belong only to the logo?
7. Bold or quiet? Dense or airy? Square or rounded? (Look direction, from the list.)
8. Do you have photos you own, with consent from the people in them? Until then, generated images stand in.
9. What do you sell, take bookings for, or sign people up to?
10. Which of these do you want: enquiry form, calendar, newsletter, social feed, chat assistant, member login?
11. Who will keep the site current, and what will each of them change week to week?
12. What must be true on launch day for you to call it a success?

Facts collected separately, by form: legal name, registration numbers, address, phone, email, hours, social handles,
legal documents.
