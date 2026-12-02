-- TGParty isolated D1 database foundation.
-- Apply ONLY to the dedicated TGParty D1 database, never to happy-live-db.
-- This migration intentionally contains no Happy Live auth/session tables and no cross-database foreign keys.

PRAGMA foreign_keys = ON;

CREATE TABLE IF NOT EXISTS tgparty_identity_links (
  id TEXT PRIMARY KEY,
  happy_live_user_id TEXT NOT NULL UNIQUE,
  happy_live_public_id TEXT,
  status TEXT NOT NULL DEFAULT 'active'
    CHECK (status IN ('active', 'suspended', 'deleted')),
  created_at TEXT NOT NULL DEFAULT (strftime('%Y-%m-%dT%H:%M:%fZ', 'now')),
  updated_at TEXT NOT NULL DEFAULT (strftime('%Y-%m-%dT%H:%M:%fZ', 'now'))
);

CREATE INDEX IF NOT EXISTS idx_tgparty_identity_links_status
  ON tgparty_identity_links(status);

CREATE TABLE IF NOT EXISTS tgparty_feature_settings (
  setting_key TEXT PRIMARY KEY,
  setting_value TEXT NOT NULL,
  value_type TEXT NOT NULL DEFAULT 'string'
    CHECK (value_type IN ('string', 'number', 'boolean', 'json')),
  is_public INTEGER NOT NULL DEFAULT 0 CHECK (is_public IN (0, 1)),
  updated_by_admin_id TEXT,
  created_at TEXT NOT NULL DEFAULT (strftime('%Y-%m-%dT%H:%M:%fZ', 'now')),
  updated_at TEXT NOT NULL DEFAULT (strftime('%Y-%m-%dT%H:%M:%fZ', 'now'))
);

CREATE TABLE IF NOT EXISTS tgparty_admin_principals (
  id TEXT PRIMARY KEY,
  external_admin_id TEXT NOT NULL UNIQUE,
  display_name TEXT NOT NULL,
  status TEXT NOT NULL DEFAULT 'active'
    CHECK (status IN ('active', 'suspended')),
  created_at TEXT NOT NULL DEFAULT (strftime('%Y-%m-%dT%H:%M:%fZ', 'now')),
  updated_at TEXT NOT NULL DEFAULT (strftime('%Y-%m-%dT%H:%M:%fZ', 'now'))
);

CREATE TABLE IF NOT EXISTS tgparty_admin_roles (
  id TEXT PRIMARY KEY,
  role_key TEXT NOT NULL UNIQUE,
  role_name TEXT NOT NULL,
  description TEXT,
  created_at TEXT NOT NULL DEFAULT (strftime('%Y-%m-%dT%H:%M:%fZ', 'now'))
);

CREATE TABLE IF NOT EXISTS tgparty_admin_permissions (
  id TEXT PRIMARY KEY,
  permission_key TEXT NOT NULL UNIQUE,
  description TEXT,
  created_at TEXT NOT NULL DEFAULT (strftime('%Y-%m-%dT%H:%M:%fZ', 'now'))
);

CREATE TABLE IF NOT EXISTS tgparty_admin_principal_roles (
  admin_id TEXT NOT NULL,
  role_id TEXT NOT NULL,
  created_at TEXT NOT NULL DEFAULT (strftime('%Y-%m-%dT%H:%M:%fZ', 'now')),
  PRIMARY KEY (admin_id, role_id),
  FOREIGN KEY (admin_id) REFERENCES tgparty_admin_principals(id) ON DELETE CASCADE,
  FOREIGN KEY (role_id) REFERENCES tgparty_admin_roles(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS tgparty_admin_role_permissions (
  role_id TEXT NOT NULL,
  permission_id TEXT NOT NULL,
  created_at TEXT NOT NULL DEFAULT (strftime('%Y-%m-%dT%H:%M:%fZ', 'now')),
  PRIMARY KEY (role_id, permission_id),
  FOREIGN KEY (role_id) REFERENCES tgparty_admin_roles(id) ON DELETE CASCADE,
  FOREIGN KEY (permission_id) REFERENCES tgparty_admin_permissions(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS tgparty_admin_audit_log (
  id TEXT PRIMARY KEY,
  actor_admin_id TEXT,
  action TEXT NOT NULL,
  resource_type TEXT NOT NULL,
  resource_id TEXT,
  request_id TEXT,
  before_json TEXT,
  after_json TEXT,
  ip_hash TEXT,
  created_at TEXT NOT NULL DEFAULT (strftime('%Y-%m-%dT%H:%M:%fZ', 'now')),
  FOREIGN KEY (actor_admin_id) REFERENCES tgparty_admin_principals(id) ON DELETE SET NULL
);

CREATE INDEX IF NOT EXISTS idx_tgparty_admin_audit_created
  ON tgparty_admin_audit_log(created_at DESC);
CREATE INDEX IF NOT EXISTS idx_tgparty_admin_audit_resource
  ON tgparty_admin_audit_log(resource_type, resource_id, created_at DESC);

CREATE TABLE IF NOT EXISTS tgparty_idempotency_keys (
  id TEXT PRIMARY KEY,
  scope TEXT NOT NULL,
  idempotency_key TEXT NOT NULL,
  request_hash TEXT NOT NULL,
  response_status INTEGER,
  response_json TEXT,
  state TEXT NOT NULL DEFAULT 'processing'
    CHECK (state IN ('processing', 'completed', 'failed')),
  created_at TEXT NOT NULL DEFAULT (strftime('%Y-%m-%dT%H:%M:%fZ', 'now')),
  expires_at TEXT NOT NULL,
  UNIQUE (scope, idempotency_key)
);

CREATE INDEX IF NOT EXISTS idx_tgparty_idempotency_expiry
  ON tgparty_idempotency_keys(expires_at);

CREATE TABLE IF NOT EXISTS tgparty_module_registry (
  module_key TEXT PRIMARY KEY,
  enabled INTEGER NOT NULL DEFAULT 0 CHECK (enabled IN (0, 1)),
  rollout_state TEXT NOT NULL DEFAULT 'not_started'
    CHECK (rollout_state IN ('not_started', 'building', 'testing', 'ready', 'paused')),
  updated_at TEXT NOT NULL DEFAULT (strftime('%Y-%m-%dT%H:%M:%fZ', 'now'))
);
