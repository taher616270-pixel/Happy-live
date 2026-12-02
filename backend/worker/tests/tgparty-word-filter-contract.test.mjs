import test from "node:test";
import assert from "node:assert/strict";
import { readFile } from "node:fs/promises";
import { DatabaseSync } from "node:sqlite";

const root = new URL("../", import.meta.url);
const migration = await readFile(new URL("tgparty-migrations/0003_word_filter.sql", root), "utf8");
const worker = await readFile(new URL("src/index.ts", root), "utf8");
const store = await readFile(new URL("src/tgparty_store.ts", root), "utf8");
const admin = await readFile(new URL("../../frontend/web/admin/index.html", root), "utf8");

test("TGParty WordFilter schema is isolated, constrained, indexed and idempotent", () => {
  const db = new DatabaseSync(":memory:");
  try {
    db.exec(migration);
    db.exec(migration);
    const columns = db.prepare("PRAGMA table_info(tgparty_sensitive_words)").all().map(row => row.name);
    for (const name of ["id", "lang", "term", "term_key", "replacement", "severity", "action", "is_active", "created_by_admin_id", "updated_by_admin_id"]) {
      assert.ok(columns.includes(name), "missing " + name);
    }
    db.prepare("INSERT INTO tgparty_sensitive_words (id, lang, term, term_key) VALUES (?, ?, ?, ?)").run("one", "en", "sample", "sample");
    assert.throws(() => db.prepare("INSERT INTO tgparty_sensitive_words (id, lang, term, term_key) VALUES (?, ?, ?, ?)").run("two", "en", "SAMPLE", "sample"));
    assert.deepEqual(db.prepare("PRAGMA foreign_key_check").all(), []);
    assert.doesNotMatch(migration, /DROP TABLE|DELETE FROM|CREATE TABLE IF NOT EXISTS (users|admin_accounts|sessions)\\b/i);
  } finally {
    db.close();
  }
});

test("WordFilter admin endpoints authenticate and authorize before feature-table operations", () => {
  const start = worker.indexOf("const tgpartyWordFilterAdmin =");
  const end = worker.indexOf("// Public active list for app-side checks.", start);
  assert.ok(start >= 0 && end > start);
  const route = worker.slice(start, end);
  const auth = route.indexOf("authenticatedAdmin(request, env.DB)");
  const permission = route.indexOf('hasAdminPermission(actor, write ? "word_filter.manage" : "word_filter.read")');
  const principal = route.indexOf("getOrCreateTgpartyAdminPrincipal");
  assert.ok(auth >= 0 && permission > auth && principal > permission);
  assert.match(route, /if \(!env\.TGPARTY_DB\).*tgparty_database_not_configured/s);
  assert.match(route, /INSERT OR IGNORE INTO tgparty_sensitive_words/);
  assert.match(route, /UPDATE tgparty_sensitive_words SET/);
  assert.match(route, /DELETE FROM tgparty_sensitive_words/);
  assert.match(route, /tgparty_admin_audit_log/);
  assert.match(route, /too_many_terms/);
  assert.match(route, /maskedTerm/);
  assert.doesNotMatch(route, /request\.headers\.get\(["']x-admin-role/i);
});

test("WordFilter middleware mirrors declared text routes and fails closed", () => {
  for (const marker of [
    "function tgpartyTextFieldsForRequest",
    'apiPath === "/profile" || apiPath === "/profile/update"',
    'apiPath === "/auth/email/register"',
    'apiPath === "/live/streams"',
    'apiPath === "/moment"',
    'apiPath === "/rooms"',
    "send-private-comment",
    "normalizeTgpartyModerationText",
    "wordFilterResponse = await enforceTgpartyWordFilter",
    "word_filter_temporarily_unavailable",
    "word_filter.banned_word"
  ]) assert.ok(worker.includes(marker), "missing middleware contract: " + marker);
  assert.ok(!worker.includes('api/chat/*" => ["message"]'), "source does not filter room chat");
});

test("public WordFilter feed remains unavailable until the module rollout is ready and supports ETag", () => {
  const start = worker.indexOf('if (url.pathname === "/api/v1/tgparty/bad-words"');
  const end = worker.indexOf("// TGParty identity bootstrap.", start);
  assert.ok(start >= 0 && end > start);
  const route = worker.slice(start, end);
  assert.match(route, /isTgpartyModuleEnabled/);
  assert.match(route, /"WordFilter"/);
  assert.match(route, /If-None-Match/);
  assert.match(route, /ETag/);
  assert.match(route, /WHERE is_active = 1/);
});

test("Happy Live admin page exposes WordFilter without replacing its existing login", () => {
  assert.match(admin, /data-page="tgparty-word-filter"/);
  assert.match(admin, /async function tgpartyWordFilterPage\(/);
  assert.match(admin, /api\("\/admin\/tgparty\/word-filter/);
  assert.match(admin, /data-wf-edit/);
  assert.match(admin, /data-wf-toggle/);
  assert.match(admin, /data-wf-delete/);
  assert.match(admin, /id="loginView"/);
});

test("TGParty admin audit principal maps only an already-authenticated external admin ID", () => {
  assert.match(store, /getOrCreateTgpartyAdminPrincipal/);
  assert.match(store, /external_admin_id/);
  assert.match(store, /row\.status !== "active"/);
  assert.doesNotMatch(store, /password_hash|session_token|bearer_token/i);
});
