/**
 * TGParty isolated D1 persistence primitives.
 *
 * SECURITY: callers must supply a Happy Live user ID obtained from the trusted
 * server-side session verifier/identity bridge. Never pass a client-supplied ID.
 * The current trusted caller is the Happy Live Worker route, which must complete
 * authenticatedUser() before invoking these primitives. Never expose this store
 * directly to client-controlled identity values.
 */
export interface TgpartyIdentity {
  id: string;
  happyLiveUserId: string;
  happyLivePublicId: string | null;
  status: "active" | "suspended" | "deleted";
}

export interface TgpartyFeatureSetting {
  key: string;
  value: string;
  valueType: "string" | "number" | "boolean" | "json";
  isPublic: boolean;
}

export interface TgpartyStore {
  db: D1Database;
}

export function createTgpartyStore(db: D1Database): TgpartyStore {
  return { db };
}

/**
 * Creates a stable TGParty identity link after trusted Happy Live authentication.
 * Existing links are never silently reactivated or overwritten.
 */
export async function getOrCreateIdentityLink(
  store: TgpartyStore,
  happyLiveUserId: string,
  happyLivePublicId: string | null = null
): Promise<TgpartyIdentity> {
  if (!happyLiveUserId || happyLiveUserId.length > 128) {
    throw new Error("invalid_happy_live_user_id");
  }

  await store.db.prepare(
    "INSERT OR IGNORE INTO tgparty_identity_links (id, happy_live_user_id, happy_live_public_id) VALUES (?, ?, ?)"
  ).bind(crypto.randomUUID(), happyLiveUserId, happyLivePublicId).run();

  const row = await store.db.prepare(
    "SELECT id, happy_live_user_id, happy_live_public_id, status FROM tgparty_identity_links WHERE happy_live_user_id = ? LIMIT 1"
  ).bind(happyLiveUserId).first<{
    id: string;
    happy_live_user_id: string;
    happy_live_public_id: string | null;
    status: string;
  }>();

  if (!row) throw new Error("tgparty_identity_link_unavailable");
  if (row.status !== "active") throw new Error("tgparty_identity_link_not_active");

  // Public ID is descriptive only; the immutable canonical Happy Live user ID is the key.
  if (happyLivePublicId && row.happy_live_public_id !== happyLivePublicId) {
    await store.db.prepare(
      "UPDATE tgparty_identity_links SET happy_live_public_id = ?, updated_at = strftime('%Y-%m-%dT%H:%M:%fZ', 'now') WHERE id = ? AND status = 'active'"
    ).bind(happyLivePublicId, row.id).run();
  }

  return {
    id: row.id,
    happyLiveUserId: row.happy_live_user_id,
    happyLivePublicId: happyLivePublicId ?? row.happy_live_public_id,
    status: "active"
  };
}

export async function readTgpartySetting(
  store: TgpartyStore,
  key: string
): Promise<TgpartyFeatureSetting | null> {
  const row = await store.db.prepare(
    "SELECT setting_key, setting_value, value_type, is_public FROM tgparty_feature_settings WHERE setting_key = ? LIMIT 1"
  ).bind(key).first<{
    setting_key: string;
    setting_value: string;
    value_type: string;
    is_public: number;
  }>();

  if (!row) return null;
  if (!["string", "number", "boolean", "json"].includes(row.value_type)) {
    throw new Error("invalid_tgparty_setting_type");
  }
  return {
    key: row.setting_key,
    value: row.setting_value,
    valueType: row.value_type as TgpartyFeatureSetting["valueType"],
    isPublic: row.is_public === 1
  };
}

export async function isTgpartyModuleEnabled(
  store: TgpartyStore,
  moduleKey: string
): Promise<boolean> {
  const row = await store.db.prepare(
    "SELECT enabled, rollout_state FROM tgparty_module_registry WHERE module_key = ? LIMIT 1"
  ).bind(moduleKey).first<{ enabled: number; rollout_state: string }>();

  return row?.enabled === 1 && row.rollout_state === "ready";
}

/**
 * Maps an already-authenticated Happy Live administrator into the isolated TGParty
 * audit namespace. This does not import TGParty passwords, sessions, or roles.
 */
export async function getOrCreateTgpartyAdminPrincipal(
  store: TgpartyStore,
  externalAdminId: string,
  displayName: string
): Promise<string> {
  if (!externalAdminId || externalAdminId.length > 128) {
    throw new Error("invalid_external_admin_id");
  }
  const safeName = displayName.trim().slice(0, 120) || "Happy Live administrator";
  await store.db.prepare(
    "INSERT OR IGNORE INTO tgparty_admin_principals (id, external_admin_id, display_name) VALUES (?, ?, ?)"
  ).bind(crypto.randomUUID(), externalAdminId, safeName).run();
  const row = await store.db.prepare(
    "SELECT id, status FROM tgparty_admin_principals WHERE external_admin_id = ? LIMIT 1"
  ).bind(externalAdminId).first<{ id: string; status: string }>();
  if (!row || row.status !== "active") throw new Error("tgparty_admin_principal_not_active");
  await store.db.prepare(
    "UPDATE tgparty_admin_principals SET display_name = ?, updated_at = strftime('%Y-%m-%dT%H:%M:%fZ', 'now') WHERE id = ? AND status = 'active'"
  ).bind(safeName, row.id).run();
  return row.id;
}
