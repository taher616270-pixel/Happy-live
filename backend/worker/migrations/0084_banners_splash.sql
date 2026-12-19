-- Banners & Splash 2.2.13 exactly as its file: two separate concepts.
-- banners = the opening splash (full screen after sign-in, shown once
-- per user until all are seen; user_banner_shows remembers who saw
-- what). home_carousels = a banner in a place a list page announces
-- (rooms_list / live_list), with home_carousel_displays booking the
-- place and duration, banner_country the countries it shows in, and
-- superadmin_banner_requests the country-manager request trail
-- (free now; old paid rows keep their coins, a rejection refunds
-- nothing). Column names are the package's; ids are integers as in
-- the package, user/admin references are the web track's text ids.
-- The old splash_banners panel collection is replaced by banners.

CREATE TABLE IF NOT EXISTS banners (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  title TEXT,
  button_text TEXT,
  image_url TEXT NOT NULL DEFAULT '',
  redirect_url TEXT,
  publish_at TEXT,
  expire INTEGER DEFAULT 0,
  is_active INTEGER NOT NULL DEFAULT 0,
  is_event INTEGER NOT NULL DEFAULT 0,
  event_type TEXT,
  created_at TEXT NOT NULL,
  updated_at TEXT NOT NULL
);
CREATE INDEX IF NOT EXISTS idx_banners_active_publish ON banners (is_active, publish_at);

CREATE TABLE IF NOT EXISTS user_banner_shows (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  user_id TEXT,
  banner_id INTEGER,
  created_at TEXT NOT NULL,
  updated_at TEXT NOT NULL
);
CREATE INDEX IF NOT EXISTS idx_user_banner_shows_user ON user_banner_shows (user_id);
CREATE INDEX IF NOT EXISTS idx_user_banner_shows_banner ON user_banner_shows (banner_id);

CREATE TABLE IF NOT EXISTS home_carousels (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  img TEXT NOT NULL DEFAULT '',
  url TEXT,
  enable INTEGER DEFAULT 1,
  sort INTEGER DEFAULT 1,
  type TEXT DEFAULT 'normal',
  event_type TEXT,
  form INTEGER,
  input INTEGER DEFAULT 0,
  created_at TEXT NOT NULL,
  updated_at TEXT NOT NULL
);
CREATE INDEX IF NOT EXISTS idx_home_carousels_enable_sort ON home_carousels (enable, sort);

CREATE TABLE IF NOT EXISTS home_carousel_displays (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  home_carousel_id INTEGER NOT NULL REFERENCES home_carousels(id) ON DELETE CASCADE,
  display_type TEXT NOT NULL,
  end_at TEXT,
  duration INTEGER NOT NULL DEFAULT 0,
  duration_unit TEXT NOT NULL DEFAULT 'hours',
  status INTEGER,
  booked_country_id TEXT,
  created_at TEXT NOT NULL,
  updated_at TEXT NOT NULL
);
CREATE INDEX IF NOT EXISTS idx_home_carousel_displays_carousel ON home_carousel_displays (home_carousel_id);
CREATE INDEX IF NOT EXISTS idx_home_carousel_displays_place ON home_carousel_displays (display_type, status);

CREATE TABLE IF NOT EXISTS banner_country (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  home_carousel_id INTEGER NOT NULL,
  country_id TEXT NOT NULL,
  created_at TEXT NOT NULL,
  updated_at TEXT NOT NULL
);
CREATE INDEX IF NOT EXISTS idx_banner_country_carousel ON banner_country (home_carousel_id);
CREATE INDEX IF NOT EXISTS idx_banner_country_country ON banner_country (country_id);

CREATE TABLE IF NOT EXISTS superadmin_banner_requests (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  user_id TEXT NOT NULL,
  home_carousel_id INTEGER NOT NULL REFERENCES home_carousels(id) ON DELETE CASCADE,
  coins_deducted INTEGER NOT NULL DEFAULT 10,
  status TEXT NOT NULL DEFAULT 'pending' CHECK (status IN ('pending', 'approved', 'rejected')),
  notes TEXT,
  hours INTEGER NOT NULL DEFAULT 1,
  paid_round INTEGER NOT NULL DEFAULT 1,
  payer_type TEXT,
  payer_id TEXT,
  decided_at TEXT,
  decided_by_id TEXT,
  paid_until TEXT,
  created_at TEXT NOT NULL,
  updated_at TEXT NOT NULL
);
CREATE INDEX IF NOT EXISTS idx_banner_requests_user ON superadmin_banner_requests (user_id);
CREATE INDEX IF NOT EXISTS idx_banner_requests_carousel ON superadmin_banner_requests (home_carousel_id);
CREATE INDEX IF NOT EXISTS idx_banner_requests_status ON superadmin_banner_requests (status);
CREATE INDEX IF NOT EXISTS idx_banner_requests_user_status ON superadmin_banner_requests (user_id, status);

-- The feature switch starts open, as the package's switch-row
-- migration opens it; banner_country_approval defaults to auto.
INSERT INTO platform_settings (setting_key, setting_value, updated_at)
VALUES ('app_features.banners_splash', 'true', strftime('%Y-%m-%dT%H:%M:%fZ', 'now'))
ON CONFLICT(setting_key) DO NOTHING;
INSERT INTO platform_settings (setting_key, setting_value, updated_at)
VALUES ('banner_country_approval', 'auto', strftime('%Y-%m-%dT%H:%M:%fZ', 'now'))
ON CONFLICT(setting_key) DO NOTHING;

-- The old generic splash collection is replaced by the banners table.
DELETE FROM panel_records WHERE collection = 'splash_banners';
