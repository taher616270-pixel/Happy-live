import test from "node:test";
import assert from "node:assert/strict";
import { readFileSync } from "node:fs";

const read = (p) => readFileSync(new URL(p, import.meta.url), "utf8");
const index = read("../src/index.ts");
const preview = read("../../../frontend/lib/pages/voice_room_design_preview.dart");
const roomPage = read("../../../frontend/lib/pages/room_page.dart");
const pictureIcons = read("../../../frontend/lib/pages/room_picture_icons.dart");

test("room rank figure is the room's real successful-gift total", () => {
  // giftPrice of the file: the room's authoritative running total.
  assert.ok(
    index.includes(
      "SELECT COALESCE(SUM(coin_cost), 0) AS total FROM gift_transactions WHERE room_id = ? AND status = 'succeeded'"
    )
  );
  assert.ok(index.includes("giftPrice: String(Number(giftTotal?.total ?? 0))"));
  // The intro bubble reads the room description from the same snapshot.
  assert.ok(index.includes("description: room.description, announcement: room.announcement"));
  // The room page carries it from the seats snapshot into the header.
  assert.ok(roomPage.includes("roomData['giftPrice']"));
  assert.ok(roomPage.includes("'giftPrice': _roomGiftPrice"));
});

test("header second row: rank capsule, visitors strip, intro block", () => {
  assert.ok(preview.includes("_roomRankCapsule(context)"));
  assert.ok(preview.includes("RoomPictureIcon('family_detail_reward_cup_ic', size: 18)"));
  assert.ok(pictureIcons.includes("'family_detail_reward_cup_ic':"));
  // 0.0 while the room has no figure, as the file draws it.
  assert.ok(preview.includes("return '0.0'"));
  assert.ok(preview.includes("_visitorsStrip(context)"));
  // The intro sits above the messages as in the reference picture,
  // with its title and blue megaphone, not as a timed header bubble.
  assert.ok(preview.includes("_roomIntroBlock(context)"));
  assert.ok(preview.includes("نبذة عن الغرفة"));
  assert.ok(!preview.includes("_RoomIntroBubble"));
  // The old invented trophy-emoji button is gone.
  assert.ok(!preview.includes("🏆"));
});

test("seat name line carries the owner/admin role mark", () => {
  assert.ok(preview.includes("class _SeatRoleMark extends StatelessWidget"));
  assert.ok(preview.includes("Color(0xFFFFB300)"));
  assert.ok(preview.includes("Color(0xFF2962FF)"));
  assert.ok(preview.includes("seatState.isRoomOwner || seatState.isRoomModerator"));
});
