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
