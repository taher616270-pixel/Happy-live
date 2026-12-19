-- Profile 2.11.47 web completion (after 0084 banners_splash).
-- Red-dot seen stamps for the four social lists (followeds/followers/
-- friend/visitor): a list's dot moves only when the list is opened,
-- never on a background refresh, exactly as the package designs it.
-- Default-cover panel setting (profile/profile-settings) seeded empty =
-- the package's own profile_default_cover.jpg.
CREATE TABLE IF NOT EXISTS profile_list_seen (
  user_id TEXT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
  list TEXT NOT NULL CHECK (list IN ('following','followers','friends','visitors')),
  seen_at TEXT NOT NULL,
  PRIMARY KEY (user_id, list)
);
INSERT OR IGNORE INTO profile_settings (key, value, updated_at) VALUES
  ('profile.default_cover', '', '2026-12-19T00:00:00.000Z');
