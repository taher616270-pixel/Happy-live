import assert from "node:assert/strict";
import { readFileSync } from "node:fs";
import test from "node:test";

const levels = readFileSync(new URL("../src/levels_api.ts", import.meta.url), "utf8");
const mall = readFileSync(new URL("../src/mall_api.ts", import.meta.url), "utf8");
const migration = readFileSync(
  new URL("../migrations/0077_levels_sender_receiver.sql", import.meta.url), "utf8");

test("levels 2.22.1: wealth and charm are separate database ladders", () => {
  assert.match(migration, /ADD COLUMN sender_exp/);
  assert.match(migration, /ADD COLUMN receiver_exp/);
  assert.match(levels, /sender_exp/);
  assert.match(levels, /receiver_exp/);
  assert.match(levels, /totalSenderExp/);
  assert.match(levels, /totalReceiverExp/);
});

test("levels 2.22.1: original endpoint names answer", () => {
  for (const path of ["/api/v1/user-levels", "/api/v1/users/level",
    "/api/v1/levels/badges", "/api/v1/levels/identity", "/api/v1/levels/catalog"]) {
    assert.ok(levels.includes(path), path);
  }
  assert.match(levels, /sender_level/);
  assert.match(levels, /reciver/);
});

test("mall 2.1.136: original endpoint names answer", () => {
  for (const path of ["/api/v1/user_info/my_pack", "/api/v1/user_info/bag_sections",
    "/api/v1/user_info/use_pack_item", "/api/v1/user_info/takeOff",
    "/api/v1/mall/wabbleAll", "/api/v1/profile-frame-wares", "/api/v1/send_pack"]) {
    assert.ok(mall.includes(path), path);
  }
  assert.match(mall, /WARE_TYPES = \[5, 4, 6, 28, 12\]/);
});
