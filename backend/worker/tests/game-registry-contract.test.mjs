import test from "node:test";
import assert from "node:assert/strict";
import { readFile } from "node:fs/promises";

const worker = await readFile(new URL("../src/index.ts", import.meta.url), "utf8");
const migration = await readFile(new URL("../migrations/0039_game_registry.sql", import.meta.url), "utf8");
const statusMigration = await readFile(new URL("../migrations/0040_game_registry_status.sql", import.meta.url), "utf8");
const adminUi = await readFile(new URL("../../../frontend/web/admin/index.html", import.meta.url), "utf8") +
  await readFile(new URL("../../../frontend/web/admin/panel.js", import.meta.url), "utf8");
const roomPage = await readFile(new URL("../../../frontend/lib/pages/room_page.dart", import.meta.url), "utf8");
const chickenLauncher = await readFile(new URL("../../../frontend/lib/games/chicken_road/chicken_road_launcher_web.dart", import.meta.url), "utf8");
const crashLauncher = await readFile(new URL("../../../frontend/lib/games/crash_rocket/crash_rocket_launcher_web.dart", import.meta.url), "utf8");
const penaltyLauncher = await readFile(new URL("../../../frontend/lib/games/penalty_nations/penalty_nations_launcher_web.dart", import.meta.url), "utf8");
const penaltyMigration = await readFile(new URL("../migrations/0047_penalty_nations_registry.sql", import.meta.url), "utf8");
const penaltyGameConfig = await readFile(new URL("../../../games/penalty-nations/js/config.js", import.meta.url), "utf8");
const penaltyProductionConfig = await readFile(new URL("../../../games/penalty-nations/js/config.production.js", import.meta.url), "utf8");
const penaltyIndex = await readFile(new URL("../../../games/penalty-nations/index.html", import.meta.url), "utf8");
const penaltyEngine = await readFile(new URL("../../../games/penalty-nations/js/engine.js", import.meta.url), "utf8");
const gamesApi = await readFile(new URL("../src/games_api.ts", import.meta.url), "utf8");
const multiplierMigration = await readFile(new URL("../migrations/0062_penalty_nations_multiplier_ceiling.sql", import.meta.url), "utf8");

test("game registry migration is additive and does not touch wallet or existing game ledgers", () => {
  assert.match(migration, /CREATE TABLE IF NOT EXISTS game_registry/);
  assert.match(migration, /id TEXT PRIMARY KEY/);
  assert.match(migration, /game_url TEXT NOT NULL/);
  assert.match(migration, /enabled INTEGER NOT NULL DEFAULT 0/);
  assert.match(migration, /CHECK\(enabled IN \(0,1\)\)/);
  assert.doesNotMatch(migration, /DROP TABLE|DELETE FROM|UPDATE user_wallets|wallet_transactions/i);
  assert.match(statusMigration, /CREATE TABLE IF NOT EXISTS game_registry_lifecycle/);
  assert.match(statusMigration, /development.*disabled.*active/);
  assert.match(statusMigration, /INSERT OR IGNORE INTO game_registry_lifecycle/);
  assert.match(statusMigration, /REFERENCES game_registry\(id\)/);
  assert.doesNotMatch(statusMigration, /DROP TABLE|DELETE FROM|UPDATE user_wallets|wallet_transactions/i);
});

test("public game catalogue is read-only and returns enabled games only", () => {
  const start = worker.indexOf('// Public, read-only catalogue.');
  const end = worker.indexOf("const adminGamesRoute", start);
  assert.ok(start >= 0 && end > start);
  const route = worker.slice(start, end);
  assert.match(route, /url\.pathname === "\/api\/v1\/games\/catalog" && request\.method === "GET"/);
  assert.match(route, /l\.status = 'active' AND g\.enabled = 1/);
  assert.doesNotMatch(route, /INSERT INTO|UPDATE |DELETE FROM|wallet/i);
});

test("game administration requires a verified admin session and excludes moderator role", () => {
  const start = worker.indexOf("const adminGamesRoute");
  const end = worker.indexOf('if (url.pathname === "/api/v1/admin/auth/setup-status"', start);
  assert.ok(start >= 0 && end > start);
  const route = worker.slice(start, end);
  assert.match(route, /authenticatedAdmin\(request, env\.DB\)/);
  assert.match(route, /actor\.role !== "owner" && actor\.role !== "admin"/);
  assert.match(route, /request\.method === "POST"/);
  assert.match(route, /\["GET", "POST", "PATCH"\]\.includes\(request\.method\)/);
  assert.match(route, /isSafeExternalHttpsUrl\(gameUrl\)/);
  assert.match(route, /game_registry_lifecycle/);
  assert.match(route, /status = COALESCE\(\?, status\)/);
  assert.match(route, /game_url_required_before_activation/);
  assert.match(route, /development.*disabled.*active/);
  assert.match(route, /games\.create/);
  assert.match(route, /games\.update/);
  assert.match(route, /admin_audit_logs/);
});

test("external game URLs reject unsafe schemes, IP literals and private host suffixes", () => {
  const start = worker.indexOf("function isSafeExternalHttpsUrl");
  const end = worker.indexOf("function isValidGiftSoundUrl", start);
  assert.ok(start >= 0 && end > start);
  const validator = worker.slice(start, end);
  assert.match(validator, /parsed\.protocol === "https:"/);
  assert.match(validator, /!hostname\.includes\(":"\) && !isIpv4Literal/);
  assert.match(validator, /\.localhost.*\.local.*\.internal/);
  assert.match(validator, /parsed\.username === "" && parsed\.password === ""/);
});

test("admin dashboard can create, edit, enable and disable registry entries", () => {
  assert.match(adminUi, /else if\(page==="games"\)await gamesPage\(\)/);
  assert.match(adminUi, /async function gamesPage\(/);
  assert.match(adminUi, /api\("\/admin\/games"/);
  assert.match(adminUi, /data-game-edit/);
  assert.match(adminUi, /data-game-status/);
  assert.match(adminUi, /gameStatus/);
  assert.match(adminUi, /قيد التطوير/);
  assert.match(adminUi, /مفعّلة/);
  assert.match(adminUi, /method:"PATCH"/);
  assert.match(adminUi, /esc\(g\.name\)/);
});

test("room Game Center reads every active game from the public database catalogue", () => {
  assert.ok(roomPage.includes("/games/catalog"));
  assert.ok(roomPage.includes("_loadRoomGames"));
  assert.ok(roomPage.includes("FutureBuilder<List<Map<String, dynamic>>>"));
  assert.ok(roomPage.includes("_roomGameCard"));
  assert.ok(roomPage.includes("_launchRoomGame"));
});

test("Crash Rocket is opened in-app with a short-lived registered game session", () => {
  assert.ok(roomPage.includes("7c9a2f31-6e84-4b12-9d57-2f6a8c1e4b90"));
  assert.ok(roomPage.includes("showCrashRocketGame"));
  assert.ok(roomPage.includes("_createRegisteredGameSession"));
  assert.ok(crashLauncher.includes("HtmlElementView"));
  assert.ok(crashLauncher.includes("/games/crash-rocket/client/index.html"));
  assert.ok(!crashLauncher.includes("window.open") && !crashLauncher.includes("launchUrl"));
});
test("admin game catalogue exposes economy configuration and server-key rotation", () => {
  assert.match(adminUi, /data-game-economy/);
  assert.match(adminUi, /data-game-key/);
  assert.match(adminUi, /data-game-connect/);
  assert.match(adminUi, /data-game-rounds/);
  assert.match(adminUi, /سجل الجولات/);
  assert.match(adminUi, /API Base:/);
  assert.match(adminUi, /إعداد الرهانات/);
  assert.match(adminUi, /مفتاح الخادم/);
  assert.match(adminUi, /لا تضعه في المتصفح/);
});


test("Penalty Nations is registered as development-only and has an in-app session launcher", () => {
  assert.match(penaltyMigration, /d29d70c8-5a8f-4e61-9a32-6c0b4f7d8e21/);
  assert.match(penaltyMigration, /\n  0,\n  30,/);
  assert.match(penaltyMigration, /\x27development\x27/);
  assert.match(roomPage, /showPenaltyNationsGame/);
  assert.match(roomPage, /d29d70c8-5a8f-4e61-9a32-6c0b4f7d8e21/);
  assert.match(penaltyLauncher, /HtmlElementView/);
  assert.match(penaltyLauncher, /happy-live-game-session/);
  assert.match(penaltyLauncher, /games\/penalty-nations\/index\.html/);
  assert.doesNotMatch(penaltyLauncher, /window\.open|launchUrl/);
});


test("Penalty Nations never starts demo mode and requires a real Happy Live session", () => {
  assert.match(penaltyGameConfig, /mode: 'real'/);
  assert.doesNotMatch(penaltyGameConfig, /mode: 'demo'/);
  assert.match(penaltyProductionConfig, /mode: 'real'/);
  assert.match(penaltyIndex, /happy-live-game-session/);
  assert.match(penaltyIndex, /session\/exchange/);
  assert.match(penaltyIndex, /PNC_JWT/);
  assert.match(penaltyIndex, /import\('\.\/js\/main\.js/);
  assert.doesNotMatch(penaltyIndex, /bundle\.min\.js/);
  assert.match(penaltyEngine, /Fail closed/);
  assert.doesNotMatch(penaltyEngine, /balance endpoint not available yet/);
  assert.doesNotMatch(penaltyEngine, /class DemoBackend|localStorage/);
  assert.match(penaltyEngine, /PRODUCTION_ONLY_DEMO_MODE_DISABLED/);
  assert.match(penaltyEngine, /_refreshIfNeeded/);
  assert.doesNotMatch(penaltyIndex, /bundle\.min\.js|mReset|modeTag/);
});

test("Penalty Nations Worker proxy is origin-configured and restricted to known API routes", () => {
  assert.match(gamesApi, /PENALTY_NATIONS_API_ORIGIN/);
  assert.match(gamesApi, /penalty_nations_server_not_configured/);
  assert.match(gamesApi, /\/api\/session\/exchange/);
  assert.match(gamesApi, /\/api\/round\/start/);
  assert.match(gamesApi, /\/api\/settle/);
  assert.match(gamesApi, /allowedRoutes/);
  assert.match(gamesApi, /upstreamOrigin\.protocol !== "https:"/);
});

test("Penalty Nations maximum multiplier is supported by the trusted wallet settlement ceiling", () => {
  assert.match(multiplierMigration, /137749500000/);
  assert.match(gamesApi, /137749500000/);
  assert.match(gamesApi, /BigInt\(totalPayout\)/);
});
