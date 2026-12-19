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

test("levels 2.22.1: tiers seeded ready with badge plates, ladders start at 0", () => {
  const tiers = readFileSync(
    new URL("../migrations/0081_levels_tiers.sql", import.meta.url), "utf8");
  assert.match(tiers, /CREATE TABLE IF NOT EXISTS level_tiers/);
  assert.ok(tiers.includes("INSERT OR IGNORE INTO level_tiers"), "seeded ready");
  for (const decade of [10,20,30,40,50,60,70,80,90,100]) {
    assert.ok(tiers.includes(`badge:sender:${decade}`), `sender badge ${decade}`);
    assert.ok(tiers.includes(`badge:receiver:${decade}`), `receiver badge ${decade}`);
  }
  assert.match(tiers, /exp_charge_percentage/);
  assert.match(levels, /level_tiers/);
  assert.match(levels, /DEFAULT_FIRST_EXP = 500/);
  assert.match(levels, /DEFAULT_LAST_EXP = 50_000_000/);
  assert.match(levels, /SHOW_EVERY_LEVEL_UP_TO = 30/);
  assert.ok(!levels.includes("curve_multiplier"), "invented curve removed");
  assert.ok(!levels.includes("exp_per_level"), "invented curve removed");
});
