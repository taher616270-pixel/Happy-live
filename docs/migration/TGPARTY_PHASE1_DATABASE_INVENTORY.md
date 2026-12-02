# TGParty → Happy Live: Phase 1 database and backend migration inventory

Status: discovery plus isolated D1 foundation provisioning. Two TGParty-only D1 resources and their foundation schema were created; no Happy Live production database, credentials, user data, or live deployment was changed.

## Non-negotiable integration boundaries

- Target repository: `taher616270-pixel/Happy-live`, branch `feat/tgparty-ui-adaptation` only.
- Source repository: `taher616270-pixel/TGParty`, branch `main` (read-only source).
- Happy Live's existing D1 schema and data must remain unchanged. Do not add, rename, or alter its tables/columns or run its migrations for this port.
- Happy Live sign-in, session issuance, session storage, and token semantics remain unchanged.
- Do not copy TGParty users, passwords, password hashes, login-provider IDs, Sanctum tokens, Laravel sessions, or admin credentials into Happy Live.
- The internal voice-room screen is explicitly out of scope until the user supplies the requested addition and authorizes that phase.
- No additional production resources, feature-data migrations, deployments, or secrets without explicit review and approval. The user explicitly authorized provisioning the two isolated TGParty D1 databases.

## Repository facts discovered

Source tree: TGParty `main`, recursive Git tree was not truncated.
Target tree: Happy Live `feat/tgparty-ui-adaptation`, recursive Git tree was not truncated.

TGParty backend is a Laravel application, not a small API module:
- PHP requirement: ^8.3.
- Laravel framework: ^13.0.
- Laravel Admin panel: encore/laravel-admin ^1.8.
- Feature modules: nwidart/laravel-modules ^13.0.
- Authentication dependency includes Laravel Sanctum ^4.0.
- Runtime/infrastructure dependencies include Octane, Redis/Predis, Pusher, Firebase, filesystem/S3 support, and MySQL PDO.
- `.env.example` explicitly describes MySQL 8.0 and Redis as required for the documented stack; realtime uses hosted Pusher Channels.
- TGParty's Laravel database config defaults to MySQL and uses utf8mb4.

Inventory counts from the TGParty Git tree:
- 22 feature module directories (20 with migration files; 2 code-only directories).
- 769 PHP migration files inside module migration directories.
- 72 PHP files under the base database/migrations path, including retired migrations and migration support helpers; this is not 72 clean, independently runnable schema changes.
- 201 paths under app/Admin (including directories and files).
- 35 module route PHP files.
- 109 module entity PHP files.

Module migration counts:
| Module | Migration files |
|---|---:|
| AdvancedLogin | 4 |
| Banners | 46 |
| Chat | 62 |
| DailyPrize | 16 |
| Emoji | 9 |
| Events | 22 |
| Gifts | 82 |
| Levels | 37 |
| Live | 16 |
| Mall | 60 |
| Moment | 23 |
| Music | 8 |
| PaymentGateways | 111 |
| Profile | 57 |
| Ranking | 3 |
| SwitchAccount | 3 |
| Themes | 4 |
| VoiceRooms | 112 |
| Wallet | 90 |
| WordFilter | 4 |

## Initial separation classification

### Must not be migrated as TGParty-owned identity/auth data
- TGParty `users` and `user_settings` alterations/additions.
- Login provider identity fields and social-login linking tables that assume TGParty login ownership.
- Laravel/Sanctum personal access tokens, password reset data, login codes, sessions, and account-recovery state.
- Admin staff accounts/credentials and panel authentication/session state.
- Any TGParty migration that changes the shape or behavior of Happy Live's existing login or session tables.

### Candidate feature data for the isolated TGParty database
The feature-owned domains are candidates, subject to a migration-by-migration dependency audit:
- Gifts, wallet/coin ledger, payments and withdrawals.
- Voice-room configuration/data (but not the internal voice-room UI phase yet).
- Chat/private messaging and moderation.
- Profile social graph, follows, blocks and reports.
- Live/levels/ranking/rewards/daily prize/events.
- Banners, emoji, themes, mall/store, music, animated media and word filters.

Candidate does not mean approved for a blind schema replay. Every table must be classified by its columns, indexes, foreign keys, triggers, seeders, model relations, controller usage and admin screens.

## Required identity bridge design

- Preserve Happy Live as the only authority for end-user identity and sessions.
- A trusted server-side adapter must validate a Happy Live session using Happy Live's existing verification path; it must never accept a client-supplied user ID as proof of identity.
- After verification, the adapter passes the immutable Happy Live user ID to the isolated feature service.
- Feature database rows should use a clearly named external identity key such as `happy_live_user_id` (or a mapping table with unique source/target IDs). No cross-database foreign key to Happy Live D1 is assumed.
- Do not persist raw bearer tokens, passwords, or session secrets in the feature database or logs.
- Admin authentication must be designed separately and must not silently inherit TGParty admin credentials.

## Database technology decision — isolated D1 path selected

The user confirmed Cloudflare D1 and instructed execution using isolated TGParty databases. Dedicated production `tgparty-db` (`4580284c-0fba-48a4-945f-8e6996102825`) and preview `tgparty-db-pnc-preview` (`492e356d-f5c5-4380-8da5-b146ae442481`) now exist separately from Happy Live D1.

TGParty's original Laravel/MySQL backend cannot be pointed at D1 directly. Its 769 module migrations and backend services require a deliberate port to Cloudflare Workers + D1, including SQL/schema translation, service and queue/realtime replacements, and redesign of MySQL-specific behavior. No blind replay of Laravel migrations is permitted.

The first isolated foundation migration is now committed at `backend/worker/tgparty-migrations/0001_tgparty_foundation.sql`. It defines only TGParty-owned identity-link, settings, admin RBAC/audit, idempotency, and module rollout foundations. The implementation baseline is `docs/migration/TGPARTY_D1_IMPLEMENTATION_BASELINE.md`.

The existing Happy Live `DB` binding, production D1 database ID, active migrations directory, tables, data, login, and session flow were not modified. `TGPARTY_DB` is configured with separate production and preview database IDs and `tgparty-migrations` as its migrations directory. The foundation SQL has been applied and verified in both TGParty databases only; never apply it through `DB`.

## Next engineering gates

1. Build a complete migration dependency map: enumerate every created/altered table and every user/admin/settings reference; inspect migration inventories/replay files and current schema snapshots.
2. Separate TGParty feature schema from TGParty identity/auth/admin schema; rewrite references to external Happy Live identity keys.
3. Audit Laravel controllers, models, services, events, jobs, storage and admin modules for assumptions about TGParty users and Sanctum.
4. Define a server-to-server identity verification contract against Happy Live's actual session implementation before writing the bridge.
5. Port isolated feature backend and admin functions in dependency order, then integrate Flutter features. Do not touch the deferred internal voice-room screen.
6. Add automated tests proving Happy Live D1 migrations/schema and login/session behavior are unchanged, plus integration tests for identity mapping and feature authorization.
7. Only after explicit approval, provision a separate MySQL database and deploy migrations to a non-production environment first.

## Explicitly not done yet

- Only `0001_tgparty_foundation.sql` has been applied, to the two dedicated TGParty D1 databases. No TGParty feature/data migrations have been run.
- No Happy Live production database has been changed. The only hosted databases created/changed are the two isolated TGParty D1 databases described above.
- No credentials or user records have been copied.
- No TGParty Laravel admin panel or feature code has been claimed as ported.
- No build or integration test has been claimed as passing.

This document is the first committed engineering artifact and the baseline for the complete migration work; it is not a claim that the requested full transfer is finished.


## Schema snapshot and migration hazards (deeper inspection)

TGParty includes a generated MySQL schema snapshot at `assembled/server/database/schema/mysql-schema.sql`:
- 55 tables in the snapshot.
- 7 declared foreign-key constraints in that dump.
- The snapshot contains `DROP TABLE IF EXISTS` statements before table creation. It is a destructive schema-rebuild artifact and MUST NOT be run against Happy Live or treated as a safe additive migration.
- The snapshot includes identity/auth and panel tables such as `users`, `user_settings`, `admin_users`, `sessions`, `personal_access_tokens`, `password_resets`, `auth_email_codes`, `admin_roles`, `admin_permissions`, and related RBAC tables. These remain excluded from the feature-database port unless an isolated, newly designed admin-auth boundary is explicitly approved.
- The seven declared foreign keys include references to TGParty `users` (bans, official messages, user counters, device history, user settings) and internal translation/Telescope relations. This proves that user references cannot simply be copied as cross-database foreign keys.
- The base migration inventory JSON declares 69 migration entries and no known duplicate names. The 72 PHP paths counted earlier also include retired migration files and support PHP helpers, so the two counts intentionally differ.
- TGParty's `users-columns.json` currently declares 27 base-owned user columns. Module-level `users-columns.json` registries add feature-owned columns. This is another reason to avoid importing TGParty's shared `users` table into Happy Live.

### Important migration conversion rule

The isolated database must be built from a reviewed, feature-only schema—not by applying the raw MySQL schema dump and not by blindly replaying all Laravel migrations. Migration history includes alterations to shared `users`, `user_settings`, and `admin_users`, historical cleanup/replay migrations, menu/permission seed changes, and migrations that assume existing production state. The schema conversion must:
1. Keep feature-owned tables and their internal relationships.
2. Replace user/admin foreign keys with explicit external identity columns or isolated admin principals.
3. Preserve money values as exact DECIMAL/integer minor units and audit ledger invariants.
4. Recreate indexes, unique constraints, transaction semantics, and idempotency protections intentionally.
5. Exclude Laravel session/token/password tables and Happy Live auth data.


## Cross-repository identity implementation finding

The actual Happy Live Worker implementation was inspected (not inferred from the Flutter token store):
- `authenticatedUser(request, db)` is a private Worker-side verifier.
- It accepts a Bearer token, hashes it with SHA-256, and looks up `user_sessions.token_hash`.
- It requires `revoked_at IS NULL`, `expires_at > now`, and `users.status = 'active'`; it returns the canonical D1 user ID and Happy ID from the database.
- This verifier is not exported as a reusable public function. Therefore, a separate Laravel service must not try to decode/verify the token independently or read the D1 database directly.
- The safest initial bridge is a narrowly scoped authenticated Happy Live Worker route that calls the existing verifier, then sends only a short-lived signed identity assertion (canonical Happy Live user ID, issuer/audience, issued-at, expiry, nonce) to a private TGParty feature API. The shared signing secret belongs in server-side secrets only. The feature API must validate signature, audience, expiry, replay/nonce policy, and authorization before acting. Raw session tokens must never be forwarded to or stored by Laravel.
- The exact route contract and key rotation/replay protection must be designed and tested before implementation. Do not expose an endpoint that trusts a plain `user_id` request field.

## Feature-owned columns embedded in TGParty users

The feature registries explicitly show that important application state is currently stored as columns on TGParty's shared `users` table:
- VoiceRooms: `online_time`, `now_room_uid`, `lat`, `long`, `room_coins`.
- Wallet: `coin_balance`, `is_leader`, `is_sign`, `img_1`, `points`, `earnings_transfer_enabled`.
- PaymentGateways: `charge_status`, `total_charge_coins`, `sub_charger_coins`, `earnings_transfer_enabled`, `appear_charger_agency`.
- Profile: social counts, `uid`, `country_id`, `gender_chosen`.
- Gifts: `gold`, `stopshow_gift`, `new_gift`.

These columns must not be added to Happy Live's `users` table. During porting, they need to become feature-owned records keyed by Happy Live's external user ID (or a dedicated per-user feature-state table) with indexes and transactional behavior preserved. This affects wallet/gold, gift and payment logic, so those domains require a deliberate data model and ledger review rather than a mechanical column rename.


## Runtime auth and money-domain audit (source code inspected)

### TGParty API authentication is not compatible with Happy Live bearer sessions
Representative Wallet and PaymentGateway API route groups explicitly require:
- `auth:sanctum`
- `checkLatestToken`
- `generalBan`
- `update.last.seen`

The TGParty `CheckLatestToken` middleware enforces a one-device/latest-token rule using Sanctum's current access token, token IDs and a cached latest token ID. It also writes device history. This behavior must not be carried over to Happy Live or applied to Happy Live sessions. It is a TGParty session policy, not just a generic authentication check.

**Porting rule:** replace the Sanctum guard and TGParty session middleware at the service boundary with the signed, short-lived Happy Live identity assertion described above. Reimplement only the relevant feature-level ban/authorization behavior against feature-owned records, without touching Happy Live session state or forcing a TGParty single-device login rule.

### Wallet and payment are tightly coupled to TGParty's User model
The inspected `Modules/Wallet/Entities/UserWallet.php` maps to `users_wallets`, has a `user_id` fillable field, and declares a direct Eloquent `belongsTo(App\\Models\\User::class)` relation. This is representative of the hidden coupling that must be removed across all feature models and services.

The Wallet API exposes coin logs/reports and user-to-user transfers; its admin route group exposes finance dashboard cards, wallet logs and withdrawal screens. PaymentGateway API routes include coin package listing, purchase initiation and payment history; payment initiation is feature-gated. Admin routes include charge-agent switches and regional charge reports.

**Money-domain safety requirements before implementation:**
- Inventory every balance mutation and identify the authoritative ledger table and all side effects.
- Preserve decimal precision, transaction boundaries, idempotency keys, duplicate callback protection, refunds, chargebacks, agency commissions and withdrawal state transitions.
- Never trust a client-provided amount, balance, sender ID, recipient ID, agency role or payment status.
- Payment provider callbacks must be signature-verified and idempotent, and must remain able to settle already-started payments if a purchase feature is later disabled.
- No live payment gateway keys, webhook URLs, bank/withdrawal settings, or financial records are copied or activated as part of code migration.
- Run financial reconciliation tests against synthetic fixtures only before any sandbox provider test.

### Admin panel is a separate application surface, not just a Flutter admin page
The inspected module admin routes use Laravel web sessions and middleware including `admin`, `admin.access`, `adminIp`, `multiLanguage`, and `admin.rbac`. Wallet's panel includes finance dashboard cards and withdrawal aliases; PaymentGateway's panel includes charge settings and agent controls. These cannot be safely represented by copying route files alone.

**Porting rule:** reproduce the complete admin capability inventory (screens, actions, filters, exports, reports, permissions, audit trail and settings) behind a separately defined admin auth boundary. Keep admin identities/credentials isolated; do not import TGParty staff passwords or sessions, and do not weaken Happy Live's existing admin permission model.

## Implementation gate status

| Gate | Status |
|---|---|
| Source/target branch identification | Done |
| Initial source schema and module migration counts | Done |
| Happy Live session verifier inspection | Done |
| Feature-owned user-column examples | Done |
| Representative API/admin route and middleware audit (Wallet, PaymentGateways, Gifts) | Done |
| Full 20-module migration dependency graph | Not yet complete |
| Full admin screen/action/permission/report inventory | Not yet complete |
| Feature-only MySQL schema and migration rewrite | Not started |
| Signed identity bridge code and tests | Not started |
| Laravel service port and admin port | Not started |
| Flutter API integration | Not started |
| Build, static analysis, integration and regression tests | Not run |

Do not mark the migration complete or deploy until all remaining gates have been completed and independently reviewed.


## Concrete migration samples inspected

The following source migrations were opened and reviewed directly:

| Source migration | Finding | Required treatment |
|---|---|---|
| Wallet `2022_11_18_030160_add_the_wallet_columns_to_users.php` | Adds `coin_balance`, `is_leader`, `is_sign`, `img_1`, `points`, `total_points` to TGParty users | Do not add to Happy Live users; move into feature-owned state/ledger model |
| PaymentGateways `2022_11_18_030168_add_the_payment_gateways_columns_to_users.php` | Adds `total_charge_coins` to TGParty users | Move to payment aggregate keyed by external Happy Live ID |
| Gifts `2022_11_18_030162_add_the_gifts_columns_to_users.php` | Adds `room_coins`, `flowers`, `flowers_value`, `gold` to TGParty users | Re-model as ledger/aggregates; exact precision and transaction rules required |
| Wallet `2023_09_13_104046_create_core_wallets_table.php` | Creates wallet definitions with integer coin amounts | Feature-owned table; inspect all related transaction and balance services before port |
| Wallet `2025_07_08_133452_create_core_wallet_transactions_table.php` | Uses string `from_wallet`, `to_wallet`, `admin_id` with `constrained()` calls | Migration needs schema correction/review; do not blindly replay. Admin references must be re-keyed |
| VoiceRooms `2022_11_23_043232_create_rooms_table.php` | Room schema contains owner `uid`, status, room configuration, moderation and microphone state | Voice-room UI remains deferred; backend schema and authorization still require later separate approval |
| Profile `2022_11_23_002846_create_follows_table.php` | Stores `user_id` and `followed_user_id` as unsigned IDs | Convert both to external Happy Live identity IDs and add reviewed composite uniqueness/indexes |
| Chat `2024_01_08_090959_create_chat_messages_table.php` | Has FK from `chat_messages.user_id` to TGParty `users.id` with cascade delete | Remove cross-auth FK; preserve sender identity as external immutable ID and define deletion/privacy retention behavior explicitly |

### Key data-integrity issue discovered

The original TGParty wallet/gift system stores spendable balances and earnings partly as columns on `users`, while other modules maintain separate transaction/log tables. A safe migration cannot merely create equivalent tables and initialize balances. It must reconstruct the balance authority, identify every writer (gift send/receive, room revenue, top-ups, transfers, withdrawals, admin adjustments, refunds), and prove that the resulting ledger and aggregate reconcile. No balance schema has been generated yet because the source-of-truth and mutation paths must be fully traced first.

Likewise, social graph and chat tables contain user IDs that were meaningful only in TGParty's identity namespace. Reusing those numeric IDs as Happy Live IDs without a verified mapping would risk cross-account data disclosure. All references must be translated using an explicit mapping, never by assuming numeric IDs coincide.
