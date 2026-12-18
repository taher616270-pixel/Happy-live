-- Levels foundation for the web track, rebuilt from the levels 2.22.1
-- feature semantics (badges, ladder, charge level, panel settings).
-- Deployment gate: apply once before Worker code reads these tables.
-- CREATE TABLE IF NOT EXISTS makes this file safe to re-run.

CREATE TABLE IF NOT EXISTS user_levels (
  user_id TEXT PRIMARY KEY REFERENCES users(id) ON DELETE CASCADE,
  exp INTEGER NOT NULL DEFAULT 0 CHECK (exp >= 0),
  charge_exp INTEGER NOT NULL DEFAULT 0 CHECK (charge_exp >= 0),
  updated_at TEXT NOT NULL
);

CREATE TABLE IF NOT EXISTS level_settings (
  key TEXT PRIMARY KEY,
  value TEXT NOT NULL,
  updated_at TEXT NOT NULL,
  updated_by_admin_id TEXT REFERENCES admin_accounts(id) ON DELETE SET NULL
);

INSERT OR IGNORE INTO level_settings (key, value, updated_at) VALUES
  ('levels.enabled', '1', '2026-12-18T00:00:00.000Z'),
  ('levels.exp_per_level', '1000', '2026-12-18T00:00:00.000Z'),
  ('levels.curve_multiplier', '1.5', '2026-12-18T00:00:00.000Z'),
  ('levels.max_level', '100', '2026-12-18T00:00:00.000Z'),
  ('charge.exp_per_level', '500', '2026-12-18T00:00:00.000Z'),
  ('charge.curve_multiplier', '1.5', '2026-12-18T00:00:00.000Z'),
  ('charge.max_level', '100', '2026-12-18T00:00:00.000Z'),
  ('rewards.enabled', '1', '2026-12-18T00:00:00.000Z'),
  ('rewards.coins_per_level', '100', '2026-12-18T00:00:00.000Z');
