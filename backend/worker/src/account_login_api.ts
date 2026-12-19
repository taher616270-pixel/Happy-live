// Account Switch 1.1.20 + Advanced Login 1.1.19 exactly as their
// files, on the web track.
// Switch: GET my-accounts, POST add-account (token_new_account = the
// other account's own live session token, <=14 days, never a device
// token), POST switch-account (key + that account's token -> a fresh
// session for the OTHER side of the link only). Panel:
// account-switch/settings «حسابات لكل جهاز» (register_account 1..1000,
// default 3) under «المستخدمون».
// Advanced login: Google is part of the feature. GET account/links,
// POST account/bind (google id_token), public GET auth/login-methods
// (what the sign-in screen may show), panel tab «تسجيل الدخول بـGoogle»
// (google_login_enabled yes/no + google_client_id + setup guide +
// POST admin/login-methods/google/test). Phone/Apple/Huawei/Facebook/
// TikTok/X/Snapchat are separate addons not in this package: their
// buttons never appear and no keys are invented for them.
export type LoginUser = { id: string; email?: string; display_name: string | null };
export type LoginAdmin = { id: string; username: string; display_name: string; role: string };
export type LoginDeps = {
  json: (data: unknown, status?: number) => Response;
  authenticatedUser: (request: Request, db: D1Database) => Promise<LoginUser | null>;
  authenticatedAdmin: (request: Request, db: D1Database) => Promise<LoginAdmin | null>;
  hasAdminPermission: (actor: LoginAdmin, permission: string) => boolean;
  sha256: (value: string) => Promise<string>;
  createSession: (db: D1Database, userId: string) => Promise<{ accessToken: string; expiresAt: string }>;
  defaultGoogleClientId: string;
};

async function setting(db: D1Database, key: string): Promise<string | null> {
  const row = await db.prepare("SELECT setting_value FROM platform_settings WHERE setting_key=? LIMIT 1")
    .bind(key).first<{ setting_value: string }>().catch(() => null);
  return row?.setting_value ?? null;
}
async function setSetting(db: D1Database, key: string, value: string) {
  await db.prepare(
    "INSERT INTO platform_settings (setting_key,setting_value,updated_at) VALUES (?,?,?) " +
    "ON CONFLICT(setting_key) DO UPDATE SET setting_value=excluded.setting_value, updated_at=excluded.updated_at"
  ).bind(key, value, new Date().toISOString()).run();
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

export async function googleConfig(db: D1Database, envClientId: string | undefined, fallback: string) {
  const [enabledRaw, clientRaw, featureRaw] = await Promise.all([
    setting(db, "google_login_enabled"), setting(db, "google_client_id"),
    setting(db, "app_features.advanced_login")
  ]);
  const clientId = (clientRaw ?? "").trim() || (envClientId ?? "").trim() || fallback;
  return {
    enabled: featureRaw !== "false" && featureRaw !== "0" &&
      enabledRaw !== "no" && enabledRaw !== "false" && enabledRaw !== "0",
    clientId,
    clientIdFromPanel: Boolean((clientRaw ?? "").trim())
  };
}

export async function verifyGoogleIdToken(idToken: string, clientId: string) {
  const response = await fetch(
    "https://oauth2.googleapis.com/tokeninfo?id_token=" + encodeURIComponent(idToken),
    { headers: { accept: "application/json" } }
  );
  if (!response.ok) return null;
  const claims = await response.json() as Record<string, unknown>;
  const issuer = String(claims.iss ?? "");
  const audience = String(claims.aud ?? "");
  const expiresAt = Number(claims.exp ?? 0);
  const subject = String(claims.sub ?? "");
  const email = String(claims.email ?? "").trim().toLowerCase();
  const emailVerified = claims.email_verified === true || claims.email_verified === "true";
  if (audience !== clientId ||
      !["accounts.google.com", "https://accounts.google.com"].includes(issuer) ||
      !Number.isFinite(expiresAt) || expiresAt <= Math.floor(Date.now() / 1000) ||
      !subject || subject.length > 255 || !emailVerified ||
      !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) return null;
  return { subject, email, name: String(claims.name ?? "").trim().slice(0, 50) };
}

function maskEmail(email: string): string {
  const [local, domain] = email.split("@");
  if (!domain) return email;
  const head = local.slice(0, 1);
  return `${head}${"*".repeat(Math.max(1, local.length - 1))}@${domain}`;
}
function maskPhone(phone: string): string {
  if (phone.length <= 4) return phone;
  return "*".repeat(phone.length - 4) + phone.slice(-4);
}

type AccountRow = {
  id: string; name: string | null; uid: string | null; image: string | null;
  key: string | null; expire: string | null;
};
async function accountCard(db: D1Database, userId: string, link?: { key: string | null; expire: string | null }) {
  const row = await db.prepare(
    "SELECT u.id, p.display_name AS name, p.happy_id AS uid, p.avatar_key AS image " +
    "FROM users u LEFT JOIN profiles p ON p.user_id=u.id WHERE u.id=? LIMIT 1"
  ).bind(userId).first<{ id: string; name: string | null; uid: string | null; image: string | null }>();
  if (!row) return null;
  return {
    id: row.id, image: row.image ?? "", name: row.name ?? "", uid: row.uid ?? "",
    key: link?.key ?? null, expire: link?.expire ?? null, can_switch: Boolean(link?.key)
  };
}
async function linkedAccounts(db: D1Database, userId: string) {
  const links = await db.prepare(
    "SELECT parent_user_id, child_user_id, \"key\" AS link_key, expire FROM user_accounts " +
    "WHERE parent_user_id=? OR child_user_id=? ORDER BY id ASC"
  ).bind(userId, userId).all<{ parent_user_id: string; child_user_id: string; link_key: string | null; expire: string | null }>();
  const others: NonNullable<Awaited<ReturnType<typeof accountCard>>>[] = [];
  let firstLink: { key: string | null; expire: string | null } | null = null;
  for (const link of links.results ?? []) {
    firstLink ??= { key: link.link_key, expire: link.expire };
    const otherId = link.parent_user_id === userId ? link.child_user_id : link.parent_user_id;
    const card = await accountCard(db, otherId, { key: link.link_key, expire: link.expire });
    if (card) others.push(card);
  }
  return { others, firstLink };
}
// AccountProof: only the other account's own live session token proves
// it, and only while it is fresh (<=14 days) and not revoked.
async function proofOwner(db: D1Database, deps: LoginDeps, token: string) {
  if (!token || token.length > 512) return null;
  const row = await db.prepare(
    "SELECT u.id, u.status, s.created_at FROM user_sessions s " +
    "INNER JOIN users u ON u.id=s.user_id " +
    "WHERE s.token_hash=? AND s.revoked_at IS NULL AND s.expires_at>? LIMIT 1"
  ).bind(await deps.sha256(token), new Date().toISOString())
    .first<{ id: string; status: string; created_at: string }>();
  if (!row || row.status !== "active") return null;
  const ageMs = Date.now() - Date.parse(row.created_at);
  if (!Number.isFinite(ageMs) || ageMs > 14 * 86400000) return null;
  return row.id;
}

export async function handleAccountLoginApi(
  request: Request,
  env: { DB?: D1Database; GOOGLE_CLIENT_ID?: string },
  deps: LoginDeps
): Promise<Response | null> {
  const url = new URL(request.url);
  const path = url.pathname;
  const isSwitch = path === "/api/v1/my-accounts" || path === "/api/v1/add-account" ||
    path === "/api/v1/switch-account";
  const isLinks = path === "/api/v1/account/links" || path === "/api/v1/account/bind";
  const isPublic = path === "/api/v1/auth/login-methods";
  const isAdmin = path.startsWith("/api/v1/admin/account-switch/") ||
    path.startsWith("/api/v1/admin/login-methods/");
  if (!isSwitch && !isLinks && !isPublic && !isAdmin) return null;
  if (!env.DB) return deps.json({ ok: false, error: "database_unavailable" }, 503);
  const db = env.DB;

  try {
    if (isPublic && request.method === "GET") {
      const google = await googleConfig(db, env.GOOGLE_CLIENT_ID, deps.defaultGoogleClientId);
      return deps.json({
        ok: true,
        methods: google.enabled
          ? [{ type: "google", label: "تسجيل الدخول بـGoogle", clientId: google.clientId }]
          : [],
        google: { enabled: google.enabled, clientId: google.enabled ? google.clientId : "" }
      });
    }

    if (isAdmin) {
      const actor = await deps.authenticatedAdmin(request, db);
      if (!actor) return deps.json({ ok: false, error: "authentication_required" }, 401);
      const canManage = actor.role === "owner" || actor.role === "admin";

      if (path === "/api/v1/admin/account-switch/settings" && request.method === "GET") {
        if (!deps.hasAdminPermission(actor, "dashboard.read"))
          return deps.json({ error: "permission_denied" }, 403);
        const raw = await setting(db, "register_account");
        const limit = Math.min(1000, Math.max(1, Math.trunc(Number(raw) || 3)));
        return deps.json({ ok: true, register_account: limit });
      }
      if (path === "/api/v1/admin/account-switch/settings" && request.method === "POST") {
        if (!canManage) return deps.json({ error: "permission_denied" }, 403);
        const b = await body(request);
        const limit = Math.trunc(Number(b.register_account));
        if (!Number.isInteger(limit) || limit < 1 || limit > 1000)
          return deps.json({ error: "invalid_register_account" }, 400);
        await setSetting(db, "register_account", String(limit));
        return deps.json({ ok: true, register_account: limit, message: "تم تحديث الإعدادات بنجاح!" });
      }
      if (path === "/api/v1/admin/login-methods/google" && request.method === "GET") {
        if (!deps.hasAdminPermission(actor, "dashboard.read"))
          return deps.json({ error: "permission_denied" }, 403);
        const google = await googleConfig(db, env.GOOGLE_CLIENT_ID, deps.defaultGoogleClientId);
        return deps.json({
          ok: true,
          google_login_enabled: (await setting(db, "google_login_enabled")) === "no" ? "no" : "yes",
          google_client_id: (await setting(db, "google_client_id")) ?? "",
          effective_client_id: google.clientId,
          client_id_from_panel: google.clientIdFromPanel
        });
      }
      if (path === "/api/v1/admin/login-methods/google" && request.method === "POST") {
        if (!canManage) return deps.json({ error: "permission_denied" }, 403);
        const b = await body(request);
        const enabled = b.google_login_enabled === "no" || b.google_login_enabled === false ? "no" : "yes";
        const clientId = typeof b.google_client_id === "string" ? b.google_client_id.trim().slice(0, 255) : "";
        if (clientId && !/^\d+-[a-z0-9]+\.apps\.googleusercontent\.com$/i.test(clientId))
          return deps.json({ ok: false, error: "invalid_client_id",
            message: "Google Client ID غير صحيح الشكل: أرقام ثم شرطة ثم حروف ثم .apps.googleusercontent.com." }, 400);
        await setSetting(db, "google_login_enabled", enabled);
        await setSetting(db, "google_client_id", clientId);
        return deps.json({ ok: true, google_login_enabled: enabled, google_client_id: clientId });
      }
      if (path === "/api/v1/admin/login-methods/google/test" && request.method === "POST") {
        if (!canManage) return deps.json({ error: "permission_denied" }, 403);
        const google = await googleConfig(db, env.GOOGLE_CLIENT_ID, deps.defaultGoogleClientId);
        if (!google.clientId)
          return deps.json({ ok: false, message: "Google Client ID فارغ: يُرفض الدخول حتى تحفظه." }, 400);
        if (!/^\d+-[a-z0-9]+\.apps\.googleusercontent\.com$/i.test(google.clientId))
          return deps.json({ ok: false, message: "Google Client ID غير صحيح الشكل: أرقام ثم شرطة ثم حروف ثم .apps.googleusercontent.com." }, 400);
        try {
          const probe = await fetch("https://oauth2.googleapis.com/tokeninfo?id_token=probe",
            { headers: { accept: "application/json" } });
          // A 400 for the bogus probe token still proves Google answers.
          if (probe.status >= 500)
            return deps.json({ ok: false, message: "ردّ Google بخطأ. حاول بعد دقيقة." }, 502);
        } catch {
          return deps.json({ ok: false, message: "تعذّر الوصول إلى Google من هذا السيرفر." }, 502);
        }
        return deps.json({ ok: true, message: "الـID صحيح الشكل وGoogle يرد." });
      }
      return deps.json({ error: "not_found" }, 404);
    }

    const viewer = await deps.authenticatedUser(request, db);
    if (!viewer) return deps.json({ ok: false, error: "authentication_required" }, 401);

    if (isSwitch) {
      if (!await featureOn(db, "account_switch")) return deps.json({ error: "not_found" }, 404);
      if (path === "/api/v1/my-accounts" && request.method === "GET") {
        const { others, firstLink } = await linkedAccounts(db, viewer.id);
        const current = await accountCard(db, viewer.id, firstLink ?? undefined);
        return deps.json({ ok: true, success: 1, message: "success",
          data: { current: current ? { ...current, can_switch: false } : null, other: others } });
      }
      if (path === "/api/v1/add-account" && request.method === "POST") {
        const b = await body(request);
        const token = typeof b.token_new_account === "string" ? b.token_new_account : "";
        if (!token) return deps.json({ ok: false, success: 0, message: "missing params" }, 422);
        const otherId = await proofOwner(db, deps, token);
        if (!otherId) return deps.json({ ok: false, success: 0, message: "user token not found" }, 400);
        if (otherId === viewer.id)
          return deps.json({ ok: false, success: 0, message: "غير مسموح بأضافة نفس الحساب!" }, 400);
        // Linking replaces this account's previous links, as in the
        // package's linkAccountWithDevice.
        await db.prepare("DELETE FROM user_accounts WHERE parent_user_id=? OR child_user_id=?")
          .bind(otherId, otherId).run();
        const key = crypto.randomUUID() + crypto.randomUUID();
        const expire = new Date(Date.now() + 14 * 86400000).toISOString();
        const ts = new Date().toISOString();
        await db.prepare(
          "INSERT INTO user_accounts (parent_user_id,child_user_id,device_token,\"key\",expire,created_at,updated_at) " +
          "VALUES (?,?,NULL,?,?,?,?)"
        ).bind(viewer.id, otherId, key, expire, ts, ts).run();
        const { others } = await linkedAccounts(db, viewer.id);
        const current = await accountCard(db, viewer.id, { key, expire });
        return deps.json({ ok: true, success: 1,
          data: { current: current ? { ...current, can_switch: false } : null, other: others } });
      }
      if (path === "/api/v1/switch-account" && request.method === "POST") {
        const b = await body(request);
        const key = typeof b.key === "string" ? b.key : "";
        const token = typeof b.token === "string" ? b.token : "";
        if (!key) return deps.json({ ok: false, success: 0, message: "missing params" }, 422);
        if (!token) return deps.json({ ok: false, success: 0, message: "token not valid" }, 422);
        const link = await db.prepare(
          "SELECT parent_user_id, child_user_id FROM user_accounts WHERE \"key\"=? LIMIT 1"
        ).bind(key).first<{ parent_user_id: string; child_user_id: string }>();
        if (!link) return deps.json({ ok: false, success: 0, message: "missing params" }, 422);
        if (link.parent_user_id !== viewer.id && link.child_user_id !== viewer.id)
          return deps.json({ ok: false, success: 0, message: "غير مسموح" }, 403);
        const otherId = link.parent_user_id === viewer.id ? link.child_user_id : link.parent_user_id;
        const provedId = await proofOwner(db, deps, token);
        if (provedId !== otherId)
          return deps.json({ ok: false, success: 0, message: "token not valid" }, 422);
        const session = await deps.createSession(db, otherId);
        const card = await accountCard(db, otherId);
        return deps.json({ ok: true, success: 1, message: "success",
          data: { id: otherId, is_first: false, auth_token: session.accessToken,
            accessToken: session.accessToken, expiresAt: session.expiresAt,
            user: card ? { id: card.id, happy_id: card.uid, name: card.name, avatar_url: card.image } : null } });
      }
      return deps.json({ error: "not_found" }, 404);
    }

    // account/links + account/bind (advanced_login)
    if (!await featureOn(db, "advanced_login")) return deps.json({ error: "not_found" }, 404);
    if (path === "/api/v1/account/links" && request.method === "GET") {
      const row = await db.prepare(
        "SELECT email, phone, password_hash, google_id, facebook_id, huawei_id, apple_id, auth_provider, auth_subject " +
        "FROM users WHERE id=? LIMIT 1"
      ).bind(viewer.id).first<Record<string, unknown>>();
      if (!row) return deps.json({ error: "not_found" }, 404);
      const google = await googleConfig(db, env.GOOGLE_CLIENT_ID, deps.defaultGoogleClientId);
      const googleId = (row.google_id as string) ||
        (row.auth_provider === "google" ? (row.auth_subject as string) : null);
      return deps.json({
        ok: true,
        data: {
          email: row.email ? maskEmail(String(row.email)) : null,
          phone: row.phone ? maskPhone(String(row.phone)) : null,
          has_password: Boolean(row.password_hash),
          google: { linked: Boolean(googleId), available: google.enabled },
          facebook: { linked: Boolean(row.facebook_id), available: false },
          huawei: { linked: Boolean(row.huawei_id), available: false },
          apple: { linked: Boolean(row.apple_id), available: false }
        }
      });
    }
    if (path === "/api/v1/account/bind" && request.method === "POST") {
      const b = await body(request);
      const type = typeof b.type === "string" ? b.type : (typeof b.social_type === "string" ? b.social_type : "");
      if (type && type !== "google")
        return deps.json({ ok: false, error: "auth.invalid_login_method" }, 422);
      const idToken = typeof b.id_token === "string" ? b.id_token
        : (typeof b.idToken === "string" ? b.idToken : "");
      if (!idToken) return deps.json({ ok: false, message: "رمز Google غير موجود" }, 422);
      const google = await googleConfig(db, env.GOOGLE_CLIENT_ID, deps.defaultGoogleClientId);
      if (!google.enabled)
        return deps.json({ ok: false, message: "الدخول بـGoogle غير مُعدّ" }, 403);
      const identity = await verifyGoogleIdToken(idToken, google.clientId);
      if (!identity)
        return deps.json({ ok: false, message: "رمز Google غير موجود أو غير صالح" }, 401);
      const owner = await db.prepare(
        "SELECT id FROM users WHERE google_id=? OR (auth_provider='google' AND auth_subject=?) LIMIT 1"
      ).bind(identity.subject, identity.subject).first<{ id: string }>();
      if (owner && owner.id !== viewer.id)
        return deps.json({ ok: false, message: "حساب Google هذا مرتبط بحساب آخر" }, 409);
      await db.prepare("UPDATE users SET google_id=?, updated_at=? WHERE id=?")
        .bind(identity.subject, new Date().toISOString(), viewer.id).run();
      return deps.json({ ok: true, success: 1, data: { google: { linked: true } } });
    }
    return deps.json({ error: "not_found" }, 404);
  } catch (error) {
    const message = error instanceof Error ? error.message : "";
    if (/no such table|no such column/i.test(message))
      return deps.json({ ok: false, error: "migration_pending", message: "هجرة 0088 لم تُطبق على قاعدة البيانات بعد" }, 503);
    throw error;
  }
}
