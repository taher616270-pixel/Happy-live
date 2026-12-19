// Live 1.0.112 + Gifts 1.3.11 completion exactly as their files, web
// track. Live routes keep the package paths (live/streams*, live/reports,
// taps throttle 120/min + 5/sec guard, admins/kick/bans, options with
// show_voice_rooms). The package engine is UTD Stream; the web track's
// engine is the project's Agora, so the token route issues an Agora RTC
// token (host publishes camera+mic, viewers subscribe) and
// is_broadcasting follows the host publish heartbeat (POST .../token
// with publish + POST .../heartbeat) instead of the UTD webhook. The
// UTD keys stay storable in the panel for the owner's engine decision;
// no UTD secret is invented. Gifts: GET gifts/v2, gift-categories,
// POST gifts/v2/send (place live/room, bag or coins, idempotency,
// close_open_gifts kill switch), my_gifts, get-users-support, and the
// panel «الهدايا» screens the web track lacked (gift-categories,
// gift-summary, gift-banner-ranges, gift-settings). Room sends keep
// their existing economy endpoint; this module logs them via gift_logs
// backfill + the index hook. Diamonds/agencies/VIP/lucky are absent
// features: their effects stay empty, nothing is invented.
export type LgUser = { id: string; display_name: string | null; happy_id?: string | null };
export type LgAdmin = { id: string; username: string; display_name: string; role: string };
export type LgDeps = {
  json: (data: unknown, status?: number) => Response;
  authenticatedUser: (request: Request, db: D1Database) => Promise<LgUser | null>;
  authenticatedAdmin: (request: Request, db: D1Database) => Promise<LgAdmin | null>;
  hasAdminPermission: (actor: LgAdmin, permission: string) => boolean;
  agoraToken: (channel: string, uid: number, publish: boolean) =>
    Promise<{ appId: string; token: string } | null>;
  sha256: (value: string) => Promise<string>;
};

const now = () => new Date().toISOString();
async function setting(db: D1Database, key: string): Promise<string | null> {
  const row = await db.prepare("SELECT setting_value FROM platform_settings WHERE setting_key=? LIMIT 1")
    .bind(key).first<{ setting_value: string }>().catch(() => null);
  return row?.setting_value ?? null;
}
async function setSetting(db: D1Database, key: string, value: string) {
  await db.prepare(
    "INSERT INTO platform_settings (setting_key, setting_value, updated_at) VALUES (?,?,?) " +
    "ON CONFLICT(setting_key) DO UPDATE SET setting_value=excluded.setting_value, updated_at=excluded.updated_at"
  ).bind(key, value, now()).run();
}
async function featureOn(db: D1Database, slug: string): Promise<boolean> {
  const v = await setting(db, `app_features.${slug}`);
  return v !== "false" && v !== "0";
}
async function body(request: Request): Promise<Record<string, unknown>> {
  try {
    const b = await request.json();
    return b && typeof b === "object" && !Array.isArray(b) ? b as Record<string, unknown> : {};
  } catch { return {}; }
}
const ok = (deps: LgDeps, data: unknown, status = 200) =>
  deps.json({ ok: true, success: 1, message: "", data }, status);

// In-memory tap guard (5/sec per user, package ActionAbuseGuard) and
// report/tap minute throttles; per-isolate, like the package's limiter
// is per-server. Counts themselves are durable in D1.
const tapGuard = new Map<string, number[]>();
function throttled(key: string, limit: number, windowMs: number): boolean {
  const t = Date.now();
  const hits = (tapGuard.get(key) ?? []).filter((x) => t - x < windowMs);
  if (hits.length >= limit) { tapGuard.set(key, hits); return true; }
  hits.push(t); tapGuard.set(key, hits);
  return false;
}

const STREAM_SELECT =
  "SELECT s.*, p.display_name AS owner_name, p.avatar_key AS owner_avatar, " +
  "p.happy_id AS owner_uid, p.country_name AS owner_country, p.country_code AS owner_country_code " +
  "FROM f_live__streams s LEFT JOIN profiles p ON p.user_id = s.owner_id ";
function streamRow(r: Record<string, unknown>) {
  return {
    id: r.id, owner_id: r.owner_id, numid: r.numid ?? null,
    title: r.title, name: r.title, cover: r.cover ?? null, intro: r.intro,
    status: r.status, is_live: Number(r.is_live) === 1,
    is_broadcasting: Number(r.is_broadcasting) === 1,
    live_viewers_total: Number(r.live_viewers_total ?? 0),
    viewers: Number(r.live_viewers_total ?? 0),
    is_top: Number(r.is_top ?? 0), pin: Number(r.pin ?? 0),
    is_comment_closed: Number(r.is_comment_closed ?? 0) === 1,
    chat_tabs_enabled: Number(r.chat_tabs_enabled ?? 1) === 1,
    diamonds: Number(r.diamonds ?? 0), taps_total: Number(r.taps_total ?? 0),
    owner: {
      id: r.owner_id, name: r.owner_name ?? null, avatar: r.owner_avatar ?? null,
      uid: r.owner_uid ?? null, country: r.owner_country ?? null,
      country_code: r.owner_country_code ?? null,
    },
    started_at: r.started_at ?? null, created_at: r.created_at,
  };
}
async function getStream(db: D1Database, id: number) {
  return db.prepare(STREAM_SELECT + "WHERE s.id=? LIMIT 1").bind(id)
    .first<Record<string, unknown>>().catch(() => null);
}
async function streamBan(db: D1Database, streamId: number, userId: string) {
  return db.prepare(
    "SELECT * FROM f_live__stream_bans WHERE stream_id=? AND user_id=? AND (kicked_until IS NULL OR kicked_until>?) LIMIT 1"
  ).bind(streamId, userId, now()).first<Record<string, unknown>>().catch(() => null);
}
async function isStreamAdmin(db: D1Database, streamId: number, userId: string) {
  const row = await db.prepare(
    "SELECT permissions FROM f_live__stream_admins WHERE stream_id=? AND user_id=? LIMIT 1"
  ).bind(streamId, userId).first<{ permissions: string | null }>().catch(() => null);
  return row ? { permissions: row.permissions ? safeJson(row.permissions) : null } : null;
}
function safeJson(v: string): unknown { try { return JSON.parse(v); } catch { return null; } }

export async function handleLiveGiftsApi(
  request: Request, env: { DB?: D1Database }, deps: LgDeps
): Promise<Response | null> {
  const url = new URL(request.url);
  const path = url.pathname;
  const isLive = path.startsWith("/api/v1/live/");
  const isGifts = path === "/api/v1/gifts/v2" || path === "/api/v1/gifts/v2/send" ||
    path === "/api/v1/gift-categories" || path === "/api/v1/my_gifts" ||
    path === "/api/v1/get-users-support" || path === "/api/v1/gifts/bag";
  const isAdmin = path.startsWith("/api/v1/admin/live-rooms") ||
    path.startsWith("/api/v1/admin/live-reports") ||
    path.startsWith("/api/v1/admin/live-engine-settings") ||
    path.startsWith("/api/v1/admin/gift-categories") ||
    path.startsWith("/api/v1/admin/gift-summary") ||
    path.startsWith("/api/v1/admin/gift-banner-ranges") ||
    path.startsWith("/api/v1/admin/gift-settings");
  if (!isLive && !isGifts && !isAdmin) return null;
  if (!env.DB) return deps.json({ ok: false, error: "database_unavailable" }, 503);
  const db = env.DB;

  if (isAdmin) return handleAdmin(request, db, deps, path);
  const user = await deps.authenticatedUser(request, db);
  if (!user) return deps.json({ ok: false, error: "authentication_required" }, 401);
  if (isLive && !(await featureOn(db, "live")))
    return deps.json({ ok: false, error: "feature_disabled", message: "البث المباشر غير متاح حاليًا" }, 503);
  if (isGifts && !(await featureOn(db, "gifts")))
    return deps.json({ ok: false, error: "feature_disabled", message: "الهدايا غير متاحة حاليًا" }, 503);

  try {
    if (isGifts) return await handleGifts(request, db, deps, user, path, url);
    return await handleLive(request, db, deps, user, path, url);
  } catch (error) {
    console.error("[live-gifts] failed", error instanceof Error ? error.message : "UnknownError");
    return deps.json({ ok: false, error: "live_gifts_failed", message: "تعذر تنفيذ الطلب" }, 500);
  }
}

async function handleLive(
  request: Request, db: D1Database, deps: LgDeps, user: LgUser, path: string, url: URL
): Promise<Response> {
  const method = request.method;
  const listWhere = "WHERE s.is_live=1 AND s.is_broadcasting=1 " +
    "AND NOT EXISTS (SELECT 1 FROM f_live__stream_bans b WHERE b.stream_id=s.id AND b.user_id=? AND (b.kicked_until IS NULL OR b.kicked_until>?)) ";
  const listOrder = "ORDER BY s.is_top DESC, s.pin DESC, s.live_viewers_total DESC, s.id DESC LIMIT 100";

  if (path === "/api/v1/live/streams" && method === "GET") {
    const country = (url.searchParams.get("country") ?? "").trim();
    const rows = await db.prepare(
      STREAM_SELECT + listWhere + "AND (?='' OR p.country_code=? OR p.country_name=?) " + listOrder
    ).bind(user.id, now(), country, country, country).all<Record<string, unknown>>();
    return ok(deps, (rows.results ?? []).map(streamRow));
  }
  if ((path === "/api/v1/live/streams/followed" || path === "/api/v1/live/streams/friends") && method === "GET") {
    const friends = path.endsWith("/friends");
    const rows = await db.prepare(
      STREAM_SELECT + listWhere +
      "AND EXISTS (SELECT 1 FROM user_follows f WHERE f.follower_id=? AND f.followed_id=s.owner_id) " +
      (friends ? "AND EXISTS (SELECT 1 FROM user_follows f2 WHERE f2.follower_id=s.owner_id AND f2.followed_id=?) " : "") +
      listOrder
    ).bind(...(friends ? [user.id, now(), user.id, user.id] : [user.id, now(), user.id]))
      .all<Record<string, unknown>>().catch(() => ({ results: [] as Record<string, unknown>[] }));
    return ok(deps, (rows.results ?? []).map(streamRow));
  }
  if (path === "/api/v1/live/streams/countries" && method === "GET") {
    const rows = await db.prepare(
      "SELECT p.country_code AS code, p.country_name AS name, COUNT(*) AS total " +
      "FROM f_live__streams s LEFT JOIN profiles p ON p.user_id=s.owner_id " +
      "WHERE s.is_live=1 AND s.is_broadcasting=1 AND p.country_name IS NOT NULL AND p.country_name<>'' " +
      "GROUP BY p.country_code, p.country_name ORDER BY total DESC"
    ).all<Record<string, unknown>>();
    return ok(deps, rows.results ?? []);
  }
  if (path === "/api/v1/live/streams/options" && method === "GET") {
    const show = await setting(db, "live.show_voice_rooms");
    return ok(deps, { show_voice_rooms: show === "true" || show === "1" });
  }
  if (path === "/api/v1/live/streams" && method === "POST") {
    const b = await body(request);
    const title = String(b.title ?? b.name ?? "").trim().slice(0, 100);
    const intro = String(b.intro ?? "").trim().slice(0, 500);
    const cover = typeof b.cover === "string" && /^https:\/\//.test(b.cover) ? b.cover.slice(0, 2048) : null;
    const ts = now();
    // One live broadcast per host: end the previous session first.
    await endStream(db, null, user.id);
    const inserted = await db.prepare(
      "INSERT INTO f_live__streams (owner_id, title, cover, intro, status, is_live, is_broadcasting, session, started_at, created_at, updated_at) " +
      "VALUES (?,?,?,?,1,1,0,?,?,?,?,?) RETURNING id"
    ).bind(user.id, title || `${user.display_name ?? "Happy Live"}`, cover, intro,
      crypto.randomUUID(), ts, ts, ts).first<{ id: number }>();
    const stream = await getStream(db, Number(inserted?.id));
    return ok(deps, stream ? streamRow(stream) : { id: inserted?.id }, 201);
  }
  if (path === "/api/v1/live/streams/end" && method === "POST") {
    const b = await body(request);
    const id = Number(b.stream_id ?? b.id ?? 0) || null;
    const ended = await endStream(db, id, user.id);
    return ok(deps, { ended });
  }
  if (path === "/api/v1/live/streams/taps" && method === "POST") {
    if (throttled(`taps-min:${user.id}`, 120, 60_000))
      return deps.json({ ok: false, error: "too_many_requests" }, 429);
    const b = await body(request);
    const streamId = Number(b.stream_id ?? b.room_id ?? b.id ?? 0);
    const count = Math.min(50, Math.max(1, Math.trunc(Number(b.count) || 1)));
    if (!streamId) return deps.json({ ok: false, error: "invalid_stream" }, 400);
    if (throttled(`taps-sec:${user.id}`, 5, 1000))
      return deps.json({ ok: false, error: "too_many_requests" }, 429);
    await db.prepare(
      "UPDATE f_live__streams SET taps_total=taps_total+?, hot=hot+?, updated_at=? WHERE id=? AND is_live=1"
    ).bind(count, count, now(), streamId).run();
    const row = await db.prepare("SELECT taps_total FROM f_live__streams WHERE id=? LIMIT 1")
      .bind(streamId).first<{ taps_total: number }>();
    return ok(deps, { stream_id: streamId, taps_total: Number(row?.taps_total ?? 0) });
  }
  if (path === "/api/v1/live/reports" && method === "POST") {
    if (throttled(`live-report:${user.id}`, 5, 60_000))
      return deps.json({ ok: false, error: "too_many_requests" }, 429);
    const b = await body(request);
    const reported = String(b.user_id ?? "").trim();
    const type = ["functional_problem", "suggestion", "recharge", "other"].includes(String(b.type))
      ? String(b.type) : "other";
    const details = String(b.details ?? "").trim();
    if (!reported || reported === user.id || details.length < 10 || details.length > 2000)
      return deps.json({ ok: false, error: "invalid_report", message: "يرجى إدخال جميع التفاصيل" }, 400);
    const ts = now();
    await db.prepare(
      "INSERT INTO f_live__reports (user_id, reported_user_id, stream_id, type, details, image, created_at, updated_at) VALUES (?,?,?,?,?,?,?,?)"
    ).bind(user.id, reported, Number(b.stream_id) || null, type, details,
      typeof b.image === "string" ? b.image.slice(0, 2048) : null, ts, ts).run();
    return ok(deps, { reported: true }, 201);
  }

  const m = path.match(/^\/api\/v1\/live\/streams\/(\d+)(?:\/(enter|token|heartbeat|messages|admins|kick|bans))?(?:\/([^/]+))?$/);
  if (!m) return deps.json({ ok: false, error: "not_found" }, 404);
  const streamId = Number(m[1]);
  const action = m[2] ?? "";
  const stream = await getStream(db, streamId);
  if (!stream) return deps.json({ ok: false, error: "stream_not_found" }, 404);
  const isHost = String(stream.owner_id) === user.id;

  if (!action && method === "PATCH") {
    if (!isHost) return deps.json({ ok: false, error: "permission_denied" }, 403);
    const b = await body(request);
    const title = b.title === undefined && b.name === undefined
      ? String(stream.title) : String(b.title ?? b.name ?? "").trim().slice(0, 100);
    const intro = b.intro === undefined ? String(stream.intro ?? "") : String(b.intro).trim().slice(0, 500);
    const commentClosed = b.is_comment_closed === undefined
      ? Number(stream.is_comment_closed ?? 0) : (b.is_comment_closed ? 1 : 0);
    await db.prepare(
      "UPDATE f_live__streams SET title=?, intro=?, is_comment_closed=?, updated_at=? WHERE id=?"
    ).bind(title, intro, commentClosed, now(), streamId).run();
    const fresh = await getStream(db, streamId);
    return ok(deps, fresh ? streamRow(fresh) : {});
  }
  if (action === "enter" && method === "POST") {
    const ban = await streamBan(db, streamId, user.id);
    if (ban) return deps.json({
      ok: false, error: ban.kicked_until ? "stream_kicked" : "stream_banned",
      message: ban.kicked_until ? "تم طردك من هذا البث" : "تم حظرك من هذا البث",
      kicked_until: ban.kicked_until ?? null,
    }, 403);
    if (!isHost && Number(stream.is_live) === 1) {
      const inserted = await db.prepare(
        "INSERT OR IGNORE INTO live_session_viewers (room_id, user_id, created_at) VALUES (?,?,?)"
      ).bind(streamId, user.id, now()).run();
      if ((inserted.meta?.changes ?? 0) === 1)
        await db.prepare("UPDATE f_live__streams SET live_viewers_total=live_viewers_total+1, updated_at=? WHERE id=?")
          .bind(now(), streamId).run();
    }
    const fresh = await getStream(db, streamId);
    return ok(deps, fresh ? streamRow(fresh) : {});
  }
  if (action === "token" && method === "POST") {
    const ban = await streamBan(db, streamId, user.id);
    if (ban) return deps.json({ ok: false, error: "stream_banned" }, 403);
    const b = await body(request);
    const publish = isHost && b.publish !== false;
    const uid = Number(user.happy_id);
    if (!Number.isSafeInteger(uid) || uid < 1 || uid > 2147483647)
      return deps.json({ ok: false, error: "invalid_user_id" }, 400);
    const channel = "hllive" + (await deps.sha256(String(streamId))).slice(0, 26);
    const issued = await deps.agoraToken(channel, uid, publish);
    if (!issued)
      return deps.json({ ok: false, error: "live_engine_unavailable", message: "خدمة البث غير متاحة حاليًا" }, 503);
    if (publish)
      await db.prepare("UPDATE f_live__streams SET is_broadcasting=1, updated_at=? WHERE id=? AND is_live=1")
        .bind(now(), streamId).run();
    return ok(deps, {
      engine: "agora", appId: issued.appId, channel, uid,
      token: issued.token, publish, stream_id: streamId,
    });
  }
  if (action === "heartbeat" && method === "POST") {
    if (!isHost) return deps.json({ ok: false, error: "permission_denied" }, 403);
    const b = await body(request);
    await db.prepare("UPDATE f_live__streams SET is_broadcasting=?, updated_at=? WHERE id=? AND is_live=1")
      .bind(b.broadcasting === false ? 0 : 1, now(), streamId).run();
    return ok(deps, { stream_id: streamId });
  }
  if (action === "messages" && method === "GET") {
    const after = Math.max(0, Math.trunc(Number(url.searchParams.get("after")) || 0));
    const rows = await db.prepare(
      "SELECT msg.id, msg.user_id, msg.text, msg.kind, msg.created_at, p.display_name AS name, p.avatar_key AS avatar " +
      "FROM f_live__stream_messages msg LEFT JOIN profiles p ON p.user_id=msg.user_id " +
      "WHERE msg.stream_id=? AND msg.id>? ORDER BY msg.id ASC LIMIT 100"
    ).bind(streamId, after).all<Record<string, unknown>>();
    const fresh = await getStream(db, streamId);
    return ok(deps, {
      messages: rows.results ?? [],
      stream: fresh ? streamRow(fresh) : null,
    });
  }
  if (action === "messages" && method === "POST") {
    const ban = await streamBan(db, streamId, user.id);
    if (ban) return deps.json({ ok: false, error: "stream_banned", message: "تم حظرك من هذا البث" }, 403);
    if (Number(stream.is_comment_closed ?? 0) === 1 && !isHost && !(await isStreamAdmin(db, streamId, user.id)))
      return deps.json({ ok: false, error: "chat_closed", message: "التعليقات مغلقة" }, 403);
    const b = await body(request);
    const text = String(b.text ?? "").trim().slice(0, 500);
    if (!text) return deps.json({ ok: false, error: "invalid_message" }, 400);
    const inserted = await db.prepare(
      "INSERT INTO f_live__stream_messages (stream_id, user_id, text, kind, created_at) VALUES (?,?,?,'chat',?) RETURNING id"
    ).bind(streamId, user.id, text, now()).first<{ id: number }>();
    return ok(deps, { id: inserted?.id, text }, 201);
  }
  if (action === "admins" && method === "GET") {
    const rows = await db.prepare(
      "SELECT a.user_id, a.permissions, p.display_name AS name, p.avatar_key AS avatar, p.happy_id AS uid " +
      "FROM f_live__stream_admins a LEFT JOIN profiles p ON p.user_id=a.user_id WHERE a.stream_id=? ORDER BY a.id"
    ).bind(streamId).all<Record<string, unknown>>();
    return ok(deps, (rows.results ?? []).map((r) => ({
      ...r, permissions: r.permissions ? safeJson(String(r.permissions)) : null,
    })));
  }
  if (action === "admins" && (method === "POST" || method === "PATCH" || method === "DELETE")) {
    if (!isHost) return deps.json({ ok: false, error: "permission_denied" }, 403);
    const b = method === "DELETE" ? {} : await body(request);
    const targetId = String(m[3] ?? b.user_id ?? "").trim();
    if (!targetId || targetId === user.id)
      return deps.json({ ok: false, error: "invalid_user" }, 400);
    if (method === "DELETE") {
      await db.prepare("DELETE FROM f_live__stream_admins WHERE stream_id=? AND user_id=?")
        .bind(streamId, targetId).run();
      return ok(deps, { removed: true });
    }
    const permissions = b.permissions === undefined || b.permissions === null
      ? null : JSON.stringify(b.permissions);
    const ts = now();
    await db.prepare(
      "INSERT INTO f_live__stream_admins (stream_id, user_id, permissions, created_at, updated_at) VALUES (?,?,?,?,?) " +
      "ON CONFLICT(stream_id, user_id) DO UPDATE SET permissions=excluded.permissions, updated_at=excluded.updated_at"
    ).bind(streamId, targetId, permissions, ts, ts).run();
    return ok(deps, { admin: true });
  }
  if (action === "kick" && method === "POST") {
    const admin = await isStreamAdmin(db, streamId, user.id);
    if (!isHost && !admin) return deps.json({ ok: false, error: "permission_denied" }, 403);
    const b = await body(request);
    const targetId = String(b.user_id ?? "").trim();
    const minutes = Math.trunc(Number(b.minutes) || 0);
    if (!targetId || targetId === String(stream.owner_id))
      return deps.json({ ok: false, error: "invalid_user" }, 400);
    const ts = now();
    const kickedUntil = minutes > 0 ? new Date(Date.now() + minutes * 60_000).toISOString() : null;
    await db.batch([
      db.prepare(
        "INSERT INTO f_live__stream_bans (stream_id, user_id, source, kicked_until, created_at, updated_at) VALUES (?,?,?,?,?,?) " +
        "ON CONFLICT(stream_id, user_id, source) DO UPDATE SET kicked_until=excluded.kicked_until, updated_at=excluded.updated_at"
      ).bind(streamId, targetId, isHost ? "host" : "admin", kickedUntil, ts, ts),
      db.prepare("DELETE FROM f_live__stream_admins WHERE stream_id=? AND user_id=? AND ? IS NULL")
        .bind(streamId, targetId, kickedUntil),
    ]);
    return ok(deps, { kicked: true, minutes, banned: kickedUntil === null });
  }
  if (action === "bans" && method === "GET") {
    const admin = await isStreamAdmin(db, streamId, user.id);
    if (!isHost && !admin) return deps.json({ ok: false, error: "permission_denied" }, 403);
    const rows = await db.prepare(
      "SELECT b.user_id, b.source, b.kicked_until, b.created_at, p.display_name AS name, p.avatar_key AS avatar " +
      "FROM f_live__stream_bans b LEFT JOIN profiles p ON p.user_id=b.user_id " +
      "WHERE b.stream_id=? AND (b.kicked_until IS NULL OR b.kicked_until>?) ORDER BY b.id DESC"
    ).bind(streamId, now()).all<Record<string, unknown>>();
    return ok(deps, rows.results ?? []);
  }
  if (action === "bans" && method === "DELETE") {
    const admin = await isStreamAdmin(db, streamId, user.id);
    if (!isHost && !admin) return deps.json({ ok: false, error: "permission_denied" }, 403);
    const targetId = String(m[3] ?? "").trim();
    await db.prepare("DELETE FROM f_live__stream_bans WHERE stream_id=? AND user_id=?")
      .bind(streamId, targetId).run();
    return ok(deps, { unbanned: true });
  }
  return deps.json({ ok: false, error: "not_found" }, 404);
}

async function endStream(db: D1Database, streamId: number | null, ownerId: string): Promise<boolean> {
  const rows = await db.prepare(
    "SELECT id, owner_id, taps_total FROM f_live__streams WHERE owner_id=? AND is_live=1 AND (? IS NULL OR id=?)"
  ).bind(ownerId, streamId, streamId).all<{ id: number; owner_id: string; taps_total: number }>()
    .catch(() => ({ results: [] as { id: number; owner_id: string; taps_total: number }[] }));
  const ts = now();
  for (const r of rows.results ?? []) {
    await db.batch([
      db.prepare("INSERT INTO live_tap_totals (room_id, owner_id, total, created_at, updated_at) VALUES (?,?,?,?,?)")
        .bind(r.id, r.owner_id, Number(r.taps_total ?? 0), ts, ts),
      db.prepare("DELETE FROM live_session_viewers WHERE room_id=?").bind(r.id),
      db.prepare("UPDATE f_live__streams SET is_live=0, is_broadcasting=0, status=2, ended_at=?, updated_at=? WHERE id=?")
        .bind(ts, ts, r.id),
    ]);
  }
  return (rows.results ?? []).length > 0;
}

// ---------- Gifts ----------
const GIFT_SELECT =
  "SELECT g.id, g.name, g.icon_emoji AS iconEmoji, g.media_url AS mediaUrl, g.media_type AS mediaType, " +
  "g.thumbnail_url AS thumbnailUrl, g.sound_url AS soundUrl, g.duration_seconds AS durationSeconds, " +
  "g.coin_price AS coinPrice, g.coin_price AS price, g.is_active AS isActive, g.sort_order AS sortOrder, " +
  "g.category, g.gift_category_id AS giftCategoryId, g.vip_level AS vipLevel, g.hot, g.music_gift AS musicGift " +
  "FROM gift_catalog g ";

async function handleGifts(
  request: Request, db: D1Database, deps: LgDeps, user: LgUser, path: string, url: URL
): Promise<Response> {
  const method = request.method;
  if (path === "/api/v1/gift-categories" && method === "GET") {
    const rows = await db.prepare(
      "SELECT id, title, type, sort FROM gift_categories ORDER BY sort, id"
    ).all<Record<string, unknown>>().catch(() => ({ results: [] as Record<string, unknown>[] }));
    return ok(deps, (rows.results ?? []).map((r) => ({
      ...r, title: safeJson(String(r.title ?? "{}")) ?? {},
    })));
  }
  if (path === "/api/v1/gifts/v2" && method === "GET") {
    const type = (url.searchParams.get("type") ?? "").trim();
    let rows: Record<string, unknown>[];
    if (type === "most_used") {
      const r = await db.prepare(
        GIFT_SELECT + "JOIN gift_logs l ON l.gift_id=g.id AND l.sender_id=? " +
        "WHERE g.is_active=1 GROUP BY g.id ORDER BY COUNT(*) DESC, MAX(l.created_at) DESC LIMIT 100"
      ).bind(user.id).all<Record<string, unknown>>();
      rows = r.results ?? [];
    } else if (type === "bag") {
      const r = await db.prepare(
        GIFT_SELECT.replace("FROM gift_catalog g ", "FROM gift_catalog g ") +
        "JOIN user_gifts ug ON ug.gift_id=g.id AND ug.user_id=? AND ug.quantity>0 " +
        "AND (ug.expire IS NULL OR ug.expire>?) WHERE g.is_active=1 ORDER BY ug.updated_at DESC"
      ).bind(user.id, now()).all<Record<string, unknown>>();
      const bag = await db.prepare(
        "SELECT gift_id, quantity, expire FROM user_gifts WHERE user_id=? AND quantity>0"
      ).bind(user.id).all<{ gift_id: string; quantity: number; expire: string | null }>();
      const byId = new Map((bag.results ?? []).map((x) => [x.gift_id, x]));
      rows = (r.results ?? []).map((g) => ({
        ...g, bag: true,
        quantity: byId.get(String(g.id))?.quantity ?? 0,
        expire: byId.get(String(g.id))?.expire ?? null,
      }));
    } else {
      const categoryId = Number(type) || 0;
      const r = await db.prepare(
        GIFT_SELECT + "WHERE g.is_active=1 AND (g.starts_at IS NULL OR g.starts_at<=?) " +
        "AND (g.ends_at IS NULL OR g.ends_at>=?) AND (?='' OR g.category=? OR g.gift_category_id=?) " +
        "ORDER BY g.hot DESC, g.sort_order, g.created_at LIMIT 300"
      ).bind(now(), now(), type, type, categoryId).all<Record<string, unknown>>();
      rows = r.results ?? [];
    }
    const banners = await db.prepare(
      "SELECT * FROM f_gifts__banner_ranges WHERE status=1 ORDER BY min_coins"
    ).all<Record<string, unknown>>().catch(() => ({ results: [] as Record<string, unknown>[] }));
    const wallet = await db.prepare("SELECT balance FROM user_wallets WHERE user_id=? LIMIT 1")
      .bind(user.id).first<{ balance: number }>().catch(() => null);
    return deps.json({
      ok: true, success: 1, message: "",
      data: rows, gifts: rows, banners: banners.results ?? [],
      balance: Number(wallet?.balance ?? 0),
      total_gift_price: Number(await setting(db, "total_gift_price")) || 2000,
    });
  }
  if (path === "/api/v1/gifts/bag" && method === "GET") {
    const rows = await db.prepare(
      "SELECT ug.gift_id AS id, ug.quantity, ug.expire, g.name, g.icon_emoji AS iconEmoji, " +
      "g.media_url AS mediaUrl, g.media_type AS mediaType, g.coin_price AS coinPrice " +
      "FROM user_gifts ug JOIN gift_catalog g ON g.id=ug.gift_id " +
      "WHERE ug.user_id=? AND ug.quantity>0 AND (ug.expire IS NULL OR ug.expire>?) ORDER BY ug.updated_at DESC"
    ).bind(user.id, now()).all<Record<string, unknown>>();
    return ok(deps, rows.results ?? []);
  }
  if (path === "/api/v1/my_gifts" && method === "GET") {
    const target = (url.searchParams.get("user_id") ?? user.id).trim() || user.id;
    const rows = await db.prepare(
      "SELECT l.*, ps.display_name AS sender_name, pr.display_name AS receiver_name " +
      "FROM gift_logs l LEFT JOIN profiles ps ON ps.user_id=l.sender_id " +
      "LEFT JOIN profiles pr ON pr.user_id=l.receiver_id " +
      "WHERE l.sender_id=? OR l.receiver_id=? ORDER BY l.id DESC LIMIT 200"
    ).bind(target, target).all<Record<string, unknown>>();
    return ok(deps, rows.results ?? []);
  }
  if (path === "/api/v1/get-users-support" && method === "GET") {
    const target = (url.searchParams.get("user_id") ?? user.id).trim() || user.id;
    const rows = await db.prepare(
      "SELECT l.sender_id AS user_id, SUM(l.total) AS total, COUNT(*) AS gifts_count, " +
      "p.display_name AS name, p.avatar_key AS avatar, p.happy_id AS uid " +
      "FROM gift_logs l LEFT JOIN profiles p ON p.user_id=l.sender_id " +
      "WHERE l.receiver_id=? GROUP BY l.sender_id ORDER BY total DESC LIMIT 100"
    ).bind(target).all<Record<string, unknown>>();
    return ok(deps, rows.results ?? []);
  }
  if (path === "/api/v1/gifts/v2/send" && method === "POST") {
    if (throttled(`gift-send:${user.id}`, 120, 60_000))
      return deps.json({ ok: false, error: "too_many_requests" }, 429);
    const kill = await setting(db, "close_open_gifts");
    if (kill === "0" || kill === "stopped" || kill === "false")
      return deps.json({ ok: false, error: "gifts_closed", message: "إرسال الهدايا متوقف حاليًا" }, 503);
    const b = await body(request);
    const place = String(b.place ?? "live");
    const placeId = String(b.place_id ?? b.placeId ?? "").trim();
    const giftId = String(b.id ?? b.giftId ?? "").trim();
    const toUid = String(b.toUid ?? b.recipientUserId ?? "").trim();
    const num = Math.min(1000, Math.max(1, Math.trunc(Number(b.num ?? b.quantity) || 1)));
    const fromBag = b.from_bag === true || b.fromBag === true;
    const idempotencyKey = String(
      request.headers.get("Idempotency-Key") ?? b.idempotencyKey ?? crypto.randomUUID()
    ).slice(0, 120);
    if (!giftId || !toUid || toUid === user.id)
      return deps.json({ ok: false, error: "invalid_gift_request", message: "يرجى اختيار مستخدم واحد على الأقل." }, 400);
    const duplicate = await db.prepare(
      "SELECT id, total FROM gift_logs WHERE sender_id=? AND idempotency_key=? LIMIT 1"
    ).bind(user.id, idempotencyKey).first<{ id: number; total: number }>().catch(() => null);
    if (duplicate) return ok(deps, { id: duplicate.id, total: duplicate.total, duplicate: true });
    const gift = await db.prepare(
      "SELECT id, name, coin_price, vip_level FROM gift_catalog WHERE id=? AND is_active=1 LIMIT 1"
    ).bind(giftId).first<{ id: string; name: string; coin_price: number; vip_level: number }>();
    if (!gift) return deps.json({ ok: false, error: "gift_not_available", message: "لم يتم العثور على اهداء !!" }, 404);
    let streamId: number | null = null;
    let roomId: string | null = null;
    if (place === "live") {
      streamId = Number(placeId) || null;
      const stream = streamId ? await getStream(db, streamId) : null;
      if (!stream || Number(stream.is_live) !== 1)
        return deps.json({ ok: false, error: "stream_not_live" }, 404);
    } else if (place === "room") {
      roomId = placeId || null;
    } else {
      return deps.json({ ok: false, error: "gift_place_unknown" }, 400);
    }
    const total = gift.coin_price * num;
    const split = await db.prepare(
      "SELECT app_percent, recipient_percent FROM gift_revenue_settings WHERE id='current' LIMIT 1"
    ).first<{ app_percent: number; recipient_percent: number }>().catch(() => null);
    const recipientObtain = Math.floor(total * Number(split?.recipient_percent ?? 70) / 100);
    const platformObtain = total - recipientObtain;
    const ts = now();
    const statements: D1PreparedStatement[] = [];
    if (fromBag) {
      statements.push(db.prepare(
        "UPDATE user_gifts SET quantity=quantity-?, updated_at=? WHERE user_id=? AND gift_id=? AND quantity>=? AND (expire IS NULL OR expire>?)"
      ).bind(num, ts, user.id, giftId, num, ts));
    } else {
      statements.push(db.prepare(
        "UPDATE user_wallets SET balance=balance-?, updated_at=? WHERE user_id=? AND balance>=?"
      ).bind(total, ts, user.id, total));
    }
    statements.push(
      db.prepare(
        "INSERT INTO gift_logs (gift_id, gift_name, gift_num, gift_price, total, sender_id, receiver_id, room_id, stream_id, platform_obtain, receiver_obtain, source_type, idempotency_key, created_at) " +
        "SELECT ?,?,?,?,?,?,?,?,?,?,?,?,?,? WHERE changes()=1"
      ).bind(gift.id, gift.name, num, gift.coin_price, total, user.id, toUid,
        roomId, streamId, platformObtain, recipientObtain, place, idempotencyKey, ts),
      db.prepare(
        "INSERT INTO user_wallets (user_id, balance, updated_at) SELECT ?, ?, ? WHERE EXISTS (SELECT 1 FROM gift_logs WHERE sender_id=? AND idempotency_key=?) " +
        "ON CONFLICT(user_id) DO UPDATE SET balance=balance+excluded.balance, updated_at=excluded.updated_at"
      ).bind(toUid, recipientObtain, ts, user.id, idempotencyKey),
    );
    if (streamId)
      statements.push(db.prepare(
        "UPDATE f_live__streams SET diamonds=diamonds+?, hot=hot+?, updated_at=? WHERE id=? AND EXISTS (SELECT 1 FROM gift_logs WHERE sender_id=? AND idempotency_key=?)"
      ).bind(total, total, ts, streamId, user.id, idempotencyKey));
    const results = await db.batch(statements);
    if ((results[0]?.meta?.changes ?? 0) !== 1)
      return deps.json({
        ok: false,
        error: fromBag ? "bag_gift_unavailable" : "insufficient_balance",
        message: fromBag ? "هدية الحقيبة غير متاحة" : "رصيدك من العملات غير كافٍ",
      }, 400);
    const wallet = await db.prepare("SELECT balance FROM user_wallets WHERE user_id=? LIMIT 1")
      .bind(user.id).first<{ balance: number }>().catch(() => null);
    const threshold = Number(await setting(db, "total_gift_price")) || 2000;
    return ok(deps, {
      gift: { id: gift.id, name: gift.name, price: gift.coin_price },
      num, total, balance: Number(wallet?.balance ?? 0),
      banner: total >= threshold,
      message: `${num} x أرسل هدية قيمتها ${total} إلى المستلم`,
    });
  }
  return deps.json({ ok: false, error: "not_found" }, 404);
}

// ---------- Panel ----------
async function handleAdmin(
  request: Request, db: D1Database, deps: LgDeps, path: string
): Promise<Response> {
  const actor = await deps.authenticatedAdmin(request, db);
  if (!actor) return deps.json({ ok: false, error: "authentication_required" }, 401);
  const canManage = actor.role === "owner" || actor.role === "admin";
  const method = request.method;
  const url = new URL(request.url);

  if (path === "/api/v1/admin/live-rooms" && method === "GET") {
    if (!deps.hasAdminPermission(actor, "dashboard.read"))
      return deps.json({ error: "permission_denied" }, 403);
    const rows = await db.prepare(STREAM_SELECT + "ORDER BY s.is_live DESC, s.id DESC LIMIT 300")
      .all<Record<string, unknown>>();
    return deps.json({ ok: true, rows: (rows.results ?? []).map(streamRow) });
  }
  const roomMatch = path.match(/^\/api\/v1\/admin\/live-rooms\/(\d+)$/);
  if (roomMatch && method === "GET") {
    if (!deps.hasAdminPermission(actor, "dashboard.read"))
      return deps.json({ error: "permission_denied" }, 403);
    const stream = await getStream(db, Number(roomMatch[1]));
    if (!stream) return deps.json({ error: "not_found" }, 404);
    const [admins, seats, viewers] = await Promise.all([
      db.prepare("SELECT a.user_id, p.display_name AS name FROM f_live__stream_admins a LEFT JOIN profiles p ON p.user_id=a.user_id WHERE a.stream_id=?")
        .bind(Number(roomMatch[1])).all<Record<string, unknown>>(),
      db.prepare("SELECT * FROM f_live__stream_seats WHERE stream_id=? ORDER BY position")
        .bind(Number(roomMatch[1])).all<Record<string, unknown>>(),
      db.prepare("SELECT COUNT(*) AS n FROM live_session_viewers WHERE room_id=?")
        .bind(Number(roomMatch[1])).first<{ n: number }>(),
    ]);
    return deps.json({
      ok: true, stream: streamRow(stream),
      admins: admins.results ?? [], seats: seats.results ?? [],
      viewers_now: Number(viewers?.n ?? 0),
    });
  }
  if (roomMatch && (method === "PATCH" || method === "DELETE")) {
    if (!canManage) return deps.json({ error: "permission_denied" }, 403);
    const id = Number(roomMatch[1]);
    if (method === "DELETE") {
      const stream = await getStream(db, id);
      if (stream) await endStream(db, id, String(stream.owner_id));
      await db.prepare("DELETE FROM f_live__streams WHERE id=?").bind(id).run();
      return deps.json({ ok: true });
    }
    const b = await body(request);
    const stream = await getStream(db, id);
    if (!stream) return deps.json({ error: "not_found" }, 404);
    await db.prepare(
      "UPDATE f_live__streams SET title=?, intro=?, numid=?, is_top=?, pin=?, updated_at=? WHERE id=?"
    ).bind(
      b.title === undefined ? stream.title : String(b.title).slice(0, 100),
      b.intro === undefined ? stream.intro : String(b.intro).slice(0, 500),
      b.numid === undefined ? stream.numid : (String(b.numid).trim() || null),
      b.is_top === undefined ? stream.is_top : (b.is_top ? 1 : 0),
      b.pin === undefined ? stream.pin : (b.pin ? 1 : 0),
      now(), id,
    ).run();
    return deps.json({ ok: true });
  }
  if (path === "/api/v1/admin/live-rooms" && method === "POST") {
    if (!canManage) return deps.json({ error: "permission_denied" }, 403);
    const b = await body(request);
    const ownerRef = String(b.owner_id ?? "").trim();
    const owner = await db.prepare(
      "SELECT u.id FROM users u LEFT JOIN profiles p ON p.user_id=u.id WHERE u.id=? OR p.happy_id=? LIMIT 1"
    ).bind(ownerRef, ownerRef).first<{ id: string }>().catch(() => null);
    if (!owner || !String(b.title ?? "").trim())
      return deps.json({ error: "invalid_stream", message: "صاحب البث واسم البث مطلوبان" }, 400);
    const ts = now();
    const inserted = await db.prepare(
      "INSERT INTO f_live__streams (owner_id, numid, title, cover, intro, status, is_live, is_broadcasting, is_top, pin, created_at, updated_at) " +
      "VALUES (?,?,?,?,?,1,0,0,?,?,?,?,?) RETURNING id"
    ).bind(owner.id, String(b.numid ?? "").trim() || null, String(b.title).slice(0, 100),
      typeof b.cover === "string" ? b.cover.slice(0, 2048) : null,
      String(b.intro ?? "").slice(0, 500), b.is_top ? 1 : 0, b.pin ? 1 : 0, ts, ts)
      .first<{ id: number }>();
    return deps.json({ ok: true, id: inserted?.id }, 201);
  }
  if (path === "/api/v1/admin/live-reports" && method === "GET") {
    if (!deps.hasAdminPermission(actor, "dashboard.read"))
      return deps.json({ error: "permission_denied" }, 403);
    const rows = await db.prepare(
      "SELECT r.*, pu.display_name AS reporter_name, pr.display_name AS reported_name " +
      "FROM f_live__reports r LEFT JOIN profiles pu ON pu.user_id=r.user_id " +
      "LEFT JOIN profiles pr ON pr.user_id=r.reported_user_id ORDER BY r.id DESC LIMIT 300"
    ).all<Record<string, unknown>>();
    return deps.json({ ok: true, rows: rows.results ?? [] });
  }
  if (path === "/api/v1/admin/live-engine-settings") {
    if (method === "GET") {
      if (!deps.hasAdminPermission(actor, "dashboard.read"))
        return deps.json({ error: "permission_denied" }, 403);
      const keys = ["live.utd_stream.base_url", "live.utd_stream.app_key",
        "live.utd_stream.server_secret", "live.utd_stream.callback_secret",
        "live.show_voice_rooms"];
      const values: Record<string, string> = {};
      for (const k of keys) {
        const v = await setting(db, k);
        values[k] = k.includes("secret") ? (v ? "محفوظ - اتركه فارغًا للإبقاء عليه" : "") : (v ?? "");
      }
      return deps.json({ ok: true, settings: values, engine: "agora" });
    }
    if (method === "POST" || method === "PATCH") {
      if (!canManage) return deps.json({ error: "permission_denied" }, 403);
      const b = await body(request);
      for (const k of ["live.utd_stream.base_url", "live.utd_stream.app_key",
        "live.utd_stream.server_secret", "live.utd_stream.callback_secret"]) {
        const v = b[k];
        if (typeof v === "string" && v.trim()) await setSetting(db, k, v.trim().slice(0, 500));
      }
      if (b["live.show_voice_rooms"] !== undefined)
        await setSetting(db, "live.show_voice_rooms",
          b["live.show_voice_rooms"] === true || b["live.show_voice_rooms"] === "true" ? "true" : "false");
      return deps.json({ ok: true });
    }
  }
  if (path === "/api/v1/admin/gift-categories" && method === "GET") {
    if (!deps.hasAdminPermission(actor, "dashboard.read"))
      return deps.json({ error: "permission_denied" }, 403);
    const rows = await db.prepare(
      "SELECT c.*, (SELECT COUNT(*) FROM gift_catalog g WHERE g.gift_category_id=c.id) AS gifts_count " +
      "FROM gift_categories c ORDER BY c.sort, c.id"
    ).all<Record<string, unknown>>();
    return deps.json({ ok: true, rows: (rows.results ?? []).map((r) => ({
      ...r, title: safeJson(String(r.title ?? "{}")) ?? {},
    })) });
  }
  if (path === "/api/v1/admin/gift-categories" && method === "POST") {
    if (!canManage) return deps.json({ error: "permission_denied" }, 403);
    const b = await body(request);
    const title = typeof b.title === "string" ? { ar: b.title } : (b.title ?? {});
    const ts = now();
    const inserted = await db.prepare(
      "INSERT INTO gift_categories (title, type, sort, created_at, updated_at) VALUES (?,?,?,?,?) RETURNING id"
    ).bind(JSON.stringify(title), String(b.type ?? "normal").slice(0, 40),
      Math.trunc(Number(b.sort) || 0), ts, ts).first<{ id: number }>();
    return deps.json({ ok: true, id: inserted?.id }, 201);
  }
  const catMatch = path.match(/^\/api\/v1\/admin\/gift-categories\/(\d+)$/);
  if (catMatch && (method === "PATCH" || method === "DELETE")) {
    if (!canManage) return deps.json({ error: "permission_denied" }, 403);
    if (method === "DELETE") {
      await db.prepare("DELETE FROM gift_categories WHERE id=?").bind(Number(catMatch[1])).run();
      return deps.json({ ok: true });
    }
    const b = await body(request);
    const current = await db.prepare("SELECT * FROM gift_categories WHERE id=? LIMIT 1")
      .bind(Number(catMatch[1])).first<Record<string, unknown>>();
    if (!current) return deps.json({ error: "not_found" }, 404);
    const title = b.title === undefined ? current.title
      : JSON.stringify(typeof b.title === "string" ? { ar: b.title } : b.title);
    await db.prepare("UPDATE gift_categories SET title=?, type=?, sort=?, updated_at=? WHERE id=?")
      .bind(title, b.type === undefined ? current.type : String(b.type).slice(0, 40),
        b.sort === undefined ? current.sort : Math.trunc(Number(b.sort) || 0),
        now(), Number(catMatch[1])).run();
    return deps.json({ ok: true });
  }
  if (path === "/api/v1/admin/gift-summary" && method === "GET") {
    if (!deps.hasAdminPermission(actor, "dashboard.read"))
      return deps.json({ error: "permission_denied" }, 403);
    const [totals, top] = await Promise.all([
      db.prepare(
        "SELECT COUNT(*) AS sends, COALESCE(SUM(total),0) AS total_coins, " +
        "COALESCE(SUM(platform_obtain),0) AS platform_coins, COALESCE(SUM(receiver_obtain),0) AS receiver_coins FROM gift_logs"
      ).first<Record<string, unknown>>().catch(() => null),
      db.prepare(
        "SELECT gift_id, gift_name, COUNT(*) AS sends, SUM(total) AS total FROM gift_logs " +
        "GROUP BY gift_id, gift_name ORDER BY total DESC LIMIT 20"
      ).all<Record<string, unknown>>().catch(() => ({ results: [] as Record<string, unknown>[] })),
    ]);
    return deps.json({ ok: true, totals: totals ?? {}, top: top.results ?? [] });
  }
  if (path === "/api/v1/admin/gift-banner-ranges" && method === "GET") {
    if (!deps.hasAdminPermission(actor, "dashboard.read"))
      return deps.json({ error: "permission_denied" }, 403);
    const rows = await db.prepare("SELECT * FROM f_gifts__banner_ranges ORDER BY min_coins")
      .all<Record<string, unknown>>();
    return deps.json({ ok: true, rows: rows.results ?? [] });
  }
  if (path === "/api/v1/admin/gift-banner-ranges" && method === "POST") {
    if (!canManage) return deps.json({ error: "permission_denied" }, 403);
    const b = await body(request);
    const ts = now();
    const inserted = await db.prepare(
      "INSERT INTO f_gifts__banner_ranges (min_coins, max_coins, banner_image, image_type, status, created_at, updated_at) " +
      "VALUES (?,?,?,?,?,?,?) RETURNING id"
    ).bind(Math.max(0, Math.trunc(Number(b.min_coins) || 0)),
      Math.max(0, Math.trunc(Number(b.max_coins) || 0)),
      typeof b.banner_image === "string" ? b.banner_image.slice(0, 2048) : null,
      String(b.image_type ?? "image").slice(0, 20), b.status === false ? 0 : 1, ts, ts)
      .first<{ id: number }>();
    return deps.json({ ok: true, id: inserted?.id }, 201);
  }
  const rangeMatch = path.match(/^\/api\/v1\/admin\/gift-banner-ranges\/(\d+)$/);
  if (rangeMatch && (method === "PATCH" || method === "DELETE")) {
    if (!canManage) return deps.json({ error: "permission_denied" }, 403);
    if (method === "DELETE") {
      await db.prepare("DELETE FROM f_gifts__banner_ranges WHERE id=?").bind(Number(rangeMatch[1])).run();
      return deps.json({ ok: true });
    }
    const b = await body(request);
    const current = await db.prepare("SELECT * FROM f_gifts__banner_ranges WHERE id=? LIMIT 1")
      .bind(Number(rangeMatch[1])).first<Record<string, unknown>>();
    if (!current) return deps.json({ error: "not_found" }, 404);
    await db.prepare(
      "UPDATE f_gifts__banner_ranges SET min_coins=?, max_coins=?, banner_image=?, image_type=?, status=?, updated_at=? WHERE id=?"
    ).bind(
      b.min_coins === undefined ? current.min_coins : Math.max(0, Math.trunc(Number(b.min_coins) || 0)),
      b.max_coins === undefined ? current.max_coins : Math.max(0, Math.trunc(Number(b.max_coins) || 0)),
      b.banner_image === undefined ? current.banner_image : String(b.banner_image).slice(0, 2048),
      b.image_type === undefined ? current.image_type : String(b.image_type).slice(0, 20),
      b.status === undefined ? current.status : (b.status ? 1 : 0),
      now(), Number(rangeMatch[1]),
    ).run();
    return deps.json({ ok: true });
  }
  if (path === "/api/v1/admin/gift-settings") {
    if (method === "GET") {
      if (!deps.hasAdminPermission(actor, "dashboard.read"))
        return deps.json({ error: "permission_denied" }, 403);
      return deps.json({ ok: true, settings: {
        close_open_gifts: await setting(db, "close_open_gifts"),
        total_gift_price: await setting(db, "total_gift_price"),
        gift_combo_normal: await setting(db, "gift_combo_normal"),
        gift_combo_lucky: await setting(db, "gift_combo_lucky"),
      } });
    }
    if (method === "POST" || method === "PATCH") {
      if (!canManage) return deps.json({ error: "permission_denied" }, 403);
      const b = await body(request);
      if (b.close_open_gifts !== undefined)
        await setSetting(db, "close_open_gifts",
          b.close_open_gifts === true || b.close_open_gifts === "1" || b.close_open_gifts === 1 ? "1" : "0");
      if (b.total_gift_price !== undefined) {
        const v = Math.trunc(Number(b.total_gift_price));
        if (!Number.isFinite(v) || v < 0)
          return deps.json({ error: "invalid_total_gift_price" }, 400);
        await setSetting(db, "total_gift_price", String(v));
      }
      for (const k of ["gift_combo_normal", "gift_combo_lucky"]) {
        if (b[k] === undefined) continue;
        const v = Math.trunc(Number(b[k]));
        if (!Number.isFinite(v) || v < 0 || v > 60)
          return deps.json({ error: "invalid_combo", message: "مدة الكومبو يجب أن تكون رقمًا صحيحًا من 0 إلى 60 ثانية." }, 400);
        await setSetting(db, k, String(v));
      }
      return deps.json({ ok: true });
    }
  }
  void url;
  return deps.json({ error: "not_found" }, 404);
}
