# Integration status — 2026-12-18 audit and remaining work

Audit of unmerged work against `main` @ `581abe7` (2026-12-13), under the
approved dual-track roles in `docs/dual-track-architecture.md`.
All four open PRs were `mergeable_state: dirty`; none could merge as-is.

## Pull requests

| PR | Verdict | Evidence |
|---|---|---|
| #42 Food Wheel | **Superseded — close** | `main` has native `frontend/lib/games/food_wheel/` and migrations `0060`–`0065`; `0060_remove_legacy_food_wheel_integration.sql` deliberately removed the integration this PR wires up. |
| #9 Room progression | **Superseded — close** | `main` implements the concept as `0026_room_experience_progression.sql` + `room_experience` in `room_seats_hub.ts` + `tests/room-experience.test.mjs`. Same migration number `0026`. Optional future work: admin +/− level control on top of `room_experience`. |
| #27 Admin accounts + relational audit | **Still missing — rebuild on current main** | No `/admin/accounts`, no `admin_audit_actor_refs`, no "مديرو اللوحة" page in `main`. Base exists (`0020`, `0021`, `0023`). Its migration number `0031` now collides with `0031_gift_sound.sql`; renumber to `0070+`. |
| #50 TGParty (Draft) | **Keep as reference draft; port backend only** | UI skin partly superseded by `tgparty_theme.dart`/`tgparty_chats_page.dart`/`tgparty_rooms_page.dart` in `main`. The isolated backend (`tgparty_store.ts`, `tgparty-migrations/0001–0005`, WordFilter + splash/carousel admin) is absent from `main`, while `tests/tgparty-word-filter-contract.test.mjs` exists there without its implementation. 166 commits, conflicting — do not merge as-is. |

## Landed in this integration round

- `docs/dual-track-architecture.md` — approved roles and boundaries.
- `README.md` — rewritten to describe the real dual-track state.
- `backend/worker/migrations/0070_admin_audit_actor_admin.sql` — adds
  relational `actor_admin_id` to `admin_audit_logs` with guarded backfill
  from `details_json` (`adminId`, falling back to `adminUsername`), plus
  `backend/worker/tests/admin-audit-actor-sql.test.mjs` executing it on
  in-memory SQLite (valid id, username-only, malformed JSON, unknown id,
  app-user actor, `ON DELETE SET NULL`).

### Migration 0070 deployment gate (read before applying)

- Apply **once**, manually, **before** deploying Worker code that writes
  `actor_admin_id`. The column is nullable, so current code is compatible
  with the migrated schema; new code before the migration would fail audit
  inserts.
- `ALTER TABLE ... ADD COLUMN` is **not re-runnable**. Do not add 0070 to
  the repeated manual steps in `deploy-happy-live-worker.yml` unguarded;
  either apply once outside the workflow or guard the step with a
  `PRAGMA table_info(admin_audit_logs)` check.
- Before applying to production D1: back up/export, then read-only checks
  (admin account/role counts, setup state, audit row count and how many
  carry a valid `adminId`). Production state was not verified in this audit.
- Migration numbering: duplicates exist (`0012`, `0013`, `0014`, `0015`,
  `0017`, `0028`, `0047`, `0062`) and `0034`–`0038` are a gap. New
  migrations continue from the highest number (`0070` here); do not reuse
  the old gap.

## Remaining: Track A admin-account management (from PR #27)

Schema needs nothing more (`status`, roles, sessions already exist).
Still to build on current `main`, owner-only, with audit on every write:

- `GET/POST /admin/accounts`, `PATCH /admin/accounts/:id/status`,
  `PATCH /admin/accounts/:id/role`, `POST /admin/accounts/:id/password`,
  `POST /admin/accounts/:id/sessions/revoke`,
  `POST /admin/auth/change-password`.
- Guards: no second `owner` creation, no disabling/demoting self or the
  owner account, disable/reset revokes all target sessions atomically
  (`env.DB.batch`), account+role+audit created atomically, username
  conflict → 409, never select or return `password_hash`.
- Register routes in the explicit allowlist in `backend/worker/src/index.ts`
  (unlisted routes 404) and add an `admins.manage` permission granted to no
  role (owner bypass only), plus an explicit owner check.
- Update all existing `admin_audit_logs` inserts to write `actor_admin_id`
  (keep `adminId`/`adminUsername` in `details_json` for old readers), and
  join `admin_accounts` in `GET /admin/audit` with JSON fallback.
- Admin UI page "حسابات مديري اللوحة" in `frontend/web/admin/index.html`,
  owner-only, default new-account role `moderator`.
- Contract tests in `admin-contract.test.mjs` /
  `admin-security-contract.test.mjs`; fix stale claims in `admin/README.md`
  and `docs/admin-dashboard-status.md` (moderator is not read-only;
  wallet/gifts admin sections now exist).

## Remaining: Track B agency installation

The agency module is structurally complete (provider, routes, 169
migrations, `feature.json`, `signature.json` v1.8.52) but **not installed**,
and three blockers prevent boot even if registered:

1. `App\Support\Boundaries` does not exist and `base:boundaries@1` is not
   defined in base capabilities — the feature registry rejects the module.
   Needs a design decision: add as base capability or vendor into module.
2. `Modules\AdminPositions` does not exist, yet `Entities/Agency.php` uses
   its `CreatedByTrait` and `AgenciesAreaSources` calls it unguarded from
   `boot()` — fatal on boot. Vendor the trait / guard with `class_exists`.
3. `maatwebsite/excel` and `carlos-meneses/laravel-mpdf` are declared but
   not in `composer.lock` — needs a deliberate `composer update` in CI.
4. Any module file change makes `signature.json` stale; re-signing (version
   bump + changelog) needs the approved signing key/process.
5. Mobile: `AgencyModule` is missing from generated
   `mobile/lib/src/app_modules.dart`; run `tools/apply_features.py` to wire
   navigation/DI plus `deps.yaml` packages (`shamsi_date`, `fl_chart`,
   `syncfusion_flutter_datagrid`) and 33 assets.
6. `agencies-happylive-integration-stage.zip`: all 1,202 extracted files
   match the repo byte-for-byte, but 68 mobile agency test files exist only
   in the zip. **Do not delete the zip** until those tests are imported.
7. Table ownership: `agencies` is also declared by `PaymentGateways`
   (shipping agency `type=2` vs host agency `type=1`). Install order and
   legacy-table handling must be proven on a copy of the real database,
   then `feature:install agencies` on a real environment (writes
   `modules_statuses.json`, seeds 101 permissions/menus/settings).
8. Missing add-ons are product decisions: no Targets module = no level
   ladder/salaries; no Withdrawal = no profit withdrawal; mobile calls
   `form-list` which has no server endpoint at all.

## Remaining: platform

- Enable R2 (`happy-live-media`) or remove upload paths that assume it;
  until then media upload is not production-proven.
- TGParty isolated backend port from PR #50 (store, 5 migrations on
  separate `TGPARTY_DB`, WordFilter, banners) onto a fresh branch from
  current `main`, with its contract tests actually executed in CI.
- Oversized single files (`backend/worker/src/index.ts`,
  `frontend/lib/pages/room_page.dart`, `frontend/lib/main.dart`) make
  review/merge risky; split opportunistically when touching them.
