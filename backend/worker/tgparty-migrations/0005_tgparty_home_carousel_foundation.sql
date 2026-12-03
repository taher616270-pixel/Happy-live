-- TGParty home-carousel foundation. This is isolated from Happy Live's existing D1 schema.
-- No legacy banner rows, country IDs, paid requests, or user identifiers are imported here.
CREATE TABLE IF NOT EXISTS tgparty_home_carousels (
  id TEXT PRIMARY KEY,
  image_url TEXT NOT NULL CHECK (length(image_url) BETWEEN 8 AND 2048 AND substr(image_url, 1, 8) = 'https://'),
  url TEXT,
  is_enabled INTEGER NOT NULL DEFAULT 1 CHECK (is_enabled IN (0, 1)),
  sort_order INTEGER NOT NULL DEFAULT 1 CHECK (sort_order BETWEEN 0 AND 255),
  content_type TEXT NOT NULL DEFAULT 'normal' CHECK (content_type IN ('normal', 'event', 'link')),
  input_value INTEGER NOT NULL DEFAULT 0 CHECK (input_value BETWEEN 0 AND 105192),
  duration_unit TEXT NOT NULL DEFAULT 'hours' CHECK (duration_unit IN ('hours', 'days', 'months', 'lifetime')),
  event_type TEXT,
  is_event INTEGER NOT NULL DEFAULT 0 CHECK (is_event IN (0, 1)),
  created_at TEXT NOT NULL DEFAULT (strftime('%Y-%m-%dT%H:%M:%fZ', 'now')),
  updated_at TEXT NOT NULL DEFAULT (strftime('%Y-%m-%dT%H:%M:%fZ', 'now'))
);

CREATE INDEX IF NOT EXISTS idx_tgparty_home_carousels_enabled_sort
  ON tgparty_home_carousels(is_enabled, sort_order, created_at);

CREATE TABLE IF NOT EXISTS tgparty_home_carousel_displays (
  id TEXT PRIMARY KEY,
  home_carousel_id TEXT NOT NULL REFERENCES tgparty_home_carousels(id) ON DELETE CASCADE,
  display_type TEXT NOT NULL CHECK (display_type IN ('discover', 'home_top', 'home_middle', 'live', 'country', 'in_room')),
  end_at TEXT,
  duration INTEGER NOT NULL DEFAULT 0 CHECK (duration BETWEEN 0 AND 105192),
  duration_unit TEXT NOT NULL DEFAULT 'hours' CHECK (duration_unit IN ('hours', 'days', 'months', 'lifetime')),
  status INTEGER NOT NULL DEFAULT 1 CHECK (status IN (0, 1)),
  booked_country_id TEXT,
  created_at TEXT NOT NULL DEFAULT (strftime('%Y-%m-%dT%H:%M:%fZ', 'now')),
  updated_at TEXT NOT NULL DEFAULT (strftime('%Y-%m-%dT%H:%M:%fZ', 'now'))
);

CREATE INDEX IF NOT EXISTS idx_tgparty_home_carousel_displays_placement
  ON tgparty_home_carousel_displays(display_type, status, end_at);

CREATE INDEX IF NOT EXISTS idx_tgparty_home_carousel_displays_carousel
  ON tgparty_home_carousel_displays(home_carousel_id);

CREATE TABLE IF NOT EXISTS tgparty_banner_countries (
  id TEXT PRIMARY KEY,
  home_carousel_id TEXT NOT NULL REFERENCES tgparty_home_carousels(id) ON DELETE CASCADE,
  country_id TEXT NOT NULL,
  created_at TEXT NOT NULL DEFAULT (strftime('%Y-%m-%dT%H:%M:%fZ', 'now')),
  UNIQUE(home_carousel_id, country_id)
);

CREATE INDEX IF NOT EXISTS idx_tgparty_banner_countries_country
  ON tgparty_banner_countries(country_id, home_carousel_id);
