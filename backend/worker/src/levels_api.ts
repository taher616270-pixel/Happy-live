// Levels 2.22.1 exactly as the feature file declares them — nothing
// invented:
//
// * Every user has a wealth level (الثراء, from what he pays: gifts and
//   purchases) and a charm level (الجاذبية, from what he receives).
//   Each ladder is a table of tiers (level_tiers; type 1 = receiver /
//   charm, type 2 = sender / wealth, type 5 = charge / الشحن
//   (its tab shows beside wealth and charm at Taher's request)
//   ladder is served here).
// * The first level of both ladders is 0 with zero exp (there is no
//   level-0 row: zero exp means level 0); a new user is 0 on both,
//   and level 1 is a step above zero (500 on both until the admin
//   changes it).
// * It installs empty (owner decision 11-05): no level and no badge
//   picture is seeded — no receiver, sender or charge ladder. The
//   admin adds his levels and their pictures from the levels screen
//   (or the ladder generator, and a generated level is made with an
//   empty image); user levels are computed as soon as he adds the
//   first level without anyone losing exp (exp keeps accumulating).
//   A user with no ladder is level 0 with an empty badge in every
//   answer.
// * The ladder generator is the file's LevelCurveService: defaults
//   first exp 500, last exp 50,000,000, 100 levels; differences
//   rounded to three significant digits, never below the one before.
// * Endpoints are the file's own (Routes/api.php /
//   levels_end_points.dart): GET levels/badges, GET user-levels,
//   GET users/level, GET levels/identity, GET levels/catalog.
//   levels/badges answers the ladders in chunks: a ladder of 30
//   levels or fewer shows every level, a longer one chunks of ten,
//   badge = the last tier's picture of the chunk
//   (LevelTierRepository::getLevelGroups).

export type LevelsUser = { id: string; display_name: string | null };
export type LevelsAdmin = { id: string; username: string; display_name: string; role: string };
export type LevelsDeps = {
  json: (data: unknown, status?: number) => Response;
  authenticatedUser: (request: Request, db: D1Database) => Promise<LevelsUser | null>;
  authenticatedAdmin: (request: Request, db: D1Database) => Promise<LevelsAdmin | null>;
  hasAdminPermission: (actor: LevelsAdmin, permission: string) => boolean;
};

type Tier = { id: string; type: number; level: number; exp: number; img: string; name: string };

const TYPE_RECEIVER = 1; // charm الجاذبية
const TYPE_SENDER = 2; // wealth الثراء
const TYPE_CHARGE = 5; // charge الشحن
const SHOW_EVERY_LEVEL_UP_TO = 30;
export const DEFAULT_FIRST_EXP = 500;
export const DEFAULT_LAST_EXP = 50_000_000;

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

async function readTiers(db: D1Database): Promise<Tier[]> {
  try {
    const rows = await db.prepare(
      "SELECT id, type, level, exp, img, name FROM level_tiers ORDER BY type, level"
    ).all<Tier>();
    return rows.results ?? [];
  } catch {
    // Migration 0081 not applied yet: installed empty, level 0.
    return [];
  }
}

function ladder(tiers: Tier[], type: number): Tier[] {
  return tiers.filter((t) => t.type === type).sort((a, b) => a.level - b.level);
}

/** Level of an exp on a ladder: 0 until the first tier is reached. */
function levelForExp(tiers: Tier[], exp: number) {
  let level = 0;
  let floor = 0;
  let next: Tier | null = null;
  for (const tier of tiers) {
    if (exp >= tier.exp) {
      level = tier.level;
      floor = tier.exp;
    } else {
      next = tier;
      break;
    }
  }
  const nextLevel = next ? next.level : level;
  const nextLevelExp = next ? next.exp : floor;
  const remaining = next ? Math.max(0, next.exp - exp) : 0;
  // No ladder / top of the ladder: the bar is full (the file's closed
  // card answers a full 1.0 bar).
  const progress = next && next.exp > floor
    ? Math.min(1, Math.max(0, (exp - floor) / (next.exp - floor)))
    : 1;
  const badge = tiers.find((t) => t.level === level)?.img ?? "";
  return { level, nextLevel, nextLevelExp, remaining, progress, badge };
}

/** levels/badges chunks of one ladder (LevelTierRepository). */
function badgeChunks(tiers: Tier[]) {
  const size = tiers.length <= SHOW_EVERY_LEVEL_UP_TO ? 1 : 10;
  const chunks: { minlevel: number; maxlevel: number; badge: string }[] = [];
  for (let i = 0; i < tiers.length; i += size) {
    const chunk = tiers.slice(i, i + size);
    chunks.push({
      minlevel: chunk[0].level,
      maxlevel: chunk[chunk.length - 1].level,
      badge: chunk[chunk.length - 1].img ?? ""
    });
  }
  return chunks;
}

/** LevelCurveService::generateToTarget, ported as written. */
export function generateCurve(levels: number, firstExp: number, lastExp: number): Map<number, number> {
  if (levels === 1) return new Map([[1, firstExp]]);
  if (lastExp < firstExp + levels - 1) {
    throw new Error(`The last level must be higher than the first by at least one point per level (${firstExp + levels - 1} or more).`);
  }
  const steps = levels - 1;
  const total = lastExp - firstExp;
  const ratio = lastExp / firstExp;
  const raw: number[] = [];
  for (let i = 1; i <= steps; i++) {
    raw.push(firstExp * (Math.pow(ratio, i / steps) - Math.pow(ratio, (i - 1) / steps)));
  }
  const rounded = (scale: number): number[] => {
    const out: number[] = [];
    let previous = 1;
    for (const difference of raw) {
      let value = difference * scale;
      if (value >= 1000) {
        const magnitude = Math.pow(10, Math.floor(Math.log10(value)) - 2);
        value = Math.round(value / magnitude) * magnitude;
      }
      previous = Math.max(Math.round(value), previous);
      out.push(previous);
    }
    return out;
  };
  const sum = (xs: number[]) => xs.reduce((a, b) => a + b, 0);
  let low = 0;
  let high = 2;
  while (sum(rounded(high)) <= total) high *= 2;
  for (let round = 0; round < 80; round++) {
    const mid = (low + high) / 2;
    if (sum(rounded(mid)) <= total) low = mid;
    else high = mid;
  }
  const differences = rounded(low);
  differences[steps - 1] += total - sum(differences);
  const curve = new Map<number, number>([[1, firstExp]]);
  for (let i = 1; i <= steps; i++) {
    curve.set(i + 1, (curve.get(i) ?? firstExp) + differences[i - 1]);
  }
  return curve;
}

type UserExp = { senderExp: number; receiverExp: number; chargeExp: number };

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

async function audit(db: D1Database, actor: LevelsAdmin, action: string,
  targetType: string, targetId: string, details: unknown, now: string) {
  await db.prepare(
    "INSERT INTO admin_audit_logs (id, actor_user_id, actor_admin_id, action, target_type, target_id, details_json, created_at) VALUES (?, NULL, ?, ?, ?, ?, ?, ?)"
  ).bind(crypto.randomUUID(), actor.id, action, targetType, targetId,
    JSON.stringify({ ...(details as object), adminId: actor.id, adminUsername: actor.username }), now).run();
}

export async function handleLevelsApi(
  request: Request, env: { DB?: D1Database }, deps: LevelsDeps
): Promise<Response | null> {
  const url = new URL(request.url);
  const path = url.pathname;
  const original = ["/api/v1/user-levels", "/api/v1/users/level"];
  if (!path.startsWith("/api/v1/levels/") && !path.startsWith("/api/v1/admin/levels/")
    && !original.includes(path)) return null;
  if (!env.DB) return deps.json({ error: "database_unavailable" }, 503);
  const db = env.DB;
  const now = new Date().toISOString();
  const tiers = await readTiers(db);
  const senderTiers = ladder(tiers, TYPE_SENDER);
  const receiverTiers = ladder(tiers, TYPE_RECEIVER);
  const chargeTiers = ladder(tiers, TYPE_CHARGE);

  if (path.startsWith("/api/v1/admin/levels/")) {
    const actor = await deps.authenticatedAdmin(request, db);
    if (!actor) return deps.json({ error: "authentication_required" }, 401);
    const canManage = actor.role === "owner" || actor.role === "admin";

    if (path === "/api/v1/admin/levels/stats" && request.method === "GET") {
      const [users, totals, top] = await Promise.all([
        db.prepare("SELECT COUNT(*) AS total FROM user_levels").first<{ total: number }>(),
        db.prepare(
          "SELECT COALESCE(SUM(sender_exp),0) AS senderExp, COALESCE(SUM(receiver_exp),0) AS receiverExp, " +
          "COALESCE(SUM(charge_exp),0) AS chargeExp FROM user_levels"
        ).first<{ senderExp: number; receiverExp: number; chargeExp: number }>().catch(() =>
          db.prepare(
            "SELECT COALESCE(SUM(exp),0) AS senderExp, 0 AS receiverExp, COALESCE(SUM(charge_exp),0) AS chargeExp FROM user_levels"
          ).first<{ senderExp: number; receiverExp: number; chargeExp: number }>()),
        db.prepare(
          "SELECT ul.user_id AS userId, p.display_name AS name, ul.sender_exp AS senderExp, " +
          "ul.receiver_exp AS receiverExp, ul.charge_exp AS chargeExp " +
          "FROM user_levels ul LEFT JOIN profiles p ON p.user_id = ul.user_id ORDER BY ul.sender_exp DESC LIMIT 20"
        ).all<{ userId: string; name: string | null; senderExp: number; receiverExp: number; chargeExp: number }>().catch(() =>
          db.prepare(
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
          senderTiers: senderTiers.length,
          receiverTiers: receiverTiers.length,
          chargeTiers: chargeTiers.length,
          topUsers: (top.results ?? []).map((row) => ({
            ...row,
            senderLevel: levelForExp(senderTiers, row.senderExp).level,
            receiverLevel: levelForExp(receiverTiers, row.receiverExp).level,
            chargeLevel: levelForExp(chargeTiers, row.chargeExp).level
          }))
        }
      });
    }

    // The levels screen of the panel (vips): the wealth and charm
    // tier lists the admin adds his levels and pictures to.
    if (path === "/api/v1/admin/levels/tiers" && request.method === "GET") {
      return deps.json({ ok: true, sender: senderTiers, receiver: receiverTiers, charge: chargeTiers, tiers });
    }

    if (path === "/api/v1/admin/levels/tiers" && request.method === "POST") {
      if (!canManage) return deps.json({ error: "permission_denied" }, 403);
      const body = await readBody(request);
      const type = Number(body.type);
      const level = Math.trunc(Number(body.level));
      const exp = Math.trunc(Number(body.exp));
      const img = typeof body.img === "string" ? body.img.slice(0, 500) : "";
      const name = typeof body.name === "string" ? body.name.slice(0, 120) : "";
      if ((type !== TYPE_RECEIVER && type !== TYPE_SENDER && type !== TYPE_CHARGE) || !(level >= 1) || !(exp >= 0)) {
        return deps.json({ error: "invalid_tier" }, 400);
      }
      const id = typeof body.id === "string" && body.id ? body.id : crypto.randomUUID();
      try {
        await db.prepare(
          "INSERT INTO level_tiers (id, type, level, exp, img, name, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?) " +
          "ON CONFLICT(id) DO UPDATE SET type = excluded.type, level = excluded.level, exp = excluded.exp, " +
          "img = excluded.img, name = excluded.name, updated_at = excluded.updated_at"
        ).bind(id, type, level, exp, img, name, now, now).run();
      } catch {
        return deps.json({ error: "duplicate_tier", message: "يوجد مستوى بنفس الرقم أو الخبرة في هذا السلم" }, 409);
      }
      await audit(db, actor, "levels.tier.save", "level_tier", id, { type, level, exp }, now);
      return deps.json({ ok: true, tier: { id, type, level, exp, img, name } });
    }

    const tierDelete = path.match(/^\/api\/v1\/admin\/levels\/tiers\/([^/]+)$/);
    if (tierDelete && request.method === "DELETE") {
      if (!canManage) return deps.json({ error: "permission_denied" }, 403);
      const id = decodeURIComponent(tierDelete[1]);
      await db.prepare("DELETE FROM level_tiers WHERE id = ?").bind(id).run();
      await audit(db, actor, "levels.tier.delete", "level_tier", id, {}, now);
      return deps.json({ ok: true });
    }

    // مولّد السلم: the ladder generator of the file. Opt-in: a ladder
    // that already has levels is left alone unless force rewrites its
    // thresholds (existing pictures are kept).
    if (path === "/api/v1/admin/levels/seed-ladders" && request.method === "POST") {
      if (!canManage) return deps.json({ error: "permission_denied" }, 403);
      const body = await readBody(request);
      const levels = Math.min(1000, Math.max(1, Math.trunc(Number(body.levels) || 100)));
      const firstExp = Math.max(1, Math.trunc(Number(body.firstExp) || DEFAULT_FIRST_EXP));
      const lastExp = Math.max(firstExp, Math.trunc(Number(body.lastExp) || DEFAULT_LAST_EXP));
      const force = body.force === true;
      let curve: Map<number, number>;
      try {
        curve = generateCurve(levels, firstExp, lastExp);
      } catch (e) {
        return deps.json({ error: "invalid_curve", message: (e as Error).message }, 400);
      }
      const result: Record<string, { created: number; updated: number; skipped?: boolean }> = {};
      for (const [name, type] of [["wealth", TYPE_SENDER], ["charm", TYPE_RECEIVER], ["charge", TYPE_CHARGE]] as const) {
        const existing = ladder(tiers, type);
        if (existing.length > 0 && !force) {
          result[name] = { created: 0, updated: 0, skipped: true };
          continue;
        }
        const byLevel = new Map(existing.map((t) => [t.level, t]));
        const statements: D1PreparedStatement[] = [];
        let created = 0;
        let updated = 0;
        for (const [level, exp] of curve) {
          const row = byLevel.get(level);
          if (row) {
            statements.push(db.prepare(
              "UPDATE level_tiers SET exp = ?, updated_at = ? WHERE id = ?"
            ).bind(exp, now, row.id));
            updated++;
          } else {
            // Taher's badge plates (wealth sender Lv.10-Lv.60 and
            // charm receiver Lv.10-Lv.90 from his «أيقونات
            // المستوى» images, the rest completed in the same
            // style) are seeded in img as badge:<side>:<decade>,
            // editable/uploadable in the dashboard.
            const badgeSide = type === 2 ? "sender" : type === 5 ? "charge" : "receiver";
            const badgeImg =
              `badge:${badgeSide}:${Math.min(100, Math.ceil(level / 10) * 10)}`;
            statements.push(db.prepare(
              "INSERT INTO level_tiers (id, type, level, exp, img, name, created_at, updated_at) VALUES (?, ?, ?, ?, ?, '', ?, ?)"
            ).bind(crypto.randomUUID(), type, level, exp, badgeImg, now, now));
            created++;
          }
        }
        if (statements.length) await db.batch(statements);
        result[name] = { created, updated };
      }
      await audit(db, actor, "levels.seed_ladders", "level_tiers", "ladders",
        { levels, firstExp, lastExp, force, result }, now);
      return deps.json({ ok: true, result });
    }

    if (path === "/api/v1/admin/levels/settings" && request.method === "GET") {
      if (!deps.hasAdminPermission(actor, "dashboard.read")) return deps.json({ error: "permission_denied" }, 403);
      // The only exp setting of the file: exp_charge_percentage = 1.
      let value = "1";
      try {
        const row = await db.prepare(
          "SELECT value FROM level_settings WHERE key = 'exp_charge_percentage' LIMIT 1"
        ).first<{ value: string }>();
        if (row) value = row.value;
      } catch { /* keep the seeded default */ }
      return deps.json({ ok: true, settings: { exp_charge_percentage: value } });
    }

    if (path === "/api/v1/admin/levels/settings" && request.method === "PATCH") {
      if (!canManage) return deps.json({ error: "permission_denied" }, 403);
      const body = await readBody(request);
      const input = body.settings && typeof body.settings === "object" && !Array.isArray(body.settings)
        ? body.settings as Record<string, unknown>
        : body;
      if (!("exp_charge_percentage" in input)) return deps.json({ error: "no_settings" }, 400);
      const value = String(input.exp_charge_percentage).slice(0, 100);
      await db.prepare(
        "INSERT INTO level_settings (key, value, updated_at, updated_by_admin_id) VALUES ('exp_charge_percentage', ?, ?, ?) " +
        "ON CONFLICT(key) DO UPDATE SET value = excluded.value, updated_at = excluded.updated_at, updated_by_admin_id = excluded.updated_by_admin_id"
      ).bind(value, now, actor.id).run();
      await audit(db, actor, "levels.settings.update", "platform", "level_settings",
        { changed: ["exp_charge_percentage"] }, now);
      return deps.json({ ok: true, settings: { exp_charge_percentage: value } });
    }

    if (path === "/api/v1/admin/levels/grant" && request.method === "POST") {
      if (!canManage) return deps.json({ error: "permission_denied" }, 403);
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
      try {
        await grant.run();
      } catch {
        await db.prepare(
          "INSERT INTO user_levels (user_id, exp, charge_exp, updated_at) VALUES (?, ?, ?, ?) " +
          "ON CONFLICT(user_id) DO UPDATE SET exp = user_levels.exp + excluded.exp, charge_exp = user_levels.charge_exp + excluded.charge_exp, updated_at = excluded.updated_at"
        ).bind(userId, senderExp, chargeExp, now).run();
      }
      await audit(db, actor, "levels.grant", "user", userId,
        { senderExp, receiverExp, chargeExp }, now);
      return deps.json({ ok: true, userId, senderExp, receiverExp, chargeExp });
    }

    return deps.json({ error: "not_found" }, 404);
  }

  const viewer = await deps.authenticatedUser(request, db);
  if (!viewer) return deps.json({ error: "authentication_required" }, 401);

  if ((path === "/api/v1/levels/me" || path === "/api/v1/user-levels"
      || path === "/api/v1/users/level") && request.method === "GET") {
    const { senderExp, receiverExp, chargeExp } = await readUserExp(db, viewer.id);
    const sender = levelForExp(senderTiers, senderExp);
    const receiver = levelForExp(receiverTiers, receiverExp);
    const charge = levelForExp(chargeTiers, chargeExp);
    return deps.json({
      ok: true,
      level: {
        senderExp, senderLevel: sender.level, senderNextLevel: sender.nextLevel,
        senderNextLevelExp: sender.nextLevelExp, senderRemaining: sender.remaining,
        senderProgress: sender.progress, senderBadge: sender.badge,
        receiverExp, receiverLevel: receiver.level, receiverNextLevel: receiver.nextLevel,
        receiverNextLevelExp: receiver.nextLevelExp, receiverRemaining: receiver.remaining,
        receiverProgress: receiver.progress, receiverBadge: receiver.badge,
        chargeExp, chargeLevel: charge.level, chargeNextLevel: charge.nextLevel,
        chargeNextLevelExp: charge.nextLevelExp, chargeRemaining: charge.remaining,
        chargeProgress: charge.progress, chargeBadge: charge.badge
      },
      // users/level answer shape of the source.
      sender_level: sender.level,
      next_sender_level: sender.nextLevel,
      remaining_to_next_level: sender.remaining,
      sender_per: Math.round(sender.progress * 100 * 1000000) / 1000000,
      receiver_level: receiver.level,
      next_receiver_level: receiver.nextLevel,
      remaining_to_next_receiver_level: receiver.remaining,
      receiver_per: Math.round(receiver.progress * 100 * 1000000) / 1000000,
      // ميدالية الثراء / ميدالية الجاذبية: earned at the level reached.
      badges: [
        { key: "level_wealth_reached", name: "ميدالية الثراء", level: sender.level, earned: sender.level > 0 },
        { key: "level_attraction_reached", name: "ميدالية الجاذبية", level: receiver.level, earned: receiver.level > 0 }
      ]
    });
  }

  if (path === "/api/v1/levels/badges" && request.method === "GET") {
    return deps.json({
      ok: true,
      sender: badgeChunks(senderTiers),
      reciver: badgeChunks(receiverTiers),
      receiver: badgeChunks(receiverTiers),
      charge: badgeChunks(chargeTiers)
    });
  }

  if (path === "/api/v1/levels/identity" && request.method === "GET") {
    const ids = (url.searchParams.get("ids") || viewer.id).split(",")
      .map((id) => id.trim()).filter((id) => /^[0-9a-f-]{36}$/i.test(id)).slice(0, 50);
    const identity: Record<string, string> = {};
    for (const id of ids.length ? ids : [viewer.id]) {
      const exp = await readUserExp(db, id);
      identity[id] =
        `${levelForExp(senderTiers, exp.senderExp).level},` +
        `${levelForExp(receiverTiers, exp.receiverExp).level},` +
        `${levelForExp(chargeTiers, exp.chargeExp).level}`;
    }
    return deps.json({ ok: true, identity });
  }

  if (path === "/api/v1/levels/catalog" && request.method === "GET") {
    // {id: {img, aspect}} — s5 wealth, r3 charm; level 0 picture empty.
    const catalog: Record<string, { img: string }> = {};
    for (const tier of senderTiers) catalog[`s${tier.level}`] = { img: tier.img ?? "" };
    for (const tier of receiverTiers) catalog[`r${tier.level}`] = { img: tier.img ?? "" };
    for (const tier of chargeTiers) catalog[`c${tier.level}`] = { img: tier.img ?? "" };
    return deps.json({ ok: true, catalog });
  }

  if (path === "/api/v1/levels/ladder" && request.method === "GET") {
    return deps.json({
      ok: true,
      sender: senderTiers,
      receiver: receiverTiers,
      charge: chargeTiers,
      levels: senderTiers.map((t) => ({ level: t.level, expRequired: t.exp, img: t.img, name: t.name }))
    });
  }

  return deps.json({ error: "not_found" }, 404);
}
