-- Live 1.0.112 + Gifts 1.3.11 completion (web track), after 0089.
-- Live keeps the package tables (f_live__streams and friends); the video
-- engine on the web track is the project's existing Agora (the package's
-- UTD Stream has no web keys here), so is_broadcasting is set by the
-- host's publish heartbeat instead of the UTD webhook, and the engine
-- settings screen stores the package keys for the owner's decision.
-- Gifts: the catalogue already lives in gift_catalog (0027/0028); this
-- adds the package tables the web track lacked (gift_categories,
-- user_gifts bag, f_gifts__banner_ranges, gift_logs) and the catalogue
-- columns vip_level/hot/gift_category_id/music_gift. Existing category
-- values become gift_categories rows so nothing already shown is lost.
-- gift_logs is backfilled from gift_transactions; room sends keep
-- writing gift_transactions and now also log here, place sends (live)
-- log here directly. Diamonds/agencies are not on the web track: the
-- recipient share stays coins exactly as the existing room economy.

INSERT OR IGNORE INTO platform_settings (setting_key, setting_value, updated_at) VALUES
  ('app_features.live', 'true', strftime('%Y-%m-%dT%H:%M:%fZ', 'now')),
  ('app_features.gifts', 'true', strftime('%Y-%m-%dT%H:%M:%fZ', 'now')),
  ('live.show_voice_rooms', 'false', strftime('%Y-%m-%dT%H:%M:%fZ', 'now')),
  ('close_open_gifts', '1', strftime('%Y-%m-%dT%H:%M:%fZ', 'now')),
  ('total_gift_price', '2000', strftime('%Y-%m-%dT%H:%M:%fZ', 'now'));

CREATE TABLE IF NOT EXISTS f_live__streams (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  owner_id TEXT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
  numid TEXT,
  title TEXT NOT NULL DEFAULT '',
  cover TEXT,
  intro TEXT NOT NULL DEFAULT '',
  status INTEGER NOT NULL DEFAULT 1,
  is_live INTEGER NOT NULL DEFAULT 0 CHECK (is_live IN (0,1)),
  is_broadcasting INTEGER NOT NULL DEFAULT 0 CHECK (is_broadcasting IN (0,1)),
  live_viewers_total INTEGER NOT NULL DEFAULT 0,
  pin INTEGER NOT NULL DEFAULT 0,
  is_top INTEGER NOT NULL DEFAULT 0,
  hot INTEGER NOT NULL DEFAULT 0,
  hour_hot INTEGER NOT NULL DEFAULT 0,
  is_comment_closed INTEGER NOT NULL DEFAULT 0,
  chat_tabs_enabled INTEGER NOT NULL DEFAULT 1,
  session TEXT,
  diamonds INTEGER NOT NULL DEFAULT 0,
  taps_total INTEGER NOT NULL DEFAULT 0,
  started_at TEXT,
  ended_at TEXT,
  created_at TEXT NOT NULL,
  updated_at TEXT NOT NULL
);
CREATE INDEX IF NOT EXISTS idx_live_streams_on_air
  ON f_live__streams(status, is_live, is_broadcasting, is_top, live_viewers_total);
CREATE INDEX IF NOT EXISTS idx_live_streams_owner
  ON f_live__streams(owner_id, is_live);

CREATE TABLE IF NOT EXISTS f_live__stream_admins (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  stream_id INTEGER NOT NULL REFERENCES f_live__streams(id) ON DELETE CASCADE,
  user_id TEXT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
  permissions TEXT,
  created_at TEXT NOT NULL,
  updated_at TEXT NOT NULL,
  UNIQUE (stream_id, user_id)
);

CREATE TABLE IF NOT EXISTS f_live__stream_seats (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  stream_id INTEGER NOT NULL REFERENCES f_live__streams(id) ON DELETE CASCADE,
  position INTEGER NOT NULL,
  user_id TEXT REFERENCES users(id) ON DELETE SET NULL,
  is_locked INTEGER NOT NULL DEFAULT 0,
  created_at TEXT NOT NULL,
  updated_at TEXT NOT NULL,
  UNIQUE (stream_id, position)
);

CREATE TABLE IF NOT EXISTS f_live__stream_bans (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  stream_id INTEGER NOT NULL REFERENCES f_live__streams(id) ON DELETE CASCADE,
  user_id TEXT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
  source TEXT NOT NULL DEFAULT 'host',
  kicked_until TEXT,
  created_at TEXT NOT NULL,
  updated_at TEXT NOT NULL,
  UNIQUE (stream_id, user_id, source)
);

CREATE TABLE IF NOT EXISTS f_live__reports (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  user_id TEXT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
  reported_user_id TEXT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
  stream_id INTEGER,
  type TEXT NOT NULL DEFAULT 'other',
  details TEXT NOT NULL DEFAULT '',
  image TEXT,
  created_at TEXT NOT NULL,
  updated_at TEXT NOT NULL
);

CREATE TABLE IF NOT EXISTS live_tap_totals (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  room_id INTEGER NOT NULL,
  owner_id TEXT NOT NULL,
  total INTEGER NOT NULL DEFAULT 0,
  created_at TEXT NOT NULL,
  updated_at TEXT NOT NULL
);

CREATE TABLE IF NOT EXISTS live_session_viewers (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  room_id INTEGER NOT NULL,
  user_id TEXT NOT NULL,
  created_at TEXT NOT NULL,
  UNIQUE (room_id, user_id)
);

-- Stream chat on the web track (the package rides RTM; here rows + poll).
CREATE TABLE IF NOT EXISTS f_live__stream_messages (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  stream_id INTEGER NOT NULL REFERENCES f_live__streams(id) ON DELETE CASCADE,
  user_id TEXT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
  text TEXT NOT NULL,
  kind TEXT NOT NULL DEFAULT 'chat',
  created_at TEXT NOT NULL
);
CREATE INDEX IF NOT EXISTS idx_live_messages_stream
  ON f_live__stream_messages(stream_id, id);

-- Gifts completion.
CREATE TABLE IF NOT EXISTS gift_categories (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  title TEXT NOT NULL DEFAULT '{}',
  type TEXT NOT NULL DEFAULT 'normal',
  sort INTEGER NOT NULL DEFAULT 0,
  created_at TEXT NOT NULL,
  updated_at TEXT NOT NULL
);
INSERT INTO gift_categories (title, type, sort, created_at, updated_at)
SELECT '{"ar":"' || CASE category
    WHEN 'event' THEN 'حدث' WHEN 'trending' THEN 'رائج'
    WHEN 'country' THEN 'الدولة' WHEN 'lucky' THEN 'حظ'
    WHEN 'custom' THEN 'مخصص' ELSE category END || '"}',
  category, 0, strftime('%Y-%m-%dT%H:%M:%fZ', 'now'),
  strftime('%Y-%m-%dT%H:%M:%fZ', 'now')
FROM (SELECT DISTINCT category FROM gift_catalog)
WHERE NOT EXISTS (SELECT 1 FROM gift_categories);

ALTER TABLE gift_catalog ADD COLUMN vip_level INTEGER NOT NULL DEFAULT 0;
ALTER TABLE gift_catalog ADD COLUMN hot INTEGER NOT NULL DEFAULT 0;
ALTER TABLE gift_catalog ADD COLUMN gift_category_id INTEGER;
ALTER TABLE gift_catalog ADD COLUMN music_gift INTEGER NOT NULL DEFAULT 0;
UPDATE gift_catalog SET gift_category_id = (
  SELECT id FROM gift_categories WHERE gift_categories.type = gift_catalog.category LIMIT 1
) WHERE gift_category_id IS NULL;

CREATE TABLE IF NOT EXISTS user_gifts (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  user_id TEXT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
  gift_id TEXT NOT NULL REFERENCES gift_catalog(id) ON DELETE CASCADE,
  quantity INTEGER NOT NULL DEFAULT 0 CHECK (quantity >= 0),
  expire TEXT,
  created_at TEXT NOT NULL,
  updated_at TEXT NOT NULL,
  UNIQUE (user_id, gift_id)
);

CREATE TABLE IF NOT EXISTS f_gifts__banner_ranges (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  min_coins INTEGER NOT NULL DEFAULT 0,
  max_coins INTEGER NOT NULL DEFAULT 0,
  banner_image TEXT,
  image_type TEXT NOT NULL DEFAULT 'image',
  status INTEGER NOT NULL DEFAULT 1,
  created_at TEXT NOT NULL,
  updated_at TEXT NOT NULL
);

CREATE TABLE IF NOT EXISTS gift_logs (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  gift_id TEXT NOT NULL,
  gift_name TEXT NOT NULL DEFAULT '',
  gift_num INTEGER NOT NULL DEFAULT 1,
  gift_price INTEGER NOT NULL DEFAULT 0,
  total INTEGER NOT NULL DEFAULT 0,
  sender_id TEXT NOT NULL,
  receiver_id TEXT NOT NULL,
  room_id TEXT,
  stream_id INTEGER,
  platform_obtain INTEGER NOT NULL DEFAULT 0,
  receiver_obtain INTEGER NOT NULL DEFAULT 0,
  roomowner_obtain INTEGER NOT NULL DEFAULT 0,
  source_type TEXT NOT NULL DEFAULT 'room',
  idempotency_key TEXT,
  created_at TEXT NOT NULL,
  UNIQUE (sender_id, idempotency_key)
);
CREATE INDEX IF NOT EXISTS idx_gift_logs_receiver
  ON gift_logs(receiver_id, created_at DESC);
CREATE INDEX IF NOT EXISTS idx_gift_logs_sender
  ON gift_logs(sender_id, created_at DESC);

INSERT OR IGNORE INTO gift_logs
  (gift_id, gift_name, gift_num, gift_price, total, sender_id, receiver_id,
   room_id, platform_obtain, receiver_obtain, source_type, idempotency_key, created_at)
SELECT t.gift_id, COALESCE(g.name, ''), t.quantity,
  CASE WHEN t.quantity > 0 THEN t.coin_cost / t.quantity ELSE t.coin_cost END,
  t.coin_cost, t.sender_user_id, t.recipient_user_id, t.room_id,
  t.app_coins, t.recipient_coins, 'room', t.idempotency_key, t.created_at
FROM gift_transactions t LEFT JOIN gift_catalog g ON g.id = t.gift_id
WHERE t.status = 'succeeded';
