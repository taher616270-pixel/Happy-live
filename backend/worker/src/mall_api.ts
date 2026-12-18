// Mall delivery for the web track, rebuilt from the mall 2.1.136 feature
// semantics on migration 0074: store wares by type (bubbles 5, frames 4,
// entries 6, profile cards 28, entrance banners 12), buy/send with a
// server-side wallet deduction, the bag with use/take-off/send, and the
// panel's products, store types, settings, statistics and grants.

export type MallUser = { id: string; display_name: string | null };
export type MallAdmin = { id: string; username: string; display_name: string; role: string };
export type MallDeps = {
  json: (data: unknown, status?: number) => Response;
  authenticatedUser: (request: Request, db: D1Database) => Promise<MallUser | null>;
  authenticatedAdmin: (request: Request, db: D1Database) => Promise<MallAdmin | null>;
  hasAdminPermission: (actor: MallAdmin, permission: string) => boolean;
};

const WARE_TYPES = [5, 4, 6, 28, 12];

type WareRow = {
  id: string; ware_type: number; name: string; title: string; price: number;
  expire_days: number; image_url: string; svg_url: string; image_type: string;
  vip_level: number; enabled: number; sort_order: number;
};
type PackRow = {
  id: string; user_id: string; ware_id: string; ware_type: number; name: string;
  image_url: string; svg_url: string; image_type: string; days: number;
  expires_at: string | null; worn_at: string | null; is_used: number;
  sender_user_id: string | null; source: string; created_at: string;
};

async function readBody(request: Request): Promise<Record<string, unknown>> {
  try {
    const body = await request.json();
    return body && typeof body === "object" && !Array.isArray(body)
      ? body as Record<string, unknown> : {};
  } catch { return {}; }
}

async function mallSettings(db: D1Database): Promise<Record<string, string>> {
  const defaults: Record<string, string> = {
    "mall.enabled": "1",
    "mall.send_enabled": "1",
    "mall.types": JSON.stringify(WARE_TYPES.map((type) => ({ type, enabled: 1 })))
  };
  try {
    const rows = await db.prepare("SELECT key, value FROM mall_settings").all<{ key: string; value: string }>();
    for (const row of rows.results ?? []) defaults[row.key] = row.value;
  } catch { /* 0074 not applied yet */ }
  return defaults;
}

function storeTypes(settings: Record<string, string>): { type: number; enabled: boolean }[] {
  try {
    const parsed = JSON.parse(settings["mall.types"] || "[]");
    if (Array.isArray(parsed)) {
      const rows = parsed
        .filter((r) => r && WARE_TYPES.includes(Number(r.type)))
        .map((r) => ({ type: Number(r.type), enabled: Number(r.enabled) !== 0 }));
      const seen = new Set(rows.map((r) => r.type));
      for (const type of WARE_TYPES) if (!seen.has(type)) rows.push({ type, enabled: true });
      return rows;
    }
  } catch { /* fall through */ }
  return WARE_TYPES.map((type) => ({ type, enabled: true }));
}

function wareJson(row: WareRow) {
  return {
    id: row.id, type: row.ware_type, name: row.name, title: row.title,
    price: row.price, expire: row.expire_days, image: row.image_url,
    svg: row.svg_url, imageType: row.image_type, vipLevel: row.vip_level,
    enabled: row.enabled === 1, sortOrder: row.sort_order
  };
}

function packJson(row: PackRow) {
  const started = row.worn_at !== null;
  return {
    id: row.id, wareId: row.ware_id, type: row.ware_type, name: row.name,
    image: row.image_url, svg: row.svg_url, imageType: row.image_type,
    days: row.days, expiresAt: row.expires_at, isUsed: row.is_used === 1,
    sendable: row.is_used === 0 && !started, source: row.source,
    senderUserId: row.sender_user_id, createdAt: row.created_at
  };
}

async function balanceOf(db: D1Database, userId: string): Promise<number> {
  const row = await db.prepare("SELECT balance FROM user_wallets WHERE user_id = ? LIMIT 1")
    .bind(userId).first<{ balance: number }>();
  return row?.balance ?? 0;
}

async function resolveRecipient(db: D1Database, raw: unknown): Promise<string | null> {
  const value = typeof raw === "string" ? raw.trim() : "";
  if (!value) return null;
  const row = await db.prepare(
    "SELECT u.id FROM users u LEFT JOIN profiles p ON p.user_id = u.id " +
    "WHERE u.status = 'active' AND (u.id = ? OR p.happy_id = ?) LIMIT 1"
  ).bind(value, value).first<{ id: string }>();
  return row?.id ?? null;
}

function audit(db: D1Database, actor: MallAdmin, action: string, targetId: string, details: unknown, now: string) {
  return db.prepare(
    "INSERT INTO admin_audit_logs (id, actor_user_id, actor_admin_id, action, target_type, target_id, details_json, created_at) " +
    "VALUES (?, NULL, ?, ?, 'mall', ?, ?, ?)"
  ).bind(crypto.randomUUID(), actor.id, action, targetId,
    JSON.stringify({ ...(details as object), adminId: actor.id, adminUsername: actor.username }), now);
}

export async function handleMallApi(
  request: Request,
  env: { DB?: D1Database },
  deps: MallDeps
): Promise<Response | null> {
  const url = new URL(request.url);
  // Original endpoint names of mall 2.1.136 (mall_end_points.dart) answer on
  // the same handlers: user_info/my_pack, user_info/bag_sections,
  // user_info/use_pack_item, user_info/takeOff, mall/wabbleAll,
  // profile-frame-wares, send_pack, image-intro/{id}.
  const aliases: Record<string, string> = {
    "/api/v1/user_info/my_pack": "/api/v1/mall/bag",
    "/api/v1/user_info/bag_sections": "/api/v1/mall/me",
    "/api/v1/user_info/use_pack_item": "/api/v1/mall/use",
    "/api/v1/user_info/takeOff": "/api/v1/mall/takeoff",
    "/api/v1/send_pack": "/api/v1/mall/bag/send"
  };
  let path = aliases[url.pathname] ?? url.pathname;
  if (path === "/api/v1/mall/wabbleAll" || path === "/api/v1/profile-frame-wares") {
    url.searchParams.set("type", path.endsWith("wabbleAll") ? "12" : "28");
    path = "/api/v1/mall/wares";
  }
  if (/^\/api\/v1\/image-intro\//.test(path)) path = "/api/v1/mall/wares";
  if (!path.startsWith("/api/v1/mall/") && !path.startsWith("/api/v1/admin/mall/")) return null;
  if (!env.DB) return deps.json({ error: "database_unavailable" }, 503);
  const db = env.DB;
  const now = new Date().toISOString();
  const settings = await mallSettings(db);
  const types = storeTypes(settings);

  if (path.startsWith("/api/v1/admin/mall/")) {
    const actor = await deps.authenticatedAdmin(request, db);
    if (!actor) return deps.json({ error: "authentication_required" }, 401);
    const canRead = deps.hasAdminPermission(actor, "dashboard.read");
    const canEdit = actor.role === "owner" || actor.role === "admin";

    if (path === "/api/v1/admin/mall/stats" && request.method === "GET") {
      if (!canRead) return deps.json({ error: "permission_denied" }, 403);
      const [wares, packs, orders, byType, top] = await Promise.all([
        db.prepare("SELECT COUNT(*) AS total, SUM(enabled) AS enabled FROM mall_wares").first<{ total: number; enabled: number }>(),
        db.prepare("SELECT COUNT(*) AS total, SUM(is_used) AS worn FROM mall_packs").first<{ total: number; worn: number }>(),
        db.prepare("SELECT COUNT(*) AS total, COALESCE(SUM(price),0) AS revenue FROM mall_orders").first<{ total: number; revenue: number }>(),
        db.prepare("SELECT ware_type AS type, COUNT(*) AS total FROM mall_wares GROUP BY ware_type").all<{ type: number; total: number }>(),
        db.prepare(
          "SELECT o.ware_id AS wareId, w.name AS name, COUNT(*) AS sales, SUM(o.price) AS revenue " +
          "FROM mall_orders o LEFT JOIN mall_wares w ON w.id = o.ware_id GROUP BY o.ware_id ORDER BY sales DESC LIMIT 20"
        ).all<{ wareId: string; name: string | null; sales: number; revenue: number }>()
      ]);
      return deps.json({ ok: true, stats: {
        wares: wares?.total ?? 0, enabledWares: wares?.enabled ?? 0,
        packs: packs?.total ?? 0, wornPacks: packs?.worn ?? 0,
        orders: orders?.total ?? 0, revenue: orders?.revenue ?? 0,
        byType: byType.results ?? [], topWares: top.results ?? []
      } });
    }

    if (path === "/api/v1/admin/mall/wares" && request.method === "GET") {
      if (!canRead) return deps.json({ error: "permission_denied" }, 403);
      const rows = await db.prepare(
        "SELECT * FROM mall_wares ORDER BY ware_type, sort_order, created_at LIMIT 500"
      ).all<WareRow>();
      return deps.json({ ok: true, wares: (rows.results ?? []).map(wareJson), types, settings });
    }

    if (path === "/api/v1/admin/mall/wares" && request.method === "POST") {
      if (!canEdit) return deps.json({ error: "permission_denied" }, 403);
      const body = await readBody(request);
      const ware = wareInput(body);
      if (!ware) return deps.json({ error: "invalid_ware", message: "بيانات المنتج غير مكتملة" }, 400);
      const id = crypto.randomUUID();
      await db.batch([
        db.prepare(
          "INSERT INTO mall_wares (id, ware_type, name, title, price, expire_days, image_url, svg_url, image_type, vip_level, enabled, sort_order, created_at, updated_at) " +
          "VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
        ).bind(id, ware.type, ware.name, ware.title, ware.price, ware.expireDays, ware.image,
          ware.svg, ware.imageType, ware.vipLevel, ware.enabled, ware.sortOrder, now, now),
        audit(db, actor, "mall.ware.create", id, { name: ware.name, type: ware.type }, now)
      ]);
      return deps.json({ ok: true, id });
    }

    const wareMatch = path.match(/^\/api\/v1\/admin\/mall\/wares\/([^/]+)$/);
    if (wareMatch && (request.method === "PATCH" || request.method === "DELETE")) {
      if (!canEdit) return deps.json({ error: "permission_denied" }, 403);
      const id = decodeURIComponent(wareMatch[1]);
      if (request.method === "DELETE") {
        const held = await db.prepare("SELECT COUNT(*) AS total FROM mall_packs WHERE ware_id = ?")
          .bind(id).first<{ total: number }>();
        if ((held?.total ?? 0) > 0) {
          return deps.json({ error: "ware_in_use", message: "المنتج موجود في حقائب المستخدمين؛ عطّله بدل حذفه" }, 409);
        }
        await db.batch([
          db.prepare("DELETE FROM mall_wares WHERE id = ?").bind(id),
          audit(db, actor, "mall.ware.delete", id, {}, now)
        ]);
        return deps.json({ ok: true });
      }
      const ware = wareInput(await readBody(request));
      if (!ware) return deps.json({ error: "invalid_ware", message: "بيانات المنتج غير مكتملة" }, 400);
      await db.batch([
        db.prepare(
          "UPDATE mall_wares SET ware_type = ?, name = ?, title = ?, price = ?, expire_days = ?, image_url = ?, " +
          "svg_url = ?, image_type = ?, vip_level = ?, enabled = ?, sort_order = ?, updated_at = ? WHERE id = ?"
        ).bind(ware.type, ware.name, ware.title, ware.price, ware.expireDays, ware.image, ware.svg,
          ware.imageType, ware.vipLevel, ware.enabled, ware.sortOrder, now, id),
        audit(db, actor, "mall.ware.update", id, { name: ware.name, price: ware.price }, now)
      ]);
      return deps.json({ ok: true });
    }

    if (path === "/api/v1/admin/mall/settings" && request.method === "GET") {
      if (!canRead) return deps.json({ error: "permission_denied" }, 403);
      return deps.json({ ok: true, settings, types });
    }

    if (path === "/api/v1/admin/mall/settings" && request.method === "PATCH") {
      if (!canEdit) return deps.json({ error: "permission_denied" }, 403);
      const body = await readBody(request);
      const input = body.settings && typeof body.settings === "object" && !Array.isArray(body.settings)
        ? body.settings as Record<string, unknown> : body;
      const statements: D1PreparedStatement[] = [];
      const changed: string[] = [];
      for (const key of ["mall.enabled", "mall.send_enabled"]) {
        if (key in input) {
          changed.push(key);
          statements.push(db.prepare(
            "INSERT INTO mall_settings (key, value, updated_at, updated_by_admin_id) VALUES (?, ?, ?, ?) " +
            "ON CONFLICT(key) DO UPDATE SET value = excluded.value, updated_at = excluded.updated_at, updated_by_admin_id = excluded.updated_by_admin_id"
          ).bind(key, input[key] === "1" || input[key] === 1 || input[key] === true ? "1" : "0", now, actor.id));
        }
      }
      if (Array.isArray(body.types)) {
        const next = (body.types as unknown[])
          .filter((r): r is Record<string, unknown> => !!r && typeof r === "object")
          .filter((r) => WARE_TYPES.includes(Number(r.type)))
          .map((r) => ({ type: Number(r.type), enabled: Number(r.enabled) === 0 ? 0 : 1 }));
        if (next.length) {
          changed.push("mall.types");
          statements.push(db.prepare(
            "INSERT INTO mall_settings (key, value, updated_at, updated_by_admin_id) VALUES ('mall.types', ?, ?, ?) " +
            "ON CONFLICT(key) DO UPDATE SET value = excluded.value, updated_at = excluded.updated_at, updated_by_admin_id = excluded.updated_by_admin_id"
          ).bind(JSON.stringify(next), now, actor.id));
        }
      }
      if (!statements.length) return deps.json({ error: "no_settings" }, 400);
      statements.push(audit(db, actor, "mall.settings.update", "mall_settings", { changed }, now));
      await db.batch(statements);
      return deps.json({ ok: true, settings: await mallSettings(db) });
    }

    if (path === "/api/v1/admin/mall/grant" && request.method === "POST") {
      if (!canEdit) return deps.json({ error: "permission_denied" }, 403);
      const body = await readBody(request);
      const userId = await resolveRecipient(db, body.userId);
      const wareId = typeof body.wareId === "string" ? body.wareId : "";
      const ware = await db.prepare("SELECT * FROM mall_wares WHERE id = ? LIMIT 1").bind(wareId).first<WareRow>();
      if (!userId || !ware) return deps.json({ error: "invalid_grant", message: "المستخدم أو المنتج غير موجود" }, 400);
      const packId = crypto.randomUUID();
      await db.batch([
        db.prepare(
          "INSERT INTO mall_packs (id, user_id, ware_id, ware_type, name, image_url, svg_url, image_type, days, source, created_at) " +
          "VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'grant', ?)"
        ).bind(packId, userId, ware.id, ware.ware_type, ware.name, ware.image_url, ware.svg_url, ware.image_type, ware.expire_days, now),
        db.prepare("INSERT INTO mall_orders (id, user_id, recipient_user_id, ware_id, price, kind, created_at) VALUES (?, ?, ?, ?, 0, 'grant', ?)")
          .bind(crypto.randomUUID(), actor.id, userId, ware.id, now),
        audit(db, actor, "mall.grant", userId, { wareId: ware.id }, now)
      ]);
      return deps.json({ ok: true, packId });
    }

    return deps.json({ error: "not_found" }, 404);
  }

  const viewer = await deps.authenticatedUser(request, db);
  if (!viewer) return deps.json({ error: "authentication_required" }, 401);
  if (settings["mall.enabled"] !== "1") {
    return deps.json({ error: "mall_disabled", message: "المتجر غير متاح حاليًا" }, 503);
  }

  if (path === "/api/v1/mall/me" && request.method === "GET") {
    return deps.json({ ok: true, balance: await balanceOf(db, viewer.id), types });
  }

  if (path === "/api/v1/mall/wares" && request.method === "GET") {
    const type = Number(url.searchParams.get("type") || 0);
    if (!WARE_TYPES.includes(type)) return deps.json({ error: "invalid_type" }, 400);
    if (!types.find((t) => t.type === type)?.enabled) {
      return deps.json({ ok: true, wares: [], balance: await balanceOf(db, viewer.id), types });
    }
    const rows = await db.prepare(
      "SELECT * FROM mall_wares WHERE ware_type = ? AND enabled = 1 ORDER BY sort_order, created_at LIMIT 200"
    ).bind(type).all<WareRow>();
    return deps.json({ ok: true, wares: (rows.results ?? []).map(wareJson), balance: await balanceOf(db, viewer.id), types });
  }

  if (path === "/api/v1/mall/bag" && request.method === "GET") {
    const type = Number(url.searchParams.get("type") || 0);
    if (!WARE_TYPES.includes(type)) return deps.json({ error: "invalid_type" }, 400);
    const rows = await db.prepare(
      "SELECT * FROM mall_packs WHERE user_id = ? AND ware_type = ? AND (expires_at IS NULL OR expires_at > ?) ORDER BY is_used DESC, created_at DESC LIMIT 200"
    ).bind(viewer.id, type, now).all<PackRow>();
    return deps.json({ ok: true, packs: (rows.results ?? []).map(packJson), balance: await balanceOf(db, viewer.id) });
  }

  if (path === "/api/v1/mall/users" && request.method === "GET") {
    const q = (url.searchParams.get("q") || "").trim().slice(0, 60);
    if (q.length < 1) return deps.json({ ok: true, users: [] });
    const rows = await db.prepare(
      "SELECT u.id, p.display_name AS name, p.happy_id AS happyId, p.avatar_key AS avatarUrl FROM users u " +
      "LEFT JOIN profiles p ON p.user_id = u.id WHERE u.status = 'active' AND u.id <> ? AND " +
      "(p.display_name LIKE '%' || ? || '%' OR p.happy_id LIKE '%' || ? || '%') LIMIT 20"
    ).bind(viewer.id, q, q).all<{ id: string; name: string | null; happyId: string | null; avatarUrl: string | null }>();
    return deps.json({ ok: true, users: rows.results ?? [] });
  }

  if ((path === "/api/v1/mall/buy" || path === "/api/v1/mall/send") && request.method === "POST") {
    const body = await readBody(request);
    const wareId = typeof body.wareId === "string" ? body.wareId : "";
    const ware = await db.prepare("SELECT * FROM mall_wares WHERE id = ? AND enabled = 1 LIMIT 1")
      .bind(wareId).first<WareRow>();
    if (!ware) return deps.json({ error: "ware_not_found", message: "المنتج غير متاح" }, 404);
    if (!types.find((t) => t.type === ware.ware_type)?.enabled) {
      return deps.json({ error: "type_disabled", message: "هذا القسم متوقف حاليًا" }, 409);
    }
    const sending = path.endsWith("/send");
    if (sending && settings["mall.send_enabled"] !== "1") {
      return deps.json({ error: "send_disabled", message: "الإرسال غير متاح حاليًا" }, 503);
    }
    const recipientId = sending ? await resolveRecipient(db, body.recipientId) : viewer.id;
    if (!recipientId) return deps.json({ error: "recipient_not_found", message: "لا يوجد مستخدم بهذا المعرّف" }, 404);
    if (sending && recipientId === viewer.id) {
      return deps.json({ error: "invalid_recipient", message: "لا يمكنك الإرسال لنفسك" }, 400);
    }
    const idem = typeof body.idempotencyKey === "string" && /^[A-Za-z0-9-]{8,80}$/.test(body.idempotencyKey)
      ? body.idempotencyKey : crypto.randomUUID();
    const existing = await db.prepare("SELECT id FROM mall_orders WHERE id = ? LIMIT 1").bind(idem).first();
    if (existing) return deps.json({ ok: true, balance: await balanceOf(db, viewer.id), duplicate: true });
    const txnId = crypto.randomUUID();
    const packId = crypto.randomUUID();
    // One batch: the wallet is charged only when the balance covers the price,
    // and the pack/order land only when that charge landed.
    const results = await db.batch([
      db.prepare("INSERT OR IGNORE INTO user_wallets (user_id, balance, updated_at) VALUES (?, 0, ?)").bind(viewer.id, now),
      db.prepare(
        "INSERT INTO wallet_transactions (id, user_id, amount, balance_after, transaction_type, reference_id, description, created_at) " +
        "SELECT ?, w.user_id, ?, w.balance - ?, 'mall_purchase', ?, ?, ? FROM user_wallets w WHERE w.user_id = ? AND w.balance >= ?"
      ).bind(txnId, -ware.price, ware.price, ware.id, (sending ? "إرسال من المتجر: " : "شراء من المتجر: ") + ware.name, now, viewer.id, ware.price),
      db.prepare(
        "UPDATE user_wallets SET balance = balance - ?, updated_at = ? WHERE user_id = ? AND EXISTS (SELECT 1 FROM wallet_transactions WHERE id = ?)"
      ).bind(ware.price, now, viewer.id, txnId),
      db.prepare(
        "INSERT INTO mall_packs (id, user_id, ware_id, ware_type, name, image_url, svg_url, image_type, days, sender_user_id, source, created_at) " +
        "SELECT ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ? WHERE EXISTS (SELECT 1 FROM wallet_transactions WHERE id = ?)"
      ).bind(packId, recipientId, ware.id, ware.ware_type, ware.name, ware.image_url, ware.svg_url,
        ware.image_type, ware.expire_days, sending ? viewer.id : null, sending ? "send" : "buy", now, txnId),
      db.prepare(
        "INSERT INTO mall_orders (id, user_id, recipient_user_id, ware_id, price, kind, created_at) " +
        "SELECT ?, ?, ?, ?, ?, ?, ? WHERE EXISTS (SELECT 1 FROM wallet_transactions WHERE id = ?)"
      ).bind(idem, viewer.id, recipientId, ware.id, ware.price, sending ? "send" : "buy", now, txnId)
    ]);
    const charged = (results[1]?.meta?.changes ?? 0) > 0;
    if (!charged) {
      return deps.json({ error: "insufficient_balance", message: "رصيدك لا يكفي", balance: await balanceOf(db, viewer.id) }, 402);
    }
    return deps.json({ ok: true, packId, balance: await balanceOf(db, viewer.id),
      message: sending ? "تم الإرسال بنجاح" : "تم الشراء بنجاح" });
  }

  if (path === "/api/v1/mall/bag/send" && request.method === "POST") {
    if (settings["mall.send_enabled"] !== "1") {
      return deps.json({ error: "send_disabled", message: "الإرسال غير متاح حاليًا" }, 503);
    }
    const body = await readBody(request);
    const packId = typeof body.packId === "string" ? body.packId : "";
    const recipientId = await resolveRecipient(db, body.recipientId);
    if (!recipientId || recipientId === viewer.id) {
      return deps.json({ error: "recipient_not_found", message: "لا يوجد مستخدم بهذا المعرّف" }, 404);
    }
    const pack = await db.prepare("SELECT * FROM mall_packs WHERE id = ? AND user_id = ? LIMIT 1")
      .bind(packId, viewer.id).first<PackRow>();
    if (!pack) return deps.json({ error: "pack_not_found" }, 404);
    if (pack.is_used === 1 || pack.worn_at !== null) {
      return deps.json({ error: "pack_not_sendable", message: "هذا العنصر مستخدم ولا يمكن إرساله" }, 409);
    }
    const moved = await db.prepare(
      "UPDATE mall_packs SET user_id = ?, sender_user_id = ?, source = 'bag_send' WHERE id = ? AND user_id = ? AND is_used = 0 AND worn_at IS NULL"
    ).bind(recipientId, viewer.id, packId, viewer.id).run();
    if ((moved.meta?.changes ?? 0) === 0) return deps.json({ error: "pack_not_sendable" }, 409);
    await db.prepare("INSERT INTO mall_orders (id, user_id, recipient_user_id, ware_id, price, kind, created_at) VALUES (?, ?, ?, ?, 0, 'bag_send', ?)")
      .bind(crypto.randomUUID(), viewer.id, recipientId, pack.ware_id, now).run();
    return deps.json({ ok: true, message: "تم الإرسال بنجاح" });
  }

  if ((path === "/api/v1/mall/use" || path === "/api/v1/mall/takeoff") && request.method === "POST") {
    const body = await readBody(request);
    const packId = typeof body.packId === "string" ? body.packId : "";
    const pack = await db.prepare("SELECT * FROM mall_packs WHERE id = ? AND user_id = ? LIMIT 1")
      .bind(packId, viewer.id).first<PackRow>();
    if (!pack) return deps.json({ error: "pack_not_found" }, 404);
    if (path.endsWith("/takeoff")) {
      await db.prepare("UPDATE mall_packs SET is_used = 0 WHERE id = ? AND user_id = ?").bind(packId, viewer.id).run();
      return deps.json({ ok: true, message: "تم إلغاء الاستخدام" });
    }
    const expiresAt = pack.worn_at === null && pack.days > 0
      ? new Date(Date.now() + pack.days * 86400000).toISOString() : pack.expires_at;
    await db.batch([
      db.prepare("UPDATE mall_packs SET is_used = 0 WHERE user_id = ? AND ware_type = ? AND id <> ?")
        .bind(viewer.id, pack.ware_type, packId),
      db.prepare("UPDATE mall_packs SET is_used = 1, worn_at = COALESCE(worn_at, ?), expires_at = ? WHERE id = ? AND user_id = ?")
        .bind(now, expiresAt, packId, viewer.id)
    ]);
    return deps.json({ ok: true, message: "تم الاستخدام", expiresAt });
  }

  return deps.json({ error: "not_found" }, 404);
}

function wareInput(body: Record<string, unknown>) {
  const type = Number(body.type);
  const name = typeof body.name === "string" ? body.name.trim().slice(0, 120) : "";
  const price = Math.trunc(Number(body.price));
  const expireDays = Math.trunc(Number(body.expireDays ?? body.expire ?? 30));
  if (!WARE_TYPES.includes(type) || !name || !Number.isFinite(price) || price < 0 || price > 100000000) return null;
  if (!Number.isFinite(expireDays) || expireDays < 0 || expireDays > 3650) return null;
  const text = (v: unknown, max: number) => typeof v === "string" ? v.trim().slice(0, max) : "";
  return {
    type, name, price, expireDays,
    title: text(body.title, 120),
    image: text(body.image, 2048), svg: text(body.svg, 2048), imageType: text(body.imageType, 40),
    vipLevel: Math.max(0, Math.min(100, Math.trunc(Number(body.vipLevel) || 0))),
    enabled: body.enabled === false || body.enabled === 0 || body.enabled === "0" ? 0 : 1,
    sortOrder: Math.max(0, Math.min(9999, Math.trunc(Number(body.sortOrder) || 0)))
  };
}
