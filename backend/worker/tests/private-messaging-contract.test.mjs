import test from "node:test";
import assert from "node:assert/strict";
import { readFileSync } from "node:fs";

const worker = readFileSync(new URL("../src/index.ts", import.meta.url), "utf8") +
  readFileSync(new URL("../src/chat_api.ts", import.meta.url), "utf8") +
  readFileSync(new URL("../src/profile_api.ts", import.meta.url), "utf8");
const migration = readFileSync(new URL("../migrations/0044_private_messaging.sql", import.meta.url), "utf8");
const migration0079 = readFileSync(new URL("../migrations/0079_chat_profile.sql", import.meta.url), "utf8");
const frontend = readFileSync(new URL("../../../frontend/lib/main.dart", import.meta.url), "utf8");
const chatsPage = readFileSync(new URL("../../../frontend/lib/chat/chats_page.dart", import.meta.url), "utf8");
const messagesPage = readFileSync(new URL("../../../frontend/lib/chat/messages_page.dart", import.meta.url), "utf8");

test("private messaging endpoints require an authenticated active session", () => {
  assert.match(worker, /\/api\/v1\/messages\/search/);
  assert.match(worker, /\/api\/v1\/messages\/conversations/);
  assert.match(worker, /authenticatedUser\(request, env\.DB\)/);
  assert.match(worker, /conversation_members WHERE conversation_id = \? AND user_id = \?/);
});

test("direct conversations are unique per user pair and groups are member scoped", () => {
  assert.match(migration, /direct_key TEXT UNIQUE/);
  assert.match(migration, /PRIMARY KEY \(conversation_id, user_id\)/);
  assert.match(worker, /INSERT INTO conversation_members/);
});

test("chat 1.21.52 + profile 2.11.47 panel and social routes are wired", () => {
  assert.match(worker, /\/api\/v1\/admin\/chat\/conversations/);
  assert.match(worker, /\/api\/v1\/admin\/profile\/stats/);
  assert.match(worker, /\/api\/v1\/profile\/me\/stats/);
  assert.match(worker, /friend-requests/);
  assert.match(migration0079, /CREATE TABLE IF NOT EXISTS profile_visitors/);
  assert.match(migration0079, /CREATE TABLE IF NOT EXISTS profile_friend_requests/);
  assert.match(migration0079, /CREATE TABLE IF NOT EXISTS profile_reports/);
});

test("messages tab is connected to the authenticated API and opens conversations", () => {
  assert.match(frontend, /ChatsPage\(apiBase: _apiBase, accessToken: widget\.accessToken\)/);
  assert.match(chatsPage, /\/chatsPage/);
  assert.match(messagesPage, /\/messages_page/);
  assert.doesNotMatch(chatsPage + messagesPage, /قريبًا/);
});
