// Admin sections that previously rendered a placeholder in the web panel
// (frontend/web/admin): regions/countries and posts. Both read and manage
// real Worker/D1 data only (profiles.country_* and posts); no new tables,
// so no D1 migration is required. Sections whose feature does not exist on
// the web track (agencies, VIP, CP, families, invite codes, recharge,
// withdrawals, room-bom, room-target, lucky-box, splash banners, events,
// emojis) were removed from the panel instead of being faked here.

export type SectionsAdmin = {
  id: string;
  username: string;
  display_name: string;
  role: string;
};

export type SectionsDeps = {
  json: (data: unknown, status?: number) => Response;
  authenticatedAdmin: (request: Request, db: D1Database) => Promise<SectionsAdmin | null>;
  hasAdminPermission: (actor: SectionsAdmin, permission: string) => boolean;
};

async function readBody(request: Request): Promise<Record<string, unknown>> {
  try {
    const body = await request.json();
    return body && typeof body === "object" && !Array.isArray(body)
      ? (body as Record<string, unknown>)
      : {};
  } catch {
    return {};
  }
}

export async function handleAdminSectionsApi(
  request: Request,
  env: { DB?: D1Database },
  deps: SectionsDeps
): Promise<Response | null> {
  const url = new URL(request.url);
  const path = url.pathname;
  if (!path.startsWith("/api/v1/admin/sections/")) return null;
  if (!env.DB) return deps.json({ error: "database_unavailable" }, 503);
  const db = env.DB;

  const actor = await deps.authenticatedAdmin(request, db);
  if (!actor) return deps.json({ error: "authentication_required" }, 401);

  // ---- Regions / countries: aggregated from real profile country data ----
  if (path === "/api/v1/admin/sections/regions" && request.method === "GET") {
    if (!deps.hasAdminPermission(actor, "dashboard.read")) {
      return deps.json({ error: "permission_denied" }, 403);
    }
    const [rows, totals] = await Promise.all([
      db
        .prepare(
          "SELECT COALESCE(NULLIF(TRIM(p.country_code), ''), '') AS countryCode, " +
            "COALESCE(NULLIF(TRIM(p.country_name), ''), '') AS countryName, " +
            "COALESCE(NULLIF(TRIM(p.country_flag), ''), '') AS countryFlag, " +
            "COUNT(*) AS users, " +
            "SUM(CASE WHEN u.status = 'active' THEN 1 ELSE 0 END) AS activeUsers " +
            "FROM profiles p INNER JOIN users u ON u.id = p.user_id " +
            "GROUP BY countryCode, countryName, countryFlag " +
            "ORDER BY users DESC, countryName ASC LIMIT 200"
        )
        .all(),
      db
        .prepare(
          "SELECT COUNT(*) AS profiles, " +
            "SUM(CASE WHEN TRIM(COALESCE(country_name, '')) = '' AND TRIM(COALESCE(country_code, '')) = '' THEN 1 ELSE 0 END) AS withoutCountry, " +
            "COUNT(DISTINCT NULLIF(TRIM(COALESCE(country_name, '')), '')) AS countries " +
            "FROM profiles"
        )
        .first<{ profiles: number; withoutCountry: number; countries: number }>()
    ]);
    return deps.json({
      ok: true,
      regions: rows.results ?? [],
      totals: {
        profiles: totals?.profiles ?? 0,
        withoutCountry: totals?.withoutCountry ?? 0,
        countries: totals?.countries ?? 0
      }
    });
  }

  // ---- Posts: list/search + hide/restore (published <-> hidden) ----
  if (path === "/api/v1/admin/sections/posts" && request.method === "GET") {
    if (!deps.hasAdminPermission(actor, "reports.read")) {
      return deps.json({ error: "permission_denied" }, 403);
    }
    const status = (url.searchParams.get("status") ?? "").trim();
    const q = (url.searchParams.get("q") ?? "").trim().slice(0, 120);
    if (status && !["published", "hidden", "deleted"].includes(status)) {
      return deps.json({ error: "invalid_status" }, 400);
    }
    const like = `%${q.replace(/[%_\\]/g, "\\$&")}%`;
    const [rows, counts] = await Promise.all([
      db
        .prepare(
          "SELECT p.id, p.content, p.status, p.created_at AS createdAt, p.updated_at AS updatedAt, " +
            "p.user_id AS userId, pr.display_name AS authorName, pr.happy_id AS authorHappyId, " +
            "(SELECT COUNT(*) FROM post_likes l WHERE l.post_id = p.id) AS likes, " +
            "(SELECT COUNT(*) FROM post_comments c WHERE c.post_id = p.id) AS comments, " +
            "(SELECT COUNT(*) FROM post_reports r WHERE r.post_id = p.id) AS reports " +
            "FROM posts p LEFT JOIN profiles pr ON pr.user_id = p.user_id " +
            "WHERE (? = '' OR p.status = ?) " +
            "AND (? = '' OR p.content LIKE ? ESCAPE '\\' OR pr.display_name LIKE ? ESCAPE '\\' OR pr.happy_id LIKE ? ESCAPE '\\') " +
            "ORDER BY p.created_at DESC LIMIT 100"
        )
        .bind(status, status, q, like, like, like)
        .all(),
      db
        .prepare(
          "SELECT COUNT(*) AS total, " +
            "SUM(CASE WHEN status = 'published' THEN 1 ELSE 0 END) AS published, " +
            "SUM(CASE WHEN status = 'hidden' THEN 1 ELSE 0 END) AS hidden, " +
            "SUM(CASE WHEN status = 'deleted' THEN 1 ELSE 0 END) AS deleted FROM posts"
        )
        .first<{ total: number; published: number; hidden: number; deleted: number }>()
    ]);
    return deps.json({
      ok: true,
      posts: rows.results ?? [],
      counts: {
        total: counts?.total ?? 0,
        published: counts?.published ?? 0,
        hidden: counts?.hidden ?? 0,
        deleted: counts?.deleted ?? 0
      }
    });
  }

  const postStatus = path.match(/^\/api\/v1\/admin\/sections\/posts\/([0-9a-f-]{36})\/status$/i);
  if (postStatus && request.method === "PATCH") {
    if (!deps.hasAdminPermission(actor, "reports.manage")) {
      return deps.json({ error: "permission_denied" }, 403);
    }
    const body = await readBody(request);
    const status = typeof body.status === "string" ? body.status.trim() : "";
    if (!["published", "hidden"].includes(status)) {
      return deps.json(
        { error: "invalid_status", message: "الحالة المسموحة: published أو hidden." },
        400
      );
    }
    const now = new Date().toISOString();
    const current = await db
      .prepare("SELECT id, status FROM posts WHERE id = ? LIMIT 1")
      .bind(postStatus[1])
      .first<{ id: string; status: string }>();
    if (!current) return deps.json({ error: "post_not_found" }, 404);
    if (current.status === "deleted") {
      return deps.json(
        { error: "post_deleted", message: "المنشور محذوف ولا يمكن تغيير حالته." },
        409
      );
    }
    await db.batch([
      db
        .prepare("UPDATE posts SET status = ?, updated_at = ? WHERE id = ? AND status <> 'deleted'")
        .bind(status, now, postStatus[1]),
      db
        .prepare(
          "INSERT INTO admin_audit_logs (id, actor_user_id, actor_admin_id, action, target_type, target_id, details_json, created_at) " +
            "VALUES (?, NULL, ?, 'posts.status.update', 'post', ?, ?, ?)"
        )
        .bind(
          crypto.randomUUID(),
          actor.id,
          postStatus[1],
          JSON.stringify({ adminUsername: actor.username, from: current.status, to: status }),
          now
        )
    ]);
    return deps.json({ ok: true, id: postStatus[1], status });
  }

  return deps.json({ error: "not_found" }, 404);
}
