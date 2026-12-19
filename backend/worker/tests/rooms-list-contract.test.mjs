import test from "node:test";
import assert from "node:assert/strict";
import { readFileSync } from "node:fs";

const read = (p) => readFileSync(new URL(p, import.meta.url), "utf8");
const voiceRooms = read("../src/voice_rooms_api.ts");
const index = read("../src/index.ts");
const page = read("../../../frontend/lib/pages/voice_rooms_page.dart");

test("reverted rooms page list request reaches the old public handler", () => {
  // The 581abe7 page loads the list with no Authorization header and
  // expects { ok: true, rooms: [...] }.
  assert.ok(page.includes("http.get(Uri.parse('$_apiBase/rooms'))"));
  assert.ok(page.includes("data['ok'] == true && data['rooms'] is List"));
  // voice_rooms_api requires a signed-in user for its app routes, so the
  // exact list GET must fall through instead of being swallowed with 401.
  assert.ok(
    voiceRooms.includes(
      '(path === "/api/v1/rooms" && request.method === "GET")'
    )
  );
  // The old handler in index.ts answers that exact route publicly.
  assert.ok(
    index.includes('if (url.pathname === "/api/v1/rooms" && request.method === "GET")')
  );
  assert.ok(index.includes("return json({ ok: true, rooms }, 200, origin, env);"));
});

test("creating a room stays authenticated in voice_rooms_api", () => {
  assert.ok(
    voiceRooms.includes(
      'if ((path === "/api/v1/rooms/create" || path === "/api/v1/rooms") && request.method === "POST")'
    )
  );
  assert.ok(
    voiceRooms.includes(
      'if (!user) return deps.json({ error: "authentication_required" }, 401);'
    )
  );
});
