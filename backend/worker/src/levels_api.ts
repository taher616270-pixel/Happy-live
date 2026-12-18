// Levels delivery for the web track, reinstalled from the levels 2.22.1
// feature exactly: wealth (sender) and charm (receiver) ladders are
// separate, plus the charge ladder; original endpoints user-levels,
// users/level, levels/badges, levels/identity, levels/catalog
// (levels_end_points.dart / Routes/api.php); panel statistics and audited
// grants read/write the same database columns (0073 + 0077).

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

type UserExp = { senderExp: number; receiverExp: number; chargeExp: number };

/** Sender/receiver/charge exp from the DB; before 0077 the single exp
 * column is the sender (wealth) exp and charm starts at 0. */
async function readUserExp(db: D1Database, userId: string): Promise<UserExp> {
  try {
    const row = await db.prepare(
      "SELECT exp, sender_exp, receiver_exp, charge_exp FROM user_levels WHERE user_id = ? LIMIT 1"
    ).bind(userId).first<{ exp: number; sender_exp: number; receiver_exp: number; charge_exp: number }>();
    return {
      senderExp: row?.sender_exp ?? row?.exp ?? 0,
      receiverExp: row?.receiver_exp ?? 0,
      chargeExp: row?.charge_exp ?? 0
    };
  } catch {
    const row = await db.prepare(
      "SELECT exp, charge_exp FROM user_levels WHERE user_id = ? LIMIT 1"
    ).bind(userId).first<{ exp: number; charge_exp: number }>();
    return { senderExp: row?.exp ?? 0, receiverExp: 0, chargeExp: row?.charge_exp ?? 0 };
  }
}

/** Badge ranges of levels/badges: sender (wealth), reciver (charm), charge. */
function badgeRanges(maxLevel: number) {
  const tiers = [1, 5, 10, 20, 30, 50, 75, 100].filter((tier) => tier <= maxLevel);
  return tiers.map((tier, index) => ({
    minlevel: tier,
    maxlevel: index + 1 < tiers.length ? tiers[index + 1] - 1 : maxLevel,
    badge: "levels.webp"
  }));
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
  const original = ["/api/v1/user-levels", "/api/v1/users/level"];
  if (!path.startsWith("/api/v1/levels/") && !path.startsWith("/api/v1/admin/levels/")
      && !original.includes(path)) return null;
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
        db.prepare(
          "SELECT COALESCE(SUM(sender_exp),0) AS senderExp, COALESCE(SUM(receiver_exp),0) AS receiverExp, " +
          "COALESCE(SUM(charge_exp),0) AS chargeExp FROM user_levels"
        ).first<{ senderExp: number; receiverExp: number; chargeExp: number }>()
          .catch(() => db.prepare(
            "SELECT COALESCE(SUM(exp),0) AS senderExp, 0 AS receiverExp, COALESCE(SUM(charge_exp),0) AS chargeExp FROM user_levels"
          ).first<{ senderExp: number; receiverExp: number; chargeExp: number }>()),
        db.prepare(
          "SELECT ul.user_id AS userId, p.display_name AS name, ul.sender_exp AS senderExp, " +
          "ul.receiver_exp AS receiverExp, ul.charge_exp AS chargeExp " +
          "FROM user_levels ul LEFT JOIN profiles p ON p.user_id = ul.user_id ORDER BY ul.sender_exp DESC LIMIT 20"
        ).all<{ userId: string; name: string | null; senderExp: number; receiverExp: number; chargeExp: number }>()
          .catch(() => db.prepare(
            "SELECT ul.user_id AS userId, p.display_name AS name, ul.exp AS senderExp, 0 AS receiverExp, " +
            "ul.charge_exp AS chargeExp FROM user_levels ul LEFT JOIN profiles p ON p.user_id = ul.user_id " +
            "ORDER BY ul.exp DESC LIMIT 20"
          ).all<{ userId: string; name: string | null; senderExp: number; receiverExp: number; chargeExp: number }>())
      ]);
      return deps.json({
        ok: true,
        stats: {
          users: users?.total ?? 0,
          totalSenderExp: totals?.senderExp ?? 0,
          totalReceiverExp: totals?.receiverExp ?? 0,
          totalChargeExp: totals?.chargeExp ?? 0,
          topUsers: (top.results ?? []).map((row) => ({
            ...row,
            senderLevel: levelForExp(settings, "levels", row.senderExp).level,
            receiverLevel: levelForExp(settings, "levels", row.receiverExp).level,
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
      const senderExp = Math.max(0, Math.trunc(Number(body.senderExp ?? body.exp) || 0));
      const receiverExp = Math.max(0, Math.trunc(Number(body.receiverExp) || 0));
      const chargeExp = Math.max(0, Math.trunc(Number(body.chargeExp) || 0));
      if (!/^[0-9a-f-]{36}$/i.test(userId) || (senderExp === 0 && receiverExp === 0 && chargeExp === 0)) {
        return deps.json({ error: "invalid_grant" }, 400);
      }
      const user = await db.prepare("SELECT id FROM users WHERE id = ? LIMIT 1").bind(userId).first();
      if (!user) return deps.json({ error: "user_not_found" }, 404);
      const grant = db.prepare(
        "INSERT INTO user_levels (user_id, exp, sender_exp, receiver_exp, charge_exp, updated_at) VALUES (?, ?, ?, ?, ?, ?) " +
        "ON CONFLICT(user_id) DO UPDATE SET exp = user_levels.exp + excluded.exp, " +
        "sender_exp = user_levels.sender_exp + excluded.sender_exp, " +
        "receiver_exp = user_levels.receiver_exp + excluded.receiver_exp, " +
        "charge_exp = user_levels.charge_exp + excluded.charge_exp, updated_at = excluded.updated_at"
      ).bind(userId, senderExp, senderExp, receiverExp, chargeExp, now);
      const audit = db.prepare(
        "INSERT INTO admin_audit_logs (id, actor_user_id, actor_admin_id, action, target_type, target_id, details_json, created_at) VALUES (?, NULL, ?, 'levels.grant', 'user', ?, ?, ?)"
      ).bind(crypto.randomUUID(), actor.id, userId,
        JSON.stringify({ senderExp, receiverExp, chargeExp, adminId: actor.id, adminUsername: actor.username }), now);
      try {
        await db.batch([grant, audit]);
      } catch {
        // 0077 not applied yet: wealth exp lands in the legacy exp column.
        await db.batch([
          db.prepare(
            "INSERT INTO user_levels (user_id, exp, charge_exp, updated_at) VALUES (?, ?, ?, ?) " +
            "ON CONFLICT(user_id) DO UPDATE SET exp = user_levels.exp + excluded.exp, charge_exp = user_levels.charge_exp + excluded.charge_exp, updated_at = excluded.updated_at"
          ).bind(userId, senderExp, chargeExp, now),
          audit
        ]);
      }
      return deps.json({ ok: true, userId, senderExp, receiverExp, chargeExp });
    }

    return deps.json({ error: "not_found" }, 404);
  }

  const viewer = await deps.authenticatedUser(request, db);
  if (!viewer) return deps.json({ error: "authentication_required" }, 401);
  if (settings["levels.enabled"] !== "1") {
    return deps.json({ error: "levels_disabled", message: "المستويات غير متاحة حاليًا" }, 503);
  }

  const ladderOf = (prefix: string, exp: number) => {
    const info = levelForExp(settings, prefix, exp);
    return {
      exp,
      level: info.level,
      nextLevel: Math.min(info.level + 1, Math.trunc(num(settings, `${prefix}.max_level`, 100))),
      nextLevelExp: info.nextLevelExp,
      remaining: Math.max(0, info.nextLevelExp - exp),
      progress: info.progress
    };
  };

  if ((path === "/api/v1/levels/me" || path === "/api/v1/user-levels"
      || path === "/api/v1/users/level") && request.method === "GET") {
    const { senderExp, receiverExp, chargeExp } = await readUserExp(db, viewer.id);
    const sender = ladderOf("levels", senderExp);
    const receiver = ladderOf("levels", receiverExp);
    const charge = ladderOf("charge", chargeExp);
    return deps.json({
      ok: true,
      level: {
        senderExp, senderLevel: sender.level, senderNextLevel: sender.nextLevel,
        senderNextLevelExp: sender.nextLevelExp, senderRemaining: sender.remaining,
        senderProgress: sender.progress,
        receiverExp, receiverLevel: receiver.level, receiverNextLevel: receiver.nextLevel,
        receiverNextLevelExp: receiver.nextLevelExp, receiverRemaining: receiver.remaining,
        receiverProgress: receiver.progress,
        chargeExp, chargeLevel: charge.level, chargeNextLevel: charge.nextLevel,
        chargeNextLevelExp: charge.nextLevelExp, chargeRemaining: charge.remaining,
        chargeProgress: charge.progress
      },
      // users/level answer shape of the source.
      sender_level: sender.level,
      next_sender_level: sender.nextLevel,
      remaining_to_next_level: sender.remaining,
      sender_per: Math.round(sender.progress * 100 * 1000000) / 1000000,
      receiver_level: receiver.level,
      badges: badgesFor(sender.level, charge.level)
    });
  }

  if (path === "/api/v1/levels/badges" && request.method === "GET") {
    const maxLevel = Math.min(100, Math.trunc(num(settings, "levels.max_level", 100)));
    const ranges = badgeRanges(maxLevel);
    return deps.json({ ok: true, sender: ranges, reciver: ranges, receiver: ranges, charge: ranges });
  }

  if (path === "/api/v1/levels/identity" && request.method === "GET") {
    const ids = (url.searchParams.get("ids") || viewer.id).split(",")
      .map((id) => id.trim()).filter((id) => /^[0-9a-f-]{36}$/i.test(id)).slice(0, 50);
    const identity: Record<string, string> = {};
    for (const id of ids.length ? ids : [viewer.id]) {
      const exp = await readUserExp(db, id);
      identity[id] =
        `${levelForExp(settings, "levels", exp.senderExp).level},` +
        `${levelForExp(settings, "levels", exp.receiverExp).level},` +
        `${levelForExp(settings, "charge", exp.chargeExp).level}`;
    }
    return deps.json({ ok: true, identity });
  }

  if (path === "/api/v1/levels/catalog" && request.method === "GET") {
    const maxLevel = Math.min(100, Math.trunc(num(settings, "levels.max_level", 100)));
    return deps.json({ ok: true, catalog: badgeRanges(maxLevel) });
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
