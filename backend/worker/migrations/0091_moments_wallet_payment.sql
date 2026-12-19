-- Batch 5 (final): moments 1.4.25, wallet 1.26.1,
-- payment-gateways 1.10.186, animated-media 1.1.3 (no tables).
-- File only; not applied to D1 in this task.
--
-- Moments live on the existing posts tables (the web track's moment
-- store); this adds the package's gallery, view/share/gift records and
-- the feed scoring tables (f_moments__*), plus report details.
-- Wallet keeps user_wallets + wallet_transactions as the one coin
-- ledger; the CHECK is widened for charge/agency/moment movements and
-- the dollar/diamond/withdrawal tables are added.
-- Payment gateways: gateways (payment_coins) and packages (coins),
-- orders, refunds, held orders, and the charge agency with its payment
-- methods, top-up and withdraw requests. Gateway drivers are separate
-- addons: no driver row is seeded and no secret is invented, so buying
-- answers "un supported payment gateway" until an addon is installed;
-- manual charge and the charge agency work from the panel.

-- ---------- moments ----------
ALTER TABLE posts ADD COLUMN views_count INTEGER NOT NULL DEFAULT 0;
ALTER TABLE posts ADD COLUMN shares_count INTEGER NOT NULL DEFAULT 0;

CREATE TABLE IF NOT EXISTS moment_galleries (
  id TEXT PRIMARY KEY,
  moment_id TEXT NOT NULL REFERENCES posts(id) ON DELETE CASCADE,
  image TEXT NOT NULL,
  sort_order INTEGER NOT NULL DEFAULT 0,
  created_at TEXT NOT NULL
);
CREATE INDEX IF NOT EXISTS idx_moment_galleries_moment
  ON moment_galleries(moment_id, sort_order);

CREATE TABLE IF NOT EXISTS moment_user_gifts (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  moment_id TEXT NOT NULL REFERENCES posts(id) ON DELETE CASCADE,
  sender_id TEXT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
  receiver_id TEXT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
  gift_id TEXT NOT NULL,
  gift_name TEXT NOT NULL DEFAULT '',
  gift_num INTEGER NOT NULL DEFAULT 1,
  gift_price INTEGER NOT NULL DEFAULT 0,
  total INTEGER NOT NULL DEFAULT 0,
  from_bag INTEGER NOT NULL DEFAULT 0 CHECK (from_bag IN (0, 1)),
  idempotency_key TEXT,
  created_at TEXT NOT NULL,
  UNIQUE (sender_id, idempotency_key)
);
CREATE INDEX IF NOT EXISTS idx_moment_user_gifts_moment
  ON moment_user_gifts(moment_id, created_at DESC);
CREATE INDEX IF NOT EXISTS idx_moment_user_gifts_receiver
  ON moment_user_gifts(receiver_id, total DESC);

ALTER TABLE post_reports ADD COLUMN details TEXT NOT NULL DEFAULT '';
ALTER TABLE post_reports ADD COLUMN status TEXT NOT NULL DEFAULT 'open'
  CHECK (status IN ('open', 'reviewed', 'dismissed'));

-- Feed scoring (package rescore; computed on read in the Worker, the
-- tables keep the durable counters the package keeps).
CREATE TABLE IF NOT EXISTS f_moments__views (
  moment_id TEXT PRIMARY KEY REFERENCES posts(id) ON DELETE CASCADE,
  views INTEGER NOT NULL DEFAULT 0,
  updated_at TEXT NOT NULL
);
CREATE TABLE IF NOT EXISTS f_moments__shares (
  moment_id TEXT PRIMARY KEY REFERENCES posts(id) ON DELETE CASCADE,
  shares INTEGER NOT NULL DEFAULT 0,
  updated_at TEXT NOT NULL
);
CREATE TABLE IF NOT EXISTS f_moments__gift_values (
  moment_id TEXT PRIMARY KEY REFERENCES posts(id) ON DELETE CASCADE,
  gift_value INTEGER NOT NULL DEFAULT 0,
  updated_at TEXT NOT NULL
);
CREATE TABLE IF NOT EXISTS f_moments__scores (
  moment_id TEXT PRIMARY KEY REFERENCES posts(id) ON DELETE CASCADE,
  score REAL NOT NULL DEFAULT 0,
  updated_at TEXT NOT NULL
);
CREATE TABLE IF NOT EXISTS f_moments__shown (
  user_id TEXT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
  moment_id TEXT NOT NULL REFERENCES posts(id) ON DELETE CASCADE,
  shown_at TEXT NOT NULL,
  PRIMARY KEY (user_id, moment_id)
);

-- ---------- wallet ----------
-- Widen wallet_transactions.transaction_type (SQLite table rebuild).
CREATE TABLE wallet_transactions_new (
  id TEXT PRIMARY KEY,
  user_id TEXT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
  amount INTEGER NOT NULL CHECK (amount <> 0),
  balance_after INTEGER NOT NULL CHECK (balance_after >= 0),
  transaction_type TEXT NOT NULL CHECK (transaction_type IN (
    'room_upgrade', 'admin_credit', 'admin_debit', 'mall_purchase',
    'daily_gift', 'reward', 'gift_send', 'gift_receive',
    'moment_gift_send', 'moment_gift_receive',
    'charge', 'agency_charge', 'agency_topup', 'agency_withdraw',
    'diamond_convert', 'usd_convert')),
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

CREATE TABLE IF NOT EXISTS wallet_idempotency_keys (
  user_id TEXT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
  idempotency_key TEXT NOT NULL,
  transaction_id TEXT,
  created_at TEXT NOT NULL,
  PRIMARY KEY (user_id, idempotency_key)
);

-- Dollar wallet (wallet 1.15.0+): balances in cents.
CREATE TABLE IF NOT EXISTS dollar_wallets (
  user_id TEXT PRIMARY KEY REFERENCES users(id) ON DELETE CASCADE,
  balance_cents INTEGER NOT NULL DEFAULT 0 CHECK (balance_cents >= 0),
  earnings_transfer_enabled INTEGER NOT NULL DEFAULT 1
    CHECK (earnings_transfer_enabled IN (0, 1)),
  updated_at TEXT NOT NULL
);
CREATE TABLE IF NOT EXISTS dollar_wallet_logs (
  id TEXT PRIMARY KEY,
  user_id TEXT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
  amount_cents INTEGER NOT NULL CHECK (amount_cents <> 0),
  balance_after_cents INTEGER NOT NULL DEFAULT 0,
  kind TEXT NOT NULL DEFAULT 'transfer',
  reference_id TEXT,
  description TEXT NOT NULL DEFAULT '',
  created_at TEXT NOT NULL
);
CREATE INDEX IF NOT EXISTS idx_dollar_wallet_logs_user
  ON dollar_wallet_logs(user_id, created_at DESC);
CREATE TABLE IF NOT EXISTS usd_transfers (
  id TEXT PRIMARY KEY,
  from_user_id TEXT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
  to_user_id TEXT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
  amount_cents INTEGER NOT NULL CHECK (amount_cents > 0),
  created_at TEXT NOT NULL
);

-- Withdrawal templates/fields/requests (wallet admin routes).
CREATE TABLE IF NOT EXISTS wallet_templates (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  name TEXT NOT NULL,
  is_active INTEGER NOT NULL DEFAULT 1 CHECK (is_active IN (0, 1)),
  sort_order INTEGER NOT NULL DEFAULT 0,
  created_at TEXT NOT NULL,
  updated_at TEXT NOT NULL
);
CREATE TABLE IF NOT EXISTS wallet_fields (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  template_id INTEGER NOT NULL REFERENCES wallet_templates(id) ON DELETE CASCADE,
  name TEXT NOT NULL,
  field_type TEXT NOT NULL DEFAULT 'text',
  is_required INTEGER NOT NULL DEFAULT 1 CHECK (is_required IN (0, 1)),
  sort_order INTEGER NOT NULL DEFAULT 0,
  created_at TEXT NOT NULL,
  updated_at TEXT NOT NULL
);
CREATE TABLE IF NOT EXISTS user_withdrawals (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  user_id TEXT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
  template_id INTEGER REFERENCES wallet_templates(id) ON DELETE SET NULL,
  amount_cents INTEGER NOT NULL CHECK (amount_cents > 0),
  fields_json TEXT NOT NULL DEFAULT '{}',
  status TEXT NOT NULL DEFAULT 'pending'
    CHECK (status IN ('pending', 'approved', 'rejected')),
  reject_reason TEXT NOT NULL DEFAULT '',
  created_at TEXT NOT NULL,
  updated_at TEXT NOT NULL
);
CREATE INDEX IF NOT EXISTS idx_user_withdrawals_user
  ON user_withdrawals(user_id, created_at DESC);
CREATE INDEX IF NOT EXISTS idx_user_withdrawals_status
  ON user_withdrawals(status, created_at DESC);

-- User diamonds (agencies feature owns earning; the wallet tab and
-- conversion live here). Balance starts at zero for everyone.
CREATE TABLE IF NOT EXISTS user_diamonds (
  user_id TEXT PRIMARY KEY REFERENCES users(id) ON DELETE CASCADE,
  balance INTEGER NOT NULL DEFAULT 0 CHECK (balance >= 0),
  exchange_diamonds INTEGER NOT NULL DEFAULT 0,
  updated_at TEXT NOT NULL
);
CREATE TABLE IF NOT EXISTS f_wallet__diamond_logs (
  id TEXT PRIMARY KEY,
  user_id TEXT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
  amount INTEGER NOT NULL CHECK (amount <> 0),
  balance_after INTEGER NOT NULL DEFAULT 0,
  kind TEXT NOT NULL DEFAULT 'convert',
  coins INTEGER NOT NULL DEFAULT 0,
  created_at TEXT NOT NULL
);
CREATE INDEX IF NOT EXISTS idx_diamond_logs_user
  ON f_wallet__diamond_logs(user_id, created_at DESC);
CREATE TABLE IF NOT EXISTS f_wallet__coin_rate_history (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  coin_rate INTEGER NOT NULL,
  created_by TEXT,
  created_at TEXT NOT NULL
);

-- ---------- payment gateways ----------
CREATE TABLE IF NOT EXISTS payment_coins (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  type TEXT NOT NULL UNIQUE,
  name TEXT NOT NULL DEFAULT '',
  image TEXT,
  is_active INTEGER NOT NULL DEFAULT 0 CHECK (is_active IN (0, 1)),
  sort_order INTEGER NOT NULL DEFAULT 0,
  created_at TEXT NOT NULL,
  updated_at TEXT NOT NULL
);
CREATE TABLE IF NOT EXISTS coins (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  payment_coin_id INTEGER REFERENCES payment_coins(id) ON DELETE CASCADE,
  name TEXT NOT NULL DEFAULT '',
  coins INTEGER NOT NULL DEFAULT 0 CHECK (coins >= 0),
  bonus_coins INTEGER NOT NULL DEFAULT 0 CHECK (bonus_coins >= 0),
  price REAL NOT NULL DEFAULT 0 CHECK (price >= 0),
  currency TEXT NOT NULL DEFAULT 'USD',
  package_type TEXT NOT NULL DEFAULT 'user'
    CHECK (package_type IN ('user', 'shipping_agency')),
  is_active INTEGER NOT NULL DEFAULT 1 CHECK (is_active IN (0, 1)),
  sort_order INTEGER NOT NULL DEFAULT 0,
  created_at TEXT NOT NULL,
  updated_at TEXT NOT NULL
);
CREATE INDEX IF NOT EXISTS idx_coins_gateway
  ON coins(payment_coin_id, package_type, sort_order);

-- One pending order per purchase attempt; settlement claims trx once.
CREATE TABLE IF NOT EXISTS payment_orders (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  user_id TEXT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
  coin_id INTEGER REFERENCES coins(id) ON DELETE SET NULL,
  gateway_type TEXT NOT NULL DEFAULT '',
  coins INTEGER NOT NULL DEFAULT 0,
  price REAL NOT NULL DEFAULT 0,
  currency TEXT NOT NULL DEFAULT 'USD',
  trx TEXT UNIQUE,
  status INTEGER NOT NULL DEFAULT 0 CHECK (status IN (0, 1, 2)),
  package_type TEXT NOT NULL DEFAULT 'user'
    CHECK (package_type IN ('user', 'shipping_agency')),
  created_at TEXT NOT NULL,
  updated_at TEXT NOT NULL
);
CREATE INDEX IF NOT EXISTS idx_payment_orders_user
  ON payment_orders(user_id, created_at DESC);

CREATE TABLE IF NOT EXISTS f_payment_gateways__refunds (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  order_id INTEGER REFERENCES payment_orders(id) ON DELETE SET NULL,
  gateway_type TEXT NOT NULL DEFAULT '',
  kind TEXT NOT NULL DEFAULT 'refund'
    CHECK (kind IN ('refund', 'chargeback', 'dispute')),
  amount REAL NOT NULL DEFAULT 0,
  currency TEXT NOT NULL DEFAULT 'USD',
  external_id TEXT UNIQUE,
  created_at TEXT NOT NULL
);
CREATE TABLE IF NOT EXISTS f_payment_gateways__held_order_log (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  order_id INTEGER NOT NULL REFERENCES payment_orders(id) ON DELETE CASCADE,
  user_id TEXT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
  coins INTEGER NOT NULL DEFAULT 0,
  status TEXT NOT NULL DEFAULT 'held'
    CHECK (status IN ('held', 'delivered')),
  delivered_by TEXT,
  created_at TEXT NOT NULL,
  delivered_at TEXT
);

-- Charge agency (merged into payment-gateways 2026-11-03).
CREATE TABLE IF NOT EXISTS charge_agencies (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  owner_user_id TEXT NOT NULL UNIQUE REFERENCES users(id) ON DELETE CASCADE,
  name TEXT NOT NULL DEFAULT '',
  image TEXT,
  country TEXT NOT NULL DEFAULT '',
  balance INTEGER NOT NULL DEFAULT 0 CHECK (balance >= 0),
  pending_coins INTEGER NOT NULL DEFAULT 0 CHECK (pending_coins >= 0),
  status INTEGER NOT NULL DEFAULT 1 CHECK (status IN (0, 1)),
  is_trusted INTEGER NOT NULL DEFAULT 0 CHECK (is_trusted IN (0, 1)),
  created_at TEXT NOT NULL,
  updated_at TEXT NOT NULL
);
CREATE TABLE IF NOT EXISTS f_payment_gateways__charge_agency_payment_methods (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  agency_id INTEGER NOT NULL REFERENCES charge_agencies(id) ON DELETE CASCADE,
  name TEXT NOT NULL,
  image TEXT,
  details TEXT NOT NULL DEFAULT '',
  sort_order INTEGER NOT NULL DEFAULT 0,
  is_active INTEGER NOT NULL DEFAULT 1 CHECK (is_active IN (0, 1)),
  created_at TEXT NOT NULL,
  updated_at TEXT NOT NULL
);
CREATE TABLE IF NOT EXISTS charge_agency_logs (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  agency_id INTEGER NOT NULL REFERENCES charge_agencies(id) ON DELETE CASCADE,
  target_user_id TEXT REFERENCES users(id) ON DELETE SET NULL,
  amount INTEGER NOT NULL CHECK (amount <> 0),
  balance_after INTEGER NOT NULL DEFAULT 0,
  kind TEXT NOT NULL DEFAULT 'charge_user',
  note TEXT NOT NULL DEFAULT '',
  idempotency_key TEXT,
  created_at TEXT NOT NULL,
  UNIQUE (agency_id, idempotency_key)
);
CREATE INDEX IF NOT EXISTS idx_charge_agency_logs_agency
  ON charge_agency_logs(agency_id, created_at DESC);

CREATE TABLE IF NOT EXISTS f_payment_gateways__agency_topup_requests (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  agency_id INTEGER NOT NULL REFERENCES charge_agencies(id) ON DELETE CASCADE,
  method_id INTEGER REFERENCES f_payment_gateways__charge_agency_payment_methods(id)
    ON DELETE SET NULL,
  product_id INTEGER REFERENCES coins(id) ON DELETE SET NULL,
  coins INTEGER NOT NULL DEFAULT 0 CHECK (coins > 0),
  price REAL NOT NULL DEFAULT 0,
  currency TEXT NOT NULL DEFAULT 'USD',
  coin_rate INTEGER NOT NULL DEFAULT 0,
  receipt_url TEXT NOT NULL DEFAULT '',
  status TEXT NOT NULL DEFAULT 'pending'
    CHECK (status IN ('pending', 'approved', 'rejected')),
  reject_reason TEXT NOT NULL DEFAULT '',
  created_at TEXT NOT NULL,
  updated_at TEXT NOT NULL
);
CREATE INDEX IF NOT EXISTS idx_agency_topup_agency
  ON f_payment_gateways__agency_topup_requests(agency_id, status, created_at DESC);

CREATE TABLE IF NOT EXISTS f_payment_gateways__agency_withdraw_methods (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  name TEXT NOT NULL,
  image TEXT,
  commission_percent REAL NOT NULL DEFAULT 0,
  is_active INTEGER NOT NULL DEFAULT 1 CHECK (is_active IN (0, 1)),
  sort_order INTEGER NOT NULL DEFAULT 0,
  created_at TEXT NOT NULL,
  updated_at TEXT NOT NULL
);
CREATE TABLE IF NOT EXISTS f_payment_gateways__agency_withdraw_requests (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  agency_id INTEGER NOT NULL REFERENCES charge_agencies(id) ON DELETE CASCADE,
  method_id INTEGER REFERENCES f_payment_gateways__agency_withdraw_methods(id)
    ON DELETE SET NULL,
  coins INTEGER NOT NULL CHECK (coins > 0),
  amount REAL NOT NULL DEFAULT 0,
  currency TEXT NOT NULL DEFAULT 'USD',
  coin_rate INTEGER NOT NULL DEFAULT 0,
  commission_percent REAL NOT NULL DEFAULT 0,
  fields_json TEXT NOT NULL DEFAULT '{}',
  status TEXT NOT NULL DEFAULT 'pending'
    CHECK (status IN ('pending', 'approved', 'rejected')),
  reject_reason TEXT NOT NULL DEFAULT '',
  created_at TEXT NOT NULL,
  updated_at TEXT NOT NULL
);
CREATE INDEX IF NOT EXISTS idx_agency_withdraw_agency
  ON f_payment_gateways__agency_withdraw_requests(agency_id, status, created_at DESC);

-- ---------- settings ----------
INSERT OR IGNORE INTO platform_settings (setting_key, setting_value, updated_at) VALUES
  ('app_features.moments', 'true', strftime('%Y-%m-%dT%H:%M:%fZ', 'now')),
  ('app_features.wallet', 'true', strftime('%Y-%m-%dT%H:%M:%fZ', 'now')),
  ('app_features.payment_gateways', 'true', strftime('%Y-%m-%dT%H:%M:%fZ', 'now')),
  ('wallet.coin_rate', '1000', strftime('%Y-%m-%dT%H:%M:%fZ', 'now')),
  ('wallet.frozen', 'false', strftime('%Y-%m-%dT%H:%M:%fZ', 'now')),
  ('wallet.diamond_rate', '1', strftime('%Y-%m-%dT%H:%M:%fZ', 'now')),
  ('charges.enabled', 'true', strftime('%Y-%m-%dT%H:%M:%fZ', 'now')),
  ('charges.withdraw_from_day', '1', strftime('%Y-%m-%dT%H:%M:%fZ', 'now')),
  ('charges.withdraw_to_day', '31', strftime('%Y-%m-%dT%H:%M:%fZ', 'now'));
