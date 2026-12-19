import test from "node:test";
import assert from "node:assert/strict";
import { readFileSync } from "node:fs";

const read = (p) => readFileSync(new URL(p, import.meta.url), "utf8");
const voiceRooms = read("../src/voice_rooms_api.ts");
const index = read("../src/index.ts");
const page = read("../../../frontend/lib/voice_rooms/voice_rooms_page.dart");

test("rooms design page list request reaches the old public handler", () => {
  // The cec5f37 design page loads the list from GET /rooms and reads
  // the { ok: true, rooms: [...] } answer.
  assert.ok(page.includes("final data = await _get('/rooms');"));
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
