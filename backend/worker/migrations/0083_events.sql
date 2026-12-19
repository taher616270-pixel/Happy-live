-- Events 1.4.27 tables exactly as its file: weekly_stars (one row
-- for a round; type names the event), weekly_star_gifts, rewards,
-- winners, winner_rewards, general_roles (rules + page address).
CREATE TABLE IF NOT EXISTS weekly_stars (
  id TEXT PRIMARY KEY,
  type TEXT NOT NULL,
  title TEXT NOT NULL DEFAULT '',
  subtitle TEXT NOT NULL DEFAULT '',
  starts_at TEXT NOT NULL,
  ends_at TEXT NOT NULL,
  sort_order INTEGER NOT NULL DEFAULT 0,
  created_at TEXT NOT NULL,
  updated_at TEXT NOT NULL
);
CREATE INDEX IF NOT EXISTS idx_weekly_stars_ends ON weekly_stars (ends_at);
CREATE TABLE IF NOT EXISTS weekly_star_gifts (
  id TEXT PRIMARY KEY,
  weekly_star_id TEXT NOT NULL,
  gift_id TEXT NOT NULL,
  created_at TEXT NOT NULL
);
CREATE TABLE IF NOT EXISTS general_roles (
  id TEXT PRIMARY KEY,
  type TEXT NOT NULL UNIQUE,
  title TEXT NOT NULL DEFAULT '',
  rules TEXT NOT NULL DEFAULT '',
  url TEXT NOT NULL DEFAULT '',
  created_at TEXT NOT NULL,
  updated_at TEXT NOT NULL
);
CREATE TABLE IF NOT EXISTS rewards (
  id TEXT PRIMARY KEY,
  type TEXT NOT NULL DEFAULT '',
  name TEXT NOT NULL DEFAULT '',
  amount INTEGER NOT NULL DEFAULT 0,
  created_at TEXT NOT NULL
);
CREATE TABLE IF NOT EXISTS winners (
  id TEXT PRIMARY KEY,
  weekly_star_id TEXT NOT NULL,
  user_id TEXT NOT NULL,
  rank INTEGER NOT NULL DEFAULT 0,
  created_at TEXT NOT NULL
);
CREATE TABLE IF NOT EXISTS winner_rewards (
  id TEXT PRIMARY KEY,
  winner_id TEXT NOT NULL,
  reward_id TEXT NOT NULL DEFAULT '',
  amount INTEGER NOT NULL DEFAULT 0,
  returned INTEGER NOT NULL DEFAULT 0,
  created_at TEXT NOT NULL
);
