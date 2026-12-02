-- TGParty WordFilter port. Additive and isolated: never touches Happy Live's tables.
CREATE TABLE IF NOT EXISTS tgparty_sensitive_words (
  id TEXT PRIMARY KEY,
  lang TEXT NOT NULL CHECK (length(lang) BETWEEN 2 AND 12),
  term TEXT NOT NULL CHECK (length(term) BETWEEN 1 AND 191),
  term_key TEXT NOT NULL CHECK (length(term_key) BETWEEN 1 AND 1024),
  replacement TEXT NOT NULL DEFAULT '***' CHECK (length(replacement) BETWEEN 1 AND 64),
  severity TEXT NOT NULL DEFAULT 'medium' CHECK (severity IN ('low','medium','high','critical')),
  action TEXT NOT NULL DEFAULT 'filter' CHECK (action IN ('filter','warn','block')),
  is_active INTEGER NOT NULL DEFAULT 1 CHECK (is_active IN (0,1)),
  created_by_admin_id TEXT,
  updated_by_admin_id TEXT,
  created_at TEXT NOT NULL DEFAULT (strftime('%Y-%m-%dT%H:%M:%fZ','now')),
  updated_at TEXT NOT NULL DEFAULT (strftime('%Y-%m-%dT%H:%M:%fZ','now')),
  UNIQUE(lang, term_key)
);
CREATE INDEX IF NOT EXISTS idx_tgparty_sensitive_words_lang_active
  ON tgparty_sensitive_words(lang, is_active, id);
CREATE INDEX IF NOT EXISTS idx_tgparty_sensitive_words_active
  ON tgparty_sensitive_words(is_active, updated_at);
