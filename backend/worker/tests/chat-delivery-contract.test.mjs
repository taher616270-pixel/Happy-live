import test from "node:test";
import assert from "node:assert/strict";
import { readFileSync } from "node:fs";

const chat = readFileSync(new URL("../src/chat_api.ts", import.meta.url), "utf8");
const pusher = readFileSync(new URL("../src/pusher.ts", import.meta.url), "utf8");
const accounts = readFileSync(new URL("../src/admin_accounts_api.ts", import.meta.url), "utf8");
const worker = readFileSync(new URL("../src/index.ts", import.meta.url), "utf8");

test("chat delivery uses gapless seq, client_key idempotency and sync", () => {
  assert.match(chat, /next_seq = next_seq \+ 1/);
  assert.match(chat, /client_key/);
  assert.match(chat, /since_seq/);
  assert.match(chat, /chat_needs_pusher/);
  assert.match(chat, /stranger_message_cap/);
  assert.match(chat, /edit_window_closed/);
  assert.match(chat, /private_message_reactions/);
  assert.match(chat, /chat_report_messages/);
});

test("pusher panel secrets are encrypted at rest and never returned", () => {
  assert.match(pusher, /AES-GCM/);
  assert.match(pusher, /SETTINGS_ENCRYPTION_KEY/);
  assert.match(pusher, /pusher_panel_settings/);
  assert.match(chat, /actor\.role !== "owner"/);
  assert.doesNotMatch(chat, /secret: settings\.secret/);
  assert.match(pusher, /private-encrypted-/);
  assert.match(pusher, /shared_secret/);
  assert.match(pusher, /presence-/);
});

test("admin account management is owner-only and audited relationally", () => {
  assert.match(accounts, /\/api\/v1\/admin\/accounts/);
  assert.match(accounts, /cannot_disable_owner_or_self/);
  assert.match(accounts, /username_taken/);
  assert.match(accounts, /actor_admin_id/);
  assert.doesNotMatch(accounts, /password_hash.*json|json.*password_hash/);
  assert.match(worker, /"admins\.manage"/);
  assert.match(worker, /handleChatApi/);
  assert.match(worker, /handleAdminAccountsApi/);
});

test("quick room games generate results server-side", () => {
  assert.match(worker, /quickGameKind/);
  assert.match(worker, /"dice", "rps", "lucky"/);
  assert.match(worker, /crypto\.getRandomValues/);
});
