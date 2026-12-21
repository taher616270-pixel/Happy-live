import test from "node:test";
import assert from "node:assert/strict";
import { readFileSync } from "node:fs";

const read = (p) => readFileSync(new URL(p, import.meta.url), "utf8");
const index = read("../src/index.ts");
const hub = read("../src/room_seats_hub.ts");
const identity = read("../src/room_identity.ts");
const contrib = read("../src/room_contrib.ts");

test("room identity comes only from existing tables, empty when absent", () => {
  // profiles country/gender, user_levels + level_tiers ladders
  // (wealth sender 2, charm receiver 1, charge 5 as in levels_api),
  // mall_packs worn frame 4 / bubble 5 / profile card 28.
  assert.ok(identity.includes("SELECT user_id, country_code, gender FROM profiles"));
  assert.ok(identity.includes("SELECT type, level, exp, img FROM level_tiers ORDER BY type, level"));
  assert.ok(identity.includes("const TYPE_CHARM = 1"));
  assert.ok(identity.includes("const TYPE_WEALTH = 2"));
  assert.ok(identity.includes("const TYPE_CHARGE = 5"));
  assert.ok(identity.includes("ware_type IN (4, 5, 28) AND is_used = 1"));
  assert.ok(identity.includes("(expires_at IS NULL OR expires_at > ?)"));
  for (const field of [
    "countryCode", "gender", "wealthLevel", "wealthBadgeUrl", "charmLevel",
    "charmBadgeUrl", "chargeLevel", "frameUrl", "bubbleUrl", "profileFrameUrl"
  ]) {
    assert.ok(identity.includes(field), field);
  }
  // Nothing invented: the empty identity is "" / 0 across the board.
  assert.ok(identity.includes('wealthLevel: 0'));
  assert.ok(identity.includes('frameUrl: ""'));
});

test("seats contract carries room background/mode/badge and owner code", () => {
  assert.ok(index.includes('"SELECT background, mode FROM rooms WHERE id = ? LIMIT 1"'));
  assert.ok(index.includes("ROOM_MODES.find((mode) => mode.id === String(roomMode))?.name"));
  assert.ok(index.includes("background: roomBackground, mode: roomMode, modeName: roomModeName, levelBadgeUrl"));
  assert.ok(identity.includes(
    '"SELECT badge_url FROM voice_room_levels WHERE level <= ? ORDER BY level DESC LIMIT 1"'
  ));
  assert.ok(index.includes("p.happy_id AS owner_user_code"));
  assert.ok(index.includes("owner: { id: room.owner_user_id, userCode: room.owner_user_code ?? \"\""));
  // seat / audience / me identity spreads, empty seats included.
  assert.ok(index.includes("...roomUserIdentity(seatIdentities, String(seat.userId ?? \"\"))"));
  assert.ok(index.includes("...EMPTY_ROOM_USER_IDENTITY,"));
  assert.ok(index.includes("...roomUserIdentity(audienceIdentities, visitor.user_id)"));
  assert.ok(index.includes("...roomUserIdentity(seatIdentities, user.id)"));
  // Failed POST move seats carry the same fields.
  assert.ok(index.includes("roomUserIdentity(failedIdentities, String(seat.userId ?? \"\"))"));
});

test("chat message carries sender code, role, levels and bubble", () => {
  for (const field of [
    "userCode: user.happy_id ?? \"\"",
    "isRoomOwner: room.owner_user_id === user.id",
    "isRoomModerator: !!roomModerator",
    "wealthLevel: senderIdentity.wealthLevel",
    "wealthBadgeUrl: senderIdentity.wealthBadgeUrl",
    "charmLevel: senderIdentity.charmLevel",
    "charmBadgeUrl: senderIdentity.charmBadgeUrl",
    "bubbleUrl: senderIdentity.bubbleUrl"
  ]) {
    assert.ok(index.includes(field), field);
  }
  // The same createdMessage object is broadcast and returned.
  assert.ok(index.includes('await broadcastRoomChat(env, roomId, { type: "message", message: createdMessage })'));
});

test("TGParty 9 and 22 seat modes are allowed, m24 kept, cap stays 24", () => {
  assert.ok(index.includes("m9: 9"));
  assert.ok(index.includes("m22: 22"));
  assert.ok(index.includes("m24: 24"));
  assert.ok(index.includes("[2, 8, 9, 10, 12, 14, 15, 16, 20, 22, 24].includes(count)"));
  assert.ok(hub.includes("[2, 8, 9, 10, 12, 14, 15, 16, 20, 22, 24].includes(value)"));
  assert.ok(hub.includes("[2, 8, 9, 10, 12, 14, 15, 16, 20, 22, 24].includes(count)"));
  // Seat movement hard cap remains 24 in hub and index.
  assert.ok(hub.includes("to < 1 || to > 24"));
  assert.ok(index.includes("Math.min(24, Math.max(1, Number(roomSettings.seats ?? 8)))"));
});

test("contributors carry user_code, wealth/charm and frame", () => {
  assert.equal(contrib.split("AS user_code").length - 1, 2);
  assert.ok(contrib.includes("user_code: row.user_code ?? ''"));
  assert.ok(contrib.includes("user_code: mine?.user_code ?? ''"));
  for (const field of [
    "wealthLevel: identity.wealthLevel",
    "wealthBadgeUrl: identity.wealthBadgeUrl",
    "charmLevel: identity.charmLevel",
    "charmBadgeUrl: identity.charmBadgeUrl",
    "frameUrl: identity.frameUrl"
  ]) {
    assert.ok(contrib.includes(field), field);
  }
});
