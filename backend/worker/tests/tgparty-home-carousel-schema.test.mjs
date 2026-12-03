import test from "node:test";
import assert from "node:assert/strict";
import { readFile } from "node:fs/promises";
import { DatabaseSync } from "node:sqlite";

const migration = await readFile(new URL("../tgparty-migrations/0005_tgparty_home_carousel_foundation.sql", import.meta.url), "utf8");

test("TGParty carousel foundation is repeatable, isolated and constrained", () => {
  const db = new DatabaseSync(":memory:");
  try {
    db.exec("PRAGMA foreign_keys = ON");
    db.exec(migration);
    db.exec(migration);
    const tables = db.prepare("SELECT name FROM sqlite_master WHERE type='table' AND name LIKE 'tgparty_%' ORDER BY name").all().map(x => x.name);
    assert.deepEqual(tables, ["tgparty_banner_countries", "tgparty_home_carousel_displays", "tgparty_home_carousels"]);
    assert.doesNotMatch(migration, /CREATE TABLE\s+(users|admin_accounts|sessions|wallets)\b/i);
    db.prepare("INSERT INTO tgparty_home_carousels (id,image_url) VALUES (?,?)").run("carousel-1","https://cdn.example.test/banner.webp");
    db.prepare("INSERT INTO tgparty_home_carousel_displays (id,home_carousel_id,display_type) VALUES (?,?,?)").run("display-1","carousel-1","discover");
    db.prepare("INSERT INTO tgparty_banner_countries (id,home_carousel_id,country_id) VALUES (?,?,?)").run("country-1","carousel-1","country-1");
    assert.throws(() => db.prepare("INSERT INTO tgparty_home_carousels (id,image_url) VALUES (?,?)").run("bad-url","http://cdn.example.test/banner.webp"));
    assert.throws(() => db.prepare("INSERT INTO tgparty_home_carousel_displays (id,home_carousel_id,display_type) VALUES (?,?,?)").run("bad-placement","carousel-1","room"));
    assert.throws(() => db.prepare("INSERT INTO tgparty_home_carousel_displays (id,home_carousel_id,display_type) VALUES (?,?,?)").run("orphan","missing-carousel","discover"));
    assert.throws(() => db.prepare("INSERT INTO tgparty_banner_countries (id,home_carousel_id,country_id) VALUES (?,?,?)").run("duplicate","carousel-1","country-1"));
    assert.deepEqual(db.prepare("PRAGMA foreign_key_check").all(), []);
    db.prepare("DELETE FROM tgparty_home_carousels WHERE id=?").run("carousel-1");
    assert.equal(db.prepare("SELECT COUNT(*) AS n FROM tgparty_home_carousel_displays").get().n, 0);
    assert.equal(db.prepare("SELECT COUNT(*) AS n FROM tgparty_banner_countries").get().n, 0);
  } finally {
    db.close();
  }
});

test("TGParty carousel admin API uses Happy Live admin auth, isolated D1 and blocks incomplete destructive paths", async () => {
  const worker = await readFile(new URL("../src/index.ts", import.meta.url), "utf8");
  const start = worker.indexOf("const tgpartyCarouselAdmin =");
  const end = worker.indexOf("// TGParty splash feed remains hidden", start);
  assert.ok(start >= 0 && end > start);
  const route = worker.slice(start, end);
  const auth = route.indexOf("authenticatedAdmin(request, env.DB)");
  const permission = route.indexOf('hasAdminPermission(actor, write ? "tgparty_banners.manage" : "tgparty_banners.read")');
  const identity = route.indexOf("getOrCreateTgpartyAdminPrincipal");
  assert.ok(auth >= 0 && permission > auth && identity > permission);
  assert.match(route, /env\.TGPARTY_DB/);
  assert.match(route, /INSERT INTO tgparty_home_carousels/);
  assert.match(route, /UPDATE tgparty_home_carousels SET/);
  assert.match(route, /INSERT INTO tgparty_home_carousel_displays/);
  assert.match(route, /DELETE FROM tgparty_home_carousel_displays WHERE home_carousel_id/);
  assert.match(route, /carousel_delete_blocked_until_paid_request_protection_is_ported/);
  assert.match(route, /invalid_or_unavailable_placement/);
  assert.doesNotMatch(route, /request\.headers\.get\(["']x-admin-role/i);
});
