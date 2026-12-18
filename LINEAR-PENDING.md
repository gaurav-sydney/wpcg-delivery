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

## P-WPCG-3: Bring WPCG staging level with live (18 Dec)
- state: In Review
- linear: none
- team: FE
- project: WPCG: Wentworth Point Community Group
- labels: Chore, staging
- requester: Gaurav (owner)
- kind: refactor/refinement (environment parity, no feature change)
- related: FE-119; 12 Dec go-live run on branches wpcg/live-delta and wpcg/live-cleanup (unmerged); P-WPCG-1, P-WPCG-2
- spec: go-live/STAGING-PARITY-20261218.md
- filed: 2026-12-18

Gaurav asked (18 Dec) whether the new WPCG work was on live, and to make staging match live so the two can be
compared. The 12 Dec go-live run had already put the assistant work, wpDataTables and the clean-up on live and then
copied live to staging. Since then live gained three items (the 19 Dec Twilight Christmas Market event and its
poster, and a draft food guide post) and a newer assistant index.

Live was copied onto staging again on 18 Dec, the same way as on 12 Dec. Staging keeps its own address, the staging
guard, its own Muse key, Stripe off, analytics and Google Drive off, and the WPCG app. Live was only read. Details,
checks and the undo are in the spec file.
