-- Pusher settings entered from the web control panel and applied
-- automatically (see docs/chat-web-adaptation.md).
--
-- Values are stored ONLY as AES-GCM ciphertext (+ IV) encrypted with the
-- single server-side deploy secret SETTINGS_ENCRYPTION_KEY. Plaintext
-- Pusher secrets never touch D1, the repo, or any API response: the panel
-- shows entered/not-entered state and a mask, and blank-on-edit keeps the
-- current value. Every save/test is audited in admin_audit_logs without
-- recording values.
--
-- Deployment gate: apply once before Worker code reads this table.
-- CREATE TABLE IF NOT EXISTS makes this file safe to re-run.

CREATE TABLE IF NOT EXISTS pusher_panel_settings (
  key TEXT PRIMARY KEY CHECK (key IN (
    'app_id', 'key', 'secret', 'cluster', 'encryption_master_key_base64'
  )),
  ciphertext TEXT NOT NULL,
  iv TEXT NOT NULL,
  updated_at TEXT NOT NULL,
  updated_by_admin_id TEXT REFERENCES admin_accounts(id) ON DELETE SET NULL
);

-- Non-secret operational state for the panel (last test outcome, etc.).
CREATE TABLE IF NOT EXISTS pusher_panel_state (
  key TEXT PRIMARY KEY,
  value TEXT NOT NULL,
  updated_at TEXT NOT NULL
);
