import test from "node:test";
import assert from "node:assert/strict";
import { readFile } from "node:fs/promises";
import { DatabaseSync } from "node:sqlite";

const panelApi = await readFile(new URL("../src/admin_panel_api.ts", import.meta.url), "utf8");
const worker = await readFile(new URL("../src/index.ts", import.meta.url), "utf8");
const migration = await readFile(new URL("../migrations/0076_admin_panel_collections.sql", import.meta.url), "utf8");
const adminHtml = await readFile(new URL("../../../frontend/web/admin/index.html", import.meta.url), "utf8");
const adminJs = await readFile(new URL("../../../frontend/web/admin/panel.js", import.meta.url), "utf8");
const adminCss = await readFile(new URL("../../../frontend/web/admin/panel.css", import.meta.url), "utf8");

test("panel collections API is registered and admin-gated", () => {
  assert.match(worker, /handleAdminPanelApi/);
  assert.match(panelApi, /\/api\/v1\/admin\/panel\//);
  assert.match(panelApi, /authenticatedAdmin/);
  assert.match(panelApi, /dashboard\.read/);
  assert.match(panelApi, /actor\.role === "owner" \|\| actor\.role === "admin"/);
  assert.match(panelApi, /unknown_collection/);
  assert.match(panelApi, /panel_migration_pending/);
});

test("every source-panel domain without a Worker API has a real collection", () => {
  for (const name of [
    "agencies", "agency_members", "agency_hosts", "agency_requests",
    "agency_withdrawals", "agency_salaries", "agency_settings",
    "checkin_rewards", "checkin_records",
    "events", "event_rewards",
    "vip_plans", "vip_subscriptions",
    "diamond_ledger",
    "support_categories", "ranking_frames", "ranking_settings",
"room_categories", "room_targets", "room_bom",
    "device_bans",
    "app_features", "developer_keys"
  ]) {
    assert.match(panelApi, new RegExp('"' + name + '"'), name + " in API allowlist");
    assert.match(migration, new RegExp("\\('" + name + "'"), name + " seeded in registry");
  }
});

test("old word_filter collection is gone (word-filter 1.1.10 has its own table)", () => {
  assert.doesNotMatch(panelApi, /"word_filter"/);
  assert.doesNotMatch(adminJs, /\["word_filter"/);
});

test("old splash collection is gone (banners_splash has its own tables)", () => {
  assert.doesNotMatch(panelApi, /splash_banners/);
  assert.doesNotMatch(adminJs, /splash_banners|exploreBannersPage/);
  assert.doesNotMatch(adminHtml, /data-page="explore-banners"|data-page="splash"/);
});

test("old theme packages collection is gone (themes have their own API)", () => {
  assert.doesNotMatch(panelApi, /theme_packages/);
  assert.doesNotMatch(adminJs, /theme-packages/);
  assert.doesNotMatch(adminHtml, /theme-packages/);
});

test("migration 0076 is idempotent and stores real records only", () => {
  const db = new DatabaseSync(":memory:");
  try {
    db.exec(migration);
    db.exec(migration);
    const collections = db.prepare("SELECT COUNT(*) AS n FROM panel_collections").get();
    assert.equal(collections.n, 42);
    const records = db.prepare("SELECT COUNT(*) AS n FROM panel_records").get();
    assert.equal(records.n, 0, "collections start empty, no fake seed data");
    db.prepare(
      "INSERT INTO panel_records (id, collection, data_json, status) VALUES ('r1', 'agencies', '{\"name\":\"A\"}', 'active')"
    ).run();
    assert.equal(db.prepare("SELECT COUNT(*) AS n FROM panel_records").get().n, 1);
    assert.throws(() => db.prepare(
      "INSERT INTO panel_records (id, collection, data_json, status) VALUES ('r2', 'agencies', '{}', 'bogus')"
    ).run());
  } finally {
    db.close();
  }
});

test("web panel is the source design: skin-black-light shell, full menu, no placeholder", () => {
  assert.match(adminHtml, /skin-black-light sidebar-mini/);
  assert.match(adminHtml, /لوحة إدارة Happy Live/);
  assert.match(adminCss, /--sidebar-w:256px/);
  assert.match(adminCss, /--header-h:60px/);
  assert.match(adminCss, /panel-shell\.css/);
  assert.match(adminCss, /engine-skin\.css/);
  for (const page of [
    "overview", "users", "notifications", "admin-accounts", "roles", "audit",
    "app-settings", "third-party", "languages", "pages", "app-features",
    "default-screen", "account", "developers", "agencies", "home_carousels",
    "banners", "country-banner-requests", "home-carousel-settings", "chat-stats", "checkin-rewards", "emojis", "events", "gifts",
    "levels", "rooms", "store", "posts", "user-music", "emoji-categories", "charging-packages",
    "support-tickets", "ranking-frames", "themes", "room-categories",
    "wallet", "account-switch-settings", "word-filter",
    "pk", "cannon", "games", "mic-style", "host-level", "badges", "medals",
    "regions", "moderators", "wallets"
  ]) {
    assert.match(adminHtml, new RegExp('data-page="' + page + '"'), page + " in menu");
  }
  assert.doesNotMatch(adminHtml + adminJs, /قريبًا|placeholder section/i);
  assert.doesNotMatch(adminHtml, /appgo_admin\.js|chat_admin\.js|sections_admin\.js/);
});

test("panel screens call real APIs, including the generic collections CRUD", () => {
  for (const path of [
    "/admin/overview", "/admin/users", "/admin/rooms", "/admin/gifts/catalog",
    "/admin/wallets", "/admin/chat/pusher", "/admin/levels/stats",
    "/admin/mall/wares", "/admin/appgo/languages", "/admin/sections/posts",
    "/admin/panel/"
  ]) {
    assert.ok(adminJs.includes(path), path + " used by panel.js");
  }
});

test("old music/emoji/device-account collections are gone (packages have their own APIs)", () => {
  for (const gone of ["emoji_packs", "music_tracks", "music_categories", "device_accounts"]) {
    assert.doesNotMatch(panelApi, new RegExp('"' + gone + '"'), gone + " out of API allowlist");
  }
  assert.doesNotMatch(adminJs, /emoji-packs|music-tracks|music-categories|device-accounts/);
  assert.doesNotMatch(adminHtml, /emoji-packs|music-tracks|music-categories|device-accounts/);
  assert.match(adminHtml, /data-page="user-music"/);
  assert.match(adminHtml, /data-page="emoji-categories"/);
  assert.match(adminHtml, /data-page="account-switch-settings"/);
});
