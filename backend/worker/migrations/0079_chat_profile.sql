-- Chat 1.21.52 + profile 2.11.47 reinstall (web frontend/Worker/admin).
-- Adds the profile tables the source feature owns (visitors, friend
-- requests, profile reports, panel settings) and the chat panel settings
-- from feature.json panel_settings. Existing tables keep their data:
-- follows stay in user_follows and blocks stay in user_hidden_users, the
-- same rows the chat already reads. Apply once before deploying the
-- Worker code that writes these tables; back up production D1 first.

CREATE TABLE IF NOT EXISTS profile_visitors (
  id TEXT PRIMARY KEY,
  profile_user_id TEXT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
  visitor_id TEXT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
  visited_at TEXT NOT NULL,
  UNIQUE (profile_user_id, visitor_id)
);
CREATE INDEX IF NOT EXISTS idx_profile_visitors_profile
  ON profile_visitors(profile_user_id, visited_at DESC);

CREATE TABLE IF NOT EXISTS profile_friend_requests (
  id TEXT PRIMARY KEY,
  sender_id TEXT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
  receiver_id TEXT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
  status TEXT NOT NULL DEFAULT 'pending'
    CHECK (status IN ('pending', 'accepted', 'declined')),
  created_at TEXT NOT NULL,
  updated_at TEXT NOT NULL,
  UNIQUE (sender_id, receiver_id)
);
CREATE INDEX IF NOT EXISTS idx_profile_friend_requests_receiver
  ON profile_friend_requests(receiver_id, status, created_at DESC);

CREATE TABLE IF NOT EXISTS profile_reports (
  id TEXT PRIMARY KEY,
  reporter_id TEXT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
  reported_user_id TEXT REFERENCES users(id) ON DELETE SET NULL,
  reason TEXT NOT NULL CHECK (length(reason) BETWEEN 1 AND 500),
  status TEXT NOT NULL DEFAULT 'open'
    CHECK (status IN ('open', 'reviewed', 'dismissed', 'actioned')),
  reviewed_by_admin_id TEXT REFERENCES admin_accounts(id) ON DELETE SET NULL,
  reviewed_at TEXT,
  created_at TEXT NOT NULL
);
CREATE INDEX IF NOT EXISTS idx_profile_reports_status
  ON profile_reports(status, created_at DESC);

CREATE TABLE IF NOT EXISTS profile_settings (
  key TEXT PRIMARY KEY,
  value TEXT NOT NULL,
  updated_at TEXT NOT NULL,
  updated_by_admin_id TEXT REFERENCES admin_accounts(id) ON DELETE SET NULL
);

INSERT OR IGNORE INTO profile_settings (key, value, updated_at) VALUES
  ('profile.enabled', '1', '2026-12-19T00:00:00.000Z'),
  ('profile.country_mode', 'user', '2026-12-19T00:00:00.000Z'),
  ('profile.country_optional', '0', '2026-12-19T00:00:00.000Z'),
  ('profile.visitors_enabled', '1', '2026-12-19T00:00:00.000Z'),
  ('profile.friend_requests_enabled', '1', '2026-12-19T00:00:00.000Z'),
  ('profile.max_gallery', '9', '2026-12-19T00:00:00.000Z');

-- Chat panel_settings (feature.json): media types, file/video caps,
-- forward rate, link preview and the edit window, panel-managed.
INSERT OR IGNORE INTO chat_settings (key, value, updated_at) VALUES
  ('media.types', 'image,gif,video,audio,pdf', '2026-12-19T00:00:00.000Z'),
  ('general.link_preview', '1', '2026-12-19T00:00:00.000Z');
