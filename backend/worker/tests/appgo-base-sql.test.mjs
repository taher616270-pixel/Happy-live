// Executes migration 0075 (App Go base) against in-memory SQLite and checks
// the seed data the panel/app rely on.
import test from "node:test";
import assert from "node:assert/strict";
import { readFile } from "node:fs/promises";
import { DatabaseSync } from "node:sqlite";

const root = new URL("../", import.meta.url);
const migration = await readFile(
  new URL("migrations/0075_appgo_base.sql", root),
  "utf8",
);
const apiSource = await readFile(new URL("src/appgo_api.ts", root), "utf8");
const indexSource = await readFile(new URL("src/index.ts", root), "utf8");

function createDatabase() {
  const db = new DatabaseSync(":memory:");
  db.exec(`
    PRAGMA foreign_keys = ON;
    CREATE TABLE users (id TEXT PRIMARY KEY, email TEXT, status TEXT NOT NULL DEFAULT 'active');
    INSERT INTO users (id, email) VALUES ('u1', 'a@example.com');
  `);
  db.exec(migration);
  return db;
}

test("0075 creates App Go tables with ar/en seeds", () => {
  const db = createDatabase();
  const langs = db.prepare("SELECT code, direction, is_default FROM app_languages ORDER BY sort_order").all();
  assert.deepEqual(langs.map((l) => l.code), ["ar", "en"]);
  assert.equal(langs[0].direction, "rtl");
  assert.equal(langs[0].is_default, 1);
  const tr = db.prepare("SELECT COUNT(*) AS n FROM app_translations").get();
  assert.ok(tr.n >= 20);
  const pages = db.prepare("SELECT slug FROM app_pages ORDER BY slug").all();
  assert.deepEqual(pages.map((p) => p.slug), ["about", "privacy", "terms"]);
  const roles = db.prepare("SELECT name FROM app_roles WHERE is_system = 1 ORDER BY name").all();
  assert.deepEqual(roles.map((r) => r.name), ["admin", "moderator", "owner"]);
});

test("0075 preference/notification/ticket flow rows insert cleanly", () => {
  const db = createDatabase();
  db.prepare("INSERT INTO user_preferences (user_id, language, theme) VALUES ('u1', 'en', 'dark')").run();
  db.prepare("INSERT INTO app_notifications (id, title, audience) VALUES ('n1', 'مرحبًا', 'all')").run();
  db.prepare("INSERT INTO notification_reads (user_id, notification_id) VALUES ('u1', 'n1')").run();
  db.prepare("INSERT INTO support_tickets (id, user_id, kind, message) VALUES ('t1', 'u1', 'feedback', 'جميل')").run();
  db.prepare("INSERT INTO account_deletion_requests (id, user_id, reason) VALUES ('d1', 'u1', 'سبب')").run();
  db.prepare("INSERT INTO user_ban_records (id, user_id, reason) VALUES ('b1', 'u1', 'مخالفة')").run();
  const pref = db.prepare("SELECT theme FROM user_preferences WHERE user_id = 'u1'").get();
  assert.equal(pref.theme, "dark");
  assert.throws(() =>
    db.prepare("INSERT INTO user_preferences (user_id, theme) VALUES ('u1', 'blue')").run());
});

test("appgo API is wired into the worker entry", () => {
  assert.match(indexSource, /handleAppGoApi/);
  for (const route of [
    "/api/v1/app/languages",
    "/api/v1/me/preferences",
    "/api/v1/me/notifications",
    "/api/v1/me/delete-account",
    "/api/v1/admin/appgo/",
  ]) {
    assert.ok(apiSource.includes(route), `missing route ${route}`);
  }
});
