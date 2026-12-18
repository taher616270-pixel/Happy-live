// App Go 1.1.8 base layer for the web track (migration 0075): languages,
// translations, static pages, general settings, user preferences
// (appearance/language/notification channels), notifications inbox,
// support/feedback tickets, account-deletion requests, ban records and the
// admin roles/permissions catalog. Public language/page/settings reads fall
// back to built-in defaults before 0075 is applied; everything else answers
// 503 appgo_migration_pending instead of failing obscurely.

export type AppGoUser = { id: string; email?: string; display_name: string | null; happy_id?: string | null };
export type AppGoAdmin = { id: string; username: string; display_name: string; role: string };
export type AppGoDeps = {
  json: (data: unknown, status?: number) => Response;
  authenticatedUser: (request: Request, db: D1Database) => Promise<AppGoUser | null>;
  authenticatedAdmin: (request: Request, db: D1Database) => Promise<AppGoAdmin | null>;
  hashPassword: (password: string) => Promise<string>;
  verifyPassword: (password: string, stored: string) => Promise<boolean>;
};

const DEFAULT_LANGUAGES = [
  { code: "ar", name: "Arabic", native_name: "العربية", direction: "rtl", enabled: 1, is_default: 1, sort_order: 0 },
  { code: "en", name: "English", native_name: "English", direction: "ltr", enabled: 1, is_default: 0, sort_order: 1 }
];
const DEFAULT_PAGES: Record<string, { slug: string; title_ar: string; title_en: string; body_ar: string; body_en: string; enabled: number }> = {
  about: { slug: "about", title_ar: "من نحن", title_en: "About us", body_ar: "Happy Live تطبيق تواصل صوتي واجتماعي: غرف صوتية، شات، مستويات ومتجر.", body_en: "Happy Live is a voice and social app: voice rooms, chat, levels and a store.", enabled: 1 },
  privacy: { slug: "privacy", title_ar: "سياسة الخصوصية", title_en: "Privacy policy", body_ar: "", body_en: "", enabled: 1 },
  terms: { slug: "terms", title_ar: "الشروط والأحكام", title_en: "Terms and conditions", body_ar: "", body_en: "", enabled: 1 }
};
const PREF_KEYS = [
  "notif_messages_app", "notif_messages_email", "notif_gifts_app", "notif_gifts_email",
  "notif_follows_app", "notif_follows_email", "notif_system_app", "notif_system_email"
] as const;

async function readBody(request: Request): Promise<Record<string, unknown>> {
  try {
    const body = await request.json();
    return body && typeof body === "object" && !Array.isArray(body) ? body as Record<string, unknown> : {};
  } catch { return {}; }
}
const str = (v: unknown, max = 500) => typeof v === "string" ? v.trim().slice(0, max) : "";
const now = () => new Date().toISOString();

async function audit(db: D1Database, admin: AppGoAdmin, action: string, targetType: string, targetId: string, details: unknown) {
  try {
    await db.prepare(
      "INSERT INTO admin_audit_logs (id, actor_user_id, actor_admin_id, action, target_type, target_id, details_json, created_at) VALUES (?, NULL, ?, ?, ?, ?, ?, ?)"
    ).bind(crypto.randomUUID(), admin.id, action, targetType, targetId, JSON.stringify({ ...(details as object), adminUsername: admin.username }), now()).run();
  } catch { /* audit is best-effort (0070 may not be applied) */ }
}

export async function handleAppGoApi(
  request: Request,
  env: { DB?: D1Database },
  deps: AppGoDeps
): Promise<Response | null> {
  const url = new URL(request.url);
  const path = url.pathname;
  const method = request.method;
  const isAppGo =
    path.startsWith("/api/v1/app/") || path.startsWith("/api/v1/me/") ||
    path.startsWith("/api/v1/admin/appgo/");
  if (!isAppGo) return null;
  const { json } = deps;
  if (!env.DB) return json({ ok: false, error: "database_unavailable" }, 503);
  const db = env.DB;

  try {
    // ---- Public reads (defaults until 0075 lands) ----
    if (path === "/api/v1/app/languages" && method === "GET") {
      try {
        const rows = await db.prepare(
          "SELECT code, name, native_name, direction, enabled, is_default, sort_order FROM app_languages WHERE enabled = 1 ORDER BY sort_order, code"
        ).all();
        if ((rows.results ?? []).length) return json({ ok: true, languages: rows.results });
      } catch { /* fall through to defaults */ }
      return json({ ok: true, languages: DEFAULT_LANGUAGES });
    }
    if (path === "/api/v1/app/translations" && method === "GET") {
      const lang = str(url.searchParams.get("lang") ?? "ar", 10) || "ar";
      try {
        const rows = await db.prepare("SELECT key, value FROM app_translations WHERE lang_code = ?").bind(lang).all<{ key: string; value: string }>();
        const translations: Record<string, string> = {};
        for (const r of rows.results ?? []) translations[r.key] = r.value;
        return json({ ok: true, lang, translations });
      } catch { return json({ ok: true, lang, translations: {} }); }
    }
    const pageMatch = path.match(/^\/api\/v1\/app\/pages\/([a-z0-9_-]+)$/);
    if (pageMatch && method === "GET") {
      try {
        const row = await db.prepare("SELECT slug, title_ar, title_en, body_ar, body_en, enabled, updated_at FROM app_pages WHERE slug = ? AND enabled = 1")
          .bind(pageMatch[1]).first();
        if (row) return json({ ok: true, page: row });
      } catch { /* defaults below */ }
      const fallback = DEFAULT_PAGES[pageMatch[1]];
      return fallback ? json({ ok: true, page: fallback }) : json({ ok: false, error: "page_not_found" }, 404);
    }
    if (path === "/api/v1/app/settings/public" && method === "GET") {
      const settings: Record<string, string> = {
        "app.name": "Happy Live", "app.version": "1.1.8", "app.support_email": "",
        "app.maintenance_mode": "0", "app.maintenance_message": "",
        "app.default_language": "ar", "app.default_theme": "system"
      };
      try {
        const rows = await db.prepare("SELECT key, value FROM app_settings").all<{ key: string; value: string }>();
        for (const r of rows.results ?? []) if (r.key in settings) settings[r.key] = r.value;
      } catch { /* defaults */ }
      return json({ ok: true, settings });
    }

    // ---- Signed-in user (App Go settings surface) ----
    if (path.startsWith("/api/v1/me/")) {
      const user = await deps.authenticatedUser(request, db);
      if (!user) return json({ ok: false, error: "authentication_required" }, 401);

      if (path === "/api/v1/me/preferences" && method === "GET") {
        const row = await db.prepare("SELECT * FROM user_preferences WHERE user_id = ?").bind(user.id).first<Record<string, unknown>>();
        return json({ ok: true, preferences: row ?? { user_id: user.id, language: "ar", theme: "system",
          notif_messages_app: 1, notif_messages_email: 0, notif_gifts_app: 1, notif_gifts_email: 0,
          notif_follows_app: 1, notif_follows_email: 0, notif_system_app: 1, notif_system_email: 0 } });
      }
      if (path === "/api/v1/me/preferences" && method === "PUT") {
        const body = await readBody(request);
        const language = /^[a-z]{2,5}(-[A-Za-z]{2})?$/.test(str(body.language, 10)) ? str(body.language, 10) : "ar";
        const theme = ["system", "light", "dark"].includes(str(body.theme, 10)) ? str(body.theme, 10) : "system";
        const flags = PREF_KEYS.map((k) => body[k] === true || body[k] === 1 ? 1 : 0);
        await db.prepare(
          `INSERT INTO user_preferences (user_id, language, theme, ${PREF_KEYS.join(", ")}, updated_at)
           VALUES (?, ?, ?, ${PREF_KEYS.map(() => "?").join(", ")}, ?)
           ON CONFLICT(user_id) DO UPDATE SET language = excluded.language, theme = excluded.theme,
             ${PREF_KEYS.map((k) => `${k} = excluded.${k}`).join(", ")}, updated_at = excluded.updated_at`
        ).bind(user.id, language, theme, ...flags, now()).run();
        const row = await db.prepare("SELECT * FROM user_preferences WHERE user_id = ?").bind(user.id).first();
        return json({ ok: true, preferences: row });
      }
      if (path === "/api/v1/me/notifications" && method === "GET") {
        const rows = await db.prepare(
          `SELECT n.id, n.title, n.body, n.created_at, CASE WHEN r.notification_id IS NULL THEN 0 ELSE 1 END AS is_read
           FROM app_notifications n LEFT JOIN notification_reads r
             ON r.notification_id = n.id AND r.user_id = ?
           WHERE n.audience = 'all' OR n.target_user_id = ?
           ORDER BY n.created_at DESC LIMIT 100`
        ).bind(user.id, user.id).all();
        const list = rows.results ?? [];
        return json({ ok: true, notifications: list, unread: list.filter((n: any) => !n.is_read).length });
      }
      const readMatch = path.match(/^\/api\/v1\/me\/notifications\/([^/]+)\/read$/);
      if (readMatch && method === "POST") {
        if (readMatch[1] === "all") {
          await db.prepare(
            `INSERT OR IGNORE INTO notification_reads (user_id, notification_id)
             SELECT ?, id FROM app_notifications WHERE audience = 'all' OR target_user_id = ?`
          ).bind(user.id, user.id).run();
        } else {
          await db.prepare("INSERT OR IGNORE INTO notification_reads (user_id, notification_id) VALUES (?, ?)")
            .bind(user.id, decodeURIComponent(readMatch[1])).run();
        }
        return json({ ok: true });
      }
      if (path === "/api/v1/me/support" && method === "POST") {
        const body = await readBody(request);
        const message = str(body.message, 4000);
        if (message.length < 3) return json({ ok: false, error: "message_required" }, 400);
        const id = crypto.randomUUID();
        await db.prepare("INSERT INTO support_tickets (id, user_id, kind, subject, message) VALUES (?, ?, ?, ?, ?)")
          .bind(id, user.id, body.kind === "feedback" ? "feedback" : "support", str(body.subject, 200), message).run();
        return json({ ok: true, id }, 201);
      }
      if (path === "/api/v1/me/support" && method === "GET") {
        const rows = await db.prepare(
          "SELECT id, kind, subject, message, status, reply, created_at, updated_at FROM support_tickets WHERE user_id = ? ORDER BY created_at DESC LIMIT 50"
        ).bind(user.id).all();
        return json({ ok: true, tickets: rows.results ?? [] });
      }
      if (path === "/api/v1/me/delete-account" && method === "POST") {
        const body = await readBody(request);
        const existing = await db.prepare(
          "SELECT id FROM account_deletion_requests WHERE user_id = ? AND status = 'pending' LIMIT 1"
        ).bind(user.id).first();
        if (existing) return json({ ok: true, id: (existing as any).id, alreadyPending: true });
        const id = crypto.randomUUID();
        await db.prepare("INSERT INTO account_deletion_requests (id, user_id, reason) VALUES (?, ?, ?)")
          .bind(id, user.id, str(body.reason, 1000)).run();
        return json({ ok: true, id }, 201);
      }
      if (path === "/api/v1/me/change-password" && method === "POST") {
        const body = await readBody(request);
        const current = typeof body.currentPassword === "string" ? body.currentPassword : "";
        const next = typeof body.newPassword === "string" ? body.newPassword : "";
        if (next.length < 8) return json({ ok: false, error: "password_too_short" }, 400);
        const row = await db.prepare("SELECT password_hash, auth_provider FROM users WHERE id = ?")
          .bind(user.id).first<{ password_hash: string | null; auth_provider: string }>();
        if (!row?.password_hash) return json({ ok: false, error: "no_password_set" }, 400);
        if (!(await deps.verifyPassword(current, row.password_hash)))
          return json({ ok: false, error: "current_password_wrong" }, 403);
        await db.prepare("UPDATE users SET password_hash = ?, updated_at = ? WHERE id = ?")
          .bind(await deps.hashPassword(next), now(), user.id).run();
        return json({ ok: true });
      }
      return json({ ok: false, error: "not_found" }, 404);
    }

    // ---- Admin (App Go panel sections) ----
    if (path.startsWith("/api/v1/admin/appgo/")) {
      const admin = await deps.authenticatedAdmin(request, db);
      if (!admin) return json({ ok: false, error: "admin_authentication_required" }, 401);
      const canManage = admin.role === "owner" || admin.role === "admin";
      const sub = path.slice("/api/v1/admin/appgo/".length);
      const body = method === "GET" ? {} : await readBody(request);
      const deny = () => json({ ok: false, error: "permission_denied" }, 403);

      if (sub === "stats" && method === "GET") {
        const one = async (sql: string) => {
          try { const r = await db.prepare(sql).first<{ n: number }>(); return Number(r?.n ?? 0); }
          catch { return 0; }
        };
        return json({ ok: true, stats: {
          usersTotal: await one("SELECT COUNT(*) AS n FROM users"),
          usersActive: await one("SELECT COUNT(*) AS n FROM users WHERE status = 'active'"),
          usersSuspended: await one("SELECT COUNT(*) AS n FROM users WHERE status = 'suspended'"),
          usersDeleted: await one("SELECT COUNT(*) AS n FROM users WHERE status = 'deleted'"),
          rooms: await one("SELECT COUNT(*) AS n FROM rooms"),
          posts: await one("SELECT COUNT(*) AS n FROM posts"),
          languages: await one("SELECT COUNT(*) AS n FROM app_languages WHERE enabled = 1"),
          translations: await one("SELECT COUNT(*) AS n FROM app_translations"),
          notifications: await one("SELECT COUNT(*) AS n FROM app_notifications"),
          openTickets: await one("SELECT COUNT(*) AS n FROM support_tickets WHERE status = 'open'"),
          pendingDeletions: await one("SELECT COUNT(*) AS n FROM account_deletion_requests WHERE status = 'pending'"),
          activeBans: await one("SELECT COUNT(*) AS n FROM user_ban_records WHERE lifted_at IS NULL")
        } });
      }

      if (sub === "languages" && method === "GET") {
        const rows = await db.prepare("SELECT * FROM app_languages ORDER BY sort_order, code").all();
        return json({ ok: true, languages: rows.results ?? [] });
      }
      if (sub === "languages" && method === "POST") {
        if (!canManage) return deny();
        const code = str(body.code, 10).toLowerCase();
        if (!/^[a-z]{2,5}(-[a-z]{2})?$/.test(code)) return json({ ok: false, error: "invalid_code" }, 400);
        await db.prepare(
          `INSERT INTO app_languages (code, name, native_name, direction, enabled, is_default, sort_order, updated_at)
           VALUES (?, ?, ?, ?, ?, ?, ?, ?)
           ON CONFLICT(code) DO UPDATE SET name = excluded.name, native_name = excluded.native_name,
             direction = excluded.direction, enabled = excluded.enabled,
             is_default = excluded.is_default, sort_order = excluded.sort_order, updated_at = excluded.updated_at`
        ).bind(code, str(body.name, 80) || code, str(body.native_name, 80) || code,
          body.direction === "rtl" ? "rtl" : "ltr", body.enabled === false ? 0 : 1,
          body.is_default === true ? 1 : 0, Number(body.sort_order ?? 0) || 0, now()).run();
        if (body.is_default === true)
          await db.prepare("UPDATE app_languages SET is_default = 0 WHERE code != ?").bind(code).run();
        await audit(db, admin, "appgo.language.upsert", "language", code, {});
        return json({ ok: true });
      }
      const langDel = sub.match(/^languages\/([^/]+)$/);
      if (langDel && method === "DELETE") {
        if (!canManage) return deny();
        await db.prepare("DELETE FROM app_languages WHERE code = ? AND is_default = 0")
          .bind(decodeURIComponent(langDel[1])).run();
        await audit(db, admin, "appgo.language.delete", "language", langDel[1], {});
        return json({ ok: true });
      }

      if (sub === "translations" && method === "GET") {
        const lang = str(url.searchParams.get("lang") ?? "", 10);
        const q = str(url.searchParams.get("q") ?? "", 100);
        const rows = await db.prepare(
          "SELECT id, lang_code, key, value, updated_at FROM app_translations WHERE (? = '' OR lang_code = ?) AND (? = '' OR key LIKE '%' || ? || '%' OR value LIKE '%' || ? || '%') ORDER BY lang_code, key LIMIT 500"
        ).bind(lang, lang, q, q, q).all();
        return json({ ok: true, translations: rows.results ?? [] });
      }
      if (sub === "translations" && method === "POST") {
        if (!canManage) return deny();
        const lang = str(body.lang_code, 10).toLowerCase(), key = str(body.key, 120);
        if (!lang || !key) return json({ ok: false, error: "lang_and_key_required" }, 400);
        await db.prepare(
          `INSERT INTO app_translations (id, lang_code, key, value, updated_at) VALUES (?, ?, ?, ?, ?)
           ON CONFLICT(lang_code, key) DO UPDATE SET value = excluded.value, updated_at = excluded.updated_at`
        ).bind(crypto.randomUUID(), lang, key, str(body.value, 4000), now()).run();
        await audit(db, admin, "appgo.translation.upsert", "translation", `${lang}:${key}`, {});
        return json({ ok: true });
      }
      const trDel = sub.match(/^translations\/([^/]+)$/);
      if (trDel && method === "DELETE") {
        if (!canManage) return deny();
        await db.prepare("DELETE FROM app_translations WHERE id = ?").bind(decodeURIComponent(trDel[1])).run();
        return json({ ok: true });
      }

      if (sub === "pages" && method === "GET") {
        const rows = await db.prepare("SELECT * FROM app_pages ORDER BY slug").all();
        return json({ ok: true, pages: rows.results ?? [] });
      }
      const pagePut = sub.match(/^pages\/([a-z0-9_-]+)$/);
      if (pagePut && method === "PUT") {
        if (!canManage) return deny();
        await db.prepare(
          `INSERT INTO app_pages (slug, title_ar, title_en, body_ar, body_en, enabled, updated_at)
           VALUES (?, ?, ?, ?, ?, ?, ?)
           ON CONFLICT(slug) DO UPDATE SET title_ar = excluded.title_ar, title_en = excluded.title_en,
             body_ar = excluded.body_ar, body_en = excluded.body_en, enabled = excluded.enabled, updated_at = excluded.updated_at`
        ).bind(pagePut[1], str(body.title_ar, 200), str(body.title_en, 200),
          str(body.body_ar, 20000), str(body.body_en, 20000), body.enabled === false ? 0 : 1, now()).run();
        await audit(db, admin, "appgo.page.update", "page", pagePut[1], {});
        return json({ ok: true });
      }

      if (sub === "settings" && method === "GET") {
        const rows = await db.prepare("SELECT key, value, updated_at FROM app_settings ORDER BY key").all();
        return json({ ok: true, settings: rows.results ?? [] });
      }
      if (sub === "settings" && method === "PUT") {
        if (!canManage) return deny();
        const entries = body.settings && typeof body.settings === "object" ? body.settings as Record<string, unknown> : {};
        for (const [key, value] of Object.entries(entries)) {
          if (!/^[a-z0-9_.-]{1,80}$/i.test(key)) continue;
          await db.prepare(
            `INSERT INTO app_settings (key, value, updated_at) VALUES (?, ?, ?)
             ON CONFLICT(key) DO UPDATE SET value = excluded.value, updated_at = excluded.updated_at`
          ).bind(key, str(value, 2000), now()).run();
        }
        await audit(db, admin, "appgo.settings.update", "settings", "app", { keys: Object.keys(entries) });
        return json({ ok: true });
      }

      if (sub === "notifications" && method === "GET") {
        const rows = await db.prepare(
          `SELECT n.*, p.display_name AS target_name FROM app_notifications n
           LEFT JOIN profiles p ON p.user_id = n.target_user_id ORDER BY n.created_at DESC LIMIT 100`
        ).all();
        return json({ ok: true, notifications: rows.results ?? [] });
      }
      if (sub === "notifications" && method === "POST") {
        if (!canManage) return deny();
        const title = str(body.title, 200);
        if (!title) return json({ ok: false, error: "title_required" }, 400);
        const audience = body.audience === "user" ? "user" : "all";
        const target = audience === "user" ? str(body.target_user_id, 80) : null;
        if (audience === "user" && !target) return json({ ok: false, error: "target_required" }, 400);
        const id = crypto.randomUUID();
        await db.prepare("INSERT INTO app_notifications (id, title, body, audience, target_user_id, created_by) VALUES (?, ?, ?, ?, ?, ?)")
          .bind(id, title, str(body.body, 4000), audience, target, admin.id).run();
        await audit(db, admin, "appgo.notification.send", "notification", id, { audience });
        return json({ ok: true, id }, 201);
      }
      const notifDel = sub.match(/^notifications\/([^/]+)$/);
      if (notifDel && method === "DELETE") {
        if (!canManage) return deny();
        await db.prepare("DELETE FROM app_notifications WHERE id = ?").bind(decodeURIComponent(notifDel[1])).run();
        return json({ ok: true });
      }

      if (sub === "support" && method === "GET") {
        const rows = await db.prepare(
          `SELECT t.*, p.display_name AS user_name, u.email AS user_email FROM support_tickets t
           JOIN users u ON u.id = t.user_id LEFT JOIN profiles p ON p.user_id = t.user_id
           ORDER BY CASE t.status WHEN 'open' THEN 0 ELSE 1 END, t.created_at DESC LIMIT 200`
        ).all();
        return json({ ok: true, tickets: rows.results ?? [] });
      }
      const ticketPut = sub.match(/^support\/([^/]+)$/);
      if (ticketPut && method === "PUT") {
        const status = ["open", "answered", "closed"].includes(str(body.status, 20)) ? str(body.status, 20) : "answered";
        await db.prepare("UPDATE support_tickets SET reply = ?, status = ?, updated_at = ? WHERE id = ?")
          .bind(str(body.reply, 4000), status, now(), decodeURIComponent(ticketPut[1])).run();
        await audit(db, admin, "appgo.support.reply", "support_ticket", ticketPut[1], { status });
        return json({ ok: true });
      }

      if (sub === "deletion-requests" && method === "GET") {
        const rows = await db.prepare(
          `SELECT d.*, p.display_name AS user_name, u.email AS user_email, u.status AS user_status
           FROM account_deletion_requests d JOIN users u ON u.id = d.user_id
           LEFT JOIN profiles p ON p.user_id = d.user_id ORDER BY d.created_at DESC LIMIT 200`
        ).all();
        return json({ ok: true, requests: rows.results ?? [] });
      }
      const delPut = sub.match(/^deletion-requests\/([^/]+)$/);
      if (delPut && method === "PUT") {
        if (!canManage) return deny();
        const decision = body.decision === "approved" ? "approved" : "rejected";
        const req = await db.prepare("SELECT user_id, status FROM account_deletion_requests WHERE id = ?")
          .bind(decodeURIComponent(delPut[1])).first<{ user_id: string; status: string }>();
        if (!req) return json({ ok: false, error: "not_found" }, 404);
        await db.prepare("UPDATE account_deletion_requests SET status = ?, handled_by = ?, handled_at = ? WHERE id = ?")
          .bind(decision, admin.id, now(), decodeURIComponent(delPut[1])).run();
        if (decision === "approved") {
          await db.prepare("UPDATE users SET status = 'deleted', updated_at = ? WHERE id = ?").bind(now(), req.user_id).run();
          await db.prepare("UPDATE user_sessions SET revoked_at = ? WHERE user_id = ? AND revoked_at IS NULL").bind(now(), req.user_id).run();
        }
        await audit(db, admin, `appgo.deletion.${decision}`, "user", req.user_id, {});
        return json({ ok: true });
      }

      if (sub === "bans" && method === "GET") {
        const rows = await db.prepare(
          `SELECT b.*, p.display_name AS user_name, u.email AS user_email, u.status AS user_status
           FROM user_ban_records b JOIN users u ON u.id = b.user_id
           LEFT JOIN profiles p ON p.user_id = b.user_id ORDER BY b.created_at DESC LIMIT 200`
        ).all();
        const suspended = await db.prepare(
          `SELECT u.id, u.email, u.status, p.display_name AS user_name FROM users u
           LEFT JOIN profiles p ON p.user_id = u.id WHERE u.status = 'suspended' LIMIT 200`
        ).all();
        return json({ ok: true, bans: rows.results ?? [], suspended: suspended.results ?? [] });
      }
      if (sub === "bans" && method === "POST") {
        if (!canManage) return deny();
        const userId = str(body.user_id, 80);
        if (!userId) return json({ ok: false, error: "user_id_required" }, 400);
        const id = crypto.randomUUID();
        await db.prepare("INSERT INTO user_ban_records (id, user_id, reason, expires_at, created_by) VALUES (?, ?, ?, ?, ?)")
          .bind(id, userId, str(body.reason, 1000), str(body.expires_at, 40) || null, admin.id).run();
        await db.prepare("UPDATE users SET status = 'suspended', updated_at = ? WHERE id = ? AND status = 'active'").bind(now(), userId).run();
        await db.prepare("UPDATE user_sessions SET revoked_at = ? WHERE user_id = ? AND revoked_at IS NULL").bind(now(), userId).run();
        await audit(db, admin, "appgo.user.ban", "user", userId, { reason: str(body.reason, 200) });
        return json({ ok: true, id }, 201);
      }
      const unban = sub.match(/^bans\/([^/]+)\/lift$/);
      if (unban && method === "POST") {
        if (!canManage) return deny();
        const record = await db.prepare("SELECT user_id FROM user_ban_records WHERE id = ?")
          .bind(decodeURIComponent(unban[1])).first<{ user_id: string }>();
        const userId = record?.user_id ?? decodeURIComponent(unban[1]);
        await db.prepare("UPDATE user_ban_records SET lifted_at = ?, lifted_by = ? WHERE user_id = ? AND lifted_at IS NULL")
          .bind(now(), admin.id, userId).run();
        await db.prepare("UPDATE users SET status = 'active', updated_at = ? WHERE id = ? AND status = 'suspended'").bind(now(), userId).run();
        await audit(db, admin, "appgo.user.unban", "user", userId, {});
        return json({ ok: true });
      }

      if (sub === "roles" && method === "GET") {
        const rows = await db.prepare("SELECT * FROM app_roles ORDER BY is_system DESC, name").all();
        return json({ ok: true, roles: rows.results ?? [] });
      }
      if (sub === "roles" && method === "POST") {
        if (admin.role !== "owner") return deny();
        const name = str(body.name, 40).toLowerCase();
        if (!/^[a-z][a-z0-9_-]{1,39}$/.test(name)) return json({ ok: false, error: "invalid_name" }, 400);
        const permissions = Array.isArray(body.permissions)
          ? body.permissions.filter((p) => typeof p === "string").slice(0, 60) : [];
        await db.prepare(
          `INSERT INTO app_roles (name, label, permissions_json, is_system, updated_at) VALUES (?, ?, ?, 0, ?)
           ON CONFLICT(name) DO UPDATE SET label = excluded.label,
             permissions_json = excluded.permissions_json, updated_at = excluded.updated_at`
        ).bind(name, str(body.label, 80) || name, JSON.stringify(permissions), now()).run();
        await audit(db, admin, "appgo.role.upsert", "role", name, { permissions });
        return json({ ok: true });
      }
      const roleDel = sub.match(/^roles\/([^/]+)$/);
      if (roleDel && method === "DELETE") {
        if (admin.role !== "owner") return deny();
        await db.prepare("DELETE FROM app_roles WHERE name = ? AND is_system = 0")
          .bind(decodeURIComponent(roleDel[1])).run();
        await audit(db, admin, "appgo.role.delete", "role", roleDel[1], {});
        return json({ ok: true });
      }

      return json({ ok: false, error: "not_found" }, 404);
    }
  } catch (error) {
    const message = error instanceof Error ? error.message : "";
    if (/no such table/i.test(message))
      return json({ ok: false, error: "appgo_migration_pending", message: "طبّق هجرة D1 رقم 0075 أولًا" }, 503);
    console.error("[appgo] route failed", path, message);
    return json({ ok: false, error: "appgo_unavailable" }, 500);
  }
  return null;
}
