# Linear pending

Issues that Linear can't take yet (the workspace is at its free plan limit), kept here so work isn't blocked.
Same format in every FRACTEDGE repo. When Linear has room, each entry is filed there retroactively and gets its
FE id on the `linear:` line; from then on Linear is the record and the entry stays here as history.

How to use it:

- **Add an issue:** a new `## P-<KEY>-<n>: <title>` heading (KEY is the repo's short name, n counts up and is
  never reused), the fields below, a blank line, then the description as you'd write it in Linear.
- **Fields:** `state` (Backlog, Todo, Ready, In Progress, In Review, Blocked, Done, Canceled), `linear` (`none`
  until filed), `team`, `project`, `labels`, `requester`, `kind`, `related`, `spec`, `filed` (date).
- **Ready is Gaurav's.** The pickup only reads this file on `origin/main`, so an entry is Ready once Gaurav has
  merged it as Ready. Sessions never set Ready or Done. Done and Canceled are set here on main too.
- **Filing in Linear later:** create the issue with the same text, put its FE id on the `linear:` line and
  commit. The pickup then leaves the entry to Linear.

## P-WPCG-1: WPCG PWA experiment: assistant features as an installable app with push alerts
- state: Backlog
- linear: none
- team: FE
- project: WPCG: Wentworth Point Community Group
- labels: experiment, Feature
- requester: Gaurav (owner)
- kind: experiment (owner idea); not in the PRD or feature register until it works and Gaurav verifies it
- related: F-80, F-83, F-87 (assistant and partner surface), FE-241 (public events calendar idea)
- spec: experiments/pwa/DESIGN.md
- filed: 2026-12-17

Gaurav's idea (17 Dec): the WPCG chat assistant's features as a PWA, a second surface over the same public data the
assistant reads, for push alerts and a more app-like feel than chat.

Done so far: read-only design check of the assistant's endpoints, a screen map, a push plan and gaps
(`experiments/pwa/DESIGN.md`). Nothing built; nothing on staging or live changed.

Next, once Gaurav picks the Cloudflare account and address: X0, an installable read-only PWA (Now, Events, Find local,
Deals, News, Join, Ask) on screen JSON built by a Worker, with no WordPress change.
