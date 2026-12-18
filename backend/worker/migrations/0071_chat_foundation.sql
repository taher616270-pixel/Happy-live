-- Chat foundation for the web track, rebuilt from the chat 1.21.52 feature
-- semantics (see docs/chat-web-adaptation.md). Adds gapless per-conversation
-- server_seq, client_key idempotency, reply/edit/delete-for-all, reactions,
-- delete-for-me, pin/clear/read-seq member state, chat reports with message
-- snapshots, and panel-managed chat settings.
--
-- Deployment gate: apply ONCE, before deploying Worker code that reads or
-- writes the new columns. Rebuilding private_messages is not re-runnable;
-- do not add this file to repeated deploy steps unguarded. Back up
-- production D1 first. Existing messages keep their ids/content and receive
-- server_seq in (created_at, id) order per conversation.

PRAGMA foreign_keys = OFF;

ALTER TABLE conversations ADD COLUMN next_seq INTEGER NOT NULL DEFAULT 1;
ALTER TABLE conversation_members ADD COLUMN pinned_at TEXT;
ALTER TABLE conversation_members ADD COLUMN cleared_seq INTEGER NOT NULL DEFAULT 0;
ALTER TABLE conversation_members ADD COLUMN last_read_seq INTEGER NOT NULL DEFAULT 0;

CREATE TABLE private_messages_new (
  id TEXT PRIMARY KEY,
  conversation_id TEXT NOT NULL REFERENCES conversations(id) ON DELETE CASCADE,
  sender_id TEXT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
  kind TEXT NOT NULL DEFAULT 'text' CHECK (kind IN ('text', 'image', 'video', 'audio', 'file', 'card')),
  content TEXT CHECK (content IS NULL OR length(content) BETWEEN 1 AND 2000),
  media_url TEXT,
  media_meta_json TEXT,
  client_key TEXT,
  server_seq INTEGER NOT NULL,
  reply_to_id TEXT REFERENCES private_messages_new(id) ON DELETE SET NULL,
  created_at TEXT NOT NULL,
  edited_at TEXT,
  deleted_at TEXT,
  deleted_for_all_at TEXT,
  CHECK (kind = 'text' AND content IS NOT NULL OR kind <> 'text' AND media_url IS NOT NULL)
);

INSERT INTO private_messages_new (
  id, conversation_id, sender_id, kind, content, server_seq, created_at, edited_at, deleted_at
)
SELECT
  id, conversation_id, sender_id, 'text', content,
  ROW_NUMBER() OVER (PARTITION BY conversation_id ORDER BY created_at, id),
  created_at, edited_at, deleted_at
FROM private_messages;

UPDATE conversations
SET next_seq = COALESCE(
  (SELECT MAX(server_seq) + 1 FROM private_messages_new WHERE conversation_id = conversations.id),
  1
);

DROP TABLE private_messages;
ALTER TABLE private_messages_new RENAME TO private_messages;

CREATE UNIQUE INDEX idx_private_messages_seq
  ON private_messages(conversation_id, server_seq);
CREATE UNIQUE INDEX idx_private_messages_client_key
  ON private_messages(sender_id, client_key) WHERE client_key IS NOT NULL;
CREATE INDEX idx_private_messages_conversation
  ON private_messages(conversation_id, created_at DESC);
CREATE INDEX idx_private_messages_sender
  ON private_messages(sender_id, created_at DESC);

CREATE TABLE IF NOT EXISTS private_message_reactions (
  message_id TEXT NOT NULL REFERENCES private_messages(id) ON DELETE CASCADE,
  user_id TEXT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
  emoji TEXT NOT NULL CHECK (length(emoji) BETWEEN 1 AND 16),
  created_at TEXT NOT NULL,
  PRIMARY KEY (message_id, user_id, emoji)
);

CREATE TABLE IF NOT EXISTS private_message_deletions (
  message_id TEXT NOT NULL REFERENCES private_messages(id) ON DELETE CASCADE,
  user_id TEXT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
  created_at TEXT NOT NULL,
  PRIMARY KEY (message_id, user_id)
);

CREATE TABLE IF NOT EXISTS chat_reports (
  id TEXT PRIMARY KEY,
  reporter_id TEXT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
  reported_user_id TEXT REFERENCES users(id) ON DELETE SET NULL,
  conversation_id TEXT REFERENCES conversations(id) ON DELETE SET NULL,
  reason TEXT NOT NULL CHECK (length(reason) BETWEEN 1 AND 500),
  status TEXT NOT NULL DEFAULT 'open' CHECK (status IN ('open', 'reviewed', 'dismissed', 'actioned')),
  reviewed_by_admin_id TEXT REFERENCES admin_accounts(id) ON DELETE SET NULL,
  reviewed_at TEXT,
  created_at TEXT NOT NULL
);
CREATE INDEX IF NOT EXISTS idx_chat_reports_status ON chat_reports(status, created_at DESC);

-- Snapshot of reported messages, so admin review does not need (or get)
-- general access to private conversations.
CREATE TABLE IF NOT EXISTS chat_report_messages (
  report_id TEXT NOT NULL REFERENCES chat_reports(id) ON DELETE CASCADE,
  message_id TEXT NOT NULL,
  sender_id TEXT NOT NULL,
  kind TEXT NOT NULL,
  content TEXT,
  media_url TEXT,
  server_seq INTEGER NOT NULL,
  created_at TEXT NOT NULL,
  PRIMARY KEY (report_id, message_id)
);

-- Panel-managed chat settings (general / media / contact tabs).
CREATE TABLE IF NOT EXISTS chat_settings (
  key TEXT PRIMARY KEY,
  value TEXT NOT NULL,
  updated_at TEXT NOT NULL,
  updated_by_admin_id TEXT REFERENCES admin_accounts(id) ON DELETE SET NULL
);

INSERT OR IGNORE INTO chat_settings (key, value, updated_at) VALUES
  ('general.max_message_stranger', '5', '2026-12-18T00:00:00.000Z'),
  ('general.edit_window_minutes', '15', '2026-12-18T00:00:00.000Z'),
  ('general.chat_pin_limit', '5', '2026-12-18T00:00:00.000Z'),
  ('general.forward_per_minute', '20', '2026-12-18T00:00:00.000Z'),
  ('media.image_enabled', '1', '2026-12-18T00:00:00.000Z'),
  ('media.video_enabled', '0', '2026-12-18T00:00:00.000Z'),
  ('media.audio_enabled', '0', '2026-12-18T00:00:00.000Z'),
  ('media.file_enabled', '0', '2026-12-18T00:00:00.000Z'),
  ('media.max_file_mb', '10', '2026-12-18T00:00:00.000Z'),
  ('media.max_video_mb', '50', '2026-12-18T00:00:00.000Z'),
  ('media.link_preview_enabled', '0', '2026-12-18T00:00:00.000Z'),
  ('contact.support_name', '', '2026-12-18T00:00:00.000Z'),
  ('contact.support_avatar_url', '', '2026-12-18T00:00:00.000Z');

PRAGMA foreign_keys = ON;
