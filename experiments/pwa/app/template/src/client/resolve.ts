// Renderer resolution: the closed-catalogue rule every app here follows (HomeBase projection.ts checkOutput/toCard,
// the agent widget's validate/fallback). A screen names components; only names in the pack's catalogue are drawn,
// with their props checked; anything else becomes the pack's fallback block. The pack's own code (React in HomeBase,
// plain DOM elsewhere) draws the resolved blocks. Nothing here builds HTML from strings.

import type { Block, Catalogue } from "../contracts.ts";

export interface Resolved {
  component: string;
  props: Record<string, unknown>;
  /** Present when the block was replaced by the fallback, saying why. */
  replaced?: string;
}

export interface ResolveOptions {
  /** The fallback component's name (it must be in the catalogue) and how its props are made from the reason. */
  fallback: { component: string; props: (reason: string) => Record<string, unknown> };
  /** At most this many blocks per screen (HomeBase canvas: 5). The rest is cut, never drawn. */
  max?: number;
}

export function resolveBlocks(blocks: unknown, catalogue: Catalogue, options: ResolveOptions): Resolved[] {
  if (!catalogue[options.fallback.component]) throw new Error(`The fallback ${options.fallback.component} is not in the catalogue.`);
  const list = Array.isArray(blocks) ? blocks : [];
  const out: Resolved[] = [];
  for (const raw of list.slice(0, options.max ?? 12)) {
    const b = raw as Partial<Block> | null;
    const name = typeof b?.component === "string" ? b.component : "";
    const spec = Object.prototype.hasOwnProperty.call(catalogue, name) ? catalogue[name] : undefined;
    if (!spec) {
      out.push(fallback(options, `unknown component ${name || "(none)"}`));
      continue;
    }
    const checked = spec.check(b?.props);
    out.push(checked.ok ? { component: name, props: checked.props as Record<string, unknown> } : fallback(options, `${name}: ${checked.error}`));
  }
  return out;
}

function fallback(options: ResolveOptions, reason: string): Resolved {
  return { component: options.fallback.component, props: options.fallback.props(reason), replaced: reason };
}
