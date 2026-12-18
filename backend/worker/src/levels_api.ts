// Levels delivery for the web track, rebuilt from the levels 2.22.1 feature
// semantics on migration 0073: user level + charge level ladders, badges,
// panel-managed curves/rewards, statistics and audited grants.

export type LevelsUser = { id: string; display_name: string | null };
export type LevelsAdmin = { id: string; username: string; display_name: string; role: string };
export type LevelsDeps = {
  json: (data: unknown, status?: number) => Response;
  authenticatedUser: (request: Request, db: D1Database) => Promise<LevelsUser | null>;
  authenticatedAdmin: (request: Request, db: D1Database) => Promise<LevelsAdmin | null>;
  hasAdminPermission: (actor: LevelsAdmin, permission: string) => boolean;
};

async function readBody(request: Request): Promise<Record<string, unknown>> {
  try {
    const body = await request.json();
    return body && typeof body === "object" && !Array.isArray(body)
      ? body as Record<string, unknown>
      : {};
  } catch {
    return {};
  }
}

async function levelSettings(db: D1Database): Promise<Record<string, string>> {
  const defaults: Record<string, string> = {
    "levels.enabled": "1",
    "levels.exp_per_level": "1000",
    "levels.curve_multiplier": "1.5",
    "levels.max_level": "100",
    "charge.exp_per_level": "500",
    "charge.curve_multiplier": "1.5",
    "charge.max_level": "100",
    "rewards.enabled": "1",
    "rewards.coins_per_level": "100"
  };
  try {
    const rows = await db.prepare("SELECT key, value FROM level_settings").all<{ key: string; value: string }>();
    for (const row of rows.results ?? []) defaults[row.key] = row.value;
  } catch { /* 0073 not applied yet */ }
  return defaults;
}

function num(settings: Record<string, string>, key: string, fallback: number): number {
  const value = Number(settings[key]);
  return Number.isFinite(value) && value > 0 ? value : fallback;
}

/** Cumulative exp required to reach `level` (level 1 = 0). */
function expRequired(settings: Record<string, string>, prefix: string, level: number): number {
  const base = num(settings, `${prefix}.exp_per_level`, prefix === "charge" ? 500 : 1000);
  const multiplier = num(settings, `${prefix}.curve_multiplier`, 1.5);
  let total = 0;
  for (let current = 2; current <= level; current++) {
    total += Math.round(base * Math.pow(multiplier, current - 2));
  }
  return total;
}

function levelForExp(settings: Record<string, string>, prefix: string, exp: number) {
  const maxLevel = Math.trunc(num(settings, `${prefix}.max_level`, 100));
  let level = 1;
  while (level < maxLevel && exp >= expRequired(settings, prefix, level + 1)) level++;
  const currentFloor = expRequired(settings, prefix, level);
  const nextLevelExp = level >= maxLevel ? currentFloor : expRequired(settings, prefix, level + 1);
  const progress = nextLevelExp > currentFloor
    ? Math.min(1, Math.max(0, (exp - currentFloor) / (nextLevelExp - currentFloor)))
    : 1;
  return { level, nextLevelExp, progress };
}

function badgesFor(level: number, chargeLevel: number) {
  const tiers = [1, 5, 10, 20, 30, 50, 75, 100];
  return [
    ...tiers.map((tier) => ({
      key: `level_${tier}`,
      name: `مستوى ${tier}`,
      icon: "levels.webp",
      level: tier,
      earned: level >= tier
    })),
    ...tiers.map((tier) => ({
      key: `charge_${tier}`,
      name: `شحن ${tier}`,
      icon: "levels.webp",
      level: tier,
      earned: chargeLevel >= tier
    }))
  ];
}

export async function handleLevelsApi(
  request: Request,
  env: { DB?: D1Database },
  deps: LevelsDeps
): Promise<Response | null> {
  const url = new URL(request.url);
  const path = url.pathname;
  if (!path.startsWith("/api/v1/levels/") && !path.startsWith("/api/v1/admin/levels/")) return null;
  if (!env.DB) return deps.json({ error: "database_unavailable" }, 503);
  const db = env.DB;
  const now = new Date().toISOString();
  const settings = await levelSettings(db);

  if (path.startsWith("/api/v1/admin/levels/")) {
    const actor = await deps.authenticatedAdmin(request, db);
    if (!actor) return deps.json({ error: "authentication_required" }, 401);

    if (path === "/api/v1/admin/levels/stats" && request.method === "GET") {
      if (!deps.hasAdminPermission(actor, "dashboard.read")) return deps.json({ error: "permission_denied" }, 403);
      const [users, totals, top] = await Promise.all([
        db.prepare("SELECT COUNT(*) AS total FROM user_levels").first<{ total: number }>(),
        db.prepare("SELECT COALESCE(SUM(exp),0) AS exp, COALESCE(SUM(charge_exp),0) AS chargeExp FROM user_levels")
          .first<{ exp: number; chargeExp: number }>(),
        db.prepare(
          "SELECT ul.user_id AS userId, p.display_name AS name, ul.exp, ul.charge_exp AS chargeExp " +
          "FROM user_levels ul LEFT JOIN profiles p ON p.user_id = ul.user_id ORDER BY ul.exp DESC LIMIT 20"
        ).all<{ userId: string; name: string | null; exp: number; chargeExp: number }>()
      ]);
      return deps.json({
        ok: true,
        stats: {
          users: users?.total ?? 0,
          totalExp: totals?.exp ?? 0,
          totalChargeExp: totals?.chargeExp ?? 0,
          topUsers: (top.results ?? []).map((row) => ({
            ...row,
            level: levelForExp(settings, "levels", row.exp).level,
            chargeLevel: levelForExp(settings, "charge", row.chargeExp).level
          }))
        }
      });
    }

    if (path === "/api/v1/admin/levels/settings" && request.method === "GET") {
      if (!deps.hasAdminPermission(actor, "dashboard.read")) return deps.json({ error: "permission_denied" }, 403);
      return deps.json({ ok: true, settings });
    }

    if (path === "/api/v1/admin/levels/settings" && request.method === "PATCH") {
      if (actor.role !== "owner" && actor.role !== "admin") return deps.json({ error: "permission_denied" }, 403);
      const body = await readBody(request);
      const input = body.settings && typeof body.settings === "object" && !Array.isArray(body.settings)
        ? body.settings as Record<string, unknown>
        : body;
      const allowed = new Set(Object.keys(settings));
      const statements: D1PreparedStatement[] = [];
      const changed: string[] = [];
      for (const [key, value] of Object.entries(input)) {
        if (!allowed.has(key)) continue;
        changed.push(key);
        statements.push(db.prepare(
          "INSERT INTO level_settings (key, value, updated_at, updated_by_admin_id) VALUES (?, ?, ?, ?) " +
          "ON CONFLICT(key) DO UPDATE SET value = excluded.value, updated_at = excluded.updated_at, updated_by_admin_id = excluded.updated_by_admin_id"
        ).bind(key, String(value).slice(0, 100), now, actor.id));
      }
      if (!statements.length) return deps.json({ error: "no_settings" }, 400);
      statements.push(db.prepare(
        "INSERT INTO admin_audit_logs (id, actor_user_id, actor_admin_id, action, target_type, target_id, details_json, created_at) VALUES (?, NULL, ?, 'levels.settings.update', 'platform', 'level_settings', ?, ?)"
      ).bind(crypto.randomUUID(), actor.id,
        JSON.stringify({ changed, adminId: actor.id, adminUsername: actor.username }), now));
      await db.batch(statements);
      return deps.json({ ok: true, settings: await levelSettings(db) });
    }

    if (path === "/api/v1/admin/levels/grant" && request.method === "POST") {
      if (actor.role !== "owner" && actor.role !== "admin") return deps.json({ error: "permission_denied" }, 403);
      const body = await readBody(request);
      const userId = typeof body.userId === "string" ? body.userId : "";
      const exp = Math.max(0, Math.trunc(Number(body.exp) || 0));
      const chargeExp = Math.max(0, Math.trunc(Number(body.chargeExp) || 0));
      if (!/^[0-9a-f-]{36}$/i.test(userId) || (exp === 0 && chargeExp === 0)) {
        return deps.json({ error: "invalid_grant" }, 400);
      }
      const user = await db.prepare("SELECT id FROM users WHERE id = ? LIMIT 1").bind(userId).first();
      if (!user) return deps.json({ error: "user_not_found" }, 404);
      await db.batch([
        db.prepare(
          "INSERT INTO user_levels (user_id, exp, charge_exp, updated_at) VALUES (?, ?, ?, ?) " +
          "ON CONFLICT(user_id) DO UPDATE SET exp = user_levels.exp + excluded.exp, charge_exp = user_levels.charge_exp + excluded.charge_exp, updated_at = excluded.updated_at"
        ).bind(userId, exp, chargeExp, now),
        db.prepare(
          "INSERT INTO admin_audit_logs (id, actor_user_id, actor_admin_id, action, target_type, target_id, details_json, created_at) VALUES (?, NULL, ?, 'levels.grant', 'user', ?, ?, ?)"
        ).bind(crypto.randomUUID(), actor.id, userId,
          JSON.stringify({ exp, chargeExp, adminId: actor.id, adminUsername: actor.username }), now)
      ]);
      return deps.json({ ok: true, userId, exp, chargeExp });
    }

    return deps.json({ error: "not_found" }, 404);
  }

  const viewer = await deps.authenticatedUser(request, db);
  if (!viewer) return deps.json({ error: "authentication_required" }, 401);
  if (settings["levels.enabled"] !== "1") {
    return deps.json({ error: "levels_disabled", message: "المستويات غير متاحة حاليًا" }, 503);
  }

  if (path === "/api/v1/levels/me" && request.method === "GET") {
    const row = await db.prepare(
      "SELECT exp, charge_exp FROM user_levels WHERE user_id = ? LIMIT 1"
    ).bind(viewer.id).first<{ exp: number; charge_exp: number }>();
    const exp = row?.exp ?? 0;
    const chargeExp = row?.charge_exp ?? 0;
    const level = levelForExp(settings, "levels", exp);
    const charge = levelForExp(settings, "charge", chargeExp);
    return deps.json({
      ok: true,
      level: {
        exp,
        level: level.level,
        nextLevelExp: level.nextLevelExp,
        progress: level.progress,
        chargeExp,
        chargeLevel: charge.level,
        chargeNextLevelExp: charge.nextLevelExp,
        chargeProgress: charge.progress
      },
      badges: badgesFor(level.level, charge.level)
    });
  }

  if (path === "/api/v1/levels/ladder" && request.method === "GET") {
    const maxLevel = Math.min(100, Math.trunc(num(settings, "levels.max_level", 100)));
    const coinsPerLevel = Math.trunc(num(settings, "rewards.coins_per_level", 100));
    const ladder = (prefix: string) => Array.from({ length: maxLevel }, (_, index) => {
      const level = index + 1;
      return {
        level,
        expRequired: expRequired(settings, prefix, level),
        reward: settings["rewards.enabled"] === "1" ? coinsPerLevel * level : 0
      };
    });
    return deps.json({ ok: true, levels: ladder("levels"), chargeLevels: ladder("charge") });
  }

  return deps.json({ error: "not_found" }, 404);
}
