-- Mall foundation for the web track, rebuilt from the mall 2.1.136 feature
-- semantics: wares by type, packs (bag), wear state, orders, store types.
-- Deployment gate: apply once before Worker code reads these tables.

CREATE TABLE IF NOT EXISTS mall_wares (
  id TEXT PRIMARY KEY,
  ware_type INTEGER NOT NULL,
  name TEXT NOT NULL,
  title TEXT NOT NULL DEFAULT '',
  price INTEGER NOT NULL DEFAULT 0 CHECK (price >= 0),
  expire_days INTEGER NOT NULL DEFAULT 30 CHECK (expire_days >= 0),
  image_url TEXT NOT NULL DEFAULT '',
  svg_url TEXT NOT NULL DEFAULT '',
  image_type TEXT NOT NULL DEFAULT '',
  vip_level INTEGER NOT NULL DEFAULT 0 CHECK (vip_level >= 0),
  enabled INTEGER NOT NULL DEFAULT 1,
  sort_order INTEGER NOT NULL DEFAULT 0,
  created_at TEXT NOT NULL,
  updated_at TEXT NOT NULL
);
CREATE INDEX IF NOT EXISTS mall_wares_type_idx ON mall_wares (ware_type, enabled, sort_order);

CREATE TABLE IF NOT EXISTS mall_packs (
  id TEXT PRIMARY KEY,
  user_id TEXT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
  ware_id TEXT NOT NULL,
  ware_type INTEGER NOT NULL,
  name TEXT NOT NULL DEFAULT '',
  image_url TEXT NOT NULL DEFAULT '',
  svg_url TEXT NOT NULL DEFAULT '',
  image_type TEXT NOT NULL DEFAULT '',
  days INTEGER NOT NULL DEFAULT 30,
  expires_at TEXT,
  worn_at TEXT,
  is_used INTEGER NOT NULL DEFAULT 0,
  sender_user_id TEXT,
  source TEXT NOT NULL DEFAULT 'buy',
  created_at TEXT NOT NULL
);
CREATE INDEX IF NOT EXISTS mall_packs_user_idx ON mall_packs (user_id, ware_type, is_used);

CREATE TABLE IF NOT EXISTS mall_orders (
  id TEXT PRIMARY KEY,
  user_id TEXT NOT NULL,
  recipient_user_id TEXT NOT NULL,
  ware_id TEXT NOT NULL,
  price INTEGER NOT NULL DEFAULT 0,
  kind TEXT NOT NULL,
  created_at TEXT NOT NULL
);

CREATE TABLE IF NOT EXISTS mall_settings (
  key TEXT PRIMARY KEY,
  value TEXT NOT NULL,
  updated_at TEXT NOT NULL,
  updated_by_admin_id TEXT REFERENCES admin_accounts(id) ON DELETE SET NULL
);

INSERT OR IGNORE INTO mall_settings (key, value, updated_at) VALUES
  ('mall.enabled', '1', '2026-12-18T00:00:00.000Z'),
  ('mall.send_enabled', '1', '2026-12-18T00:00:00.000Z'),
  ('mall.types', '[{"type":5,"enabled":1},{"type":4,"enabled":1},{"type":6,"enabled":1},{"type":28,"enabled":1},{"type":12,"enabled":1}]', '2026-12-18T00:00:00.000Z');

INSERT OR IGNORE INTO mall_wares (id, ware_type, name, title, price, expire_days, vip_level, sort_order, created_at, updated_at) VALUES
  ('seed-bubble-1', 5, 'فقاعة ذهبية', '', 500, 30, 0, 1, '2026-12-18T00:00:00.000Z', '2026-12-18T00:00:00.000Z'),
  ('seed-bubble-2', 5, 'فقاعة وردية', '', 800, 30, 0, 2, '2026-12-18T00:00:00.000Z', '2026-12-18T00:00:00.000Z'),
  ('seed-frame-1', 4, 'إطار ناري', '', 1000, 30, 0, 1, '2026-12-18T00:00:00.000Z', '2026-12-18T00:00:00.000Z'),
  ('seed-frame-2', 4, 'إطار ملكي', '', 2500, 90, 1, 2, '2026-12-18T00:00:00.000Z', '2026-12-18T00:00:00.000Z'),
  ('seed-entry-1', 6, 'دخولية سيارة رياضية', '', 3000, 30, 0, 1, '2026-12-18T00:00:00.000Z', '2026-12-18T00:00:00.000Z'),
  ('seed-entry-2', 6, 'دخولية تنين', '', 5000, 30, 2, 2, '2026-12-18T00:00:00.000Z', '2026-12-18T00:00:00.000Z'),
  ('seed-profile-1', 28, 'بطاقة ملف بنفسجية', '', 1500, 30, 0, 1, '2026-12-18T00:00:00.000Z', '2026-12-18T00:00:00.000Z'),
  ('seed-wabble-1', 12, 'بانر دخول ذهبي', '', 2000, 30, 0, 1, '2026-12-18T00:00:00.000Z', '2026-12-18T00:00:00.000Z');
