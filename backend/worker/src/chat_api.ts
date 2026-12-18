// Private chat delivery layer for the web track, rebuilt from the chat
// 1.21.52 feature semantics on migration 0071 (see docs/chat-web-adaptation.md).
// Realtime is Pusher (panel-entered keys, pusher.ts); when keys are missing,
// chat data endpoints return 503 chat_needs_pusher exactly like the original
// feature, while config and the admin Pusher section keep working so the
// owner can enter keys in the panel and chat activates automatically.

import {
  authorizePusherChannel,
  dmChannelPair,
  loadPusherSettings,
  publishPusherEvent,
  pusherEnteredState,
  savePusherSettings,
  testPusherConnection,
  type PusherEnv,
  type PusherSettings
} from "./pusher";

export type ChatUser = { id: string; display_name: string | null; happy_id: string | null };
export type ChatAdmin = { id: string; username: string; display_name: string; role: string };
export type ChatDeps = {
  json: (data: unknown, status?: number) => Response;
  authenticatedUser: (request: Request, db: D1Database) => Promise<ChatUser | null>;
  authenticatedAdmin: (request: Request, db: D1Database) => Promise<ChatAdmin | null>;
  hasAdminPermission: (actor: ChatAdmin, permission: string) => boolean;
  waitUntil?: (promise: Promise<unknown>) => void;
};

const UUID = /^[0-9a-f-]{36}$/i;
const MESSAGE_KINDS = ["text", "image", "video", "audio", "file", "card"] as const;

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

async function chatSettings(db: D1Database): Promise<Record<string, string>> {
  const defaults: Record<string, string> = {
    "general.max_message_stranger": "5",
    "general.edit_window_minutes": "15",
    "general.chat_pin_limit": "5",
    "general.forward_per_minute": "20",
    "media.image_enabled": "1",
    "media.video_enabled": "0",
    "media.audio_enabled": "0",
    "media.file_enabled": "0",
    "media.max_file_mb": "10",
    "media.max_video_mb": "50",
    "media.link_preview_enabled": "0",
    "contact.support_name": "",
    "contact.support_avatar_url": "",
    "media.types": "image,gif,video,audio,pdf",
    "general.link_preview": "1"
  };
  try {
    const rows = await db.prepare("SELECT key, value FROM chat_settings").all<{ key: string; value: string }>();
    for (const row of rows.results ?? []) defaults[row.key] = row.value;
  } catch {
    // 0071 not applied yet: defaults keep config/admin readable.
  }
  return defaults;
}

function settingInt(settings: Record<string, string>, key: string, fallback: number): number {
  const value = Number(settings[key]);
  return Number.isFinite(value) ? Math.trunc(value) : fallback;
}

async function isBlocked(db: D1Database, a: string, b: string): Promise<boolean> {
  const row = await db.prepare(
    "SELECT 1 AS blocked FROM user_hidden_users WHERE (user_id = ? AND hidden_user_id = ?) OR (user_id = ? AND hidden_user_id = ?) LIMIT 1"
  ).bind(a, b, b, a).first();
  return Boolean(row);
}

type MessageRow = {
  id: string; conversation_id: string; sender_id: string; sender_name: string | null;
  sender_avatar: string | null; kind: string; content: string | null; media_url: string | null;
  media_meta_json: string | null; client_key: string | null; server_seq: number;
  reply_to_id: string | null; created_at: string; edited_at: string | null;
  deleted_for_all_at: string | null; reactions_json: string | null;
};

function messageView(row: MessageRow, viewerId: string) {
  const deletedForAll = Boolean(row.deleted_for_all_at);
  let reactions: { emoji: string; userId: string }[] = [];
  try { reactions = row.reactions_json ? JSON.parse(row.reactions_json) : []; } catch { reactions = []; }
  let mediaMeta: unknown = null;
  try { mediaMeta = row.media_meta_json ? JSON.parse(row.media_meta_json) : null; } catch { mediaMeta = null; }
  return {
    id: row.id,
    conversationId: row.conversation_id,
    senderId: row.sender_id,
    senderName: row.sender_name?.trim() || "مستخدم",
    senderAvatar: row.sender_avatar,
    kind: row.kind,
    text: deletedForAll ? null : row.content,
    mediaUrl: deletedForAll ? null : row.media_url,
    mediaMeta: deletedForAll ? null : mediaMeta,
    clientKey: row.client_key,
    serverSeq: row.server_seq,
    replyToId: row.reply_to_id,
    createdAt: row.created_at,
    editedAt: row.edited_at,
    deletedForAllAt: row.deleted_for_all_at,
    reactions,
    isMe: row.sender_id === viewerId
  };
}

const MESSAGE_SELECT =
  "SELECT m.id, m.conversation_id, m.sender_id, p.display_name AS sender_name, p.avatar_key AS sender_avatar, " +
  "m.kind, m.content, m.media_url, m.media_meta_json, m.client_key, m.server_seq, m.reply_to_id, " +
  "m.created_at, m.edited_at, m.deleted_for_all_at, " +
  "(SELECT json_group_array(json_object('emoji', r.emoji, 'userId', r.user_id)) FROM private_message_reactions r WHERE r.message_id = m.id) AS reactions_json " +
  "FROM private_messages m LEFT JOIN profiles p ON p.user_id = m.sender_id ";

async function publishToMembers(
  deps: ChatDeps,
  db: D1Database,
  settings: PusherSettings | null,
  conversationId: string,
  event: string,
  data: Record<string, unknown>
): Promise<void> {
  if (!settings) return;
  const members = await db.prepare(
    "SELECT user_id FROM conversation_members WHERE conversation_id = ?"
  ).bind(conversationId).all<{ user_id: string }>();
  const ids = (members.results ?? []).map((row) => row.user_id);
  const jobs: Promise<unknown>[] = [];
  if (ids.length === 2) {
    const pair = dmChannelPair(ids[0], ids[1]);
    jobs.push(publishPusherEvent(settings, `private-chat.dm.${pair}`, event, data));
    jobs.push(publishPusherEvent(settings, `private-encrypted-chat.dm.${pair}`, event, data));
  } else {
    jobs.push(publishPusherEvent(settings, `private-chat.group.${conversationId}`, event, data));
  }
  for (const id of ids) {
    jobs.push(publishPusherEvent(settings, `private-user.${id}`, "chat-updated", {
      conversationId, event, serverSeq: data.serverSeq ?? null
    }));
  }
  const all = Promise.allSettled(jobs);
  if (deps.waitUntil) deps.waitUntil(all);
  else await all;
}

function adminAudit(
  db: D1Database,
  actor: ChatAdmin,
  action: string,
  targetType: string,
  targetId: string,
  details: Record<string, unknown>,
  now: string
): D1PreparedStatement {
  return db.prepare(
    "INSERT INTO admin_audit_logs (id, actor_user_id, actor_admin_id, action, target_type, target_id, details_json, created_at) VALUES (?, NULL, ?, ?, ?, ?, ?, ?)"
  ).bind(
    crypto.randomUUID(), actor.id, action, targetType, targetId,
    JSON.stringify({ ...details, adminId: actor.id, adminUsername: actor.username }),
    now
  );
}

export async function handleChatApi(
  request: Request,
  env: PusherEnv,
  deps: ChatDeps
): Promise<Response | null> {
  const url = new URL(request.url);
  const path = url.pathname;
  const isChatPath =
    path === "/api/v1/chat/config" ||
    path === "/api/v1/chat/pusher/auth" ||
    path.startsWith("/api/v1/messages/") ||
    path.startsWith("/api/v1/admin/chat/");
  if (!isChatPath) return null;
  if (!env.DB) return deps.json({ error: "database_unavailable" }, 503);
  const db = env.DB;
  const now = new Date().toISOString();
  const settings = await loadPusherSettings(env);
  const panelSettings = await chatSettings(db);

  // ---- Public config: always readable so the UI can show chat state. ----
  if (path === "/api/v1/chat/config" && request.method === "GET") {
    return deps.json({
      ok: true,
      pusher: {
        configured: Boolean(settings),
        key: settings?.key ?? null,
        cluster: settings?.cluster ?? null
      },
      settings: {
        editWindowMinutes: settingInt(panelSettings, "general.edit_window_minutes", 15),
        chatPinLimit: settingInt(panelSettings, "general.chat_pin_limit", 5),
        maxMessageStranger: settingInt(panelSettings, "general.max_message_stranger", 5),
        imageEnabled: panelSettings["media.image_enabled"] === "1",
        videoEnabled: panelSettings["media.video_enabled"] === "1",
        audioEnabled: panelSettings["media.audio_enabled"] === "1",
        fileEnabled: panelSettings["media.file_enabled"] === "1"
      },
      support: {
        name: panelSettings["contact.support_name"] || "",
        avatarUrl: panelSettings["contact.support_avatar_url"] || ""
      }
    });
  }

  // ---- Admin chat section + Pusher panel settings. ----
  if (path.startsWith("/api/v1/admin/chat/")) {
    const actor = await deps.authenticatedAdmin(request, db);
    if (!actor) return deps.json({ error: "authentication_required" }, 401);

    if (path === "/api/v1/admin/chat/pusher" && request.method === "GET") {
      const entered = await pusherEnteredState(db);
      let lastTest: unknown = null;
      try {
        const row = await db.prepare(
          "SELECT value FROM pusher_panel_state WHERE key = 'last_test' LIMIT 1"
        ).first<{ value: string }>();
        lastTest = row?.value ? JSON.parse(row.value) : null;
      } catch { lastTest = null; }
      return deps.json({
        ok: true,
        pusher: {
          configured: Boolean(settings),
          entered,
          masked: Object.fromEntries(Object.entries(entered).map(([key, value]) => [key, value ? "••••••••" : ""])),
          encryptionKeyConfigured: Boolean(env.SETTINGS_ENCRYPTION_KEY),
          lastTest
        }
      });
    }

    if (path === "/api/v1/admin/chat/pusher" && request.method === "PUT") {
      if (actor.role !== "owner") return deps.json({ error: "permission_denied" }, 403);
      const body = await readBody(request);
      const result = await savePusherSettings(env, actor.id, {
        app_id: typeof body.app_id === "string" ? body.app_id : "",
        key: typeof body.key === "string" ? body.key : "",
        secret: typeof body.secret === "string" ? body.secret : "",
        cluster: typeof body.cluster === "string" ? body.cluster : "",
        encryption_master_key_base64: typeof body.encryption_master_key_base64 === "string"
          ? body.encryption_master_key_base64 : ""
      });
      if (!result.ok) {
        return deps.json({
          error: result.error,
          message: result.error === "settings_encryption_key_missing"
            ? "مفتاح تشفير الإعدادات SETTINGS_ENCRYPTION_KEY غير مضبوط في الخادم"
            : "تعذر حفظ إعدادات Pusher"
        }, 503);
      }
      await adminAudit(db, actor, "chat.pusher.settings.update", "platform", "pusher", {
        fields: ["app_id", "key", "secret", "cluster", "encryption_master_key_base64"]
          .filter((field) => typeof body[field] === "string" && (body[field] as string).trim())
      }, now).run();
      const entered = await pusherEnteredState(db);
      const reloaded = await loadPusherSettings(env);
      return deps.json({ ok: true, pusher: { configured: Boolean(reloaded), entered } });
    }

    if (path === "/api/v1/admin/chat/pusher/test" && request.method === "POST") {
      if (actor.role !== "owner") return deps.json({ error: "permission_denied" }, 403);
      const result = await testPusherConnection(settings);
      const record = { ok: result.ok, status: result.status ?? null, error: result.error ?? null, at: now };
      try {
        await db.prepare(
          "INSERT INTO pusher_panel_state (key, value, updated_at) VALUES ('last_test', ?, ?) ON CONFLICT(key) DO UPDATE SET value = excluded.value, updated_at = excluded.updated_at"
        ).bind(JSON.stringify(record), now).run();
      } catch { /* state table optional */ }
      await adminAudit(db, actor, "chat.pusher.test", "platform", "pusher", { ok: result.ok }, now).run();
      return deps.json({ ok: result.ok, test: record }, result.ok ? 200 : 502);
    }

    if (path === "/api/v1/admin/chat/conversations" && request.method === "GET") {
      if (!deps.hasAdminPermission(actor, "dashboard.read")) return deps.json({ error: "permission_denied" }, 403);
      const q = (url.searchParams.get("q") ?? "").trim().slice(0, 120);
      const rows = await db.prepare(
        "SELECT c.id, c.kind, c.title, c.updated_at AS updatedAt, " +
        "(SELECT COUNT(*) FROM conversation_members m WHERE m.conversation_id = c.id) AS memberCount, " +
        "(SELECT COUNT(*) FROM private_messages pm WHERE pm.conversation_id = c.id AND pm.deleted_for_all_at IS NULL) AS messageCount, " +
        "(SELECT GROUP_CONCAT(COALESCE(p.display_name, 'مستخدم'), '، ') FROM conversation_members m LEFT JOIN profiles p ON p.user_id = m.user_id WHERE m.conversation_id = c.id) AS members " +
        "FROM conversations c WHERE (? = '' OR c.title LIKE '%' || ? || '%') " +
        "ORDER BY c.updated_at DESC LIMIT 200"
      ).bind(q, q).all<Record<string, unknown>>();
      return deps.json({ ok: true, conversations: rows.results ?? [] });
    }

    if (path === "/api/v1/admin/chat/stats" && request.method === "GET") {
      if (!deps.hasAdminPermission(actor, "dashboard.read")) return deps.json({ error: "permission_denied" }, 403);
      const [conversations, messages, reports, today, direct, groups] = await Promise.all([
        db.prepare("SELECT COUNT(*) AS total FROM conversations").first<{ total: number }>(),
        db.prepare("SELECT COUNT(*) AS total FROM private_messages WHERE deleted_for_all_at IS NULL").first<{ total: number }>(),
        db.prepare("SELECT COUNT(*) AS total FROM chat_reports WHERE status = 'open'").first<{ total: number }>(),
        db.prepare("SELECT COUNT(*) AS total FROM private_messages WHERE created_at >= ?").bind(now.slice(0, 10)).first<{ total: number }>(),
        db.prepare("SELECT COUNT(*) AS total FROM conversations WHERE kind = 'direct'").first<{ total: number }>(),
        db.prepare("SELECT COUNT(*) AS total FROM conversations WHERE kind <> 'direct'").first<{ total: number }>()
      ]);
      return deps.json({
        ok: true,
        stats: {
          conversations: conversations?.total ?? 0,
          messages: messages?.total ?? 0,
          messagesToday: today?.total ?? 0,
          openReports: reports?.total ?? 0,
          pusherConfigured: Boolean(settings),
          directConversations: direct?.total ?? 0,
          groupConversations: groups?.total ?? 0
        }
      });
    }

    if (path === "/api/v1/admin/chat/reports" && request.method === "GET") {
      if (!deps.hasAdminPermission(actor, "reports.read")) return deps.json({ error: "permission_denied" }, 403);
      const status = url.searchParams.get("status") ?? "open";
      const rows = await db.prepare(
        "SELECT r.id, r.reason, r.status, r.created_at AS createdAt, r.conversation_id AS conversationId, " +
        "reporter.display_name AS reporterName, reported.display_name AS reportedName, " +
        "(SELECT json_group_array(json_object('messageId', m.message_id, 'senderId', m.sender_id, 'kind', m.kind, 'content', m.content, 'mediaUrl', m.media_url, 'serverSeq', m.server_seq, 'createdAt', m.created_at)) FROM chat_report_messages m WHERE m.report_id = r.id) AS messagesJson " +
        "FROM chat_reports r LEFT JOIN profiles reporter ON reporter.user_id = r.reporter_id " +
        "LEFT JOIN profiles reported ON reported.user_id = r.reported_user_id " +
        "WHERE (? = 'all' OR r.status = ?) ORDER BY r.created_at DESC LIMIT 100"
      ).bind(status, status).all<Record<string, unknown>>();
      const reports = (rows.results ?? []).map((row) => ({
        ...row,
        messages: (() => { try { return JSON.parse(String(row.messagesJson ?? "[]")); } catch { return []; } })(),
        messagesJson: undefined
      }));
      return deps.json({ ok: true, reports });
    }

    const reportStatus = path.match(/^\/api\/v1\/admin\/chat\/reports\/([0-9a-f-]{36})\/status$/i);
    if (reportStatus && request.method === "PATCH") {
      if (!deps.hasAdminPermission(actor, "reports.manage")) return deps.json({ error: "permission_denied" }, 403);
      const body = await readBody(request);
      const status = ["reviewed", "dismissed", "actioned", "open"].includes(String(body.status))
        ? String(body.status) : "";
      if (!status) return deps.json({ error: "invalid_status" }, 400);
      const result = await db.prepare(
        "UPDATE chat_reports SET status = ?, reviewed_by_admin_id = ?, reviewed_at = ? WHERE id = ?"
      ).bind(status, actor.id, now, reportStatus[1]).run();
      if ((result.meta?.changes ?? 0) !== 1) return deps.json({ error: "report_not_found" }, 404);
      await adminAudit(db, actor, "chat.report.status", "chat_report", reportStatus[1], { status }, now).run();
      return deps.json({ ok: true, id: reportStatus[1], status });
    }

    if (path === "/api/v1/admin/chat/settings" && request.method === "GET") {
      if (!deps.hasAdminPermission(actor, "dashboard.read")) return deps.json({ error: "permission_denied" }, 403);
      return deps.json({ ok: true, settings: panelSettings });
    }

    if (path === "/api/v1/admin/chat/settings" && request.method === "PATCH") {
      if (actor.role !== "owner" && actor.role !== "admin") return deps.json({ error: "permission_denied" }, 403);
      const body = await readBody(request);
      const input = body.settings && typeof body.settings === "object" && !Array.isArray(body.settings)
        ? body.settings as Record<string, unknown>
        : body;
      const allowed = new Set(Object.keys(panelSettings));
      const statements: D1PreparedStatement[] = [];
      const changed: string[] = [];
      for (const [key, value] of Object.entries(input)) {
        if (!allowed.has(key)) continue;
        const text = String(value).slice(0, 500);
        changed.push(key);
        statements.push(db.prepare(
          "INSERT INTO chat_settings (key, value, updated_at, updated_by_admin_id) VALUES (?, ?, ?, ?) " +
          "ON CONFLICT(key) DO UPDATE SET value = excluded.value, updated_at = excluded.updated_at, updated_by_admin_id = excluded.updated_by_admin_id"
        ).bind(key, text, now, actor.id));
      }
      if (!statements.length) return deps.json({ error: "no_settings" }, 400);
      statements.push(adminAudit(db, actor, "chat.settings.update", "platform", "chat_settings", { changed }, now));
      await db.batch(statements);
      return deps.json({ ok: true, settings: await chatSettings(db) });
    }

    return deps.json({ error: "not_found" }, 404);
  }

  // ---- User chat. Missing Pusher keys disable chat like the original. ----
  const viewer = await deps.authenticatedUser(request, db);
  if (!viewer) return deps.json({ error: "authentication_required" }, 401);
  if (!settings) {
    return deps.json({
      error: "chat_needs_pusher",
      message: "الدردشة غير متاحة حاليًا"
    }, 503);
  }

  if (path === "/api/v1/chat/pusher/auth" && request.method === "POST") {
    const body = await readBody(request);
    const socketId = typeof body.socket_id === "string" ? body.socket_id : "";
    const channel = typeof body.channel_name === "string" ? body.channel_name : "";
    if (!/^\d+\.\d+$/.test(socketId) || !channel || channel.length > 200) {
      return deps.json({ error: "invalid_pusher_auth" }, 400);
    }
    let authorized = false;
    let presenceUser: { id: string; info: Record<string, unknown> } | undefined;
    const dmMatch = channel.match(/^(?:private-|private-encrypted-|presence-)chat\.dm\.([0-9a-f-]{36})_([0-9a-f-]{36})$/i);
    const typingMatch = channel.match(/^private-chat\.typing\.([0-9a-f-]{36})_([0-9a-f-]{36})$/i);
    const groupMatch = channel.match(/^private-chat\.group\.([0-9a-f-]{36})$/i);
    const userMatch = channel.match(/^private-user\.([0-9a-f-]{36})$/i);
    if (dmMatch || typingMatch) {
      const match = (dmMatch ?? typingMatch)!;
      const pair = [match[1], match[2]];
      authorized = pair.includes(viewer.id) &&
        !(await isBlocked(db, pair[0], pair[1]));
      if (channel.startsWith("presence-")) {
        presenceUser = { id: viewer.id, info: { name: viewer.display_name?.trim() || "مستخدم" } };
      }
    } else if (groupMatch) {
      const member = await db.prepare(
        "SELECT 1 AS ok FROM conversation_members WHERE conversation_id = ? AND user_id = ? LIMIT 1"
      ).bind(groupMatch[1], viewer.id).first();
      authorized = Boolean(member);
    } else if (userMatch) {
      authorized = userMatch[1] === viewer.id;
    }
    if (!authorized) return deps.json({ error: "channel_forbidden" }, 403);
    return deps.json(await authorizePusherChannel(settings, socketId, channel, presenceUser));
  }

  if (path === "/api/v1/messages/search" && request.method === "GET") {
    const q = (url.searchParams.get("q") ?? "").trim().slice(0, 80);
    if (q.length < 2) return deps.json({ ok: true, users: [], groups: [] });
    const pattern = "%" + q + "%";
    const [users, groups] = await Promise.all([
      db.prepare(
        "SELECT u.id AS userId, p.display_name AS name, p.happy_id AS userCode, p.avatar_key AS avatarUrl " +
        "FROM users u INNER JOIN profiles p ON p.user_id = u.id " +
        "WHERE u.status = 'active' AND u.id <> ? AND (p.display_name LIKE ? OR p.happy_id LIKE ?) " +
        "AND NOT EXISTS (SELECT 1 FROM user_hidden_users h WHERE (h.user_id = ? AND h.hidden_user_id = u.id) OR (h.user_id = u.id AND h.hidden_user_id = ?)) " +
        "ORDER BY CASE WHEN p.happy_id = ? THEN 0 ELSE 1 END, p.display_name LIMIT 30"
      ).bind(viewer.id, pattern, pattern, viewer.id, viewer.id, q).all(),
      db.prepare(
        "SELECT c.id AS conversationId, c.title, c.updated_at AS updatedAt, " +
        "(SELECT COUNT(*) FROM conversation_members m WHERE m.conversation_id = c.id) AS memberCount " +
        "FROM conversations c INNER JOIN conversation_members mine ON mine.conversation_id = c.id AND mine.user_id = ? " +
        "WHERE c.kind = 'group' AND c.title LIKE ? ORDER BY c.updated_at DESC LIMIT 20"
      ).bind(viewer.id, pattern).all()
    ]);
    return deps.json({ ok: true, users: users.results ?? [], groups: groups.results ?? [] });
  }

  if (path === "/api/v1/messages/conversations" && request.method === "GET") {
    const rows = await db.prepare(
      "SELECT c.id, c.kind, c.title, c.updated_at AS updatedAt, mine.pinned_at AS pinnedAt, mine.muted, " +
      "last_message.content AS lastMessage, last_message.kind AS lastMessageKind, last_message.created_at AS lastMessageAt, " +
      "CASE WHEN c.kind = 'direct' THEN other.id ELSE NULL END AS otherUserId, " +
      "CASE WHEN c.kind = 'direct' THEN other_profile.display_name ELSE c.title END AS displayName, " +
      "CASE WHEN c.kind = 'direct' THEN other_profile.happy_id ELSE NULL END AS userCode, " +
      "CASE WHEN c.kind = 'direct' THEN other_profile.avatar_key ELSE NULL END AS avatarUrl, " +
      "(SELECT COUNT(*) FROM private_messages unread WHERE unread.conversation_id = c.id AND unread.sender_id <> ? " +
      "AND unread.server_seq > mine.last_read_seq AND unread.server_seq > mine.cleared_seq " +
      "AND unread.deleted_for_all_at IS NULL) AS unreadCount " +
      "FROM conversation_members mine INNER JOIN conversations c ON c.id = mine.conversation_id " +
      "LEFT JOIN conversation_members other_member ON other_member.conversation_id = c.id AND c.kind = 'direct' AND other_member.user_id <> ? " +
      "LEFT JOIN users other ON other.id = other_member.user_id AND c.kind = 'direct' " +
      "LEFT JOIN profiles other_profile ON other_profile.user_id = other.id " +
      "LEFT JOIN private_messages last_message ON last_message.id = (SELECT pm.id FROM private_messages pm " +
      "WHERE pm.conversation_id = c.id AND pm.server_seq > mine.cleared_seq ORDER BY pm.server_seq DESC LIMIT 1) " +
      "WHERE mine.user_id = ? " +
      "ORDER BY CASE WHEN mine.pinned_at IS NULL THEN 1 ELSE 0 END, mine.pinned_at DESC, " +
      "COALESCE(last_message.created_at, c.updated_at) DESC LIMIT 100"
    ).bind(viewer.id, viewer.id, viewer.id).all();
    return deps.json({ ok: true, conversations: rows.results ?? [] });
  }

  if (path === "/api/v1/messages/conversations" && request.method === "POST") {
    const body = await readBody(request);
    if (body.kind === "group") {
      const title = typeof body.title === "string" ? body.title.trim().slice(0, 80) : "";
      const ids = Array.isArray(body.memberIds)
        ? Array.from(new Set(body.memberIds.filter((x): x is string =>
            typeof x === "string" && UUID.test(x) && x !== viewer.id))).slice(0, 99)
        : [];
      if (title.length < 2 || ids.length < 1) {
        return deps.json({ error: "invalid_group", message: "أدخل اسم المجموعة واختر عضواً واحداً على الأقل" }, 400);
      }
      const placeholders = ids.map(() => "?").join(",");
      const valid = await db.prepare(
        "SELECT id FROM users WHERE status = 'active' AND id IN (" + placeholders + ")"
      ).bind(...ids).all<{ id: string }>();
      if ((valid.results ?? []).length !== ids.length) return deps.json({ error: "invalid_group_members" }, 400);
      const conversationId = crypto.randomUUID();
      await db.batch([
        db.prepare("INSERT INTO conversations (id, kind, title, created_by, direct_key, created_at, updated_at) VALUES (?, 'group', ?, ?, NULL, ?, ?)")
          .bind(conversationId, title, viewer.id, now, now),
        db.prepare("INSERT INTO conversation_members (conversation_id, user_id, role, joined_at) VALUES (?, ?, 'owner', ?)")
          .bind(conversationId, viewer.id, now),
        ...ids.map((id) => db.prepare(
          "INSERT INTO conversation_members (conversation_id, user_id, role, joined_at) VALUES (?, ?, 'member', ?)"
        ).bind(conversationId, id, now))
      ]);
      return deps.json({ ok: true, conversationId, kind: "group" }, 201);
    }
    const recipientId = typeof body.recipientId === "string" ? body.recipientId : "";
    if (!UUID.test(recipientId) || recipientId === viewer.id) return deps.json({ error: "invalid_recipient" }, 400);
    const recipient = await db.prepare(
      "SELECT id FROM users WHERE id = ? AND status = 'active' LIMIT 1"
    ).bind(recipientId).first();
    if (!recipient) return deps.json({ error: "user_not_found" }, 404);
    if (await isBlocked(db, viewer.id, recipientId)) {
      return deps.json({ error: "conversation_unavailable", message: "لا يمكن بدء محادثة مع هذا المستخدم" }, 403);
    }
    const directKey = [viewer.id, recipientId].sort().join(":");
    const existing = await db.prepare(
      "SELECT id FROM conversations WHERE direct_key = ? LIMIT 1"
    ).bind(directKey).first<{ id: string }>();
    const conversationId = existing?.id ?? crypto.randomUUID();
    if (!existing) {
      await db.batch([
        db.prepare("INSERT OR IGNORE INTO conversations (id, kind, title, created_by, direct_key, created_at, updated_at) VALUES (?, 'direct', NULL, ?, ?, ?, ?)")
          .bind(conversationId, viewer.id, directKey, now, now),
        db.prepare("INSERT OR IGNORE INTO conversation_members (conversation_id, user_id, role, joined_at) SELECT id, ?, 'member', ? FROM conversations WHERE direct_key = ?")
          .bind(viewer.id, now, directKey),
        db.prepare("INSERT OR IGNORE INTO conversation_members (conversation_id, user_id, role, joined_at) SELECT id, ?, 'member', ? FROM conversations WHERE direct_key = ?")
          .bind(recipientId, now, directKey)
      ]);
    }
    const actual = await db.prepare(
      "SELECT id FROM conversations WHERE direct_key = ? LIMIT 1"
    ).bind(directKey).first<{ id: string }>();
    return deps.json({ ok: true, conversationId: actual?.id ?? conversationId, kind: "direct" });
  }

  const conversationRoute = path.match(
    /^\/api\/v1\/messages\/conversations\/([0-9a-f-]{36})(?:\/(messages|read|pin|clear|mute|report))?$/i
  );
  if (conversationRoute) {
    const conversationId = conversationRoute[1];
    const action = conversationRoute[2] ?? "";
    const member = await db.prepare(
      "SELECT role, last_read_at, last_read_seq, cleared_seq, pinned_at, muted FROM conversation_members WHERE conversation_id = ? AND user_id = ? LIMIT 1"
    ).bind(conversationId, viewer.id).first<{
      role: string; last_read_at: string | null; last_read_seq: number;
      cleared_seq: number; pinned_at: string | null; muted: number;
    }>();
    if (!member) return deps.json({ error: "conversation_not_found" }, 404);
    const conversation = await db.prepare(
      "SELECT id, kind, title, next_seq FROM conversations WHERE id = ? LIMIT 1"
    ).bind(conversationId).first<{ id: string; kind: string; title: string | null; next_seq: number }>();
    if (!conversation) return deps.json({ error: "conversation_not_found" }, 404);

    if (!action && request.method === "DELETE") {
      await db.prepare("DELETE FROM conversation_members WHERE conversation_id = ? AND user_id = ?")
        .bind(conversationId, viewer.id).run();
      return deps.json({ ok: true, deleted: true });
    }

    if (action === "read" && request.method === "PATCH") {
      const body = await readBody(request);
      const requested = Number(body.lastReadSeq);
      const lastReadSeq = Number.isFinite(requested)
        ? Math.max(member.last_read_seq, Math.min(Math.trunc(requested), conversation.next_seq - 1))
        : conversation.next_seq - 1;
      await db.prepare(
        "UPDATE conversation_members SET last_read_at = ?, last_read_seq = ? WHERE conversation_id = ? AND user_id = ?"
      ).bind(now, lastReadSeq, conversationId, viewer.id).run();
      await publishToMembers(deps, db, settings, conversationId, "seen", {
        conversationId, userId: viewer.id, lastReadSeq, serverSeq: lastReadSeq
      });
      return deps.json({ ok: true, lastReadAt: now, lastReadSeq });
    }

    if (action === "pin" && request.method === "POST") {
      const body = await readBody(request);
      const pinned = body.pinned !== false;
      if (pinned && !member.pinned_at) {
        const count = await db.prepare(
          "SELECT COUNT(*) AS total FROM conversation_members WHERE user_id = ? AND pinned_at IS NOT NULL"
        ).bind(viewer.id).first<{ total: number }>();
        const limit = settingInt(panelSettings, "general.chat_pin_limit", 5);
        if ((count?.total ?? 0) >= limit) {
          return deps.json({ error: "chat_pin_limit", message: "وصلت لحد تثبيت المحادثات" }, 409);
        }
      }
      await db.prepare(
        "UPDATE conversation_members SET pinned_at = ? WHERE conversation_id = ? AND user_id = ?"
      ).bind(pinned ? now : null, conversationId, viewer.id).run();
      return deps.json({ ok: true, pinned });
    }

    if (action === "clear" && request.method === "POST") {
      const clearedSeq = conversation.next_seq - 1;
      await db.prepare(
        "UPDATE conversation_members SET cleared_seq = ?, last_read_seq = MAX(last_read_seq, ?) WHERE conversation_id = ? AND user_id = ?"
      ).bind(clearedSeq, clearedSeq, conversationId, viewer.id).run();
      return deps.json({ ok: true, clearedSeq });
    }

    if (action === "mute" && request.method === "POST") {
      const body = await readBody(request);
      const muted = body.muted !== false;
      await db.prepare(
        "UPDATE conversation_members SET muted = ? WHERE conversation_id = ? AND user_id = ?"
      ).bind(muted ? 1 : 0, conversationId, viewer.id).run();
      return deps.json({ ok: true, muted });
    }

    if (action === "report" && request.method === "POST") {
      const body = await readBody(request);
      const reason = typeof body.reason === "string" ? body.reason.trim().slice(0, 500) : "";
      if (!reason) return deps.json({ error: "invalid_reason" }, 400);
      const messageIds = Array.isArray(body.messageIds)
        ? body.messageIds.filter((x): x is string => typeof x === "string" && UUID.test(x)).slice(0, 50)
        : [];
      const reportedUserId = typeof body.reportedUserId === "string" && UUID.test(body.reportedUserId)
        ? body.reportedUserId : null;
      const reportId = crypto.randomUUID();
      const statements = [
        db.prepare(
          "INSERT INTO chat_reports (id, reporter_id, reported_user_id, conversation_id, reason, status, created_at) VALUES (?, ?, ?, ?, ?, 'open', ?)"
        ).bind(reportId, viewer.id, reportedUserId, conversationId, reason, now)
      ];
      for (const messageId of messageIds) {
        statements.push(db.prepare(
          "INSERT OR IGNORE INTO chat_report_messages (report_id, message_id, sender_id, kind, content, media_url, server_seq, created_at) " +
          "SELECT ?, id, sender_id, kind, content, media_url, server_seq, created_at FROM private_messages WHERE id = ? AND conversation_id = ?"
        ).bind(reportId, messageId, conversationId));
      }
      await db.batch(statements);
      return deps.json({ ok: true, reportId }, 201);
    }

    if (action === "messages" && request.method === "GET") {
      const limit = Math.min(Math.max(Number(url.searchParams.get("limit") ?? 50) || 50, 1), 100);
      const sinceSeq = url.searchParams.get("since_seq");
      const beforeSeq = url.searchParams.get("before_seq");
      let rows: MessageRow[] = [];
      if (sinceSeq !== null) {
        const since = Math.max(0, Math.trunc(Number(sinceSeq) || 0));
        const result = await db.prepare(
          MESSAGE_SELECT +
          "WHERE m.conversation_id = ? AND m.server_seq > ? AND m.server_seq > ? " +
          "AND NOT EXISTS (SELECT 1 FROM private_message_deletions d WHERE d.message_id = m.id AND d.user_id = ?) " +
          "ORDER BY m.server_seq ASC LIMIT ?"
        ).bind(conversationId, since, member.cleared_seq, viewer.id, limit).all<MessageRow>();
        rows = result.results ?? [];
      } else {
        const before = beforeSeq === null ? null : Math.trunc(Number(beforeSeq) || 0);
        const result = await db.prepare(
          MESSAGE_SELECT +
          "WHERE m.conversation_id = ? AND m.server_seq > ? AND (? IS NULL OR m.server_seq < ?) " +
          "AND NOT EXISTS (SELECT 1 FROM private_message_deletions d WHERE d.message_id = m.id AND d.user_id = ?) " +
          "ORDER BY m.server_seq DESC LIMIT ?"
        ).bind(conversationId, member.cleared_seq, before, before, viewer.id, limit).all<MessageRow>();
        rows = (result.results ?? []).reverse();
      }
      const participants = await db.prepare(
        "SELECT u.id AS userId, p.display_name AS name, p.happy_id AS userCode, p.avatar_key AS avatarUrl, cm.role " +
        "FROM conversation_members cm INNER JOIN users u ON u.id = cm.user_id LEFT JOIN profiles p ON p.user_id = u.id " +
        "WHERE cm.conversation_id = ? ORDER BY cm.joined_at ASC"
      ).bind(conversationId).all();
      return deps.json({
        ok: true,
        currentUserId: viewer.id,
        conversation: { id: conversation.id, kind: conversation.kind, title: conversation.title },
        messages: rows.map((row) => messageView(row, viewer.id)),
        participants: participants.results ?? []
      });
    }

    if (action === "messages" && request.method === "POST") {
      const body = await readBody(request);
      const kind = typeof body.kind === "string" && (MESSAGE_KINDS as readonly string[]).includes(body.kind)
        ? body.kind : "text";
      const text = typeof body.text === "string" ? body.text.trim() : "";
      const mediaUrl = typeof body.mediaUrl === "string" ? body.mediaUrl.trim() : "";
      const clientKey = typeof body.clientKey === "string" ? body.clientKey.trim().slice(0, 128) : "";
      const replyToId = typeof body.replyToId === "string" && UUID.test(body.replyToId) ? body.replyToId : null;
      if (kind === "text" && (!text || text.length > 2000)) {
        return deps.json({ error: "invalid_message", message: "الرسالة يجب أن تكون بين حرف واحد و2000 حرف" }, 400);
      }
      if (kind !== "text") {
        const enabledKey = `media.${kind}_enabled`;
        if (panelSettings[enabledKey] !== "1" && kind !== "card") {
          return deps.json({ error: "media_kind_disabled", message: "هذا النوع من الوسائط غير مفعّل" }, 403);
        }
        try {
          const parsed = new URL(mediaUrl);
          if (parsed.protocol !== "https:") throw new Error("bad_url");
        } catch {
          return deps.json({ error: "invalid_media_url" }, 400);
        }
      }
      if (clientKey) {
        const existing = await db.prepare(
          MESSAGE_SELECT + "WHERE m.sender_id = ? AND m.client_key = ? LIMIT 1"
        ).bind(viewer.id, clientKey).first<MessageRow>();
        if (existing) return deps.json({ ok: true, duplicate: true, message: messageView(existing, viewer.id) });
      }
      const others = await db.prepare(
        "SELECT user_id FROM conversation_members WHERE conversation_id = ? AND user_id <> ?"
      ).bind(conversationId, viewer.id).all<{ user_id: string }>();
      for (const other of others.results ?? []) {
        if (await isBlocked(db, viewer.id, other.user_id)) {
          return deps.json({ error: "conversation_unavailable", message: "لا يمكن إرسال رسالة لهذا المستخدم" }, 403);
        }
      }
      const recent = await db.prepare(
        "SELECT COUNT(*) AS total FROM private_messages WHERE sender_id = ? AND created_at >= ?"
      ).bind(viewer.id, new Date(Date.now() - 60000).toISOString()).first<{ total: number }>();
      if ((recent?.total ?? 0) >= 30) {
        return deps.json({ error: "message_rate_limited", message: "أرسلت رسائل كثيرة، انتظر قليلاً" }, 429);
      }
      if (conversation.kind === "direct") {
        const otherId = others.results?.[0]?.user_id;
        if (otherId) {
          const mine = await db.prepare(
            "SELECT COUNT(*) AS total FROM private_messages WHERE conversation_id = ? AND sender_id = ?"
          ).bind(conversationId, viewer.id).first<{ total: number }>();
          const theirs = await db.prepare(
            "SELECT COUNT(*) AS total FROM private_messages WHERE conversation_id = ? AND sender_id = ?"
          ).bind(conversationId, otherId).first<{ total: number }>();
          const cap = settingInt(panelSettings, "general.max_message_stranger", 5);
          if ((theirs?.total ?? 0) === 0 && (mine?.total ?? 0) >= cap) {
            return deps.json({
              error: "stranger_message_cap",
              message: "وصلت لحد الرسائل قبل رد الطرف الآخر"
            }, 403);
          }
        }
      }
      const id = crypto.randomUUID();
      const mediaMeta = body.mediaMeta && typeof body.mediaMeta === "object"
        ? JSON.stringify(body.mediaMeta).slice(0, 4000) : null;
      // Claim the next gapless sequence atomically, then insert with it.
      const claimed = await db.prepare(
        "UPDATE conversations SET next_seq = next_seq + 1, updated_at = ? WHERE id = ? RETURNING next_seq"
      ).bind(now, conversationId).first<{ next_seq: number }>();
      if (!claimed) return deps.json({ error: "conversation_not_found" }, 404);
      const serverSeq = claimed.next_seq - 1;
      try {
        await db.batch([
          db.prepare(
            "INSERT INTO private_messages (id, conversation_id, sender_id, kind, content, media_url, media_meta_json, client_key, server_seq, reply_to_id, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
          ).bind(
            id, conversationId, viewer.id, kind,
            kind === "text" ? text : (text || null),
            kind === "text" ? null : mediaUrl,
            mediaMeta, clientKey || null, serverSeq, replyToId, now
          ),
          db.prepare(
            "UPDATE conversation_members SET last_read_at = ?, last_read_seq = ? WHERE conversation_id = ? AND user_id = ?"
          ).bind(now, serverSeq, conversationId, viewer.id)
        ]);
      } catch (error) {
        // client_key race: the earlier insert wins, return it as duplicate.
        if (clientKey) {
          const existing = await db.prepare(
            MESSAGE_SELECT + "WHERE m.sender_id = ? AND m.client_key = ? LIMIT 1"
          ).bind(viewer.id, clientKey).first<MessageRow>();
          if (existing) return deps.json({ ok: true, duplicate: true, message: messageView(existing, viewer.id) });
        }
        throw error;
      }
      const row = await db.prepare(MESSAGE_SELECT + "WHERE m.id = ? LIMIT 1")
        .bind(id).first<MessageRow>();
      const view = row ? messageView(row, viewer.id) : {
        id, conversationId, senderId: viewer.id, kind, text: text || null,
        mediaUrl: mediaUrl || null, clientKey: clientKey || null, serverSeq,
        replyToId, createdAt: now, reactions: [], isMe: true
      };
      await publishToMembers(deps, db, settings, conversationId, "message", {
        conversationId, serverSeq, message: view
      });
      return deps.json({ ok: true, message: view }, 201);
    }

    return deps.json({ error: "method_not_allowed" }, 405);
  }

  const messageRoute = path.match(/^\/api\/v1\/messages\/([0-9a-f-]{36})(?:\/(reactions))?$/i);
  if (messageRoute) {
    const messageId = messageRoute[1];
    const message = await db.prepare(
      "SELECT m.id, m.conversation_id, m.sender_id, m.kind, m.content, m.server_seq, m.created_at, m.deleted_for_all_at " +
      "FROM private_messages m INNER JOIN conversation_members cm ON cm.conversation_id = m.conversation_id AND cm.user_id = ? " +
      "WHERE m.id = ? LIMIT 1"
    ).bind(viewer.id, messageId).first<{
      id: string; conversation_id: string; sender_id: string; kind: string;
      content: string | null; server_seq: number; created_at: string; deleted_for_all_at: string | null;
    }>();
    if (!message) return deps.json({ error: "message_not_found" }, 404);

    if (messageRoute[2] === "reactions" && request.method === "POST") {
      const body = await readBody(request);
      const emoji = typeof body.emoji === "string" ? body.emoji.trim().slice(0, 16) : "";
      if (!emoji) return deps.json({ error: "invalid_emoji" }, 400);
      const existing = await db.prepare(
        "SELECT 1 AS ok FROM private_message_reactions WHERE message_id = ? AND user_id = ? AND emoji = ? LIMIT 1"
      ).bind(messageId, viewer.id, emoji).first();
      if (existing) {
        await db.prepare(
          "DELETE FROM private_message_reactions WHERE message_id = ? AND user_id = ? AND emoji = ?"
        ).bind(messageId, viewer.id, emoji).run();
      } else {
        await db.prepare(
          "INSERT OR IGNORE INTO private_message_reactions (message_id, user_id, emoji, created_at) VALUES (?, ?, ?, ?)"
        ).bind(messageId, viewer.id, emoji, now).run();
      }
      await publishToMembers(deps, db, settings, message.conversation_id, "reacted", {
        conversationId: message.conversation_id, messageId, serverSeq: message.server_seq,
        emoji, userId: viewer.id, added: !existing
      });
      return deps.json({ ok: true, added: !existing });
    }

    if (!messageRoute[2] && request.method === "PUT") {
      if (message.sender_id !== viewer.id || message.kind !== "text" || message.deleted_for_all_at) {
        return deps.json({ error: "message_not_editable" }, 403);
      }
      const windowMinutes = settingInt(panelSettings, "general.edit_window_minutes", 15);
      if (windowMinutes <= 0 || Date.now() - Date.parse(message.created_at) > windowMinutes * 60000) {
        return deps.json({ error: "edit_window_closed", message: "انتهت مدة تعديل الرسالة" }, 403);
      }
      const body = await readBody(request);
      const text = typeof body.text === "string" ? body.text.trim() : "";
      if (!text || text.length > 2000) return deps.json({ error: "invalid_message" }, 400);
      await db.prepare(
        "UPDATE private_messages SET content = ?, edited_at = ? WHERE id = ?"
      ).bind(text, now, messageId).run();
      await publishToMembers(deps, db, settings, message.conversation_id, "message-edited", {
        conversationId: message.conversation_id, messageId, serverSeq: message.server_seq,
        text, editedAt: now
      });
      return deps.json({ ok: true, id: messageId, text, editedAt: now });
    }

    if (!messageRoute[2] && request.method === "DELETE") {
      const scope = url.searchParams.get("scope") === "all" ? "all" : "me";
      if (scope === "all") {
        if (message.sender_id !== viewer.id) return deps.json({ error: "permission_denied" }, 403);
        await db.prepare(
          "UPDATE private_messages SET deleted_for_all_at = ?, content = NULL, media_url = NULL WHERE id = ?"
        ).bind(now, messageId).run();
        await publishToMembers(deps, db, settings, message.conversation_id, "deleted", {
          conversationId: message.conversation_id, messageId, serverSeq: message.server_seq, scope
        });
      } else {
        await db.prepare(
          "INSERT OR IGNORE INTO private_message_deletions (message_id, user_id, created_at) VALUES (?, ?, ?)"
        ).bind(messageId, viewer.id, now).run();
      }
      return deps.json({ ok: true, id: messageId, scope });
    }

    return deps.json({ error: "method_not_allowed" }, 405);
  }

  return deps.json({ error: "not_found" }, 404);
}
