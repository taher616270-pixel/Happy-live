import test from "node:test";
import assert from "node:assert/strict";
import { readFile } from "node:fs/promises";
import { DatabaseSync } from "node:sqlite";

const root = new URL("../", import.meta.url);
const worker = await readFile(new URL("src/index.ts", root), "utf8");
const store = await readFile(new URL("src/tgparty_store.ts", root), "utf8");
const migration = await readFile(new URL("tgparty-migrations/0001_tgparty_foundation.sql", root), "utf8");
const moduleSeed = await readFile(new URL("tgparty-migrations/0002_tgparty_module_registry_seed.sql", root), "utf8");
const wrangler = await readFile(new URL("wrangler.toml", root), "utf8");
const previewMigrationConfig = await readFile(new URL("wrangler.tgparty-preview-migrations.toml", root), "utf8");

test("TGParty production and Preview use distinct D1 databases and a dedicated migrations directory", () => {
  const production = wrangler.match(/\[\[d1_databases\]\]\nbinding = "TGPARTY_DB"\ndatabase_name = "tgparty-db"\ndatabase_id = "([^"]+)"\nmigrations_dir = "tgparty-migrations"/);
  const preview = wrangler.match(/\[\[previews\.d1_databases\]\]\nbinding = "TGPARTY_DB"\ndatabase_name = "tgparty-db-pnc-preview"\ndatabase_id = "([^"]+)"\nmigrations_dir = "tgparty-migrations"/);
  assert.ok(production, "production TGParty D1 binding missing");
  assert.ok(preview, "Preview TGParty D1 binding missing");
  assert.notEqual(production[1], preview[1], "production and Preview must not share a D1 database");
  assert.match(previewMigrationConfig, /database_name = "tgparty-db-pnc-preview"/);
  assert.match(previewMigrationConfig, /database_id = "492e356d-f5c5-4380-8da5-b146ae442481"/);
  assert.match(previewMigrationConfig, /migrations_dir = "tgparty-migrations"/);
});

test("foundation migration creates only isolated TGParty-owned tables and is idempotent", () => {
  const db = new DatabaseSync(":memory:");
  try {
    db.exec(migration);
    db.exec(migration);
    const tables = db.prepare("SELECT name FROM sqlite_master WHERE type='table' AND name LIKE 'tgparty_%' ORDER BY name").all().map(row => row.name);
    assert.equal(tables.length, 10);
    for (const table of [
      "tgparty_identity_links",
      "tgparty_feature_settings",
      "tgparty_admin_principals",
      "tgparty_admin_roles",
      "tgparty_admin_permissions",
      "tgparty_admin_principal_roles",
      "tgparty_admin_role_permissions",
      "tgparty_admin_audit_log",
      "tgparty_idempotency_keys",
      "tgparty_module_registry"
    ]) assert.ok(tables.includes(table), "missing " + table);
    assert.doesNotMatch(migration, /DROP TABLE|CREATE TABLE IF NOT EXISTS (users|sessions|personal_access_tokens|admin_users)\b/i);
    assert.deepEqual(db.prepare("PRAGMA foreign_key_check").all(), []);
  } finally {
    db.close();
  }
});

test("all 22 TGParty modules are registered disabled until each port is ready", () => {
  const db = new DatabaseSync(":memory:");
  try {
    db.exec(migration);
    db.exec(moduleSeed);
    const row = db.prepare("SELECT COUNT(*) AS total, SUM(enabled) AS enabled, SUM(CASE WHEN rollout_state='not_started' THEN 1 ELSE 0 END) AS not_started FROM tgparty_module_registry").get();
    assert.equal(row.total, 22);
    assert.equal(row.enabled, 0);
    assert.equal(row.not_started, 22);
  } finally {
    db.close();
  }
});

test("TGParty bootstrap authenticates with Happy Live before touching the isolated database", () => {
  const start = worker.indexOf('if (url.pathname === "/api/v1/tgparty/bootstrap")');
  const end = worker.indexOf('if (url.pathname === "/api/v1/game/chicken-road/health"', start);
  assert.ok(start >= 0 && end > start, "bootstrap route not found");
  const route = worker.slice(start, end);
  const auth = route.indexOf("authenticatedUser(request, env.DB)");
  const storeCreation = route.indexOf("createTgpartyStore(env.TGPARTY_DB)");
  assert.ok(auth >= 0 && storeCreation > auth, "identity must be verified before TGParty D1 access");
  assert.match(route, /if \(!env\.TGPARTY_DB\).*tgparty_database_not_configured/s);
  assert.match(route, /tgparty_identity_link_not_active/);
  assert.doesNotMatch(route, /request\.json\(|searchParams|get\(["']user_id/);
  assert.doesNotMatch(route, /env\.DB\s*\|\|\s*env\.TGPARTY_DB|env\.TGPARTY_DB\s*\|\|\s*env\.DB/);
});

test("identity store uses the canonical Happy Live ID and never handles auth secrets", () => {
  assert.match(store, /happy_live_user_id = \?/);
  assert.match(store, /INSERT OR IGNORE INTO tgparty_identity_links/);
  assert.match(store, /row\.status !== "active"/);
  assert.match(store, /WHERE id = \? AND status = 'active'/);
  const implementation = store.replace(/\/\*[\s\S]*?\*\/|\/\/.*$/gm, "");
  assert.doesNotMatch(implementation, /password|bearer|session_token|personal_access_tokens/i);
});
