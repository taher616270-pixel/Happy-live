import test from "node:test";
import assert from "node:assert/strict";
import { readFileSync } from "node:fs";

const read = (p) => readFileSync(new URL(p, import.meta.url), "utf8");
const api = read("../src/themes_api.ts");
const migration = read("../migrations/0080_themes.sql");
const index = read("../src/index.ts");
const panel = read("../../../frontend/web/admin/panel.js");
const dart = read("../../../frontend/lib/theme/app_themes.dart");
const nav = read("../../../frontend/lib/widgets/custom_bottom_nav.dart");

test("the seven templates keep their exact names and looks", () => {
  for (const name of ["عصري", "كلاسيك", "ميكو", "نقي", "Naddy Star", "V-One", "زجاجي"]) {
    assert.ok(api.includes(name), name);
    assert.ok(dart.includes(name), name);
  }
  for (const look of ['"layout.bottom_bar": "nuo"', '"layout.bottom_bar": "snapy"',
      '"layout.shell": "audio_social"', '"themes.mode": "light"', '"ranking.board": "naddy"']) {
    assert.ok(api.includes(look), look);
  }
});

test("themes are stored in D1 and seeded, old packages removed", () => {
  for (const table of ["app_themes", "app_theme_looks", "app_theme_images", "app_theme_state"]) {
    assert.ok(migration.includes(`CREATE TABLE IF NOT EXISTS ${table}`), table);
  }
  assert.equal((migration.match(/INSERT OR IGNORE INTO app_themes/g) || []).length, 7);
  assert.ok(migration.includes("DELETE FROM panel_records WHERE collection = 'theme_packages'"));
  assert.ok(!panel.includes("theme_packages"));
  assert.ok(!panel.includes("APP_THEMES"));
});

test("worker routes themes through themes_api only", () => {
  assert.ok(index.includes('from "./themes_api"'));
  assert.ok(index.includes("handleThemesApi(request, env"));
  assert.ok(!index.includes('"happy_live","classic"'));
  for (const route of ["/api/v1/app/theme", "/api/v1/admin/themes", "from-template", "deactivate", "activate", "header_image", "navbar_image"]) {
    assert.ok(api.includes(route), route);
  }
});

test("web app draws the picked bottom-bar look with the theme pictures", () => {
  for (const look of ["icons_only", "compact", "floating", "mico", "nuo", "snapy"]) {
    assert.ok(nav.includes(look), look);
  }
  assert.ok(nav.includes("حفلة"));
  assert.ok(!dart.includes("appgo_light', name"));
});

test("choosing a theme redraws the whole app in its looks", () => {
  const main = read("../../../frontend/lib/main.dart");
  const me = read("../../../frontend/lib/profile/me_page.dart");
  const rooms = read("../../../frontend/lib/voice_rooms/voice_rooms_page.dart");
  const gifts = read("../../../frontend/lib/widgets/room_gift_sheet.dart");
  // root listens to the theme revision; classic = empty looks
  assert.ok(main.includes("HL.revision"));
  assert.ok(dart.includes("applyTemplate"));
  assert.ok(dart.includes("'classic', name: 'كلاسيك', looks: {}"));
  // every look point of the presets is consumed by its page
  for (const point of ["profile.me", "voice_rooms.home", "voice_rooms.card",
      "gifts.sheet", "sheet.scene", "auth.welcome", "auth.login",
      "layout.shell", "layout.bottom_bar", "themes.palette", "themes.mode"]) {
    assert.ok((main + me + rooms + gifts + nav + dart).includes(point), point);
  }
  for (const look of ["grid", "chips", "header_art", "mico", "nuo", "snapy"]) {
    assert.ok(me.includes("'" + look + "'"), look);
  }
  for (const look of ["header_tabs", "sticky_tabs", "chip_filters", "flat", "glass"]) {
    assert.ok(rooms.includes(look), look);
  }
});
