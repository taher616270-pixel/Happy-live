// Ranking 1.8.0 exactly as its file, on the web track: boards
// الجاذبية (1) / الثروة (2) / هدايا الحظ (4) / الألعاب (6), periods
// كل ساعة (0) / يومى (1) / اسبوعي (2, الأحد–السبت) / شهري (3).
// The package keeps boards in Redis fed by RankingFeed and rebuilt
// from ScoreHistory; here the same history is read directly
// (gift_transactions for wealth/charm, game_bets for games), so the
// board can never drift from the money. Lucky gifts have no source
// feature on the web track yet, so that board answers empty rather
// than inventing scores. A score shows only to its owner (and fully
// on the panel board); gap_to_above shows on every row.
// Panel: لوحة الترتيب (/admin/ranking-board, read-only, same numbers)
// and إطارات المنصة (/admin/ranking-frames: three frames + background
// per section, uploaded art replaces the package's own, reset clears).
// Switch app_features.ranking closed answers 404 on the app routes.
export type RankingUser = { id: string; display_name: string | null };
export type RankingAdmin = { id: string; username: string; display_name: string; role: string };
export type RankingDeps = {
  json: (data: unknown, status?: number) => Response;
  authenticatedUser: (request: Request, db: D1Database) => Promise<RankingUser | null>;
  authenticatedAdmin: (request: Request, db: D1Database) => Promise<RankingAdmin | null>;
  hasAdminPermission: (actor: RankingAdmin, permission: string) => boolean;
};

export const RANKING_SECTIONS = [
  { class: 1, id: "charm", label: "الجاذبية" },
  { class: 2, id: "wealth", label: "الثراء" },
  { class: 4, id: "lucky", label: "هدايا الحظ" },
  { class: 6, id: "games", label: "الألعاب" }
] as const;

function windowStart(type: number, now = new Date()): string {
  const d = new Date(now);
  if (type === 0) d.setUTCMinutes(0, 0, 0);
  else if (type === 1) d.setUTCHours(0, 0, 0, 0);
  else if (type === 2) { d.setUTCHours(0, 0, 0, 0); d.setUTCDate(d.getUTCDate() - d.getUTCDay()); }
  else { d.setUTCHours(0, 0, 0, 0); d.setUTCDate(1); }
  return d.toISOString();
}

async function board(db: D1Database, cls: number, type: number, limit: number) {
  const since = windowStart(type);
  let sql = "";
  if (cls === 2) sql = "SELECT sender_user_id AS userId, SUM(coin_cost) AS score FROM gift_transactions WHERE status='succeeded' AND created_at>=? GROUP BY sender_user_id";
  else if (cls === 1) sql = "SELECT recipient_user_id AS userId, SUM(coin_cost) AS score FROM gift_transactions WHERE status='succeeded' AND created_at>=? GROUP BY recipient_user_id";
  else if (cls === 6) sql = "SELECT user_id AS userId, SUM(stake) AS score FROM game_bets WHERE status IN ('accepted','settled') AND created_at>=? GROUP BY user_id";
  else return [];
  const rows = await db.prepare(
    "SELECT s.userId, s.score, p.display_name AS name, p.happy_id AS userCode, p.avatar_key AS avatarUrl, p.country_name AS country " +
    "FROM (" + sql + ") s LEFT JOIN profiles p ON p.user_id=s.userId ORDER BY s.score DESC LIMIT ?"
  ).bind(since, limit).all<Record<string, unknown>>().catch(() => ({ results: [] as Record<string, unknown>[] }));
  return rows.results ?? [];
}

async function setting(db: D1Database, key: string): Promise<string | null> {
  const row = await db.prepare("SELECT setting_value FROM platform_settings WHERE setting_key=? LIMIT 1")
    .bind(key).first<{ setting_value: string }>().catch(() => null);
  return row?.setting_value ?? null;
}
async function frames(db: D1Database) {
  const out: Record<string, string> = {};
  for (const s of RANKING_SECTIONS) {
    for (const part of ["frame1", "frame2", "frame3", "bg"]) {
      const v = await setting(db, `ranking.${s.id}.${part}`);
      if (v) out[`${s.id}.${part}`] = v;
    }
  }
  return out;
}

export async function handleRankingApi(request: Request, env: { DB?: D1Database }, deps: RankingDeps): Promise<Response | null> {
  const url = new URL(request.url);
  const path = url.pathname;
  const isApp = path === "/api/v1/ranking" || path === "/api/v1/ranking/top_user_ranking";
  const isAdmin = path.startsWith("/api/v1/admin/ranking-");
  if (!isApp && !isAdmin) return null;
  if (!env.DB) return deps.json({ ok: false, error: "database_unavailable" }, 503);
  const db = env.DB;

  if (isAdmin) {
    const actor = await deps.authenticatedAdmin(request, db);
    if (!actor) return deps.json({ ok: false, error: "authentication_required" }, 401);
    if (path === "/api/v1/admin/ranking-board" && request.method === "GET") {
      if (!deps.hasAdminPermission(actor, "dashboard.read")) return deps.json({ error: "permission_denied" }, 403);
      const cls = Number(url.searchParams.get("class") ?? 1);
      const type = Number(url.searchParams.get("type") ?? 1);
      const limit = [10, 30, 50].includes(Number(url.searchParams.get("limit"))) ? Number(url.searchParams.get("limit")) : 30;
      const rows = await board(db, cls, type, limit);
      return deps.json({ ok: true, sections: RANKING_SECTIONS, rows: rows.map((r, i) => ({
        rank: i + 1, name: r.name || "مستخدم", userCode: r.userCode ?? null,
        avatarUrl: r.avatarUrl ?? null, country: r.country ?? null,
        score: Number(r.score ?? 0),
        gapToAbove: i === 0 ? 0 : Number(rows[i - 1].score ?? 0) - Number(r.score ?? 0)
      })) });
    }
    if (path === "/api/v1/admin/ranking-frames" && request.method === "GET") {
      if (!deps.hasAdminPermission(actor, "dashboard.read")) return deps.json({ error: "permission_denied" }, 403);
      return deps.json({ ok: true, sections: RANKING_SECTIONS, frames: await frames(db) });
    }
    if (path === "/api/v1/admin/ranking-frames" && (request.method === "POST" || request.method === "DELETE")) {
      if (actor.role !== "owner" && actor.role !== "admin") return deps.json({ error: "permission_denied" }, 403);
      const body = (await request.json().catch(() => ({}))) as Record<string, unknown>;
      const section = RANKING_SECTIONS.find((s) => s.id === body.section);
      if (!section) return deps.json({ error: "invalid_section" }, 400);
      const now = new Date().toISOString();
      for (const part of ["frame1", "frame2", "frame3", "bg"]) {
        const value = request.method === "DELETE" ? "" : String(body[part] ?? "").slice(0, 1000);
        await db.prepare(
          "INSERT INTO platform_settings (setting_key, setting_value, updated_at) VALUES (?,?,?) " +
          "ON CONFLICT(setting_key) DO UPDATE SET setting_value=excluded.setting_value, updated_at=excluded.updated_at"
        ).bind(`ranking.${section.id}.${part}`, value, now).run();
      }
      return deps.json({ ok: true, frames: await frames(db) });
    }
    return deps.json({ error: "not_found" }, 404);
  }

  const enabled = await setting(db, "app_features.ranking");
  if (enabled === "false" || enabled === "0") return deps.json({ error: "not_found" }, 404);
  const viewer = await deps.authenticatedUser(request, db);
  if (!viewer) return deps.json({ ok: false, error: "authentication_required" }, 401);

  if (path === "/api/v1/ranking/top_user_ranking" && request.method === "GET") {
    const [charm, wealth, games] = await Promise.all([board(db, 1, 1, 3), board(db, 2, 1, 3), board(db, 6, 1, 3)]);
    const top = (rows: Record<string, unknown>[]) => rows.map((r, i) => ({
      rank: i + 1, userId: r.userId, name: r.name || "مستخدم", avatarUrl: r.avatarUrl ?? null
    }));
    return deps.json({ ok: true, charm: top(charm), wealth: top(wealth), games: top(games), frames: await frames(db) });
  }
  if (path === "/api/v1/ranking" && request.method === "POST") {
    const body = (await request.json().catch(() => ({}))) as Record<string, unknown>;
    const cls = Number(body.class ?? 1);
    const type = Number(body.type ?? 1);
    if (!RANKING_SECTIONS.some((s) => s.class === cls) || ![0, 1, 2, 3].includes(type)) {
      return deps.json({ error: "invalid_ranking" }, 400);
    }
    const rows = await board(db, cls, type, 100);
    const mine = rows.findIndex((r) => String(r.userId) === viewer.id);
    return deps.json({
      ok: true, class: cls, type, frames: await frames(db),
      rows: rows.map((r, i) => ({
        rank: i + 1, userId: r.userId, name: r.name || "مستخدم",
        userCode: r.userCode ?? null, avatarUrl: r.avatarUrl ?? null, country: r.country ?? null,
        // الدرجة لصاحبها فقط؛ الفرق عن الأعلى ظاهر على كل الصفوف.
        score: String(r.userId) === viewer.id ? Number(r.score ?? 0) : null,
        gapToAbove: i === 0 ? 0 : Number(rows[i - 1].score ?? 0) - Number(r.score ?? 0)
      })),
      myRank: mine >= 0 ? mine + 1 : null,
      myScore: mine >= 0 ? Number(rows[mine].score ?? 0) : 0
    });
  }
  return deps.json({ error: "not_found" }, 404);
}
