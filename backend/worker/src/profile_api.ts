// Profile delivery for the web track, reinstalled from the profile 2.11.47
// feature exactly: the "me" counters (following / followers / friends /
// visitors), the social lists (/f_f_f_screen), friend requests
// (/friend_requests_screen), the blocked list (/profile_blocked_list),
// visitor recording, profile reports, countries and the panel screens
// (profile/reports, profile/profile-settings, profile/country-settings,
// countries) read and write the same D1 tables the app uses. The only
// different name is Happy Live. Before migration 0079 is applied the
// visitor / friend-request / report parts answer from the tables that
// already exist (user_follows, user_hidden_users) instead of failing.

export type ProfileUser = { id: string; display_name: string | null };
export type ProfileAdmin = { id: string; username: string; display_name: string; role: string };
export type ProfileDeps = {
  json: (data: unknown, status?: number) => Response;
  authenticatedUser: (request: Request, db: D1Database) => Promise<ProfileUser | null>;
  authenticatedAdmin: (request: Request, db: D1Database) => Promise<ProfileAdmin | null>;
  hasAdminPermission: (actor: ProfileAdmin, permission: string) => boolean;
};

const UUID = /^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i;
const now = () => new Date().toISOString();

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

async function count(db: D1Database, sql: string, ...binds: unknown[]): Promise<number> {
  try {
    const row = await db.prepare(sql).bind(...binds).first<{ n: number }>();
    return row?.n ?? 0;
  } catch {
    return 0; // table arrives with 0079
  }
}

async function profileSettings(db: D1Database): Promise<Record<string, string>> {
  const defaults: Record<string, string> = {
    "profile.enabled": "1",
    "profile.country_mode": "user",
    "profile.country_optional": "0",
    "profile.visitors_enabled": "1",
    "profile.friend_requests_enabled": "1",
    "profile.max_gallery": "9"
  };
  try {
    const rows = await db.prepare("SELECT key, value FROM profile_settings").all<{ key: string; value: string }>();
    for (const row of rows.results ?? []) defaults[row.key] = row.value;
  } catch { /* 0079 not applied yet */ }
  return defaults;
}

// Red dots (profile 2.11.47): new rows since the list was last opened;
// opening the list stamps it, a background refresh never does.
async function badge(db: D1Database, userId: string, list: string, sql: string): Promise<number> {
  try {
    const seen = await db.prepare("SELECT seen_at FROM profile_list_seen WHERE user_id=? AND list=?")
      .bind(userId, list).first<{ seen_at: string }>();
    if (!seen) return 0;
    const row = await db.prepare(sql).bind(userId, seen.seen_at).first<{ n: number }>();
    return row?.n ?? 0;
  } catch { return 0; }
}

const USER_SELECT =
  "SELECT u.id AS userId, p.display_name AS name, p.happy_id AS userCode, " +
  "p.avatar_key AS avatarUrl, p.country_name AS country, p.gender AS gender, p.bio AS bio " +
  "FROM users u LEFT JOIN profiles p ON p.user_id = u.id ";

async function userRows(db: D1Database, sql: string, binds: unknown[], viewerId: string) {
  try {
    const rows = await db.prepare(sql).bind(...binds).all<Record<string, unknown>>();
    const list = rows.results ?? [];
    if (!list.length) return list;
    const ids = list.map((r) => String(r.userId));
    const marks = ids.map(() => "?").join(",");
    const follows = await db.prepare(
      `SELECT following_id FROM user_follows WHERE follower_id = ? AND following_id IN (${marks})`
    ).bind(viewerId, ...ids).all<{ following_id: string }>();
    const set = new Set((follows.results ?? []).map((r) => r.following_id));
    return list.map((r) => ({ ...r, name: r.name || "مستخدم", following: set.has(String(r.userId)) }));
  } catch {
    return [];
  }
}

async function audit(db: D1Database, actor: ProfileAdmin, action: string, target: string, details: unknown) {
  try {
    await db.prepare(
      "INSERT INTO admin_audit_logs (id, actor_user_id, actor_admin_id, action, target_type, target_id, details_json, created_at) VALUES (?, NULL, ?, ?, 'profile', ?, ?, ?)"
    ).bind(crypto.randomUUID(), actor.id, action, target, JSON.stringify(details), now()).run();
  } catch { /* best effort */ }
}

export async function handleProfileApi(
  request: Request,
  env: { DB?: D1Database },
  deps: ProfileDeps
): Promise<Response | null> {
  const url = new URL(request.url);
  const path = url.pathname;
  const isUser =
    path.startsWith("/api/v1/profile/") ||
    /^\/api\/v1\/users\/me\/(friends|followers|following|visitors|blocked|friend-requests)$/.test(path);
  const isAdmin = path.startsWith("/api/v1/admin/profile/");
  if (!isUser && !isAdmin) return null;
  if (!env.DB) return deps.json({ ok: false, error: "database_unavailable" }, 503);
  const db = env.DB;

  if (isAdmin) {
    const actor = await deps.authenticatedAdmin(request, db);
    if (!actor) return deps.json({ ok: false, error: "authentication_required" }, 401);
    if (path === "/api/v1/admin/profile/stats" && request.method === "GET") {
      if (!deps.hasAdminPermission(actor, "dashboard.read")) return deps.json({ error: "permission_denied" }, 403);
      const [profiles, follows, visitors, blocks, friendRequests, openReports, countries] = await Promise.all([
        count(db, "SELECT COUNT(*) AS n FROM profiles"),
        count(db, "SELECT COUNT(*) AS n FROM user_follows"),
        count(db, "SELECT COUNT(*) AS n FROM profile_visitors"),
        count(db, "SELECT COUNT(*) AS n FROM user_hidden_users"),
        count(db, "SELECT COUNT(*) AS n FROM profile_friend_requests WHERE status = 'pending'"),
        count(db, "SELECT COUNT(*) AS n FROM profile_reports WHERE status = 'open'"),
        count(db, "SELECT COUNT(DISTINCT country_name) AS n FROM profiles WHERE country_name IS NOT NULL AND country_name <> ''")
      ]);
      return deps.json({ ok: true, stats: { profiles, follows, visitors, blocks, friendRequests, openReports, countries } });
    }
    if (path === "/api/v1/admin/profile/reports" && request.method === "GET") {
      if (!deps.hasAdminPermission(actor, "reports.read")) return deps.json({ error: "permission_denied" }, 403);
      let reports: unknown[] = [];
      try {
        const rows = await db.prepare(
          "SELECT r.id, r.reason, r.status, r.created_at AS createdAt, " +
          "reporter.display_name AS reporterName, reported.display_name AS reportedName " +
          "FROM profile_reports r LEFT JOIN profiles reporter ON reporter.user_id = r.reporter_id " +
          "LEFT JOIN profiles reported ON reported.user_id = r.reported_user_id " +
          "ORDER BY r.created_at DESC LIMIT 100"
        ).all();
        reports = rows.results ?? [];
      } catch { reports = []; }
      return deps.json({ ok: true, reports });
    }
    const reportStatus = path.match(/^\/api\/v1\/admin\/profile\/reports\/([0-9a-f-]{36})\/status$/i);
    if (reportStatus && request.method === "PATCH") {
      if (!deps.hasAdminPermission(actor, "reports.manage")) return deps.json({ error: "permission_denied" }, 403);
      const body = await readBody(request);
      const status = ["reviewed", "dismissed", "actioned", "open"].includes(String(body.status)) ? String(body.status) : "";
      if (!status) return deps.json({ error: "invalid_status" }, 400);
      try {
        const result = await db.prepare(
          "UPDATE profile_reports SET status = ?, reviewed_by_admin_id = ?, reviewed_at = ? WHERE id = ?"
        ).bind(status, actor.id, now(), reportStatus[1]).run();
        if ((result.meta?.changes ?? 0) !== 1) return deps.json({ error: "report_not_found" }, 404);
      } catch {
        return deps.json({ error: "profile_migration_pending", message: "طبّق هجرة 0079 على D1" }, 503);
      }
      await audit(db, actor, "profile.report.status", reportStatus[1], { status });
      return deps.json({ ok: true, id: reportStatus[1], status });
    }
    if (path === "/api/v1/admin/profile/top-followers" && request.method === "GET") {
      // بطاقة لوحة «أكثر الحسابات متابَعين» (statistics/top-followers).
      if (!deps.hasAdminPermission(actor, "dashboard.read")) return deps.json({ error: "permission_denied" }, 403);
      const rows = await db.prepare(
        "SELECT p.display_name AS name, p.happy_id AS userCode, p.avatar_key AS avatarUrl, COUNT(f.follower_id) AS followers " +
        "FROM user_follows f LEFT JOIN profiles p ON p.user_id=f.following_id " +
        "GROUP BY f.following_id ORDER BY followers DESC LIMIT 10"
      ).all().catch(() => ({ results: [] }));
      return deps.json({ ok: true, users: rows.results ?? [] });
    }
    if (path === "/api/v1/admin/profile/countries" && request.method === "GET") {
      if (!deps.hasAdminPermission(actor, "dashboard.read")) return deps.json({ error: "permission_denied" }, 403);
      const rows = await db.prepare(
        "SELECT country_code AS code, country_name AS name, COUNT(*) AS users FROM profiles " +
        "WHERE country_name IS NOT NULL AND country_name <> '' GROUP BY country_code, country_name ORDER BY users DESC LIMIT 300"
      ).all();
      return deps.json({ ok: true, countries: rows.results ?? [] });
    }
    if (path === "/api/v1/admin/profile/settings" && request.method === "GET") {
      if (!deps.hasAdminPermission(actor, "dashboard.read")) return deps.json({ error: "permission_denied" }, 403);
      return deps.json({ ok: true, settings: await profileSettings(db) });
    }
    if (path === "/api/v1/admin/profile/settings" && request.method === "PATCH") {
      if (actor.role !== "owner" && actor.role !== "admin") return deps.json({ error: "permission_denied" }, 403);
      const body = await readBody(request);
      const input = body.settings && typeof body.settings === "object" && !Array.isArray(body.settings)
        ? (body.settings as Record<string, unknown>) : body;
      const allowed = new Set(Object.keys(await profileSettings(db)));
      const changed: string[] = [];
      try {
        for (const [key, value] of Object.entries(input)) {
          if (!allowed.has(key)) continue;
          changed.push(key);
          await db.prepare(
            "INSERT INTO profile_settings (key, value, updated_at, updated_by_admin_id) VALUES (?, ?, ?, ?) " +
            "ON CONFLICT(key) DO UPDATE SET value = excluded.value, updated_at = excluded.updated_at, updated_by_admin_id = excluded.updated_by_admin_id"
          ).bind(key, String(value).slice(0, 500), now(), actor.id).run();
        }
      } catch {
        return deps.json({ error: "profile_migration_pending", message: "طبّق هجرة 0079 على D1" }, 503);
      }
      if (!changed.length) return deps.json({ error: "no_settings" }, 400);
      await audit(db, actor, "profile.settings.update", "profile_settings", { changed });
      return deps.json({ ok: true, settings: await profileSettings(db) });
    }
    return deps.json({ error: "not_found" }, 404);
  }

  const viewer = await deps.authenticatedUser(request, db);
  if (!viewer) return deps.json({ ok: false, error: "authentication_required" }, 401);
  const settings = await profileSettings(db);
  if (settings["profile.enabled"] === "0") {
    return deps.json({ ok: false, error: "profile_disabled", message: "الملف الشخصي غير متاح حاليًا" }, 503);
  }

  if ((path === "/api/v1/profile/me/stats" || path === "/api/v1/profile/me") && request.method === "GET") {
    const [following, followers, friends, visitors, likes, posts, unread, pendingRequests] = await Promise.all([
      count(db, "SELECT COUNT(*) AS n FROM user_follows WHERE follower_id = ?", viewer.id),
      count(db, "SELECT COUNT(*) AS n FROM user_follows WHERE following_id = ?", viewer.id),
      count(db, "SELECT COUNT(*) AS n FROM user_follows a INNER JOIN user_follows b ON b.follower_id = a.following_id AND b.following_id = a.follower_id WHERE a.follower_id = ?", viewer.id),
      count(db, "SELECT COUNT(DISTINCT visitor_id) AS n FROM profile_visitors WHERE profile_user_id = ?", viewer.id),
      count(db, "SELECT COUNT(*) AS n FROM post_likes l INNER JOIN posts p ON p.id = l.post_id WHERE p.user_id = ?", viewer.id),
      count(db, "SELECT COUNT(*) AS n FROM posts WHERE user_id = ? AND status = 'published'", viewer.id),
      count(db, "SELECT COUNT(*) AS n FROM conversation_members WHERE user_id = ? AND last_read_at IS NULL", viewer.id),
      count(db, "SELECT COUNT(*) AS n FROM profile_friend_requests WHERE receiver_id = ? AND status = 'pending'", viewer.id)
    ]);
    const prof = await db.prepare("SELECT country_code, country_name FROM profiles WHERE user_id = ? LIMIT 1")
      .bind(viewer.id).first<{ country_code: string | null; country_name: string | null }>().catch(() => null);
    const notificationsUnread = await count(db,
      "SELECT COUNT(*) AS n FROM app_notifications n LEFT JOIN notification_reads r " +
      "ON r.notification_id = n.id AND r.user_id = ? " +
      "WHERE (n.audience = 'all' OR n.target_user_id = ?) AND r.notification_id IS NULL",
      viewer.id, viewer.id);
    return deps.json({
      ok: true,
      stats: { following, followers, friends, visitors, likes, posts, unreadMessages: unread, friendRequests: pendingRequests,
        countryCode: prof?.country_code ?? "", countryName: prof?.country_name ?? "",
        notificationsUnread,
        followersBadge: await badge(db, viewer.id, "followers", "SELECT COUNT(*) AS n FROM user_follows WHERE following_id = ? AND created_at > ?"),
        visitorsBadge: await badge(db, viewer.id, "visitors", "SELECT COUNT(*) AS n FROM profile_visitors WHERE profile_user_id = ? AND visited_at > ?") }
    });
  }

  const listMatch = path.match(/^\/api\/v1\/(?:users\/me|profile\/me)\/(friends|followers|following|visitors|blocked|friend-requests)$/);
  if (listMatch && request.method === "GET") {
    const kind = listMatch[1];
    let users: unknown[] = [];
    if (kind === "followers") {
      users = await userRows(db, USER_SELECT + "INNER JOIN user_follows f ON f.follower_id = u.id WHERE f.following_id = ? AND u.status = 'active' ORDER BY f.created_at DESC LIMIT 200", [viewer.id], viewer.id);
    } else if (kind === "following") {
      users = await userRows(db, USER_SELECT + "INNER JOIN user_follows f ON f.following_id = u.id WHERE f.follower_id = ? AND u.status = 'active' ORDER BY f.created_at DESC LIMIT 200", [viewer.id], viewer.id);
    } else if (kind === "friends") {
      users = await userRows(db, USER_SELECT + "INNER JOIN user_follows a ON a.following_id = u.id AND a.follower_id = ? INNER JOIN user_follows b ON b.follower_id = u.id AND b.following_id = ? WHERE u.status = 'active' ORDER BY a.created_at DESC LIMIT 200", [viewer.id, viewer.id], viewer.id);
    } else if (kind === "visitors") {
      users = await userRows(db, USER_SELECT + "INNER JOIN profile_visitors v ON v.visitor_id = u.id WHERE v.profile_user_id = ? AND u.status = 'active' GROUP BY u.id ORDER BY MAX(v.visited_at) DESC LIMIT 200", [viewer.id], viewer.id);
    } else if (kind === "blocked") {
      users = await userRows(db, USER_SELECT + "INNER JOIN user_hidden_users h ON h.hidden_user_id = u.id WHERE h.user_id = ? ORDER BY h.created_at DESC LIMIT 200", [viewer.id], viewer.id);
    } else {
      users = await userRows(db, USER_SELECT + "INNER JOIN profile_friend_requests r ON r.sender_id = u.id WHERE r.receiver_id = ? AND r.status = 'pending' AND u.status = 'active' ORDER BY r.created_at DESC LIMIT 200", [viewer.id], viewer.id);
    }
    try {
      await db.prepare(
        "INSERT INTO profile_list_seen (user_id, list, seen_at) VALUES (?,?,?) " +
        "ON CONFLICT(user_id, list) DO UPDATE SET seen_at=excluded.seen_at"
      ).bind(viewer.id, kind === "friend-requests" ? "friends" : kind, now()).run();
    } catch { /* 0085 not applied yet */ }
    return deps.json({ ok: true, users });
  }

  const unfriend = path.match(/^\/api\/v1\/profile\/unfriend\/([0-9a-f-]{36})$/i);
  if (unfriend && request.method === "POST") {
    // إلغاء الصداقة: القبول كتب متابعتين، والإلغاء يمسحهما معًا.
    await db.batch([
      db.prepare("DELETE FROM user_follows WHERE follower_id=? AND following_id=?").bind(viewer.id, unfriend[1]),
      db.prepare("DELETE FROM user_follows WHERE follower_id=? AND following_id=?").bind(unfriend[1], viewer.id),
      db.prepare("DELETE FROM profile_friend_requests WHERE (sender_id=? AND receiver_id=?) OR (sender_id=? AND receiver_id=?)")
        .bind(viewer.id, unfriend[1], unfriend[1], viewer.id)
    ]).catch(() => null);
    return deps.json({ ok: true, friends: false });
  }

  const friendStatus = path.match(/^\/api\/v1\/profile\/friend-requests\/status\/([0-9a-f-]{36})$/i);
  if (friendStatus && request.method === "GET") {
    const other = friendStatus[1];
    const [mutual, outgoing, incoming] = await Promise.all([
      count(db, "SELECT COUNT(*) AS n FROM user_follows a INNER JOIN user_follows b ON b.follower_id=a.following_id AND b.following_id=a.follower_id WHERE a.follower_id=? AND a.following_id=?", viewer.id, other),
      count(db, "SELECT COUNT(*) AS n FROM profile_friend_requests WHERE sender_id=? AND receiver_id=? AND status='pending'", viewer.id, other),
      count(db, "SELECT COUNT(*) AS n FROM profile_friend_requests WHERE sender_id=? AND receiver_id=? AND status='pending'", other, viewer.id)
    ]);
    return deps.json({ ok: true, status: mutual ? "friends" : outgoing ? "sent" : incoming ? "received" : "none" });
  }
  const friendCancel = path.match(/^\/api\/v1\/profile\/friend-requests\/([0-9a-f-]{36})\/cancel$/i);
  if (friendCancel && request.method === "POST") {
    await db.prepare("DELETE FROM profile_friend_requests WHERE sender_id=? AND receiver_id=? AND status='pending'")
      .bind(viewer.id, friendCancel[1]).run().catch(() => null);
    return deps.json({ ok: true, status: "none" });
  }

  const visit = path.match(/^\/api\/v1\/profile\/([0-9a-f-]{36})\/visit$/i);
  if (visit && request.method === "POST") {
    if (visit[1] === viewer.id || settings["profile.visitors_enabled"] === "0") return deps.json({ ok: true, recorded: false });
    try {
      await db.prepare(
        "INSERT INTO profile_visitors (id, profile_user_id, visitor_id, visited_at) VALUES (?, ?, ?, ?) " +
        "ON CONFLICT(profile_user_id, visitor_id) DO UPDATE SET visited_at = excluded.visited_at"
      ).bind(crypto.randomUUID(), visit[1], viewer.id, now()).run();
      return deps.json({ ok: true, recorded: true });
    } catch {
      return deps.json({ ok: true, recorded: false, migrationPending: true });
    }
  }

  const block = path.match(/^\/api\/v1\/profile\/blocks\/([0-9a-f-]{36})$/i);
  if (block && (request.method === "POST" || request.method === "DELETE")) {
    if (block[1] === viewer.id) return deps.json({ error: "cannot_block_self" }, 400);
    if (request.method === "DELETE") {
      await db.prepare("DELETE FROM user_hidden_users WHERE user_id = ? AND hidden_user_id = ?").bind(viewer.id, block[1]).run();
      return deps.json({ ok: true, blocked: false });
    }
    await db.batch([
      db.prepare("INSERT OR IGNORE INTO user_hidden_users (user_id, hidden_user_id, created_at) VALUES (?, ?, ?)").bind(viewer.id, block[1], now()),
      db.prepare("DELETE FROM user_follows WHERE (follower_id=? AND following_id=?) OR (follower_id=? AND following_id=?)").bind(viewer.id, block[1], block[1], viewer.id),
      db.prepare("DELETE FROM profile_friend_requests WHERE (sender_id=? AND receiver_id=?) OR (sender_id=? AND receiver_id=?)").bind(viewer.id, block[1], block[1], viewer.id)
    ]).catch(async () => {
      await db.prepare("INSERT OR IGNORE INTO user_hidden_users (user_id, hidden_user_id, created_at) VALUES (?, ?, ?)").bind(viewer.id, block[1], now()).run();
    });
    return deps.json({ ok: true, blocked: true });
  }

  const friendReq = path.match(/^\/api\/v1\/profile\/friend-requests\/([0-9a-f-]{36})(?:\/(accept|decline))?$/i);
  if (friendReq && request.method === "POST") {
    const other = friendReq[1];
    if (other === viewer.id) return deps.json({ error: "cannot_request_self" }, 400);
    try {
      if (!friendReq[2]) {
        if (settings["profile.friend_requests_enabled"] === "0") return deps.json({ error: "friend_requests_disabled" }, 503);
        await db.prepare(
          "INSERT INTO profile_friend_requests (id, sender_id, receiver_id, status, created_at, updated_at) VALUES (?, ?, ?, 'pending', ?, ?) " +
          "ON CONFLICT(sender_id, receiver_id) DO UPDATE SET status = 'pending', updated_at = excluded.updated_at"
        ).bind(crypto.randomUUID(), viewer.id, other, now(), now()).run();
        return deps.json({ ok: true, status: "pending" });
      }
      const status = friendReq[2] === "accept" ? "accepted" : "declined";
      const result = await db.prepare(
        "UPDATE profile_friend_requests SET status = ?, updated_at = ? WHERE sender_id = ? AND receiver_id = ? AND status = 'pending'"
      ).bind(status, now(), other, viewer.id).run();
      if ((result.meta?.changes ?? 0) !== 1) return deps.json({ error: "request_not_found" }, 404);
      if (status === "accepted") {
        await db.batch([
          db.prepare("INSERT OR IGNORE INTO user_follows (follower_id, following_id, created_at) VALUES (?, ?, ?)").bind(viewer.id, other, now()),
          db.prepare("INSERT OR IGNORE INTO user_follows (follower_id, following_id, created_at) VALUES (?, ?, ?)").bind(other, viewer.id, now())
        ]);
      }
      return deps.json({ ok: true, status });
    } catch {
      return deps.json({ error: "profile_migration_pending", message: "طبّق هجرة 0079 على D1" }, 503);
    }
  }

  const report = path.match(/^\/api\/v1\/profile\/([0-9a-f-]{36})\/report$/i);
  if (report && request.method === "POST") {
    if (report[1] === viewer.id) return deps.json({ error: "cannot_report_self" }, 400);
    const body = await readBody(request);
    const reason = typeof body.reason === "string" ? body.reason.trim().slice(0, 500) : "";
    if (!reason) return deps.json({ error: "invalid_reason" }, 400);
    try {
      const id = crypto.randomUUID();
      await db.prepare(
        "INSERT INTO profile_reports (id, reporter_id, reported_user_id, reason, status, created_at) VALUES (?, ?, ?, ?, 'open', ?)"
      ).bind(id, viewer.id, report[1], reason, now()).run();
      return deps.json({ ok: true, id });
    } catch {
      return deps.json({ error: "profile_migration_pending", message: "طبّق هجرة 0079 على D1" }, 503);
    }
  }

  if (path === "/api/v1/profile/countries" && request.method === "GET") {
    const rows = await db.prepare(
      "SELECT country_code AS code, country_name AS name, COUNT(*) AS users FROM profiles " +
      "WHERE country_name IS NOT NULL AND country_name <> '' GROUP BY country_code, country_name ORDER BY name LIMIT 300"
    ).all();
    return deps.json({ ok: true, countries: rows.results ?? [], countryMode: settings["profile.country_mode"], countryOptional: settings["profile.country_optional"] === "1" });
  }

  return deps.json({ error: "not_found" }, 404);
}
