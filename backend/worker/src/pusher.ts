// Pusher Channels integration for private chat (see docs/chat-web-adaptation.md).
//
// Credentials are entered by the owner in the web control panel and stored in
// D1 (migration 0072) ONLY as AES-GCM ciphertext, encrypted with the single
// server-side deploy secret SETTINGS_ENCRYPTION_KEY. Plaintext secrets are
// decrypted in memory when needed and never returned by any API.
//
// Channel auth supports private-, presence- and private-encrypted- channels
// (shared_secret derivation per the Pusher encrypted-channels protocol).
// Server-side event publishing currently targets private-/presence- channels:
// encrypting payloads for private-encrypted- channels needs NaCl secretbox
// (XSalsa20-Poly1305), which WebCrypto does not provide; that step is tracked
// in docs/chat-web-adaptation.md instead of being faked here.

export type PusherEnv = { DB?: D1Database; SETTINGS_ENCRYPTION_KEY?: string };
export type PusherSettings = {
  appId: string;
  key: string;
  secret: string;
  cluster: string;
  encryptionMasterKeyBase64: string;
};

const SETTING_KEYS = ["app_id", "key", "secret", "cluster", "encryption_master_key_base64"] as const;
export type PusherSettingKey = (typeof SETTING_KEYS)[number];

function bytesToBase64(bytes: Uint8Array): string {
  let binary = "";
  for (const byte of bytes) binary += String.fromCharCode(byte);
  return btoa(binary);
}

function base64ToBytes(value: string): Uint8Array {
  const binary = atob(value);
  const bytes = new Uint8Array(binary.length);
  for (let i = 0; i < binary.length; i++) bytes[i] = binary.charCodeAt(i);
  return bytes;
}

function bytesToHex(bytes: Uint8Array): string {
  return Array.from(bytes).map((byte) => byte.toString(16).padStart(2, "0")).join("");
}

async function settingsKey(env: PusherEnv): Promise<CryptoKey | null> {
  const raw = (env.SETTINGS_ENCRYPTION_KEY ?? "").trim();
  if (!raw) return null;
  let keyBytes: Uint8Array;
  try {
    keyBytes = base64ToBytes(raw);
  } catch {
    keyBytes = new TextEncoder().encode(raw);
  }
  if (keyBytes.length !== 32) {
    // Accept any deploy secret by hashing it to a 256-bit AES key.
    keyBytes = new Uint8Array(await crypto.subtle.digest("SHA-256", keyBytes));
  }
  return crypto.subtle.importKey("raw", keyBytes, "AES-GCM", false, ["encrypt", "decrypt"]);
}

export async function encryptSetting(env: PusherEnv, plaintext: string): Promise<{ ciphertext: string; iv: string } | null> {
  const key = await settingsKey(env);
  if (!key) return null;
  const iv = crypto.getRandomValues(new Uint8Array(12));
  const cipher = await crypto.subtle.encrypt(
    { name: "AES-GCM", iv },
    key,
    new TextEncoder().encode(plaintext)
  );
  return { ciphertext: bytesToBase64(new Uint8Array(cipher)), iv: bytesToBase64(iv) };
}

async function decryptSetting(env: PusherEnv, ciphertext: string, iv: string): Promise<string | null> {
  const key = await settingsKey(env);
  if (!key) return null;
  try {
    const plain = await crypto.subtle.decrypt(
      { name: "AES-GCM", iv: base64ToBytes(iv) },
      key,
      base64ToBytes(ciphertext)
    );
    return new TextDecoder().decode(plain);
  } catch {
    return null;
  }
}

/** Which panel fields are entered, without ever exposing values. */
export async function pusherEnteredState(db: D1Database): Promise<Record<PusherSettingKey, boolean>> {
  const state = Object.fromEntries(SETTING_KEYS.map((key) => [key, false])) as Record<PusherSettingKey, boolean>;
  try {
    const rows = await db.prepare("SELECT key FROM pusher_panel_settings").all<{ key: string }>();
    for (const row of rows.results ?? []) {
      if ((SETTING_KEYS as readonly string[]).includes(row.key)) state[row.key as PusherSettingKey] = true;
    }
  } catch {
    // Table missing (0072 not applied yet): report nothing entered.
  }
  return state;
}

export async function loadPusherSettings(env: PusherEnv): Promise<PusherSettings | null> {
  if (!env.DB) return null;
  let rows: { key: string; ciphertext: string; iv: string }[] = [];
  try {
    const result = await env.DB.prepare(
      "SELECT key, ciphertext, iv FROM pusher_panel_settings"
    ).all<{ key: string; ciphertext: string; iv: string }>();
    rows = result.results ?? [];
  } catch {
    return null;
  }
  const values: Partial<Record<PusherSettingKey, string>> = {};
  for (const row of rows) {
    if (!(SETTING_KEYS as readonly string[]).includes(row.key)) continue;
    const plain = await decryptSetting(env, row.ciphertext, row.iv);
    if (plain) values[row.key as PusherSettingKey] = plain;
  }
  if (!values.app_id || !values.key || !values.secret || !values.cluster) return null;
  return {
    appId: values.app_id,
    key: values.key,
    secret: values.secret,
    cluster: values.cluster,
    encryptionMasterKeyBase64: values.encryption_master_key_base64 ?? ""
  };
}

export async function savePusherSettings(
  env: PusherEnv,
  adminId: string,
  input: Partial<Record<PusherSettingKey, string>>
): Promise<{ ok: boolean; error?: string }> {
  if (!env.DB) return { ok: false, error: "database_unavailable" };
  const now = new Date().toISOString();
  const statements: D1PreparedStatement[] = [];
  for (const key of SETTING_KEYS) {
    const value = typeof input[key] === "string" ? input[key]!.trim() : "";
    if (!value) continue; // Blank on edit keeps the current value.
    const encrypted = await encryptSetting(env, value);
    if (!encrypted) return { ok: false, error: "settings_encryption_key_missing" };
    statements.push(
      env.DB.prepare(
        "INSERT INTO pusher_panel_settings (key, ciphertext, iv, updated_at, updated_by_admin_id) VALUES (?, ?, ?, ?, ?) " +
        "ON CONFLICT(key) DO UPDATE SET ciphertext = excluded.ciphertext, iv = excluded.iv, updated_at = excluded.updated_at, updated_by_admin_id = excluded.updated_by_admin_id"
      ).bind(key, encrypted.ciphertext, encrypted.iv, now, adminId)
    );
  }
  if (statements.length) await env.DB.batch(statements);
  return { ok: true };
}

async function hmacSha256Hex(secret: string, message: string): Promise<string> {
  const key = await crypto.subtle.importKey(
    "raw", new TextEncoder().encode(secret), { name: "HMAC", hash: "SHA-256" }, false, ["sign"]
  );
  const signature = await crypto.subtle.sign("HMAC", key, new TextEncoder().encode(message));
  return bytesToHex(new Uint8Array(signature));
}

async function hmacSha256Base64(keyBytes: Uint8Array, message: string): Promise<string> {
  const key = await crypto.subtle.importKey(
    "raw", keyBytes, { name: "HMAC", hash: "SHA-256" }, false, ["sign"]
  );
  const signature = await crypto.subtle.sign("HMAC", key, new TextEncoder().encode(message));
  return bytesToBase64(new Uint8Array(signature));
}

/**
 * Sign a channel subscription. Caller must already have authorized the user
 * for this exact channel (membership / block / presence checks).
 */
export async function authorizePusherChannel(
  settings: PusherSettings,
  socketId: string,
  channelName: string,
  presenceUser?: { id: string; info: Record<string, unknown> }
): Promise<Record<string, string>> {
  let stringToSign = `${socketId}:${channelName}`;
  const response: Record<string, string> = {};
  if (channelName.startsWith("presence-") && presenceUser) {
    const channelData = JSON.stringify({ user_id: presenceUser.id, user_info: presenceUser.info });
    stringToSign += `:${channelData}`;
    response.channel_data = channelData;
  }
  response.auth = `${settings.key}:${await hmacSha256Hex(settings.secret, stringToSign)}`;
  if (channelName.startsWith("private-encrypted-") && settings.encryptionMasterKeyBase64) {
    // Pusher encrypted channels: shared_secret is HMAC-SHA256 of the channel
    // name keyed by the decoded encryption master key, base64-encoded.
    response.shared_secret = await hmacSha256Base64(
      base64ToBytes(settings.encryptionMasterKeyBase64),
      channelName
    );
  }
  return response;
}

async function signedPusherRequest(
  settings: PusherSettings,
  path: string,
  body: string
): Promise<Response> {
  const timestamp = Math.floor(Date.now() / 1000).toString();
  const bodyMd5 = bytesToHex(new Uint8Array(
    await crypto.subtle.digest("MD5" as unknown as Parameters<typeof crypto.subtle.digest>[0], new TextEncoder().encode(body)).catch(() => new ArrayBuffer(0))
  ));
  const params = new URLSearchParams({
    auth_key: settings.key,
    auth_timestamp: timestamp,
    auth_version: "1.0",
    body_md5: bodyMd5
  });
  const stringToSign = `POST\n${path}\n${params.toString()}`;
  params.set("auth_signature", await hmacSha256Hex(settings.secret, stringToSign));
  return fetch(`https://api-${settings.cluster}.pusher.com${path}?${params.toString()}`, {
    method: "POST",
    headers: { "content-type": "application/json" },
    body
  });
}

/**
 * Publish one event after the D1 commit. Never throws: a publish failure
 * must not fail the send; clients catch up by server_seq sync.
 */
export async function publishPusherEvent(
  settings: PusherSettings | null,
  channel: string,
  event: string,
  data: Record<string, unknown>
): Promise<boolean> {
  if (!settings) return false;
  try {
    const body = JSON.stringify({
      name: event,
      channel,
      data: JSON.stringify(data)
    });
    const response = await signedPusherRequest(settings, `/apps/${settings.appId}/events`, body);
    return response.ok;
  } catch (error) {
    console.error("[pusher.publish] failed", error instanceof Error ? error.message : "UnknownError");
    return false;
  }
}

/** Real signed connection test for the control panel. */
export async function testPusherConnection(
  settings: PusherSettings | null
): Promise<{ ok: boolean; status?: number; error?: string }> {
  if (!settings) return { ok: false, error: "chat_needs_pusher" };
  try {
    const body = JSON.stringify({
      name: "happy-live-connection-test",
      channel: "private-happy-live-panel-test",
      data: JSON.stringify({ at: new Date().toISOString() })
    });
    const response = await signedPusherRequest(settings, `/apps/${settings.appId}/events`, body);
    return { ok: response.ok, status: response.status };
  } catch (error) {
    return { ok: false, error: error instanceof Error ? error.message : "pusher_unreachable" };
  }
}

export function dmChannelPair(userA: string, userB: string): string {
  return [userA, userB].sort().join("_");
}
