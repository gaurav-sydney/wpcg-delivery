"""Typed contracts for the WordPress site factory's own descriptors (DP-022 W1).

design/site-factory.yaml (the parent manifest), packs/<pack>/pack.yaml (industry packs) and design/deploy-pipeline.yaml
(the executor's stages) load through these models. They hold no business values, credentials or environment facts:
a business's facts are in its client package (client_package_contracts.py) and its environment binding (W2).

`cross_check` holds the rules that span files, such as a pipeline stage naming a phase the manifest declares.
`SiteEnvironmentBindings` (W2) is a business's delivery/<business>/environment/SYSTEMS.yaml: one canonical
model.core.EnvironmentBinding per environment, secret references only; `binding_problems` checks it against the manifest.
`SiteRequest` (W3B) is one founder-approved request to create or remove a sandbox site; `site_request_problems` says
why `factory sandbox` must refuse it.
"""
from __future__ import annotations

from datetime import datetime
from typing import Any, Literal

import re
import sys
from pathlib import Path

from pydantic import BaseModel, ConfigDict, Field, model_validator

sys.path.insert(0, str(Path(__file__).resolve().parents[4]))
from model.core import EnvironmentBinding, validate_reference_locator  # noqa: E402  (W2 extends the canonical binding)

SLUG = r"^[a-z0-9]+(?:-[a-z0-9]+)*$"
SEMVER = r"^\d+\.\d+\.\d+$"

# The settings a WordPress site's environment binding may hold (W2). Values are facts or locators, never secrets.
BINDING_SETTINGS = ["site_url", "wordpress_path", "hosting_account", "hosting_order", "executor", "deploy_channel",
                    "backup_path", "rollback_path", "mutation_authority"]
SECRET_NAME = re.compile(r"(?i)(pass(word|wd|phrase)?|secret|token|api[_-]?key|private[_-]?key|credential|bearer)")
SITE_BINDING_KIND = "wordpress-site"


class StrictModel(BaseModel):
    model_config = ConfigDict(extra="forbid", str_strip_whitespace=True)


def _unique(values: list[str], what: str) -> None:
    dupes = sorted({v for v in values if values.count(v) > 1})
    if dupes:
        raise ValueError(f"{what} must be unique: {dupes}")


# ---------------------------------------------------------------- the manifest (design/site-factory.yaml)

class Principle(StrictModel):
    id: str = Field(pattern=r"^P\d+$")
    rule: str


class KitModule(StrictModel):
    """One reusable module of the platform kit. A library module has Maven-style coordinates; a pipeline one has a home."""
    id: str = Field(pattern=SLUG)
    role: str
    worked_example: str
    group: str | None = None
    artifact: str | None = None
    version: str | None = Field(default=None, pattern=SEMVER)
    wp_slug: str | None = None
    home: str
    state: str

    @model_validator(mode="after")
    def coordinates_complete(self):
        coords = [self.group, self.artifact, self.version, self.wp_slug]
        if any(c is not None for c in coords) and not all(c is not None for c in coords):
            raise ValueError(f"module {self.id}: group, artifact, version and wp_slug come together")
        return self


class PackRef(StrictModel):
    id: str = Field(pattern=SLUG)
    source: str
    state: str


class Layer(StrictModel):
    """One layer of a site: 0 the kit, 1 the industry pack, 2 the site pack, 3 the environment."""
    layer: int = Field(ge=0, le=3)
    name: str = Field(pattern=SLUG)
    changes_per: str
    lane: Literal["factory", "delivery"] = "factory"
    modules: list[KitModule] = []
    packs: list[PackRef] = []
    contents: list[str] = []
    source: str | None = None

    @model_validator(mode="after")
    def says_what_it_holds(self):
        if not (self.modules or self.packs or self.contents):
            raise ValueError(f"layer {self.layer}: names its modules, its packs or its contents")
        _unique([m.id for m in self.modules], f"layer {self.layer} module ids")
        _unique([p.id for p in self.packs], f"layer {self.layer} pack ids")
        return self


class LayoutEntry(StrictModel):
    kind: str = Field(pattern=SLUG)
    maven: str
    home: str
    holds: str
    state: str | None = None
    lane: Literal["factory", "delivery"] = "factory"
    tracked: bool = True


class Dependencies(StrictModel):
    declared_in: str
    installed_by: str
    vendored: Literal["never"]    # principle P4: a third-party theme or plugin is never copied into lib


class LifecyclePhase(StrictModel):
    """One lifecycle phase: who owns it, what it needs and makes, and the gate that ends it.

    DP-022 W1 names it Phase; it is LifecyclePhase because client_package_contracts.Phase (the package's four-step
    enum) already holds that name, and check_design refuses a new duplicate model name."""
    id: str = Field(pattern=SLUG)
    prompt: int | str
    owner: str
    inputs: list[str] = Field(min_length=1)
    does: list[str] = Field(min_length=1)
    outputs: list[str] = Field(min_length=1)
    gate: str
    environment: Literal["local", "staging", "production"] | None = None   # the binding the phase reads (W2)

    @property
    def owner_key(self) -> str:
        """The owners-table key the owner names: 'design (Experience lens)' -> design, 'QA' -> qa."""
        return self.owner.split()[0].lower()


class Guard(StrictModel):
    """A failure that cost a round trip on the worked example, and the guard that prevents it."""
    id: str = Field(pattern=r"^G\d+$")
    failure: str
    guard: str


class EnvironmentSpec(StrictModel):
    """What an environment is for and what it needs. Its facts (URLs, executor, secret references) are a binding (W2).

    `binding` names the settings a business's binding for this environment must hold (BINDING_SETTINGS)."""
    purpose: str
    needs: list[str] = Field(min_length=1)
    state: Literal["not built", "built"] | None = None
    binding: list[str] = []

    @model_validator(mode="after")
    def binding_names_known_settings(self):
        unknown = sorted(set(self.binding) - set(BINDING_SETTINGS))
        if unknown:
            raise ValueError(f"binding names settings a site binding does not have: {unknown}; known {BINDING_SETTINGS}")
        _unique(self.binding, "binding settings")
        return self


class Configuration(StrictModel):
    from_pack: list[str]
    from_site_manifest: list[str]
    from_environment: list[str]
    never_in_git: list[str] = Field(min_length=1)


class Packaging(StrictModel):
    namespace_prefix: str = Field(pattern=r"^[a-z]+_$")
    note: str
    artefacts: list[str] = Field(min_length=1)


class SiteFactory(StrictModel):
    """design/site-factory.yaml: the parent descriptor of every site the factory assembles."""
    schema_version: Literal["0.1"]
    kind: Literal["site-factory"]
    factory_id: str = Field(pattern=SLUG)
    version: str = Field(pattern=SEMVER)
    principles: list[Principle] = Field(min_length=1)
    layers: list[Layer] = Field(min_length=1)
    layout: list[LayoutEntry] = Field(min_length=1)
    dependencies: Dependencies
    phases: list[LifecyclePhase] = Field(min_length=1)
    resolution_order: list[str] = Field(min_length=1)
    section_types: list[str] = Field(min_length=1)
    guards: list[Guard] = Field(min_length=1)
    environments: dict[Literal["local", "staging", "production"], EnvironmentSpec]
    configuration: Configuration
    packaging: Packaging
    owners: dict[str, str]
    open_items: list[str] = []

    @model_validator(mode="after")
    def manifest_is_coherent(self):
        _unique([p.id for p in self.principles], "principle ids")
        _unique([p.id for p in self.phases], "phase ids")
        _unique([g.id for g in self.guards], "guard ids")
        _unique([e.kind for e in self.layout], "layout kinds")
        if [l.layer for l in self.layers] != list(range(len(self.layers))):
            raise ValueError("layers are numbered 0, 1, 2 ... in order")
        unowned = [f"{p.id} ({p.owner})" for p in self.phases if p.owner_key not in self.owners]
        if unowned:
            raise ValueError(f"phase owner not in owners: {unowned}")
        undeclared = [f"{p.id} ({p.environment})" for p in self.phases
                      if p.environment is not None and p.environment not in self.environments]
        if undeclared:
            raise ValueError(f"phase environment not in environments: {undeclared}")
        return self

    def phase(self, phase_id: str) -> LifecyclePhase | None:
        return next((p for p in self.phases if p.id == phase_id), None)

    @property
    def phase_ids(self) -> list[str]:
        return [p.id for p in self.phases]

    @property
    def packs(self) -> list[PackRef]:
        return [p for l in self.layers for p in l.packs]


# ---------------------------------------------------------------- an industry pack (packs/<pack>/pack.yaml)

class ThemePin(StrictModel):
    slug: str = Field(pattern=SLUG)
    version: str
    type: str | None = None


class PluginPin(StrictModel):
    slug: str = Field(pattern=SLUG)
    version: str | None = None
    owns: list[str] = Field(min_length=1)
    required: bool
    state: str | None = None

    @model_validator(mode="after")
    def required_is_pinned(self):
        if self.required and self.version is None:   # guard G10: the pack pins versions; preflight compares
            raise ValueError(f"plugin {self.slug}: a required plugin pins its version")
        return self


class Rejected(StrictModel):
    slug: str = Field(pattern=SLUG)
    reason: str


class Stack(StrictModel):
    wordpress: str
    parent_theme: ThemePin
    plugins: list[PluginPin] = Field(min_length=1)
    rejected: list[Rejected] = []

    @model_validator(mode="after")
    def slugs_unique(self):
        _unique([p.slug for p in self.plugins], "plugin slugs")
        kept = {p.slug for p in self.plugins} & {r.slug for r in self.rejected}
        if kept:
            raise ValueError(f"plugins both pinned and rejected: {sorted(kept)}")
        return self


class ContentType(StrictModel):
    id: str = Field(pattern=r"^[a-z][a-z0-9_]*$")
    public: bool | None = None
    kind: str | None = None
    fields: list[str] = Field(min_length=1)


class PackRole(StrictModel):
    id: str = Field(pattern=r"^[a-z][a-z0-9_]*$")
    can: list[str] = Field(min_length=1)


class DeskSection(StrictModel):
    id: str = Field(pattern=r"^[a-z][a-z0-9_]*$")
    writes: str
    engine: str
    layout: str | None = None


class DefaultPage(StrictModel):
    slug: str = Field(pattern=SLUG)
    kind: str | None = None
    intro_link: str | None = None
    sections: list[str] = []


class Seed(StrictModel):
    rule: str
    sets: list[str] = Field(min_length=1)


class IndustryPack(StrictModel):
    """Layer 1: one industry's pinned third-party stack, content types, desk sections, pages and rules."""
    schema_version: Literal["0.1"]
    kind: Literal["industry-pack"]
    pack_id: str = Field(pattern=SLUG)
    version: str = Field(pattern=SEMVER)
    factory: str = Field(pattern=SLUG)
    stack: Stack
    capability_sheet: dict[str, dict[str, Any]] = {}
    content_types: list[ContentType] = []
    roles: list[PackRole] = []
    desk_sections: list[DeskSection] = []
    sections: list[str] = []
    default_pages: list[DefaultPage] = []
    required_records: list[str] = []          # guard G8: setup creates them and the self-test checks them
    operating_rules: list[str] = []
    seed: Seed | None = None
    configuration_left_for_owner: list[str] = []
    # DP-022 W7: the pack's own WordPress code (its definitions for the kit modules), as module folders relative to
    # the pack's folder, each with a module.yaml like a lib module. Provision installs them after the kit.
    modules: list[str] = []

    @model_validator(mode="after")
    def pack_is_coherent(self):
        _unique(self.modules, "pack modules")
        _unique([c.id for c in self.content_types], "content type ids")
        _unique([d.id for d in self.desk_sections], "desk section ids")
        _unique([p.slug for p in self.default_pages], "default page slugs")
        sheets = set(self.capability_sheet) - {p.slug for p in self.stack.plugins}
        if sheets:   # principle P7: a capability sheet is read from a pinned plugin's source
            raise ValueError(f"capability sheets for plugins the stack does not pin: {sorted(sheets)}")
        return self


# ---------------------------------------------------------------- the deploy pipeline (design/deploy-pipeline.yaml)

class PipelineRule(StrictModel):
    id: str = Field(pattern=r"^R\d+$")
    rule: str


class PipelineStage(StrictModel):
    """One stage of the executor's pipeline, bound to a lifecycle phase of the manifest."""
    id: str = Field(pattern=SLUG)
    phase: str = Field(pattern=SLUG)
    where: str
    command: str | None = None
    does: list[str] = []
    gate: str | None = None
    passes_when: str

    @model_validator(mode="after")
    def says_what_runs(self):
        if not self.command and not self.does:
            raise ValueError(f"stage {self.id}: names its command or what it does")
        return self


class DeployPipeline(StrictModel):
    """design/deploy-pipeline.yaml: the executor-owned phases broken into stages run in order."""
    schema_version: Literal["0.1"]
    kind: Literal["deploy-pipeline"]
    factory: str = Field(pattern=SLUG)
    version: str = Field(pattern=SEMVER)
    rules: list[PipelineRule] = Field(min_length=1)
    stages: list[PipelineStage] = Field(min_length=1)
    not_yet_defined: list[str] = []

    @model_validator(mode="after")
    def ids_unique(self):
        _unique([r.id for r in self.rules], "pipeline rule ids")
        _unique([s.id for s in self.stages], "pipeline stage ids")
        return self


# ---------------------------------------------------------------- rules across files

def cross_check(manifest: SiteFactory, packs: dict[str, IndustryPack], pipeline: DeployPipeline,
                packs_on_disk: list[str] | None = None) -> list[str]:
    """Problems between the manifest, its packs and the pipeline. packs: the manifest's pack id -> the loaded pack."""
    problems = []
    if pipeline.factory != manifest.factory_id:
        problems.append(f"pipeline is for factory {pipeline.factory}, the manifest is {manifest.factory_id}")
    declared = manifest.phase_ids
    for s in pipeline.stages:
        if s.phase not in declared:
            problems.append(f"pipeline stage {s.id} names unknown phase {s.phase}; the manifest declares {declared}")
    for ref in manifest.packs:
        pack = packs.get(ref.id)
        if pack is None:
            problems.append(f"pack {ref.id}: {ref.source} is missing")
            continue
        if pack.pack_id != ref.id:
            problems.append(f"pack {ref.id}: {ref.source} declares pack_id {pack.pack_id}")
        if pack.factory != manifest.factory_id:
            problems.append(f"pack {ref.id}: is for factory {pack.factory}, the manifest is {manifest.factory_id}")
    for source in sorted(set(packs_on_disk or []) - {r.source for r in manifest.packs}):
        problems.append(f"{source} is not listed in the manifest's industry-pack layer")
    return problems


# ---------------------------------------------------------------- a business's environment (SYSTEMS.yaml, W2)

class SiteEnvironmentBindings(StrictModel):
    """delivery/<business>/environment/SYSTEMS.yaml for a site the factory builds: one binding per environment.

    Each binding is the canonical model.core.EnvironmentBinding (kind wordpress-site): its settings hold the site's
    facts (BINDING_SETTINGS), its credential_refs the secret references. A secret value anywhere in the settings is
    refused before the binding is parsed, and the error never repeats the value."""
    model_config = ConfigDict(extra="forbid", str_strip_whitespace=True, hide_input_in_errors=True)
    schema_version: Literal["0.1"]
    kind: Literal["site-environment-bindings"]
    business: str = Field(pattern=SLUG)
    factory: str = Field(pattern=SLUG)
    bindings: list[EnvironmentBinding] = Field(min_length=1)

    @model_validator(mode="before")
    @classmethod
    def no_secret_values(cls, data: Any):
        if not isinstance(data, dict) or not isinstance(data.get("bindings"), list):
            return data
        for i, b in enumerate(data["bindings"]):
            if not isinstance(b, dict) or not isinstance(b.get("settings"), dict):
                continue
            for key, value in b["settings"].items():
                secret = bool(SECRET_NAME.search(str(key)))
                if not secret and isinstance(value, str):
                    try:
                        validate_reference_locator(value)
                    except ValueError:
                        secret = True
                if secret:
                    raise ValueError(f"bindings.{i}.settings.{key} holds a secret value: keep it in the secret store "
                                     "and name it with a secret reference in credential_refs")
        return data

    @model_validator(mode="after")
    def bindings_are_site_bindings(self):
        _unique([b.environment_id for b in self.bindings], "binding environment ids")
        for b in self.bindings:
            if b.environment_id not in ("local", "staging", "production"):
                raise ValueError(f"binding {b.environment_id}: environment is local, staging or production")
            if b.kind != SITE_BINDING_KIND:
                raise ValueError(f"binding {b.environment_id}: kind is {SITE_BINDING_KIND}, not {b.kind}")
            unknown = sorted(set(b.settings) - set(BINDING_SETTINGS))
            if unknown:
                raise ValueError(f"binding {b.environment_id}: unknown settings {unknown}; known {BINDING_SETTINGS}")
        return self

    def binding(self, environment: str) -> EnvironmentBinding | None:
        return next((b for b in self.bindings if b.environment_id == environment), None)


def binding_problems(manifest: SiteFactory, doc: SiteEnvironmentBindings, phase: str | None = None) -> list[str]:
    """Problems between a business's bindings and the manifest. Every binding holds the settings its environment's
    spec names; with `phase`, the environment that phase reads must have a binding."""
    problems = []
    if doc.factory != manifest.factory_id:
        problems.append(f"bindings are for factory {doc.factory}, the manifest is {manifest.factory_id}")
    for b in doc.bindings:
        spec = manifest.environments.get(b.environment_id)
        if spec is None:
            problems.append(f"binding {b.environment_id}: the manifest declares no such environment")
            continue
        missing = [s for s in spec.binding if not b.settings.get(s)]
        if missing:
            problems.append(f"binding {b.environment_id}: lacks {missing}, which its environment needs")
    if phase is not None:
        p = manifest.phase(phase)
        if p is None:
            problems.append(f"unknown phase {phase}; the manifest declares {manifest.phase_ids}")
        elif p.environment is not None and doc.binding(p.environment) is None:
            problems.append(f"phase {phase} needs the {p.environment} environment binding; there is none")
    return problems


# ---------------------------------------------------------------- a sandbox site request (site-requests/<id>.yaml, W3B)

HOSTING_ACCOUNT = re.compile(r"\bu\d+\b")
PASSWORD_NOT_KEPT = "generated, used once, not kept"


class SiteRequestResult(StrictModel):
    """What a create request produced, read back from the provider. Never a password: the admin password is
    generated, used once and not kept, and the record says so."""
    model_config = ConfigDict(extra="forbid", str_strip_whitespace=True, hide_input_in_errors=True)
    created_by: str
    domain: str = Field(pattern=r"^[a-z0-9.-]+\.[a-z]{2,}$")
    setup_started_at: datetime | None = None
    setup_completed_at: datetime | None = None
    wordpress_installation_id: str | None = None
    root_directory: str | None = None
    admin_password: str = PASSWORD_NOT_KEPT

    @model_validator(mode="after")
    def password_not_kept(self):
        if not self.admin_password.startswith(PASSWORD_NOT_KEPT):
            raise ValueError(f"result.admin_password says '{PASSWORD_NOT_KEPT}'; a site request never holds a password")
        return self


class SiteRequest(StrictModel):
    """delivery/<business>/environment/site-requests/<id>.yaml: one founder-approved request to create or remove a
    sandbox WordPress site on the agent's hosting account (DP-022 W3B). The chat writes it from the founder's
    approval; `factory sandbox` acts only on a request `site_request_problems` admits. A draft (no approval yet)
    loads, and is refused."""
    model_config = ConfigDict(extra="forbid", str_strip_whitespace=True, hide_input_in_errors=True)
    id: str = Field(pattern=r"^[A-Za-z0-9]+(?:-[A-Za-z0-9]+)*$")
    kind: Literal["create", "remove"]
    account: str = Field(pattern=r"^u\d+$")
    order_id: int
    purpose: str = Field(min_length=1)
    until: str = Field(min_length=1)
    domain: str | None = Field(default=None, pattern=r"^[a-z0-9.-]+\.[a-z]{2,}$")   # the site a remove request names
    approved_by: str | None = None
    approved_at: datetime | None = None
    approval_quote: str | None = None
    result: SiteRequestResult | None = None

    @model_validator(mode="after")
    def remove_names_its_site(self):
        if self.kind == "remove" and self.domain is None:
            raise ValueError("a remove request names the site it removes in domain")
        return self

    @property
    def approved(self) -> bool:
        return bool(self.approved_by and self.approved_at and self.approval_quote)


def site_request_problems(request: SiteRequest, kind: str, binding: EnvironmentBinding | None,
                          created_domains: set[str] | frozenset[str] = frozenset()) -> list[str]:
    """Why `factory sandbox <kind>` must refuse this request, or [] to admit it.

    The account and order it may touch are the sandbox binding's (hosting_account, hosting_order): never another
    account's, never another order's. A remove request names a site the factory created, i.e. a domain in the
    results of its create requests (`created_domains`)."""
    problems = []
    if request.kind != kind:
        problems.append(f"request {request.id} is a {request.kind} request, not {kind}")
    if not request.approved:
        problems.append(f"request {request.id} is not approved: approved_by, approved_at and approval_quote are needed")
    if binding is None:
        return problems + ["no sandbox binding: the account and order a request may touch are unknown"]
    accounts = HOSTING_ACCOUNT.findall(binding.settings.get("hosting_account", ""))
    order = binding.settings.get("hosting_order")
    if not accounts or not order:
        problems.append(f"binding {binding.environment_id} lacks hosting_account or hosting_order")
    else:
        if request.account != accounts[0]:
            problems.append(f"request {request.id}: account {request.account} is not the agent account {accounts[0]}")
        if str(request.order_id) != order:
            problems.append(f"request {request.id}: order {request.order_id} is not the agent account's order {order}")
    if request.kind == "remove" and request.domain not in created_domains:
        problems.append(f"request {request.id}: {request.domain} is not a site the factory created")
    return problems


MODELS = [SiteFactory, Layer, LifecyclePhase, Guard, EnvironmentSpec, IndustryPack, DeployPipeline, PipelineStage,
          SiteEnvironmentBindings, SiteRequest]
