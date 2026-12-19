import test from "node:test";
import assert from "node:assert/strict";
import { readFile } from "node:fs/promises";
import { DatabaseSync } from "node:sqlite";

// Batch 4: word-filter 1.1.10, rewards 1.4.3, live 1.0.112,
// gifts 1.3.11 completion. Migrations are files only here; nothing in
// this test touches D1 or GitHub.

const read = (rel) => readFile(new URL(rel, import.meta.url), "utf8");
const wf = await read("../src/word_filter_rewards_api.ts");
const lg = await read("../src/live_gifts_api.ts");
const worker = await read("../src/index.ts");
const panelApi = await read("../src/admin_panel_api.ts");
const mig89 = await read("../migrations/0089_word_filter_rewards.sql");
const mig90 = await read("../migrations/0090_live_gifts.sql");
const panelJs = await read("../../../frontend/web/admin/panel.js");
const panelHtml = await read("../../../frontend/web/admin/index.html");
const liveDart = await read("../../../frontend/lib/live/live_page.dart");
const wfDart = await read("../../../frontend/lib/word_filter/word_filter.dart");
const sheetDart = await read("../../../frontend/lib/widgets/room_gift_sheet.dart");
const mainDart = await read("../../../frontend/lib/main.dart");

test("worker registers both batch-4 handlers and the word gate", () => {
  assert.match(worker, /handleWordFilterRewardsApi/);
  assert.match(worker, /handleLiveGiftsApi/);
  assert.match(worker, /rejectBannedWords/);
  assert.match(worker, /agoraToken/);
});

test("word filter: public list, 422 gate, panel screen, old collection gone", () => {
  for (const route of ["/api/v1/bad-words", "/api/v1/admin/sensitive-words"])
    assert.ok(wf.includes(route), route);
  assert.match(wf, /word_filter\.banned_word/);
  assert.match(wf, /422/);
  assert.match(wf, /If-None-Match/);
  assert.match(wf, /Script=Han/);
  assert.match(wf, /تحتوي رسالتك على كلمة غير مسموحة/);
  assert.doesNotMatch(panelApi, /"word_filter"/);
  assert.doesNotMatch(panelJs, /\["word_filter"/);
  assert.match(panelJs, /sensitiveWordsPage/);
  assert.match(panelJs, /إظهار الكلمات/);
  assert.match(panelJs, /لا توجد كلمات في هذه القائمة بعد/);
  assert.match(wfDart, /bad-words/);
  assert.match(wfDart, /لم تُرسل رسالتك/);
});

test("rewards engine: fail-closed surfaces, excludes coins, one key pays once", () => {
  assert.match(wf, /admin_package.*excludes: \["coins"\]/s);
  assert.match(wf, /agency_position.*excludes: \["coins"\]/s);
  assert.match(wf, /country_region.*excludes: \["coins"\]/s);
  assert.match(wf, /reward_surface_unknown/);
  assert.match(wf, /1_000_000_000_000/);
  assert.match(wf, /reward_grants/);
  assert.match(wf, /used-by|rewardsUsedBy/);
  // vip/badge/special_id have no web feature: never offered as kinds.
  assert.doesNotMatch(wf, /kind: "(vip|badge|special_id)"/);
  assert.match(panelJs, /rewardsPage/);
  assert.match(mig89, /CREATE TABLE IF NOT EXISTS reward_grants/);
  assert.match(mig89, /grant_key TEXT NOT NULL UNIQUE/);
});

test("live routes keep the package paths; engine is Agora, UTD keys stored only", () => {
  for (const route of [
    "/api/v1/live/streams", "/api/v1/live/streams/followed",
    "/api/v1/live/streams/friends", "/api/v1/live/streams/countries",
    "/api/v1/live/streams/options", "/api/v1/live/streams/end",
    "/api/v1/live/streams/taps", "/api/v1/live/reports",
    "/api/v1/admin/live-rooms", "/api/v1/admin/live-reports",
    "/api/v1/admin/live-engine-settings",
  ]) assert.ok(lg.includes(route), route);
  assert.match(lg, /show_voice_rooms/);
  assert.match(lg, /live\.utd_stream\.callback_secret/);
  assert.match(lg, /engine: "agora"/);
  assert.match(liveDart, /لا يوجد بث مباشر الآن/);
  assert.match(liveDart, /قل شيئًا/);
  assert.match(liveDart, /إنهاء البث المباشر/);
  assert.match(mainDart, /LivePage/);
  for (const page of ["live-rooms", "live-reports", "live-engine-settings"])
    assert.ok(panelHtml.includes(`data-page="${page}"`), page);
});

test("gifts completion: v2, categories, bag, supporters, panel screens", () => {
  for (const route of [
    "/api/v1/gifts/v2", "/api/v1/gifts/v2/send", "/api/v1/gift-categories",
    "/api/v1/my_gifts", "/api/v1/get-users-support",
    "/api/v1/admin/gift-categories", "/api/v1/admin/gift-summary",
    "/api/v1/admin/gift-banner-ranges", "/api/v1/admin/gift-settings",
  ]) assert.ok(lg.includes(route), route);
  assert.match(lg, /close_open_gifts/);
  assert.match(lg, /يرجى اختيار مستخدم واحد على الأقل/);
  assert.match(sheetDart, /الأكثر استخدامًا/);
  assert.match(sheetDart, /حقيبتي/);
  assert.match(sheetDart, /briefcase\.png/);
  for (const page of ["gift-categories", "gift-summary", "gift-banner-ranges", "gift-settings"])
    assert.ok(panelHtml.includes(`data-page="${page}"`), page);
});

test("migrations 0089/0090 apply on local SQLite with the seed and tables", () => {
  const db = new DatabaseSync(":memory:");
  db.exec(`
    CREATE TABLE users (id TEXT PRIMARY KEY);
    CREATE TABLE platform_settings (setting_key TEXT PRIMARY KEY, setting_value TEXT, updated_at TEXT);
    CREATE TABLE wallet_transactions (id TEXT PRIMARY KEY, user_id TEXT, amount INTEGER,
      balance_after INTEGER, transaction_type TEXT, reference_id TEXT, description TEXT, created_at TEXT);
    CREATE TABLE gift_catalog (id TEXT PRIMARY KEY, name TEXT, category TEXT NOT NULL DEFAULT 'trending');
    CREATE TABLE gift_transactions (id TEXT PRIMARY KEY, gift_id TEXT, quantity INTEGER,
      coin_cost INTEGER, sender_user_id TEXT, recipient_user_id TEXT, room_id TEXT,
      app_coins INTEGER, recipient_coins INTEGER, idempotency_key TEXT, status TEXT, created_at TEXT);
    INSERT INTO users VALUES ('u1'), ('u2');
    INSERT INTO gift_catalog VALUES ('g1', 'وردة', 'trending');
    INSERT INTO gift_transactions VALUES ('t1','g1',2,200,'u1','u2','r1',60,140,'k1','succeeded','2026-12-19');
  `);
  db.exec(mig89);
  const words = db.prepare("SELECT COUNT(*) AS n FROM sensitive_words").get();
  assert.equal(words.n, 3172);
  const langs = db.prepare("SELECT COUNT(DISTINCT lang) AS n FROM sensitive_words").get();
  assert.equal(langs.n, 15);
  db.exec(mig90);
  for (const table of [
    "f_live__streams", "f_live__stream_admins", "f_live__stream_seats",
    "f_live__stream_bans", "f_live__reports", "live_tap_totals",
    "live_session_viewers", "gift_categories", "user_gifts",
    "f_gifts__banner_ranges", "gift_logs",
  ]) {
    const row = db.prepare(
      "SELECT name FROM sqlite_master WHERE type='table' AND name=?").get(table);
    assert.ok(row, table);
  }
  const log = db.prepare("SELECT total, receiver_obtain FROM gift_logs").get();
  assert.equal(log.total, 200);
  assert.equal(log.receiver_obtain, 140);
  const cats = db.prepare("SELECT COUNT(*) AS n FROM gift_categories").get();
  assert.equal(cats.n, 1);
  db.close();
});
