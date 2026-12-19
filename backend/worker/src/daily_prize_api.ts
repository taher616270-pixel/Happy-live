// Daily Prize 1.4.9 exactly as its file, on the web track:
// تسجيل الدخول اليومي — claim once every 24h from weekly cycles the
// panel defines (each week = 7 days, daily_gifts order 1..7). One
// missed day is forgiven up to 48h; more restarts at day 1. Coins pay
// through the one wallet ledger (DAILY_GIFT); a prize type whose
// feature is not installed here is not offered and not paid, as the
// package designs it — only coins are registered on this track.
// Panel: الدخول اليومي (/admin/daily-gift-types + each week's
// daily-gifts). Switch app_features.daily_prize closed answers 404.
export type DailyUser = { id: string; display_name: string | null };
export type DailyAdmin = { id: string; username: string; display_name: string; role: string };
export type DailyDeps = {
  json: (data: unknown, status?: number) => Response;
  authenticatedUser: (request: Request, db: D1Database) => Promise<DailyUser | null>;
  authenticatedAdmin: (request: Request, db: D1Database) => Promise<DailyAdmin | null>;
  hasAdminPermission: (actor: DailyAdmin, permission: string) => boolean;
};

const WEEK_LABELS = ["الأسبوع الأول", "الأسبوع الثاني", "الأسبوع الثالث", "الأسبوع الرابع"];
const DAY_LABELS = ["اليوم الأول", "اليوم الثاني", "اليوم الثالث", "اليوم الرابع", "اليوم الخامس", "اليوم السادس", "اليوم السابع"];
const DAY_MS = 24 * 60 * 60 * 1000;

async function setting(db: D1Database, key: string): Promise<string | null> {
  const row = await db.prepare("SELECT setting_value FROM platform_settings WHERE setting_key=? LIMIT 1")
    .bind(key).first<{ setting_value: string }>().catch(() => null);
  return row?.setting_value ?? null;
}

type GiftRow = { id: number; type: number; order: number; gift_type: string; target: number; expire: number };
async function weekGifts(db: D1Database, week: number): Promise<GiftRow[]> {
  const rows = await db.prepare(
    'SELECT id, type, "order" AS "order", gift_type, target, expire FROM daily_gifts WHERE type=? ORDER BY "order"'
  ).bind(week).all<GiftRow>().catch(() => ({ results: [] as GiftRow[] }));
  return rows.results ?? [];
}
async function totalWeeks(db: D1Database): Promise<number> {
  const row = await db.prepare("SELECT COALESCE(MAX(type),0) AS n FROM daily_gifts")
    .first<{ n: number }>().catch(() => null);
  return Math.max(1, row?.n ?? 1);
}

export async function handleDailyPrizeApi(request: Request, env: { DB?: D1Database }, deps: DailyDeps): Promise<Response | null> {
  const url = new URL(request.url);
  const path = url.pathname;
  const isApp = path === "/api/v1/current-day" || path === "/api/v1/receive-daily-prize";
  const isAdmin = path.startsWith("/api/v1/admin/daily-gift");
  if (!isApp && !isAdmin) return null;
  if (!env.DB) return deps.json({ ok: false, error: "database_unavailable" }, 503);
  const db = env.DB;
  const nowIso = new Date().toISOString();

  if (isAdmin) {
    const actor = await deps.authenticatedAdmin(request, db);
    if (!actor) return deps.json({ ok: false, error: "authentication_required" }, 401);
    const canWrite = actor.role === "owner" || actor.role === "admin";
    if (path === "/api/v1/admin/daily-gift-types" && request.method === "GET") {
      if (!deps.hasAdminPermission(actor, "dashboard.read")) return deps.json({ error: "permission_denied" }, 403);
      const weeks = await totalWeeks(db);
      const out = [];
      for (let w = 1; w <= Math.max(weeks, 1); w++) {
        out.push({ type: w, label: WEEK_LABELS[w - 1] ?? `الأسبوع ${w}`, gifts: await weekGifts(db, w) });
      }
      return deps.json({ ok: true, weeks: out, dayLabels: DAY_LABELS });
    }
    const giftMatch = path.match(/^\/api\/v1\/admin\/daily-gifts\/(\d+)(?:\/(\d+))?$/);
    if (giftMatch && (request.method === "POST" || request.method === "DELETE")) {
      if (!canWrite) return deps.json({ error: "permission_denied" }, 403);
      const week = Number(giftMatch[1]);
      if (request.method === "DELETE" && giftMatch[2]) {
        await db.prepare("DELETE FROM daily_gifts WHERE id=? AND type=?").bind(Number(giftMatch[2]), week).run()
          .catch(() => null);
        return deps.json({ ok: true, gifts: await weekGifts(db, week) });
      }
      const body = (await request.json().catch(() => ({}))) as Record<string, unknown>;
      const order = Number(body.order ?? 0);
      const target = Math.floor(Number(body.target ?? 0));
      if (!(order >= 1 && order <= 7) || !(target > 0)) return deps.json({ error: "invalid_gift" }, 400);
      // Only registered prize types are offered: coins on this track.
      if (String(body.gift_type ?? "coins") !== "coins") {
        return deps.json({ error: "gift_type_unavailable", message: "غير متاحة على هذا السيرفر" }, 400);
      }
      try {
        await db.prepare(
          'INSERT INTO daily_gifts (type, "order", gift_type, target, expire, created_at, updated_at) VALUES (?,?,?,?,?,?,?) ' +
          'ON CONFLICT(type, "order") DO UPDATE SET gift_type=excluded.gift_type, target=excluded.target, expire=excluded.expire, updated_at=excluded.updated_at'
        ).bind(week, order, "coins", target, Math.max(0, Math.floor(Number(body.expire ?? 0))), nowIso, nowIso).run();
        await db.prepare(
          "INSERT OR IGNORE INTO daily_gift_types (type, created_at, updated_at) VALUES (?,?,?)"
        ).bind(week, nowIso, nowIso).run();
      } catch {
        return deps.json({ error: "daily_prize_migration_pending", message: "طبّق هجرة 0086 على D1" }, 503);
      }
      return deps.json({ ok: true, gifts: await weekGifts(db, week) });
    }
    return deps.json({ error: "not_found" }, 404);
  }

  const enabled = await setting(db, "app_features.daily_prize");
  if (enabled === "false" || enabled === "0") return deps.json({ error: "not_found" }, 404);
  const viewer = await deps.authenticatedUser(request, db);
  if (!viewer) return deps.json({ ok: false, error: "authentication_required" }, 401);

  const countRow = await db.prepare(
    "SELECT day_count, last_active FROM daily_gift_counts WHERE user_id=?"
  ).bind(viewer.id).first<{ day_count: number; last_active: string | null }>().catch(() => null);
  const weeks = await totalWeeks(db);
  const totalDays = weeks * 7;
  const last = countRow?.last_active ? Date.parse(countRow.last_active) : 0;
  const elapsed = last ? Date.now() - last : Infinity;
  const receivedToday = elapsed < DAY_MS;
  // سلسلة منقطعة أكثر من 48 ساعة تعود لليوم الأول.
  const dayCount = elapsed > 2 * DAY_MS ? 0 : (countRow?.day_count ?? 0);
  const currentDay = receivedToday ? Math.max(1, dayCount) : (dayCount % totalDays) + 1;
  const week = Math.ceil(currentDay / 7);
  const gifts = await weekGifts(db, week);

  if (path === "/api/v1/current-day" && request.method === "GET") {
    return deps.json({
      ok: true, total_days: totalDays, current_day: currentDay,
      is_received: receivedToday, day_count: dayCount,
      gift: gifts.map((g) => ({
        order: g.order, dayLabel: DAY_LABELS[g.order - 1],
        gift: { name: "كوينز", image: "" }, amount: g.target, gift_type: g.gift_type
      }))
    });
  }
  if (path === "/api/v1/receive-daily-prize" && request.method === "POST") {
    if (receivedToday) {
      return deps.json({ ok: false, error: "already_received", message: "استلمت الهدية بالفعل، جرّب في يوم آخر." }, 409);
    }
    const today = gifts.find((g) => g.order === ((currentDay - 1) % 7) + 1);
    if (!today || today.gift_type !== "coins" || today.target <= 0) {
      return deps.json({ ok: false, error: "no_gift", message: "لا توجد هدية متاحة الآن، جرّب مرة أخرى لاحقًا." }, 404);
    }
    const txnId = crypto.randomUUID();
    try {
      const results = await db.batch([
        db.prepare("INSERT OR IGNORE INTO user_wallets (user_id, balance, updated_at) VALUES (?,0,?)").bind(viewer.id, nowIso),
        db.prepare(
          "INSERT INTO wallet_transactions (id, user_id, amount, balance_after, transaction_type, reference_id, description, created_at) " +
          "SELECT ?, w.user_id, ?, w.balance + ?, 'daily_gift', ?, 'جائزة تسجيل الدخول اليومي', ? FROM user_wallets w WHERE w.user_id=?"
        ).bind(txnId, today.target, today.target, String(today.id), nowIso, viewer.id),
        db.prepare(
          "UPDATE user_wallets SET balance=balance+?, updated_at=? WHERE user_id=? AND EXISTS (SELECT 1 FROM wallet_transactions WHERE id=?)"
        ).bind(today.target, nowIso, viewer.id, txnId),
        db.prepare(
          "INSERT INTO daily_user_gifts (user_id, gift_type, target, day_count, created_at, updated_at) VALUES (?,?,?,?,?,?)"
        ).bind(viewer.id, "coins", today.target, currentDay, nowIso, nowIso),
        db.prepare(
          "INSERT INTO daily_gift_counts (user_id, day_count, last_active, created_at, updated_at) VALUES (?,?,?,?,?) " +
          "ON CONFLICT(user_id) DO UPDATE SET day_count=excluded.day_count, last_active=excluded.last_active, updated_at=excluded.updated_at"
        ).bind(viewer.id, currentDay, nowIso, nowIso, nowIso)
      ]);
      if ((results[1]?.meta?.changes ?? 0) !== 1) throw new Error("credit_failed");
    } catch {
      return deps.json({ error: "daily_prize_migration_pending", message: "طبّق هجرة 0086 على D1" }, 503);
    }
    return deps.json({ ok: true, amount: today.target, current_day: currentDay, message: "لقد حصلت على جائزتك بنجاح" });
  }
  return deps.json({ error: "not_found" }, 404);
}
