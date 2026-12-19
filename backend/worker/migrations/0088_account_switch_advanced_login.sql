-- Account Switch 1.1.20 + Advanced Login 1.1.19 (web track), after 0087.
-- user_accounts keeps the package columns (is_change was dropped by the
-- package itself in 1.1.20, so it is not created). Identity columns on
-- users keep the package names/constraints; google_id is backfilled
-- from the existing google auth_subject. register_account defaults to
-- 3 only when missing, exactly as the package seeds it.
INSERT OR IGNORE INTO platform_settings (setting_key, setting_value, updated_at) VALUES
  ('app_features.account_switch', 'true', strftime('%Y-%m-%dT%H:%M:%fZ', 'now')),
  ('app_features.advanced_login', 'true', strftime('%Y-%m-%dT%H:%M:%fZ', 'now')),
  ('register_account', '3', strftime('%Y-%m-%dT%H:%M:%fZ', 'now')),
  ('google_login_enabled', 'yes', strftime('%Y-%m-%dT%H:%M:%fZ', 'now')),
  ('google_client_id', '', strftime('%Y-%m-%dT%H:%M:%fZ', 'now'));

CREATE TABLE IF NOT EXISTS user_accounts (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  parent_user_id TEXT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
  child_user_id TEXT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
  device_token TEXT,
  "key" TEXT UNIQUE,
  expire TEXT,
  created_at TEXT NOT NULL DEFAULT (strftime('%Y-%m-%dT%H:%M:%fZ', 'now')),
  updated_at TEXT NOT NULL DEFAULT (strftime('%Y-%m-%dT%H:%M:%fZ', 'now')),
  CHECK (parent_user_id <> child_user_id)
);
CREATE INDEX IF NOT EXISTS idx_user_accounts_parent ON user_accounts(parent_user_id);
CREATE INDEX IF NOT EXISTS idx_user_accounts_child ON user_accounts(child_user_id);

ALTER TABLE users ADD COLUMN google_id TEXT;
ALTER TABLE users ADD COLUMN facebook_id TEXT;
ALTER TABLE users ADD COLUMN huawei_id TEXT;
ALTER TABLE users ADD COLUMN apple_id TEXT;
ALTER TABLE users ADD COLUMN phone TEXT;
ALTER TABLE users ADD COLUMN device_id TEXT;
CREATE UNIQUE INDEX IF NOT EXISTS idx_users_google_id ON users(google_id) WHERE google_id IS NOT NULL;
CREATE UNIQUE INDEX IF NOT EXISTS idx_users_facebook_id ON users(facebook_id) WHERE facebook_id IS NOT NULL;
CREATE INDEX IF NOT EXISTS idx_users_huawei_id ON users(huawei_id);
CREATE INDEX IF NOT EXISTS idx_users_apple_id ON users(apple_id);
CREATE INDEX IF NOT EXISTS idx_users_device_id ON users(device_id);
UPDATE users SET google_id = auth_subject
  WHERE auth_provider = 'google' AND auth_subject IS NOT NULL AND google_id IS NULL;
