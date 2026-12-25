# Handover: one config per site, and who approves (F-116, #95, #96, #88)

25 Dec 2026. Branch `wpcg/80-offers-production`, draft PR 89, stacked on PR 58. Nothing is merged, and nothing is on live.
Paused here on Gaurav's word: the way of working comes first.

## Done

- 0.7.0 is on staging and passed its staging check. 0.8.0 is in this branch only.
- One file of settings per site, `config/{staging,live,ci}.json`, checked against `config.schema.json`. The code is the same on
  every site. A missing, wrong or other site's file closes every door.
- Approvers from the committee sheet, from one person or from marked accounts (`approvers.from`), and the voting rule by name
  (`voting.rule`). Both sites are set to one person, Gaurav.
- In n8n, all switched off and tried with made-up data only: the live booking step, the live mail step, and a staging step
  that reads the committee sheet. In each, a node called Settings is the only thing that differs between sites.

## Test it locally first

```bash
php experiments/approvals/tests/unit.php                  # rules and settings, no WordPress
php experiments/approvals/config/check.php                # what differs between staging and live, and why
bash experiments/approvals/tests/live-deploy.sh           # the live package against a pretend host
python3 tools/design_check.py                             # specs and contracts agree
bash experiments/approvals/tests/wp/run.sh config production take-down scheduled together      # a throwaway WordPress
```

The last one needs `mariadb-server-core`, `mariadb-client-core`, php with mysqli and node, and fetches WordPress and jsdom
once. **It has not been run in the session that wrote this.** On commit 1b731f8 the pull request's own run passed all but one
line of `config`: the check expected 403 from the open form and the form rightly answered 422. The line is corrected here;
nothing else changed in code. Run the browser screens (`tests/screens.mjs`) once, at the end.

## Left, in this order

1. Run the list above. All green before anything moves.
2. 0.8.0 to staging: set its six private values on the server (`wp eval-file config/missing.php staging` names them; most can be copied there from
   the options 0.7.0 used, without printing them), deploy, `wp wpcg-appr config`, then the staging check. Keep the made-up
   offers. The check script on the host still calls `wp wpcg-appr sponsor`, which is gone: take that line out first.
3. Bring the two staging steps in n8n to the same nodes as the live ones, with staging's settings.
4. To use the sheet: an email beside Gaurav's name on it, a key for the sheet step, then `approvers.from` to `sheet`.
5. Event photos still ask the old question (`wpcg_appr_staging()`); two small shims in `config.php` answer it. Move photos to
   settings, then delete the shims. The committee admin tools and the P&C donation setup have the same question in code.
6. Screenshots 32 and 33 into `docs/screenshots/80/`.
7. Gaurav's: his test on staging and one real email (#87), how long details are kept (#86), the [wording](live/WORDS.md).
8. Live, only after his yes: [the plan](live/PLAN.md).

## Can't be the same on both sites

The site's address, the test marks, which doors are open, the two private test pages on staging, each site's own keys, and the
licensed membership and tables plugins, which belong on live only.
