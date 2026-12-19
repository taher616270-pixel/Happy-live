-- Ranking 1.8.0 + Daily Prize 1.4.9 (web track), after 0085.
-- Ranking owns no board tables in its package (Redis sorted sets);
-- here the boards are computed from the score history that already
-- exists (gift_transactions / game_bets), and only the panel-uploaded
-- podium frames/backgrounds are stored, in platform_settings keys
-- ranking.frame.* / ranking.bg.* (empty = the package's own art).
-- Daily prize tables keep the package names/columns; ids are integers
-- as in the package, user references are the web track's text ids.
-- The wallet ledger CHECK is widened for the daily-gift credit (and
-- the mall_purchase type the mall already writes).

INSERT OR IGNORE INTO platform_settings (setting_key, setting_value, updated_at) VALUES
  ('app_features.ranking', 'true', strftime('%Y-%m-%dT%H:%M:%fZ', 'now')),
  ('app_features.daily_prize', 'true', strftime('%Y-%m-%dT%H:%M:%fZ', 'now'));

CREATE TABLE IF NOT EXISTS daily_gift_types (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  type INTEGER NOT NULL UNIQUE,
  created_at TEXT NOT NULL,
  updated_at TEXT NOT NULL
);
CREATE TABLE IF NOT EXISTS daily_gifts (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  type INTEGER NOT NULL DEFAULT 1,
  "order" INTEGER NOT NULL CHECK ("order" BETWEEN 1 AND 7),
  gift_type TEXT NOT NULL DEFAULT 'coins',
  target INTEGER NOT NULL DEFAULT 0,
  expire INTEGER NOT NULL DEFAULT 0,
  created_at TEXT NOT NULL,
  updated_at TEXT NOT NULL,
  UNIQUE (type, "order")
);
CREATE TABLE IF NOT EXISTS daily_gift_counts (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  user_id TEXT NOT NULL UNIQUE REFERENCES users(id) ON DELETE CASCADE,
  day_count INTEGER NOT NULL DEFAULT 0,
  last_active TEXT,
  created_at TEXT NOT NULL,
  updated_at TEXT NOT NULL
);
CREATE TABLE IF NOT EXISTS daily_user_gifts (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  user_id TEXT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
  gift_type TEXT NOT NULL DEFAULT 'coins',
  target INTEGER NOT NULL DEFAULT 0,
  day_count INTEGER NOT NULL DEFAULT 0,
  created_at TEXT NOT NULL,
  updated_at TEXT NOT NULL
);
CREATE INDEX IF NOT EXISTS idx_daily_user_gifts_user
  ON daily_user_gifts(user_id, created_at DESC);

-- Widen wallet_transactions.transaction_type (SQLite table rebuild).
CREATE TABLE wallet_transactions_new (
  id TEXT PRIMARY KEY,
  user_id TEXT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
  amount INTEGER NOT NULL CHECK (amount <> 0),
  balance_after INTEGER NOT NULL CHECK (balance_after >= 0),
  transaction_type TEXT NOT NULL CHECK (transaction_type IN ('room_upgrade', 'admin_credit', 'mall_purchase', 'daily_gift')),
  reference_id TEXT,
  description TEXT NOT NULL DEFAULT '',
  created_at TEXT NOT NULL DEFAULT (strftime('%Y-%m-%dT%H:%M:%fZ', 'now'))
);
INSERT INTO wallet_transactions_new SELECT * FROM wallet_transactions;
DROP TABLE wallet_transactions;
ALTER TABLE wallet_transactions_new RENAME TO wallet_transactions;
CREATE INDEX IF NOT EXISTS idx_wallet_transactions_user_created
  ON wallet_transactions(user_id, created_at DESC);
CREATE INDEX IF NOT EXISTS idx_wallet_transactions_reference
  ON wallet_transactions(reference_id);
