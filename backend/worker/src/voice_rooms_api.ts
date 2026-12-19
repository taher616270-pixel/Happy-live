// Voice rooms 1.5.201 + Moments delivery for the web track, reinstalled
// from feature-voice-rooms exactly: the same route names as
// server/Routes/api.php (check-room, rooms/*, enter_room, quit_room,
// up-microphone, leave-microphone, kick_microphone, mute_microphone,
// unmute_microphone, lock_microphone_place, unlock_microphone_place,
// admins, black-list, comment_status, chat_tabs, change_room_mode,
// rooms/change-mic-mode, room-countries, room_category/types,
// room_settings, rooms/level-badges, ranking/one-room,
// change-room-effect), the RoomModeService catalogue (party 16, seats12,
// topCenter 9 default, cinema, seats2, seats22, eight, seats8, star20,
// star30, star40), the panel screens of feature.json (rooms, categories,
// room-settings, room-levels, bans-rooms, room-reports, filter-rooms)
// and the theme looks. Statistics read the same D1 tables the rooms
// write (0078). The only renamed thing is the app name: Happy Live.

export type VoiceRoomsUser = { id: string; display_name: string | null };
export type VoiceRoomsAdmin = { id: string; username: string; display_name: string; role: string };
export type VoiceRoomsDeps = {
  json: (data: unknown, status?: number) => Response;
  authenticatedUser: (request: Request, db: D1Database) => Promise<VoiceRoomsUser | null>;
  authenticatedAdmin: (request: Request, db: D1Database) => Promise<VoiceRoomsAdmin | null>;
  hasAdminPermission: (actor: VoiceRoomsAdmin, permission: string) => boolean;
};

export const ROOM_MODES = [
  { id: "1", name: "party", seats: 16, label: "16 Seats", enabled: 1 },
  { id: "2", name: "seats12", seats: 12, label: "12 Seats", enabled: 1 },
  { id: "3", name: "topCenter", seats: 9, label: "9 Seats", enabled: 1 },
  { id: "5", name: "cinema", seats: 9, label: "Cinema", enabled: 1 },
  { id: "6", name: "seats2", seats: 2, label: "Date - 2 seats", enabled: 1 },
  { id: "7", name: "seats22", seats: 22, label: "22 Seats", enabled: 1 },
  { id: "8", name: "eight", seats: 8, label: "Arab Majlis", enabled: 1 },
  { id: "9", name: "seats8", seats: 8, label: "Couples (CP) - 8 seats", enabled: 1 },
  { id: "10", name: "star20", seats: 20, label: "20 Seats", enabled: 1 },
  { id: "11", name: "star30", seats: 30, label: "30 Seats", enabled: 1 },
  { id: "12", name: "star40", seats: 40, label: "40 Seats", enabled: 1 }
];

const ADMIN_PERMISSIONS = [
  "kick", "ban", "mute", "kick_mic", "lock_seats", "music",
  "mic_requests", "chat", "invite_mic", "background"
];

async function readBody(request: Request): Promise<Record<string, unknown>> {
  try {
    const body = await request.json();
    return body && typeof body === "object" && !Array.isArray(body)
      ? body as Record<string, unknown> : {};
  } catch { return {}; }
}

function str(body: Record<string, unknown>, ...keys: string[]): string {
  for (const key of keys) {
    const value = body[key];
    if (typeof value === "string" && value.trim()) return value.trim();
    if (typeof value === "number") return String(value);
  }
  return "";
}

async function settings(db: D1Database): Promise<Record<string, string>> {
  const defaults: Record<string, string> = {
    "voice_rooms.enabled": "1",
    "voice_rooms.default_mode": "3",
    "voice_rooms.modes": JSON.stringify(ROOM_MODES),
    "voice_rooms.paid_room_fee": "0",
    "voice_rooms.max_admins": "10",
    "voice_rooms.looks": JSON.stringify({
      home: "classic", card: "classic", header: "classic", controls: "classic",
      visitors: "classic", room_layout: "classic", top_bar: "classic",
      comments: "classic", bottom_bar: "classic", header_image: "classic"
    }),
    "moments.enabled": "1"
  };
  try {
    const rows = await db.prepare("SELECT key, value FROM voice_room_settings")
      .all<{ key: string; value: string }>();
    for (const row of rows.results ?? []) defaults[row.key] = row.value;
  } catch { /* 0078 not applied yet */ }
  return defaults;
}

function modesOf(all: Record<string, string>) {
  try {
    const parsed = JSON.parse(all["voice_rooms.modes"] || "[]");
    if (Array.isArray(parsed) && parsed.length) {
      return ROOM_MODES.map((mode) => {
        const row = parsed.find((r: { id?: unknown }) => String(r?.id) === mode.id);
        return { ...mode, enabled: row ? Number(row.enabled) !== 0 : true };
      });
    }
  } catch { /* fall through */ }
  return ROOM_MODES.map((mode) => ({ ...mode, enabled: true }));
}

type RoomRow = {
  id: string; room_code: string | null; owner_user_id: string; name: string;
  description: string; image_url: string | null; visibility: string; status: string;
  mode?: string; category_id?: string | null; lang?: string; country?: string;
  background?: string; password?: string; is_hot?: number; is_popular?: number;
  is_recommended?: number; is_pinned?: number; comment_status?: number;
  chat_tabs_enabled?: number; mic_mode?: string; room_rule?: string; locked?: number;
  owner_name?: string | null; owner_image?: string | null;
  visitors_count?: number; created_at: string;
};

const ROOM_SELECT =
  "SELECT r.*, p.display_name AS owner_name, p.avatar_key AS owner_image, " +
  "(SELECT COUNT(*) FROM voice_room_visitors v WHERE v.room_id = r.id AND v.exited_at IS NULL) AS visitors_count " +
  "FROM rooms r LEFT JOIN profiles p ON p.user_id = r.owner_user_id ";

async function roomById(db: D1Database, id: string): Promise<RoomRow | null> {
  try {
    return await db.prepare(ROOM_SELECT + "WHERE r.id = ? OR r.room_code = ? LIMIT 1")
      .bind(id, id).first<RoomRow>();
  } catch {
    return await db.prepare(
      "SELECT r.*, p.display_name AS owner_name, p.avatar_key AS owner_image, 0 AS visitors_count " +
      "FROM rooms r LEFT JOIN profiles p ON p.user_id = r.owner_user_id WHERE r.id = ? OR r.room_code = ? LIMIT 1"
    ).bind(id, id).first<RoomRow>();
  }
}

function roomJson(row: RoomRow) {
  const mode = ROOM_MODES.find((m) => m.id === String(row.mode ?? "3")) ?? ROOM_MODES[2];
  return {
    id: row.id, roomId: row.room_code ?? row.id, roomCode: row.room_code,
    name: row.name, roomDescription: row.description, description: row.description,
    cover: row.image_url, imageUrl: row.image_url, roomBackground: row.background ?? "",
    ownerId: row.owner_user_id, ownerName: row.owner_name ?? null,
    ownerImage: row.owner_image ?? null, uidOwnerRoom: row.owner_user_id,
    mode: String(row.mode ?? "3"), modeName: mode.name, seats: mode.seats,
    categoryId: row.category_id ?? null, lang: row.lang ?? "ar",
    country: row.country ?? "", visibility: row.visibility,
    isPrivate: row.visibility === "private",
    passwordStatus: Boolean(row.password) || row.visibility === "private",
    isHot: row.is_hot ?? 0, isPopular: row.is_popular ?? 0,
    isRecommended: row.is_recommended ?? 0, isPinned: row.is_pinned ?? 0,
    visitorsCount: row.visitors_count ?? 0, status: row.status,
    commentStatus: row.comment_status ?? 1,
    chatTabsEnabled: (row.chat_tabs_enabled ?? 0) === 1,
    micMode: row.mic_mode ?? "free", roomRule: row.room_rule ?? "",
    locked: (row.locked ?? 0) === 1, createdAt: row.created_at
  };
}

async function isRoomAdmin(db: D1Database, room: RoomRow, userId: string): Promise<boolean> {
  if (room.owner_user_id === userId) return true;
  const row = await db.prepare(
    "SELECT 1 AS ok FROM room_moderators WHERE room_id = ? AND user_id = ? LIMIT 1"
  ).bind(room.id, userId).first().catch(() => null);
  return Boolean(row);
}

async function microphones(db: D1Database, room: RoomRow) {
  const mode = ROOM_MODES.find((m) => m.id === String(room.mode ?? "3")) ?? ROOM_MODES[2];
  let rows: { seat_number: number; user_id: string | null; is_locked: number; is_muted: number; name: string | null; image: string | null }[] = [];
  try {
    const result = await db.prepare(
      "SELECT m.seat_number, m.user_id, m.is_locked, m.is_muted, p.display_name AS name, p.avatar_key AS image " +
      "FROM voice_room_microphones m LEFT JOIN profiles p ON p.user_id = m.user_id WHERE m.room_id = ? ORDER BY m.seat_number ASC"
    ).bind(room.id).all<typeof rows[number]>();
    rows = result.results ?? [];
  } catch { /* 0078 not applied yet */ }
  const bySeat = new Map(rows.map((r) => [r.seat_number, r]));
  return Array.from({ length: mode.seats + 1 }, (_, index) => {
    const seat = index + 1;
    const row = bySeat.get(seat);
    return {
      seat, place: seat, userId: row?.user_id ?? null,
      name: row?.name ?? null, image: row?.image ?? null,
      isLocked: (row?.is_locked ?? 0) === 1, isMuted: (row?.is_muted ?? 0) === 1,
      isOwnerSeat: seat === 1
    };
  });
}

export async function handleVoiceRoomsApi(
  request: Request,
  env: { DB?: D1Database },
  deps: VoiceRoomsDeps
): Promise<Response | null> {
  const url = new URL(request.url);
  const path = url.pathname;
  const mine = path.startsWith("/api/v1/rooms") || path === "/api/v1/check-room"
    || path === "/api/v1/change_room_mode" || path === "/api/v1/room-countries"
    || path.startsWith("/api/v1/room_category") || path === "/api/v1/room_settings"
    || path === "/api/v1/ranking/one-room" || path === "/api/v1/change-room-effect"
    || path === "/api/v1/stream/token" || path.startsWith("/api/v1/moments")
    || path.startsWith("/api/v1/admin/voice-rooms")
    || path.startsWith("/api/v1/admin/moments");
  // Old room routes live in index.ts (the public rooms list the reverted
  // 581abe7 page loads without an Authorization header, Agora token, seats,
  // chat, gifts, moderation, upgrade, streams); never swallow them here.
  // Only the exact list GET falls through: creating a room (POST /rooms)
  // stays authenticated in this handler.
  if ((path === "/api/v1/rooms" && request.method === "GET")
    || /^\/api\/v1\/rooms\/[^/]+\/(agora-token|seats|seat-stream|chat-stream|chat-session|messages|announcement|battle|gifts\/send|settings|moderation|upgrade)$/.test(path)
    || path === "/api/v1/rooms/recommended" || path === "/api/v1/rooms/recent"
    || /^\/api\/v1\/rooms\/by-code\/\d{7,8}$/.test(path)) return null;
  if (!mine) return null;
  if (!env.DB) return deps.json({ error: "database_unavailable" }, 503);
  const db = env.DB;
  const now = new Date().toISOString();
  const all = await settings(db);
  const modes = modesOf(all);

  // ---------- panel (feature.json screens) ----------
  if (path.startsWith("/api/v1/admin/")) {
    const actor = await deps.authenticatedAdmin(request, db);
    if (!actor) return deps.json({ error: "authentication_required" }, 401);
    const canWrite = actor.role === "owner" || actor.role === "admin";
    if (request.method !== "GET" && !canWrite) {
      return deps.json({ error: "permission_denied" }, 403);
    }
    if (path === "/api/v1/admin/voice-rooms/stats" && request.method === "GET") {
      if (!deps.hasAdminPermission(actor, "dashboard.read")) {
        return deps.json({ error: "permission_denied" }, 403);
      }
      const one = async (sql: string) => {
        try { return (await db.prepare(sql).first<{ total: number }>())?.total ?? 0; }
        catch { return 0; }
      };
      const [rooms, active, closed, visitors, bans, reports, categories, moments, top] =
        await Promise.all([
          one("SELECT COUNT(*) AS total FROM rooms"),
          one("SELECT COUNT(*) AS total FROM rooms WHERE status = 'active'"),
          one("SELECT COUNT(*) AS total FROM rooms WHERE status <> 'active'"),
          one("SELECT COUNT(*) AS total FROM voice_room_visitors WHERE exited_at IS NULL"),
          one("SELECT COUNT(*) AS total FROM bans_rooms"),
          one("SELECT COUNT(*) AS total FROM voice_room_reports WHERE status = 'pending'"),
          one("SELECT COUNT(*) AS total FROM voice_room_categories"),
          one("SELECT COUNT(*) AS total FROM posts WHERE status = 'published'"),
          db.prepare(
            "SELECT r.id, r.name, r.room_code AS roomCode, COALESCE(SUM(t.score),0) AS score " +
            "FROM rooms r LEFT JOIN voice_room_top_users t ON t.room_id = r.id " +
            "GROUP BY r.id ORDER BY score DESC LIMIT 10"
          ).all().then((r) => r.results ?? []).catch(() => [])
        ]);
      return deps.json({
        ok: true,
        stats: { rooms, active, closed, visitors, bans, pendingReports: reports, categories, moments },
        modes, topRooms: top
      });
    }
    if (path === "/api/v1/admin/moments/stats" && request.method === "GET") {
      const one = async (sql: string) => {
        try { return (await db.prepare(sql).first<{ total: number }>())?.total ?? 0; }
        catch { return 0; }
      };
      const [moments, likes, comments] = await Promise.all([
        one("SELECT COUNT(*) AS total FROM posts WHERE status = 'published'"),
        one("SELECT COUNT(*) AS total FROM post_likes"),
        one("SELECT COUNT(*) AS total FROM post_comments")
      ]);
      return deps.json({ ok: true, stats: { moments, likes, comments } });
    }
    if ((path === "/api/v1/admin/voice-rooms/rooms"
      || path === "/api/v1/admin/voice-rooms/filter-rooms") && request.method === "GET") {
      const q = (url.searchParams.get("q") || "").trim();
      const rows = await db.prepare(
        ROOM_SELECT + "WHERE (? = '' OR r.name LIKE ? OR r.room_code LIKE ?) " +
        "ORDER BY r.is_pinned DESC, r.created_at DESC LIMIT 200"
      ).bind(q, `%${q}%`, `%${q}%`).all<RoomRow>().catch(async () =>
        db.prepare(
          "SELECT r.*, p.display_name AS owner_name, p.avatar_key AS owner_image, 0 AS visitors_count " +
          "FROM rooms r LEFT JOIN profiles p ON p.user_id = r.owner_user_id ORDER BY r.created_at DESC LIMIT 200"
        ).all<RoomRow>());
      return deps.json({ ok: true, rooms: (rows.results ?? []).map(roomJson) });
    }
    const roomAction = path.match(/^\/api\/v1\/admin\/voice-rooms\/rooms\/([^/]+)\/(pin|close|open|delete|microphones)$/);
    if (roomAction) {
      const room = await roomById(db, decodeURIComponent(roomAction[1]));
      if (!room) return deps.json({ error: "room_not_found" }, 404);
      const action = roomAction[2];
      if (action === "microphones" && request.method === "GET") {
        return deps.json({ ok: true, room: roomJson(room), microphones: await microphones(db, room) });
      }
      if (request.method !== "POST") return deps.json({ error: "method" }, 405);
      if (action === "pin") {
        await db.prepare("UPDATE rooms SET is_pinned = CASE WHEN is_pinned = 1 THEN 0 ELSE 1 END, updated_at = ? WHERE id = ?")
          .bind(now, room.id).run();
      } else if (action === "close") {
        await db.prepare("UPDATE rooms SET status = 'closed', updated_at = ? WHERE id = ?").bind(now, room.id).run();
      } else if (action === "open") {
        await db.prepare("UPDATE rooms SET status = 'active', updated_at = ? WHERE id = ?").bind(now, room.id).run();
        await db.prepare("DELETE FROM bans_rooms WHERE room_id = ?").bind(room.id).run().catch(() => undefined);
      } else {
        await db.prepare("UPDATE rooms SET status = 'deleted', updated_at = ? WHERE id = ?").bind(now, room.id).run();
      }
      return deps.json({ ok: true, room: roomJson((await roomById(db, room.id)) ?? room) });
    }
    if (path === "/api/v1/admin/voice-rooms/categories") {
      if (request.method === "GET") {
        const rows = await db.prepare(
          "SELECT * FROM voice_room_categories ORDER BY sort_order ASC, name ASC"
        ).all().catch(() => ({ results: [] }));
        return deps.json({ ok: true, categories: rows.results ?? [] });
      }
      if (request.method === "POST") {
        const body = await readBody(request);
        const name = str(body, "name");
        if (!name) return deps.json({ error: "name_required" }, 400);
        const id = str(body, "id") || crypto.randomUUID();
        await db.prepare(
          "INSERT INTO voice_room_categories (id, name, icon_url, sort_order, enabled, created_at, updated_at) " +
          "VALUES (?, ?, ?, ?, ?, ?, ?) ON CONFLICT(id) DO UPDATE SET name = excluded.name, " +
          "icon_url = excluded.icon_url, sort_order = excluded.sort_order, enabled = excluded.enabled, updated_at = excluded.updated_at"
        ).bind(id, name, str(body, "iconUrl", "icon_url"),
          Number(body.sortOrder ?? body.sort_order ?? 0) || 0,
          body.enabled === false || body.enabled === 0 ? 0 : 1, now, now).run();
        return deps.json({ ok: true, id });
      }
    }
    const categoryDelete = path.match(/^\/api\/v1\/admin\/voice-rooms\/categories\/([^/]+)$/);
    if (categoryDelete && request.method === "DELETE") {
      await db.prepare("DELETE FROM voice_room_categories WHERE id = ?")
        .bind(decodeURIComponent(categoryDelete[1])).run();
      return deps.json({ ok: true });
    }
    if (path === "/api/v1/admin/voice-rooms/bans-rooms") {
      if (request.method === "GET") {
        const rows = await db.prepare(
          "SELECT b.*, r.name AS room_name, r.room_code FROM bans_rooms b JOIN rooms r ON r.id = b.room_id ORDER BY b.created_at DESC"
        ).all().catch(() => ({ results: [] }));
        return deps.json({ ok: true, bans: rows.results ?? [] });
      }
      if (request.method === "POST") {
        const body = await readBody(request);
        const room = await roomById(db, str(body, "roomId", "room_id", "id"));
        if (!room) return deps.json({ error: "room_not_found" }, 404);
        await db.prepare(
          "INSERT INTO bans_rooms (id, room_id, reason, banned_by_admin_id, created_at) VALUES (?, ?, ?, ?, ?) " +
          "ON CONFLICT(room_id) DO UPDATE SET reason = excluded.reason"
        ).bind(crypto.randomUUID(), room.id, str(body, "reason"), actor.id, now).run();
        await db.prepare("UPDATE rooms SET status = 'closed', updated_at = ? WHERE id = ?").bind(now, room.id).run();
        return deps.json({ ok: true });
      }
    }
    const banDelete = path.match(/^\/api\/v1\/admin\/voice-rooms\/bans-rooms\/([^/]+)$/);
    if (banDelete && request.method === "DELETE") {
      const room = await roomById(db, decodeURIComponent(banDelete[1]));
      await db.prepare("DELETE FROM bans_rooms WHERE room_id = ? OR id = ?")
        .bind(room?.id ?? "", decodeURIComponent(banDelete[1])).run();
      if (room) {
        await db.prepare("UPDATE rooms SET status = 'active', updated_at = ? WHERE id = ?").bind(now, room.id).run();
      }
      return deps.json({ ok: true });
    }
    if (path === "/api/v1/admin/voice-rooms/room-settings") {
      if (request.method === "GET") {
        return deps.json({ ok: true, settings: all, modes, looks: JSON.parse(all["voice_rooms.looks"] || "{}") });
      }
      if (request.method === "PATCH" || request.method === "POST") {
        const body = await readBody(request);
        const entries: [string, string][] = [];
        if (Array.isArray(body.modes)) {
          const next = ROOM_MODES.map((mode) => {
            const row = (body.modes as { id?: unknown; enabled?: unknown }[])
              .find((r) => String(r?.id) === mode.id);
            return { ...mode, enabled: row && Number(row.enabled) === 0 ? 0 : 1 };
          });
          if (!next.some((m) => m.enabled === 1)) {
            return deps.json({ error: "one_layout_mode_must_stay_on" }, 400);
          }
          entries.push(["voice_rooms.modes", JSON.stringify(next)]);
        }
        for (const key of ["voice_rooms.enabled", "voice_rooms.default_mode",
          "voice_rooms.paid_room_fee", "voice_rooms.max_admins", "moments.enabled"]) {
          if (body[key] !== undefined) entries.push([key, String(body[key])]);
        }
        if (body.looks && typeof body.looks === "object") {
          entries.push(["voice_rooms.looks", JSON.stringify(body.looks)]);
        }
        for (const [key, value] of entries) {
          await db.prepare(
            "INSERT INTO voice_room_settings (key, value, updated_at, updated_by_admin_id) VALUES (?, ?, ?, ?) " +
            "ON CONFLICT(key) DO UPDATE SET value = excluded.value, updated_at = excluded.updated_at, updated_by_admin_id = excluded.updated_by_admin_id"
          ).bind(key, value, now, actor.id).run();
        }
        const fresh = await settings(db);
        return deps.json({ ok: true, settings: fresh, modes: modesOf(fresh) });
      }
    }
    if (path === "/api/v1/admin/voice-rooms/room-levels") {
      if (request.method === "GET") {
        const rows = await db.prepare(
          "SELECT * FROM voice_room_levels ORDER BY level ASC"
        ).all().catch(() => ({ results: [] }));
        return deps.json({ ok: true, levels: rows.results ?? [] });
      }
      if (request.method === "POST") {
        const body = await readBody(request);
        const level = Math.trunc(Number(body.level));
        if (!Number.isFinite(level) || level < 1) return deps.json({ error: "invalid_level" }, 400);
        await db.prepare(
          "INSERT INTO voice_room_levels (id, level, name, exp_required, badge_url, created_at, updated_at) " +
          "VALUES (?, ?, ?, ?, ?, ?, ?) ON CONFLICT(level) DO UPDATE SET name = excluded.name, " +
          "exp_required = excluded.exp_required, badge_url = excluded.badge_url, updated_at = excluded.updated_at"
        ).bind(crypto.randomUUID(), level, str(body, "name") || `مستوى ${level}`,
          Math.max(0, Math.trunc(Number(body.expRequired ?? body.exp_required ?? 0)) || 0),
          str(body, "badgeUrl", "badge_url"), now, now).run();
        return deps.json({ ok: true });
      }
    }
    const levelDelete = path.match(/^\/api\/v1\/admin\/voice-rooms\/room-levels\/([^/]+)$/);
    if (levelDelete && request.method === "DELETE") {
      await db.prepare("DELETE FROM voice_room_levels WHERE id = ? OR level = ?")
        .bind(decodeURIComponent(levelDelete[1]), Number(levelDelete[1]) || -1).run();
      return deps.json({ ok: true });
    }
    if (path === "/api/v1/admin/voice-rooms/room-reports" && request.method === "GET") {
      const rows = await db.prepare(
        "SELECT vr.*, r.name AS room_name, p.display_name AS reporter_name FROM voice_room_reports vr " +
        "JOIN rooms r ON r.id = vr.room_id LEFT JOIN profiles p ON p.user_id = vr.reporter_user_id " +
        "ORDER BY vr.created_at DESC LIMIT 200"
      ).all().catch(() => ({ results: [] }));
      return deps.json({ ok: true, reports: rows.results ?? [] });
    }
    const reportPatch = path.match(/^\/api\/v1\/admin\/voice-rooms\/room-reports\/([^/]+)$/);
    if (reportPatch && (request.method === "PATCH" || request.method === "POST")) {
      const body = await readBody(request);
      const status = str(body, "status");
      if (!["pending", "reviewed", "dismissed"].includes(status)) {
        return deps.json({ error: "invalid_status" }, 400);
      }
      await db.prepare("UPDATE voice_room_reports SET status = ?, updated_at = ? WHERE id = ?")
        .bind(status, now, decodeURIComponent(reportPatch[1])).run();
      return deps.json({ ok: true });
    }
    return deps.json({ error: "not_found" }, 404);
  }

  // ---------- app ----------
  const user = await deps.authenticatedUser(request, db);
  if (!user) return deps.json({ error: "authentication_required" }, 401);
  const body = request.method === "GET" ? {} : await readBody(request);

  if (path === "/api/v1/room_settings" && request.method === "GET") {
    const categories = await db.prepare(
      "SELECT * FROM voice_room_categories WHERE enabled = 1 ORDER BY sort_order ASC"
    ).all().catch(() => ({ results: [] }));
    return deps.json({
      ok: true, enabled: all["voice_rooms.enabled"] !== "0",
      defaultMode: all["voice_rooms.default_mode"], modes,
      looks: JSON.parse(all["voice_rooms.looks"] || "{}"),
      categories: categories.results ?? [],
      paidRoomFee: Number(all["voice_rooms.paid_room_fee"]) || 0,
      maxAdmins: Number(all["voice_rooms.max_admins"]) || 10,
      momentsEnabled: all["moments.enabled"] !== "0", appName: "Happy Live"
    });
  }
  if (path === "/api/v1/room_category/types" && request.method === "GET") {
    const rows = await db.prepare(
      "SELECT * FROM voice_room_categories WHERE enabled = 1 ORDER BY sort_order ASC"
    ).all().catch(() => ({ results: [] }));
    return deps.json({ ok: true, types: rows.results ?? [], categories: rows.results ?? [] });
  }
  if (path === "/api/v1/room-countries" && request.method === "GET") {
    const rows = await db.prepare(
      "SELECT country, COUNT(*) AS rooms FROM rooms WHERE status = 'active' AND country <> '' GROUP BY country ORDER BY rooms DESC"
    ).all().catch(() => ({ results: [] }));
    return deps.json({ ok: true, countries: rows.results ?? [] });
  }
  if (path === "/api/v1/rooms/level-badges" && request.method === "GET") {
    const rows = await db.prepare(
      "SELECT level, name, exp_required AS expRequired, badge_url AS badge FROM voice_room_levels ORDER BY level ASC"
    ).all().catch(() => ({ results: [] }));
    return deps.json({ ok: true, badges: rows.results ?? [] });
  }

  // Moments (اللحظات): the feed the app calls Moments, on the posts tables.
  if (path.startsWith("/api/v1/moments")) {
    if (all["moments.enabled"] === "0") return deps.json({ error: "moments_disabled" }, 403);
    if (path === "/api/v1/moments" && request.method === "GET") {
      const rows = await db.prepare(
        "SELECT p.id, p.content, p.created_at AS createdAt, p.user_id AS userId, " +
        "pr.display_name AS authorName, pr.avatar_key AS authorImage, " +
        "(SELECT COUNT(*) FROM post_likes l WHERE l.post_id = p.id) AS likes, " +
        "(SELECT COUNT(*) FROM post_comments c WHERE c.post_id = p.id) AS comments, " +
        "EXISTS(SELECT 1 FROM post_likes l WHERE l.post_id = p.id AND l.user_id = ?) AS liked " +
        "FROM posts p LEFT JOIN profiles pr ON pr.user_id = p.user_id " +
        "WHERE p.status = 'published' ORDER BY p.created_at DESC LIMIT 100"
      ).bind(user.id).all().catch(() => ({ results: [] }));
      return deps.json({ ok: true, moments: rows.results ?? [] });
    }
    if (path === "/api/v1/moments" && request.method === "POST") {
      const content = str(body, "content", "text");
      if (!content || content.length > 2000) return deps.json({ error: "invalid_content" }, 400);
      const id = crypto.randomUUID();
      await db.prepare(
        "INSERT INTO posts (id, user_id, content, status, created_at, updated_at) VALUES (?, ?, ?, 'published', ?, ?)"
      ).bind(id, user.id, content, now, now).run();
      return deps.json({ ok: true, moment: { id, content, createdAt: now, userId: user.id } }, 201);
    }
    const moment = path.match(/^\/api\/v1\/moments\/([^/]+)(\/like|\/comments)?$/);
    if (moment) {
      const id = decodeURIComponent(moment[1]);
      if (moment[2] === "/like" && request.method === "POST") {
        const existing = await db.prepare(
          "SELECT 1 AS ok FROM post_likes WHERE post_id = ? AND user_id = ?"
        ).bind(id, user.id).first().catch(() => null);
        if (existing) {
          await db.prepare("DELETE FROM post_likes WHERE post_id = ? AND user_id = ?").bind(id, user.id).run();
        } else {
          await db.prepare("INSERT OR IGNORE INTO post_likes (post_id, user_id, created_at) VALUES (?, ?, ?)")
            .bind(id, user.id, now).run();
        }
        const likes = await db.prepare("SELECT COUNT(*) AS total FROM post_likes WHERE post_id = ?")
          .bind(id).first<{ total: number }>();
        return deps.json({ ok: true, liked: !existing, likes: likes?.total ?? 0 });
      }
      if (moment[2] === "/comments" && request.method === "GET") {
        const rows = await db.prepare(
          "SELECT c.id, c.content, c.created_at AS createdAt, c.user_id AS userId, " +
          "pr.display_name AS authorName, pr.avatar_key AS authorImage FROM post_comments c " +
          "LEFT JOIN profiles pr ON pr.user_id = c.user_id WHERE c.post_id = ? ORDER BY c.created_at ASC LIMIT 200"
        ).bind(id).all().catch(() => ({ results: [] }));
        return deps.json({ ok: true, comments: rows.results ?? [] });
      }
      if (moment[2] === "/comments" && request.method === "POST") {
        const content = str(body, "content", "text");
        if (!content || content.length > 500) return deps.json({ error: "invalid_content" }, 400);
        const commentId = crypto.randomUUID();
        await db.prepare(
          "INSERT INTO post_comments (id, post_id, user_id, content, created_at) VALUES (?, ?, ?, ?, ?)"
        ).bind(commentId, id, user.id, content, now).run();
        return deps.json({ ok: true, comment: { id: commentId, content, createdAt: now } }, 201);
      }
      if (!moment[2] && request.method === "DELETE") {
        await db.prepare("UPDATE posts SET status = 'deleted', updated_at = ? WHERE id = ? AND user_id = ?")
          .bind(now, id, user.id).run();
        return deps.json({ ok: true });
      }
    }
    return deps.json({ error: "not_found" }, 404);
  }

  if (all["voice_rooms.enabled"] === "0") return deps.json({ error: "voice_rooms_disabled" }, 403);

  const myRoom = async () => db.prepare(
    ROOM_SELECT + "WHERE r.owner_user_id = ? ORDER BY r.created_at ASC LIMIT 1"
  ).bind(user.id).first<RoomRow>().catch(() => null);

  if (path === "/api/v1/check-room" && request.method === "POST") {
    const room = await myRoom();
    return deps.json({ ok: true, hasRoom: Boolean(room), room: room ? roomJson(room) : null });
  }
  if (path === "/api/v1/rooms" && request.method === "GET") {
    const category = url.searchParams.get("category") || "";
    const q = (url.searchParams.get("q") || "").trim();
    const rows = await db.prepare(
      ROOM_SELECT + "WHERE r.status = 'active' AND r.visibility = 'public' " +
      "AND (? = '' OR r.category_id = ?) AND (? = '' OR r.name LIKE ? OR r.room_code LIKE ?) " +
      "ORDER BY r.is_pinned DESC, r.is_recommended DESC, r.is_hot DESC, visitors_count DESC, r.created_at DESC LIMIT 100"
    ).bind(category, category, q, `%${q}%`, `%${q}%`).all<RoomRow>().catch(async () =>
      db.prepare(
        "SELECT r.*, p.display_name AS owner_name, p.avatar_key AS owner_image, 0 AS visitors_count " +
        "FROM rooms r LEFT JOIN profiles p ON p.user_id = r.owner_user_id " +
        "WHERE r.status = 'active' AND r.visibility = 'public' ORDER BY r.created_at DESC LIMIT 100"
      ).all<RoomRow>());
    const mineRow = await myRoom();
    return deps.json({
      ok: true, rooms: (rows.results ?? []).map(roomJson),
      myRoom: mineRow ? roomJson(mineRow) : null, modes
    });
  }
  if ((path === "/api/v1/rooms/create" || path === "/api/v1/rooms") && request.method === "POST") {
    const existing = await myRoom();
    if (existing) return deps.json({ ok: true, existing: true, room: roomJson(existing) });
    const name = str(body, "name", "roomName");
    if (!name || name.length > 30) return deps.json({ error: "invalid_room_name" }, 400);
    const mode = modes.find((m) => m.id === str(body, "mode")) ?? modes[2];
    if (!mode.enabled) return deps.json({ error: "mode_disabled" }, 403);
    const profile = await db.prepare("SELECT avatar_key FROM profiles WHERE user_id = ? LIMIT 1")
      .bind(user.id).first<{ avatar_key: string | null }>().catch(() => null);
    const id = crypto.randomUUID();
    const roomCode = String(10000000 + Math.floor(Math.random() * 90000000));
    await db.prepare(
      "INSERT INTO rooms (id, room_code, owner_user_id, name, description, image_url, visibility, status, " +
      "mode, category_id, lang, country, background, password, room_rule, created_at, updated_at) " +
      "VALUES (?, ?, ?, ?, ?, ?, ?, 'active', ?, ?, ?, ?, ?, ?, ?, ?, ?)"
    ).bind(id, roomCode, user.id, name, str(body, "description", "roomDescription").slice(0, 120),
      str(body, "cover", "imageUrl", "image_url") || profile?.avatar_key || null,
      str(body, "password") ? "private" : "public", mode.id,
      str(body, "categoryId", "category_id", "type") || null,
      str(body, "lang") || "ar", str(body, "country"),
      str(body, "background", "roomBackground"), str(body, "password"),
      str(body, "roomRule", "rule"), now, now).run();
    const room = await roomById(db, id);
    return deps.json({ ok: true, room: room ? roomJson(room) : { id, name } }, 201);
  }
  if ((path === "/api/v1/rooms/mine" || path === "/api/v1/rooms/room-user") && request.method === "GET") {
    const room = await myRoom();
    return deps.json({ ok: true, room: room ? roomJson(room) : null, rooms: room ? [roomJson(room)] : [] });
  }
  const userRoom = path.match(/^\/api\/v1\/rooms\/user\/([^/]+)$/);
  if (userRoom && request.method === "GET") {
    const room = await db.prepare(ROOM_SELECT + "WHERE r.owner_user_id = ? LIMIT 1")
      .bind(decodeURIComponent(userRoom[1])).first<RoomRow>().catch(() => null);
    return deps.json({ ok: true, room: room ? roomJson(room) : null });
  }
  if (path === "/api/v1/rooms/firstOfRoom" && request.method === "POST") {
    const room = await myRoom();
    return deps.json({ ok: true, room: room ? roomJson(room) : null });
  }

  // Everything below acts on one room named in the body or the path.
  const pathRoom = path.match(/^\/api\/v1\/rooms\/([^/]+)(?:\/(edit|extra-data|send-private-comment|disable-writing|comment_status|chat_tabs))?$/);
  const roomId = str(body, "roomId", "room_id", "id", "owner_id", "ownerId")
    || (pathRoom && !["create", "mine", "room-user", "level-badges", "report-user",
      "enter_room", "quit_room", "getRoomUsers", "up-microphone", "leave-microphone",
      "kick_microphone", "mute_microphone", "unmute_microphone", "lock_microphone_place",
      "unlock_microphone_place", "admins", "add_admin_to_room", "remove_admin",
      "update_admin_permissions", "black-list", "add-block", "remove-block",
      "check-admin-owner", "invite-user", "remove_pass", "firstOfRoom", "liveTime",
      "change-mic-mode", "charge_dollar_for_owner", "extra-data"].includes(pathRoom[1])
      ? decodeURIComponent(pathRoom[1]) : "");
  const room = roomId ? await roomById(db, roomId) : await myRoom();

  if (pathRoom && !pathRoom[2] && request.method === "GET" && room) {
    return deps.json({ ok: true, room: roomJson(room), microphones: await microphones(db, room) });
  }
  if ((path === "/api/v1/rooms/extra-data" || pathRoom?.[2] === "extra-data") && room) {
    const [admins, top] = await Promise.all([
      db.prepare(
        "SELECT m.user_id AS userId, p.display_name AS name, p.avatar_key AS image FROM room_moderators m " +
        "LEFT JOIN profiles p ON p.user_id = m.user_id WHERE m.room_id = ?"
      ).bind(room.id).all().then((r) => r.results ?? []).catch(() => []),
      db.prepare(
        "SELECT t.user_id AS userId, t.score, p.display_name AS name, p.avatar_key AS image " +
        "FROM voice_room_top_users t LEFT JOIN profiles p ON p.user_id = t.user_id " +
        "WHERE t.room_id = ? ORDER BY t.score DESC LIMIT 20"
      ).bind(room.id).all().then((r) => r.results ?? []).catch(() => [])
    ]);
    return deps.json({
      ok: true, room: roomJson(room), microphones: await microphones(db, room),
      admins, topUsers: top, modes
    });
  }
  if (!room && path !== "/api/v1/change-room-effect" && path !== "/api/v1/stream/token") {
    return deps.json({ error: "room_not_found" }, 404);
  }
  const admin = room ? await isRoomAdmin(db, room, user.id) : false;
  const owner = room?.owner_user_id === user.id;
  const needAdmin = () => admin ? null : deps.json({ error: "permission_denied" }, 403);
  const needOwner = () => owner ? null : deps.json({ error: "permission_denied" }, 403);

  if (path === "/api/v1/rooms/enter_room" && request.method === "POST" && room) {
    const banned = await db.prepare(
      "SELECT 1 AS ok FROM room_bans WHERE room_id = ? AND user_id = ? LIMIT 1"
    ).bind(room.id, user.id).first().catch(() => null);
    const roomBanned = await db.prepare(
      "SELECT 1 AS ok FROM bans_rooms WHERE room_id = ? LIMIT 1"
    ).bind(room.id).first().catch(() => null);
    if (banned || roomBanned) return deps.json({ error: "banned_from_room" }, 403);
    if (room.password && !owner && str(body, "password") !== room.password) {
      return deps.json({ error: "room_password_required" }, 403);
    }
    await db.prepare(
      "INSERT INTO voice_room_visitors (room_id, user_id, entered_at, exited_at) VALUES (?, ?, ?, NULL) " +
      "ON CONFLICT(room_id, user_id) DO UPDATE SET entered_at = excluded.entered_at, exited_at = NULL"
    ).bind(room.id, user.id, now).run().catch(() => undefined);
    return deps.json({
      ok: true, room: roomJson(room), microphones: await microphones(db, room),
      isOwner: owner, isAdmin: admin
    });
  }
  if (path === "/api/v1/rooms/quit_room" && request.method === "POST" && room) {
    await db.prepare(
      "UPDATE voice_room_visitors SET exited_at = ? WHERE room_id = ? AND user_id = ?"
    ).bind(now, room.id, user.id).run().catch(() => undefined);
    await db.prepare(
      "UPDATE voice_room_microphones SET user_id = NULL, updated_at = ? WHERE room_id = ? AND user_id = ?"
    ).bind(now, room.id, user.id).run().catch(() => undefined);
    return deps.json({ ok: true });
  }
  if (path === "/api/v1/rooms/getRoomUsers" && request.method === "POST" && room) {
    const rows = await db.prepare(
      "SELECT v.user_id AS userId, v.entered_at AS enteredAt, p.display_name AS name, p.avatar_key AS image " +
      "FROM voice_room_visitors v LEFT JOIN profiles p ON p.user_id = v.user_id " +
      "WHERE v.room_id = ? AND v.exited_at IS NULL ORDER BY v.entered_at ASC LIMIT 200"
    ).bind(room.id).all().catch(() => ({ results: [] }));
    return deps.json({ ok: true, users: rows.results ?? [], microphones: await microphones(db, room) });
  }
  const micAction = path.match(/^\/api\/v1\/rooms\/(up-microphone|leave-microphone|kick_microphone|mute_microphone|unmute_microphone|lock_microphone_place|unlock_microphone_place)$/);
  if (micAction && request.method === "POST" && room) {
    const action = micAction[1];
    const seat = Math.trunc(Number(body.seat ?? body.place ?? body.microphone ?? 0));
    const targetId = str(body, "userId", "user_id", "targetUserId") || user.id;
    if (action === "up-microphone") {
      const mode = modes.find((m) => m.id === String(room.mode ?? "3")) ?? modes[2];
      if (seat < 1 || seat > mode.seats + 1) return deps.json({ error: "invalid_seat" }, 400);
      const current = await db.prepare(
        "SELECT user_id, is_locked FROM voice_room_microphones WHERE room_id = ? AND seat_number = ?"
      ).bind(room.id, seat).first<{ user_id: string | null; is_locked: number }>().catch(() => null);
      if (current?.is_locked === 1 && !admin) return deps.json({ error: "seat_locked" }, 403);
      if (current?.user_id && current.user_id !== user.id) return deps.json({ error: "seat_taken" }, 409);
      await db.prepare(
        "UPDATE voice_room_microphones SET user_id = NULL, updated_at = ? WHERE room_id = ? AND user_id = ?"
      ).bind(now, room.id, user.id).run().catch(() => undefined);
      await db.prepare(
        "INSERT INTO voice_room_microphones (room_id, seat_number, user_id, is_locked, is_muted, updated_at) " +
        "VALUES (?, ?, ?, 0, 0, ?) ON CONFLICT(room_id, seat_number) DO UPDATE SET user_id = excluded.user_id, updated_at = excluded.updated_at"
      ).bind(room.id, seat, user.id, now).run();
    } else if (action === "leave-microphone") {
      await db.prepare(
        "UPDATE voice_room_microphones SET user_id = NULL, updated_at = ? WHERE room_id = ? AND user_id = ?"
      ).bind(now, room.id, user.id).run().catch(() => undefined);
    } else {
      const denied = needAdmin();
      if (denied) return denied;
      if (action === "kick_microphone") {
        await db.prepare(
          "UPDATE voice_room_microphones SET user_id = NULL, updated_at = ? WHERE room_id = ? AND user_id = ?"
        ).bind(now, room.id, targetId).run().catch(() => undefined);
      } else if (action === "mute_microphone" || action === "unmute_microphone") {
        const muted = action === "mute_microphone" ? 1 : 0;
        await db.prepare(
          "UPDATE voice_room_microphones SET is_muted = ?, updated_at = ? WHERE room_id = ? AND user_id = ?"
        ).bind(muted, now, room.id, targetId).run().catch(() => undefined);
        await db.prepare(
          "INSERT INTO room_user_controls (room_id, user_id, is_muted, muted_by, updated_at) VALUES (?, ?, ?, ?, ?) " +
          "ON CONFLICT(room_id, user_id) DO UPDATE SET is_muted = excluded.is_muted, muted_by = excluded.muted_by, updated_at = excluded.updated_at"
        ).bind(room.id, targetId, muted, user.id, now).run().catch(() => undefined);
      } else {
        if (seat < 1) return deps.json({ error: "invalid_seat" }, 400);
        const locked = action === "lock_microphone_place" ? 1 : 0;
        await db.prepare(
          "INSERT INTO voice_room_microphones (room_id, seat_number, user_id, is_locked, is_muted, updated_at) " +
          "VALUES (?, ?, NULL, ?, 0, ?) ON CONFLICT(room_id, seat_number) DO UPDATE SET is_locked = excluded.is_locked, " +
          "user_id = CASE WHEN excluded.is_locked = 1 THEN NULL ELSE voice_room_microphones.user_id END, updated_at = excluded.updated_at"
        ).bind(room.id, seat, locked, now).run();
      }
    }
    return deps.json({ ok: true, microphones: await microphones(db, room) });
  }
  if (path === "/api/v1/rooms/admins" && request.method === "POST" && room) {
    const rows = await db.prepare(
      "SELECT m.user_id AS userId, p.display_name AS name, p.avatar_key AS image, " +
      "COALESCE(vp.permissions_json, '{}') AS permissions FROM room_moderators m " +
      "LEFT JOIN profiles p ON p.user_id = m.user_id " +
      "LEFT JOIN voice_room_admin_permissions vp ON vp.room_id = m.room_id AND vp.user_id = m.user_id " +
      "WHERE m.room_id = ?"
    ).bind(room.id).all().catch(() => ({ results: [] }));
    return deps.json({ ok: true, admins: rows.results ?? [], permissions: ADMIN_PERMISSIONS });
  }
  if (path === "/api/v1/rooms/add_admin_to_room" && request.method === "POST" && room) {
    const denied = needOwner();
    if (denied) return denied;
    const targetId = str(body, "userId", "user_id");
    if (!targetId) return deps.json({ error: "user_required" }, 400);
    const count = await db.prepare("SELECT COUNT(*) AS total FROM room_moderators WHERE room_id = ?")
      .bind(room.id).first<{ total: number }>().catch(() => null);
    if ((count?.total ?? 0) >= (Number(all["voice_rooms.max_admins"]) || 10)) {
      return deps.json({ error: "max_admins_reached" }, 400);
    }
    await db.prepare(
      "INSERT OR IGNORE INTO room_moderators (room_id, user_id, assigned_by, created_at) VALUES (?, ?, ?, ?)"
    ).bind(room.id, targetId, user.id, now).run();
    return deps.json({ ok: true });
  }
  if (path === "/api/v1/rooms/remove_admin" && request.method === "POST" && room) {
    const denied = needOwner();
    if (denied) return denied;
    const targetId = str(body, "userId", "user_id");
    await db.prepare("DELETE FROM room_moderators WHERE room_id = ? AND user_id = ?")
      .bind(room.id, targetId).run();
    await db.prepare("DELETE FROM voice_room_admin_permissions WHERE room_id = ? AND user_id = ?")
      .bind(room.id, targetId).run().catch(() => undefined);
    return deps.json({ ok: true });
  }
  if (path === "/api/v1/rooms/update_admin_permissions" && request.method === "POST" && room) {
    const denied = needOwner();
    if (denied) return denied;
    const targetId = str(body, "userId", "user_id");
    const permissions = body.permissions && typeof body.permissions === "object"
      ? Object.fromEntries(Object.entries(body.permissions as Record<string, unknown>)
        .filter(([key]) => ADMIN_PERMISSIONS.includes(key))
        .map(([key, value]) => [key, value === true || value === 1 ? 1 : 0]))
      : {};
    await db.prepare(
      "INSERT INTO voice_room_admin_permissions (room_id, user_id, permissions_json, updated_at) VALUES (?, ?, ?, ?) " +
      "ON CONFLICT(room_id, user_id) DO UPDATE SET permissions_json = excluded.permissions_json, updated_at = excluded.updated_at"
    ).bind(room.id, targetId, JSON.stringify(permissions), now).run();
    return deps.json({ ok: true, permissions });
  }
  if (path === "/api/v1/rooms/black-list" && request.method === "POST" && room) {
    const rows = await db.prepare(
      "SELECT b.user_id AS userId, b.created_at AS createdAt, p.display_name AS name, p.avatar_key AS image " +
      "FROM room_bans b LEFT JOIN profiles p ON p.user_id = b.user_id WHERE b.room_id = ? ORDER BY b.created_at DESC"
    ).bind(room.id).all().catch(() => ({ results: [] }));
    return deps.json({ ok: true, banned: rows.results ?? [] });
  }
  if ((path === "/api/v1/rooms/add-block" || path === "/api/v1/rooms/remove-block")
    && request.method === "POST" && room) {
    const denied = needAdmin();
    if (denied) return denied;
    const targetId = str(body, "userId", "user_id");
    if (path.endsWith("add-block")) {
      await db.prepare(
        "INSERT OR IGNORE INTO room_bans (room_id, user_id, banned_by, created_at) VALUES (?, ?, ?, ?)"
      ).bind(room.id, targetId, user.id, now).run();
      await db.prepare(
        "UPDATE voice_room_visitors SET exited_at = ? WHERE room_id = ? AND user_id = ?"
      ).bind(now, room.id, targetId).run().catch(() => undefined);
      await db.prepare(
        "UPDATE voice_room_microphones SET user_id = NULL, updated_at = ? WHERE room_id = ? AND user_id = ?"
      ).bind(now, room.id, targetId).run().catch(() => undefined);
    } else {
      await db.prepare("DELETE FROM room_bans WHERE room_id = ? AND user_id = ?")
        .bind(room.id, targetId).run();
    }
    return deps.json({ ok: true });
  }
  if (path === "/api/v1/rooms/kick_out_of_room" && request.method === "POST" && room) {
    const denied = needAdmin();
    if (denied) return denied;
    const targetId = str(body, "userId", "user_id");
    const minutes = Math.min(1440, Math.max(1, Math.trunc(Number(body.minutes ?? 1)) || 1));
    const until = new Date(Date.now() + minutes * 60000).toISOString();
    await db.prepare(
      "INSERT INTO room_kicks (room_id, user_id, kicked_by, kicked_until, created_at) VALUES (?, ?, ?, ?, ?) " +
      "ON CONFLICT(room_id, user_id) DO UPDATE SET kicked_until = excluded.kicked_until"
    ).bind(room.id, targetId, user.id, until, now).run().catch(() => undefined);
    await db.prepare(
      "UPDATE voice_room_visitors SET exited_at = ? WHERE room_id = ? AND user_id = ?"
    ).bind(now, room.id, targetId).run().catch(() => undefined);
    await db.prepare(
      "UPDATE voice_room_microphones SET user_id = NULL, updated_at = ? WHERE room_id = ? AND user_id = ?"
    ).bind(now, room.id, targetId).run().catch(() => undefined);
    return deps.json({ ok: true, kickedUntil: until });
  }
  if (pathRoom?.[2] === "comment_status" && request.method === "POST" && room) {
    const denied = needAdmin();
    if (denied) return denied;
    const status = body.status === 0 || body.status === false ? 0 : 1;
    await db.prepare("UPDATE rooms SET comment_status = ?, updated_at = ? WHERE id = ?")
      .bind(status, now, room.id).run();
    return deps.json({ ok: true, commentStatus: status });
  }
  if (pathRoom?.[2] === "chat_tabs" && request.method === "POST" && room) {
    const denied = needAdmin();
    if (denied) return denied;
    const enabled = body.enabled === true || body.enabled === 1 || body.status === true || body.status === 1 ? 1 : 0;
    await db.prepare("UPDATE rooms SET chat_tabs_enabled = ?, updated_at = ? WHERE id = ?")
      .bind(enabled, now, room.id).run();
    return deps.json({ ok: true, chatTabsEnabled: enabled === 1 });
  }
  if (pathRoom?.[2] === "disable-writing" && request.method === "POST" && room) {
    const denied = needAdmin();
    if (denied) return denied;
    await db.prepare("UPDATE rooms SET comment_status = 0, updated_at = ? WHERE id = ?")
      .bind(now, room.id).run();
    return deps.json({ ok: true, commentStatus: 0 });
  }
  if (path === "/api/v1/rooms/check-admin-owner" && request.method === "POST" && room) {
    return deps.json({ ok: true, isOwner: owner, isAdmin: admin });
  }
  if (path === "/api/v1/rooms/invite-user" && request.method === "POST" && room) {
    const targetId = str(body, "userId", "user_id");
    if (!targetId) return deps.json({ error: "user_required" }, 400);
    await db.prepare(
      "INSERT INTO voice_room_private_messages (id, room_id, sender_user_id, receiver_user_id, content, created_at) " +
      "VALUES (?, ?, ?, ?, ?, ?)"
    ).bind(crypto.randomUUID(), room.id, user.id, targetId,
      `دعوة إلى غرفة ${room.name}`, now).run().catch(() => undefined);
    return deps.json({ ok: true, invited: targetId, room: roomJson(room) });
  }
  if (pathRoom?.[2] === "send-private-comment" && request.method === "POST" && room) {
    const content = str(body, "content", "comment", "message");
    if (!content) return deps.json({ error: "content_required" }, 400);
    await db.prepare(
      "INSERT INTO voice_room_private_messages (id, room_id, sender_user_id, receiver_user_id, content, created_at) " +
      "VALUES (?, ?, ?, ?, ?, ?)"
    ).bind(crypto.randomUUID(), room.id, user.id, room.owner_user_id, content.slice(0, 1000), now).run();
    return deps.json({ ok: true });
  }
  if (path === "/api/v1/rooms/remove_pass" && request.method === "POST" && room) {
    const denied = needOwner();
    if (denied) return denied;
    await db.prepare(
      "UPDATE rooms SET password = '', visibility = 'public', updated_at = ? WHERE id = ?"
    ).bind(now, room.id).run();
    return deps.json({ ok: true, room: roomJson((await roomById(db, room.id)) ?? room) });
  }
  if (pathRoom?.[2] === "edit" && request.method === "POST" && room) {
    const denied = needOwner();
    if (denied) return denied;
    const mode = modes.find((m) => m.id === str(body, "mode"));
    if (mode && !mode.enabled) return deps.json({ error: "mode_disabled" }, 403);
    await db.prepare(
      "UPDATE rooms SET name = ?, description = ?, image_url = ?, mode = ?, category_id = ?, " +
      "lang = ?, country = ?, background = ?, password = ?, room_rule = ?, updated_at = ? WHERE id = ?"
    ).bind(
      (str(body, "name", "roomName") || room.name).slice(0, 30),
      str(body, "description", "roomDescription") || room.description,
      str(body, "cover", "imageUrl", "image_url") || room.image_url,
      mode?.id ?? String(room.mode ?? "3"),
      str(body, "categoryId", "category_id", "type") || room.category_id || null,
      str(body, "lang") || room.lang || "ar",
      str(body, "country") || room.country || "",
      str(body, "background", "roomBackground") || room.background || "",
      body.password !== undefined ? str(body, "password") : room.password ?? "",
      str(body, "roomRule", "rule") || room.room_rule || "",
      now, room.id).run();
    return deps.json({ ok: true, room: roomJson((await roomById(db, room.id)) ?? room) });
  }
  if (path === "/api/v1/change_room_mode" && request.method === "POST" && room) {
    const denied = needOwner();
    if (denied) return denied;
    const mode = modes.find((m) => m.id === str(body, "mode", "modeId"));
    if (!mode) return deps.json({ error: "invalid_mode" }, 400);
    if (!mode.enabled) return deps.json({ error: "mode_disabled" }, 403);
    await db.prepare("UPDATE rooms SET mode = ?, updated_at = ? WHERE id = ?")
      .bind(mode.id, now, room.id).run();
    const fresh = (await roomById(db, room.id)) ?? room;
    return deps.json({ ok: true, room: roomJson(fresh), microphones: await microphones(db, fresh) });
  }
  if (path === "/api/v1/rooms/change-mic-mode" && request.method === "POST" && room) {
    const denied = needOwner();
    if (denied) return denied;
    const micMode = str(body, "micMode", "mic_mode", "mode") || "free";
    await db.prepare("UPDATE rooms SET mic_mode = ?, updated_at = ? WHERE id = ?")
      .bind(micMode, now, room.id).run();
    return deps.json({ ok: true, micMode });
  }
  if (path === "/api/v1/rooms/liveTime" && request.method === "POST" && room) {
    const row = await db.prepare(
      "SELECT entered_at FROM voice_room_visitors WHERE room_id = ? AND user_id = ? AND exited_at IS NULL"
    ).bind(room.id, user.id).first<{ entered_at: string }>().catch(() => null);
    const seconds = row ? Math.max(0, Math.floor((Date.now() - Date.parse(row.entered_at)) / 1000)) : 0;
    return deps.json({ ok: true, liveTime: seconds, seconds });
  }
  if (path === "/api/v1/ranking/one-room" && request.method === "POST" && room) {
    const rows = await db.prepare(
      "SELECT t.user_id AS userId, t.score, p.display_name AS name, p.avatar_key AS image " +
      "FROM voice_room_top_users t LEFT JOIN profiles p ON p.user_id = t.user_id " +
      "WHERE t.room_id = ? ORDER BY t.score DESC LIMIT 50"
    ).bind(room.id).all().catch(() => ({ results: [] }));
    return deps.json({ ok: true, room: roomJson(room), board: rows.results ?? [] });
  }
  if (path === "/api/v1/rooms/report-user" && request.method === "POST" && room) {
    await db.prepare(
      "INSERT INTO voice_room_reports (id, room_id, reporter_user_id, reported_user_id, reason, status, created_at, updated_at) " +
      "VALUES (?, ?, ?, ?, ?, 'pending', ?, ?)"
    ).bind(crypto.randomUUID(), room.id, user.id,
      str(body, "userId", "user_id", "reportedUserId") || null,
      str(body, "reason", "details").slice(0, 1000), now, now).run();
    return deps.json({ ok: true }, 201);
  }
  if (path === "/api/v1/rooms/charge_dollar_for_owner" && request.method === "POST" && room) {
    const amount = Math.max(0, Math.trunc(Number(body.amount ?? body.coins ?? 0)) || 0);
    if (!amount) return deps.json({ error: "invalid_amount" }, 400);
    await db.prepare(
      "INSERT INTO voice_room_top_users (room_id, user_id, score, updated_at) VALUES (?, ?, ?, ?) " +
      "ON CONFLICT(room_id, user_id) DO UPDATE SET score = score + excluded.score, updated_at = excluded.updated_at"
    ).bind(room.id, user.id, amount, now).run().catch(() => undefined);
    return deps.json({ ok: true, amount, ownerId: room.owner_user_id });
  }
  if (path === "/api/v1/change-room-effect" && request.method === "POST") {
    const current = await db.prepare(
      "SELECT gift_animation, entrance_effect, announcement_banner FROM voice_room_effects WHERE user_id = ?"
    ).bind(user.id).first<{ gift_animation: number; entrance_effect: number; announcement_banner: number }>()
      .catch(() => null);
    const next = {
      gift_animation: body.giftAnimation !== undefined
        ? (body.giftAnimation ? 1 : 0) : current?.gift_animation ?? 1,
      entrance_effect: body.entranceEffect !== undefined
        ? (body.entranceEffect ? 1 : 0) : current?.entrance_effect ?? 1,
      announcement_banner: body.announcementBanner !== undefined
        ? (body.announcementBanner ? 1 : 0) : current?.announcement_banner ?? 1
    };
    await db.prepare(
      "INSERT INTO voice_room_effects (user_id, gift_animation, entrance_effect, announcement_banner, updated_at) " +
      "VALUES (?, ?, ?, ?, ?) ON CONFLICT(user_id) DO UPDATE SET gift_animation = excluded.gift_animation, " +
      "entrance_effect = excluded.entrance_effect, announcement_banner = excluded.announcement_banner, updated_at = excluded.updated_at"
    ).bind(user.id, next.gift_animation, next.entrance_effect, next.announcement_banner, now).run();
    return deps.json({ ok: true, effects: next });
  }
  if (path === "/api/v1/stream/token" && request.method === "POST") {
    return deps.json({
      ok: true, appName: "Happy Live",
      channel: room ? `voice_room_${room.id}` : `voice_room_${user.id}`,
      roomId: room?.id ?? null, userId: user.id,
      mode: room ? String(room.mode ?? "3") : all["voice_rooms.default_mode"]
    });
  }
  return deps.json({ error: "not_found" }, 404);
}
