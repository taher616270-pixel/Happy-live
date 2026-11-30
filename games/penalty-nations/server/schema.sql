-- Durable game state. Happy Live D1 remains the canonical wallet.
CREATE EXTENSION IF NOT EXISTS pgcrypto;
CREATE TABLE IF NOT EXISTS pnc_rounds (
 id UUID PRIMARY KEY DEFAULT gen_random_uuid(), user_id TEXT NOT NULL, session_id TEXT NOT NULL UNIQUE,
 app_round_id TEXT NOT NULL UNIQUE, bet_id TEXT NOT NULL, idempotency_key VARCHAR(128) NOT NULL,
 bet BIGINT NOT NULL CHECK (bet > 0), difficulty TEXT NOT NULL CHECK (difficulty IN ('easy','medium','hard')),
 current_step INTEGER NOT NULL DEFAULT 0 CHECK (current_step BETWEEN 0 AND 15), multiplier NUMERIC(18,2) NOT NULL DEFAULT 0 CHECK (multiplier >= 0),
 status TEXT NOT NULL DEFAULT 'active' CHECK (status IN ('active','settling','settled','cancelled')),
 result TEXT CHECK (result IN ('goal','save','cashout','auto_cashout','expired_refund','expired_cashout')),
 payout BIGINT NOT NULL DEFAULT 0 CHECK (payout >= 0), wallet_balance_after BIGINT,
 created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(), last_activity_at TIMESTAMPTZ NOT NULL DEFAULT NOW(), expires_at TIMESTAMPTZ NOT NULL, settled_at TIMESTAMPTZ,
 UNIQUE(user_id,idempotency_key)
);
CREATE INDEX IF NOT EXISTS pnc_rounds_user_active_idx ON pnc_rounds(user_id,status,created_at DESC);
CREATE INDEX IF NOT EXISTS pnc_rounds_expiry_idx ON pnc_rounds(status,expires_at) WHERE status='active';
CREATE TABLE IF NOT EXISTS pnc_shots (
 id UUID PRIMARY KEY DEFAULT gen_random_uuid(), round_id UUID NOT NULL REFERENCES pnc_rounds(id) ON DELETE RESTRICT,
 user_id TEXT NOT NULL, idempotency_key VARCHAR(128) NOT NULL, zone SMALLINT NOT NULL CHECK (zone BETWEEN 0 AND 14),
 result TEXT NOT NULL CHECK (result IN ('goal','save')), step INTEGER NOT NULL CHECK (step BETWEEN 0 AND 15),
 multiplier NUMERIC(18,2) NOT NULL CHECK (multiplier >= 0), keeper_zone SMALLINT NOT NULL CHECK (keeper_zone BETWEEN 0 AND 14),
 created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(), UNIQUE(round_id,idempotency_key)
);
CREATE INDEX IF NOT EXISTS pnc_shots_round_idx ON pnc_shots(round_id,created_at);
-- Audit mirror; actual wallet mutations and canonical ledger entries are atomic in Happy Live D1.
CREATE TABLE IF NOT EXISTS wallet_transactions (
 id UUID PRIMARY KEY DEFAULT gen_random_uuid(), user_id TEXT NOT NULL, bet_id TEXT NOT NULL,
 round_id UUID NOT NULL REFERENCES pnc_rounds(id) ON DELETE RESTRICT, app_round_id TEXT NOT NULL,
 result TEXT NOT NULL CHECK (result IN ('bet_debit','goal','save','cashout','auto_cashout','expired_refund','expired_cashout')),
 multiplier NUMERIC(18,2) NOT NULL DEFAULT 0 CHECK (multiplier >= 0), amount BIGINT NOT NULL, balance_after BIGINT,
 idempotency_key VARCHAR(160) NOT NULL UNIQUE, created_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);
CREATE INDEX IF NOT EXISTS wallet_transactions_user_idx ON wallet_transactions(user_id,created_at DESC);
CREATE INDEX IF NOT EXISTS wallet_transactions_round_idx ON wallet_transactions(round_id,created_at);
CREATE TABLE IF NOT EXISTS pnc_request_dedup (
 user_id TEXT NOT NULL, route TEXT NOT NULL, idempotency_key VARCHAR(128) NOT NULL,
 response_json JSONB NOT NULL, created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(), PRIMARY KEY(user_id,route,idempotency_key)
);