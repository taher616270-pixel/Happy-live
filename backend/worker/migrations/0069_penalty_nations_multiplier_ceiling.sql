-- Re-apply the Penalty Nations multiplier ceiling as a forward-only migration.
-- Migration 0062 was added after later production migrations and was not applied
-- to the live database. Keep this filename newer so remote migration tracking
-- applies it on all environments.
CREATE TABLE game_economy_settings_new (
  game_id TEXT PRIMARY KEY REFERENCES game_registry(id) ON DELETE CASCADE,
  enabled INTEGER NOT NULL DEFAULT 0 CHECK (enabled IN (0, 1)),
  min_bet INTEGER NOT NULL DEFAULT 1 CHECK (min_bet > 0),
  max_bet INTEGER NOT NULL DEFAULT 100000 CHECK (max_bet >= min_bet),
  max_bets_per_round INTEGER NOT NULL DEFAULT 6 CHECK (max_bets_per_round BETWEEN 1 AND 100),
  max_total_bet INTEGER NOT NULL DEFAULT 600000 CHECK (max_total_bet >= max_bet),
  max_payout_multiplier_bp INTEGER NOT NULL DEFAULT 100000 CHECK (max_payout_multiplier_bp BETWEEN 0 AND 137749500000),
  updated_by_admin_id TEXT,
  updated_at TEXT NOT NULL
);

INSERT INTO game_economy_settings_new (
  game_id, enabled, min_bet, max_bet, max_bets_per_round, max_total_bet,
  max_payout_multiplier_bp, updated_by_admin_id, updated_at
)
SELECT
  game_id, enabled, min_bet, max_bet, max_bets_per_round, max_total_bet,
  max_payout_multiplier_bp, updated_by_admin_id, updated_at
FROM game_economy_settings;

DROP TABLE game_economy_settings;
ALTER TABLE game_economy_settings_new RENAME TO game_economy_settings;
