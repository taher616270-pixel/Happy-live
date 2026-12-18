-- Relational admin actor for audit logs.
--
-- Until now, panel-admin identity was recorded only inside details_json
-- (adminId / adminUsername) while actor_user_id stayed NULL, because that
-- column references app users, not panel admins. This migration adds a real
-- foreign key to admin_accounts and backfills it from the JSON payload.
--
-- Deployment gate: apply ONCE, before deploying Worker code that writes
-- actor_admin_id. The column is nullable, so current code is compatible
-- with the migrated schema. ALTER TABLE ... ADD COLUMN is not re-runnable;
-- do not add this file to repeated deploy steps without a
-- PRAGMA table_info(admin_audit_logs) guard. Back up production D1 and run
-- read-only checks first (see docs/integration-status-2026-12-18.md).

ALTER TABLE admin_audit_logs
  ADD COLUMN actor_admin_id TEXT REFERENCES admin_accounts(id) ON DELETE SET NULL;

CREATE INDEX IF NOT EXISTS idx_admin_audit_actor_admin
  ON admin_audit_logs(actor_admin_id, created_at DESC);

-- Backfill from adminId. json_valid guards malformed payloads (json_extract
-- would otherwise abort the whole migration); EXISTS keeps ids that no
-- longer reference an admin account as NULL instead of breaking the FK.
UPDATE admin_audit_logs
SET actor_admin_id = json_extract(details_json, '$.adminId')
WHERE actor_admin_id IS NULL
  AND json_valid(details_json)
  AND EXISTS (
    SELECT 1 FROM admin_accounts
    WHERE id = json_extract(details_json, '$.adminId')
  );

-- Fallback from adminUsername (covers rows written with username only,
-- e.g. room close/reopen). admin_accounts.username is UNIQUE COLLATE NOCASE.
UPDATE admin_audit_logs
SET actor_admin_id = (
  SELECT id FROM admin_accounts
  WHERE username = json_extract(details_json, '$.adminUsername') COLLATE NOCASE
)
WHERE actor_admin_id IS NULL
  AND json_valid(details_json)
  AND json_extract(details_json, '$.adminUsername') IS NOT NULL;
