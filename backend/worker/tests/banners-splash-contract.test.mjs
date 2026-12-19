import test from "node:test";
import assert from "node:assert/strict";
import { readFileSync } from "node:fs";

const read = (p) => readFileSync(new URL(p, import.meta.url), "utf8");
const api = read("../src/banners_api.ts");
const migration = read("../migrations/0084_banners_splash.sql");
const index = read("../src/index.ts");
const panel = read("../../../frontend/web/admin/panel.js");
const adminHtml = read("../../../frontend/web/admin/index.html");
const rooms = read("../../../frontend/lib/voice_rooms/voice_rooms_page.dart");
const splash = read("../../../frontend/lib/banners/banner_screen.dart");
const main = read("../../../frontend/lib/main.dart");

test("the six package tables exist with their names", () => {
  for (const table of [
    "banners", "user_banner_shows", "home_carousels",
    "home_carousel_displays", "banner_country", "superadmin_banner_requests"
  ]) {
    assert.ok(migration.includes(`CREATE TABLE IF NOT EXISTS ${table}`), table);
  }
  for (const column of [
    "button_text", "redirect_url", "publish_at", "expire", "is_active",
    "img", "enable", "sort", "form", "input", "display_type", "end_at",
    "duration_unit", "booked_country_id", "country_id", "coins_deducted",
    "notes", "hours", "paid_round", "payer_type", "decided_by_id", "paid_until"
  ]) {
    assert.ok(migration.includes(column), column);
  }
  assert.ok(migration.includes("app_features.banners_splash"));
  assert.ok(migration.includes("banner_country_approval"));
  // the old generic splash collection is replaced
  assert.ok(migration.includes("DELETE FROM panel_records WHERE collection = 'splash_banners'"));
  assert.ok(!panel.includes("splash_banners"));
});

test("worker routes banners through banners_api only", () => {
  assert.ok(index.includes('from "./banners_api"'));
  assert.ok(index.includes("handleBannersApi(request, env"));
  for (const route of [
    "/api/v1/banners", "/api/v1/home_carousels",
    "/api/v1/admin/home_carousels", "/api/v1/admin/banners",
    "/api/v1/admin/country-banner-requests",
    "/api/v1/admin/home-carousel-settings",
    "/api/v1/admin/home-carousel-display-toggle"
  ]) {
    assert.ok(api.includes(route), route);
  }
  // the rooms list keeps its public handler, untouched
  assert.ok(index.includes('if (url.pathname === "/api/v1/rooms" && request.method === "GET")'));
});

test("places, cache, once-only splash and country rules as the package", () => {
  assert.ok(api.includes('"rooms_list"'));
  assert.ok(api.includes('"live_list"'));
  assert.ok(api.includes("120_000"));
  assert.ok(api.includes("home_carousels_ver"));
  assert.ok(api.includes("user_banner_shows"));
  assert.ok(api.includes("دفعت دولة مقابل هذا البنر وطلبها ما زال قيد الانتظار"));
  assert.ok(api.includes("قائمة الحذف تذكر بنرًا مرتين أو بنرًا غير موجود، ولم يُحذف شيء."));
  assert.ok(api.includes("تمت معالجة هذا الطلب بالفعل."));
  assert.ok(api.includes("تعذّر عرض البنر، فرُفض الطلب."));
});

test("the four panel pages carry the package Arabic texts", () => {
  for (const page of ["home_carousels", "banners", "country-banner-requests", "home-carousel-settings"]) {
    assert.ok(adminHtml.includes(`data-page="${page}"`), page);
  }
  for (const text of [
    "البنرات والسبلاش", "كاروسيل الرئيسية", "السبلاش", "طلبات البنرات",
    "إعدادات الكاروسيل", "بنرات مدير الدولة", "تلقائي", "يحتاج موافقة",
    "النشر الآن", "المدة (أيام)", "غير منشور", "تم خصم العملات",
    "نوع مدة الظهور", "عرض في", "تم حفظ البانر بنجاح",
    "تلقائي: يظهر البنر الذي يحفظه مدير الدولة في دولته فورًا"
  ]) {
    assert.ok(panel.includes(text) || adminHtml.includes(text), text);
  }
  assert.ok(!adminHtml.includes('data-page="explore-banners"'));
  assert.ok(!panel.includes("exploreBannersPage"));
});

test("rooms strip reads the contract, splash shows once after sign-in", () => {
  assert.ok(rooms.includes("'/home_carousels?display_at=rooms_list'"));
  assert.ok(rooms.includes("height: 132"));
  assert.ok(rooms.includes("BorderRadius.circular(18)"));
  assert.ok(rooms.includes("banners_splash.carousel"));
  assert.ok(splash.includes("تخطى"));
  assert.ok(splash.includes("'/banners'") || splash.includes("'$apiBase/banners'"));
  assert.ok(main.includes("BannerScreen"));
  assert.ok(main.includes("_showOpeningBanner"));
});
