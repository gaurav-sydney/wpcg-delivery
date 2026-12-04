# WordPress site factory

Assembles a WordPress site for a business from a reusable kit, an industry pack and the business's own site manifest and client package.

| File | What it is |
|---|---|
| `design/site-factory.yaml` | The parent manifest: principles, layers, lifecycle phases and gates, guards, environments, configuration sources |
| `packs/sports-club/pack.yaml` | First industry pack: plugin stack, capability sheet, content types, desk sections, pages, operating rules |
| `lib/README.md` | Where the factory's own themes and plugins live, how they are named (`fe.wp.plugins:desk`) and what a module contains |
| `lib/wp/themes/base`, `lib/wp/plugins/content`, `lib/wp/plugins/desk` | The three packages built for WPSC staging, committed byte for byte as worked-example modules. Each README lists what has to move out before the module is reusable |
| `tools/lib_module.py` | `hash` and `package` for a library module. Needs no WordPress |
| `design/client-site.template.yaml` | What a business in the delivery lane supplies, and which phase each item blocks |
| `design/WEBSITE-L1-TEMPLATE.md` | The structure of a website L1 written from a logo and a short interview, the map from each L1 answer to a client package item, and the interview questions |
| `design/client-package.yaml` | Where each supplied thing is kept in Git, what it becomes in WordPress, how it is applied, and whether a re-run may overwrite it |
| `design/deploy-pipeline.yaml` | The executor's stages (validate, compile, preflight, backup, provision, apply, verify, lock, promote, handoff) and their rules |
| `contracts/client_package_contracts.py`, `contracts/schemas/` | Pydantic models of the package and their generated JSON schemas |
| `tools/client_package.py` | `validate`, `compile` and `runbook` for a client package. Needs no WordPress |
| `contracts/site_factory_contracts.py`, `tools/site_factory.py` | The factory's own descriptors through typed models (`validate`, DP-022 W1), and a business's environment bindings (`validate-binding <SYSTEMS.yaml> [--phase stage]`, W2): secret references only, every setting its environment needs |
| `design/SYSTEMS.template.yaml` | Template of `delivery/<business>/environment/SYSTEMS.yaml`: one canonical `EnvironmentBinding` per environment |
| `pipeline/wp/apply-package.php`, `verify-package.php` | Scripts the executor runs with `wp eval-file` against the compiled package |
| `pipeline/EXECUTOR-RUNBOOK.md` | How the executor runs a deployment |
| `tests/` | Tests of the above, with a fictional fixture package and stubbed WordPress functions |

## Layout

Read like a Maven project. The `layout` section of `design/site-factory.yaml` is the source; `tests/test_layout.py` checks it against the folders.

| Kind | Home | Maven habit |
|---|---|---|
| Descriptor and designs | `design/` | Parent POM |
| Our reusable WordPress code | `lib/wp/<type>/<artifact>/` | Library modules with group, artifact and version |
| Industry config and seed data | `packs/<pack>/` | Profile and dependency management; resources |
| Executor scripts and runbook | `pipeline/` | Lifecycle phases bound to steps |
| Build-time tooling | `tools/` | Build plugin |
| Typed models and schemas | `contracts/` | Model |
| Tests and fixtures | `tests/` | `src/test` |
| One business's facts | the business's `client` folder in the delivery lane | The application that depends on the factory |
| Environment bindings | the business's `environment/SYSTEMS.yaml` in the delivery lane | One profile per environment |
| Build output | `dist/` at the repo root, never committed | `target` |

Third-party themes and plugins are dependencies: pinned in a pack, installed by the pipeline, never copied into `lib`.

Factory lane: this bundle. Delivery lane: `delivery/<business>/.../design/site.yaml`, `delivery/<business>/.../client/` and `delivery/<business>/environment/SYSTEMS.yaml`.

## Client package in one minute

```bash
T=capabilities/experience/wordpress-site-factory/tools/client_package.py
python3 $T validate delivery/<business>/.../client --phase stage     # or promote
python3 $T compile  delivery/<business>/.../client --out dist/<business>
python3 $T runbook  delivery/<business>/.../client --deploy-dir <folder on the server>
```

- Each item in `package.yaml` is `missing`, `placeholder` or `final`. A site can be staged on placeholders; promote needs every supplied item final.
- Managed items (page existence, slug, parent, template, menus) are enforced on every run. Seeded items (page body, posts, records, media, details) are created once and then belong to WordPress.
- Every object the pipeline creates carries `_fx_key`, so a second run changes nothing.

Status: IDEA. Derived from one hand-built site (`delivery/wpsc/capabilities/client-delivery/website-redesign/design/site.yaml`). No runtime evidence is filed here. The validator, compiler and runbook are tested. The two PHP scripts pass a syntax check and an idempotency run against stubbed WordPress functions; they have not run on a WordPress site. The three library modules ran on WPSC staging as the executor reported; their self-test scripts are in each module's `src/test/php`, and the stage 2 report is filed with the WPSC website bundle.
