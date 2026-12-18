// Owner-only management of web control-panel admin accounts (rebuild of the
// still-missing part of PR #27 on current main; schema from 0020/0021/0023,
// relational audit actor from 0070). See docs/integration-status-2026-12-18.md.

export type AdminAccountsActor = { id: string; username: string; display_name: string; role: string };
export type AdminAccountsDeps = {
  json: (data: unknown, status?: number) => Response;
  authenticatedAdmin: (request: Request, db: D1Database) => Promise<AdminAccountsActor | null>;
  hashPassword: (password: string) => Promise<string>;
  verifyPassword: (password: string, stored: string) => Promise<boolean>;
};

const UUID = /^[0-9a-f-]{36}$/i;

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

function auditStatement(
  db: D1Database,
  actor: AdminAccountsActor,
  action: string,
  targetId: string,
  details: Record<string, unknown>,
  now: string
): D1PreparedStatement {
  return db.prepare(
    "INSERT INTO admin_audit_logs (id, actor_user_id, actor_admin_id, action, target_type, target_id, details_json, created_at) VALUES (?, NULL, ?, ?, 'admin_account', ?, ?, ?)"
  ).bind(
    crypto.randomUUID(), actor.id, action, targetId,
    JSON.stringify({ ...details, adminId: actor.id, adminUsername: actor.username }),
    now
  );
}

export async function handleAdminAccountsApi(
  request: Request,
  env: { DB?: D1Database },
  deps: AdminAccountsDeps
): Promise<Response | null> {
  const url = new URL(request.url);
  const path = url.pathname;
  const isAccounts = path === "/api/v1/admin/accounts" ||
    /^\/api\/v1\/admin\/accounts\/[0-9a-f-]{36}\/(status|role|password|sessions\/revoke)$/i.test(path);
  const isChangePassword = path === "/api/v1/admin/auth/change-password";
  if (!isAccounts && !isChangePassword) return null;
  if (!env.DB) return deps.json({ error: "database_unavailable" }, 503);
  const db = env.DB;

  const actor = await deps.authenticatedAdmin(request, db);
  if (!actor) return deps.json({ error: "authentication_required" }, 401);
  const now = new Date().toISOString();

  if (isChangePassword) {
    if (request.method !== "POST") return deps.json({ error: "method_not_allowed" }, 405);
    const body = await readBody(request);
    const current = typeof body.currentPassword === "string" ? body.currentPassword : "";
    const next = typeof body.newPassword === "string" ? body.newPassword : "";
    if (next.length < 10 || next.length > 200) {
      return deps.json({ error: "weak_password", message: "كلمة المرور يجب أن تكون 10 أحرف على الأقل" }, 400);
    }
    const row = await db.prepare(
      "SELECT password_hash FROM admin_accounts WHERE id = ? LIMIT 1"
    ).bind(actor.id).first<{ password_hash: string }>();
    if (!row || !(await deps.verifyPassword(current, row.password_hash))) {
      return deps.json({ error: "invalid_current_password" }, 403);
    }
    await db.batch([
      db.prepare("UPDATE admin_accounts SET password_hash = ?, updated_at = ? WHERE id = ?")
        .bind(await deps.hashPassword(next), now, actor.id),
      db.prepare(
        "UPDATE admin_sessions SET revoked_at = ? WHERE admin_id = ? AND revoked_at IS NULL AND id NOT IN (SELECT id FROM admin_sessions WHERE admin_id = ? AND revoked_at IS NULL ORDER BY created_at DESC LIMIT 1)"
      ).bind(now, actor.id, actor.id),
      auditStatement(db, actor, "admin_account.password.change", actor.id, {}, now)
    ]);
    return deps.json({ ok: true });
  }

  // Account management is owner-only (admins.manage is granted to no role;
  // the owner bypass plus this explicit check are the gate).
  if (actor.role !== "owner") return deps.json({ error: "permission_denied" }, 403);

  if (path === "/api/v1/admin/accounts" && request.method === "GET") {
    const rows = await db.prepare(
      "SELECT a.id, a.username, a.display_name AS displayName, a.status, a.created_at AS createdAt, a.updated_at AS updatedAt, r.role, " +
      "(SELECT COUNT(*) FROM admin_sessions s WHERE s.admin_id = a.id AND s.revoked_at IS NULL AND s.expires_at > ?) AS activeSessions " +
      "FROM admin_accounts a INNER JOIN admin_account_roles r ON r.admin_id = a.id ORDER BY a.created_at ASC"
    ).bind(now).all();
    return deps.json({ ok: true, accounts: rows.results ?? [] });
  }

  if (path === "/api/v1/admin/accounts" && request.method === "POST") {
    const body = await readBody(request);
    const username = typeof body.username === "string" ? body.username.trim() : "";
    const displayName = typeof body.displayName === "string" ? body.displayName.trim().slice(0, 80) : "";
    const password = typeof body.password === "string" ? body.password : "";
    const role = body.role === "admin" ? "admin" : "moderator";
    if (!/^[A-Za-z0-9_.-]{3,40}$/.test(username)) {
      return deps.json({ error: "invalid_username", message: "اسم المستخدم 3-40 حرفًا (حروف وأرقام و_.-)" }, 400);
    }
    if (password.length < 10 || password.length > 200) {
      return deps.json({ error: "weak_password", message: "كلمة المرور يجب أن تكون 10 أحرف على الأقل" }, 400);
    }
    const existing = await db.prepare(
      "SELECT id FROM admin_accounts WHERE username = ? COLLATE NOCASE LIMIT 1"
    ).bind(username).first();
    if (existing) return deps.json({ error: "username_taken" }, 409);
    const id = crypto.randomUUID();
    await db.batch([
      db.prepare(
        "INSERT INTO admin_accounts (id, username, display_name, password_hash, status, created_at, updated_at) VALUES (?, ?, ?, ?, 'active', ?, ?)"
      ).bind(id, username, displayName || username, await deps.hashPassword(password), now, now),
      db.prepare("INSERT INTO admin_account_roles (admin_id, role, created_at) VALUES (?, ?, ?)")
        .bind(id, role, now),
      auditStatement(db, actor, "admin_account.create", id, { username, role }, now)
    ]);
    return deps.json({ ok: true, account: { id, username, displayName: displayName || username, role, status: "active" } }, 201);
  }

  const actionRoute = path.match(/^\/api\/v1\/admin\/accounts\/([0-9a-f-]{36})\/(status|role|password|sessions\/revoke)$/i);
  if (!actionRoute) return deps.json({ error: "method_not_allowed" }, 405);
  const targetId = actionRoute[1];
  const action = actionRoute[2].toLowerCase();
  if (!UUID.test(targetId)) return deps.json({ error: "invalid_account" }, 400);
  const target = await db.prepare(
    "SELECT a.id, a.username, a.status, r.role FROM admin_accounts a INNER JOIN admin_account_roles r ON r.admin_id = a.id WHERE a.id = ? LIMIT 1"
  ).bind(targetId).first<{ id: string; username: string; status: string; role: string }>();
  if (!target) return deps.json({ error: "account_not_found" }, 404);
  const body = await readBody(request);

  if (action === "status" && request.method === "PATCH") {
    const status = body.status === "disabled" ? "disabled" : body.status === "active" ? "active" : "";
    if (!status) return deps.json({ error: "invalid_status" }, 400);
    if (status === "disabled" && (targetId === actor.id || target.role === "owner")) {
      return deps.json({ error: "cannot_disable_owner_or_self" }, 403);
    }
    const statements = [
      db.prepare("UPDATE admin_accounts SET status = ?, updated_at = ? WHERE id = ?").bind(status, now, targetId),
      auditStatement(db, actor, status === "disabled" ? "admin_account.disable" : "admin_account.enable", targetId, { username: target.username }, now)
    ];
    if (status === "disabled") {
      statements.splice(1, 0, db.prepare(
        "UPDATE admin_sessions SET revoked_at = ? WHERE admin_id = ? AND revoked_at IS NULL"
      ).bind(now, targetId));
    }
    await db.batch(statements);
    return deps.json({ ok: true, id: targetId, status });
  }

  if (action === "role" && request.method === "PATCH") {
    const role = body.role === "admin" ? "admin" : body.role === "moderator" ? "moderator" : "";
    if (!role) return deps.json({ error: "invalid_role", message: "الدور admin أو moderator فقط" }, 400);
    if (targetId === actor.id || target.role === "owner") {
      return deps.json({ error: "cannot_change_owner_or_self_role" }, 403);
    }
    await db.batch([
      db.prepare("UPDATE admin_account_roles SET role = ? WHERE admin_id = ?").bind(role, targetId),
      auditStatement(db, actor, "admin_account.role", targetId, { username: target.username, role }, now)
    ]);
    return deps.json({ ok: true, id: targetId, role });
  }

  if (action === "password" && request.method === "POST") {
    const password = typeof body.password === "string" ? body.password : "";
    if (password.length < 10 || password.length > 200) {
      return deps.json({ error: "weak_password", message: "كلمة المرور يجب أن تكون 10 أحرف على الأقل" }, 400);
    }
    if (target.role === "owner" && targetId !== actor.id) {
      return deps.json({ error: "cannot_reset_owner_password" }, 403);
    }
    await db.batch([
      db.prepare("UPDATE admin_accounts SET password_hash = ?, updated_at = ? WHERE id = ?")
        .bind(await deps.hashPassword(password), now, targetId),
      db.prepare("UPDATE admin_sessions SET revoked_at = ? WHERE admin_id = ? AND revoked_at IS NULL")
        .bind(now, targetId),
      auditStatement(db, actor, "admin_account.password.reset", targetId, { username: target.username }, now)
    ]);
    return deps.json({ ok: true, id: targetId });
  }

  if (action === "sessions/revoke" && request.method === "POST") {
    if (target.role === "owner" && targetId !== actor.id) {
      return deps.json({ error: "cannot_revoke_owner_sessions" }, 403);
    }
    const result = await db.prepare(
      "UPDATE admin_sessions SET revoked_at = ? WHERE admin_id = ? AND revoked_at IS NULL"
    ).bind(now, targetId).run();
    await auditStatement(db, actor, "admin_account.sessions.revoke", targetId, { username: target.username }, now).run();
    return deps.json({ ok: true, id: targetId, revokedSessions: result.meta?.changes ?? 0 });
  }

  return deps.json({ error: "method_not_allowed" }, 405);
}
