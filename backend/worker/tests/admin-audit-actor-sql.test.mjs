// Executes migration 0070 against in-memory SQLite (see
// docs/integration-status-2026-12-18.md for the deployment gate).
import test from "node:test";
import assert from "node:assert/strict";
import { readFile } from "node:fs/promises";
import { DatabaseSync } from "node:sqlite";

const root = new URL("../", import.meta.url);
const migration = await readFile(
  new URL("migrations/0070_admin_audit_actor_admin.sql", root),
  "utf8",
);

// Minimal pre-0070 schema: only the tables/columns the migration touches,
// shaped as in migrations 0001 (admin_audit_logs) and 0020 (admin_accounts).
function createDatabase() {
  const db = new DatabaseSync(":memory:");
  db.exec(`
    PRAGMA foreign_keys = ON;
    CREATE TABLE users (id TEXT PRIMARY KEY);
    CREATE TABLE admin_accounts (
      id TEXT PRIMARY KEY,
      username TEXT NOT NULL UNIQUE COLLATE NOCASE,
      display_name TEXT,
      password_hash TEXT NOT NULL,
      status TEXT NOT NULL DEFAULT 'active' CHECK(status IN ('active', 'disabled')),
      created_at TEXT NOT NULL,
      updated_at TEXT NOT NULL
    );
    CREATE TABLE admin_audit_logs (
      id TEXT PRIMARY KEY,
      actor_user_id TEXT REFERENCES users(id),
      action TEXT NOT NULL,
      target_type TEXT,
      target_id TEXT,
      details_json TEXT,
      created_at TEXT NOT NULL
    );
    INSERT INTO users (id) VALUES ('user-1');
    INSERT INTO admin_accounts (id, username, password_hash, created_at, updated_at) VALUES
      ('happy-live-primary-owner', 'owner', 'x', '2026-11-01T00:00:00.000Z', '2026-11-01T00:00:00.000Z'),
      ('admin-uuid-1', 'mod1', 'x', '2026-11-02T00:00:00.000Z', '2026-11-02T00:00:00.000Z');
  `);
  const insert = db.prepare(
    "INSERT INTO admin_audit_logs (id, actor_user_id, action, details_json, created_at) VALUES (?, ?, ?, ?, ?)",
  );
  // Panel admin recorded with adminId + adminUsername (the common shape).
  insert.run("log-by-id", null, "user.suspend",
    JSON.stringify({ adminId: "admin-uuid-1", adminUsername: "mod1" }),
    "2026-11-03T00:00:00.000Z");
  // Panel admin recorded with username only (room close/reopen shape).
  insert.run("log-by-username", null, "room.close",
    JSON.stringify({ adminUsername: "OWNER" }),
    "2026-11-03T01:00:00.000Z");
  // adminId pointing at a deleted/unknown account must stay NULL, not fail.
  insert.run("log-unknown-admin", null, "user.kick",
    JSON.stringify({ adminId: "gone-admin", adminUsername: "gone" }),
    "2026-11-03T02:00:00.000Z");
  // Malformed JSON must not abort the migration.
  insert.run("log-malformed", null, "legacy.action",
    "{not json",
    "2026-11-03T03:00:00.000Z");
  // App-user actor: actor_user_id set, no admin identity at all.
  insert.run("log-app-user", "user-1", "post_comment_report.created",
    JSON.stringify({ reason: "spam" }),
    "2026-11-03T04:00:00.000Z");
  return db;
}

function actorOf(db, id) {
  return db
    .prepare("SELECT actor_admin_id FROM admin_audit_logs WHERE id = ?")
    .get(id).actor_admin_id;
}

test("0070 adds actor_admin_id and backfills from details_json", () => {
  const db = createDatabase();
  try {
    db.exec(migration);

    const columns = db
      .prepare("PRAGMA table_info(admin_audit_logs)")
      .all()
      .map((row) => row.name);
    assert.ok(columns.includes("actor_admin_id"), "missing actor_admin_id column");

    const indexes = db
      .prepare("SELECT name FROM sqlite_master WHERE type = 'index'")
      .all()
      .map((row) => row.name);
    assert.ok(indexes.includes("idx_admin_audit_actor_admin"), "missing actor index");

    assert.equal(actorOf(db, "log-by-id"), "admin-uuid-1");
    assert.equal(actorOf(db, "log-by-username"), "happy-live-primary-owner");
    assert.equal(actorOf(db, "log-unknown-admin"), null);
    assert.equal(actorOf(db, "log-malformed"), null);
    assert.equal(actorOf(db, "log-app-user"), null);
  } finally {
    db.close();
  }
});

test("0070 keeps audit history when an admin account is deleted", () => {
  const db = createDatabase();
  try {
    db.exec(migration);
    db.prepare("DELETE FROM admin_accounts WHERE id = ?").run("admin-uuid-1");
    assert.equal(actorOf(db, "log-by-id"), null);
    const remaining = db
      .prepare("SELECT COUNT(*) AS n FROM admin_audit_logs")
      .get().n;
    assert.equal(remaining, 5);
  } finally {
    db.close();
  }
});
