// Admin panel collections (migration 0076): real CRUD storage for the panel
// sections that have no dedicated Worker domain yet (agencies, charging,
// weekly check-in, emojis, events, music, ranking frames, word filter,
// theme packages, splash banners and friends). Every record is a real D1
// row in panel_records, scoped by collection, created/edited/deleted from
// the web panel (frontend/web/admin) and audited. Collections start empty;
// nothing here is seeded with fake data. Before 0076 is applied the routes
// answer 503 panel_migration_pending instead of failing obscurely.

export type PanelAdmin = { id: string; username: string; display_name: string; role: string };
export type PanelDeps = {
  json: (data: unknown, status?: number) => Response;
  authenticatedAdmin: (request: Request, db: D1Database) => Promise<PanelAdmin | null>;
  hasAdminPermission: (actor: PanelAdmin, permission: string) => boolean;
};

// The allowlist is the contract with the panel menu: a collection that is
// not listed here does not exist, whatever the client asks for.
export const PANEL_COLLECTIONS = [
  "agencies", "agency_members", "agency_hosts", "agency_requests",
  "agency_withdrawals", "agency_salaries", "agency_settings",
  "splash_banners",
  "checkin_rewards", "checkin_records",
  "emojis", "emoji_packs",
  "events", "event_rewards",
  "music_tracks", "music_categories",
  "charging_packages", "charging_orders", "charging_gateways",
  "recharge_records", "withdrawals", "withdrawal_methods",
  "exchange_rates", "vip_plans", "vip_subscriptions",
  "coin_ledger", "diamond_ledger", "charging_settings",
  "support_categories",
  "ranking_frames", "ranking_settings",
  "theme_packages",
  "room_categories", "room_targets", "room_bom",
  "wallet_settings",
  "device_accounts", "device_bans",
  "word_filter",
  "moments_comments",
  "app_features", "developer_keys"
] as const;

const COLLECTION_SET = new Set<string>(PANEL_COLLECTIONS);
const STATUSES = new Set(["active", "inactive", "pending", "approved", "rejected", "draft"]);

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

const now = () => new Date().toISOString();

// Only plain JSON values are stored, bounded so one record cannot bloat D1.
function cleanData(input: unknown): Record<string, unknown> | null {
  if (!input || typeof input !== "object" || Array.isArray(input)) return null;
  const out: Record<string, unknown> = {};
  for (const [key, value] of Object.entries(input as Record<string, unknown>)) {
    if (!/^[a-zA-Z][a-zA-Z0-9_]{0,60}$/.test(key)) continue;
    if (typeof value === "string") out[key] = value.slice(0, 4000);
    else if (typeof value === "number" && Number.isFinite(value)) out[key] = value;
    else if (typeof value === "boolean" || value === null) out[key] = value;
  }
  return Object.keys(out).length ? out : null;
}

type PanelRow = {
  id: string; collection: string; data_json: string; status: string;
  sort_order: number; created_by_admin_id: string | null;
  created_at: string; updated_at: string;
};

function rowJson(row: PanelRow) {
  let data: Record<string, unknown> = {};
  try { data = JSON.parse(row.data_json) as Record<string, unknown>; } catch { data = {}; }
  return {
    id: row.id, collection: row.collection, data, status: row.status,
    sortOrder: row.sort_order, createdByAdminId: row.created_by_admin_id,
    createdAt: row.created_at, updatedAt: row.updated_at
  };
}

async function audit(db: D1Database, actor: PanelAdmin, action: string, collection: string, id: string) {
  try {
    await db.prepare(
      "INSERT INTO admin_audit_logs (id, actor_user_id, actor_admin_id, action, target_type, target_id, details_json, created_at) VALUES (?, NULL, ?, ?, ?, ?, ?, ?)"
    ).bind(crypto.randomUUID(), actor.id, action, "panel_" + collection, id,
      JSON.stringify({ adminUsername: actor.username, collection }), now()).run();
  } catch { /* audit is best-effort (0070 may not be applied) */ }
}

export async function handleAdminPanelApi(
  request: Request,
  env: { DB?: D1Database },
  deps: PanelDeps
): Promise<Response | null> {
  const url = new URL(request.url);
  const path = url.pathname;
  if (!path.startsWith("/api/v1/admin/panel/")) return null;
  if (!env.DB) return deps.json({ ok: false, error: "database_unavailable" }, 503);
  const db = env.DB;

  const actor = await deps.authenticatedAdmin(request, db);
  if (!actor) return deps.json({ ok: false, error: "authentication_required" }, 401);
  const canManage = actor.role === "owner" || actor.role === "admin";

  const rest = path.slice("/api/v1/admin/panel/".length);
  const parts = rest.split("/").filter(Boolean).map((p) => decodeURIComponent(p));

  try {
    // GET /admin/panel/collections — registry with live counts.
    if (parts.length === 1 && parts[0] === "collections" && request.method === "GET") {
      if (!deps.hasAdminPermission(actor, "dashboard.read")) {
        return deps.json({ ok: false, error: "permission_denied" }, 403);
      }
      const rows = await db.prepare(
        "SELECT collection, COUNT(*) AS total FROM panel_records GROUP BY collection"
      ).all<{ collection: string; total: number }>();
      const counts = new Map((rows.results ?? []).map((r) => [r.collection, r.total]));
      return deps.json({
        ok: true,
        collections: PANEL_COLLECTIONS.map((name) => ({ name, total: counts.get(name) ?? 0 }))
      });
    }

    const collection = parts[0] ?? "";
    if (!COLLECTION_SET.has(collection)) {
      return deps.json({ ok: false, error: "unknown_collection" }, 404);
    }
    const id = parts[1] ?? "";

    if (!id && request.method === "GET") {
      if (!deps.hasAdminPermission(actor, "dashboard.read")) {
        return deps.json({ ok: false, error: "permission_denied" }, 403);
      }
      const q = (url.searchParams.get("q") ?? "").trim().slice(0, 120);
      const status = (url.searchParams.get("status") ?? "").trim();
      const limit = Math.min(200, Math.max(1, Math.trunc(Number(url.searchParams.get("limit")) || 100)));
      const offset = Math.max(0, Math.trunc(Number(url.searchParams.get("offset")) || 0));
      const like = `%${q.replace(/[%_\\]/g, "\\$&")}%`;
      const [rows, total] = await Promise.all([
        db.prepare(
          "SELECT * FROM panel_records WHERE collection = ? " +
          "AND (? = '' OR status = ?) AND (? = '' OR data_json LIKE ? ESCAPE '\\') " +
          "ORDER BY sort_order ASC, created_at DESC LIMIT ? OFFSET ?"
        ).bind(collection, status, status, q, like, limit, offset).all<PanelRow>(),
        db.prepare(
          "SELECT COUNT(*) AS total FROM panel_records WHERE collection = ? " +
          "AND (? = '' OR status = ?) AND (? = '' OR data_json LIKE ? ESCAPE '\\')"
        ).bind(collection, status, status, q, like).first<{ total: number }>()
      ]);
      return deps.json({
        ok: true, collection,
        records: (rows.results ?? []).map(rowJson),
        total: total?.total ?? 0, limit, offset
      });
    }

    if (!id && request.method === "POST") {
      if (!canManage) return deps.json({ ok: false, error: "permission_denied" }, 403);
      const body = await readBody(request);
      const data = cleanData(body.data ?? body);
      if (!data) return deps.json({ ok: false, error: "invalid_record" }, 400);
      const status = typeof body.status === "string" && STATUSES.has(body.status) ? body.status : "active";
      const sortOrder = Math.trunc(Number(body.sortOrder) || 0);
      const recordId = crypto.randomUUID();
      const ts = now();
      await db.prepare(
        "INSERT INTO panel_records (id, collection, data_json, status, sort_order, created_by_admin_id, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)"
      ).bind(recordId, collection, JSON.stringify(data), status, sortOrder, actor.id, ts, ts).run();
      await audit(db, actor, "panel.record.create", collection, recordId);
      return deps.json({ ok: true, record: rowJson({
        id: recordId, collection, data_json: JSON.stringify(data), status,
        sort_order: sortOrder, created_by_admin_id: actor.id, created_at: ts, updated_at: ts
      }) }, 201);
    }

    if (id && (request.method === "PATCH" || request.method === "PUT")) {
      if (!canManage) return deps.json({ ok: false, error: "permission_denied" }, 403);
      const current = await db.prepare(
        "SELECT * FROM panel_records WHERE collection = ? AND id = ? LIMIT 1"
      ).bind(collection, id).first<PanelRow>();
      if (!current) return deps.json({ ok: false, error: "record_not_found" }, 404);
      const body = await readBody(request);
      const patch = cleanData(body.data ?? body);
      let merged: Record<string, unknown> = {};
      try { merged = JSON.parse(current.data_json) as Record<string, unknown>; } catch { merged = {}; }
      if (patch) merged = { ...merged, ...patch };
      const status = typeof body.status === "string" && STATUSES.has(body.status) ? body.status : current.status;
      const sortOrder = body.sortOrder === undefined ? current.sort_order : Math.trunc(Number(body.sortOrder) || 0);
      const ts = now();
      await db.prepare(
        "UPDATE panel_records SET data_json = ?, status = ?, sort_order = ?, updated_at = ? WHERE collection = ? AND id = ?"
      ).bind(JSON.stringify(merged), status, sortOrder, ts, collection, id).run();
      await audit(db, actor, "panel.record.update", collection, id);
      return deps.json({ ok: true, record: rowJson({
        ...current, data_json: JSON.stringify(merged), status, sort_order: sortOrder, updated_at: ts
      }) });
    }

    if (id && request.method === "DELETE") {
      if (!canManage) return deps.json({ ok: false, error: "permission_denied" }, 403);
      const result = await db.prepare(
        "DELETE FROM panel_records WHERE collection = ? AND id = ?"
      ).bind(collection, id).run();
      if ((result.meta?.changes ?? 0) !== 1) {
        return deps.json({ ok: false, error: "record_not_found" }, 404);
      }
      await audit(db, actor, "panel.record.delete", collection, id);
      return deps.json({ ok: true, id });
    }

    return deps.json({ ok: false, error: "method_not_allowed" }, 405);
  } catch (error) {
    const message = error instanceof Error ? error.message : "";
    if (/no such table/i.test(message)) {
      return deps.json({ ok: false, error: "panel_migration_pending", message: "هجرة 0076 لم تُطبق على قاعدة البيانات بعد" }, 503);
    }
    throw error;
  }
}
