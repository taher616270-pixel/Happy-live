PRAGMA foreign_keys = ON;

INSERT INTO game_registry
  (id, name, game_url, icon_url, description, category, enabled, sort_order, created_by_admin_id, created_at, updated_at)
VALUES
  ('7c9a2f31-6e84-4b12-9d57-2f6a8c1e4b90', 'Crash Rocket', 'https://happy-live.pages.dev/games/crash-rocket/client/index.html',
   NULL, 'لعبة الصاروخ متعددة اللاعبين برصيد Happy Live.', 'ألعاب', 1, 32, NULL,
   strftime('%Y-%m-%dT%H:%M:%fZ', 'now'), strftime('%Y-%m-%dT%H:%M:%fZ', 'now'))
ON CONFLICT(id) DO UPDATE SET
  name = excluded.name, game_url = excluded.game_url, description = excluded.description,
  category = excluded.category, enabled = 1, sort_order = excluded.sort_order, updated_at = excluded.updated_at;

INSERT INTO game_registry_lifecycle (game_id, status, updated_at)
VALUES ('7c9a2f31-6e84-4b12-9d57-2f6a8c1e4b90', 'active', strftime('%Y-%m-%dT%H:%M:%fZ', 'now'))
ON CONFLICT(game_id) DO UPDATE SET status = 'active', updated_at = excluded.updated_at;

INSERT INTO game_economy_settings (game_id, enabled, min_bet, max_bet, max_bets_per_round, max_total_bet, max_payout_multiplier_bp, updated_at)
VALUES ('7c9a2f31-6e84-4b12-9d57-2f6a8c1e4b90', 1, 1, 10000000, 2, 20000000, 1000000, strftime('%Y-%m-%dT%H:%M:%fZ', 'now'))
ON CONFLICT(game_id) DO UPDATE SET enabled = 1, min_bet = excluded.min_bet, max_bet = excluded.max_bet,
  max_bets_per_round = 2, max_total_bet = excluded.max_total_bet, max_payout_multiplier_bp = 1000000, updated_at = excluded.updated_at;

CREATE TABLE IF NOT EXISTS crash_rocket_rounds (
  id TEXT PRIMARY KEY,
  round_no INTEGER NOT NULL UNIQUE,
  phase TEXT NOT NULL CHECK (phase IN ('betting','running','crashed','settled')),
  seed TEXT NOT NULL,
  seed_hash TEXT NOT NULL,
  crash_multiplier_bp INTEGER NOT NULL CHECK (crash_multiplier_bp BETWEEN 10000 AND 1000000),
  betting_started_at INTEGER NOT NULL,
  betting_ends_at INTEGER NOT NULL,
  launched_at INTEGER,
  crashed_at INTEGER,
  created_at TEXT NOT NULL,
  settled_at TEXT
);
CREATE INDEX IF NOT EXISTS idx_crash_rocket_rounds_phase ON crash_rocket_rounds(phase, round_no DESC);

CREATE TABLE IF NOT EXISTS crash_rocket_bets (
  id TEXT PRIMARY KEY,
  round_id TEXT NOT NULL REFERENCES crash_rocket_rounds(id) ON DELETE RESTRICT,
  user_id TEXT NOT NULL REFERENCES users(id) ON DELETE RESTRICT,
  slot INTEGER NOT NULL CHECK(slot IN (1,2)),
  game_round_id TEXT NOT NULL UNIQUE REFERENCES game_rounds(id) ON DELETE RESTRICT,
  game_bet_id TEXT NOT NULL UNIQUE REFERENCES game_bets(id) ON DELETE RESTRICT,
  stake INTEGER NOT NULL CHECK(stake > 0),
  status TEXT NOT NULL CHECK(status IN ('active','cashed','lost')),
  auto_cashout_bp INTEGER,
  cashout_multiplier_bp INTEGER,
  payout INTEGER NOT NULL DEFAULT 0 CHECK(payout >= 0),
  cashout_at INTEGER,
  created_at TEXT NOT NULL,
  settled_at TEXT,
  UNIQUE(round_id,user_id,slot)
);
CREATE INDEX IF NOT EXISTS idx_crash_rocket_bets_round ON crash_rocket_bets(round_id,status);
CREATE INDEX IF NOT EXISTS idx_crash_rocket_bets_user ON crash_rocket_bets(user_id,created_at DESC);
