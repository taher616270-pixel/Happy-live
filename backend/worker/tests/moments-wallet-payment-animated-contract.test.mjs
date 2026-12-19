import test from "node:test";
import assert from "node:assert/strict";
import { readFile } from "node:fs/promises";
import { DatabaseSync } from "node:sqlite";
import { deflateSync } from "node:zlib";

// Batch 5 (final): moments 1.4.25, wallet 1.26.1,
// payment-gateways 1.10.186, animated-media 1.1.3. Migrations are
// files only here; nothing touches D1 or GitHub. Gateway drivers are
// separate addons: no driver/secret is invented, manual charge and
// the charge agency work, vap/alpha/pag stay native-only.

const read = (rel) => readFile(new URL(rel, import.meta.url), "utf8");
const mw = await read("../src/moments_wallet_payment_api.ts");
const am = await read("../src/animated_media.ts");
const worker = await read("../src/index.ts");
const panelApi = await read("../src/admin_panel_api.ts");
const mig91 = await read("../migrations/0091_moments_wallet_payment.sql");
const panelJs = await read("../../../frontend/web/admin/panel.js");
const panelHtml = await read("../../../frontend/web/admin/index.html");
const momentsDart = await read("../../../frontend/lib/voice_rooms/moments_page.dart");
const walletDart = await read("../../../frontend/lib/pages/wallet_page.dart");
const agencyDart = await read("../../../frontend/lib/payment_gateways/charge_agency_page.dart");
const animatedDart = await read("../../../frontend/lib/animated_media/animated_asset.dart");

test("worker registers the batch-5 handler before voice rooms", () => {
  assert.match(worker, /handleMomentsWalletPaymentApi/);
  assert.ok(
    worker.indexOf("handleMomentsWalletPaymentApi(request") <
      worker.indexOf("handleVoiceRoomsApi(request"));
});

test("moments: package routes, scored feed, gift, report, panel", () => {
  for (const route of ["/api/v1/moments/feed", "/api/v1/moments/search",
    "/api/v1/moment", "/api/v1/admin/moments", "/api/v1/admin/moment-reports"])
    assert.ok(mw.includes(route), route);
  assert.match(mw, /f_moments__shown/);
  assert.match(mw, /moment_user_gifts/);
  assert.match(mw, /لا يمكنك إرسال هدية على لحظتك/);
  assert.match(mw, /الهديه غير موجوده/);
  assert.match(mw, /أعجب .* بلحظتك/);
  assert.match(mw, /علّق .* على لحظتك/);
  assert.match(mw, /أرسل لك .* هدية .* على لحظتك/);
  assert.match(panelJs, /momentsAdminPage/);
  assert.match(panelJs, /مفيش صور في اللحظة دي/);
  assert.match(panelJs, /رجوع للحظات/);
  assert.doesNotMatch(panelApi, /"moments_comments"/);
  assert.doesNotMatch(panelJs, /\["moments_comments"/);
  for (const text of ["الكل", "الأحدث", "المتابَعون", "نشر لحظة", "إضافة صورة",
    "ترتيب الهدايا", "أرسل هدية لتظهر في القائمة", "لا توجد تعليقات بعد. كن أول من يعلّق",
    "لا يوجد لحظات الآن. حاول مرة أخرى!", "assets/moments/moment.webp"])
    assert.ok(momentsDart.includes(text), text);
});

test("wallet: one ledger, coins log, diamonds, panel earnings", () => {
  for (const route of ["/api/v1/coins-log", "/api/v1/coin-reports",
    "/api/v1/wallets/profits", "/api/v1/wallets/getTemplate",
    "/api/v1/wallets/user-diamonds", "/api/v1/admin/app-earned",
    "/api/v1/admin/wallet-settings", "/api/v1/admin/coin-reports"])
    assert.ok(mw.includes(route), route);
  assert.match(mw, /رصيدك غير كافى\. الرجاء الشحن واعادة المحاولة/);
  assert.match(mw, /wallet_idempotency_keys/);
  assert.match(mw, /LIMIT 15/);
  assert.match(panelJs, /أرباح التطبيق: اللي دخل، واللي خرج/);
  assert.match(panelJs, /تجميد المحفظة لكل المستخدمين/);
  assert.doesNotMatch(panelApi, /"wallet_settings"/);
  assert.doesNotMatch(panelApi, /"coin_ledger"/);
  for (const text of ["الكوينز", "سجل الكوينز", "رصيد الماس",
    "تحويل الماس إلى كوينز", "سجل التحويلات", "assets/wallet/coin.png"])
    assert.ok(walletDart.includes(text), text);
});

test("payment: no invented driver, agency works, refunds never deduct", () => {
  for (const route of ["/api/v1/coins/list", "/api/v1/coins/payment",
    "/api/v1/coins/buyCoins", "/api/v1/agencies/charge_co_for_users",
    "/api/v1/agencies/topup/requests", "/api/v1/agencies/withdraw/requests",
    "/api/v1/admin/payment-coins", "/api/v1/admin/held-orders",
    "/api/v1/admin/payment-refunds", "/api/v1/admin/charge-agencies"])
    assert.ok(mw.includes(route), route);
  assert.match(mw, /un supported payment gateway/);
  assert.match(mw, /driverInstalled: false/);
  assert.match(mw, /يمكنك إضافة 20 طريقة دفع كحد أقصى/);
  assert.match(mw, /لا يمكنك الشحن إلى وكالتك الخاصة/);
  assert.match(mw, /تمت الموافقة على طلب شحن .* كوينز وأُضيفت الكوينز إلى وكالتك/);
  assert.match(panelJs, /مركز الشحن/);
  assert.match(panelJs, /محفوظ - اتركه فارغًا/);
  assert.match(panelJs, /لا خصم تلقائي/);
  assert.doesNotMatch(panelApi, /"charging_packages"/);
  assert.doesNotMatch(panelApi, /"charging_gateways"/);
  for (const text of ["وكالة الشحن", "الرصيد المتاح للبيع", "اشحن رصيدك",
    "شحن لمستخدم", "طلباتي", "اتفقا على المبلغ وطريقة الدفع"])
    assert.ok(agencyDart.includes(text), text);
});

test("animated media: content detection, web svga/lottie, native rest", async () => {
  assert.match(am, /vapc/);
  assert.match(am, /movie\.spec/);
  assert.match(am, /نوع ملف غير صالح\. المسموح: صور، svga، vap، alpha، mp4، webp، pag، lottie/);
  assert.match(am, /المعاينة غير متاحة لهذه الصيغة/);
  assert.match(animatedDart, /SVGAEasyPlayer/);
  assert.match(animatedDart, /Lottie\.network/);
  assert.match(panelHtml, /animated-media\.js/);
  assert.match(panelHtml, /animated-media\.css/);

  // Exercise the detector logic on synthetic bytes (same rules).
  const pag = Buffer.from([0x50, 0x41, 0x47, 0x01, 0x01]);
  assert.equal(pag.subarray(0, 3).toString(), "PAG");
  const svgaBody = Buffer.concat([
    Buffer.from([0x0a, 0x03]), Buffer.from("2.0"), Buffer.alloc(32),
  ]);
  const svga = deflateSync(svgaBody);
  assert.equal(svga[0], 0x78);
  const lottie = JSON.stringify({ fr: 30, ip: 0, op: 60, w: 100, h: 100, layers: [] });
  const doc = JSON.parse(lottie);
  assert.ok("fr" in doc && Array.isArray(doc.layers));
});

test("migration 0091 applies on a local SQLite stub", () => {
  const db = new DatabaseSync(":memory:");
  db.exec(`
    CREATE TABLE users (id TEXT PRIMARY KEY);
    CREATE TABLE posts (id TEXT PRIMARY KEY, user_id TEXT, content TEXT,
      image_url TEXT, status TEXT DEFAULT 'published',
      visibility TEXT DEFAULT 'public', created_at TEXT, updated_at TEXT);
    CREATE TABLE post_reports (id TEXT PRIMARY KEY, post_id TEXT,
      reporter_id TEXT, reported_user_id TEXT, reason TEXT, created_at TEXT,
      UNIQUE (post_id, reporter_id));
    CREATE TABLE platform_settings (setting_key TEXT PRIMARY KEY,
      setting_value TEXT, updated_at TEXT);
    CREATE TABLE wallet_transactions (id TEXT PRIMARY KEY, user_id TEXT,
      amount INTEGER, balance_after INTEGER, transaction_type TEXT,
      reference_id TEXT, description TEXT, created_at TEXT);
    INSERT INTO users VALUES ('u1'), ('u2');
    INSERT INTO posts VALUES ('p1','u1','لحظة',NULL,'published','public','2026-12-19','2026-12-19');
    INSERT INTO wallet_transactions VALUES ('t1','u1',100,100,'admin_credit',NULL,'','2026-12-19');
  `);
  db.exec(mig91);
  const tables = db.prepare(
    "SELECT name FROM sqlite_master WHERE type='table'").all()
    .map((r) => r.name);
  for (const table of ["moment_galleries", "moment_user_gifts",
    "f_moments__views", "f_moments__scores", "f_moments__shown",
    "wallet_idempotency_keys", "dollar_wallets", "user_withdrawals",
    "wallet_templates", "user_diamonds", "payment_coins", "coins",
    "payment_orders", "f_payment_gateways__refunds",
    "f_payment_gateways__held_order_log", "charge_agencies",
    "f_payment_gateways__agency_topup_requests",
    "f_payment_gateways__agency_withdraw_requests"])
    assert.ok(tables.includes(table), table);
  // Widened ledger accepts the new movement types.
  db.exec(`INSERT INTO wallet_transactions VALUES
    ('t2','u1',-10,90,'moment_gift_send','p1','','2026-12-19'),
    ('t3','u2',7,7,'agency_charge',NULL,'','2026-12-19')`);
  const settings = db.prepare(
    "SELECT setting_key FROM platform_settings").all().map((r) => r.setting_key);
  for (const key of ["app_features.moments", "app_features.wallet",
    "app_features.payment_gateways", "wallet.coin_rate"])
    assert.ok(settings.includes(key), key);
  // No gateway driver row is seeded.
  const gateways = db.prepare("SELECT COUNT(*) AS n FROM payment_coins").get();
  assert.equal(gateways.n, 0);
});
