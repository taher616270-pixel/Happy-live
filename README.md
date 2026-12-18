# Happy Live

Arabic RTL live-rooms product with **two approved tracks** — read
[`docs/dual-track-architecture.md`](docs/dual-track-architecture.md) before
adding features, and
[`docs/integration-status-2026-12-18.md`](docs/integration-status-2026-12-18.md)
for the audited state of unmerged work and remaining gaps.
"Exists in code" does not mean "running in production".

## Tracks

- **Web + realtime — `frontend/` + `backend/worker/`**
  Flutter Web (Arabic RTL, black/gold/purple), Cloudflare Workers API,
  D1 (SQLite) data and migrations, Durable Objects for room seats/chat,
  Agora voice rooms, gifts/PK/cannon, games (Food Wheel, Chicken Road,
  Crash Rocket, Penalty Nations), and the web admin console
  (`frontend/web/admin/index.html`) with independent admin accounts.
  R2 media (`happy-live-media`) is **not yet enabled**.
- **Native mobile + back office — `mobile/` + `server/`**
  Flutter Android/iOS app (`--dart-define=API_BASE_URL=...`) and Laravel
  server (MySQL + Redis + Pusher, nwidart modules, laravel-admin).
  Owns agencies (`server/Modules/AgencyApp/`,
  `mobile/lib/src/features/agency/` — present but **not yet installed**,
  see integration status), wallet, and payment gateways.

Identity, balances, and admin roles are **per-track**; there is no account
federation or balance sync between D1 and MySQL today.

## Repository map

- `frontend/` — Flutter Web app + web admin console.
- `backend/worker/` — active Cloudflare Workers API, D1 migrations, tests
  (`npm test`, typecheck and wrangler dry-run in CI).
- `mobile/` — native Flutter app; `lib/src/app_modules.dart` is generated
  by `tools/apply_features.py`.
- `server/` — Laravel application and modules (`server/Modules/*`, each
  with `feature.json`/`signature.json` contracts).
- `games/` — standalone game clients/servers integrated via the Worker
  game registry (`docs/game-api.md`).
- `admin/`, `docs/` — admin notes, architecture, roadmap, status docs.
- `backend/` outside `backend/worker/` — historical Laravel scaffold only;
  do not extend or deploy it.

## Principles

- One owning track per domain; expose cross-track features through an
  explicit API contract instead of re-implementing them.
- Do not commit secrets, production credentials, or real user data — only
  placeholders and secret names.
- D1 migrations continue from the highest existing number and are applied
  under the deployment gates noted in the integration status doc.
- Do not connect production traffic to a track until it has been tested
  end to end in its own environment.
