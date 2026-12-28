# Offer a class on the live site: the plan (#60, F-112)

Prepared 24 Dec 2026; 0.9.0 (28 Dec) goes on with publishing held at draft: whatever is approved stays a private draft, for every
type, until `publish.to` says site and a person puts it on the site (F-124). It goes on only with Gaurav's yes to this version.

## What is on live now (read from live, 24 Dec 2026)

WordPress 7.2 on PHP 8.2, with the WPCG app at `/app/`. No approvals engine, no engine tables, no committee role. The
events, membership and tables plugins are the versions staging runs. One phone has app alerts on. "Offer a class" opens the
older general form, and stays that way.

## What is added, and nothing else

| Added | What it does | Taken off by |
|---|---|---|
| `mu-plugins/wpcg-approvals.php` and its folder, 0.9.0, with `config/live.json` | settling, voting, publishing, the booking pages, taking a page off the site, the Offers screen at `/app/offers` | `deploy.sh --rollback` or `--remove` |
| the app's screens, `mu-plugins/wpcg-app/app/` | Send something and Committee votes in the More tab, for who may use them. What sends its alerts is not replaced | `--rollback` |
| `mu-plugins/wpcg-event-photos.php` and its folder | event photos, with uploads closed | `--rollback` |
| `plugins/wpcg-community-ops` | the admin tools, for the accounts `tools.accounts` names; none publishes while `publish.to` is draft | `--rollback` |
| five tables, `wpcg_appr_*` | offers, votes, log | `--remove` |
| settings, `wpcg_appr_*` and `wpcg_offer_*` | the private values the config names: addresses and key fingerprints | `--remove` |
| one role, on one account | the committee is Gaurav alone, so his vote decides | `--remove` |

No other plugin, theme, existing page or menu changes. The committee's tile is added as the page
is served, for that one account only.

## Closed on live until `doors.open` in `config/live.json` opens it

- the public form
- submissions by members: the door is open, and `members.who` lets only whoever approves through it
- the reporting tables in wpDataTables
- app alerts to residents' phones when a class is published

Settling and voting alerts go to that one account.

## Order on the day

1. Gaurav says yes to the version he reviewed.
2. `sh experiments/approvals/live/deploy.sh`: looks only.
3. The private values, one at a time, typed on the server and never in the repo: `sh .../deploy.sh --set <name> < value` for
   `president` (who approves), `group_mailbox`, `mail_step` (the fingerprint of the mail step's key) and `booking_step` (the
   booking step's address). The deploy refuses while one is missing.
   `sh .../deploy.sh --keep` first: a copy of files and database, before anything is stored.
4. `WPCG_LIVE_PARTS="engine app photos tools" WPCG_LIVE_YES=<commit> sh .../deploy.sh --apply`: keeps a copy of files and database, adds the files and the config,
   checks six addresses, and puts itself back if one is wrong.
5. The live booking step gets the fingerprint the deploy printed, in its Settings node, and both live steps are switched on.
   The group's mailbox needs the three labels the mail step names. Without the booking step no class can go out, because a
   class is on the website and TidyCal together (F-114).
6. Gaurav labels the one conversation. It waits as an offer.
7. He settles it and votes. TidyCal gets one private page per session, and the class is kept as a draft.
8. Once `publish.to` is site: he sets each page's hours in TidyCal to its session and taps Put it on the site. Both go public together.

## What to know before saying yes

- **Publishing is public.** The workflow is only seen by the committee, but the class appears on the website, its events
  page, the app and what the site's assistant can answer.
- **It can't publish early.** The date, the venue, the times, the places and how people register each have to be settled first,
  and every session's booking page has to offer its own time and no other.
- **Contact details.** A phone number or address shows only if he ticks it for that class. The organiser's other
  details stay on the committee's screen. "Run by" is public: the group's name, or a person's own name once he confirms it.
- **A phone alert is tested when it is linked.** An alert arrives at once, or the screen says it didn't. Mail from the live site to a
  committee member hasn't been seen arriving yet: look for the first one, in spam too.
- **The database copy** holds members' data, so it stays on the hosting account, readable by that account only.
- **Rollback** puts the files back and leaves the data. **Remove** also drops the engine's own tables. Neither unpublishes
  a class or closes its booking pages, so first take each class off with Undo on its Offers screen: that
  closes both. Bookings already made stay in TidyCal, and nobody is written to.
