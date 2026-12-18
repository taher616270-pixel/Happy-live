-- Themes 1.18.5 for the web track: a theme is a name plus a look per page.
-- Tables mirror the feature (f_themes__themes / f_themes__theme_looks /
-- f_themes__theme_images) under the Worker naming. The seven ready-made
-- templates are seeded as themes with their exact looks; the active theme
-- starts unset so the legacy app_theme setting keeps deciding until the
-- admin activates one from the panel. Old theme packages and old theme
-- ids (happy_live / appgo_light / appgo_dark) are removed.

CREATE TABLE IF NOT EXISTS app_themes (
  id TEXT PRIMARY KEY,
  name TEXT NOT NULL,
  template_key TEXT,
  version INTEGER NOT NULL DEFAULT 1,
  created_by_admin_id TEXT REFERENCES admin_accounts(id) ON DELETE SET NULL,
  created_at TEXT NOT NULL,
  updated_at TEXT NOT NULL
);

CREATE TABLE IF NOT EXISTS app_theme_looks (
  theme_id TEXT NOT NULL REFERENCES app_themes(id) ON DELETE CASCADE,
  point TEXT NOT NULL,
  look_id TEXT NOT NULL,
  PRIMARY KEY (theme_id, point)
);

CREATE TABLE IF NOT EXISTS app_theme_images (
  theme_id TEXT NOT NULL REFERENCES app_themes(id) ON DELETE CASCADE,
  slot TEXT NOT NULL CHECK (slot IN ('header_image','navbar_image')),
  url TEXT NOT NULL,
  updated_at TEXT NOT NULL,
  PRIMARY KEY (theme_id, slot)
);

CREATE TABLE IF NOT EXISTS app_theme_state (
  id INTEGER PRIMARY KEY CHECK (id = 1),
  active_theme_id TEXT REFERENCES app_themes(id) ON DELETE SET NULL,
  version INTEGER NOT NULL DEFAULT 0,
  updated_at TEXT,
  updated_by_admin_id TEXT REFERENCES admin_accounts(id) ON DELETE SET NULL
);

INSERT OR IGNORE INTO app_theme_state (id, active_theme_id, version, updated_at) VALUES (1, NULL, 0, '2026-12-19T00:00:00.000Z');

INSERT OR IGNORE INTO app_themes (id, name, template_key, version, created_at, updated_at) VALUES ('theme-asri', 'عصري', 'asri', 1, '2026-12-19T00:00:00.000Z', '2026-12-19T00:00:00.000Z');
INSERT OR IGNORE INTO app_theme_looks (theme_id, point, look_id) VALUES ('theme-asri', 'profile.me', 'grid');
INSERT OR IGNORE INTO app_theme_looks (theme_id, point, look_id) VALUES ('theme-asri', 'voice_rooms.home', 'header_tabs');
INSERT OR IGNORE INTO app_theme_looks (theme_id, point, look_id) VALUES ('theme-asri', 'ranking.board', 'unified');
INSERT OR IGNORE INTO app_theme_looks (theme_id, point, look_id) VALUES ('theme-asri', 'voice_rooms.card', 'flat');
INSERT OR IGNORE INTO app_theme_looks (theme_id, point, look_id) VALUES ('theme-asri', 'voice_rooms.header', 'bar_games');
INSERT OR IGNORE INTO app_theme_looks (theme_id, point, look_id) VALUES ('theme-asri', 'layout.bottom_bar', 'compact');
INSERT OR IGNORE INTO app_theme_looks (theme_id, point, look_id) VALUES ('theme-asri', 'auth.welcome', 'gradient');
INSERT OR IGNORE INTO app_theme_looks (theme_id, point, look_id) VALUES ('theme-asri', 'auth.login', 'gradient');
INSERT OR IGNORE INTO app_theme_looks (theme_id, point, look_id) VALUES ('theme-asri', 'gifts.sheet', 'modern');
INSERT OR IGNORE INTO app_theme_looks (theme_id, point, look_id) VALUES ('theme-asri', 'live.controls', 'side_tools');
INSERT OR IGNORE INTO app_theme_looks (theme_id, point, look_id) VALUES ('theme-asri', 'layout.shell', 'party');
INSERT OR IGNORE INTO app_theme_looks (theme_id, point, look_id) VALUES ('theme-asri', 'live.list', 'list');
INSERT OR IGNORE INTO app_theme_looks (theme_id, point, look_id) VALUES ('theme-asri', 'sheet.scene', 'asri');
INSERT OR IGNORE INTO app_theme_looks (theme_id, point, look_id) VALUES ('theme-asri', 'voice_rooms.top_bar', 'asri');
INSERT OR IGNORE INTO app_theme_looks (theme_id, point, look_id) VALUES ('theme-asri', 'voice_rooms.comments', 'asri');
INSERT OR IGNORE INTO app_theme_looks (theme_id, point, look_id) VALUES ('theme-asri', 'voice_rooms.bottom_bar', 'asri');
INSERT OR IGNORE INTO app_theme_looks (theme_id, point, look_id) VALUES ('theme-asri', 'themes.palette', 'asri');
INSERT OR IGNORE INTO app_themes (id, name, template_key, version, created_at, updated_at) VALUES ('theme-classic', 'كلاسيك', 'classic', 1, '2026-12-19T00:00:00.000Z', '2026-12-19T00:00:00.000Z');
INSERT OR IGNORE INTO app_themes (id, name, template_key, version, created_at, updated_at) VALUES ('theme-mico', 'ميكو', 'mico', 1, '2026-12-19T00:00:00.000Z', '2026-12-19T00:00:00.000Z');
INSERT OR IGNORE INTO app_theme_looks (theme_id, point, look_id) VALUES ('theme-mico', 'profile.me', 'mico');
INSERT OR IGNORE INTO app_theme_looks (theme_id, point, look_id) VALUES ('theme-mico', 'voice_rooms.home', 'mico');
INSERT OR IGNORE INTO app_theme_looks (theme_id, point, look_id) VALUES ('theme-mico', 'ranking.board', 'unified');
INSERT OR IGNORE INTO app_theme_looks (theme_id, point, look_id) VALUES ('theme-mico', 'voice_rooms.card', 'mico');
INSERT OR IGNORE INTO app_theme_looks (theme_id, point, look_id) VALUES ('theme-mico', 'voice_rooms.header', 'mico');
INSERT OR IGNORE INTO app_theme_looks (theme_id, point, look_id) VALUES ('theme-mico', 'layout.bottom_bar', 'mico');
INSERT OR IGNORE INTO app_theme_looks (theme_id, point, look_id) VALUES ('theme-mico', 'layout.shell', 'audio_social');
INSERT OR IGNORE INTO app_theme_looks (theme_id, point, look_id) VALUES ('theme-mico', 'voice_rooms.room_layout', 'mico');
INSERT OR IGNORE INTO app_theme_looks (theme_id, point, look_id) VALUES ('theme-mico', 'sheet.scene', 'mico');
INSERT OR IGNORE INTO app_theme_looks (theme_id, point, look_id) VALUES ('theme-mico', 'voice_rooms.top_bar', 'mico');
INSERT OR IGNORE INTO app_theme_looks (theme_id, point, look_id) VALUES ('theme-mico', 'voice_rooms.comments', 'mico');
INSERT OR IGNORE INTO app_theme_looks (theme_id, point, look_id) VALUES ('theme-mico', 'voice_rooms.bottom_bar', 'mico');
INSERT OR IGNORE INTO app_theme_looks (theme_id, point, look_id) VALUES ('theme-mico', 'themes.palette', 'mico');
INSERT OR IGNORE INTO app_themes (id, name, template_key, version, created_at, updated_at) VALUES ('theme-naqi', 'نقي', 'naqi', 1, '2026-12-19T00:00:00.000Z', '2026-12-19T00:00:00.000Z');
INSERT OR IGNORE INTO app_theme_looks (theme_id, point, look_id) VALUES ('theme-naqi', 'profile.me', 'header_art');
INSERT OR IGNORE INTO app_theme_looks (theme_id, point, look_id) VALUES ('theme-naqi', 'voice_rooms.home', 'sticky_tabs');
INSERT OR IGNORE INTO app_theme_looks (theme_id, point, look_id) VALUES ('theme-naqi', 'voice_rooms.controls', 'picture_icons');
INSERT OR IGNORE INTO app_theme_looks (theme_id, point, look_id) VALUES ('theme-naqi', 'voice_rooms.visitors', 'pill');
INSERT OR IGNORE INTO app_theme_looks (theme_id, point, look_id) VALUES ('theme-naqi', 'banners_splash.carousel', 'compact');
INSERT OR IGNORE INTO app_theme_looks (theme_id, point, look_id) VALUES ('theme-naqi', 'layout.bottom_bar', 'icons_only');
INSERT OR IGNORE INTO app_theme_looks (theme_id, point, look_id) VALUES ('theme-naqi', 'layout.shell', 'party');
INSERT OR IGNORE INTO app_theme_looks (theme_id, point, look_id) VALUES ('theme-naqi', 'gifts.sheet', 'modern');
INSERT OR IGNORE INTO app_theme_looks (theme_id, point, look_id) VALUES ('theme-naqi', 'gifts.button', 'picture_icons');
INSERT OR IGNORE INTO app_theme_looks (theme_id, point, look_id) VALUES ('theme-naqi', 'live.controls', 'picture_icons');
INSERT OR IGNORE INTO app_theme_looks (theme_id, point, look_id) VALUES ('theme-naqi', 'live.profile_card', 'picture_icons');
INSERT OR IGNORE INTO app_theme_looks (theme_id, point, look_id) VALUES ('theme-naqi', 'voice_rooms.top_bar', 'naqi');
INSERT OR IGNORE INTO app_theme_looks (theme_id, point, look_id) VALUES ('theme-naqi', 'voice_rooms.comments', 'naqi');
INSERT OR IGNORE INTO app_theme_looks (theme_id, point, look_id) VALUES ('theme-naqi', 'voice_rooms.bottom_bar', 'naqi');
INSERT OR IGNORE INTO app_theme_looks (theme_id, point, look_id) VALUES ('theme-naqi', 'themes.palette', 'naqi');
INSERT OR IGNORE INTO app_themes (id, name, template_key, version, created_at, updated_at) VALUES ('theme-nuo', 'Naddy Star', 'nuo', 1, '2026-12-19T00:00:00.000Z', '2026-12-19T00:00:00.000Z');
INSERT OR IGNORE INTO app_theme_looks (theme_id, point, look_id) VALUES ('theme-nuo', 'profile.me', 'nuo');
INSERT OR IGNORE INTO app_theme_looks (theme_id, point, look_id) VALUES ('theme-nuo', 'layout.bottom_bar', 'nuo');
INSERT OR IGNORE INTO app_theme_looks (theme_id, point, look_id) VALUES ('theme-nuo', 'layout.shell', 'party');
INSERT OR IGNORE INTO app_theme_looks (theme_id, point, look_id) VALUES ('theme-nuo', 'ranking.board', 'naddy');
INSERT OR IGNORE INTO app_theme_looks (theme_id, point, look_id) VALUES ('theme-nuo', 'themes.palette', 'nuo');
INSERT OR IGNORE INTO app_theme_looks (theme_id, point, look_id) VALUES ('theme-nuo', 'themes.mode', 'light');
INSERT OR IGNORE INTO app_theme_looks (theme_id, point, look_id) VALUES ('theme-nuo', 'voice_rooms.header_image', 'header');
INSERT OR IGNORE INTO app_theme_looks (theme_id, point, look_id) VALUES ('theme-nuo', 'voice_rooms.home', 'nuo');
INSERT OR IGNORE INTO app_theme_looks (theme_id, point, look_id) VALUES ('theme-nuo', 'voice_rooms.header', 'nuo');
INSERT OR IGNORE INTO app_theme_looks (theme_id, point, look_id) VALUES ('theme-nuo', 'voice_rooms.top_bar', 'nuo');
INSERT OR IGNORE INTO app_theme_looks (theme_id, point, look_id) VALUES ('theme-nuo', 'voice_rooms.comments', 'nuo');
INSERT OR IGNORE INTO app_theme_looks (theme_id, point, look_id) VALUES ('theme-nuo', 'gifts.sheet', 'nuo');
INSERT OR IGNORE INTO app_themes (id, name, template_key, version, created_at, updated_at) VALUES ('theme-snapy', 'V-One', 'snapy', 1, '2026-12-19T00:00:00.000Z', '2026-12-19T00:00:00.000Z');
INSERT OR IGNORE INTO app_theme_looks (theme_id, point, look_id) VALUES ('theme-snapy', 'profile.me', 'snapy');
INSERT OR IGNORE INTO app_theme_looks (theme_id, point, look_id) VALUES ('theme-snapy', 'layout.bottom_bar', 'snapy');
INSERT OR IGNORE INTO app_theme_looks (theme_id, point, look_id) VALUES ('theme-snapy', 'layout.shell', 'party');
INSERT OR IGNORE INTO app_theme_looks (theme_id, point, look_id) VALUES ('theme-snapy', 'themes.palette', 'snapy');
INSERT OR IGNORE INTO app_theme_looks (theme_id, point, look_id) VALUES ('theme-snapy', 'themes.mode', 'light');
INSERT OR IGNORE INTO app_theme_looks (theme_id, point, look_id) VALUES ('theme-snapy', 'voice_rooms.home', 'snapy');
INSERT OR IGNORE INTO app_theme_looks (theme_id, point, look_id) VALUES ('theme-snapy', 'voice_rooms.card', 'snapy');
INSERT OR IGNORE INTO app_theme_looks (theme_id, point, look_id) VALUES ('theme-snapy', 'voice_rooms.header', 'snapy');
INSERT OR IGNORE INTO app_theme_looks (theme_id, point, look_id) VALUES ('theme-snapy', 'voice_rooms.top_bar', 'snapy');
INSERT OR IGNORE INTO app_theme_looks (theme_id, point, look_id) VALUES ('theme-snapy', 'voice_rooms.comments', 'snapy');
INSERT OR IGNORE INTO app_theme_looks (theme_id, point, look_id) VALUES ('theme-snapy', 'voice_rooms.bottom_bar', 'snapy');
INSERT OR IGNORE INTO app_theme_looks (theme_id, point, look_id) VALUES ('theme-snapy', 'gifts.sheet', 'snapy');
INSERT OR IGNORE INTO app_theme_looks (theme_id, point, look_id) VALUES ('theme-snapy', 'ranking.board', 'classic');
INSERT OR IGNORE INTO app_themes (id, name, template_key, version, created_at, updated_at) VALUES ('theme-zujaji', 'زجاجي', 'zujaji', 1, '2026-12-19T00:00:00.000Z', '2026-12-19T00:00:00.000Z');
INSERT OR IGNORE INTO app_theme_looks (theme_id, point, look_id) VALUES ('theme-zujaji', 'profile.me', 'chips');
INSERT OR IGNORE INTO app_theme_looks (theme_id, point, look_id) VALUES ('theme-zujaji', 'voice_rooms.home', 'chip_filters');
INSERT OR IGNORE INTO app_theme_looks (theme_id, point, look_id) VALUES ('theme-zujaji', 'ranking.board', 'unified');
INSERT OR IGNORE INTO app_theme_looks (theme_id, point, look_id) VALUES ('theme-zujaji', 'voice_rooms.card', 'glass');
INSERT OR IGNORE INTO app_theme_looks (theme_id, point, look_id) VALUES ('theme-zujaji', 'voice_rooms.header', 'slim');
INSERT OR IGNORE INTO app_theme_looks (theme_id, point, look_id) VALUES ('theme-zujaji', 'layout.bottom_bar', 'floating');
INSERT OR IGNORE INTO app_theme_looks (theme_id, point, look_id) VALUES ('theme-zujaji', 'auth.welcome', 'gradient');
INSERT OR IGNORE INTO app_theme_looks (theme_id, point, look_id) VALUES ('theme-zujaji', 'auth.login', 'gradient');
INSERT OR IGNORE INTO app_theme_looks (theme_id, point, look_id) VALUES ('theme-zujaji', 'gifts.sheet', 'zujaji');
INSERT OR IGNORE INTO app_theme_looks (theme_id, point, look_id) VALUES ('theme-zujaji', 'layout.shell', 'party');
INSERT OR IGNORE INTO app_theme_looks (theme_id, point, look_id) VALUES ('theme-zujaji', 'live.list', 'grid');
INSERT OR IGNORE INTO app_theme_looks (theme_id, point, look_id) VALUES ('theme-zujaji', 'voice_rooms.top_bar', 'zujaji');
INSERT OR IGNORE INTO app_theme_looks (theme_id, point, look_id) VALUES ('theme-zujaji', 'voice_rooms.comments', 'zujaji');
INSERT OR IGNORE INTO app_theme_looks (theme_id, point, look_id) VALUES ('theme-zujaji', 'voice_rooms.bottom_bar', 'zujaji');
INSERT OR IGNORE INTO app_theme_looks (theme_id, point, look_id) VALUES ('theme-zujaji', 'themes.palette', 'zujaji');

-- Remove the old theme packages collection and old theme ids.
DELETE FROM panel_records WHERE collection = 'theme_packages';
DELETE FROM panel_collections WHERE name = 'theme_packages';
UPDATE platform_settings SET setting_value = REPLACE(REPLACE(REPLACE(setting_value, 'happy_live', 'classic'), 'appgo_light', 'classic'), 'appgo_dark', 'classic') WHERE setting_key = 'app_theme';
