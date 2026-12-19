// Banners & Splash 2.2.13 exactly as its file, on the web track:
// two separate concepts. (أ) Splash الفتح: full screen after sign-in,
// GET /api/v1/banners serves the next published banner this user has
// not been shown (user_banner_shows remembers; all seen, the list
// starts over). (ب) بنرات الأماكن: GET /api/v1/home_carousels?
// display_at=<place> for the list pages this app announces
// (rooms_list, the country place, and live_list), cached 120s and
// invalidated by the home_carousels_ver stamp on every panel save,
// filtered to the account's own country. (ج) بنرات مدير الدولة
// free for his country: auto, or waiting in Banner Requests per
// banner_country_approval; old paid requests are decided with no
// coin back on rejection. Panel: كاروسيل الرئيسية
// (/admin/home_carousels), السبلاش (/admin/banners), طلبات
// البنرات (/admin/country-banner-requests), إعدادات الكاروسيل
// (/admin/home-carousel-settings). No event kind is announced on
// the web track, so the event choice is not offered and event
// banners are not served, as the package designs it. The switch
// app_features.banners_splash closed answers 404 on both app routes.
export type BannersUser = { id: string; display_name: string | null };
export type BannersAdmin = { id: string; username: string; display_name: string; role: string };
export type BannersDeps = {
  json: (data: unknown, status?: number) => Response;
  authenticatedUser: (request: Request, db: D1Database) => Promise<BannersUser | null>;
  authenticatedAdmin: (request: Request, db: D1Database) => Promise<BannersAdmin | null>;
  hasAdminPermission: (actor: BannersAdmin, permission: string) => boolean;
};

// The places a banner shows in: the list pages announced here.
// rooms_list is the country place (a country manager's banner).
export const BANNER_PLACES = [
  { id: "rooms_list", label: "قائمة الغرف", country: true },
  { id: "live_list", label: "قائمة البث", country: false }
] as const;
const PLACE_IDS: string[] = BANNER_PLACES.map((p) => p.id);
const PLACE_LABELS: Record<string, string> = Object.fromEntries(BANNER_PLACES.map((p) => [p.id, p.label]));
const COUNTRY_PLACE = "rooms_list";

// The countries of the profile (the same entries the profile page
// offers); country_id stores the stable English name, the account's
// country is read from its own profile, never from the request.
export const BANNER_COUNTRIES = [
  { id: "South Arabia", name: "الجنوب العربي", flag: "" },
  { id: "Kuwait", name: "الكويت", flag: "🇰🇼" },
  { id: "United Arab Emirates", name: "الإمارات العربية المتحدة", flag: "🇦🇪" },
  { id: "Qatar", name: "قطر", flag: "🇶🇦" },
  { id: "Morocco", name: "المغرب", flag: "🇲🇦" },
  { id: "Egypt", name: "مصر", flag: "🇪🇬" },
  { id: "Syria", name: "سوريا", flag: "🇸🇾" },
  { id: "Turkey", name: "تركيا", flag: "🇹🇷" },
  { id: "Algeria", name: "الجزائر", flag: "🇩🇿" },
  { id: "Bahrain", name: "البحرين", flag: "🇧🇭" },
  { id: "Iraq", name: "العراق", flag: "🇮🇶" },
  { id: "Jordan", name: "الأردن", flag: "🇯🇴" },
  { id: "Lebanon", name: "لبنان", flag: "🇱🇧" },
  { id: "Oman", name: "عُمان", flag: "🇴🇲" },
  { id: "Pakistan", name: "باكستان", flag: "🇵🇰" },
  { id: "Palestine", name: "فلسطين", flag: "🇵🇸" },
  { id: "Sudan", name: "السودان", flag: "🇸🇩" },
  { id: "Yemen", name: "اليمن", flag: "🇾🇪" },
  { id: "Saudi Arabia", name: "السعودية", flag: "🇸🇦" }
];
const COUNTRY_BY_ID = new Map(BANNER_COUNTRIES.map((c) => [c.id, c]));

function countryIdOfProfile(countryName: string | null, countryCode: string | null): string | null {
  const name = String(countryName ?? "").trim();
  if (name) {
    if (name === "دولة الجنوب العربي" || name === "الجنوب العربي" || name === "South Arabia") return "South Arabia";
    const hit = BANNER_COUNTRIES.find((c) => c.id === name || c.name === name);
    if (hit) return hit.id;
  }
  const code = String(countryCode ?? "").trim().toUpperCase();
  const byCode: Record<string, string> = {
    KW: "Kuwait", AE: "United Arab Emirates", QA: "Qatar", MA: "Morocco", EG: "Egypt",
    SY: "Syria", TR: "Turkey", DZ: "Algeria", BH: "Bahrain", IQ: "Iraq", JO: "Jordan",
    LB: "Lebanon", OM: "Oman", PK: "Pakistan", PS: "Palestine", SD: "Sudan", YE: "Yemen",
    SA: "Saudi Arabia"
  };
  return byCode[code] ?? null;
}

// Placements::UNITS / BannerDuration::MAX, verbatim.
const UNITS: Record<number, string> = { 1: "hours", 2: "days", 3: "months", 4: "lifetime" };
const DURATION_MAX: Record<number, number> = { 1: 87600, 2: 3650, 3: 120 };
const unitOf = (form: unknown): string => UNITS[Number(form)] ?? "hours";

function endAt(unit: string, count: number, from: Date): Date | null {
  if (unit === "lifetime") return null;
  const end = new Date(from.getTime());
  if (unit === "days") end.setUTCDate(end.getUTCDate() + count);
  else if (unit === "months") end.setUTCMonth(end.getUTCMonth() + count);
  else end.setUTCHours(end.getUTCHours() + count);
  const ceiling = new Date(Date.now());
  ceiling.setUTCFullYear(ceiling.getUTCFullYear() + 12);
  return end > ceiling ? ceiling : end;
}

// BannerLinks::safeUrl — http or https only.
function safeUrl(url: unknown): string {
  const value = String(url ?? "").trim();
  return /^https?:\/\//i.test(value) ? value : "";
}

async function readBody(request: Request): Promise<Record<string, unknown>> {
  try {
    const body = await request.json();
    return body && typeof body === "object" && !Array.isArray(body)
      ? body as Record<string, unknown> : {};
  } catch { return {}; }
}

const nowIso = () => new Date().toISOString();
const intOr = (v: unknown, fallback: number): number => {
  const n = Math.trunc(Number(v));
  return Number.isFinite(n) ? n : fallback;
};
const boolInt = (v: unknown): number =>
  v === true || v === 1 || v === "1" || v === "on" || v === "true" ? 1 : 0;

async function setting(db: D1Database, key: string): Promise<string | null> {
  const row = await db.prepare(
    "SELECT setting_value FROM platform_settings WHERE setting_key = ? LIMIT 1"
  ).bind(key).first<{ setting_value: string }>().catch(() => null);
  return row?.setting_value ?? null;
}
async function setSetting(db: D1Database, key: string, value: string): Promise<void> {
  await db.prepare(
    "INSERT INTO platform_settings (setting_key, setting_value, updated_at) VALUES (?, ?, ?) " +
    "ON CONFLICT(setting_key) DO UPDATE SET setting_value = excluded.setting_value, updated_at = excluded.updated_at"
  ).bind(key, value, nowIso()).run();
}
// publish(): the version stamp is part of every API cache key, so a
// panel save reaches the app at once, not up to 120s later.
async function publish(db: D1Database): Promise<void> {
  carouselCache.clear();
  await setSetting(db, "home_carousels_ver", String(Date.now()));
}
async function featureOpen(db: D1Database): Promise<boolean> {
  const value = await setting(db, "app_features.banners_splash");
  return value === null || value === "true" || value === "1";
}
async function countryApprovalMode(db: D1Database): Promise<"auto" | "approve"> {
  return (await setting(db, "banner_country_approval")) === "approve" ? "approve" : "auto";
}

type CarouselRow = {
  id: number; img: string; url: string | null; enable: number | null;
  sort: number | null; type: string | null; event_type: string | null;
  form: number | null; input: number | null;
  created_at: string; updated_at: string;
};
type DisplayRow = {
  id: number; home_carousel_id: number; display_type: string;
  end_at: string | null; duration: number; duration_unit: string;
  status: number | null; booked_country_id: string | null;
  created_at: string; updated_at: string;
};

// HomeCarousel::paidRunningPlacements — placements a country paid
// for (an approved request) that are still running.
async function paidRunningPlacements(db: D1Database, carouselId: number): Promise<string[]> {
  const requests = await db.prepare(
    "SELECT notes, hours, decided_at, updated_at, paid_until FROM superadmin_banner_requests " +
    "WHERE home_carousel_id = ? AND status = 'approved'"
  ).bind(carouselId).all<Record<string, unknown>>().catch(() => ({ results: [] as Record<string, unknown>[] }));
  const paidUntil = new Map<string, number>();
  for (const r of requests.results ?? []) {
    const type = String(r.notes ?? "").replace(/^display_/, "");
    const until = r.paid_until
      ? Date.parse(String(r.paid_until))
      : Date.parse(String(r.decided_at ?? r.updated_at ?? nowIso())) + intOr(r.hours, 1) * 3600_000;
    if (!paidUntil.has(type) || until > paidUntil.get(type)!) paidUntil.set(type, until);
  }
  if (!paidUntil.size) return [];
  const displays = await db.prepare(
    "SELECT display_type, end_at FROM home_carousel_displays WHERE home_carousel_id = ?"
  ).bind(carouselId).all<{ display_type: string; end_at: string | null }>()
    .catch(() => ({ results: [] as { display_type: string; end_at: string | null }[] }));
  const now = Date.now();
  return (displays.results ?? [])
    .filter((d) => paidUntil.has(d.display_type) && paidUntil.get(d.display_type)! > now &&
      (!d.end_at || Date.parse(d.end_at) > now))
    .map((d) => d.display_type);
}

// HomeCarousel::deletionRefusal / refusalToDeleteAny (all or nothing).
async function deletionRefusal(db: D1Database, carouselId: number): Promise<string | null> {
  const waiting = await db.prepare(
    "SELECT id FROM superadmin_banner_requests WHERE home_carousel_id = ? AND status = 'pending' AND coins_deducted > 0 LIMIT 1"
  ).bind(carouselId).first().catch(() => null);
  if (waiting) {
    return "دفعت دولة مقابل هذا البنر وطلبها ما زال قيد الانتظار: احسم الطلب أولًا ثم احذف البنر.";
  }
  const paid = await paidRunningPlacements(db, carouselId);
  if (paid.length) {
    const names = paid.map((t) => PLACE_LABELS[t] ?? t).join(", ");
    return `دفعت دولة مقابل ${names} وهو ما زال ساريًا، لذلك لا يمكن حذف البنر.`;
  }
  return null;
}
async function refusalToDeleteAny(db: D1Database, ids: unknown[]): Promise<string | null> {
  const numbers: number[] = [];
  for (const raw of ids) {
    const token = String(raw).trim();
    if (!/^\d+$/.test(token)) return "تعذّر تحديد البنر المطلوب حذفه، ولم يُحذف شيء.";
    numbers.push(Number(token));
  }
  if (new Set(numbers).size !== numbers.length) {
    return "قائمة الحذف تذكر بنرًا مرتين أو بنرًا غير موجود، ولم يُحذف شيء.";
  }
  if (numbers.length) {
    const found = await db.prepare(
      `SELECT COUNT(*) AS total FROM home_carousels WHERE id IN (${numbers.map(() => "?").join(",")})`
    ).bind(...numbers).first<{ total: number }>().catch(() => null);
    if (!found || found.total !== numbers.length) {
      return "قائمة الحذف تذكر بنرًا مرتين أو بنرًا غير موجود، ولم يُحذف شيء.";
    }
  }
  for (const id of numbers) {
    const why = await deletionRefusal(db, id);
    if (why) return why;
  }
  return null;
}

async function carouselCountries(db: D1Database, carouselId: number): Promise<string[]> {
  const rows = await db.prepare(
    "SELECT country_id FROM banner_country WHERE home_carousel_id = ? ORDER BY id"
  ).bind(carouselId).all<{ country_id: string }>().catch(() => ({ results: [] as { country_id: string }[] }));
  return (rows.results ?? []).map((r) => String(r.country_id));
}
async function setCountries(db: D1Database, carouselId: number, ids: string[]): Promise<void> {
  const wanted = [...new Set(ids.filter((id) => COUNTRY_BY_ID.has(id)))];
  const current = await carouselCountries(db, carouselId);
  const stamp = nowIso();
  const statements: D1PreparedStatement[] = [];
  for (const id of current.filter((c) => !wanted.includes(c))) {
    statements.push(db.prepare(
      "DELETE FROM banner_country WHERE home_carousel_id = ? AND country_id = ?"
    ).bind(carouselId, id));
  }
  for (const id of wanted.filter((c) => !current.includes(c))) {
    statements.push(db.prepare(
      "INSERT INTO banner_country (home_carousel_id, country_id, created_at, updated_at) VALUES (?, ?, ?, ?)"
    ).bind(carouselId, id, stamp, stamp));
  }
  if (statements.length) await db.batch(statements);
}
async function addCountry(db: D1Database, carouselId: number, countryId: string): Promise<void> {
  const existing = await db.prepare(
    "SELECT id FROM banner_country WHERE home_carousel_id = ? AND country_id = ? LIMIT 1"
  ).bind(carouselId, countryId).first().catch(() => null);
  if (!existing) {
    const stamp = nowIso();
    await db.prepare(
      "INSERT INTO banner_country (home_carousel_id, country_id, created_at, updated_at) VALUES (?, ?, ?, ?)"
    ).bind(carouselId, countryId, stamp, stamp).run();
  }
}

// The 120s answer cache, keyed by the publish stamp + place + country.
const carouselCache = new Map<string, { at: number; items: Record<string, unknown>[] }>();

export async function handleBannersApi(
  request: Request, env: { DB?: D1Database }, deps: BannersDeps
): Promise<Response | null> {
  const url = new URL(request.url);
  const path = url.pathname;
  const isApp = path === "/api/v1/banners" || path === "/api/v1/home_carousels";
  const isAdmin = path.startsWith("/api/v1/admin/home_carousels") ||
    path.startsWith("/api/v1/admin/banners") ||
    path.startsWith("/api/v1/admin/country-banner-requests") ||
    path === "/api/v1/admin/home-carousel-settings" ||
    path === "/api/v1/admin/home-carousel-display-toggle";
  if (!isApp && !isAdmin) return null;
  if (!env.DB) return deps.json({ ok: false, error: "database_unavailable" }, 503);
  const db = env.DB;

  // ---- GET /api/v1/banners — the opening splash, once per user ----
  if (path === "/api/v1/banners" && request.method === "GET") {
    if (!(await featureOpen(db))) return deps.json({ ok: false, error: "not_found" }, 404);
    const user = await deps.authenticatedUser(request, db);
    if (!user) return deps.json({ ok: false, error: "authentication_required" }, 401);
    const now = nowIso();
    // published(): active, publish_at reached, not expired (expire
    // days from publish; null/0 = forever); no event kind is
    // announced here, so event banners are not served.
    const published = await db.prepare(
      "SELECT * FROM banners WHERE is_active = 1 AND publish_at IS NOT NULL AND publish_at <= ? " +
      "AND (expire IS NULL OR expire = 0 OR datetime(publish_at, '+' || expire || ' days') > ?) " +
      "AND (event_type IS NULL OR event_type = '') ORDER BY id"
    ).bind(now, now).all<Record<string, unknown>>().catch(() => ({ results: [] as Record<string, unknown>[] }));
    const all = published.results ?? [];
    const seenRows = await db.prepare(
      "SELECT banner_id FROM user_banner_shows WHERE user_id = ?"
    ).bind(user.id).all<{ banner_id: number }>().catch(() => ({ results: [] as { banner_id: number }[] }));
    const seen = new Set((seenRows.results ?? []).map((r) => Number(r.banner_id)));
    let pool = all.filter((b) => !seen.has(Number(b.id)));
    if (!pool.length && all.length) {
      // all seen: the list starts over
      await db.prepare("DELETE FROM user_banner_shows WHERE user_id = ?").bind(user.id).run()
        .catch(() => undefined);
      pool = all;
    }
    const banner = pool.length ? pool[Math.floor(Math.random() * pool.length)] : null;
    if (banner) {
      const stamp = nowIso();
      await db.prepare(
        "INSERT INTO user_banner_shows (user_id, banner_id, created_at, updated_at) VALUES (?, ?, ?, ?)"
      ).bind(user.id, Number(banner.id), stamp, stamp).run().catch(() => undefined);
    }
    const data = banner ? {
      id: Number(banner.id),
      title: banner.title ?? null,
      button_text: banner.button_text ?? null,
      image_url: String(banner.image_url ?? ""),
      redirect_url: banner.redirect_url === null ? null : safeUrl(banner.redirect_url),
      publish_at: banner.publish_at ?? null,
      is_active: intOr(banner.is_active, 0),
      user_event_winner: "avatars/g0lEsx7Joe.jpg",
      user_event_winner_two: "avatars/g0lEsx7Joe.jpg",
      event_type: banner.event_type ?? null
    } : null;
    return deps.json({ ok: true, status: true, message: "successful", data, banner: data });
  }

  // ---- GET /api/v1/home_carousels?display_at=<place> ----
  if (path === "/api/v1/home_carousels" && request.method === "GET") {
    if (!(await featureOpen(db))) return deps.json({ ok: false, error: "not_found" }, 404);
    const user = await deps.authenticatedUser(request, db);
    if (!user) return deps.json({ ok: false, error: "authentication_required" }, 401);
    const displayType = url.searchParams.get("display_at");
    const profile = await db.prepare(
      "SELECT country_code, country_name FROM profiles WHERE user_id = ? LIMIT 1"
    ).bind(user.id).first<{ country_code: string | null; country_name: string | null }>()
      .catch(() => null);
    const userCountry = profile ? countryIdOfProfile(profile.country_name, profile.country_code) : null;
    const cachePlace = displayType && PLACE_IDS.includes(displayType) ? displayType
      : (!displayType || displayType === "0" ? "" : "_unknown");
    const ver = (await setting(db, "home_carousels_ver")) ?? "0";
    const cacheKey = [ver, cachePlace, userCountry ?? ""].join("|");
    const cached = carouselCache.get(cacheKey);
    let items: Record<string, unknown>[];
    if (cached && Date.now() - cached.at < 120_000) {
      items = cached.items;
    } else {
      const now = nowIso();
      // A place nobody offers serves nothing; no place asked: the
      // banners that show in at least one offered place.
      const placeClause = displayType && !PLACE_IDS.includes(displayType)
        ? "AND 1 = 0"
        : displayType
          ? "AND EXISTS (SELECT 1 FROM home_carousel_displays d WHERE d.home_carousel_id = h.id " +
            "AND d.display_type = ? AND d.status = 1 AND (d.end_at > ? OR d.duration = 0 OR d.end_at IS NULL))"
          : `AND EXISTS (SELECT 1 FROM home_carousel_displays d WHERE d.home_carousel_id = h.id ` +
            `AND d.display_type IN (${PLACE_IDS.map(() => "?").join(",")}))`;
      const binds: unknown[] = displayType && PLACE_IDS.includes(displayType)
        ? [displayType, now] : displayType ? [] : [...PLACE_IDS];
      const rows = await db.prepare(
        "SELECT h.* FROM home_carousels h WHERE h.enable = 1 " +
        "AND (h.type IS NULL OR h.type IN ('normal', 'link')) " +
        "AND (NOT EXISTS (SELECT 1 FROM banner_country bc WHERE bc.home_carousel_id = h.id) " +
        "OR EXISTS (SELECT 1 FROM banner_country bc WHERE bc.home_carousel_id = h.id AND bc.country_id = ?)) " +
        placeClause + " ORDER BY h.sort, h.id"
      ).bind(userCountry ?? "", ...binds).all<CarouselRow>()
        .catch(() => ({ results: [] as CarouselRow[] }));
      items = [];
      for (const row of rows.results ?? []) {
        const displays = await db.prepare(
          "SELECT display_type FROM home_carousel_displays WHERE home_carousel_id = ? ORDER BY id"
        ).bind(row.id).all<{ display_type: string }>()
          .catch(() => ({ results: [] as { display_type: string }[] }));
        const countryIds = await carouselCountries(db, row.id);
        const item: Record<string, unknown> = {
          id: Number(row.id),
          img: String(row.img ?? ""),
          imageUrl: String(row.img ?? ""),
          type: String(row.type ?? ""),
          url: row.type === "link" ? safeUrl(row.url) : "",
          avatar: "avatars/g0lEsx7Joe.jpg",
          event_type: row.event_type ?? null,
          display_at: (displays.results ?? []).map((d) => d.display_type).join(",")
        };
        if (countryIds.length) {
          item.countries = countryIds
            .filter((id) => COUNTRY_BY_ID.has(id))
            .map((id) => ({ id, name: COUNTRY_BY_ID.get(id)!.name, flag: COUNTRY_BY_ID.get(id)!.flag }));
        }
        items.push(item);
      }
      carouselCache.set(cacheKey, { at: Date.now(), items });
    }
    return deps.json({ ok: true, status: 1, message: "", data: items, banners: items, carousels: items });
  }

  // ---- Panel ----
  const actor = await deps.authenticatedAdmin(request, db);
  if (!actor) return deps.json({ ok: false, error: "authentication_required" }, 401);
  if (!deps.hasAdminPermission(actor, "dashboard.read")) {
    return deps.json({ ok: false, error: "permission_denied" }, 403);
  }
  const canManage = actor.role === "owner" || actor.role === "admin";
  const denyWrite = () => deps.json({ ok: false, error: "permission_denied" }, 403);

  const carouselJson = async (row: CarouselRow) => {
    const displays = await db.prepare(
      "SELECT * FROM home_carousel_displays WHERE home_carousel_id = ? ORDER BY id"
    ).bind(row.id).all<DisplayRow>().catch(() => ({ results: [] as DisplayRow[] }));
    const now = Date.now();
    const placements = BANNER_PLACES.map((place) => {
      const display = (displays.results ?? []).find((d) => d.display_type === place.id) ?? null;
      let on = false;
      let remaining: string | number = 0;
      if (display) {
        const enabled = intOr(display.status, 0) === 1;
        if (display.end_at && Number(display.duration) !== 0) {
          const end = Date.parse(display.end_at);
          on = enabled && end > now;
          remaining = end > now ? new Date(end).toISOString() : 0;
        } else {
          on = enabled;
          remaining = Number(display.duration) === 0 ? "∞" : 0;
        }
      }
      return {
        display_type: place.id, label: place.label, on, remaining,
        display_id: display ? Number(display.id) : 0,
        end_at: display?.end_at ?? null,
        duration: display ? Number(display.duration) : 0,
        duration_unit: display?.duration_unit ?? "hours",
        status: display ? intOr(display.status, 0) : 0,
        booked_country_id: display?.booked_country_id ?? null
      };
    });
    return {
      id: Number(row.id), img: String(row.img ?? ""), url: row.url ?? "",
      enable: intOr(row.enable, 0), sort: intOr(row.sort, 0),
      type: String(row.type ?? "normal"), event_type: row.event_type ?? null,
      form: row.form === null ? null : Number(row.form),
      input: row.input === null ? 0 : Number(row.input),
      display_at: placements.filter((p) => p.display_id).map((p) => p.display_type),
      placements,
      country_ids: await carouselCountries(db, row.id),
      created_at: row.created_at, updated_at: row.updated_at
    };
  };

  // Sync the chosen places (HomeCarouselController::syncDisplays):
  // unchosen offered places are removed except a running paid one;
  // a paid place only lengthens, never becomes lifetime.
  const syncDisplays = async (
    carousel: CarouselRow, chosen: string[], form: unknown, input: unknown
  ): Promise<void> => {
    const unit = unitOf(form ?? carousel.form ?? 1);
    const duration = intOr(input, intOr(carousel.input, 0));
    const paid = await paidRunningPlacements(db, carousel.id);
    const stamp = nowIso();
    const keep = [...new Set([...chosen, ...paid])];
    await db.prepare(
      `DELETE FROM home_carousel_displays WHERE home_carousel_id = ? ` +
      `AND display_type IN (${PLACE_IDS.map(() => "?").join(",")}) ` +
      (keep.length ? `AND display_type NOT IN (${keep.map(() => "?").join(",")})` : "")
    ).bind(carousel.id, ...PLACE_IDS, ...keep).run();
    for (const type of chosen) {
      const existing = await db.prepare(
        "SELECT * FROM home_carousel_displays WHERE home_carousel_id = ? AND display_type = ? LIMIT 1"
      ).bind(carousel.id, type).first<DisplayRow>().catch(() => null);
      if (paid.includes(type)) {
        if (!existing || unit === "lifetime" || !existing.end_at) continue;
        const end = endAt(unit, duration, new Date(existing.created_at));
        if (end && end.getTime() > Date.parse(existing.end_at)) {
          await db.prepare(
            "UPDATE home_carousel_displays SET duration = ?, duration_unit = ?, end_at = ?, " +
            "booked_country_id = NULL, updated_at = ? WHERE id = ?"
          ).bind(duration, unit, end.toISOString(), stamp, existing.id).run();
        }
        continue;
      }
      const createdAt = existing?.created_at ?? stamp;
      const end = endAt(unit, duration, new Date(createdAt));
      if (existing) {
        await db.prepare(
          "UPDATE home_carousel_displays SET duration = ?, duration_unit = ?, end_at = ?, " +
          "status = 1, booked_country_id = NULL, updated_at = ? WHERE id = ?"
        ).bind(duration, unit, end ? end.toISOString() : null, stamp, existing.id).run();
      } else {
        await db.prepare(
          "INSERT INTO home_carousel_displays (home_carousel_id, display_type, end_at, duration, " +
          "duration_unit, status, booked_country_id, created_at, updated_at) VALUES (?, ?, ?, ?, ?, 1, NULL, ?, ?)"
        ).bind(carousel.id, type, end ? end.toISOString() : null, duration, unit, stamp, stamp).run();
      }
    }
  };

  const validateCarouselBody = (body: Record<string, unknown>, creating: boolean): string | null => {
    if (creating && !String(body.img ?? "").trim()) return "الصورة مطلوبة";
    const form = Number(body.form ?? 1);
    if (body.input !== undefined && body.input !== null && body.input !== "") {
      const input = Number(body.input);
      if (!Number.isInteger(input) || input < 1) return "المدة يجب أن تكون عددًا صحيحًا";
      const max = DURATION_MAX[form];
      if (max !== undefined && input > max) return `المدة أكبر من الحد الأقصى (${max})`;
    }
    const type = String(body.type ?? "normal");
    if (!["normal", "link"].includes(type)) return "نوع غير صالح";
    if (type === "link" && body.url && !/^https?:\/\//i.test(String(body.url).trim())) {
      return "الرابط يجب أن يبدأ بـ http:// أو https://";
    }
    return null;
  };
  const chosenPlacements = (body: Record<string, unknown>): string[] | null => {
    if (!("display_at" in body)) return null;
    const raw = body.display_at;
    const list = Array.isArray(raw) ? raw.map(String)
      : typeof raw === "string" ? raw.split(",").map((s) => s.trim()) : [];
    return [...new Set(list.filter((v) => PLACE_IDS.includes(v)))];
  };

  // كاروسيل الرئيسية — list / create
  if (path === "/api/v1/admin/home_carousels" && request.method === "GET") {
    const rows = await db.prepare("SELECT * FROM home_carousels ORDER BY sort, id")
      .all<CarouselRow>().catch(() => ({ results: [] as CarouselRow[] }));
    const items = [];
    for (const row of rows.results ?? []) items.push(await carouselJson(row));
    return deps.json({
      ok: true, items,
      places: BANNER_PLACES.map((p) => ({ id: p.id, label: p.label, country: p.country })),
      countries: BANNER_COUNTRIES
    });
  }
  if (path === "/api/v1/admin/home_carousels" && request.method === "POST") {
    if (!canManage) return denyWrite();
    const body = await readBody(request);
    const invalid = validateCarouselBody(body, true);
    if (invalid) return deps.json({ ok: false, error: "invalid_banner", message: invalid }, 422);
    const stamp = nowIso();
    const inserted = await db.prepare(
      "INSERT INTO home_carousels (img, url, enable, sort, type, event_type, form, input, created_at, updated_at) " +
      "VALUES (?, ?, ?, ?, ?, NULL, ?, ?, ?, ?) RETURNING id"
    ).bind(
      String(body.img).trim(), body.url ? String(body.url).trim() : null,
      body.enable === undefined ? 1 : boolInt(body.enable),
      intOr(body.sort, 0), String(body.type ?? "normal"),
      body.form === undefined || body.form === null ? null : intOr(body.form, 1),
      intOr(body.input, 0), stamp, stamp
    ).first<{ id: number }>();
    const row = await db.prepare("SELECT * FROM home_carousels WHERE id = ?")
      .bind(inserted!.id).first<CarouselRow>();
    const chosen = chosenPlacements(body);
    if (chosen !== null && row) await syncDisplays(row, chosen, body.form, body.input);
    if (Array.isArray(body.country_ids)) {
      await setCountries(db, inserted!.id, body.country_ids.map(String));
    }
    await publish(db);
    return deps.json({ ok: true, message: "تم حفظ البانر بنجاح", item: row ? await carouselJson(row) : null }, 201);
  }

  // Bulk delete: all or nothing, as the package refuses.
  if (path === "/api/v1/admin/home_carousels/delete" && request.method === "POST") {
    if (!canManage) return denyWrite();
    const body = await readBody(request);
    const ids = Array.isArray(body.ids) ? body.ids : [];
    const why = await refusalToDeleteAny(db, ids);
    if (why) return deps.json({ ok: false, error: "delete_refused", message: why }, 422);
    for (const id of ids) {
      await db.prepare("DELETE FROM banner_country WHERE home_carousel_id = ?").bind(Number(id)).run();
      await db.prepare("DELETE FROM home_carousels WHERE id = ?").bind(Number(id)).run();
    }
    await publish(db);
    return deps.json({ ok: true, message: "تمت العملية" });
  }

  // Place switch in the grid (toggleStatus).
  if (path === "/api/v1/admin/home-carousel-display-toggle" && request.method === "POST") {
    if (!canManage) return denyWrite();
    const body = await readBody(request);
    const carouselId = intOr(body.home_carousel_id, 0);
    const displayType = String(body.display_type ?? "");
    if (!PLACE_IDS.includes(displayType) || body.status === undefined) {
      return deps.json({ ok: false, error: "invalid_toggle" }, 422);
    }
    const carousel = await db.prepare("SELECT * FROM home_carousels WHERE id = ?")
      .bind(carouselId).first<CarouselRow>().catch(() => null);
    if (!carousel) return deps.json({ ok: false, error: "not_found", message: "البانر غير موجود" }, 404);
    const status = boolInt(body.status);
    const running = (await paidRunningPlacements(db, carouselId)).includes(displayType);
    if (!status && running) {
      return deps.json({
        ok: false, success: false,
        message: `دفعت دولة مقابل ${PLACE_LABELS[displayType]} وهو ما زال ساريًا، لذلك لا يمكن إيقافه.`
      }, 422);
    }
    const stamp = nowIso();
    const existing = await db.prepare(
      "SELECT * FROM home_carousel_displays WHERE home_carousel_id = ? AND display_type = ? LIMIT 1"
    ).bind(carouselId, displayType).first<DisplayRow>().catch(() => null);
    let displayId = existing ? Number(existing.id) : 0;
    if (status && running && existing) {
      await db.prepare("UPDATE home_carousel_displays SET status = 1, updated_at = ? WHERE id = ?")
        .bind(stamp, existing.id).run();
    } else if (status) {
      const duration0 = intOr(carousel.input, 1);
      const unit = duration0 === 0 ? "lifetime" : unitOf(carousel.form);
      const end = endAt(unit, duration0, new Date());
      const duration = unit === "lifetime" ? 0 : duration0;
      if (existing) {
        const refreshEnd = existing.end_at !== null && Date.parse(existing.end_at) < Date.now();
        await db.prepare(
          "UPDATE home_carousel_displays SET status = 1, duration = ?, duration_unit = ?, " +
          "end_at = ?, updated_at = ? WHERE id = ?"
        ).bind(duration, unit,
          refreshEnd ? (end ? end.toISOString() : null) : existing.end_at,
          stamp, existing.id).run();
      } else {
        const inserted = await db.prepare(
          "INSERT INTO home_carousel_displays (home_carousel_id, display_type, end_at, duration, " +
          "duration_unit, status, booked_country_id, created_at, updated_at) VALUES (?, ?, ?, ?, ?, 1, NULL, ?, ?) RETURNING id"
        ).bind(carouselId, displayType, end ? end.toISOString() : null, duration, unit, stamp, stamp)
          .first<{ id: number }>();
        displayId = Number(inserted!.id);
      }
    } else if (existing) {
      await db.prepare("UPDATE home_carousel_displays SET status = 0, updated_at = ? WHERE id = ?")
        .bind(stamp, existing.id).run();
    }
    await publish(db);
    return deps.json({ ok: true, success: true, message: "تم تحديث حالة الطلب بنجاح!", display_id: displayId });
  }

  const carouselRoute = path.match(/^\/api\/v1\/admin\/home_carousels\/(\d+)$/);
  if (carouselRoute) {
    const id = Number(carouselRoute[1]);
    const row = await db.prepare("SELECT * FROM home_carousels WHERE id = ?")
      .bind(id).first<CarouselRow>().catch(() => null);
    if (!row) return deps.json({ ok: false, error: "not_found", message: "البانر غير موجود" }, 404);
    if (request.method === "GET") {
      return deps.json({ ok: true, item: await carouselJson(row), places: BANNER_PLACES, countries: BANNER_COUNTRIES });
    }
    if (!canManage) return denyWrite();
    if (request.method === "DELETE") {
      const why = await refusalToDeleteAny(db, [id]);
      if (why) return deps.json({ ok: false, error: "delete_refused", message: why }, 422);
      await db.prepare("DELETE FROM banner_country WHERE home_carousel_id = ?").bind(id).run();
      await db.prepare("DELETE FROM home_carousels WHERE id = ?").bind(id).run();
      await publish(db);
      return deps.json({ ok: true, message: "تمت العملية" });
    }
    if (request.method === "PATCH" || request.method === "PUT") {
      const body = await readBody(request);
      const invalid = validateCarouselBody(body, false);
      if (invalid) return deps.json({ ok: false, error: "invalid_banner", message: invalid }, 422);
      const paid = await paidRunningPlacements(db, id);
      const paidNames = paid.map((t) => PLACE_LABELS[t] ?? t).join(", ");
      if (paid.length && "enable" in body && !boolInt(body.enable) && intOr(row.enable, 0) === 1) {
        return deps.json({
          ok: false, error: "paid_placement_running",
          message: `دفعت دولة مقابل ${paidNames} وهو ما زال ساريًا، لذلك لا يمكن إيقاف البنر.`
        }, 422);
      }
      const chosen = chosenPlacements(body);
      if (paid.length && chosen !== null) {
        const kept = paid.filter((t) => !chosen.includes(t));
        if (kept.length) {
          return deps.json({
            ok: false, error: "paid_placement_running",
            message: `دفعت دولة مقابل ${kept.map((t) => PLACE_LABELS[t] ?? t).join(", ")} وهو ما زال ساريًا، لذلك أبقِه محددًا (يمكن تمديد الوقت المتبقي ولا يمكن تقصيره).`
          }, 422);
        }
        const becomesLifetime = unitOf(body.form ?? row.form ?? 1) === "lifetime" &&
          unitOf(row.form ?? 1) !== "lifetime";
        if (becomesLifetime && paid.some((t) => chosen.includes(t))) {
          return deps.json({
            ok: false, error: "paid_placement_running",
            message: `دفعت دولة مقابل ${paidNames} وهو ما زال ساريًا، لذلك لا يمكن جعله دائمًا (يمكن تمديد وقته إلى تاريخ محدد).`
          }, 422);
        }
      }
      const stamp = nowIso();
      await db.prepare(
        "UPDATE home_carousels SET img = ?, url = ?, enable = ?, sort = ?, type = ?, form = ?, input = ?, updated_at = ? WHERE id = ?"
      ).bind(
        body.img !== undefined ? String(body.img).trim() : row.img,
        body.url !== undefined ? (body.url ? String(body.url).trim() : null) : row.url,
        body.enable !== undefined ? boolInt(body.enable) : intOr(row.enable, 0),
        body.sort !== undefined ? intOr(body.sort, 0) : intOr(row.sort, 0),
        body.type !== undefined ? String(body.type) : String(row.type ?? "normal"),
        body.form !== undefined ? (body.form === null ? null : intOr(body.form, 1)) : row.form,
        body.input !== undefined ? intOr(body.input, 0) : intOr(row.input, 0),
        stamp, id
      ).run();
      const fresh = await db.prepare("SELECT * FROM home_carousels WHERE id = ?")
        .bind(id).first<CarouselRow>();
      if (chosen !== null && fresh) await syncDisplays(fresh, chosen, body.form, body.input);
      if (Array.isArray(body.country_ids)) await setCountries(db, id, body.country_ids.map(String));
      await publish(db);
      return deps.json({ ok: true, message: "تم حفظ البانر بنجاح", item: fresh ? await carouselJson(fresh) : null });
    }
  }

  // A country manager's banner for his country, free
  // (BannerMarketplace::showInCountry). The web track has no country
  // portal accounts yet, so the panel account files it naming the
  // country; the booking rules are the package's.
  if (path === "/api/v1/admin/banners/country" && request.method === "POST") {
    if (!canManage) return denyWrite();
    const body = await readBody(request);
    const countryId = String(body.country_id ?? "");
    if (!COUNTRY_BY_ID.has(countryId)) {
      return deps.json({ ok: false, error: "invalid_country" }, 422);
    }
    const invalid = validateCarouselBody(body, true);
    if (invalid) return deps.json({ ok: false, error: "invalid_banner", message: invalid }, 422);
    const stamp = nowIso();
    const inserted = await db.prepare(
      "INSERT INTO home_carousels (img, url, enable, sort, type, event_type, form, input, created_at, updated_at) " +
      "VALUES (?, ?, 1, ?, ?, NULL, ?, ?, ?, ?) RETURNING id"
    ).bind(
      String(body.img).trim(), body.url ? String(body.url).trim() : null,
      intOr(body.sort, 0), String(body.type ?? "normal"),
      body.form === undefined || body.form === null ? null : intOr(body.form, 1),
      intOr(body.input, 0), stamp, stamp
    ).first<{ id: number }>();
    const carouselId = Number(inserted!.id);
    const form = intOr(body.form, 1);
    const input = Math.max(1, intOr(body.input, 1));
    const unit = unitOf(form) === "lifetime" ? "hours" : unitOf(form);
    const start = new Date();
    const end = endAt(unit, input, start)!;
    const mode = await countryApprovalMode(db);
    if (mode === "approve") {
      await addCountry(db, carouselId, countryId);
      const hours = Math.max(1, Math.round((end.getTime() - start.getTime()) / 3600_000));
      await db.prepare(
        "INSERT INTO superadmin_banner_requests (user_id, home_carousel_id, coins_deducted, status, notes, " +
        "hours, paid_round, payer_type, payer_id, created_at, updated_at) VALUES (?, ?, 0, 'pending', ?, ?, 1, NULL, NULL, ?, ?)"
      ).bind(actor.id, carouselId, "display_" + COUNTRY_PLACE, hours, stamp, stamp).run();
    } else {
      await db.prepare(
        "INSERT INTO home_carousel_displays (home_carousel_id, display_type, end_at, duration, duration_unit, " +
        "status, booked_country_id, created_at, updated_at) VALUES (?, ?, ?, ?, ?, 1, ?, ?, ?)"
      ).bind(carouselId, COUNTRY_PLACE, end.toISOString(), input, unit, countryId, stamp, stamp).run();
      await addCountry(db, carouselId, countryId);
    }
    await publish(db);
    const row = await db.prepare("SELECT * FROM home_carousels WHERE id = ?")
      .bind(carouselId).first<CarouselRow>();
    return deps.json({ ok: true, message: "تم حفظ البانر بنجاح", mode, item: row ? await carouselJson(row) : null }, 201);
  }

  // السبلاش — list / create / edit / delete
  const splashJson = (row: Record<string, unknown>) => ({
    id: Number(row.id),
    title: row.title ?? null,
    button_text: row.button_text ?? null,
    image_url: String(row.image_url ?? ""),
    redirect_url: row.redirect_url ?? null,
    publish_at: row.publish_at ?? null,
    publish: row.publish_at ? 1 : 0,
    expire: row.expire === null ? null : Number(row.expire),
    is_active: intOr(row.is_active, 0),
    is_event: intOr(row.is_event, 0),
    event_type: row.event_type ?? null,
    created_at: row.created_at, updated_at: row.updated_at
  });
  if (path === "/api/v1/admin/banners" && request.method === "GET") {
    const rows = await db.prepare("SELECT * FROM banners ORDER BY id DESC")
      .all<Record<string, unknown>>().catch(() => ({ results: [] as Record<string, unknown>[] }));
    return deps.json({ ok: true, items: (rows.results ?? []).map(splashJson) });
  }
  if (path === "/api/v1/admin/banners" && request.method === "POST") {
    if (!canManage) return denyWrite();
    const body = await readBody(request);
    if (!String(body.image_url ?? "").trim()) {
      return deps.json({ ok: false, error: "invalid_banner", message: "الصورة مطلوبة" }, 422);
    }
    const stamp = nowIso();
    const inserted = await db.prepare(
      "INSERT INTO banners (title, button_text, image_url, redirect_url, publish_at, expire, is_active, " +
      "is_event, event_type, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, 0, NULL, ?, ?) RETURNING id"
    ).bind(
      body.title ? String(body.title) : null,
      body.button_text ? String(body.button_text) : null,
      String(body.image_url).trim(),
      body.redirect_url ? String(body.redirect_url).trim() : null,
      "publish" in body ? (boolInt(body.publish) ? stamp : null) : null,
      body.expire === undefined || body.expire === null || body.expire === "" ? 0 : intOr(body.expire, 0),
      body.is_active === undefined ? 0 : boolInt(body.is_active),
      stamp, stamp
    ).first<{ id: number }>();
    const row = await db.prepare("SELECT * FROM banners WHERE id = ?")
      .bind(inserted!.id).first<Record<string, unknown>>();
    return deps.json({ ok: true, item: row ? splashJson(row) : null }, 201);
  }
  const splashRoute = path.match(/^\/api\/v1\/admin\/banners\/(\d+)$/);
  if (splashRoute) {
    const id = Number(splashRoute[1]);
    const row = await db.prepare("SELECT * FROM banners WHERE id = ?")
      .bind(id).first<Record<string, unknown>>().catch(() => null);
    if (!row) return deps.json({ ok: false, error: "not_found", message: "البانر غير موجود" }, 404);
    if (request.method === "GET") return deps.json({ ok: true, item: splashJson(row) });
    if (!canManage) return denyWrite();
    if (request.method === "DELETE") {
      await db.prepare("DELETE FROM user_banner_shows WHERE banner_id = ?").bind(id).run();
      await db.prepare("DELETE FROM banners WHERE id = ?").bind(id).run();
      return deps.json({ ok: true, message: "تمت العملية" });
    }
    if (request.method === "PATCH" || request.method === "PUT") {
      const body = await readBody(request);
      if (body.image_url !== undefined && !String(body.image_url).trim()) {
        return deps.json({ ok: false, error: "invalid_banner", message: "الصورة مطلوبة" }, 422);
      }
      const stamp = nowIso();
      await db.prepare(
        "UPDATE banners SET title = ?, button_text = ?, image_url = ?, redirect_url = ?, publish_at = ?, " +
        "expire = ?, is_active = ?, updated_at = ? WHERE id = ?"
      ).bind(
        body.title !== undefined ? (body.title ? String(body.title) : null) : row.title,
        body.button_text !== undefined ? (body.button_text ? String(body.button_text) : null) : row.button_text,
        body.image_url !== undefined ? String(body.image_url).trim() : row.image_url,
        body.redirect_url !== undefined ? (body.redirect_url ? String(body.redirect_url).trim() : null) : row.redirect_url,
        // the Publish Now switch stamps publish_at or clears it; a
        // save without it (the grid switch) leaves it as it is
        "publish" in body ? (boolInt(body.publish) ? stamp : null) : row.publish_at,
        body.expire !== undefined
          ? (body.expire === null || body.expire === "" ? 0 : intOr(body.expire, 0))
          : row.expire,
        body.is_active !== undefined ? boolInt(body.is_active) : intOr(row.is_active, 0),
        stamp, id
      ).run();
      const fresh = await db.prepare("SELECT * FROM banners WHERE id = ?")
        .bind(id).first<Record<string, unknown>>();
      return deps.json({ ok: true, item: fresh ? splashJson(fresh) : null });
    }
  }

  // طلبات البنرات — decide only; no manual create/edit.
  if (path === "/api/v1/admin/country-banner-requests" && request.method === "GET") {
    const rows = await db.prepare(
      "SELECT r.*, h.img AS img, a.display_name AS requester_name, a.username AS requester_username " +
      "FROM superadmin_banner_requests r LEFT JOIN home_carousels h ON h.id = r.home_carousel_id " +
      "LEFT JOIN admin_accounts a ON a.id = r.user_id ORDER BY r.created_at DESC, r.id DESC LIMIT 200"
    ).all<Record<string, unknown>>().catch(() => ({ results: [] as Record<string, unknown>[] }));
    const items = [];
    for (const r of rows.results ?? []) {
      const countryIds = await carouselCountries(db, Number(r.home_carousel_id));
      const place = String(r.notes ?? "").replace(/^display_/, "");
      items.push({
        id: Number(r.id), user_id: r.user_id,
        requester: r.requester_name || r.requester_username || "غير معروف",
        countries: countryIds.map((cid) => COUNTRY_BY_ID.get(cid)?.name ?? cid),
        home_carousel_id: Number(r.home_carousel_id),
        img: String(r.img ?? ""),
        coins_deducted: Number(r.coins_deducted ?? 0),
        status: String(r.status), notes: r.notes ?? null,
        place, place_label: PLACE_LABELS[place] ?? String(r.notes ?? ""),
        hours: r.hours === null ? null : Number(r.hours),
        decided_at: r.decided_at ?? null, decided_by_id: r.decided_by_id ?? null,
        paid_until: r.paid_until ?? null,
        created_at: r.created_at, updated_at: r.updated_at
      });
    }
    return deps.json({ ok: true, items });
  }
  const decisionRoute = path.match(/^\/api\/v1\/admin\/country-banner-requests\/(\d+)\/(approve|reject)$/);
  if (decisionRoute && request.method === "POST") {
    if (!canManage) return denyWrite();
    const id = Number(decisionRoute[1]);
    const action = decisionRoute[2];
    const req = await db.prepare("SELECT * FROM superadmin_banner_requests WHERE id = ?")
      .bind(id).first<Record<string, unknown>>().catch(() => null);
    if (!req) return deps.json({ ok: false, error: "not_found", message: "طلب البانر غير موجود" }, 404);
    if (String(req.status) !== "pending") {
      return deps.json({ ok: false, success: false, message: "تمت معالجة هذا الطلب بالفعل." }, 409);
    }
    const stamp = nowIso();
    if (action === "reject") {
      // No coin is given back, to anybody (owner decision).
      const done = await db.prepare(
        "UPDATE superadmin_banner_requests SET status = 'rejected', decided_at = ?, decided_by_id = ?, updated_at = ? " +
        "WHERE id = ? AND status = 'pending'"
      ).bind(stamp, actor.id, stamp, id).run();
      if (!done.meta.changes) {
        return deps.json({ ok: false, success: false, message: "تمت معالجة هذا الطلب بالفعل." }, 409);
      }
      return deps.json({ ok: true, success: true, message: "تم رفض البانر بنجاح" });
    }
    // Approve: put it on show in the same decision. A place nobody
    // offers is not approved for a time never seen: it is rejected.
    const place = String(req.notes ?? "").replace(/^display_/, "");
    const carousel = await db.prepare("SELECT * FROM home_carousels WHERE id = ?")
      .bind(Number(req.home_carousel_id)).first<CarouselRow>().catch(() => null);
    if (!PLACE_IDS.includes(place) || !carousel) {
      await db.prepare(
        "UPDATE superadmin_banner_requests SET status = 'rejected', decided_at = ?, decided_by_id = ?, updated_at = ? " +
        "WHERE id = ? AND status = 'pending'"
      ).bind(stamp, actor.id, stamp, id).run();
      return deps.json({
        ok: false, success: false,
        message: "تعذّر عرض البنر، فرُفض الطلب."
      }, 422);
    }
    const claimed = await db.prepare(
      "UPDATE superadmin_banner_requests SET status = 'approved', decided_at = ?, decided_by_id = ?, updated_at = ? " +
      "WHERE id = ? AND status = 'pending'"
    ).bind(stamp, actor.id, stamp, id).run();
    if (!claimed.meta.changes) {
      return deps.json({ ok: false, success: false, message: "تمت معالجة هذا الطلب بالفعل." }, 409);
    }
    const hours = Math.max(1, intOr(req.hours, 1));
    const now = new Date();
    await db.prepare("UPDATE home_carousels SET enable = 1, updated_at = ? WHERE id = ?")
      .bind(stamp, carousel.id).run();
    const display = await db.prepare(
      "SELECT * FROM home_carousel_displays WHERE home_carousel_id = ? AND display_type = ? LIMIT 1"
    ).bind(carousel.id, place).first<DisplayRow>().catch(() => null);
    let end: Date;
    if (display && !display.end_at && intOr(display.status, 0) === 1) {
      end = endAt("hours", hours, now)!;
    } else if (display && display.end_at && Date.parse(display.end_at) > now.getTime()) {
      const oldEnd = new Date(display.end_at);
      end = endAt("hours", hours, oldEnd)!;
      await db.prepare(
        "UPDATE home_carousel_displays SET status = 1, duration = ?, duration_unit = 'hours', end_at = ?, updated_at = ? WHERE id = ?"
      ).bind(
        Math.floor((end.getTime() - Date.parse(display.created_at)) / 3600_000),
        end.toISOString(), stamp, display.id
      ).run();
    } else if (display) {
      end = endAt("hours", hours, now)!;
      await db.prepare(
        "UPDATE home_carousel_displays SET status = 1, duration = ?, duration_unit = 'hours', " +
        "created_at = ?, end_at = ?, updated_at = ? WHERE id = ?"
      ).bind(hours, stamp, end.toISOString(), stamp, display.id).run();
    } else {
      end = endAt("hours", hours, now)!;
      await db.prepare(
        "INSERT INTO home_carousel_displays (home_carousel_id, display_type, end_at, duration, duration_unit, " +
        "status, booked_country_id, created_at, updated_at) VALUES (?, ?, ?, ?, 'hours', 1, NULL, ?, ?)"
      ).bind(carousel.id, place, end.toISOString(), hours, stamp, stamp).run();
    }
    await db.prepare(
      "UPDATE superadmin_banner_requests SET paid_until = ?, updated_at = ? WHERE id = ?"
    ).bind(end.toISOString(), stamp, id).run();
    await publish(db);
    return deps.json({ ok: true, success: true, message: "تمت الموافقة على البانر بنجاح" });
  }

  // إعدادات الكاروسيل
  if (path === "/api/v1/admin/home-carousel-settings") {
    if (request.method === "GET") {
      return deps.json({
        ok: true,
        banner_country_approval: await countryApprovalMode(db),
        places: BANNER_PLACES.map((p) => ({ id: p.id, label: p.label, country: p.country })),
        countries: true
      });
    }
    if (request.method === "PATCH" || request.method === "POST" || request.method === "PUT") {
      if (!canManage) return denyWrite();
      const body = await readBody(request);
      const mode = String(body.banner_country_approval ?? "");
      if (!["auto", "approve"].includes(mode)) {
        return deps.json({ ok: false, error: "invalid_mode" }, 422);
      }
      await setSetting(db, "banner_country_approval", mode);
      return deps.json({ ok: true, banner_country_approval: mode });
    }
  }

  return deps.json({ ok: false, error: "not_found" }, 404);
}
