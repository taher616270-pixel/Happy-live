-- TGParty Banners module: isolated splash/banner admin data.
-- This is additive and must be applied only to the dedicated TGParty D1.
CREATE TABLE IF NOT EXISTS tgparty_splash_banners (
  id TEXT PRIMARY KEY,
  image_url TEXT NOT NULL CHECK (length(image_url) BETWEEN 8 AND 2048 AND substr(image_url, 1, 8) = 'https://'),
  publish_at TEXT,
  expire_days INTEGER NOT NULL DEFAULT 0 CHECK (expire_days BETWEEN 0 AND 3650),
  is_active INTEGER NOT NULL DEFAULT 1 CHECK (is_active IN (0, 1)),
  is_event INTEGER NOT NULL DEFAULT 0 CHECK (is_event IN (0, 1)),
  event_type TEXT CHECK (event_type IS NULL OR length(event_type) <= 120),
  created_by_admin_id TEXT,
  updated_by_admin_id TEXT,
  created_at TEXT NOT NULL DEFAULT (strftime('%Y-%m-%dT%H:%M:%fZ', 'now')),
  updated_at TEXT NOT NULL DEFAULT (strftime('%Y-%m-%dT%H:%M:%fZ', 'now'))
);
CREATE INDEX IF NOT EXISTS idx_tgparty_splash_banners_active_publish
  ON tgparty_splash_banners(is_active, publish_at, created_at DESC);
