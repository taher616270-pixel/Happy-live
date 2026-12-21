import test from "node:test";
import assert from "node:assert/strict";
import { readFile } from "node:fs/promises";
import { DatabaseSync } from "node:sqlite";

// Batch 3: music 1.0.21, emoji 1.1.38, account-switch 1.1.20,
// advanced-login 1.1.19, onboarding 1.0.0. Migrations are files only here;
// nothing in this test touches D1.

const read = (rel) => readFile(new URL(rel, import.meta.url), "utf8");
const musicEmojiApi = await read("../src/music_emoji_api.ts");
const accountLoginApi = await read("../src/account_login_api.ts");
const worker = await read("../src/index.ts");
const hub = await read("../src/room_seats_hub.ts");
const mig87 = await read("../migrations/0087_music_emoji.sql");
const mig88 = await read("../migrations/0088_account_switch_advanced_login.sql");
const panelJs = await read("../../../frontend/web/admin/panel.js");
const mainDart = await read("../../../frontend/lib/main.dart");
const musicDart = await read("../../../frontend/lib/music/music_room.dart");
const emojiDart = await read("../../../frontend/lib/room_emoji/room_emoji.dart");
const switchDart = await read("../../../frontend/lib/account_switch/switch_accounts_page.dart");
const linksDart = await read("../../../frontend/lib/advanced_login/account_links_section.dart");
const onboardingDart = await read("../../../frontend/lib/onboarding/on_boarding_screen.dart");
const roomDart = await read("../../../frontend/lib/pages/room_page.dart");
const previewDart = await read("../../../frontend/lib/pages/voice_room_design_preview.dart");
const mediaSheetDart = await read("../../../frontend/lib/room_tools/room_tools_media_sheet.dart");

test("worker registers both batch-3 handlers", () => {
  assert.match(worker, /handleMusicEmojiApi/);
  assert.match(worker, /handleAccountLoginApi/);
  assert.match(worker, /googleConfig/);
});

test("music + emoji package routes exist with feature gates", () => {
  for (const route of [
    "/api/v1/music/all", "/api/v1/music/user", "/api/v1/music/create",
    "/api/v1/v2/emojis/categories", "/api/v1/admin/user-music",
    "/api/v1/admin/emojis", "/api/v1/admin/emoji-categories",
    "/api/v1/admin/emojis/move",
  ]) assert.ok(musicEmojiApi.includes(route), route);
  assert.match(musicEmojiApi, /app_features\.music/);
  assert.match(musicEmojiApi, /app_features\.emoji/);
  assert.match(musicEmojiApi, /mp3.*wav.*m4a.*aac.*ogg/s);
  assert.match(musicEmojiApi, /تم نقل الإيموجي بنجاح/);
});

test("account-switch + advanced-login routes; no invented login methods", () => {
  for (const route of [
    "/api/v1/my-accounts", "/api/v1/add-account", "/api/v1/switch-account",
    "/api/v1/account/links", "/api/v1/account/bind",
    "/api/v1/auth/login-methods", "/api/v1/admin/account-switch/settings",
    "/api/v1/admin/login-methods/google", "/api/v1/admin/login-methods/google/test",
  ]) assert.ok(accountLoginApi.includes(route), route);
  assert.match(accountLoginApi, /register_account/);
  assert.match(accountLoginApi, /google_client_id/);
  assert.match(accountLoginApi, /google_login_enabled/);
  // Add-account proof is the other account's live session token, never device_token.
  assert.match(accountLoginApi, /token_new_account/);
  assert.doesNotMatch(accountLoginApi, /device_token\s*===|deviceToken\s*===/);
  // Absent add-ons stay absent in the app UI.
  assert.doesNotMatch(mainDart + linksDart + switchDart,
    /تسجيل الدخول بـFacebook|تسجيل الدخول بـApple|تسجيل الدخول بـHuawei|تسجيل الدخول بـTikTok|تسجيل الدخول بـSnapchat/);
});

test("room realtime relays package messages with server-forced identity", () => {
  for (const type of ["musicSync", "playMusicForOneUser", "destroyMusic", "showEmojie"])
    assert.ok(hub.includes(type), type);
  assert.match(hub, /controller_id: identity\.userId/);
  assert.match(hub, /id_user: identity\.userId/);
});

test("app wiring: music page, emoji sheet/overlay, switch, links, onboarding", () => {
  assert.match(roomDart, /MusicServerPage/);
  assert.match(roomDart, /MusicFloatingPlayer/);
  assert.match(roomDart, /showRoomEmojiSheet/);
  // TGParty bottom bar uses the package emoji picture icon, not Material.
  assert.match(previewDart, /emoji/);
  assert.match(musicDart, /موسيقاي/);
  assert.match(musicDart, /قائمة الموسيقى/);
  assert.match(musicDart, /قائمة التشغيل فارغة/);
  assert.match(musicDart, /مستخدم آخر يشغّل الموسيقى/);
  assert.match(emojiDart, /الأكثر استخدامًا/);
  assert.match(emojiDart, /لا توجد إيموجي متاحة/);
  assert.match(switchDart, /إضافة حساب آخر/);
  assert.match(switchDart, /الحسابات المرتبطة/);
  assert.match(switchDart, /تمت إضافة الحساب/);
  assert.match(linksDart, /حسابك مربوط بـ:/);
  assert.match(linksDart, /حساب Google/);
  assert.match(mainDart, /تسجيل الدخول بـGoogle/);
  assert.match(mainDart, /google_intro\.png/);
  assert.doesNotMatch(mainDart, /_GoogleMark/);
  assert.match(onboardingDart, /is_skipped_on_boarding/);
  assert.match(onboardingDart, /Get Started/);
  assert.match(onboardingDart, /Happy Live/);
  // Old local-only room music mode is deleted, sound effect stays.
  assert.doesNotMatch(mediaSheetDart, /موسيقى الغرفة/);
  assert.match(mediaSheetDart, /مؤثر صوتي/);
});

test("admin panel has the package pages with package Arabic", () => {
  for (const text of [
    "موسيقى المستخدمين", "الموسيقى المرفوعة من التطبيق", "اسم المقطوعة",
    "ID الرافع", "اسم الرافع أو ID", "تاريخ الرفع", "رفعها", "الملف الصوتي",
    "فئات الرموز التعبيرية", "اختر الفئة", "يرجى اختيار الفئة",
    "تم نقل الإيموجي بنجاح", "حسابات مسجّلة", "حساب مسجّل",
    "عدد الحسابات التي يمكن تسجيلها بنفس الجهاز",
    "تسجيل الدخول بـGoogle", "إظهار تسجيل الدخول بـGoogle",
    "Google OAuth Client ID", "اختبار الاتصال", "فتح Google Cloud Console",
  ]) assert.ok(panelJs.includes(text), text);
});

test("migrations 0087/0088 apply on a minimal schema (local sqlite only)", () => {
  const db = new DatabaseSync(":memory:");
  try {
    db.exec(`
      CREATE TABLE platform_settings (setting_key TEXT PRIMARY KEY, setting_value TEXT, updated_at TEXT);
      CREATE TABLE users (id TEXT PRIMARY KEY, email TEXT, auth_provider TEXT, auth_subject TEXT);
      INSERT INTO users VALUES ('u1','a@b.c','google','sub-1');
    `);
    db.exec(mig87);
    db.exec(mig88);
    const count = (sql) => db.prepare(sql).get().n;
    assert.equal(count("SELECT COUNT(*) AS n FROM emoji_categories"), 9);
    assert.equal(count("SELECT COUNT(*) AS n FROM emojis"), 631);
    assert.equal(count("SELECT COUNT(*) AS n FROM music"), 0);
    assert.equal(count("SELECT COUNT(*) AS n FROM user_accounts"), 0);
    const setting = (k) => db.prepare("SELECT setting_value AS value FROM platform_settings WHERE setting_key=?").get(k)?.value;
    assert.equal(setting("app_features.music"), "true");
    assert.equal(setting("app_features.emoji"), "true");
    assert.equal(setting("app_features.account_switch"), "true");
    assert.equal(setting("app_features.advanced_login"), "true");
    assert.equal(setting("register_account"), "3");
    assert.equal(setting("google_login_enabled"), "yes");
    // google_id backfilled from the existing Google identity.
    assert.equal(db.prepare("SELECT google_id FROM users WHERE id='u1'").get().google_id, "sub-1");
    // user_accounts has no is_change (removed by the package itself).
    const cols = db.prepare("PRAGMA table_info(user_accounts)").all().map((c) => c.name);
    assert.ok(!cols.includes("is_change"));
    for (const col of ["parent_user_id", "child_user_id", "device_token", "key", "expire"])
      assert.ok(cols.includes(col), col);
  } finally {
    db.close();
  }
});
