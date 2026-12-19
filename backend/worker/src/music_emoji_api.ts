// Music 1.0.21 + Emoji 1.1.38 exactly as their files, on the web track.
// Music: GET music/all, GET music/user, POST music/create,
// DELETE music/{id}/user (auth + app_features.music); the uploaded file
// itself goes through the project's ImageKit upload, create registers
// its URL (audio extensions mp3/wav/m4a/aac/ogg only, url unique).
// Panel: «الموسيقى» ← «موسيقى المستخدمين» (user-music, view + delete).
// Emoji: GET v2/emojis/categories, GET v2/emojis/?emoji_category_id=
// (auth + app_features.emoji). Panel: «الرموز التعبيرية» ← «الرموز
// التعبيرية» (emojis) + «فئات الرموز التعبيرية» (emoji-categories),
// full CRUD + move (single/group). The old invented panel collections
// (music_tracks/music_categories/emoji_packs) are removed, not aliased.
export type AddonUser = { id: string; display_name: string | null };
export type AddonAdmin = { id: string; username: string; display_name: string; role: string };
export type AddonDeps = {
  json: (data: unknown, status?: number) => Response;
  authenticatedUser: (request: Request, db: D1Database) => Promise<AddonUser | null>;
  authenticatedAdmin: (request: Request, db: D1Database) => Promise<AddonAdmin | null>;
  hasAdminPermission: (actor: AddonAdmin, permission: string) => boolean;
};

const AUDIO_EXTENSIONS = ["mp3", "wav", "m4a", "aac", "ogg"];
const IMAGE_TYPES = ["svga", "alpha", "mp4", "vap", "image", "webp"];

async function setting(db: D1Database, key: string): Promise<string | null> {
  const row = await db.prepare("SELECT setting_value FROM platform_settings WHERE setting_key=? LIMIT 1")
    .bind(key).first<{ setting_value: string }>().catch(() => null);
  return row?.setting_value ?? null;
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
const now = () => new Date().toISOString();
const ok = (deps: AddonDeps, data: unknown, status = 200) =>
  deps.json({ ok: true, success: 1, message: "", data }, status);

function musicRow(r: Record<string, unknown>) {
  const url = String(r.url ?? "");
  const last = url.split("/").pop() ?? url;
  return {
    id: r.id,
    name: (r.name as string) || decodeURIComponent(last),
    url,
    image: r.image ?? null,
    user: r.user_id ? { id: r.user_id, name: r.user_name ?? null, uid: r.user_uid ?? null } : null,
    created_at: r.created_at ?? null
  };
}
const MUSIC_SELECT =
  "SELECT m.id, m.user_id, m.url, m.image, m.name, m.created_at, " +
  "p.display_name AS user_name, p.happy_id AS user_uid " +
  "FROM music m LEFT JOIN profiles p ON p.user_id = m.user_id ";

export async function handleMusicEmojiApi(
  request: Request, env: { DB?: D1Database }, deps: AddonDeps
): Promise<Response | null> {
  const url = new URL(request.url);
  const path = url.pathname;
  const isMusicApp = path === "/api/v1/music/all" || path === "/api/v1/music/user" ||
    path === "/api/v1/music/create" || /^\/api\/v1\/music\/\d+\/user$/.test(path);
  const isEmojiApp = path === "/api/v1/v2/emojis/categories" ||
    path === "/api/v1/v2/emojis" || path === "/api/v1/v2/emojis/";
  const isAdmin = path.startsWith("/api/v1/admin/user-music") ||
    path.startsWith("/api/v1/admin/emojis") || path.startsWith("/api/v1/admin/emoji-categories");
  if (!isMusicApp && !isEmojiApp && !isAdmin) return null;
  if (!env.DB) return deps.json({ ok: false, error: "database_unavailable" }, 503);
  const db = env.DB;

  if (isAdmin) {
    const actor = await deps.authenticatedAdmin(request, db);
    if (!actor) return deps.json({ ok: false, error: "authentication_required" }, 401);
    const canManage = actor.role === "owner" || actor.role === "admin";
    try {
      // ---- «موسيقى المستخدمين» (user-music): view + delete only ----
      if (path === "/api/v1/admin/user-music" && request.method === "GET") {
        if (!deps.hasAdminPermission(actor, "dashboard.read"))
          return deps.json({ error: "permission_denied" }, 403);
        const name = (url.searchParams.get("name") ?? "").trim().slice(0, 120);
        const uploaderId = (url.searchParams.get("uploader_id") ?? "").trim().slice(0, 80);
        const uploader = (url.searchParams.get("uploader") ?? "").trim().slice(0, 120);
        const date = (url.searchParams.get("date") ?? "").trim().slice(0, 10);
        const rows = await db.prepare(
          MUSIC_SELECT +
          "WHERE (?='' OR m.name LIKE ? OR m.url LIKE ?) " +
          "AND (?='' OR m.user_id=? OR p.happy_id=?) " +
          "AND (?='' OR p.display_name LIKE ? OR p.happy_id LIKE ?) " +
          "AND (?='' OR substr(m.created_at,1,10)=?) " +
          "ORDER BY m.created_at DESC LIMIT 500"
        ).bind(name, `%${name}%`, `%${name}%`, uploaderId, uploaderId, uploaderId,
          uploader, `%${uploader}%`, `%${uploader}%`, date, date)
          .all<Record<string, unknown>>();
        return deps.json({ ok: true, rows: (rows.results ?? []).map(musicRow) });
      }
      const musicDel = path.match(/^\/api\/v1\/admin\/user-music\/(\d+)$/);
      if (musicDel && request.method === "DELETE") {
        if (!canManage) return deps.json({ error: "permission_denied" }, 403);
        const r = await db.prepare("DELETE FROM music WHERE id=?").bind(Number(musicDel[1])).run();
        if ((r.meta?.changes ?? 0) !== 1) return deps.json({ error: "not_found" }, 404);
        return deps.json({ ok: true });
      }

      // ---- «فئات الرموز التعبيرية» (emoji-categories) ----
      if (path === "/api/v1/admin/emoji-categories" && request.method === "GET") {
        if (!deps.hasAdminPermission(actor, "dashboard.read"))
          return deps.json({ error: "permission_denied" }, 403);
        const rows = await db.prepare(
          "SELECT c.*, (SELECT COUNT(*) FROM emojis e WHERE e.emoji_category_id=c.id) AS emojis_count " +
          "FROM emoji_categories c ORDER BY c.sort ASC, c.id ASC"
        ).all<Record<string, unknown>>();
        return deps.json({ ok: true, rows: rows.results ?? [] });
      }
      if (path === "/api/v1/admin/emoji-categories" && request.method === "POST") {
        if (!canManage) return deps.json({ error: "permission_denied" }, 403);
        const b = await body(request);
        const title = typeof b.title === "string" ? b.title.slice(0, 1000) : "";
        if (!title) return deps.json({ error: "invalid_title" }, 400);
        const ts = now();
        const r = await db.prepare(
          "INSERT INTO emoji_categories (title,type,sort,created_at,updated_at) VALUES (?,?,?,?,?)"
        ).bind(title, typeof b.type === "string" ? b.type.slice(0, 80) : null,
          Math.trunc(Number(b.sort) || 0), ts, ts).run();
        return deps.json({ ok: true, id: r.meta?.last_row_id }, 201);
      }
      const catItem = path.match(/^\/api\/v1\/admin\/emoji-categories\/(\d+)$/);
      if (catItem && (request.method === "PATCH" || request.method === "PUT")) {
        if (!canManage) return deps.json({ error: "permission_denied" }, 403);
        const b = await body(request);
        const cur = await db.prepare("SELECT * FROM emoji_categories WHERE id=?")
          .bind(Number(catItem[1])).first<Record<string, unknown>>();
        if (!cur) return deps.json({ error: "not_found" }, 404);
        await db.prepare("UPDATE emoji_categories SET title=?,type=?,sort=?,updated_at=? WHERE id=?")
          .bind(typeof b.title === "string" && b.title ? b.title.slice(0, 1000) : cur.title,
            b.type === undefined ? cur.type : (typeof b.type === "string" ? b.type.slice(0, 80) : null),
            b.sort === undefined ? cur.sort : Math.trunc(Number(b.sort) || 0),
            now(), Number(catItem[1])).run();
        return deps.json({ ok: true });
      }
      if (catItem && request.method === "DELETE") {
        if (!canManage) return deps.json({ error: "permission_denied" }, 403);
        await db.prepare("UPDATE emojis SET emoji_category_id=NULL WHERE emoji_category_id=?")
          .bind(Number(catItem[1])).run();
        const r = await db.prepare("DELETE FROM emoji_categories WHERE id=?")
          .bind(Number(catItem[1])).run();
        if ((r.meta?.changes ?? 0) !== 1) return deps.json({ error: "not_found" }, 404);
        return deps.json({ ok: true });
      }

      // ---- «الرموز التعبيرية» (emojis) + نقل ----
      if (path === "/api/v1/admin/emojis/move" && request.method === "POST") {
        if (!canManage) return deps.json({ error: "permission_denied" }, 403);
        const b = await body(request);
        const ids = Array.isArray(b.ids) ? b.ids.map(Number).filter((n) => Number.isInteger(n) && n > 0) : [];
        const categoryId = Number(b.categoryId);
        if (!ids.length) return deps.json({ error: "invalid_ids" }, 400);
        if (!Number.isInteger(categoryId) || categoryId <= 0)
          return deps.json({ ok: false, error: "category_required", message: "يرجى اختيار الفئة" }, 400);
        const cat = await db.prepare("SELECT id FROM emoji_categories WHERE id=?")
          .bind(categoryId).first();
        if (!cat) return deps.json({ ok: false, error: "category_required", message: "يرجى اختيار الفئة" }, 400);
        const ts = now();
        await db.batch(ids.map((id) => db.prepare(
          "UPDATE emojis SET emoji_category_id=?, updated_at=? WHERE id=?"
        ).bind(categoryId, ts, id)));
        return deps.json({ ok: true, message: "تم نقل الإيموجي بنجاح", moved: ids.length });
      }
      if (path === "/api/v1/admin/emojis" && request.method === "GET") {
        if (!deps.hasAdminPermission(actor, "dashboard.read"))
          return deps.json({ error: "permission_denied" }, 403);
        const categoryId = url.searchParams.get("emoji_category_id") ?? "";
        const q = (url.searchParams.get("q") ?? "").trim().slice(0, 120);
        const rows = await db.prepare(
          "SELECT e.*, c.title AS category_title FROM emojis e " +
          "LEFT JOIN emoji_categories c ON c.id=e.emoji_category_id " +
          "WHERE (?='' OR e.emoji_category_id=?) AND (?='' OR e.name LIKE ? OR e.name_en LIKE ?) " +
          "ORDER BY e.sort ASC, e.id ASC LIMIT 1000"
        ).bind(categoryId, Number(categoryId) || 0, q, `%${q}%`, `%${q}%`)
          .all<Record<string, unknown>>();
        const cats = await db.prepare(
          "SELECT * FROM emoji_categories ORDER BY sort ASC, id ASC"
        ).all<Record<string, unknown>>();
        return deps.json({ ok: true, rows: rows.results ?? [], categories: cats.results ?? [] });
      }
      if (path === "/api/v1/admin/emojis" && request.method === "POST") {
        if (!canManage) return deps.json({ error: "permission_denied" }, 403);
        const b = await body(request);
        const emoji = typeof b.emoji === "string" ? b.emoji.trim().slice(0, 1000) : "";
        if (!emoji) return deps.json({ error: "invalid_emoji" }, 400);
        const imageType = IMAGE_TYPES.includes(String(b.image_type)) ? String(b.image_type) : "webp";
        const ts = now();
        const r = await db.prepare(
          "INSERT INTO emojis (pid,name,name_en,emoji,emoji_category_id,image_type,t_length,enable,sort,created_at,updated_at) " +
          "VALUES (?,?,?,?,?,?,?,?,?,?,?)"
        ).bind(Math.trunc(Number(b.pid) || 0),
          typeof b.name === "string" ? b.name.slice(0, 255) : null,
          typeof b.name_en === "string" ? b.name_en.slice(0, 255) : null,
          emoji,
          Number(b.emoji_category_id) > 0 ? Number(b.emoji_category_id) : null,
          imageType, Math.max(0, Math.trunc(Number(b.t_length) || 0)),
          b.enable === false || b.enable === 0 ? 0 : 1,
          Math.trunc(Number(b.sort) || 0), ts, ts).run();
        return deps.json({ ok: true, id: r.meta?.last_row_id }, 201);
      }
      const emojiItem = path.match(/^\/api\/v1\/admin\/emojis\/(\d+)$/);
      if (emojiItem && (request.method === "PATCH" || request.method === "PUT")) {
        if (!canManage) return deps.json({ error: "permission_denied" }, 403);
        const b = await body(request);
        const cur = await db.prepare("SELECT * FROM emojis WHERE id=?")
          .bind(Number(emojiItem[1])).first<Record<string, unknown>>();
        if (!cur) return deps.json({ error: "not_found" }, 404);
        const pick = (k: string, max = 1000) =>
          b[k] === undefined ? cur[k] : (typeof b[k] === "string" ? (b[k] as string).slice(0, max) : b[k]);
        await db.prepare(
          "UPDATE emojis SET pid=?,name=?,name_en=?,emoji=?,emoji_category_id=?,image_type=?,t_length=?,enable=?,sort=?,updated_at=? WHERE id=?"
        ).bind(
          b.pid === undefined ? cur.pid : Math.trunc(Number(b.pid) || 0),
          pick("name", 255), pick("name_en", 255), pick("emoji"),
          b.emoji_category_id === undefined ? cur.emoji_category_id
            : (Number(b.emoji_category_id) > 0 ? Number(b.emoji_category_id) : null),
          IMAGE_TYPES.includes(String(b.image_type)) ? String(b.image_type) : cur.image_type,
          b.t_length === undefined ? cur.t_length : Math.max(0, Math.trunc(Number(b.t_length) || 0)),
          b.enable === undefined ? cur.enable : (b.enable === false || b.enable === 0 ? 0 : 1),
          b.sort === undefined ? cur.sort : Math.trunc(Number(b.sort) || 0),
          now(), Number(emojiItem[1])).run();
        return deps.json({ ok: true });
      }
      if (emojiItem && request.method === "DELETE") {
        if (!canManage) return deps.json({ error: "permission_denied" }, 403);
        const r = await db.prepare("DELETE FROM emojis WHERE id=?").bind(Number(emojiItem[1])).run();
        if ((r.meta?.changes ?? 0) !== 1) return deps.json({ error: "not_found" }, 404);
        return deps.json({ ok: true });
      }
      return deps.json({ error: "not_found" }, 404);
    } catch (error) {
      const message = error instanceof Error ? error.message : "";
      if (/no such table/i.test(message))
        return deps.json({ ok: false, error: "migration_pending", message: "هجرة 0087 لم تُطبق على قاعدة البيانات بعد" }, 503);
      throw error;
    }
  }

  // ---- app routes ----
  const slug = isMusicApp ? "music" : "emoji";
  if (!await featureOn(db, slug)) return deps.json({ error: "not_found" }, 404);
  const viewer = await deps.authenticatedUser(request, db);
  if (!viewer) return deps.json({ ok: false, error: "authentication_required" }, 401);

  try {
    if (path === "/api/v1/music/all" && request.method === "GET") {
      const rows = await db.prepare(MUSIC_SELECT + "ORDER BY m.created_at DESC LIMIT 500")
        .all<Record<string, unknown>>();
      return ok(deps, (rows.results ?? []).map(musicRow));
    }
    if (path === "/api/v1/music/user" && request.method === "GET") {
      const rows = await db.prepare(MUSIC_SELECT + "WHERE m.user_id=? ORDER BY m.created_at DESC LIMIT 500")
        .bind(viewer.id).all<Record<string, unknown>>();
      return ok(deps, (rows.results ?? []).map(musicRow));
    }
    if (path === "/api/v1/music/create" && request.method === "POST") {
      const b = await body(request);
      const rawUrl = typeof b.url === "string" ? b.url.trim() : "";
      const name = typeof b.name === "string" ? b.name.trim().slice(0, 255) : null;
      const image = typeof b.image === "string" && b.image.trim() ? b.image.trim().slice(0, 1000) : null;
      let ext = "";
      try {
        const parsed = new URL(rawUrl);
        if (parsed.protocol !== "https:") throw new Error("scheme");
        ext = (parsed.pathname.split(".").pop() ?? "").toLowerCase();
      } catch { ext = ""; }
      if (!rawUrl || rawUrl.length > 1000 || !AUDIO_EXTENSIONS.includes(ext)) {
        return deps.json({ ok: false, success: 0, error: "music_file_not_audio",
          message: "الملف ليس ملفًا صوتيًا مسموحًا (mp3/wav/m4a/aac/ogg)" }, 422);
      }
      const ts = now();
      try {
        const r = await db.prepare(
          "INSERT INTO music (user_id,url,image,name,created_at,updated_at) VALUES (?,?,?,?,?,?)"
        ).bind(viewer.id, rawUrl, image, name, ts, ts).run();
        return deps.json({ ok: true, success: 1, message: "created successfully", id: r.meta?.last_row_id }, 201);
      } catch (error) {
        if (/unique/i.test(error instanceof Error ? error.message : ""))
          return deps.json({ ok: false, success: 0, error: "duplicate_url",
            message: "هذه الأغنية مسجّلة بالفعل" }, 422);
        throw error;
      }
    }
    const delMine = path.match(/^\/api\/v1\/music\/(\d+)\/user$/);
    if (delMine && request.method === "DELETE") {
      await db.prepare("DELETE FROM music WHERE id=? AND user_id=?")
        .bind(Number(delMine[1]), viewer.id).run();
      return deps.json({ ok: true, success: 1, message: "deleted successfully" });
    }
    if (path === "/api/v1/v2/emojis/categories" && request.method === "GET") {
      const rows = await db.prepare(
        "SELECT id,title,type FROM emoji_categories ORDER BY sort ASC, id ASC"
      ).all<{ id: number; title: string; type: string | null }>();
      const lang = (url.searchParams.get("lang") ?? "ar").slice(0, 8);
      return ok(deps, (rows.results ?? []).map((c) => {
        let title: unknown = c.title;
        try {
          const parsed = JSON.parse(c.title) as Record<string, string>;
          if (parsed && typeof parsed === "object") title = parsed[lang] ?? parsed.en ?? "";
        } catch { /* plain title */ }
        return { id: c.id, title, type: c.type };
      }));
    }
    if ((path === "/api/v1/v2/emojis" || path === "/api/v1/v2/emojis/") && request.method === "GET") {
      const categoryId = url.searchParams.get("emoji_category_id") ?? "";
      const rows = await db.prepare(
        "SELECT id,pid,name,emoji,t_length,sort,image_type FROM emojis " +
        "WHERE enable=1 AND (?='' OR emoji_category_id=?) ORDER BY sort ASC, id ASC LIMIT 1000"
      ).bind(categoryId, Number(categoryId) || 0).all<Record<string, unknown>>();
      return ok(deps, (rows.results ?? []).map((e) => ({
        id: e.id, pid: e.pid, name: e.name, emoji: e.emoji,
        t_length: e.t_length ?? 0, sort: e.sort, type: e.image_type ?? "svga"
      })));
    }
    return deps.json({ error: "not_found" }, 404);
  } catch (error) {
    const message = error instanceof Error ? error.message : "";
    if (/no such table/i.test(message))
      return deps.json({ ok: false, error: "migration_pending", message: "هجرة 0087 لم تُطبق على قاعدة البيانات بعد" }, 503);
    throw error;
  }
}
