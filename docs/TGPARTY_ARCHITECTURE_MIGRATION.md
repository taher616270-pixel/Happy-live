# Happy Live — TGParty Architecture Migration

## Decision

Rebuild Happy Live as an operationally independent application using TGParty's architecture and implementation as the technical baseline. TGParty remains read-only and must not be a runtime dependency.

The migration is performed only on `feat/tgparty-independent-architecture`. Do not merge into `main`, deploy, or change production traffic until the acceptance gates below pass.

## Source baseline verified

TGParty's assembled source is under `assembled/`:

- Mobile: `assembled/mobile/` — Flutter/Dart application, with the feature/component registry and generated module wiring.
- Server: `assembled/server/` — Laravel 13, PHP 8.3, Octane/Swoole, modular backend under `Modules/`.
- Database/runtime: MySQL 8.0, Redis 7, Docker Compose, Caddy TLS reverse proxy, persistent storage volumes, and background jobs.
- Mobile uses the TGParty feature modules and Pusher-based realtime integration. Voice-room/audio and live-room dependencies are part of its Flutter dependency graph.

The TGParty deployment guide identifies 23 server modules and 22 mobile feature interfaces/components. The exact source tree and lockfiles remain authoritative; do not reconstruct dependencies from this summary.

## Happy Live baseline verified

Happy Live currently contains:

- Flutter application code in `frontend/` and `mobile/`.
- A Cloudflare Workers API in `backend/worker/`, with D1 migrations and Durable Objects.
- An existing D1 database binding named `happy-live-db`.
- A historical Laravel scaffold in `backend/`; the current README explicitly says not to extend or deploy that scaffold.
- Separate admin and infrastructure folders.

Therefore this is a real backend/runtime migration, not a folder rename. The current Worker/D1 implementation must remain available on this branch until its feature coverage and data migration have been verified.

## Target independent architecture

1. **Mobile:** Adopt TGParty's Flutter project structure, feature/component integration, dependency graph, native Android/iOS setup, and build workflows. Rebrand package identifiers, app name, icons, Firebase/Pusher/Agora credentials and deep links for Happy Live. Preserve Happy Live product identity and required login experience.
2. **Backend:** Port the TGParty Laravel 13 modular server baseline into a dedicated Happy Live server directory. Keep all modules self-contained in the Happy Live repository; remove runtime URLs, secrets, service accounts, and deployment references that point to TGParty.
3. **Database:** Use a new Happy Live-owned MySQL 8 database with TGParty-compatible schema and migrations. Use Redis 7 for cache, sessions, queues and realtime coordination according to the source configuration.
4. **Operations:** Use TGParty's Docker Compose topology, Octane/Swoole application runtime, jobs worker, Caddy TLS proxy, health checks, persistent volumes and deployment workflow, with Happy Live-specific service/container/database/domain names.
5. **Admin:** Port the complete modular admin panel and permissions; ensure every admin operation is scoped to Happy Live's own database and services.
6. **Realtime/media:** Configure independent Happy Live credentials and endpoints for Pusher/realtime, Firebase, Agora, object/media storage and push notifications. Never reuse TGParty production credentials or user data.

## Data and account safety

- Do not drop, reset, or overwrite the existing Happy Live D1 database.
- Do not delete or replace existing Happy Live accounts.
- Create a repeatable, auditable D1-to-MySQL migration with explicit field mapping, stable account identifiers, password/token handling, collision reports, row counts and checksums.
- Do not migrate password hashes unless their algorithms and compatibility are verified; use a secure account recovery/credential transition where required.
- Keep the old D1/Worker stack as a rollback source until MySQL data parity, login, account ownership and all critical flows are verified.
- Never copy production secrets, user media, push tokens, or TGParty account data from the source project.

## Execution phases

### Phase 0 — Inventory and baseline
- Inventory every source module, mobile feature, component, migration, route, admin page, queue, event, scheduled task, asset and native plugin.
- Inventory Happy Live screens, login/account flows, APIs, D1 tables, Durable Objects, admin features, games and existing integrations.
- Produce a source-to-target traceability matrix; record unsupported, conflicting and Happy Live-only features.

### Phase 1 — Isolated platform foundation
- Create Happy Live Laravel 13/PHP 8.3/Octane-Swoole server structure and Composer lockfile from the verified TGParty baseline.
- Add MySQL 8 and Redis 7 services, Docker/Caddy configuration, persistent volumes, jobs worker, health checks and independent environment templates.
- Add CI checks for PHP syntax, Composer validation, migrations and Flutter analysis/build.
- Keep production credentials out of Git.

### Phase 2 — Mobile foundation
- Port TGParty Flutter app and its full module/component wiring to Happy Live.
- Preserve the Happy Live login experience and branding while adapting authentication APIs to the new backend.
- Reconcile Happy Live-only UI/assets/features instead of silently dropping them.
- Verify Android, iOS and web builds; document unsupported native-only features on web.

### Phase 3 — Backend modules and admin
- Port and verify all TGParty modules, routes, policies, migrations, jobs, events, notifications and admin functions.
- Verify module dependency ordering and feature switches.
- Ensure every admin operation targets Happy Live's own database and services.
- Integrate Happy Live-only games and features through explicit adapters.

### Phase 4 — Data migration
- Build and test D1-to-MySQL migration scripts against a disposable copy.
- Validate row counts, key relationships, uniqueness, balances/ledger totals, ownership, login and media references.
- Generate a reconciliation report and repeatable rollback procedure.
- Do not cut over until all critical discrepancies are resolved.

### Phase 5 — Acceptance and cutover
- Run automated tests and manual end-to-end tests for login, profile, voice rooms, seats, chat, gifts, wallet/ledger, events, agencies, admin, notifications, realtime and all games.
- Run load/health checks and backup/restore drills.
- Deploy to an isolated staging domain first.
- Switch production only after explicit verification and retain the old Worker/D1 system for rollback.

## Acceptance gates

The migration is not complete merely because files were copied. Completion requires:

- 100% inventory of the source modules/features with a pass/fail status.
- Successful clean install from lockfiles and clean builds.
- All database migrations run on a fresh Happy Live MySQL database.
- No runtime dependency on TGParty domains, databases, credentials or services.
- Happy Live accounts preserved and reconciled.
- Happy Live login remains functional.
- Critical user and admin workflows pass end-to-end.
- Backup, restore and rollback procedures tested.
- No production cutover before the above gates pass.

## Current status

- [x] Confirm source and target repositories.
- [x] Create isolated working branch `feat/tgparty-independent-architecture`.
- [x] Inspect both repository trees and identify the architecture gap.
- [x] Confirm TGParty Laravel/Flutter/MySQL/Redis/Docker baseline.
- [ ] Complete source-to-target inventory and module parity matrix.
- [ ] Port isolated Laravel backend foundation.
- [ ] Port and reconcile Flutter application.
- [ ] Implement and test D1-to-MySQL data migration.
- [ ] Run acceptance tests and stage deployment.
