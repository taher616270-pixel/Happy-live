import test from "node:test";
import assert from "node:assert/strict";
import { readFile } from "node:fs/promises";
import { DatabaseSync } from "node:sqlite";

const root = new URL("../", import.meta.url);
const migration = await readFile(new URL("tgparty-migrations/0004_tgparty_splash_banners.sql", root), "utf8");
const worker = await readFile(new URL("src/index.ts", root), "utf8");
const admin = await readFile(new URL("../../frontend/web/admin/index.html", root), "utf8");

test("admin console inline JavaScript parses after feature additions", () => {
  const scripts = [...admin.matchAll(/<script\\b[^>]*>([\\s\\S]*?)<\\/script>/gi)]
    .map(match => match[1])
    .filter(source => source.trim());
  assert.ok(scripts.length > 0, "expected an inline admin script");
  for (const source of scripts) assert.doesNotThrow(() => new Function(source));
});

test("TGParty splash banner schema is isolated, constrained and repeatable", () => {
  const db = new DatabaseSync(":memory:");
  try {
    db.exec(migration);
    db.exec(migration);
    const columns = db.prepare("PRAGMA table_info(tgparty_splash_banners)").all().map(row => row.name);
    for (const name of ["id", "image_url", "publish_at", "expire_days", "is_active", "is_event", "event_type", "created_by_admin_id", "updated_by_admin_id"]) {
      assert.ok(columns.includes(name), "missing " + name);
    }
    db.prepare("INSERT INTO tgparty_splash_banners (id, image_url) VALUES (?, ?)").run("banner-one", "https://images.example.test/banner.webp");
    assert.throws(() => db.prepare("INSERT INTO tgparty_splash_banners (id, image_url, expire_days) VALUES (?, ?, ?)").run("banner-two", "http://images.example.test/banner.webp", 1));
    assert.throws(() => db.prepare("INSERT INTO tgparty_splash_banners (id, image_url, expire_days) VALUES (?, ?, ?)").run("banner-three", "https://images.example.test/banner.webp", 3651));
    assert.deepEqual(db.prepare("PRAGMA foreign_key_check").all(), []);
    assert.doesNotMatch(migration, /DROP TABLE|DELETE FROM|CREATE TABLE IF NOT EXISTS (users|admin_accounts|sessions)\b/i);
  } finally {
    db.close();
  }
});

test("TGParty splash admin API authenticates and authorizes before using the isolated feature table", () => {
  const start = worker.indexOf("const tgpartySplashAdmin =");
  const end = worker.indexOf("// TGParty splash feed remains hidden", start);
  assert.ok(start >= 0 && end > start);
  const route = worker.slice(start, end);
  const auth = route.indexOf("authenticatedAdmin(request, env.DB)");
  const permission = route.indexOf('hasAdminPermission(actor, write ? "tgparty_banners.manage" : "tgparty_banners.read")');
  const principal = route.indexOf("getOrCreateTgpartyAdminPrincipal");
  assert.ok(auth >= 0 && permission > auth && principal > permission);
  assert.match(route, /if \(!env\.TGPARTY_DB\).*tgparty_database_not_configured/s);
  assert.match(route, /INSERT INTO tgparty_splash_banners/);
  assert.match(route, /UPDATE tgparty_splash_banners SET/);
  assert.match(route, /DELETE FROM tgparty_splash_banners/);
  assert.match(route, /tgparty_admin_audit_log/);
  assert.match(route, /invalid_image_url_https_required/);
  assert.match(route, /request_too_large/);
  assert.doesNotMatch(route, /request\.headers\.get\(["']x-admin-role/i);
});

test("TGParty splash public feed stays dark until Banners is ready", () => {
  const start = worker.indexOf('if (url.pathname === "/api/v1/tgparty/banners/splash"');
  const end = worker.indexOf("// TGParty WordFilter admin API.", start);
  assert.ok(start >= 0 && end > start);
  const route = worker.slice(start, end);
  assert.match(route, /isTgpartyModuleEnabled/);
  assert.match(route, /"Banners"/);
  assert.match(route, /is_active = 1/);
  assert.match(route, /publish_at IS NOT NULL/);
  assert.match(route, /datetime\(publish_at, \x27\+\x27 \|\| expire_days/);
});

test("Happy Live admin page exposes TGParty splash management without changing login", () => {
  assert.match(admin, /data-page="banners"/);
  assert.match(admin, /else if\(page==="banners"\)await tgpartySplashBannersPage\(\)/);
  assert.match(admin, /async function tgpartySplashBannersPage\(/);
  assert.match(admin, /api\("\/admin\/tgparty\/banners\/splash/);
  assert.match(admin, /data-splash-edit/);
  assert.match(admin, /data-splash-toggle/);
  assert.match(admin, /data-splash-publish/);
  assert.match(admin, /data-splash-delete/);
  assert.match(admin, /id="loginView"/);
});
