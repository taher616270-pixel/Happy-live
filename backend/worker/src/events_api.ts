// Events 1.4.27 exactly as its file: the shared part of every event
// — the events tab (order 40, after rooms 10 and live 30), cards
// grouped live / upcoming / ended in the last 7 days with countdown,
// GET api/events answering type/title/subtitle/state/starts_at/
// ends_at/url/order, tables weekly_stars (type names the event),
// general_roles (rules text + page address per event), rewards /
// winners / winner_rewards for the panel reports. Without an
// add-on there is no event: the tab is empty. Panel: Event Reports
// (/admin/event-reports) and Event Rules (/admin/general-rols).
export type EventsUser = { id: string; display_name: string | null };
export type EventsAdmin = { id: string; username: string; display_name: string; role: string };
export type EventsDeps = {
  json: (data: unknown, status?: number) => Response;
  authenticatedUser: (request: Request, db: D1Database) => Promise<EventsUser | null>;
  authenticatedAdmin: (request: Request, db: D1Database) => Promise<EventsAdmin | null>;
  hasAdminPermission: (actor: EventsAdmin, permission: string) => boolean;
};

async function readBody(request: Request): Promise<Record<string, unknown>> {
  try {
    const body = await request.json();
    return body && typeof body === "object" && !Array.isArray(body)
      ? body as Record<string, unknown> : {};
  } catch { return {}; }
}

export async function handleEventsApi(
  request: Request, env: { DB?: D1Database }, deps: EventsDeps
): Promise<Response | null> {
  const url = new URL(request.url);
  const path = url.pathname;
  if (path !== "/api/v1/events" && !path.startsWith("/api/v1/admin/events/")
      && path !== "/api/v1/admin/event-reports"
      && path !== "/api/v1/admin/general-rols") return null;
  if (!env.DB) return deps.json({ error: "database_unavailable" }, 503);
  const db = env.DB;
  const now = new Date().toISOString();

  if (path === "/api/v1/events" && request.method === "GET") {
    const viewer = await deps.authenticatedUser(request, db);
    if (!viewer) return deps.json({ error: "authentication_required" }, 401);
    const since = new Date(Date.now() - 7 * 24 * 3600 * 1000).toISOString();
    const rows = await db.prepare(
      "SELECT w.id, w.type, w.title, w.subtitle, w.starts_at, w.ends_at, w.sort_order, " +
      "COALESCE(g.url, '') AS url FROM weekly_stars w " +
      "LEFT JOIN general_roles g ON g.type = w.type " +
      "WHERE w.ends_at >= ? ORDER BY w.sort_order, w.starts_at"
    ).bind(since).all<Record<string, unknown>>().catch(() => ({ results: [] as Record<string, unknown>[] }));
    const items = (rows.results || []).map((r) => {
      const starts = String(r.starts_at), ends = String(r.ends_at);
      const state = now >= ends ? "ended" : now >= starts ? "live" : "upcoming";
      return {
        id: r.id, type: r.type, title: r.title, subtitle: r.subtitle ?? "",
        state, starts_at: starts, ends_at: ends, url: r.url ?? "",
        order: Number(r.sort_order ?? 0)
      };
    });
    return deps.json({ ok: true, items, events: items });
  }

  const actor = await deps.authenticatedAdmin(request, db);
  if (!actor) return deps.json({ error: "authentication_required" }, 401);

  if (path === "/api/v1/admin/events/rounds" && request.method === "GET") {
    const rows = await db.prepare(
      "SELECT * FROM weekly_stars ORDER BY starts_at DESC LIMIT 200"
    ).all().catch(() => ({ results: [] }));
    const rules = await db.prepare("SELECT * FROM general_roles ORDER BY type")
      .all().catch(() => ({ results: [] }));
    return deps.json({ ok: true, rounds: rows.results, rules: rules.results });
  }
  if (path === "/api/v1/admin/events/rounds" && request.method === "POST") {
    const body = await readBody(request);
    const id = String(body.id || crypto.randomUUID());
    const type = String(body.type || "").trim();
    const title = String(body.title || "").trim();
    if (!type || !title || !body.starts_at || !body.ends_at) {
      return deps.json({ error: "type_title_dates_required" }, 400);
    }
    await db.prepare(
      "INSERT INTO weekly_stars (id, type, title, subtitle, starts_at, ends_at, sort_order, created_at, updated_at) " +
      "VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?) ON CONFLICT(id) DO UPDATE SET type=excluded.type, " +
      "title=excluded.title, subtitle=excluded.subtitle, starts_at=excluded.starts_at, " +
      "ends_at=excluded.ends_at, sort_order=excluded.sort_order, updated_at=excluded.updated_at"
    ).bind(id, type, title, String(body.subtitle || ""), String(body.starts_at),
      String(body.ends_at), Number(body.order ?? body.sort_order ?? 0), now, now).run();
    return deps.json({ ok: true, id });
  }
  if (path === "/api/v1/admin/events/rounds/delete" && request.method === "POST") {
    const body = await readBody(request);
    await db.prepare("DELETE FROM weekly_stars WHERE id = ?").bind(String(body.id || "")).run();
    return deps.json({ ok: true });
  }
  if ((path === "/api/v1/admin/general-rols" || path === "/api/v1/admin/events/rules")
      && request.method === "POST") {
    const body = await readBody(request);
    const type = String(body.type || "").trim();
    if (!type) return deps.json({ error: "type_required" }, 400);
    await db.prepare(
      "INSERT INTO general_roles (id, type, title, rules, url, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?) " +
      "ON CONFLICT(type) DO UPDATE SET title=excluded.title, rules=excluded.rules, url=excluded.url, updated_at=excluded.updated_at"
    ).bind(crypto.randomUUID(), type, String(body.title || ""), String(body.rules || ""),
      String(body.url || ""), now, now).run();
    return deps.json({ ok: true });
  }
  if (path === "/api/v1/admin/event-reports" && request.method === "GET") {
    const rows = await db.prepare(
      "SELECT wr.*, w.type AS event_type, w.title AS event_title FROM winner_rewards wr " +
      "LEFT JOIN winners wn ON wn.id = wr.winner_id " +
      "LEFT JOIN weekly_stars w ON w.id = wn.weekly_star_id ORDER BY wr.created_at DESC LIMIT 200"
    ).all().catch(() => ({ results: [] }));
    return deps.json({ ok: true, reports: rows.results });
  }
  return deps.json({ error: "not_found" }, 404);
}
