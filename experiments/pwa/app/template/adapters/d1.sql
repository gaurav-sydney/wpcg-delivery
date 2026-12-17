-- Journey PWA template: the D1 adapter's tables, with the default names (adapters/d1.ts DEFAULT_TABLES).
-- A delivery copies this into its migrations. A delivery that already has its own tables (HomeBase) maps names in
-- the adapter's `tables` setting instead and adds only what it lacks (command_log).

CREATE TABLE IF NOT EXISTS screen_model (
  scope_id   TEXT NOT NULL,
  member_id  TEXT NOT NULL DEFAULT '',
  key        TEXT NOT NULL,
  stamp      TEXT NOT NULL,
  epoch      INTEGER NOT NULL,
  revision   TEXT NOT NULL,
  data       TEXT NOT NULL,
  built_at   TEXT NOT NULL DEFAULT (strftime('%Y-%m-%dT%H:%M:%fZ', 'now')),
  PRIMARY KEY (scope_id, member_id, key)
);

CREATE TABLE IF NOT EXISTS screen_epoch (
  scope_id TEXT PRIMARY KEY,
  epoch    INTEGER NOT NULL
);

CREATE TABLE IF NOT EXISTS command_log (
  scope_id   TEXT NOT NULL,
  id         TEXT NOT NULL,
  op         TEXT NOT NULL,
  member_id  TEXT NOT NULL DEFAULT '',
  result     TEXT NOT NULL,
  applied_at TEXT NOT NULL DEFAULT (strftime('%Y-%m-%dT%H:%M:%fZ', 'now')),
  PRIMARY KEY (scope_id, id)
);

CREATE TABLE IF NOT EXISTS push_subscription (
  id         TEXT PRIMARY KEY,
  scope_id   TEXT NOT NULL,
  member_id  TEXT NOT NULL DEFAULT '',
  endpoint   TEXT NOT NULL UNIQUE,
  keys       TEXT NOT NULL,
  created_at TEXT NOT NULL DEFAULT (strftime('%Y-%m-%dT%H:%M:%fZ', 'now'))
);
CREATE INDEX IF NOT EXISTS push_subscription_scope ON push_subscription (scope_id, member_id);
