# WPCG Delivery Workspace

This workspace groups WPCG capability artefacts that were previously split across `features/`, `processes/`, `activepieces/` and `windmill/f/`.

Every capability bundle is conservative about runtime evidence. Source presence or historical evidence does not imply that an integration is currently connected or verified.

| Domain / capability | Grouped artefacts |
|---|---|
| communications / community-onboarding | Windmill flow, subscriber-onboarding feature |
| content / guest-author | Windmill flow, feature, deep-mock design |
| content / publish-approved-post | publication capability design |
| directory / business-listing | Windmill flow, approval feature |
| engagement / contribution-dashboard | dashboard feature |
| engagement / offer-a-class | Windmill flow, operational-view feature, Activepieces design and acceptance tests |
| engagement / volunteer | Windmill flow |
| events / community-event | Windmill flow |
| sponsorship / sponsor-journey | Windmill flow |
| treasury / monthly-reconciliation | Windmill flow, Activepieces design and acceptance tests |

`journeys.yaml` is the WPCG cross-capability journey index. `shared/` contains contracts referenced by more than one WPCG bundle.

## Receiving WPSC-published content (23 Nov 2026)

WPSC's assistant publishes **events, classes, deals and its own directory listing** straight into WPCG — these reuse
existing WPCG capabilities (`events.community-event`, `engagement.offer-a-class`, `directory.business-listing`) plus a
new **Deals** capability (new content type, likely a second Directorist directory type so it reuses the listing
adapter and the add/update processes from DP-033). Incoming records carry `source=wpsc`. WPSC jobs stay on WPSC and are
not synced here. The authoring/HITL surface is on the WPSC side; WPCG keeps its own committee-approval gate where it
already has one.

## Extraction (self-contained repo)

This bundle is built to be lifted into its own repo + CI in one shot — see
[`../_extraction/README.md`](../_extraction/README.md) and [`extraction.yaml`](extraction.yaml). The access contract is
in [`environment/`](environment/) as DOCUMENTED (secret names, no values):

    python3 factory/tools/seed_client_repo.py --business wpcg --out ../wpcg-delivery --git-init
