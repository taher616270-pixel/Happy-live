import test from "node:test";
import assert from "node:assert/strict";
import { readFileSync } from "node:fs";

const read = (p) => readFileSync(new URL(p, import.meta.url), "utf8");
const profile = read("../src/profile_api.ts");
const ranking = read("../src/ranking_api.ts");
const daily = read("../src/daily_prize_api.ts");
const index = read("../src/index.ts");
const panel = read("../../../frontend/web/admin/panel.js");
const adminHtml = read("../../../frontend/web/admin/index.html");
const me = read("../../../frontend/lib/profile/me_page.dart");
const member = read("../../../frontend/lib/profile/member_card.dart");
const visitor = read("../../../frontend/lib/pages/public_profile_page.dart");
const rank = read("../../../frontend/lib/ranking/rank_screen.dart");
const dialog = read("../../../frontend/lib/daily_prize/daily_prize_dialog.dart");
const m85 = read("../migrations/0085_profile_completion.sql");
const m86 = read("../migrations/0086_ranking_daily_prize.sql");

test("profile completion: badges, unfriend, friend status, top followers", () => {
  assert.ok(m85.includes("profile_list_seen"));
  assert.ok(m85.includes("profile.default_cover"));
  for (const route of ["unfriend", "friend-requests", "cancel", "top-followers"]) {
    assert.ok(profile.includes(route), route);
  }
  assert.ok(panel.includes("أكثر الحسابات متابَعين"));
  assert.ok(member.includes("بطاقة بروفايل العضو"));
  assert.ok(me.includes("MemberCard("));
  for (const text of ["إلغاء الصداقة", "إضافة إلى قائمة الحظر", "إبلاغ", "إضافة صديق"]) {
    assert.ok(visitor.includes(text), text);
  }
  // seven theme looks stay wired
  for (const look of ["'grid'", "'chips'", "'header_art'", "'mico'", "'nuo'", "'snapy'"]) {
    assert.ok(me.includes(look), look);
  }
});

test("ranking 1.8.0 boards, periods, panel, old collections deleted", () => {
  for (const route of ["/api/v1/ranking", "/api/v1/ranking/top_user_ranking",
    "/api/v1/admin/ranking-board", "/api/v1/admin/ranking-frames"]) {
    assert.ok(ranking.includes(route), route);
  }
  assert.ok(index.includes("handleRankingApi(request, env"));
  assert.ok(m86.includes("app_features.ranking"));
  for (const text of ["تصنيف", "جاذبية", "هدايا الحظ", "كل ساعة", "يومى", "اسبوعي", "شهري",
    "مجموعي", "لم يتم ترتيبك بعد", "لا يوجد غيرهم بعد"]) {
    assert.ok(rank.includes(text), text);
  }
  assert.ok(rank.includes("ranking.board"));
  assert.ok(panel.includes("لوحة الترتيب") && panel.includes("إطارات المنصة"));
  assert.ok(!panel.includes("ranking_frames") && !panel.includes("ranking_settings"));
  assert.ok(adminHtml.includes("ranking-board") && adminHtml.includes("ranking-frames"));
  assert.ok(me.includes("RankScreen("));
});

test("daily prize 1.4.9 tables, routes, dialog, panel", () => {
  for (const table of ["daily_gift_types", "daily_gifts", "daily_gift_counts", "daily_user_gifts"]) {
    assert.ok(m86.includes(`CREATE TABLE IF NOT EXISTS ${table}`), table);
  }
  assert.ok(m86.includes("app_features.daily_prize"));
  assert.ok(m86.includes("'daily_gift'"));
  for (const route of ["/api/v1/current-day", "/api/v1/receive-daily-prize",
    "/api/v1/admin/daily-gift-types"]) {
    assert.ok(daily.includes(route), route);
  }
  assert.ok(index.includes("handleDailyPrizeApi(request, env"));
  for (const text of ["تسجيل الدخول اليومي", "جائزة تسجيل الدخول اليومي",
    "استلم جائزة اليوم", "لقد حصلت على جائزتك بنجاح",
    "استلمت الهدية بالفعل، جرّب في يوم آخر."]) {
    assert.ok(dialog.includes(text) || daily.includes(text), text);
  }
  assert.ok(panel.includes("الدخول اليومي"));
  assert.ok(adminHtml.includes("daily-gift-types"));
  assert.ok(me.includes("DailyPrize.show("));
});
