// Executes migration 0071 against in-memory SQLite (see
// docs/chat-web-adaptation.md for the deployment gate).
import test from "node:test";
import assert from "node:assert/strict";
import { readFile } from "node:fs/promises";
import { DatabaseSync } from "node:sqlite";

const root = new URL("../", import.meta.url);
const migration = await readFile(
  new URL("migrations/0071_chat_foundation.sql", root),
  "utf8",
);

// Pre-0071 schema, shaped as in migrations 0044 (messaging) and 0020 (admins).
function createDatabase() {
  const db = new DatabaseSync(":memory:");
  db.exec(`
    PRAGMA foreign_keys = ON;
    CREATE TABLE users (id TEXT PRIMARY KEY);
    CREATE TABLE admin_accounts (id TEXT PRIMARY KEY, username TEXT NOT NULL UNIQUE);
    CREATE TABLE conversations (
      id TEXT PRIMARY KEY,
      kind TEXT NOT NULL CHECK (kind IN ('direct', 'group')),
      title TEXT,
      created_by TEXT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
      direct_key TEXT UNIQUE,
      created_at TEXT NOT NULL,
      updated_at TEXT NOT NULL
    );
    CREATE TABLE conversation_members (
      conversation_id TEXT NOT NULL REFERENCES conversations(id) ON DELETE CASCADE,
      user_id TEXT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
      role TEXT NOT NULL DEFAULT 'member' CHECK (role IN ('owner', 'admin', 'member')),
      joined_at TEXT NOT NULL,
      last_read_at TEXT,
      muted INTEGER NOT NULL DEFAULT 0 CHECK (muted IN (0, 1)),
      PRIMARY KEY (conversation_id, user_id)
    );
    CREATE TABLE private_messages (
      id TEXT PRIMARY KEY,
      conversation_id TEXT NOT NULL REFERENCES conversations(id) ON DELETE CASCADE,
      sender_id TEXT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
      content TEXT NOT NULL CHECK (length(content) BETWEEN 1 AND 2000),
      created_at TEXT NOT NULL,
      edited_at TEXT,
      deleted_at TEXT
    );
    INSERT INTO users (id) VALUES ('user-a'), ('user-b');
    INSERT INTO conversations (id, kind, created_by, direct_key, created_at, updated_at)
      VALUES ('conv-1', 'direct', 'user-a', 'user-a:user-b', '2026-12-01T00:00:00.000Z', '2026-12-01T00:00:00.000Z');
    INSERT INTO conversation_members (conversation_id, user_id, joined_at) VALUES
      ('conv-1', 'user-a', '2026-12-01T00:00:00.000Z'),
      ('conv-1', 'user-b', '2026-12-01T00:00:00.000Z');
    INSERT INTO private_messages (id, conversation_id, sender_id, content, created_at) VALUES
      ('msg-2', 'conv-1', 'user-b', 'second', '2026-12-01T00:01:00.000Z'),
      ('msg-1', 'conv-1', 'user-a', 'first', '2026-12-01T00:00:30.000Z');
  `);
  return db;
}

test("0071 backfills gapless server_seq and next_seq", () => {
  const db = createDatabase();
  try {
    db.exec(migration);
    const rows = db
      .prepare("SELECT id, kind, server_seq FROM private_messages ORDER BY server_seq")
      .all();
    assert.deepEqual(
      rows.map((r) => [r.id, r.kind, r.server_seq]),
      [["msg-1", "text", 1], ["msg-2", "text", 2]],
    );
    assert.equal(
      db.prepare("SELECT next_seq FROM conversations WHERE id = 'conv-1'").get().next_seq,
      3,
    );
  } finally {
    db.close();
  }
});

test("0071 enforces client_key idempotency and media shape", () => {
  const db = createDatabase();
  try {
    db.exec(migration);
    const insert = db.prepare(
      `INSERT INTO private_messages
         (id, conversation_id, sender_id, kind, content, media_url, client_key, server_seq, created_at)
       VALUES (?, 'conv-1', 'user-a', ?, ?, ?, ?, ?, '2026-12-02T00:00:00.000Z')`,
    );
    insert.run("msg-3", "text", "hello", null, "client-1", 3);
    assert.throws(() => insert.run("msg-4", "text", "retry", null, "client-1", 4));
    // Image messages carry media_url and may have no text content.
    insert.run("msg-5", "image", null, "https://example.com/a.jpg", "client-2", 4);
    // Text messages still require content.
    assert.throws(() => insert.run("msg-6", "text", null, null, "client-3", 5));
  } finally {
    db.close();
  }
});

test("0071 creates reactions, deletions, reports and seeded settings", () => {
  const db = createDatabase();
  try {
    db.exec(migration);
    db.prepare(
      "INSERT INTO private_message_reactions (message_id, user_id, emoji, created_at) VALUES ('msg-1', 'user-b', '❤️', '2026-12-02T00:00:00.000Z')",
    ).run();
    db.prepare(
      "INSERT INTO private_message_deletions (message_id, user_id, created_at) VALUES ('msg-1', 'user-b', '2026-12-02T00:00:00.000Z')",
    ).run();
    // Delete-for-me hides only via the deletions row; the message remains.
    assert.equal(
      db.prepare("SELECT COUNT(*) AS n FROM private_messages WHERE id = 'msg-1'").get().n,
      1,
    );
    const settings = db.prepare("SELECT key, value FROM chat_settings").all();
    assert.ok(settings.length >= 13);
    assert.equal(
      settings.find((s) => s.key === "general.edit_window_minutes").value,
      "15",
    );
    assert.equal(
      settings.find((s) => s.key === "media.link_preview_enabled").value,
      "0",
    );
  } finally {
    db.close();
  }
});
