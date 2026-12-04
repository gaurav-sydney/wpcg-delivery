# lib: the factory's own WordPress code

Reusable themes and plugins that every site the factory assembles is built from. This is layer 0 of the factory
manifest, the platform kit. One module per theme or plugin, versioned on its own.

Status: three modules, first committed on 12 Nov 2026 as the packages built for WPSC staging. DP-022 W7 separates
them one at a time: what belongs to one industry moves to that pack's own module (`packs/<pack>/wp/...`), what
belongs to one business moves to its client package. All three are separated: `content` (0.2.0), `desk` (0.3.0) and,
since 21 Nov 2026, the theme (0.4.0), whose section styles moved to the sports-club pack and whose names are the
kit's. Only the theme's WordPress folder keeps the worked example's name, `wpsc-kadence`: a theme's folder is its
slug, so renaming it is a migration of its own (DP-009).

| Module | Version | WordPress folder | From | State |
|---|---|---|---|---|
| `fe.wp.themes:base` | 0.4.0 | `wpsc-kadence` | `wp/themes/base` | separated (only the folder keeps the worked example's name) |
| `fe.wp.plugins:content` | 0.2.0 | `fx-content` | `wp/plugins/content` | separated |
| `fe.wp.plugins:desk` | 0.3.0 | `fx-desk` | `wp/plugins/desk` | separated |

A pack's own module (`fe.wp.packs:<pack>`, WordPress folder `fx-<pack>`) follows the same layout and rules and is
listed under `modules` in its pack.yaml; the pipeline installs it after the kit.

## What belongs here, and what never does

| Belongs in `lib` | Lives elsewhere |
|---|---|
| A theme or plugin we wrote that more than one site will use | Third-party themes and plugins: pinned in the industry pack, installed by the pipeline, never copied here |
| Its own self-tests | One business's brand, pages and content: that business's `client` folder in the delivery lane |
| Configuration it ships with | Scripts the executor runs against a compiled package: the bundle's `pipeline` folder |

A module holds no business's name, colours or copy. If it needs them, it reads them from the compiled package.
The three worked examples meet it since DP-022 W7 (21 Nov 2026).

## Naming, the way Maven names a library

Every module has coordinates: `group:artifact:version`.

| Part | Rule | Example |
|---|---|---|
| group | `fe.wp.<type>`, where type is `themes` or `plugins` | `fe.wp.plugins` |
| artifact | Short, lower case, hyphens; says what it does, not who it was built for | `desk` |
| version | Semantic version; a released version is never rebuilt with different bytes | `0.3.0` |
| folder | The group after `fe.`, as folders, then the artifact | `lib/wp/plugins/desk` |
| WordPress folder name | `fx-` then the artifact. A worked example keeps the name it was built with until it is separated and renamed | `fx-desk` |

## Inside a module

```text
lib/wp/plugins/desk/
  module.yaml                 coordinates and build facts (below)
  README.md                   what it does, its settings, how to test it
  src/main/php/fx-desk/       the plugin exactly as WordPress installs it
  src/main/resources/         configuration it ships with, only if it has any
  src/test/php/               self-tests run with wp eval-file; each prints PASS, FAIL or SKIP per check (when the module has them)
```

`module.yaml` uses the same fields as the reference module in `factory/adlc`:

```json
{
  "schema_version": 1,
  "id": "wp-plugins-desk",
  "group": "fe.wp.plugins",
  "artifact": "desk",
  "version": "0.3.0",
  "kind": "wordpress-plugin",
  "source": "src/main/php",
  "test": "src/test/php",
  "wp_slug": "fx-desk",
  "built_from": {"package": "...", "package_sha256": "...", "tree_sha256": "..."}
}
```

`built_from.tree_sha256` is the fingerprint of everything under `src/main/php`. A test recomputes it, so an edit to
a module's code fails until the version and the fingerprint are changed together. `test` is left out while a module
has no self-tests in the repo.

`kind` is `wordpress-plugin` or `wordpress-theme`. Add `"resources": "src/main/resources"` only when that folder
exists. A theme also names its parent: `"parent_theme": "kadence"`.

## Build and release

- `python3 tools/lib_module.py package <module dir>` zips `src/main/php/<WordPress folder name>` into
  `dist/lib/<group>/<artifact>/<version>/`, with its sha256 beside it. `dist` is never committed. A version that is
  already packaged with different bytes is refused.
- `python3 tools/lib_module.py hash <module dir>` prints the source fingerprint.
- The zip and its sha256 are what the pipeline deploys and what the lock records.
- Self-tests run on a disposable local WordPress first (principle P8), then on staging by the executor.

## Adding a module

1. Add it to `layers` in the factory manifest (`design/site-factory.yaml`) with its `group`, `artifact` and `home`.
2. Create the folder above with `module.yaml`, `src/main/php` and, when it has self-tests, `src/test/php`.
3. Run the bundle's tests. The layout test fails on a module the manifest does not declare, on coordinates that
   disagree with the manifest, and on a third-party slug under `lib`.
