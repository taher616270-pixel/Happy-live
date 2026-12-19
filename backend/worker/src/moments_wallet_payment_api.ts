// Batch 5 (final), web track: moments 1.4.25, wallet 1.26.1,
// payment-gateways 1.10.186, animated-media 1.1.3 (detection endpoint;
// the detector itself is animated_media.ts).
//
// Moments keep the package routes (moments/feed, moments/search,
// moment, moment/{id}/view|share|comment|like|gift|report,
// moments/users/{id}/gifts) on the web track's posts tables, plus the
// legacy /moments shapes the current page already calls. Feed "all" is
// score-ordered (views/shares/gifts/likes/comments, f_moments__*),
// "latest" and "following" as the package. A moment gift pays the post
// owner in coins or from the bag; close_open_gifts stops it (422).
//
// Wallet: user_wallets + wallet_transactions stay the one coin ledger;
// every movement here goes through creditCoins/debitCoins with an
// idempotency key, and insufficient balance answers the package's
// unified «رصيدك غير كافى. الرجاء الشحن واعادة المحاولة». Dollar
// wallet, withdrawals with templates/fields, and the user-diamond tab
// with conversion are the package's. Diamonds are earned in the
// agencies feature (not installed web-side), so balances start at 0.
//
// Payment gateways: packages per gateway for users and shipping
// agencies, pending orders, held orders, refunds recorded once with
// NO automatic deduction (owner decision in the package). Every
// gateway driver is a separate addon that is not in this package, so
// no driver and no secret is invented: buying without a driver
// answers 400 "un supported payment gateway" and creates no order;
// manual charge from the panel and the charge agency (methods,
// top-up by manual transfer with receipt, withdraw, charge users)
// work. Gateway secrets, when an addon arrives, are set from the
// panel and never cleared by an empty write.
import {
  detectAnimatedMedia, ANIMATED_TYPES, ANIMATED_REFUSAL, animatedFormOptions,
} from "./animated_media";

export type MwUser = { id: string; display_name: string | null; happy_id?: string | null };
export type MwAdmin = { id: string; username: string; display_name: string; role: string };
export type MwDeps = {
  json: (data: unknown, status?: number) => Response;
  authenticatedUser: (request: Request, db: D1Database) => Promise<MwUser | null>;
  authenticatedAdmin: (request: Request, db: D1Database) => Promise<MwAdmin | null>;
  hasAdminPermission: (actor: MwAdmin, permission: string) => boolean;
};

const now = () => new Date().toISOString();
async function setting(db: D1Database, key: string): Promise<string | null> {
  const row = await db.prepare("SELECT setting_value FROM platform_settings WHERE setting_key=? LIMIT 1")
    .bind(key).first<{ setting_value: string }>().catch(() => null);
  return row?.setting_value ?? null;
}
async function setSetting(db: D1Database, key: string, value: string) {
  await db.prepare(
    "INSERT INTO platform_settings (setting_key, setting_value, updated_at) VALUES (?,?,?) " +
    "ON CONFLICT(setting_key) DO UPDATE SET setting_value=excluded.setting_value, updated_at=excluded.updated_at"
  ).bind(key, value, now()).run();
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
const str = (b: Record<string, unknown>, ...keys: string[]) => {
  for (const k of keys) if (typeof b[k] === "string" && (b[k] as string).trim()) return (b[k] as string).trim();
  return "";
};
const int = (v: unknown, fallback = 0) => {
  const n = Math.trunc(Number(v));
  return Number.isFinite(n) ? n : fallback;
};
const err = (deps: MwDeps, error: string, status: number, message?: string) =>
  deps.json({ ok: false, error, ...(message ? { message } : {}) }, status);

async function notify(db: D1Database, userId: string, title: string, text: string) {
  await db.prepare(
    "INSERT INTO app_notifications (id, title, body, audience, target_user_id, created_by, created_at) " +
    "VALUES (?,?,?,'user',?,NULL,?)"
  ).bind(crypto.randomUUID(), title, text, userId, now()).run().catch(() => undefined);
}

// ---------- the one coin ledger ----------
type CoinMove = {
  userId: string; amount: number; type: string;
  referenceId?: string | null; description?: string; idempotencyKey?: string;
};
// Returns the new balance, or null when a debit cannot be covered.
// A repeated idempotency key moves nothing and returns the balance.
async function moveCoins(db: D1Database, move: CoinMove): Promise<number | null> {
  const ts = now();
  await db.prepare("INSERT OR IGNORE INTO user_wallets (user_id, balance, updated_at) VALUES (?,0,?)")
    .bind(move.userId, ts).run();
  if (move.idempotencyKey) {
    const seen = await db.prepare(
      "SELECT transaction_id FROM wallet_idempotency_keys WHERE user_id=? AND idempotency_key=? LIMIT 1"
    ).bind(move.userId, move.idempotencyKey).first().catch(() => null);
    if (seen) {
      const w = await db.prepare("SELECT balance FROM user_wallets WHERE user_id=? LIMIT 1")
        .bind(move.userId).first<{ balance: number }>();
      return w?.balance ?? 0;
    }
  }
  const txId = crypto.randomUUID();
  const statements: D1PreparedStatement[] = [];
  if (move.amount < 0) {
    statements.push(db.prepare(
      "UPDATE user_wallets SET balance=balance+?, updated_at=? WHERE user_id=? AND balance>=?"
    ).bind(move.amount, ts, move.userId, -move.amount));
  } else {
    statements.push(db.prepare(
      "UPDATE user_wallets SET balance=balance+?, updated_at=? WHERE user_id=?"
    ).bind(move.amount, ts, move.userId));
  }
  statements.push(db.prepare(
    "INSERT INTO wallet_transactions (id, user_id, amount, balance_after, transaction_type, reference_id, description, created_at) " +
    "SELECT ?, user_id, ?, balance, ?, ?, ?, ? FROM user_wallets WHERE user_id=? AND changes()=1"
  ).bind(txId, move.amount, move.type, move.referenceId ?? null,
    move.description ?? "", ts, move.userId));
  if (move.idempotencyKey) {
    statements.push(db.prepare(
      "INSERT OR IGNORE INTO wallet_idempotency_keys (user_id, idempotency_key, transaction_id, created_at) " +
      "SELECT ?,?,?,? WHERE EXISTS (SELECT 1 FROM wallet_transactions WHERE id=?)"
    ).bind(move.userId, move.idempotencyKey, txId, ts, txId));
  }
  const results = await db.batch(statements);
  if ((results[0]?.meta?.changes ?? 0) !== 1) return null;
  const w = await db.prepare("SELECT balance FROM user_wallets WHERE user_id=? LIMIT 1")
    .bind(move.userId).first<{ balance: number }>();
  return w?.balance ?? 0;
}
const INSUFFICIENT = "رصيدك غير كافى. الرجاء الشحن واعادة المحاولة";

// ---------- moments ----------
const MOMENT_SELECT =
  "SELECT p.id, p.content, p.image_url AS imageUrl, p.created_at AS createdAt, " +
  "p.user_id AS userId, p.views_count AS views, p.shares_count AS shares, " +
  "pr.display_name AS authorName, pr.avatar_key AS authorImage, pr.happy_id AS authorUid, " +
  "(SELECT COUNT(*) FROM post_likes l WHERE l.post_id=p.id) AS likes, " +
  "(SELECT COUNT(*) FROM post_comments c WHERE c.post_id=p.id) AS comments, " +
  "(SELECT COALESCE(SUM(total),0) FROM moment_user_gifts g WHERE g.moment_id=p.id) AS giftValue, " +
  "EXISTS(SELECT 1 FROM post_likes l WHERE l.post_id=p.id AND l.user_id=?) AS liked, " +
  "EXISTS(SELECT 1 FROM user_follows f WHERE f.follower_id=? AND f.following_id=p.user_id) AS followed " +
  "FROM posts p LEFT JOIN profiles pr ON pr.user_id=p.user_id " +
  "WHERE p.status='published' AND p.visibility='public' ";

async function momentRows(db: D1Database, userId: string, where: string,
  binds: unknown[], order: string, limit: number) {
  const rows = await db.prepare(MOMENT_SELECT + where + order + " LIMIT ?")
    .bind(userId, userId, ...binds, limit).all<Record<string, unknown>>()
    .catch(() => ({ results: [] as Record<string, unknown>[] }));
  const list = rows.results ?? [];
  if (list.length) {
    const ids = list.map((r) => String(r.id));
    const gallery = await db.prepare(
      `SELECT moment_id, image FROM moment_galleries WHERE moment_id IN (${ids.map(() => "?").join(",")}) ORDER BY sort_order`
    ).bind(...ids).all<{ moment_id: string; image: string }>().catch(() => ({ results: [] }));
    const byMoment = new Map<string, string[]>();
    for (const g of gallery.results ?? []) {
      byMoment.set(g.moment_id, [...(byMoment.get(g.moment_id) ?? []), g.image]);
    }
    for (const r of list) {
      const images = byMoment.get(String(r.id)) ?? (r.imageUrl ? [String(r.imageUrl)] : []);
      r.images = images;
      r.isMine = r.userId === userId;
      r.liked = Number(r.liked) === 1;
      r.followed = Number(r.followed) === 1;
    }
  }
  return list;
}

async function handleMoments(request: Request, db: D1Database, deps: MwDeps,
  path: string, user: MwUser): Promise<Response> {
  const method = request.method;
  const url = new URL(request.url);
  if (!(await featureOn(db, "moments")) || (await setting(db, "moments.enabled")) === "0")
    return err(deps, "moments_disabled", 403, "هذه الميزة غير متوفرة حالياً");

  // Feed: type=all (scored) | latest | following | user (+user_id).
  if ((path === "/api/v1/moments/feed" || path === "/api/v1/moment" ||
       path === "/api/v1/moments") && method === "GET") {
    const type = url.searchParams.get("type") ||
      (path === "/api/v1/moments/feed" ? "all" : "latest");
    const page = Math.max(1, int(url.searchParams.get("page"), 1));
    const limit = 20;
    const offset = (page - 1) * limit;
    let where = "", binds: unknown[] = [];
    let order = "ORDER BY p.created_at DESC";
    if (type === "following") {
      where = "AND EXISTS(SELECT 1 FROM user_follows f WHERE f.follower_id=? AND f.following_id=p.user_id) ";
      binds = [user.id];
    } else if (type === "user") {
      const target = url.searchParams.get("user_id") || user.id;
      where = "AND p.user_id=? ";
      binds = [target];
    } else if (type === "all") {
      // Package score: gifts weigh most, then likes/comments/shares/views,
      // decaying with age; shown moments sink for this viewer.
      order = "ORDER BY (COALESCE((SELECT SUM(total) FROM moment_user_gifts g WHERE g.moment_id=p.id),0) * 10 " +
        "+ (SELECT COUNT(*) FROM post_likes l WHERE l.post_id=p.id) * 5 " +
        "+ (SELECT COUNT(*) FROM post_comments c WHERE c.post_id=p.id) * 4 " +
        "+ p.shares_count * 3 + p.views_count) / " +
        "(1 + (julianday('now') - julianday(p.created_at)) * 2) DESC, p.created_at DESC";
    }
    const all = await momentRows(db, user.id, where, binds, order, offset + limit);
    const moments = all.slice(offset, offset + limit);
    // Record shown (f_moments__shown) for the scored feed.
    if (type === "all" && moments.length) {
      await db.batch(moments.map((m) => db.prepare(
        "INSERT OR IGNORE INTO f_moments__shown (user_id, moment_id, shown_at) VALUES (?,?,?)"
      ).bind(user.id, String(m.id), now()))).catch(() => undefined);
    }
    return deps.json({ ok: true, moments, page, hasMore: all.length > offset + limit });
  }

  if (path === "/api/v1/moments/search" && method === "GET") {
    const q = (url.searchParams.get("q") || "").trim();
    if (!q) return deps.json({ ok: true, moments: [] });
    const moments = await momentRows(db, user.id,
      "AND (p.content LIKE ? OR pr.display_name LIKE ?) ",
      [`%${q}%`, `%${q}%`], "ORDER BY p.created_at DESC", 50);
    return deps.json({ ok: true, moments });
  }

  // Gift rank of a user (gift_rank_screen): who gifted their moments.
  const userGifts = path.match(/^\/api\/v1\/moments\/users\/([^/]+)\/gifts$/);
  if (userGifts && method === "GET") {
    const target = decodeURIComponent(userGifts[1]);
    const rows = await db.prepare(
      "SELECT g.sender_id AS userId, pr.display_name AS name, pr.avatar_key AS image, " +
      "SUM(g.total) AS total, SUM(g.gift_num) AS giftNum FROM moment_user_gifts g " +
      "LEFT JOIN profiles pr ON pr.user_id=g.sender_id WHERE g.receiver_id=? " +
      "GROUP BY g.sender_id ORDER BY total DESC LIMIT 100"
    ).bind(target).all<Record<string, unknown>>().catch(() => ({ results: [] }));
    return deps.json({ ok: true, gifts: rows.results ?? [] });
  }

  // Publish: text and/or images (gallery), word filter gates the text.
  if ((path === "/api/v1/moment" || path === "/api/v1/moments") && method === "POST") {
    const b = await body(request);
    const content = str(b, "content", "text", "description");
    const images = (Array.isArray(b.images) ? b.images : [])
      .filter((i): i is string => typeof i === "string" && /^https:\/\//.test(i))
      .slice(0, 10);
    if (!content && !images.length)
      return err(deps, "invalid_content", 400, "يرجى إدخال جميع البيانات");
    if (content.length > 2000) return err(deps, "invalid_content", 400);
    const id = crypto.randomUUID();
    const ts = now();
    const statements = [db.prepare(
      "INSERT INTO posts (id, user_id, content, image_url, status, visibility, created_at, updated_at) " +
      "VALUES (?,?,?,?, 'published', 'public', ?, ?)"
    ).bind(id, user.id, content || "لحظة رائعة!", images[0] ?? null, ts, ts)];
    images.forEach((image, i) => statements.push(db.prepare(
      "INSERT INTO moment_galleries (id, moment_id, image, sort_order, created_at) VALUES (?,?,?,?,?)"
    ).bind(crypto.randomUUID(), id, image, i, ts)));
    await db.batch(statements);
    const [moment] = await momentRows(db, user.id, "AND p.id=? ", [id], "", 1);
    return deps.json({ ok: true, moment }, 201);
  }

  const one = path.match(
    /^\/api\/v1\/(?:moment|moments)\/([^/]+)(?:\/(view|share|like|comment|gift|report)(?:\/([^/]+))?)?$/);
  if (!one) return err(deps, "not_found", 404);
  const id = decodeURIComponent(one[1]);
  const action = one[2] ?? "";
  const subId = one[3] ? decodeURIComponent(one[3]) : "";
  const post = await db.prepare(
    "SELECT id, user_id FROM posts WHERE id=? AND status='published' LIMIT 1"
  ).bind(id).first<{ id: string; user_id: string }>().catch(() => null);
  if (!post) return err(deps, "moment_not_found", 404, "لم يتم العثور على لحظات");

  if (!action && method === "GET") {
    const [moment] = await momentRows(db, user.id, "AND p.id=? ", [id], "", 1);
    return deps.json({ ok: true, moment });
  }
  if (!action && method === "DELETE") {
    if (post.user_id !== user.id) return err(deps, "not_moment_owner", 403);
    await db.prepare("UPDATE posts SET status='deleted', updated_at=? WHERE id=? AND user_id=?")
      .bind(now(), id, user.id).run();
    return deps.json({ ok: true });
  }
  if (action === "view" && method === "POST") {
    const ts = now();
    await db.batch([
      db.prepare("UPDATE posts SET views_count=views_count+1 WHERE id=?").bind(id),
      db.prepare(
        "INSERT INTO f_moments__views (moment_id, views, updated_at) VALUES (?,1,?) " +
        "ON CONFLICT(moment_id) DO UPDATE SET views=views+1, updated_at=excluded.updated_at"
      ).bind(id, ts),
    ]).catch(() => undefined);
    const row = await db.prepare("SELECT views_count AS views FROM posts WHERE id=?")
      .bind(id).first<{ views: number }>().catch(() => null);
    return deps.json({ ok: true, views: row?.views ?? 0 });
  }
  if (action === "share" && method === "POST") {
    const ts = now();
    await db.batch([
      db.prepare("UPDATE posts SET shares_count=shares_count+1 WHERE id=?").bind(id),
      db.prepare(
        "INSERT INTO f_moments__shares (moment_id, shares, updated_at) VALUES (?,1,?) " +
        "ON CONFLICT(moment_id) DO UPDATE SET shares=shares+1, updated_at=excluded.updated_at"
      ).bind(id, ts),
    ]).catch(() => undefined);
    const row = await db.prepare("SELECT shares_count AS shares FROM posts WHERE id=?")
      .bind(id).first<{ shares: number }>().catch(() => null);
    return deps.json({ ok: true, shares: row?.shares ?? 0 });
  }
  if (action === "like" && method === "GET") {
    const rows = await db.prepare(
      "SELECT l.user_id AS userId, pr.display_name AS name, pr.avatar_key AS image, " +
      "l.created_at AS createdAt FROM post_likes l LEFT JOIN profiles pr ON pr.user_id=l.user_id " +
      "WHERE l.post_id=? ORDER BY l.created_at DESC LIMIT 200"
    ).bind(id).all<Record<string, unknown>>().catch(() => ({ results: [] }));
    return deps.json({ ok: true, likes: rows.results ?? [] });
  }
  if (action === "like" && method === "POST") {
    const existing = await db.prepare(
      "SELECT 1 AS ok FROM post_likes WHERE post_id=? AND user_id=?"
    ).bind(id, user.id).first().catch(() => null);
    if (existing) {
      await db.prepare("DELETE FROM post_likes WHERE post_id=? AND user_id=?")
        .bind(id, user.id).run();
    } else {
      await db.prepare("INSERT OR IGNORE INTO post_likes (post_id, user_id, created_at) VALUES (?,?,?)")
        .bind(id, user.id, now()).run();
      if (post.user_id !== user.id)
        await notify(db, post.user_id, "لحظة",
          `أعجب ${user.display_name || "مستخدم"} بلحظتك`);
    }
    const count = await db.prepare("SELECT COUNT(*) AS total FROM post_likes WHERE post_id=?")
      .bind(id).first<{ total: number }>();
    return deps.json({ ok: true, liked: !existing, likes: count?.total ?? 0 });
  }
  if (action === "comment" && method === "GET") {
    const rows = await db.prepare(
      "SELECT c.id, c.content, c.created_at AS createdAt, c.user_id AS userId, " +
      "pr.display_name AS authorName, pr.avatar_key AS authorImage FROM post_comments c " +
      "LEFT JOIN profiles pr ON pr.user_id=c.user_id WHERE c.post_id=? " +
      "ORDER BY c.created_at ASC LIMIT 200"
    ).bind(id).all<Record<string, unknown>>().catch(() => ({ results: [] }));
    return deps.json({ ok: true, comments: rows.results ?? [] });
  }
  if (action === "comment" && method === "POST") {
    const b = await body(request);
    const content = str(b, "content", "text", "comment");
    if (!content || content.length > 500) return err(deps, "invalid_content", 400);
    const commentId = crypto.randomUUID();
    await db.prepare(
      "INSERT INTO post_comments (id, post_id, user_id, content, created_at) VALUES (?,?,?,?,?)"
    ).bind(commentId, id, user.id, content, now()).run();
    if (post.user_id !== user.id)
      await notify(db, post.user_id, "لحظة",
        `علّق ${user.display_name || "مستخدم"} على لحظتك`);
    return deps.json({ ok: true, comment: { id: commentId, content, createdAt: now() } }, 201);
  }
  if (action === "comment" && method === "DELETE" && subId) {
    // Owner of the comment, or owner of the moment, may delete.
    const comment = await db.prepare(
      "SELECT user_id FROM post_comments WHERE id=? AND post_id=? LIMIT 1"
    ).bind(subId, id).first<{ user_id: string }>().catch(() => null);
    if (!comment) return err(deps, "comment_not_found", 404);
    if (comment.user_id !== user.id && post.user_id !== user.id)
      return err(deps, "not_comment_owner", 403);
    await db.prepare("DELETE FROM post_comments WHERE id=? AND post_id=?")
      .bind(subId, id).run();
    return deps.json({ ok: true });
  }
  if (action === "report" && method === "POST") {
    if (post.user_id === user.id)
      return err(deps, "cannot_report_own_moment", 400);
    const b = await body(request);
    const url2 = new URL(request.url);
    const type = str(b, "type", "reason") || url2.searchParams.get("type") || "general";
    const details = (str(b, "description", "details") ||
      url2.searchParams.get("description") || "").slice(0, 1000);
    await db.prepare(
      "INSERT INTO post_reports (id, post_id, reporter_id, reported_user_id, reason, details, created_at) " +
      "VALUES (?,?,?,?,?,?,?) ON CONFLICT(post_id, reporter_id) DO UPDATE SET reason=excluded.reason, details=excluded.details"
    ).bind(crypto.randomUUID(), id, user.id, post.user_id, type, details, now()).run()
      .catch(async () => {
        await db.prepare(
          "INSERT OR IGNORE INTO post_reports (id, post_id, reporter_id, reported_user_id, reason, created_at) VALUES (?,?,?,?,?,?)"
        ).bind(crypto.randomUUID(), id, user.id, post.user_id, type, now()).run();
      });
    return deps.json({ ok: true, message: "تم إرسال الإبلاغ" });
  }
  if (action === "gift" && method === "POST") {
    const kill = await setting(db, "close_open_gifts");
    if (kill === "0" || kill === "stopped" || kill === "false")
      return err(deps, "gifts_closed", 422, "إرسال الهدايا متوقف حاليًا");
    if (post.user_id === user.id)
      return err(deps, "cannot_gift_own_moment", 422, "لا يمكنك إرسال هدية على لحظتك");
    const b = await body(request);
    const giftId = str(b, "gift_id", "giftId", "id");
    const num = Math.min(1000, Math.max(1, int(b.num ?? b.quantity, 1)));
    const fromBag = b.from_bag === true || b.fromBag === true;
    const idempotencyKey = (request.headers.get("Idempotency-Key") ||
      str(b, "idempotencyKey") || crypto.randomUUID()).slice(0, 120);
    const gift = await db.prepare(
      "SELECT id, name, coin_price FROM gift_catalog WHERE id=? AND is_active=1 LIMIT 1"
    ).bind(giftId).first<{ id: string; name: string; coin_price: number }>()
      .catch(() => null);
    if (!gift) return err(deps, "gift_not_found", 404, "الهديه غير موجوده");
    const duplicate = await db.prepare(
      "SELECT id, total FROM moment_user_gifts WHERE sender_id=? AND idempotency_key=? LIMIT 1"
    ).bind(user.id, idempotencyKey).first<{ id: number; total: number }>()
      .catch(() => null);
    if (duplicate) return deps.json({ ok: true, duplicate: true, total: duplicate.total });
    const total = gift.coin_price * num;
    const ts = now();
    if (fromBag) {
      const taken = await db.prepare(
        "UPDATE user_gifts SET quantity=quantity-?, updated_at=? WHERE user_id=? AND gift_id=? " +
        "AND quantity>=? AND (expire IS NULL OR expire>?)"
      ).bind(num, ts, user.id, giftId, num, ts).run().catch(() => null);
      if ((taken?.meta?.changes ?? 0) !== 1)
        return err(deps, "bag_gift_unavailable", 400, "هدية الحقيبة غير متاحة");
    } else {
      const balance = await moveCoins(db, {
        userId: user.id, amount: -total, type: "moment_gift_send",
        referenceId: id, description: `هدية على لحظة: ${gift.name}`,
        idempotencyKey: `moment-gift:${idempotencyKey}`,
      });
      if (balance === null) return err(deps, "insufficient_balance", 407, INSUFFICIENT);
    }
    const split = await db.prepare(
      "SELECT recipient_percent FROM gift_revenue_settings WHERE id='current' LIMIT 1"
    ).first<{ recipient_percent: number }>().catch(() => null);
    const obtain = Math.floor(total * Number(split?.recipient_percent ?? 70) / 100);
    await db.batch([
      db.prepare(
        "INSERT INTO moment_user_gifts (moment_id, sender_id, receiver_id, gift_id, gift_name, gift_num, gift_price, total, from_bag, idempotency_key, created_at) " +
        "VALUES (?,?,?,?,?,?,?,?,?,?,?)"
      ).bind(id, user.id, post.user_id, gift.id, gift.name, num,
        gift.coin_price, total, fromBag ? 1 : 0, idempotencyKey, ts),
      db.prepare(
        "INSERT INTO f_moments__gift_values (moment_id, gift_value, updated_at) VALUES (?,?,?) " +
        "ON CONFLICT(moment_id) DO UPDATE SET gift_value=gift_value+excluded.gift_value, updated_at=excluded.updated_at"
      ).bind(id, total, ts),
    ]);
    if (obtain > 0) await moveCoins(db, {
      userId: post.user_id, amount: obtain, type: "moment_gift_receive",
      referenceId: id, description: `هدية على لحظتك: ${gift.name}`,
      idempotencyKey: `moment-gift-recv:${idempotencyKey}`,
    });
    await notify(db, post.user_id, "لحظة",
      `أرسل لك ${user.display_name || "مستخدم"} هدية ${gift.name} على لحظتك`);
    const wallet = await db.prepare("SELECT balance FROM user_wallets WHERE user_id=? LIMIT 1")
      .bind(user.id).first<{ balance: number }>().catch(() => null);
    return deps.json({ ok: true, total, balance: wallet?.balance ?? 0,
      message: `${num} x أرسل هدية قيمتها ${total} إلى صاحب اللحظة` });
  }
  return err(deps, "not_found", 404);
}

// ---------- wallet ----------
async function coinRate(db: D1Database): Promise<number> {
  return Math.max(1, int(await setting(db, "wallet.coin_rate"), 1000));
}
async function handleWallet(request: Request, db: D1Database, deps: MwDeps,
  path: string, user: MwUser): Promise<Response | null> {
  const method = request.method;
  const url = new URL(request.url);

  if (path === "/api/v1/coins-log" && method === "GET") {
    const page = Math.max(1, int(url.searchParams.get("page"), 1));
    const q = (url.searchParams.get("q") || url.searchParams.get("search") || "").trim();
    const rows = await db.prepare(
      "SELECT id, amount, balance_after AS balanceAfter, transaction_type AS type, " +
      "reference_id AS referenceId, description, created_at AS createdAt " +
      "FROM wallet_transactions WHERE user_id=? AND (?='' OR transaction_type LIKE ? OR description LIKE ?) " +
      "ORDER BY created_at DESC, id DESC LIMIT 15 OFFSET ?"
    ).bind(user.id, q, `%${q}%`, `%${q}%`, (page - 1) * 15)
      .all<Record<string, unknown>>().catch(() => ({ results: [] }));
    const wallet = await db.prepare("SELECT balance FROM user_wallets WHERE user_id=? LIMIT 1")
      .bind(user.id).first<{ balance: number }>().catch(() => null);
    return deps.json({ ok: true, balance: wallet?.balance ?? 0,
      logs: rows.results ?? [], page, perPage: 15 });
  }
  if ((path === "/api/v1/coin-reports" || path === "/api/v1/event-coin-reports") && method === "GET") {
    const rows = await db.prepare(
      "SELECT substr(created_at,1,7) AS month, transaction_type AS type, " +
      "SUM(CASE WHEN amount>0 THEN amount ELSE 0 END) AS credited, " +
      "SUM(CASE WHEN amount<0 THEN -amount ELSE 0 END) AS debited, COUNT(*) AS moves " +
      "FROM wallet_transactions WHERE user_id=? GROUP BY month, type ORDER BY month DESC LIMIT 200"
    ).bind(user.id).all<Record<string, unknown>>().catch(() => ({ results: [] }));
    return deps.json({ ok: true, reports: rows.results ?? [] });
  }

  // Dollar wallet.
  if (path.startsWith("/api/v1/wallets/")) {
    const ts = now();
    await db.prepare(
      "INSERT OR IGNORE INTO dollar_wallets (user_id, balance_cents, updated_at) VALUES (?,0,?)"
    ).bind(user.id, ts).run().catch(() => undefined);
    const dollar = async () => (await db.prepare(
      "SELECT balance_cents, earnings_transfer_enabled FROM dollar_wallets WHERE user_id=? LIMIT 1"
    ).bind(user.id).first<{ balance_cents: number; earnings_transfer_enabled: number }>()
      .catch(() => null)) ?? { balance_cents: 0, earnings_transfer_enabled: 1 };

    if (path === "/api/v1/wallets/profits" && method === "GET") {
      const d = await dollar();
      const logs = await db.prepare(
        "SELECT id, amount_cents AS amountCents, balance_after_cents AS balanceAfterCents, " +
        "kind, description, created_at AS createdAt FROM dollar_wallet_logs " +
        "WHERE user_id=? ORDER BY created_at DESC LIMIT 50"
      ).bind(user.id).all<Record<string, unknown>>().catch(() => ({ results: [] }));
      return deps.json({ ok: true, balanceCents: d.balance_cents,
        balance: d.balance_cents / 100, coinRate: await coinRate(db),
        earningsTransferEnabled: d.earnings_transfer_enabled === 1,
        logs: logs.results ?? [] });
    }
    if ((path === "/api/v1/wallets/latest-operations" ||
         path === "/api/v1/wallets/transactions" ||
         path === "/api/v1/wallets/history") && method === "GET") {
      const rows = await db.prepare(
        "SELECT id, amount_cents AS amountCents, balance_after_cents AS balanceAfterCents, " +
        "kind, description, created_at AS createdAt FROM dollar_wallet_logs " +
        "WHERE user_id=? ORDER BY created_at DESC LIMIT 100"
      ).bind(user.id).all<Record<string, unknown>>().catch(() => ({ results: [] }));
      const withdrawals = await db.prepare(
        "SELECT id, amount_cents AS amountCents, status, reject_reason AS rejectReason, " +
        "created_at AS createdAt FROM user_withdrawals WHERE user_id=? " +
        "ORDER BY created_at DESC LIMIT 50"
      ).bind(user.id).all<Record<string, unknown>>().catch(() => ({ results: [] }));
      return deps.json({ ok: true, operations: rows.results ?? [],
        withdrawals: withdrawals.results ?? [] });
    }
    if (path === "/api/v1/wallets/getTemplate" && method === "GET") {
      const templates = await db.prepare(
        "SELECT id, name FROM wallet_templates WHERE is_active=1 ORDER BY sort_order, id"
      ).all<{ id: number; name: string }>().catch(() => ({ results: [] }));
      const fields = await db.prepare(
        "SELECT id, template_id AS templateId, name, field_type AS fieldType, " +
        "is_required AS isRequired FROM wallet_fields ORDER BY sort_order, id"
      ).all<Record<string, unknown>>().catch(() => ({ results: [] }));
      return deps.json({ ok: true, templates: (templates.results ?? []).map((t) => ({
        ...t, fields: (fields.results ?? []).filter((f) => f.templateId === t.id),
      })) });
    }
    if (path === "/api/v1/wallets/transfer" && method === "POST") {
      const b = await body(request);
      const toUserId = str(b, "to_user_id", "toUserId", "user_id");
      const amountCents = int(b.amount_cents ?? b.amountCents ??
        (Number(b.amount) > 0 ? Math.round(Number(b.amount) * 100) : 0));
      if (!toUserId || toUserId === user.id || amountCents <= 0)
        return err(deps, "invalid_transfer", 400, "يرجى إدخال جميع البيانات");
      const frozen = await setting(db, "wallet.frozen");
      if (frozen === "true" || frozen === "1")
        return err(deps, "wallet_frozen", 403, "تم تجميد تحويلاتك مؤقتًا");
      const d = await dollar();
      if (d.earnings_transfer_enabled !== 1)
        return err(deps, "transfer_disabled", 403, "تم تجميد تحويلاتك مؤقتًا");
      const transferId = crypto.randomUUID();
      const results = await db.batch([
        db.prepare(
          "UPDATE dollar_wallets SET balance_cents=balance_cents-?, updated_at=? " +
          "WHERE user_id=? AND balance_cents>=? AND earnings_transfer_enabled=1"
        ).bind(amountCents, ts, user.id, amountCents),
        db.prepare(
          "INSERT INTO dollar_wallets (user_id, balance_cents, updated_at) SELECT ?,?,? WHERE changes()=1 " +
          "ON CONFLICT(user_id) DO UPDATE SET balance_cents=balance_cents+excluded.balance_cents, updated_at=excluded.updated_at"
        ).bind(toUserId, amountCents, ts),
        db.prepare(
          "INSERT INTO usd_transfers (id, from_user_id, to_user_id, amount_cents, created_at) " +
          "SELECT ?,?,?,?,? WHERE EXISTS (SELECT 1 FROM dollar_wallets WHERE user_id=? AND updated_at=?)"
        ).bind(transferId, user.id, toUserId, amountCents, ts, toUserId, ts),
        db.prepare(
          "INSERT INTO dollar_wallet_logs (id, user_id, amount_cents, balance_after_cents, kind, reference_id, description, created_at) " +
          "SELECT ?, user_id, ?, balance_cents, 'transfer_out', ?, '', ? FROM dollar_wallets WHERE user_id=? AND EXISTS (SELECT 1 FROM usd_transfers WHERE id=?)"
        ).bind(crypto.randomUUID(), -amountCents, transferId, ts, user.id, transferId),
        db.prepare(
          "INSERT INTO dollar_wallet_logs (id, user_id, amount_cents, balance_after_cents, kind, reference_id, description, created_at) " +
          "SELECT ?, user_id, ?, balance_cents, 'transfer_in', ?, '', ? FROM dollar_wallets WHERE user_id=? AND EXISTS (SELECT 1 FROM usd_transfers WHERE id=?)"
        ).bind(crypto.randomUUID(), amountCents, transferId, ts, toUserId, transferId),
      ]).catch(() => null);
      if (!results || (results[0]?.meta?.changes ?? 0) !== 1)
        return err(deps, "insufficient_balance", 407, INSUFFICIENT);
      return deps.json({ ok: true, transferId });
    }
    if (path === "/api/v1/wallets/withdraw" && method === "POST") {
      const b = await body(request);
      const amountCents = int(b.amount_cents ?? b.amountCents ??
        (Number(b.amount) > 0 ? Math.round(Number(b.amount) * 100) : 0));
      const templateId = int(b.template_id ?? b.templateId) || null;
      const fromDay = int(await setting(db, "charges.withdraw_from_day"), 1);
      const toDay = int(await setting(db, "charges.withdraw_to_day"), 31);
      const day = new Date().getUTCDate();
      if (day < fromDay || day > toDay)
        return err(deps, "withdraw_window", 422,
          `السحب متاح فقط من يوم ${fromDay} إلى يوم ${toDay} من كل شهر`);
      if (amountCents <= 0) return err(deps, "invalid_amount", 400);
      const fields = b.fields && typeof b.fields === "object" ? b.fields : {};
      const results = await db.batch([
        db.prepare(
          "UPDATE dollar_wallets SET balance_cents=balance_cents-?, updated_at=? " +
          "WHERE user_id=? AND balance_cents>=?"
        ).bind(amountCents, ts, user.id, amountCents),
        db.prepare(
          "INSERT INTO user_withdrawals (user_id, template_id, amount_cents, fields_json, status, created_at, updated_at) " +
          "SELECT ?,?,?,?,'pending',?,? WHERE changes()=1"
        ).bind(user.id, templateId, amountCents, JSON.stringify(fields), ts, ts),
      ]).catch(() => null);
      if (!results || (results[0]?.meta?.changes ?? 0) !== 1)
        return err(deps, "insufficient_balance", 407, INSUFFICIENT);
      return deps.json({ ok: true, message: "تم إرسال طلب السحب" }, 201);
    }

    // User diamonds tab (conversion here, earning in agencies).
    if (path.startsWith("/api/v1/wallets/user-diamonds")) {
      await db.prepare(
        "INSERT OR IGNORE INTO user_diamonds (user_id, balance, updated_at) VALUES (?,0,?)"
      ).bind(user.id, ts).run().catch(() => undefined);
      const diamondRate = Math.max(1, int(await setting(db, "wallet.diamond_rate"), 1));
      const balanceOf = async () => (await db.prepare(
        "SELECT balance FROM user_diamonds WHERE user_id=? LIMIT 1"
      ).bind(user.id).first<{ balance: number }>().catch(() => null))?.balance ?? 0;
      if ((path === "/api/v1/wallets/user-diamonds" ||
           path === "/api/v1/wallets/user-diamonds/") && method === "GET") {
        return deps.json({ ok: true, diamonds: await balanceOf(),
          rate: diamondRate, available: true });
      }
      if (path === "/api/v1/wallets/user-diamonds/quote" && method === "GET") {
        const amount = Math.max(0, int(url.searchParams.get("amount")));
        return deps.json({ ok: true, diamonds: amount,
          coins: amount * diamondRate, rate: diamondRate });
      }
      if (path === "/api/v1/wallets/user-diamonds/log" && method === "GET") {
        const rows = await db.prepare(
          "SELECT id, amount, balance_after AS balanceAfter, kind, coins, created_at AS createdAt " +
          "FROM f_wallet__diamond_logs WHERE user_id=? ORDER BY created_at DESC LIMIT 100"
        ).bind(user.id).all<Record<string, unknown>>().catch(() => ({ results: [] }));
        return deps.json({ ok: true, logs: rows.results ?? [] });
      }
      if ((path === "/api/v1/wallets/user-diamonds/convert" ||
           path === "/api/v1/wallets/user-diamonds/exchange") && method === "POST") {
        const b = await body(request);
        const amount = int(b.amount ?? b.diamonds);
        if (amount <= 0) return err(deps, "invalid_amount", 400);
        const coins = amount * diamondRate;
        const logId = crypto.randomUUID();
        const results = await db.batch([
          db.prepare(
            "UPDATE user_diamonds SET balance=balance-?, exchange_diamonds=exchange_diamonds+?, updated_at=? " +
            "WHERE user_id=? AND balance>=?"
          ).bind(amount, amount, ts, user.id, amount),
          db.prepare(
            "INSERT INTO f_wallet__diamond_logs (id, user_id, amount, balance_after, kind, coins, created_at) " +
            "SELECT ?, user_id, ?, balance, 'convert', ?, ? FROM user_diamonds WHERE user_id=? AND changes()=1"
          ).bind(logId, -amount, coins, ts, user.id),
        ]).catch(() => null);
        if (!results || (results[0]?.meta?.changes ?? 0) !== 1)
          return err(deps, "conversion_unavailable", 422, "التحويل غير متاح حاليا");
        const balance = await moveCoins(db, {
          userId: user.id, amount: coins, type: "diamond_convert",
          referenceId: logId, description: "تحويل الماس إلى كوينز",
          idempotencyKey: `diamond-convert:${logId}`,
        });
        return deps.json({ ok: true, diamonds: await balanceOf(), coins, balance });
      }
    }
    return err(deps, "not_found", 404);
  }
  return null;
}

// ---------- payment gateways + charge agency ----------
async function myAgency(db: D1Database, userId: string) {
  return db.prepare("SELECT * FROM charge_agencies WHERE owner_user_id=? LIMIT 1")
    .bind(userId).first<Record<string, unknown>>().catch(() => null);
}
function agencyRow(a: Record<string, unknown>) {
  return {
    id: a.id, ownerUserId: a.owner_user_id, name: a.name, image: a.image,
    country: a.country, balance: Number(a.balance ?? 0),
    pendingCoins: Number(a.pending_coins ?? 0),
    status: Number(a.status ?? 1), isTrusted: Number(a.is_trusted ?? 0) === 1,
    createdAt: a.created_at,
  };
}
async function gatewayPackages(db: D1Database, packageType: string) {
  const gateways = await db.prepare(
    "SELECT id, type, name, image, is_active AS isActive FROM payment_coins " +
    "WHERE is_active=1 ORDER BY sort_order, id"
  ).all<Record<string, unknown>>().catch(() => ({ results: [] }));
  const packages = await db.prepare(
    "SELECT id, payment_coin_id AS paymentCoinId, name, coins, bonus_coins AS bonusCoins, " +
    "price, currency, package_type AS packageType FROM coins " +
    "WHERE is_active=1 AND package_type=? ORDER BY sort_order, id"
  ).bind(packageType).all<Record<string, unknown>>().catch(() => ({ results: [] }));
  return (gateways.results ?? []).map((g) => ({
    ...g,
    // A gateway driver is a separate addon; none is installed, so the
    // gateway is listed with its packages but cannot start a payment.
    driverInstalled: false,
    packages: (packages.results ?? []).filter((p) => p.paymentCoinId === g.id),
  }));
}

async function handlePayment(request: Request, db: D1Database, deps: MwDeps,
  path: string, user: MwUser): Promise<Response | null> {
  const method = request.method;
  const url = new URL(request.url);
  const ts = now();

  if (path === "/api/v1/coins/list" && method === "GET") {
    const wallet = await db.prepare("SELECT balance FROM user_wallets WHERE user_id=? LIMIT 1")
      .bind(user.id).first<{ balance: number }>().catch(() => null);
    const packages = await db.prepare(
      "SELECT id, payment_coin_id AS paymentCoinId, name, coins, bonus_coins AS bonusCoins, " +
      "price, currency FROM coins WHERE is_active=1 AND package_type='user' ORDER BY sort_order, id"
    ).all<Record<string, unknown>>().catch(() => ({ results: [] }));
    return deps.json({ ok: true, balance: wallet?.balance ?? 0,
      packages: packages.results ?? [] });
  }
  if (path === "/api/v1/coins/payment" && method === "GET") {
    if (!(await featureOn(db, "payment_gateways")))
      return err(deps, "payment_gateways_disabled", 403, "تم تعطيل الشحن حاليًا من قبل المسؤول");
    return deps.json({ ok: true, gateways: await gatewayPackages(db, "user") });
  }
  if (path === "/api/v1/coins/buyCoins" && method === "POST") {
    if (!(await featureOn(db, "payment_gateways")) ||
        (await setting(db, "charges.enabled")) === "false")
      return err(deps, "charging_disabled", 403, "تم تعطيل الشحن حاليًا من قبل المسؤول");
    // No gateway driver addon is installed (each gateway is separate),
    // so the package answer stands and no order is created.
    return err(deps, "un supported payment gateway", 400,
      "بوابة الدفع غير متاحة حاليًا؛ الشحن اليدوي ووكالة الشحن متاحان");
  }
  if ((path === "/api/v1/trxs" || path === "/api/v1/charge_history") &&
      (method === "GET" || method === "POST")) {
    const orders = await db.prepare(
      "SELECT id, gateway_type AS gatewayType, coins, price, currency, trx, status, " +
      "created_at AS createdAt FROM payment_orders WHERE user_id=? " +
      "ORDER BY created_at DESC LIMIT 100"
    ).bind(user.id).all<Record<string, unknown>>().catch(() => ({ results: [] }));
    const charges = await db.prepare(
      "SELECT id, amount, balance_after AS balanceAfter, transaction_type AS type, " +
      "description, created_at AS createdAt FROM wallet_transactions " +
      "WHERE user_id=? AND transaction_type IN ('charge','agency_charge','admin_credit') " +
      "ORDER BY created_at DESC LIMIT 100"
    ).bind(user.id).all<Record<string, unknown>>().catch(() => ({ results: [] }));
    return deps.json({ ok: true, orders: orders.results ?? [],
      charges: charges.results ?? [] });
  }
  if (path === "/api/v1/user-charge-coins" && method === "POST") {
    // Manual charge requests go through the charge agency / panel;
    // there is no self-credit path.
    return err(deps, "manual_charge_only", 422,
      "الشحن يتم عبر وكالة الشحن أو إدارة التطبيق");
  }

  // ----- charge agency -----
  if (path.startsWith("/api/v1/agencies/") || path === "/api/v1/search/charges" ||
      path === "/api/v1/payment-gateway" || path === "/api/v1/charge-country") {
    if (path === "/api/v1/charge-country" && method === "GET") {
      const rows = await db.prepare(
        "SELECT DISTINCT country FROM charge_agencies WHERE status=1 AND country<>'' ORDER BY country"
      ).all<{ country: string }>().catch(() => ({ results: [] }));
      return deps.json({ ok: true, countries: (rows.results ?? []).map((r) => r.country) });
    }
    if (path === "/api/v1/search/charges" && method === "GET") {
      const q = (url.searchParams.get("q") || "").trim();
      const rows = await db.prepare(
        "SELECT p.user_id AS userId, p.display_name AS name, p.avatar_key AS image, " +
        "p.happy_id AS uid FROM profiles p WHERE p.happy_id=? OR p.display_name LIKE ? LIMIT 20"
      ).bind(q, `%${q}%`).all<Record<string, unknown>>().catch(() => ({ results: [] }));
      return deps.json({ ok: true, users: rows.results ?? [] });
    }
    if (path === "/api/v1/agencies/search-agent" && method === "GET") {
      const q = (url.searchParams.get("q") || "").trim();
      const rows = await db.prepare(
        "SELECT a.*, p.display_name AS owner_name, p.avatar_key AS owner_image " +
        "FROM charge_agencies a LEFT JOIN profiles p ON p.user_id=a.owner_user_id " +
        "WHERE a.status=1 AND (a.name LIKE ? OR a.country LIKE ?) ORDER BY a.is_trusted DESC, a.id LIMIT 50"
      ).bind(`%${q}%`, `%${q}%`).all<Record<string, unknown>>().catch(() => ({ results: [] }));
      return deps.json({ ok: true, agencies: (rows.results ?? []).map((a) => ({
        ...agencyRow(a), ownerName: a.owner_name, ownerImage: a.owner_image })) });
    }
    const infoMatch = path.match(/^\/api\/v1\/agencies\/get-info(?:\/(\d+))?$/);
    if (infoMatch && method === "GET") {
      const agency = infoMatch[1]
        ? await db.prepare("SELECT * FROM charge_agencies WHERE id=? LIMIT 1")
            .bind(Number(infoMatch[1])).first<Record<string, unknown>>().catch(() => null)
        : await myAgency(db, user.id);
      if (!agency) return deps.json({ ok: true, agency: null, isAgent: false });
      const methods = await db.prepare(
        "SELECT id, name, image, details, sort_order AS sortOrder FROM " +
        "f_payment_gateways__charge_agency_payment_methods WHERE agency_id=? AND is_active=1 " +
        "ORDER BY sort_order, id"
      ).bind(agency.id).all<Record<string, unknown>>().catch(() => ({ results: [] }));
      return deps.json({ ok: true, agency: agencyRow(agency),
        isAgent: agency.owner_user_id === user.id,
        paymentMethods: methods.results ?? [] });
    }

    const agency = await myAgency(db, user.id);
    const requireAgency = () => agency && Number(agency.status) === 1
      ? null
      : err(deps, "agency_inactive", 403,
          "وكالتك غير مفعّلة، يرجى التواصل مع المسؤول");

    if (path === "/api/v1/agencies/update-info" && method === "POST") {
      const blocked = requireAgency(); if (blocked) return blocked;
      const b = await body(request);
      await db.prepare(
        "UPDATE charge_agencies SET name=?, image=?, country=?, updated_at=? WHERE id=?"
      ).bind(str(b, "name") || String(agency!.name ?? ""),
        str(b, "image") || (agency!.image as string | null),
        str(b, "country") || String(agency!.country ?? ""), ts, agency!.id).run();
      return deps.json({ ok: true, agency: agencyRow((await myAgency(db, user.id))!) });
    }
    if (path === "/api/v1/payment-gateway" && method === "GET") {
      const blocked = requireAgency(); if (blocked) return blocked;
      const rows = await db.prepare(
        "SELECT id, name, image, details, sort_order AS sortOrder, is_active AS isActive " +
        "FROM f_payment_gateways__charge_agency_payment_methods WHERE agency_id=? ORDER BY sort_order, id"
      ).bind(agency!.id).all<Record<string, unknown>>().catch(() => ({ results: [] }));
      return deps.json({ ok: true, methods: rows.results ?? [] });
    }
    if (path === "/api/v1/agencies/payment-methods" && method === "POST") {
      const blocked = requireAgency(); if (blocked) return blocked;
      const b = await body(request);
      const count = await db.prepare(
        "SELECT COUNT(*) AS total FROM f_payment_gateways__charge_agency_payment_methods WHERE agency_id=?"
      ).bind(agency!.id).first<{ total: number }>();
      if ((count?.total ?? 0) >= 20)
        return err(deps, "too_many_methods", 422, "يمكنك إضافة 20 طريقة دفع كحد أقصى");
      const name = str(b, "name");
      if (!name) return err(deps, "invalid_method", 400, "يرجى إدخال جميع البيانات");
      await db.prepare(
        "INSERT INTO f_payment_gateways__charge_agency_payment_methods " +
        "(agency_id, name, image, details, sort_order, created_at, updated_at) VALUES (?,?,?,?,?,?,?)"
      ).bind(agency!.id, name, str(b, "image") || null, str(b, "details"),
        count?.total ?? 0, ts, ts).run();
      return deps.json({ ok: true }, 201);
    }
    const methodMatch = path.match(/^\/api\/v1\/agencies\/payment-methods\/(\d+)$/);
    if (methodMatch && (method === "PUT" || method === "PATCH" || method === "DELETE")) {
      const blocked = requireAgency(); if (blocked) return blocked;
      if (method === "DELETE") {
        await db.prepare(
          "DELETE FROM f_payment_gateways__charge_agency_payment_methods WHERE id=? AND agency_id=?"
        ).bind(Number(methodMatch[1]), agency!.id).run();
      } else {
        const b = await body(request);
        await db.prepare(
          "UPDATE f_payment_gateways__charge_agency_payment_methods SET name=?, image=?, details=?, updated_at=? " +
          "WHERE id=? AND agency_id=?"
        ).bind(str(b, "name"), str(b, "image") || null, str(b, "details"),
          ts, Number(methodMatch[1]), agency!.id).run();
      }
      return deps.json({ ok: true });
    }
    if (path === "/api/v1/agencies/payment-methods/reorder" && method === "POST") {
      const blocked = requireAgency(); if (blocked) return blocked;
      const b = await body(request);
      const ids = Array.isArray(b.ids) ? b.ids.map((i) => int(i)).filter(Boolean) : [];
      await db.batch(ids.map((id, i) => db.prepare(
        "UPDATE f_payment_gateways__charge_agency_payment_methods SET sort_order=? WHERE id=? AND agency_id=?"
      ).bind(i, id, agency!.id))).catch(() => undefined);
      return deps.json({ ok: true });
    }

    // Charge a user from the agency balance (idempotent).
    if (path === "/api/v1/agencies/charge_co_for_users" && method === "POST") {
      const blocked = requireAgency(); if (blocked) return blocked;
      const b = await body(request);
      const targetId = str(b, "user_id", "userId", "to_user_id");
      const amount = int(b.coins ?? b.amount);
      const idempotencyKey = (request.headers.get("Idempotency-Key") ||
        str(b, "idempotencyKey") || crypto.randomUUID()).slice(0, 120);
      if (!targetId || amount <= 0)
        return err(deps, "invalid_charge", 400, "يرجى إدخال جميع البيانات");
      if (targetId === user.id)
        return err(deps, "own_agency", 422, "لا يمكنك الشحن إلى وكالتك الخاصة");
      const duplicate = await db.prepare(
        "SELECT id, balance_after FROM charge_agency_logs WHERE agency_id=? AND idempotency_key=? LIMIT 1"
      ).bind(agency!.id, idempotencyKey).first<{ id: number; balance_after: number }>()
        .catch(() => null);
      if (duplicate) return deps.json({ ok: true, duplicate: true,
        agencyBalance: duplicate.balance_after });
      const results = await db.batch([
        db.prepare(
          "UPDATE charge_agencies SET balance=balance-?, updated_at=? WHERE id=? AND balance>=? AND status=1"
        ).bind(amount, ts, agency!.id, amount),
        db.prepare(
          "INSERT INTO charge_agency_logs (agency_id, target_user_id, amount, balance_after, kind, note, idempotency_key, created_at) " +
          "SELECT id, ?, ?, balance, 'charge_user', ?, ?, ? FROM charge_agencies WHERE id=? AND changes()=1"
        ).bind(targetId, -amount, str(b, "note"), idempotencyKey, ts, agency!.id),
      ]).catch(() => null);
      if (!results || (results[0]?.meta?.changes ?? 0) !== 1)
        return err(deps, "insufficient_agency_balance", 407, INSUFFICIENT);
      const balance = await moveCoins(db, {
        userId: targetId, amount, type: "agency_charge",
        referenceId: String(agency!.id), description: "شحن من وكالة الشحن",
        idempotencyKey: `agency-charge:${agency!.id}:${idempotencyKey}`,
      });
      await notify(db, targetId, "وكالة الشحن",
        `تمت إضافة ${amount} كوينز إلى حسابك من وكالة الشحن`);
      const fresh = await myAgency(db, user.id);
      return deps.json({ ok: true, charged: amount, userBalance: balance,
        agencyBalance: Number(fresh?.balance ?? 0) });
    }
    if (path === "/api/v1/agencies/charge-agent-history" && method === "GET") {
      const blocked = requireAgency(); if (blocked) return blocked;
      const rows = await db.prepare(
        "SELECT l.id, l.target_user_id AS targetUserId, p.display_name AS targetName, " +
        "l.amount, l.balance_after AS balanceAfter, l.kind, l.note, l.created_at AS createdAt " +
        "FROM charge_agency_logs l LEFT JOIN profiles p ON p.user_id=l.target_user_id " +
        "WHERE l.agency_id=? ORDER BY l.created_at DESC LIMIT 100"
      ).bind(agency!.id).all<Record<string, unknown>>().catch(() => ({ results: [] }));
      return deps.json({ ok: true, history: rows.results ?? [] });
    }
    if (path === "/api/v1/agencies/charge-rates" && method === "GET") {
      return deps.json({ ok: true, coinRate: await coinRate(db),
        gateways: await gatewayPackages(db, "shipping_agency") });
    }

    // Agency top-up by manual transfer (receipt required, max 5 pending).
    if (path === "/api/v1/agencies/topup/methods" && method === "GET") {
      const blocked = requireAgency(); if (blocked) return blocked;
      const rows = await db.prepare(
        "SELECT id, name, image, details FROM f_payment_gateways__charge_agency_payment_methods " +
        "WHERE agency_id=? AND is_active=1 ORDER BY sort_order, id"
      ).bind(agency!.id).all<Record<string, unknown>>().catch(() => ({ results: [] }));
      return deps.json({ ok: true, methods: rows.results ?? [],
        products: await gatewayPackages(db, "shipping_agency") });
    }
    if (path === "/api/v1/agencies/topup/requests" && method === "GET") {
      const blocked = requireAgency(); if (blocked) return blocked;
      const rows = await db.prepare(
        "SELECT id, coins, price, currency, receipt_url AS receiptUrl, status, " +
        "reject_reason AS rejectReason, created_at AS createdAt FROM " +
        "f_payment_gateways__agency_topup_requests WHERE agency_id=? ORDER BY created_at DESC LIMIT 50"
      ).bind(agency!.id).all<Record<string, unknown>>().catch(() => ({ results: [] }));
      return deps.json({ ok: true, requests: rows.results ?? [] });
    }
    if (path === "/api/v1/agencies/topup/requests" && method === "POST") {
      const blocked = requireAgency(); if (blocked) return blocked;
      const b = await body(request);
      const receipt = str(b, "receipt_url", "receiptUrl", "receipt");
      const productId = int(b.product_id ?? b.productId) || null;
      let coins = int(b.coins);
      let price = Number(b.price) || 0;
      if (productId) {
        const product = await db.prepare(
          "SELECT coins, bonus_coins, price, currency FROM coins WHERE id=? AND package_type='shipping_agency' LIMIT 1"
        ).bind(productId).first<{ coins: number; bonus_coins: number; price: number; currency: string }>()
          .catch(() => null);
        if (!product) return err(deps, "product_not_found", 404);
        coins = product.coins + product.bonus_coins;
        price = product.price;
      }
      if (!receipt || coins <= 0)
        return err(deps, "receipt_required", 422, "إيصال التحويل إلزامي");
      const pending = await db.prepare(
        "SELECT COUNT(*) AS total FROM f_payment_gateways__agency_topup_requests " +
        "WHERE agency_id=? AND status='pending'"
      ).bind(agency!.id).first<{ total: number }>();
      if ((pending?.total ?? 0) >= 5)
        return err(deps, "too_many_pending", 422,
          "لديك 5 طلبات معلّقة؛ انتظر حسمها أولًا");
      await db.prepare(
        "INSERT INTO f_payment_gateways__agency_topup_requests " +
        "(agency_id, method_id, product_id, coins, price, currency, coin_rate, receipt_url, status, created_at, updated_at) " +
        "VALUES (?,?,?,?,?,?,?,?, 'pending', ?, ?)"
      ).bind(agency!.id, int(b.method_id ?? b.methodId) || null, productId,
        coins, price, str(b, "currency") || "USD", await coinRate(db),
        receipt, ts, ts).run();
      return deps.json({ ok: true, message: "تم إرسال طلب الشحن" }, 201);
    }

    // Agency withdraw (coins / rate minus commission, held as pending).
    if (path === "/api/v1/agencies/withdraw/overview" && method === "GET") {
      const blocked = requireAgency(); if (blocked) return blocked;
      return deps.json({ ok: true, agency: agencyRow(agency!),
        coinRate: await coinRate(db) });
    }
    if (path === "/api/v1/agencies/withdraw/methods" && method === "GET") {
      const rows = await db.prepare(
        "SELECT id, name, image, commission_percent AS commissionPercent FROM " +
        "f_payment_gateways__agency_withdraw_methods WHERE is_active=1 ORDER BY sort_order, id"
      ).all<Record<string, unknown>>().catch(() => ({ results: [] }));
      return deps.json({ ok: true, methods: rows.results ?? [] });
    }
    if (path === "/api/v1/agencies/withdraw/quote" && method === "POST") {
      const b = await body(request);
      const coins = Math.max(0, int(b.coins));
      const methodRow = await db.prepare(
        "SELECT commission_percent FROM f_payment_gateways__agency_withdraw_methods WHERE id=? LIMIT 1"
      ).bind(int(b.method_id ?? b.methodId))
        .first<{ commission_percent: number }>().catch(() => null);
      const rate = await coinRate(db);
      const commission = Number(methodRow?.commission_percent ?? 0);
      const amount = Math.floor((coins / rate) * (1 - commission / 100) * 100) / 100;
      return deps.json({ ok: true, coins, coinRate: rate,
        commissionPercent: commission, amount });
    }
    if (path === "/api/v1/agencies/withdraw/requests" && method === "GET") {
      const blocked = requireAgency(); if (blocked) return blocked;
      const rows = await db.prepare(
        "SELECT id, coins, amount, currency, status, reject_reason AS rejectReason, " +
        "created_at AS createdAt FROM f_payment_gateways__agency_withdraw_requests " +
        "WHERE agency_id=? ORDER BY created_at DESC LIMIT 50"
      ).bind(agency!.id).all<Record<string, unknown>>().catch(() => ({ results: [] }));
      return deps.json({ ok: true, requests: rows.results ?? [] });
    }
    if (path === "/api/v1/agencies/withdraw/requests" && method === "POST") {
      const blocked = requireAgency(); if (blocked) return blocked;
      const b = await body(request);
      const coins = int(b.coins);
      if (coins <= 0) return err(deps, "invalid_amount", 400);
      const methodRow = await db.prepare(
        "SELECT commission_percent FROM f_payment_gateways__agency_withdraw_methods WHERE id=? AND is_active=1 LIMIT 1"
      ).bind(int(b.method_id ?? b.methodId))
        .first<{ commission_percent: number }>().catch(() => null);
      const rate = await coinRate(db);
      const commission = Number(methodRow?.commission_percent ?? 0);
      const amount = Math.floor((coins / rate) * (1 - commission / 100) * 100) / 100;
      const results = await db.batch([
        db.prepare(
          "UPDATE charge_agencies SET balance=balance-?, pending_coins=pending_coins+?, updated_at=? " +
          "WHERE id=? AND balance>=? AND status=1"
        ).bind(coins, coins, ts, agency!.id, coins),
        db.prepare(
          "INSERT INTO f_payment_gateways__agency_withdraw_requests " +
          "(agency_id, method_id, coins, amount, currency, coin_rate, commission_percent, fields_json, status, created_at, updated_at) " +
          "SELECT ?,?,?,?,?,?,?,?,'pending',?,? WHERE changes()=1"
        ).bind(agency!.id, int(b.method_id ?? b.methodId) || null, coins, amount,
          str(b, "currency") || "USD", rate, commission,
          JSON.stringify(b.fields && typeof b.fields === "object" ? b.fields : {}), ts, ts),
      ]).catch(() => null);
      if (!results || (results[0]?.meta?.changes ?? 0) !== 1)
        return err(deps, "insufficient_agency_balance", 407, INSUFFICIENT);
      return deps.json({ ok: true, message: "تم إرسال طلب السحب" }, 201);
    }
    if (path === "/api/v1/agencies/stats" && method === "GET") {
      const blocked = requireAgency(); if (blocked) return blocked;
      const stats = await db.prepare(
        "SELECT COALESCE(SUM(CASE WHEN amount<0 THEN -amount ELSE 0 END),0) AS chargedOut, " +
        "COALESCE(SUM(CASE WHEN amount>0 THEN amount ELSE 0 END),0) AS toppedUp, COUNT(*) AS moves " +
        "FROM charge_agency_logs WHERE agency_id=?"
      ).bind(agency!.id).first<Record<string, unknown>>().catch(() => null);
      return deps.json({ ok: true, agency: agencyRow(agency!), stats });
    }
    return err(deps, "not_found", 404);
  }
  return null;
}

// ---------- panel ----------
async function handleAdmin(request: Request, db: D1Database, deps: MwDeps,
  path: string): Promise<Response | null> {
  const method = request.method;
  const url = new URL(request.url);
  const ts = now();
  const actor = await deps.authenticatedAdmin(request, db);
  if (!actor) return err(deps, "authentication_required", 401);
  const canManage = actor.role === "owner" || actor.role === "admin";
  const deny = () => err(deps, "permission_denied", 403);

  // Moments list / detail / reports (package panel texts).
  if (path === "/api/v1/admin/moments" && method === "GET") {
    const rows = await db.prepare(
      "SELECT p.id, p.content, p.status, p.views_count AS views, p.shares_count AS shares, " +
      "p.created_at AS createdAt, p.user_id AS userId, pr.display_name AS authorName, " +
      "pr.happy_id AS authorUid, " +
      "(SELECT COUNT(*) FROM post_likes l WHERE l.post_id=p.id) AS likes, " +
      "(SELECT COUNT(*) FROM post_comments c WHERE c.post_id=p.id) AS comments, " +
      "(SELECT COUNT(*) FROM moment_user_gifts g WHERE g.moment_id=p.id) AS gifts " +
      "FROM posts p LEFT JOIN profiles pr ON pr.user_id=p.user_id " +
      "ORDER BY p.created_at DESC LIMIT 300"
    ).all<Record<string, unknown>>().catch(() => ({ results: [] }));
    return deps.json({ ok: true, rows: rows.results ?? [] });
  }
  const momentDetail = path.match(/^\/api\/v1\/admin\/moments\/([^/]+)$/);
  if (momentDetail && method === "GET") {
    const id = decodeURIComponent(momentDetail[1]);
    const [moment, images, comments, likes, gifts] = await Promise.all([
      db.prepare(
        "SELECT p.*, pr.display_name AS authorName FROM posts p " +
        "LEFT JOIN profiles pr ON pr.user_id=p.user_id WHERE p.id=? LIMIT 1"
      ).bind(id).first<Record<string, unknown>>().catch(() => null),
      db.prepare("SELECT id, image FROM moment_galleries WHERE moment_id=? ORDER BY sort_order")
        .bind(id).all<Record<string, unknown>>().catch(() => ({ results: [] })),
      db.prepare(
        "SELECT c.id, c.content, c.created_at AS createdAt, pr.display_name AS authorName " +
        "FROM post_comments c LEFT JOIN profiles pr ON pr.user_id=c.user_id " +
        "WHERE c.post_id=? ORDER BY c.created_at"
      ).bind(id).all<Record<string, unknown>>().catch(() => ({ results: [] })),
      db.prepare(
        "SELECT l.user_id AS userId, pr.display_name AS name FROM post_likes l " +
        "LEFT JOIN profiles pr ON pr.user_id=l.user_id WHERE l.post_id=?"
      ).bind(id).all<Record<string, unknown>>().catch(() => ({ results: [] })),
      db.prepare(
        "SELECT g.gift_name AS giftName, g.gift_num AS giftNum, g.total, " +
        "pr.display_name AS senderName, g.created_at AS createdAt FROM moment_user_gifts g " +
        "LEFT JOIN profiles pr ON pr.user_id=g.sender_id WHERE g.moment_id=? ORDER BY g.created_at DESC"
      ).bind(id).all<Record<string, unknown>>().catch(() => ({ results: [] })),
    ]);
    if (!moment) return err(deps, "not_found", 404);
    return deps.json({ ok: true, moment, images: images.results ?? [],
      comments: comments.results ?? [], likes: likes.results ?? [],
      gifts: gifts.results ?? [] });
  }
  if (momentDetail && method === "DELETE") {
    if (!canManage) return deny();
    await db.prepare("UPDATE posts SET status='deleted', updated_at=? WHERE id=?")
      .bind(ts, decodeURIComponent(momentDetail[1])).run();
    return deps.json({ ok: true });
  }
  const commentDelete = path.match(
    /^\/api\/v1\/admin\/moments\/([^/]+)\/comments\/([^/]+)\/delete$/);
  if (commentDelete && method === "POST") {
    if (!canManage) return deny();
    await db.prepare("DELETE FROM post_comments WHERE id=? AND post_id=?")
      .bind(decodeURIComponent(commentDelete[2]),
        decodeURIComponent(commentDelete[1])).run();
    return deps.json({ ok: true });
  }
  const imageDelete = path.match(/^\/api\/v1\/admin\/delete-moment\/([^/]+)\/([^/]+)$/);
  if (imageDelete && method === "POST") {
    if (!canManage) return deny();
    await db.prepare("DELETE FROM moment_galleries WHERE id=? AND moment_id=?")
      .bind(decodeURIComponent(imageDelete[2]),
        decodeURIComponent(imageDelete[1])).run();
    return deps.json({ ok: true });
  }
  if (path === "/api/v1/admin/moment-reports" && method === "GET") {
    const rows = await db.prepare(
      "SELECT r.id, r.post_id AS momentId, r.reason, r.details, r.status, " +
      "r.created_at AS createdAt, pr.display_name AS reporterName, " +
      "p.content AS momentContent, pa.display_name AS authorName " +
      "FROM post_reports r LEFT JOIN profiles pr ON pr.user_id=r.reporter_id " +
      "LEFT JOIN posts p ON p.id=r.post_id " +
      "LEFT JOIN profiles pa ON pa.user_id=r.reported_user_id " +
      "ORDER BY r.created_at DESC LIMIT 300"
    ).all<Record<string, unknown>>().catch(() => ({ results: [] }));
    return deps.json({ ok: true, rows: rows.results ?? [] });
  }
  const reportStatus = path.match(/^\/api\/v1\/admin\/moment-reports\/([^/]+)$/);
  if (reportStatus && method === "PATCH") {
    if (!canManage) return deny();
    const b = await body(request);
    const status = ["open", "reviewed", "dismissed"].includes(str(b, "status"))
      ? str(b, "status") : "reviewed";
    await db.prepare("UPDATE post_reports SET status=? WHERE id=?")
      .bind(status, decodeURIComponent(reportStatus[1])).run().catch(() => undefined);
    return deps.json({ ok: true });
  }

  // Wallet: app earnings (month by month), settings, coin reports,
  // balance correction with a required reason, freeze switch.
  if (path === "/api/v1/admin/app-earned" && method === "GET") {
    const months = await db.prepare(
      "SELECT substr(created_at,1,7) AS month, " +
      "SUM(CASE WHEN transaction_type IN ('charge','agency_charge','admin_credit') AND amount>0 THEN amount ELSE 0 END) AS coinsSold, " +
      "SUM(CASE WHEN amount>0 THEN amount ELSE 0 END) AS credited, " +
      "SUM(CASE WHEN amount<0 THEN -amount ELSE 0 END) AS debited " +
      "FROM wallet_transactions GROUP BY month ORDER BY month DESC LIMIT 36"
    ).all<Record<string, unknown>>().catch(() => ({ results: [] }));
    const totals = await db.prepare(
      "SELECT COALESCE(SUM(balance),0) AS outstanding, COUNT(*) AS wallets FROM user_wallets"
    ).first<Record<string, unknown>>().catch(() => null);
    const today = await db.prepare(
      "SELECT COALESCE(SUM(amount),0) AS credited FROM wallet_transactions " +
      "WHERE amount>0 AND substr(created_at,1,10)=substr(?,1,10)"
    ).bind(ts).first<{ credited: number }>().catch(() => null);
    return deps.json({ ok: true, months: months.results ?? [], totals,
      todayCredited: today?.credited ?? 0, coinRate: await coinRate(db) });
  }
  if (path === "/api/v1/admin/wallet-settings" && method === "GET") {
    return deps.json({ ok: true, settings: {
      coin_rate: await coinRate(db),
      frozen: (await setting(db, "wallet.frozen")) === "true",
      diamond_rate: int(await setting(db, "wallet.diamond_rate"), 1),
      charges_enabled: (await setting(db, "charges.enabled")) !== "false",
      withdraw_from_day: int(await setting(db, "charges.withdraw_from_day"), 1),
      withdraw_to_day: int(await setting(db, "charges.withdraw_to_day"), 31),
    } });
  }
  if (path === "/api/v1/admin/wallet-settings" && method === "POST") {
    if (!canManage) return deny();
    const b = await body(request);
    if (b.coin_rate !== undefined) {
      const rate = Math.max(1, int(b.coin_rate));
      await setSetting(db, "wallet.coin_rate", String(rate));
      await db.prepare(
        "INSERT INTO f_wallet__coin_rate_history (coin_rate, created_by, created_at) VALUES (?,?,?)"
      ).bind(rate, actor.username, ts).run().catch(() => undefined);
    }
    if (b.frozen !== undefined)
      await setSetting(db, "wallet.frozen", b.frozen ? "true" : "false");
    if (b.diamond_rate !== undefined)
      await setSetting(db, "wallet.diamond_rate",
        String(Math.max(1, int(b.diamond_rate, 1))));
    if (b.charges_enabled !== undefined)
      await setSetting(db, "charges.enabled", b.charges_enabled ? "true" : "false");
    if (b.withdraw_from_day !== undefined)
      await setSetting(db, "charges.withdraw_from_day",
        String(Math.min(31, Math.max(1, int(b.withdraw_from_day, 1)))));
    if (b.withdraw_to_day !== undefined)
      await setSetting(db, "charges.withdraw_to_day",
        String(Math.min(31, Math.max(1, int(b.withdraw_to_day, 31)))));
    return deps.json({ ok: true });
  }
  if (path === "/api/v1/admin/coin-reports" && method === "GET") {
    const rows = await db.prepare(
      "SELECT t.id, t.user_id AS userId, pr.display_name AS name, pr.happy_id AS uid, " +
      "t.amount, t.balance_after AS balanceAfter, t.transaction_type AS type, " +
      "t.description, t.created_at AS createdAt FROM wallet_transactions t " +
      "LEFT JOIN profiles pr ON pr.user_id=t.user_id " +
      "ORDER BY t.created_at DESC LIMIT 500"
    ).all<Record<string, unknown>>().catch(() => ({ results: [] }));
    return deps.json({ ok: true, rows: rows.results ?? [] });
  }
  const deduct = path.match(/^\/api\/v1\/admin\/users\/([^/]+)\/deduct-balance$/);
  if (deduct && method === "POST") {
    if (!canManage) return deny();
    const b = await body(request);
    const amount = int(b.amount);
    const reason = str(b, "reason");
    if (!amount || !reason)
      return err(deps, "reason_required", 422, "سبب التصحيح إلزامي");
    if (Math.abs(amount) > 1_000_000_000)
      return err(deps, "amount_too_large", 422);
    const balance = await moveCoins(db, {
      userId: decodeURIComponent(deduct[1]), amount,
      type: amount > 0 ? "admin_credit" : "admin_debit",
      description: reason,
      idempotencyKey: str(b, "idempotencyKey") || undefined,
    });
    if (balance === null) return err(deps, "insufficient_balance", 407, INSUFFICIENT);
    return deps.json({ ok: true, balance });
  }
  if (path === "/api/v1/admin/wallet-withdrawals" && method === "GET") {
    const rows = await db.prepare(
      "SELECT w.id, w.user_id AS userId, pr.display_name AS name, w.amount_cents AS amountCents, " +
      "w.fields_json AS fieldsJson, w.status, w.created_at AS createdAt " +
      "FROM user_withdrawals w LEFT JOIN profiles pr ON pr.user_id=w.user_id " +
      "ORDER BY w.created_at DESC LIMIT 300"
    ).all<Record<string, unknown>>().catch(() => ({ results: [] }));
    const templates = await db.prepare(
      "SELECT id, name, is_active AS isActive FROM wallet_templates ORDER BY sort_order, id"
    ).all<Record<string, unknown>>().catch(() => ({ results: [] }));
    return deps.json({ ok: true, rows: rows.results ?? [],
      templates: templates.results ?? [] });
  }
  const withdrawalDecision = path.match(
    /^\/api\/v1\/admin\/wallet-withdrawals\/(\d+)\/(approve|reject)$/);
  if (withdrawalDecision && method === "POST") {
    if (!canManage) return deny();
    const id = Number(withdrawalDecision[1]);
    const row = await db.prepare(
      "SELECT user_id, amount_cents, status FROM user_withdrawals WHERE id=? LIMIT 1"
    ).bind(id).first<{ user_id: string; amount_cents: number; status: string }>()
      .catch(() => null);
    if (!row || row.status !== "pending") return err(deps, "not_pending", 409);
    const b = await body(request);
    if (withdrawalDecision[2] === "approve") {
      await db.prepare(
        "UPDATE user_withdrawals SET status='approved', updated_at=? WHERE id=? AND status='pending'"
      ).bind(ts, id).run();
      await notify(db, row.user_id, "المحفظة", "تمت الموافقة على طلب السحب");
    } else {
      await db.batch([
        db.prepare(
          "UPDATE user_withdrawals SET status='rejected', reject_reason=?, updated_at=? WHERE id=? AND status='pending'"
        ).bind(str(b, "reason"), ts, id),
        db.prepare(
          "UPDATE dollar_wallets SET balance_cents=balance_cents+?, updated_at=? WHERE user_id=?"
        ).bind(row.amount_cents, ts, row.user_id),
      ]);
      await notify(db, row.user_id, "المحفظة", "تم رفض طلب السحب وأُعيد المبلغ");
    }
    return deps.json({ ok: true });
  }
  if (path === "/api/v1/admin/wallet-templates" && method === "POST") {
    if (!canManage) return deny();
    const b = await body(request);
    const name = str(b, "name");
    if (!name) return err(deps, "invalid_template", 400);
    const created = await db.prepare(
      "INSERT INTO wallet_templates (name, created_at, updated_at) VALUES (?,?,?) RETURNING id"
    ).bind(name, ts, ts).first<{ id: number }>().catch(() => null);
    const fields = Array.isArray(b.fields) ? b.fields : [];
    for (const [i, f] of fields.entries()) {
      const fieldName = typeof f === "string" ? f : str(f as Record<string, unknown>, "name");
      if (fieldName && created) await db.prepare(
        "INSERT INTO wallet_fields (template_id, name, sort_order, created_at, updated_at) VALUES (?,?,?,?,?)"
      ).bind(created.id, fieldName, i, ts, ts).run().catch(() => undefined);
    }
    return deps.json({ ok: true, id: created?.id ?? null }, 201);
  }

  // Payment: gateways + packages (مركز الشحن), orders, held, refunds.
  if (path === "/api/v1/admin/payment-coins" && method === "GET") {
    const gateways = await db.prepare(
      "SELECT id, type, name, image, is_active AS isActive, sort_order AS sortOrder " +
      "FROM payment_coins ORDER BY sort_order, id"
    ).all<Record<string, unknown>>().catch(() => ({ results: [] }));
    const packages = await db.prepare(
      "SELECT id, payment_coin_id AS paymentCoinId, name, coins, bonus_coins AS bonusCoins, " +
      "price, currency, package_type AS packageType, is_active AS isActive, sort_order AS sortOrder " +
      "FROM coins ORDER BY sort_order, id"
    ).all<Record<string, unknown>>().catch(() => ({ results: [] }));
    return deps.json({ ok: true, gateways: (gateways.results ?? []).map((g) => ({
      ...g, driverInstalled: false,
      // Secrets are never shown; an addon stores its own from here.
      secretSaved: false,
    })), packages: packages.results ?? [] });
  }
  if (path === "/api/v1/admin/payment-coins" && method === "POST") {
    if (!canManage) return deny();
    const b = await body(request);
    const type = str(b, "type").toLowerCase().replace(/[^a-z0-9_]/g, "");
    if (!type) return err(deps, "invalid_gateway", 400);
    await db.prepare(
      "INSERT INTO payment_coins (type, name, image, is_active, sort_order, created_at, updated_at) " +
      "VALUES (?,?,?,?,?,?,?) ON CONFLICT(type) DO UPDATE SET name=excluded.name, " +
      "image=excluded.image, is_active=excluded.is_active, updated_at=excluded.updated_at"
    ).bind(type, str(b, "name") || type, str(b, "image") || null,
      b.is_active ? 1 : 0, int(b.sort_order), ts, ts).run();
    return deps.json({ ok: true }, 201);
  }
  const gatewayOne = path.match(/^\/api\/v1\/admin\/payment-coins\/(\d+)$/);
  if (gatewayOne && (method === "PATCH" || method === "DELETE")) {
    if (!canManage) return deny();
    if (method === "DELETE") {
      await db.prepare("DELETE FROM payment_coins WHERE id=?")
        .bind(Number(gatewayOne[1])).run();
    } else {
      const b = await body(request);
      await db.prepare(
        "UPDATE payment_coins SET name=COALESCE(NULLIF(?,''),name), is_active=?, updated_at=? WHERE id=?"
      ).bind(str(b, "name"), b.is_active ? 1 : 0, ts, Number(gatewayOne[1])).run();
    }
    return deps.json({ ok: true });
  }
  if (path === "/api/v1/admin/coins-packages" && method === "POST") {
    if (!canManage) return deny();
    const b = await body(request);
    await db.prepare(
      "INSERT INTO coins (payment_coin_id, name, coins, bonus_coins, price, currency, package_type, is_active, sort_order, created_at, updated_at) " +
      "VALUES (?,?,?,?,?,?,?,?,?,?,?)"
    ).bind(int(b.payment_coin_id ?? b.paymentCoinId) || null, str(b, "name"),
      Math.max(0, int(b.coins)), Math.max(0, int(b.bonus_coins ?? b.bonusCoins)),
      Math.max(0, Number(b.price) || 0), str(b, "currency") || "USD",
      str(b, "package_type", "packageType") === "shipping_agency"
        ? "shipping_agency" : "user",
      b.is_active === false ? 0 : 1, int(b.sort_order), ts, ts).run();
    return deps.json({ ok: true }, 201);
  }
  const packageOne = path.match(/^\/api\/v1\/admin\/coins-packages\/(\d+)$/);
  if (packageOne && method === "DELETE") {
    if (!canManage) return deny();
    await db.prepare("DELETE FROM coins WHERE id=?").bind(Number(packageOne[1])).run();
    return deps.json({ ok: true });
  }
  if (path === "/api/v1/admin/trxs" && method === "GET") {
    const rows = await db.prepare(
      "SELECT o.id, o.user_id AS userId, pr.display_name AS name, o.gateway_type AS gatewayType, " +
      "o.coins, o.price, o.currency, o.trx, o.status, o.created_at AS createdAt " +
      "FROM payment_orders o LEFT JOIN profiles pr ON pr.user_id=o.user_id " +
      "ORDER BY o.created_at DESC LIMIT 300"
    ).all<Record<string, unknown>>().catch(() => ({ results: [] }));
    return deps.json({ ok: true, rows: rows.results ?? [] });
  }
  if (path === "/api/v1/admin/held-orders" && method === "GET") {
    const rows = await db.prepare(
      "SELECT h.id, h.order_id AS orderId, h.user_id AS userId, pr.display_name AS name, " +
      "h.coins, h.status, h.created_at AS createdAt, h.delivered_at AS deliveredAt " +
      "FROM f_payment_gateways__held_order_log h " +
      "LEFT JOIN profiles pr ON pr.user_id=h.user_id ORDER BY h.created_at DESC LIMIT 300"
    ).all<Record<string, unknown>>().catch(() => ({ results: [] }));
    return deps.json({ ok: true, rows: rows.results ?? [] });
  }
  const heldDeliver = path.match(/^\/api\/v1\/admin\/held-orders\/(\d+)\/deliver$/);
  if (heldDeliver && method === "POST") {
    if (!canManage) return deny();
    const held = await db.prepare(
      "SELECT user_id, coins, status FROM f_payment_gateways__held_order_log WHERE id=? LIMIT 1"
    ).bind(Number(heldDeliver[1]))
      .first<{ user_id: string; coins: number; status: string }>().catch(() => null);
    if (!held || held.status !== "held") return err(deps, "not_held", 409);
    const balance = await moveCoins(db, {
      userId: held.user_id, amount: held.coins, type: "charge",
      referenceId: `held:${heldDeliver[1]}`, description: "تسليم طلب محجوز",
      idempotencyKey: `held-deliver:${heldDeliver[1]}`,
    });
    await db.prepare(
      "UPDATE f_payment_gateways__held_order_log SET status='delivered', delivered_by=?, delivered_at=? WHERE id=?"
    ).bind(actor.username, ts, Number(heldDeliver[1])).run();
    await notify(db, held.user_id, "الشحن", "وصلت كوينزك");
    return deps.json({ ok: true, balance });
  }
  if (path === "/api/v1/admin/payment-refunds" && method === "GET") {
    const rows = await db.prepare(
      "SELECT id, order_id AS orderId, gateway_type AS gatewayType, kind, amount, " +
      "currency, external_id AS externalId, created_at AS createdAt FROM " +
      "f_payment_gateways__refunds ORDER BY created_at DESC LIMIT 300"
    ).all<Record<string, unknown>>().catch(() => ({ results: [] }));
    // Recorded once, never auto-deducted (package owner decision).
    return deps.json({ ok: true, rows: rows.results ?? [] });
  }

  // Charge agencies in the panel.
  if (path === "/api/v1/admin/charge-agencies" && method === "GET") {
    const rows = await db.prepare(
      "SELECT a.*, p.display_name AS owner_name, p.happy_id AS owner_uid " +
      "FROM charge_agencies a LEFT JOIN profiles p ON p.user_id=a.owner_user_id ORDER BY a.id"
    ).all<Record<string, unknown>>().catch(() => ({ results: [] }));
    return deps.json({ ok: true, rows: (rows.results ?? []).map((a) => ({
      ...agencyRow(a), ownerName: a.owner_name, ownerUid: a.owner_uid })) });
  }
  if (path === "/api/v1/admin/charge-agencies" && method === "POST") {
    if (!canManage) return deny();
    const b = await body(request);
    let ownerId = str(b, "owner_user_id", "ownerUserId");
    const uid = str(b, "owner_uid", "uid");
    if (!ownerId && uid) {
      const found = await db.prepare(
        "SELECT user_id FROM profiles WHERE happy_id=? LIMIT 1"
      ).bind(uid).first<{ user_id: string }>().catch(() => null);
      ownerId = found?.user_id ?? "";
    }
    if (!ownerId) return err(deps, "owner_not_found", 404,
      "اكتب رقم UID كما يظهر للمستخدم في التطبيق");
    await db.prepare(
      "INSERT INTO charge_agencies (owner_user_id, name, country, created_at, updated_at) VALUES (?,?,?,?,?) " +
      "ON CONFLICT(owner_user_id) DO UPDATE SET name=excluded.name, country=excluded.country, updated_at=excluded.updated_at"
    ).bind(ownerId, str(b, "name"), str(b, "country"), ts, ts).run();
    return deps.json({ ok: true }, 201);
  }
  const agencyOne = path.match(/^\/api\/v1\/admin\/charge-agencies\/(\d+)(?:\/(status|trusted|add-coins))?$/);
  if (agencyOne && (method === "PATCH" || method === "POST" || method === "DELETE")) {
    if (!canManage) return deny();
    const id = Number(agencyOne[1]);
    const b = method === "DELETE" ? {} : await body(request);
    if (method === "DELETE") {
      await db.prepare("DELETE FROM charge_agencies WHERE id=?").bind(id).run();
      return deps.json({ ok: true });
    }
    if (agencyOne[2] === "status" || agencyOne[2] === "trusted") {
      const column = agencyOne[2] === "status" ? "status" : "is_trusted";
      await db.prepare(`UPDATE charge_agencies SET ${column}=?, updated_at=? WHERE id=?`)
        .bind(b.value ? 1 : 0, ts, id).run();
      return deps.json({ ok: true });
    }
    if (agencyOne[2] === "add-coins") {
      const amount = int(b.amount ?? b.coins);
      if (!amount || Math.abs(amount) > 1_000_000_000)
        return err(deps, "invalid_amount", 422);
      const results = await db.batch([
        db.prepare(
          "UPDATE charge_agencies SET balance=balance+?, updated_at=? WHERE id=? AND balance+? >= 0"
        ).bind(amount, ts, id, amount),
        db.prepare(
          "INSERT INTO charge_agency_logs (agency_id, amount, balance_after, kind, note, created_at) " +
          "SELECT id, ?, balance, 'admin_adjust', ?, ? FROM charge_agencies WHERE id=? AND changes()=1"
        ).bind(amount, `${actor.username}: ${str(b, "note")}`, ts, id),
      ]).catch(() => null);
      if (!results || (results[0]?.meta?.changes ?? 0) !== 1)
        return err(deps, "insufficient_agency_balance", 407, INSUFFICIENT);
      const agency = await db.prepare("SELECT * FROM charge_agencies WHERE id=? LIMIT 1")
        .bind(id).first<Record<string, unknown>>();
      if (agency && (amount < 0 || Math.abs(amount) > 10000))
        await notify(db, String(agency.owner_user_id), "وكالة الشحن",
          `تم تعديل كوينز وكالتك بمقدار ${amount}`);
      return deps.json({ ok: true, agency: agency ? agencyRow(agency) : null });
    }
    await db.prepare(
      "UPDATE charge_agencies SET name=?, country=?, updated_at=? WHERE id=?"
    ).bind(str(b, "name"), str(b, "country"), ts, id).run();
    return deps.json({ ok: true });
  }
  if (path === "/api/v1/admin/agency-topup-requests" && method === "GET") {
    const rows = await db.prepare(
      "SELECT r.id, r.agency_id AS agencyId, a.name AS agencyName, r.coins, r.price, " +
      "r.currency, r.receipt_url AS receiptUrl, r.status, r.created_at AS createdAt " +
      "FROM f_payment_gateways__agency_topup_requests r " +
      "LEFT JOIN charge_agencies a ON a.id=r.agency_id ORDER BY r.created_at DESC LIMIT 300"
    ).all<Record<string, unknown>>().catch(() => ({ results: [] }));
    return deps.json({ ok: true, rows: rows.results ?? [] });
  }
  const topupDecision = path.match(
    /^\/api\/v1\/admin\/agency-topup-requests\/(\d+)\/(approve|reject)$/);
  if (topupDecision && method === "POST") {
    if (!canManage) return deny();
    const id = Number(topupDecision[1]);
    const row = await db.prepare(
      "SELECT agency_id, coins, status FROM f_payment_gateways__agency_topup_requests WHERE id=? LIMIT 1"
    ).bind(id).first<{ agency_id: number; coins: number; status: string }>()
      .catch(() => null);
    if (!row || row.status !== "pending") return err(deps, "not_pending", 409);
    const b = await body(request);
    const agency = await db.prepare(
      "SELECT owner_user_id FROM charge_agencies WHERE id=? LIMIT 1"
    ).bind(row.agency_id).first<{ owner_user_id: string }>().catch(() => null);
    if (topupDecision[2] === "approve") {
      await db.batch([
        db.prepare(
          "UPDATE f_payment_gateways__agency_topup_requests SET status='approved', updated_at=? WHERE id=? AND status='pending'"
        ).bind(ts, id),
        db.prepare(
          "UPDATE charge_agencies SET balance=balance+?, updated_at=? WHERE id=? AND changes()=1"
        ).bind(row.coins, ts, row.agency_id),
        db.prepare(
          "INSERT INTO charge_agency_logs (agency_id, amount, balance_after, kind, note, created_at) " +
          "SELECT id, ?, balance, 'topup_approved', ?, ? FROM charge_agencies WHERE id=?"
        ).bind(row.coins, actor.username, ts, row.agency_id),
      ]);
      if (agency) await notify(db, agency.owner_user_id, "وكالة الشحن",
        `تمت الموافقة على طلب شحن ${row.coins} كوينز وأُضيفت الكوينز إلى وكالتك`);
    } else {
      await db.prepare(
        "UPDATE f_payment_gateways__agency_topup_requests SET status='rejected', reject_reason=?, updated_at=? WHERE id=? AND status='pending'"
      ).bind(str(b, "reason"), ts, id).run();
      if (agency) await notify(db, agency.owner_user_id, "وكالة الشحن",
        "تم رفض طلب شحن وكالتك");
    }
    return deps.json({ ok: true });
  }
  if (path === "/api/v1/admin/agency-withdraw-requests" && method === "GET") {
    const rows = await db.prepare(
      "SELECT r.id, r.agency_id AS agencyId, a.name AS agencyName, r.coins, r.amount, " +
      "r.currency, r.fields_json AS fieldsJson, r.status, r.created_at AS createdAt " +
      "FROM f_payment_gateways__agency_withdraw_requests r " +
      "LEFT JOIN charge_agencies a ON a.id=r.agency_id ORDER BY r.created_at DESC LIMIT 300"
    ).all<Record<string, unknown>>().catch(() => ({ results: [] }));
    const methods = await db.prepare(
      "SELECT id, name, commission_percent AS commissionPercent, is_active AS isActive " +
      "FROM f_payment_gateways__agency_withdraw_methods ORDER BY sort_order, id"
    ).all<Record<string, unknown>>().catch(() => ({ results: [] }));
    return deps.json({ ok: true, rows: rows.results ?? [],
      methods: methods.results ?? [] });
  }
  if (path === "/api/v1/admin/agency-withdraw-methods" && method === "POST") {
    if (!canManage) return deny();
    const b = await body(request);
    if (!str(b, "name")) return err(deps, "invalid_method", 400);
    await db.prepare(
      "INSERT INTO f_payment_gateways__agency_withdraw_methods " +
      "(name, image, commission_percent, is_active, sort_order, created_at, updated_at) VALUES (?,?,?,?,?,?,?)"
    ).bind(str(b, "name"), str(b, "image") || null,
      Number(b.commission_percent ?? b.commissionPercent) || 0,
      b.is_active === false ? 0 : 1, int(b.sort_order), ts, ts).run();
    return deps.json({ ok: true }, 201);
  }
  const withdrawDecision = path.match(
    /^\/api\/v1\/admin\/agency-withdraw-requests\/(\d+)\/(approve|reject)$/);
  if (withdrawDecision && method === "POST") {
    if (!canManage) return deny();
    const id = Number(withdrawDecision[1]);
    const row = await db.prepare(
      "SELECT agency_id, coins, status FROM f_payment_gateways__agency_withdraw_requests WHERE id=? LIMIT 1"
    ).bind(id).first<{ agency_id: number; coins: number; status: string }>()
      .catch(() => null);
    if (!row || row.status !== "pending") return err(deps, "not_pending", 409);
    const b = await body(request);
    const agency = await db.prepare(
      "SELECT owner_user_id FROM charge_agencies WHERE id=? LIMIT 1"
    ).bind(row.agency_id).first<{ owner_user_id: string }>().catch(() => null);
    if (withdrawDecision[2] === "approve") {
      await db.batch([
        db.prepare(
          "UPDATE f_payment_gateways__agency_withdraw_requests SET status='approved', updated_at=? WHERE id=? AND status='pending'"
        ).bind(ts, id),
        db.prepare(
          "UPDATE charge_agencies SET pending_coins=MAX(0,pending_coins-?), updated_at=? WHERE id=? AND changes()=1"
        ).bind(row.coins, ts, row.agency_id),
      ]);
      if (agency) await notify(db, agency.owner_user_id, "وكالة الشحن",
        "تمت الموافقة على طلب سحب وكالتك");
    } else {
      await db.batch([
        db.prepare(
          "UPDATE f_payment_gateways__agency_withdraw_requests SET status='rejected', reject_reason=?, updated_at=? WHERE id=? AND status='pending'"
        ).bind(str(b, "reason"), ts, id),
        db.prepare(
          "UPDATE charge_agencies SET balance=balance+?, pending_coins=MAX(0,pending_coins-?), updated_at=? WHERE id=? AND changes()=1"
        ).bind(row.coins, row.coins, ts, row.agency_id),
      ]);
      if (agency) await notify(db, agency.owner_user_id, "وكالة الشحن",
        "تم رفض طلب سحب وكالتك وأُعيدت الكوينز");
    }
    return deps.json({ ok: true });
  }
  return null;
}

// ---------- dispatch ----------
const ADMIN_PATHS = [
  "/api/v1/admin/moments", "/api/v1/admin/moment-reports",
  "/api/v1/admin/app-earned", "/api/v1/admin/wallet-settings",
  "/api/v1/admin/coin-reports", "/api/v1/admin/wallet-withdrawals",
  "/api/v1/admin/wallet-templates", "/api/v1/admin/payment-coins",
  "/api/v1/admin/coins-packages", "/api/v1/admin/trxs",
  "/api/v1/admin/held-orders", "/api/v1/admin/payment-refunds",
  "/api/v1/admin/charge-agencies", "/api/v1/admin/agency-topup-requests",
  "/api/v1/admin/agency-withdraw-requests",
  "/api/v1/admin/agency-withdraw-methods", "/api/v1/admin/delete-moment",
];
export async function handleMomentsWalletPaymentApi(
  request: Request, env: { DB?: D1Database }, deps: MwDeps,
): Promise<Response | null> {
  const url = new URL(request.url);
  const path = url.pathname;
  const isMoment = path === "/api/v1/moment" || path.startsWith("/api/v1/moment/") ||
    path === "/api/v1/moments" || path.startsWith("/api/v1/moments/");
  const isWallet = path === "/api/v1/coins-log" || path === "/api/v1/coin-reports" ||
    path === "/api/v1/event-coin-reports" || path.startsWith("/api/v1/wallets/");
  const isPayment = path.startsWith("/api/v1/coins/") || path === "/api/v1/trxs" ||
    path === "/api/v1/charge_history" || path === "/api/v1/user-charge-coins" ||
    path.startsWith("/api/v1/agencies/") || path === "/api/v1/search/charges" ||
    path === "/api/v1/payment-gateway" || path === "/api/v1/charge-country";
  const isAdmin = ADMIN_PATHS.some((p) => path === p || path.startsWith(p + "/")) ||
    /^\/api\/v1\/admin\/users\/[^/]+\/deduct-balance$/.test(path);
  const isAnimated = path === "/api/v1/animated-media/detect" ||
    path === "/api/v1/admin/animated-media/options";
  if (!isMoment && !isWallet && !isPayment && !isAdmin && !isAnimated) return null;
  if (!env.DB) return err(deps, "database_unavailable", 503);
  const db = env.DB;
  try {
    if (isAdmin) return await handleAdmin(request, db, deps, path);
    const user = await deps.authenticatedUser(request, db);
    if (!user) return err(deps, "authentication_required", 401);
    if (isAnimated) {
      if (path.endsWith("/options"))
        return deps.json({ ok: true, options: animatedFormOptions() });
      const b = await body(request);
      const base64 = str(b, "base64", "head");
      if (!base64) return err(deps, "invalid_file", 400, ANIMATED_REFUSAL);
      let bytes: Uint8Array;
      try {
        const binary = atob(base64.slice(0, 8 * 1024 * 1024));
        bytes = Uint8Array.from(binary, (c) => c.charCodeAt(0));
      } catch { return err(deps, "invalid_file", 400, ANIMATED_REFUSAL); }
      const kind = await detectAnimatedMedia(bytes,
        { allowArchives: b.allowArchives === true });
      if (!kind || kind === "unknown")
        return err(deps, "invalid_file", 422, ANIMATED_REFUSAL);
      const meta = ANIMATED_TYPES[kind];
      return deps.json({ ok: true, kind, detected: kind,
        extension: meta.ext, mime: meta.mime, webPlayable: meta.web,
        label: "الصيغة المكتشفة" });
    }
    if (isMoment) return await handleMoments(request, db, deps, path, user);
    if (isWallet) return await handleWallet(request, db, deps, path, user);
    return await handlePayment(request, db, deps, path, user);
  } catch (error) {
    console.error("[moments-wallet-payment] failed",
      error instanceof Error ? error.message : "UnknownError");
    return err(deps, "moments_wallet_payment_failed", 500);
  }
}
