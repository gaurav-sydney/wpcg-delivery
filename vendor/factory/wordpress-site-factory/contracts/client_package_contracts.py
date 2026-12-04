"""Typed contracts for a WordPress site factory client package.

The package is what a business in the delivery lane supplies (design/client-package.yaml). These models hold
no business values, credentials or environment facts.
"""
from __future__ import annotations

from enum import Enum
from typing import Any, Literal

from pydantic import BaseModel, ConfigDict, Field, model_validator


class StrictModel(BaseModel):
    model_config = ConfigDict(extra="forbid", str_strip_whitespace=True)


class ItemStatus(str, Enum):
    MISSING = "missing"
    PLACEHOLDER = "placeholder"
    FINAL = "final"


class Mode(str, Enum):
    MANAGED = "managed"
    SEEDED = "seeded"


class Phase(str, Enum):
    INTAKE = "intake"
    BUILD = "build"
    STAGE = "stage"
    PROMOTE = "promote"


PHASE_ORDER = [Phase.INTAKE, Phase.BUILD, Phase.STAGE, Phase.PROMOTE]
SLUG = r"^[a-z0-9]+(?:-[a-z0-9]+)*$"


class ItemSpec(StrictModel):
    """One entry of design/client-package.yaml `items`."""

    id: str
    default_path: str
    format: Literal["json", "yaml", "csv", "markdown", "directory", "file"]
    required: bool
    needed_by: Phase
    mode: Mode
    wordpress: str
    applied_by: str
    columns: list[str] = Field(default_factory=list)
    note: str | None = None
    default: str | None = None   # FE-106: what a missing item becomes; missing content never stops a run


class PackageItem(StrictModel):
    """One entry of a client's package.yaml `items`."""

    status: ItemStatus
    path: str | None = None  # relative to the package folder; defaults to the spec's default_path
    note: str | None = None


class ClientPackage(StrictModel):
    """A client's package.yaml: the index of what the business has supplied."""

    schema_version: Literal["0.1"]
    kind: Literal["client-package"]
    factory: Literal["wordpress-site-factory"]
    business: str = Field(pattern=SLUG)
    pack: str = Field(pattern=SLUG)
    site_manifest: str
    record_types: dict[str, str] = Field(default_factory=dict)  # records file stem -> WordPress post type
    details_option: str | None = None  # WordPress option holding the details record
    items: dict[str, PackageItem]


class Page(StrictModel):
    slug: str = Field(pattern=SLUG)
    title: str = Field(min_length=1)
    parent: str | None = None
    template: str | None = None
    front_page: bool = False
    posts_page: bool = False
    sections: list[str] = Field(default_factory=list)
    copy_file: str | None = Field(default=None, alias="copy")  # path under content/pages/
    seo_title: str | None = None
    seo_description: str | None = None


class Pages(StrictModel):
    pages: list[Page] = Field(min_length=1)


class MenuItem(StrictModel):
    label: str = Field(min_length=1)
    page: str | None = None
    url: str | None = None
    children: list["MenuItem"] = Field(default_factory=list)

    @model_validator(mode="after")
    def _one_target(self) -> "MenuItem":
        if bool(self.page) == bool(self.url):
            raise ValueError(f"menu item '{self.label}' needs exactly one of page or url")
        return self


class Menu(StrictModel):
    name: str = Field(min_length=1)
    location: str | None = None
    items: list[MenuItem] = Field(default_factory=list)


class Menus(StrictModel):
    menus: list[Menu] = Field(min_length=1)


class PostFrontMatter(StrictModel):
    title: str = Field(min_length=1)
    slug: str = Field(pattern=SLUG)
    date: str = Field(pattern=r"^\d{4}-\d{2}-\d{2}$")
    category: str | None = None
    featured: str | None = None  # media slot
    excerpt: str | None = None
    dummy: bool = False


class Finding(StrictModel):
    level: Literal["ERROR", "WARN"]
    code: str
    where: str
    message: str


# DP-022 W7: the roles the kit theme styles with. The client's brand.tokens file maps each role to one of its own
# colour names (a `roles` map), or names the role itself. A role left out keeps the theme's default.
COLOR_ROLES = ["ink", "ink_deep", "accent", "accent_strong", "accent_soft", "surface", "muted", "text", "line",
               "line_strong", "on_ink", "line_on_ink", "muted_on_ink", "faint_on_ink", "control_line"]
FONT_ROLES = ["display", "label", "body"]


class BrandFont(StrictModel):
    family: str = Field(pattern=r"^[A-Za-z0-9][A-Za-z0-9 \-]*$")
    weights: list[int] = Field(default_factory=list)


class Brand(StrictModel):
    """The brand the kit theme is built with: colours and fonts by role, from brand.tokens (DP-022 W7)."""

    colors: dict[str, str] = Field(default_factory=dict)    # role -> #RRGGBB
    fonts: dict[str, BrandFont] = Field(default_factory=dict)

    @model_validator(mode="after")
    def _known_roles(self) -> "Brand":
        unknown = sorted(set(self.colors) - set(COLOR_ROLES)) + sorted(set(self.fonts) - set(FONT_ROLES))
        if unknown:
            raise ValueError(f"not a brand role: {unknown}")
        return self


class CompiledPackage(StrictModel):
    """What the executor receives: one JSON file, no YAML or CSV parsing needed on the server."""

    schema_version: Literal["0.1"]
    kind: Literal["compiled-client-package"]
    business: str
    pack: str
    identity_meta_key: str
    placeholders: list[str]
    details_option: str | None
    details: dict[str, Any]
    media: list[dict[str, Any]]
    pages: list[dict[str, Any]]
    menus: list[dict[str, Any]]
    posts: list[dict[str, Any]]
    records: list[dict[str, Any]]
    acceptance: dict[str, Any]
    site_title: str = ""
    defaulted: list[dict[str, str]] = Field(default_factory=list)   # FE-106: every default the run applied
    brand: Brand = Field(default_factory=Brand)                     # DP-022 W7: built into the kit theme


MODELS = [ClientPackage, Pages, Menus, PostFrontMatter, CompiledPackage]
