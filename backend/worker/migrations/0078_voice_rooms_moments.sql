-- Voice rooms 1.5.201 + Moments, reinstalled for the web track exactly as
-- the feature-voice-rooms package names them: room modes catalogue
-- (RoomModeService: 1 party/16, 2 seats12/12, 3 topCenter/9 default,
-- 5 cinema/9, 6 seats2/2, 7 seats22/22, 8 eight/8, 9 seats8/8,
-- 10 star20/20, 11 star30/30, 12 star40/40), categories, bans-rooms,
-- room-settings, room levels, reports, visitors, top users, private
-- messages and microphone state. The only renamed thing is the app name:
-- Happy Live. Deployment gate: apply once before Worker code reads these
-- tables; CREATE TABLE IF NOT EXISTS keeps the file safe to re-run.

ALTER TABLE rooms ADD COLUMN mode TEXT NOT NULL DEFAULT '3';
ALTER TABLE rooms ADD COLUMN category_id TEXT;
ALTER TABLE rooms ADD COLUMN lang TEXT NOT NULL DEFAULT 'ar';
ALTER TABLE rooms ADD COLUMN country TEXT NOT NULL DEFAULT '';
ALTER TABLE rooms ADD COLUMN background TEXT NOT NULL DEFAULT '';
ALTER TABLE rooms ADD COLUMN password TEXT NOT NULL DEFAULT '';
ALTER TABLE rooms ADD COLUMN is_hot INTEGER NOT NULL DEFAULT 0;
ALTER TABLE rooms ADD COLUMN is_popular INTEGER NOT NULL DEFAULT 0;
ALTER TABLE rooms ADD COLUMN is_recommended INTEGER NOT NULL DEFAULT 0;
ALTER TABLE rooms ADD COLUMN is_pinned INTEGER NOT NULL DEFAULT 0;
ALTER TABLE rooms ADD COLUMN comment_status INTEGER NOT NULL DEFAULT 1;
ALTER TABLE rooms ADD COLUMN chat_tabs_enabled INTEGER NOT NULL DEFAULT 0;
ALTER TABLE rooms ADD COLUMN mic_mode TEXT NOT NULL DEFAULT 'free';
ALTER TABLE rooms ADD COLUMN room_rule TEXT NOT NULL DEFAULT '';

CREATE TABLE IF NOT EXISTS voice_room_categories (
  id TEXT PRIMARY KEY,
  name TEXT NOT NULL,
  icon_url TEXT NOT NULL DEFAULT '',
  sort_order INTEGER NOT NULL DEFAULT 0,
  enabled INTEGER NOT NULL DEFAULT 1,
  created_at TEXT NOT NULL,
  updated_at TEXT NOT NULL
);
INSERT OR IGNORE INTO voice_room_categories (id, name, sort_order, created_at, updated_at) VALUES
  ('chat', 'دردشة', 1, '2026-12-19T00:00:00.000Z', '2026-12-19T00:00:00.000Z'),
  ('music', 'موسيقى', 2, '2026-12-19T00:00:00.000Z', '2026-12-19T00:00:00.000Z'),
  ('games', 'ألعاب', 3, '2026-12-19T00:00:00.000Z', '2026-12-19T00:00:00.000Z'),
  ('friends', 'أصدقاء', 4, '2026-12-19T00:00:00.000Z', '2026-12-19T00:00:00.000Z');

CREATE TABLE IF NOT EXISTS voice_room_settings (
  key TEXT PRIMARY KEY,
  value TEXT NOT NULL,
  updated_at TEXT NOT NULL,
  updated_by_admin_id TEXT REFERENCES admin_accounts(id) ON DELETE SET NULL
);
INSERT OR IGNORE INTO voice_room_settings (key, value, updated_at) VALUES
  ('voice_rooms.enabled', '1', '2026-12-19T00:00:00.000Z'),
  ('voice_rooms.default_mode', '3', '2026-12-19T00:00:00.000Z'),
  ('voice_rooms.modes', '[{"id":"1","name":"party","seats":16,"label":"16 Seats","enabled":1},{"id":"2","name":"seats12","seats":12,"label":"12 Seats","enabled":1},{"id":"3","name":"topCenter","seats":9,"label":"9 Seats","enabled":1},{"id":"5","name":"cinema","seats":9,"label":"Cinema","enabled":1},{"id":"6","name":"seats2","seats":2,"label":"Date - 2 seats","enabled":1},{"id":"7","name":"seats22","seats":22,"label":"22 Seats","enabled":1},{"id":"8","name":"eight","seats":8,"label":"Arab Majlis","enabled":1},{"id":"9","name":"seats8","seats":8,"label":"Couples (CP) - 8 seats","enabled":1},{"id":"10","name":"star20","seats":20,"label":"20 Seats","enabled":1},{"id":"11","name":"star30","seats":30,"label":"30 Seats","enabled":1},{"id":"12","name":"star40","seats":40,"label":"40 Seats","enabled":1}]', '2026-12-19T00:00:00.000Z'),
  ('voice_rooms.paid_room_fee', '0', '2026-12-19T00:00:00.000Z'),
  ('voice_rooms.max_admins', '10', '2026-12-19T00:00:00.000Z'),
  ('voice_rooms.looks', '{"home":"classic","card":"classic","header":"classic","controls":"classic","visitors":"classic","room_layout":"classic","top_bar":"classic","comments":"classic","bottom_bar":"classic","header_image":"classic"}', '2026-12-19T00:00:00.000Z'),
  ('moments.enabled', '1', '2026-12-19T00:00:00.000Z');

CREATE TABLE IF NOT EXISTS bans_rooms (
  id TEXT PRIMARY KEY,
  room_id TEXT NOT NULL REFERENCES rooms(id) ON DELETE CASCADE,
  reason TEXT NOT NULL DEFAULT '',
  banned_by_admin_id TEXT REFERENCES admin_accounts(id) ON DELETE SET NULL,
  created_at TEXT NOT NULL,
  UNIQUE (room_id)
);

CREATE TABLE IF NOT EXISTS voice_room_levels (
  id TEXT PRIMARY KEY,
  level INTEGER NOT NULL UNIQUE CHECK (level >= 1),
  name TEXT NOT NULL DEFAULT '',
  exp_required INTEGER NOT NULL DEFAULT 0 CHECK (exp_required >= 0),
  badge_url TEXT NOT NULL DEFAULT '',
  created_at TEXT NOT NULL,
  updated_at TEXT NOT NULL
);
INSERT OR IGNORE INTO voice_room_levels (id, level, name, exp_required, created_at, updated_at) VALUES
  ('vr-level-1', 1, 'مستوى 1', 0, '2026-12-19T00:00:00.000Z', '2026-12-19T00:00:00.000Z'),
  ('vr-level-5', 5, 'مستوى 5', 4000, '2026-12-19T00:00:00.000Z', '2026-12-19T00:00:00.000Z'),
  ('vr-level-10', 10, 'مستوى 10', 20000, '2026-12-19T00:00:00.000Z', '2026-12-19T00:00:00.000Z'),
  ('vr-level-20', 20, 'مستوى 20', 100000, '2026-12-19T00:00:00.000Z', '2026-12-19T00:00:00.000Z');

CREATE TABLE IF NOT EXISTS voice_room_reports (
  id TEXT PRIMARY KEY,
  room_id TEXT NOT NULL REFERENCES rooms(id) ON DELETE CASCADE,
  reporter_user_id TEXT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
  reported_user_id TEXT REFERENCES users(id) ON DELETE SET NULL,
  reason TEXT NOT NULL DEFAULT '',
  status TEXT NOT NULL DEFAULT 'pending' CHECK (status IN ('pending', 'reviewed', 'dismissed')),
  created_at TEXT NOT NULL,
  updated_at TEXT NOT NULL
);
CREATE INDEX IF NOT EXISTS idx_voice_room_reports_status ON voice_room_reports(status, created_at DESC);

CREATE TABLE IF NOT EXISTS voice_room_visitors (
  room_id TEXT NOT NULL REFERENCES rooms(id) ON DELETE CASCADE,
  user_id TEXT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
  entered_at TEXT NOT NULL,
  exited_at TEXT,
  PRIMARY KEY (room_id, user_id)
);

CREATE TABLE IF NOT EXISTS voice_room_top_users (
  room_id TEXT NOT NULL REFERENCES rooms(id) ON DELETE CASCADE,
  user_id TEXT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
  score INTEGER NOT NULL DEFAULT 0,
  updated_at TEXT NOT NULL,
  PRIMARY KEY (room_id, user_id)
);

CREATE TABLE IF NOT EXISTS voice_room_private_messages (
  id TEXT PRIMARY KEY,
  room_id TEXT NOT NULL REFERENCES rooms(id) ON DELETE CASCADE,
  sender_user_id TEXT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
  receiver_user_id TEXT REFERENCES users(id) ON DELETE SET NULL,
  content TEXT NOT NULL CHECK (length(content) BETWEEN 1 AND 1000),
  created_at TEXT NOT NULL
);

CREATE TABLE IF NOT EXISTS voice_room_microphones (
  room_id TEXT NOT NULL REFERENCES rooms(id) ON DELETE CASCADE,
  seat_number INTEGER NOT NULL CHECK (seat_number >= 1),
  user_id TEXT REFERENCES users(id) ON DELETE SET NULL,
  is_locked INTEGER NOT NULL DEFAULT 0,
  is_muted INTEGER NOT NULL DEFAULT 0,
  updated_at TEXT NOT NULL,
  PRIMARY KEY (room_id, seat_number)
);

CREATE TABLE IF NOT EXISTS voice_room_effects (
  user_id TEXT PRIMARY KEY REFERENCES users(id) ON DELETE CASCADE,
  gift_animation INTEGER NOT NULL DEFAULT 1,
  entrance_effect INTEGER NOT NULL DEFAULT 1,
  announcement_banner INTEGER NOT NULL DEFAULT 1,
  updated_at TEXT NOT NULL
);

CREATE TABLE IF NOT EXISTS voice_room_admin_permissions (
  room_id TEXT NOT NULL REFERENCES rooms(id) ON DELETE CASCADE,
  user_id TEXT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
  permissions_json TEXT NOT NULL DEFAULT '{}',
  updated_at TEXT NOT NULL,
  PRIMARY KEY (room_id, user_id)
);
