// Word Filter 1.1.10 + Rewards 1.4.3 exactly as their files, web track.
// Word filter: GET bad-words (public, every active word once, ETag from
// the table state), the server gate rejectBannedWords (422
// word_filter.banned_word before anything is saved, whole words only,
// Han/Hiragana/Katakana inside text, NFKC + invisible/tatweel/vowel-mark
// normalisation — BadWordsList::pattern/normalize), and the panel screen
// «فلتر الكلمات» (sensitive-words, language tabs, masked terms).
// The old generic panel collection word_filter is removed, not aliased.
// Rewards: no routes/tables/screens in the package — the engine is the
// base's. Here: kind registry (coins=wallet, ware=mall, gift=bag;
// vip/badge/special_id have no web feature and are never offered),
// surfaces fail-closed, excludes:['coins'] honoured in options AND
// grant, one payment key pays once (reward_grants), coins up to 10^12,
// a stopped ware is still granted, a deleted one refused, days decided
// by the kind (gift: its own expiry, days never sent). used_by reports
// where an item is paid as a reward (daily prize rows).
export type WfUser = { id: string; display_name: string | null; happy_id?: string | null };
export type WfAdmin = { id: string; username: string; display_name: string; role: string };
export type WfDeps = {
  json: (data: unknown, status?: number) => Response;
  authenticatedUser: (request: Request, db: D1Database) => Promise<WfUser | null>;
  authenticatedAdmin: (request: Request, db: D1Database) => Promise<WfAdmin | null>;
  hasAdminPermission: (actor: WfAdmin, permission: string) => boolean;
};

const now = () => new Date().toISOString();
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

// ---------- BadWordsList matching (package semantics) ----------
export function normalizeWordText(text: string): string {
  return text.normalize("NFKC").replace(/[\p{Cf}ـً-ْ]/gu, "");
}
const UNSPACED = /[\p{Script=Han}\p{Script=Hiragana}\p{Script=Katakana}]/u;
const escapeRe = (s: string) => s.replace(/[.*+?^${}()|[\]\\]/g, "\\$&");
export function badWordsPattern(words: string[]): RegExp | null {
  const bounded: string[] = [], inside: string[] = [];
  for (const raw of words) {
    const word = normalizeWordText(raw.trim());
    if (!word) continue;
    (UNSPACED.test(word) ? inside : bounded).push(escapeRe(word));
  }
  const parts: string[] = [];
  if (bounded.length) parts.push(`(?<![\\p{L}\\p{N}])(?:${bounded.join("|")})(?![\\p{L}\\p{N}])`);
  if (inside.length) parts.push(`(?:${inside.join("|")})`);
  return parts.length ? new RegExp(parts.join("|"), "iu") : null;
}
async function activeWords(db: D1Database): Promise<string[]> {
  const rows = await db.prepare(
    "SELECT term FROM sensitive_words WHERE is_active=1 AND term IS NOT NULL ORDER BY lang, id"
  ).all<{ term: string }>().catch(() => ({ results: [] as { term: string }[] }));
  const seen = new Map<string, string>();
  for (const r of rows.results ?? []) {
    const t = String(r.term ?? "").trim();
    if (t && !seen.has(t.toLowerCase())) seen.set(t.toLowerCase(), t);
  }
  return [...seen.values()];
}
export async function findBannedWord(db: D1Database, text: string): Promise<string | null> {
  if (!text || !(await featureOn(db, "word_filter"))) return null;
  const words = await activeWords(db);
  if (!words.length) return null;
  // Chunked patterns: one giant alternation of 3k words is fine in V8,
  // but chunking keeps a pathological list from failing the request.
  const normalized = normalizeWordText(text);
  for (let i = 0; i < words.length; i += 500) {
    const pattern = badWordsPattern(words.slice(i, i + 500));
    const m = pattern?.exec(normalized);
    if (m) return m[0];
  }
  return null;
}

// Declared text fields (text.fields): base screens + the web features
// that take typed text. Admin panel writes are not user text.
const TEXT_FIELDS: Array<{ method: string; pattern: RegExp; fields: string[]; kind: string }> = [
  { method: "PATCH", pattern: /^\/api\/v1\/profile$/, fields: ["name", "bio"], kind: "name" },
  { method: "POST", pattern: /^\/api\/v1\/auth\/register$/, fields: ["name"], kind: "name" },
  { method: "POST", pattern: /^\/api\/v1\/messages\/conversations\/[0-9a-f-]{36}\/messages$/i, fields: ["text"], kind: "message" },
  { method: "POST", pattern: /^\/api\/v1\/messages\/conversations$/, fields: ["title"], kind: "generic" },
  { method: "POST", pattern: /^\/api\/feed$/, fields: ["caption"], kind: "reel" },
  { method: "POST", pattern: /^\/api\/feed\/[^/]+\/comments$/, fields: ["text", "content"], kind: "comment" },
  { method: "POST", pattern: /^\/api\/v1\/posts(\/[^/]+\/comments)?$/, fields: ["content", "caption", "text"], kind: "moment" },
  { method: "POST", pattern: /^\/api\/v1\/moments?$/, fields: ["content", "text", "description"], kind: "moment" },
  { method: "POST", pattern: /^\/api\/v1\/moments?\/[^/]+\/comments?$/, fields: ["content", "text", "comment"], kind: "comment" },
  { method: "POST", pattern: /^\/api\/v1\/live\/streams$/, fields: ["title", "intro", "name"], kind: "generic" },
  { method: "PATCH", pattern: /^\/api\/v1\/live\/streams\/\d+$/, fields: ["title", "intro", "name"], kind: "generic" },
  { method: "POST", pattern: /^\/api\/v1\/live\/streams\/\d+\/messages$/, fields: ["text"], kind: "message" },
  { method: "POST", pattern: /^\/api\/v1\/rooms$/, fields: ["name", "title", "description", "intro"], kind: "generic" },
  { method: "POST", pattern: /^\/api\/v1\/rooms\/[^/]+\/messages$/, fields: ["message", "text"], kind: "message" },
];
const REFUSALS: Record<string, (word: string) => string> = {
  message: (w) => `لم تُرسل رسالتك: كلمة «${w}» غير مسموح بها.`,
  generic: (w) => `كلمة «${w}» غير مسموح بها هنا. عدّلها وحاول مرة أخرى.`,
  name: (w) => `الاسم فيه كلمة غير مسموح بها: «${w}». عدّلها من فضلك.`,
  comment: (w) => `لم يُنشر تعليقك: كلمة «${w}» غير مسموح بها.`,
  reel: (w) => `لم يُنشر الريل: كلمة «${w}» غير مسموح بها في وصفه.`,
  moment: (w) => `لم تُنشر لحظتك: كلمة «${w}» غير مسموح بها.`,
};
export async function rejectBannedWords(
  request: Request, env: { DB?: D1Database },
  json: (data: unknown, status?: number) => Response
): Promise<Response | null> {
  if (!env.DB) return null;
  const url = new URL(request.url);
  const declared = TEXT_FIELDS.find((t) => t.method === request.method && t.pattern.test(url.pathname));
  if (!declared) return null;
  let payload: Record<string, unknown> = {};
  try { payload = await request.clone().json() as Record<string, unknown>; } catch { return null; }
  for (const field of declared.fields) {
    const value = payload?.[field];
    if (typeof value !== "string" || !value.trim()) continue;
    const word = await findBannedWord(env.DB, value);
    if (word) {
      const message = (REFUSALS[declared.kind] ?? REFUSALS.generic)(word);
      return json({
        ok: false, error: "word_filter.banned_word", code: "word_filter.banned_word",
        message, errors: { [field]: ["تحتوي رسالتك على كلمة غير مسموحة. عدّلها وحاول مرة أخرى."] }
      }, 422);
    }
  }
  return null;
}

// ---------- Rewards engine ----------
export const REWARD_SURFACES: Record<string, { owner: string; excludes?: string[] }> = {
  daily_prize: { owner: "daily_prize" },
  events: { owner: "events" },
  ranking: { owner: "ranking" },
  admin_package: { owner: "admin_package", excludes: ["coins"] },
  agency_position: { owner: "agency_position", excludes: ["coins"] },
  country_region: { owner: "country_region", excludes: ["coins"] },
};
export const REWARD_KINDS = [
  { kind: "coins", label: "كوينز", isAmount: true, days: false },
  { kind: "ware", label: "عنصر متجر", isAmount: false, days: true },
  { kind: "gift", label: "هدية", isAmount: false, days: false },
] as const;

export function rewardOptions(surface: string) {
  const s = REWARD_SURFACES[surface];
  if (!s) return null; // unregistered surface: fail-closed
  return REWARD_KINDS.filter((k) => !(s.excludes ?? []).includes(k.kind))
    .map((k) => ({ kind: k.kind, label: k.label, isAmount: k.isAmount, days: k.days }));
}

export type GrantInput = {
  surface: string; kind: string; userId: string;
  target?: string; amount?: number; days?: number | null;
  key: string; origin?: string;
};
export async function grantReward(db: D1Database, input: GrantInput):
  Promise<{ ok: true; duplicate: boolean } | { ok: false; error: string; message: string }> {
  const surface = REWARD_SURFACES[input.surface];
  if (!surface) return { ok: false, error: "reward_surface_unknown", message: "سطح مكافأة غير مسجّل" };
  const kind = REWARD_KINDS.find((k) => k.kind === input.kind);
  if (!kind || (surface.excludes ?? []).includes(input.kind))
    return { ok: false, error: "reward_kind_unavailable", message: "نوع المكافأة غير متاح هنا" };
  if (!/^[A-Za-z0-9:_.|-]{1,96}$/.test(input.key) || !input.key.startsWith(input.surface + ":"))
    return { ok: false, error: "reward_key_invalid", message: "مفتاح الدفعة غير صالح" };
  const existing = await db.prepare("SELECT id FROM reward_grants WHERE grant_key=? LIMIT 1")
    .bind(input.key).first().catch(() => null);
  if (existing) return { ok: true, duplicate: true };

  const ts = now();
  const days = kind.days ? (input.days == null ? null : Math.trunc(input.days)) : null;
  if (kind.days && days !== null && days < 0)
    return { ok: false, error: "reward_days_invalid", message: "أيام الجائزة غير صالحة" };

  if (input.kind === "coins") {
    const amount = Math.trunc(Number(input.amount) || 0);
    if (amount < 1 || amount > 1_000_000_000_000)
      return { ok: false, error: "reward_amount_invalid", message: "مبلغ الكوينز غير صالح" };
    const grantId = crypto.randomUUID();
    const results = await db.batch([
      db.prepare("INSERT OR IGNORE INTO reward_grants (surface, kind, user_id, target, amount, days, grant_key, origin, created_at) VALUES (?,?,?,?,?,?,?,?,?)")
        .bind(input.surface, input.kind, input.userId, "", amount, null, input.key, input.origin ?? input.surface, ts),
      db.prepare("INSERT INTO user_wallets (user_id, balance, updated_at) SELECT ?, ?, ? WHERE EXISTS (SELECT 1 FROM reward_grants WHERE grant_key=? AND created_at=?) ON CONFLICT(user_id) DO UPDATE SET balance=balance+excluded.balance, updated_at=excluded.updated_at")
        .bind(input.userId, amount, ts, input.key, ts),
      db.prepare("INSERT INTO wallet_transactions (id, user_id, amount, balance_after, transaction_type, reference_id, description, created_at) SELECT ?, ?, ?, w.balance, 'reward', ?, 'مكافأة', ? FROM user_wallets w WHERE w.user_id=? AND EXISTS (SELECT 1 FROM reward_grants WHERE grant_key=? AND created_at=?)")
        .bind(grantId, input.userId, amount, input.key, ts, input.userId, input.key, ts),
    ]);
    return { ok: true, duplicate: (results[0]?.meta?.changes ?? 0) !== 1 };
  }

  if (input.kind === "ware") {
    const ware = await db.prepare("SELECT * FROM mall_wares WHERE id=? LIMIT 1")
      .bind(String(input.target ?? "")).first<Record<string, unknown>>().catch(() => null);
    if (!ware) return { ok: false, error: "reward_target_missing", message: "المنتج غير موجود" };
    // A stopped ware is still granted (owner's rule); only deleted refuses.
    const grantDays = days ?? Number(ware.expire_days ?? 30);
    const results = await db.batch([
      db.prepare("INSERT OR IGNORE INTO reward_grants (surface, kind, user_id, target, amount, days, grant_key, origin, created_at) VALUES (?,?,?,?,?,?,?,?,?)")
        .bind(input.surface, input.kind, input.userId, String(ware.id), 0, grantDays, input.key, input.origin ?? input.surface, ts),
      db.prepare("INSERT INTO mall_packs (id, user_id, ware_id, ware_type, name, image_url, svg_url, image_type, days, source, created_at) SELECT ?, ?, ?, ?, ?, ?, ?, ?, ?, 'reward', ? WHERE EXISTS (SELECT 1 FROM reward_grants WHERE grant_key=? AND created_at=?)")
        .bind(crypto.randomUUID(), input.userId, ware.id, ware.ware_type, ware.name, ware.image_url ?? "", ware.svg_url ?? "", ware.image_type ?? "", grantDays, ts, input.key, ts),
    ]);
    return { ok: true, duplicate: (results[0]?.meta?.changes ?? 0) !== 1 };
  }

  // gift: into the bag (user_gifts); its own expiry, days never sent.
  const gift = await db.prepare("SELECT id, name FROM gift_catalog WHERE id=? LIMIT 1")
    .bind(String(input.target ?? "")).first<{ id: string; name: string }>().catch(() => null);
  if (!gift) return { ok: false, error: "reward_target_missing", message: "الهدية غير موجودة" };
  const quantity = Math.max(1, Math.trunc(Number(input.amount) || 1));
  const results = await db.batch([
    db.prepare("INSERT OR IGNORE INTO reward_grants (surface, kind, user_id, target, amount, days, grant_key, origin, created_at) VALUES (?,?,?,?,?,?,?,?,?)")
      .bind(input.surface, input.kind, input.userId, gift.id, quantity, null, input.key, input.origin ?? input.surface, ts),
    db.prepare("INSERT INTO user_gifts (user_id, gift_id, quantity, created_at, updated_at) SELECT ?, ?, ?, ?, ? WHERE EXISTS (SELECT 1 FROM reward_grants WHERE grant_key=? AND created_at=?) ON CONFLICT(user_id, gift_id) DO UPDATE SET quantity=quantity+excluded.quantity, updated_at=excluded.updated_at")
      .bind(input.userId, gift.id, quantity, ts, ts, input.key, ts),
  ]);
  return { ok: true, duplicate: (results[0]?.meta?.changes ?? 0) !== 1 };
}

async function rewardsUsedBy(db: D1Database, kind: string, ids: string[]) {
  const out: Array<Record<string, unknown>> = [];
  if (!ids.length) return out;
  const marks = ids.map(() => "?").join(",");
  const daily = await db.prepare(
    `SELECT target FROM daily_gifts WHERE gift_type=? AND CAST(target AS TEXT) IN (${marks})`
  ).bind(kind, ...ids).all<{ target: number }>().catch(() => ({ results: [] as { target: number }[] }));
  for (const r of daily.results ?? [])
    out.push({ target: String(r.target), reward: "الدخول اليومي", url: "#/daily-gift-types", feature: "daily_prize" });
  const grants = await db.prepare(
    `SELECT DISTINCT target, surface FROM reward_grants WHERE kind=? AND target IN (${marks})`
  ).bind(kind, ...ids).all<{ target: string; surface: string }>().catch(() => ({ results: [] as { target: string; surface: string }[] }));
  for (const r of grants.results ?? [])
    out.push({ target: r.target, reward: "المكافآت", url: "#/rewards", feature: r.surface });
  return out;
}

// ---------- HTTP ----------
export async function handleWordFilterRewardsApi(
  request: Request, env: { DB?: D1Database }, deps: WfDeps
): Promise<Response | null> {
  const url = new URL(request.url);
  const path = url.pathname;
  const isBadWords = path === "/api/v1/bad-words" && request.method === "GET";
  const isAdminWords = path === "/api/v1/admin/sensitive-words" ||
    /^\/api\/v1\/admin\/sensitive-words\/\d+$/.test(path);
  const isAdminRewards = path.startsWith("/api/v1/admin/rewards");
  if (!isBadWords && !isAdminWords && !isAdminRewards) return null;
  if (!env.DB) return deps.json({ ok: false, error: "database_unavailable" }, 503);
  const db = env.DB;

  if (isBadWords) {
    const stamp = await db.prepare(
      "SELECT COUNT(*) AS total, COALESCE(MAX(updated_at),'0') AS latest FROM sensitive_words"
    ).first<{ total: number; latest: string }>().catch(() => null);
    const version = stamp ? `${stamp.total}:${stamp.latest}` : "0:0";
    let hash = 0;
    for (let i = 0; i < version.length; i++) hash = (Math.imul(hash, 31) + version.charCodeAt(i)) | 0;
    const etag = `"${(hash >>> 0).toString(16)}"`;
    if (request.headers.get("If-None-Match") === etag)
      return new Response(null, { status: 304, headers: { ETag: etag } });
    const words = (await featureOn(db, "word_filter")) ? await activeWords(db) : [];
    const res = deps.json({ ok: true, success: 1, message: "", data: words });
    res.headers.set("ETag", etag);
    return res;
  }

  const actor = await deps.authenticatedAdmin(request, db);
  if (!actor) return deps.json({ ok: false, error: "authentication_required" }, 401);
  const canManage = actor.role === "owner" || actor.role === "admin";

  if (isAdminWords) {
    if (path === "/api/v1/admin/sensitive-words" && request.method === "GET") {
      if (!deps.hasAdminPermission(actor, "dashboard.read"))
        return deps.json({ error: "permission_denied" }, 403);
      const lang = (url.searchParams.get("lang") ?? "ar").trim().slice(0, 12) || "ar";
      const q = (url.searchParams.get("q") ?? "").trim().slice(0, 120);
      const [langs, rows] = await Promise.all([
        db.prepare("SELECT lang, COUNT(*) AS total FROM sensitive_words GROUP BY lang ORDER BY lang")
          .all<{ lang: string; total: number }>(),
        db.prepare(
          "SELECT id, lang, term, replacement, severity, action, is_active, created_at, updated_at " +
          "FROM sensitive_words WHERE lang=? AND (?='' OR term LIKE ?) ORDER BY id LIMIT 1000"
        ).bind(lang, q, `%${q}%`).all<Record<string, unknown>>(),
      ]);
      return deps.json({ ok: true, lang, languages: langs.results ?? [], rows: rows.results ?? [] });
    }
    if (path === "/api/v1/admin/sensitive-words" && request.method === "POST") {
      if (!canManage) return deps.json({ error: "permission_denied" }, 403);
      const b = await body(request);
      const lang = String(b.lang ?? "ar").trim().slice(0, 12) || "ar";
      const lines = String(b.words ?? "").split(/\r?\n/).map((w) => w.trim()).filter(Boolean).slice(0, 1000);
      if (!lines.length) return deps.json({ error: "invalid_words", message: "أضف كلمة واحدة على الأقل" }, 400);
      const ts = now();
      const results = await db.batch(lines.map((term) =>
        db.prepare("INSERT OR IGNORE INTO sensitive_words (lang, term, word, created_at, updated_at) VALUES (?,?,?,?,?)")
          .bind(lang, term.slice(0, 191), JSON.stringify([term]), ts, ts)));
      const added = results.reduce((n, r) => n + (r.meta?.changes ?? 0), 0);
      const message = added === 0
        ? "لم تُضف أي كلمة جديدة (كلها موجودة في القائمة)"
        : added === 1 ? "أُضيفت كلمة واحدة" : `أُضيفت ${added} كلمة`;
      return deps.json({ ok: true, added, message });
    }
    const idMatch = path.match(/^\/api\/v1\/admin\/sensitive-words\/(\d+)$/);
    if (idMatch && request.method === "PATCH") {
      if (!canManage) return deps.json({ error: "permission_denied" }, 403);
      const b = await body(request);
      const current = await db.prepare("SELECT * FROM sensitive_words WHERE id=? LIMIT 1")
        .bind(Number(idMatch[1])).first<Record<string, unknown>>();
      if (!current) return deps.json({ error: "not_found" }, 404);
      const term = typeof b.term === "string" && b.term.trim() ? b.term.trim().slice(0, 191) : String(current.term);
      const replacement = typeof b.replacement === "string" ? b.replacement.slice(0, 60) : String(current.replacement ?? "***");
      const isActive = b.is_active === undefined ? Number(current.is_active) : (b.is_active ? 1 : 0);
      await db.prepare("UPDATE sensitive_words SET term=?, word=?, replacement=?, is_active=?, updated_at=? WHERE id=?")
        .bind(term, JSON.stringify([term]), replacement, isActive, now(), Number(idMatch[1])).run();
      return deps.json({ ok: true });
    }
    if (idMatch && request.method === "DELETE") {
      if (!canManage) return deps.json({ error: "permission_denied" }, 403);
      const r = await db.prepare("DELETE FROM sensitive_words WHERE id=?").bind(Number(idMatch[1])).run();
      if ((r.meta?.changes ?? 0) !== 1) return deps.json({ error: "not_found" }, 404);
      return deps.json({ ok: true });
    }
    return deps.json({ error: "method_not_allowed" }, 405);
  }

  // Admin rewards (engine consumer screen; the package has no screen).
  if (path === "/api/v1/admin/rewards/options" && request.method === "GET") {
    if (!deps.hasAdminPermission(actor, "dashboard.read"))
      return deps.json({ error: "permission_denied" }, 403);
    const surface = (url.searchParams.get("surface") ?? "daily_prize").trim();
    const options = rewardOptions(surface);
    if (!options) return deps.json({ error: "reward_surface_unknown" }, 400);
    const [wares, gifts] = await Promise.all([
      db.prepare("SELECT id, name, enabled FROM mall_wares ORDER BY sort_order, created_at LIMIT 500")
        .all<Record<string, unknown>>().catch(() => ({ results: [] as Record<string, unknown>[] })),
      db.prepare("SELECT id, name, coin_price FROM gift_catalog WHERE is_active=1 ORDER BY sort_order LIMIT 500")
        .all<Record<string, unknown>>().catch(() => ({ results: [] as Record<string, unknown>[] })),
    ]);
    return deps.json({
      ok: true, surface, surfaces: Object.keys(REWARD_SURFACES), options,
      wares: wares.results ?? [], gifts: gifts.results ?? [],
    });
  }
  if (path === "/api/v1/admin/rewards/grant" && request.method === "POST") {
    if (!canManage) return deps.json({ error: "permission_denied" }, 403);
    const b = await body(request);
    const surface = String(b.surface ?? "daily_prize");
    const userRef = String(b.userId ?? "").trim();
    const user = await db.prepare(
      "SELECT u.id FROM users u LEFT JOIN profiles p ON p.user_id=u.id WHERE u.id=? OR p.happy_id=? LIMIT 1"
    ).bind(userRef, userRef).first<{ id: string }>().catch(() => null);
    if (!user) return deps.json({ error: "user_not_found", message: "المستخدم غير موجود" }, 404);
    const key = typeof b.key === "string" && b.key.trim()
      ? b.key.trim()
      : `${surface}:admin:${crypto.randomUUID()}`;
    const result = await grantReward(db, {
      surface, kind: String(b.kind ?? "coins"), userId: user.id,
      target: String(b.target ?? ""), amount: Number(b.amount) || 0,
      days: b.days === undefined || b.days === "" ? null : Number(b.days),
      key, origin: "admin",
    });
    if (!result.ok) return deps.json({ ok: false, error: result.error, message: result.message }, 400);
    return deps.json({ ok: true, duplicate: result.duplicate, message: result.duplicate ? "هذه الدفعة مُنحت من قبل" : "تم منح المكافأة" });
  }
  if (path === "/api/v1/admin/rewards/grants" && request.method === "GET") {
    if (!deps.hasAdminPermission(actor, "dashboard.read"))
      return deps.json({ error: "permission_denied" }, 403);
    const rows = await db.prepare(
      "SELECT g.*, p.display_name AS user_name, p.happy_id AS user_uid FROM reward_grants g " +
      "LEFT JOIN profiles p ON p.user_id=g.user_id ORDER BY g.id DESC LIMIT 300"
    ).all<Record<string, unknown>>().catch(() => ({ results: [] as Record<string, unknown>[] }));
    return deps.json({ ok: true, rows: rows.results ?? [] });
  }
  if (path === "/api/v1/admin/rewards/used-by" && request.method === "GET") {
    if (!deps.hasAdminPermission(actor, "dashboard.read"))
      return deps.json({ error: "permission_denied" }, 403);
    const kind = (url.searchParams.get("kind") ?? "").trim();
    const ids = (url.searchParams.get("ids") ?? "").split(",").map((s) => s.trim()).filter(Boolean).slice(0, 100);
    return deps.json({ ok: true, usedBy: await rewardsUsedBy(db, kind, ids) });
  }
  return deps.json({ error: "not_found" }, 404);
}
