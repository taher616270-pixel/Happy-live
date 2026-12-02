# TGParty administration panel audit and Happy Live port plan

Status: source-side inventory and target-side architecture audit. This is not a claim that the TGParty panel has been ported.

## Repositories and safety boundary

- Source: `taher616270-pixel/TGParty`, `main` (read-only).
- Target: `taher616270-pixel/Happy-live`, `feat/tgparty-ui-adaptation`.
- The existing Happy Live admin UI, login, admin sessions, D1 schema, and production deployment are not replaced by this audit.
- TGParty admin users, password hashes, web sessions, CSRF state, Laravel cookies, Sanctum tokens, and IP allowlists are not portable credentials and must not be copied.
- The source Laravel Admin panel is not a static HTML bundle. Its behavior depends on Laravel routes, middleware, model policies, menu registries, form/grid classes, custom fields, jobs, translations, storage, and module services. Copying Blade/CSS/JS alone would create a nonfunctional and unsafe imitation.
- Voice-room internal UI remains explicitly deferred by the user. Its admin/backend inventory is documented only; no room UI port is authorized by this phase.

## Measured source inventory

The recursive TGParty `main` tree was read from GitHub and was not truncated:

| Surface | Observed count | Interpretation |
|---|---:|---|
| All files in source tree | 10,210 | Recursive Git tree blobs |
| `assembled/server/app/Admin/` | 186 | Admin framework code, controllers, fields, grids, middleware, support, screens, etc. |
| `assembled/server/app/Admin/Controllers/` | 44 entries | Includes nested directories; not 44 independent screens |
| `assembled/server/Modules/*/Admin/` | 114 | Module-owned admin controllers, screens and helpers |
| Module `Routes/admin.php` or `Routes/web.php` | 12 | Route files found by exact tree-path filter |
| Module route PHP files overall | 35 | Includes API, channels, web and admin route files |
| Base admin menu manifest | 24 lines | Includes root and menu group entries |
| Menu-order manifest | 24 rows | Ordered groups and children; includes dashboard and developer tools |

The earlier broad `app/Admin` path count was 201 because it counted directory paths as well as files. The 186 figure above counts files only. These numbers are different measures, not conflicting inventories.

### Base platform menu captured from source manifests

The source panel has these top-level areas and screens (the menu-order manifest is the ordering source):

- Dashboard.
- Users: users, user statistics, deleted accounts, bans.
- Notifications: notification templates.
- Users & Permissions: admin users, roles, operation log.
- Settings: general settings, third-party settings, languages, pages, app features, default screen settings, account settings.
- For Developers: menu order, task queue, Kit Library dashboard elements, App Kit Library.

The separate deployment manifest also includes queue monitor, app features, app kit library, settings, bans, deleted accounts, statistics, and the RBAC administration URLs. The runtime screen registry and feature gates remain authoritative; manifests are inventory inputs, not a substitute for route authorization.

### Module feature-manifest registry

The 22 module `feature.json` manifests were parsed into four machine-readable registry batches:

- `tgparty-screen-registry-01.json`
- `tgparty-screen-registry-02.json`
- `tgparty-screen-registry-03.json`
- `tgparty-screen-registry-04.json`

Together they declare **79 module-owned admin screens and 248 module permission keys**. These are manifest declarations, not proof that every screen is active or every permission is enforced on every route. The base Laravel Admin platform screens are separate. See `TGPARTY_FEATURE_SCREEN_REGISTRY_INDEX.md` for the index.

### Module-owned admin surface located in source

Admin code is not limited to the base `app/Admin` directory. The tree includes, among others:

- Banners: banners, banner requests, country banner and home-carousel administration.
- AdvancedLogin: login-method setup (not a reason to import TGParty login identity).
- Levels: level settings, bulk operations, grants, interval/reward history, VIP controls.
- Live: stream administration, reports, engine settings and regional/country portals.
- Mall: wares/products, store types, tabs and dedication controls.
- PaymentGateways: charges, packages, coins, reports, refunds, held orders, agencies, withdrawals, regional charging and gateway settings.
- Profile: profile settings and reports; personal-data country administration.
- Themes: theme administration.
- VoiceRooms: room/category/settings/report/ban/filter/VIP screens and portal-specific screens (deferred for UI integration).
- Wallet: wallet settings, coin reports, earned revenue, balance deductions and transfer switches.
- WordFilter: sensitive-word administration.

Some modules expose admin screens through `Routes/web.php`, provider registration, portal screen registries or feature manifests rather than a file literally named `admin.php`. The 12 route-file count must therefore not be read as a count of all admin screens.

## Admin security and behavior that must be preserved

The source base route group uses the following middleware in its panel paths:

- `web`
- `admin`
- `admin.access`
- `adminIp`
- `multiLanguage`
- `admin.rbac`

The panel has multiple portal/account types and menu visibility is not authorization. Source code explicitly describes menu visibility as UX only; write operations are enforced server-side and page access is separately checked. Feature closure/gating also affects whether a screen appears.

Port requirements:

1. Server-side admin authentication remains separate from end-user Happy Live sessions.
2. Resolve the admin principal and role from a verified server-side admin session; never accept role, admin ID, or permission lists from browser JSON as authority.
3. Enforce permissions on every read/write endpoint, including exports, bulk actions, AJAX endpoints, nested resources, and dashboard data.
4. Treat menu visibility as presentation only. A hidden button or menu item is not a security boundary.
5. Record actor, action, target, outcome, timestamp, and safe metadata in an append-only audit trail for sensitive writes.
6. Re-check object ownership and scope server-side (country/region/agency/portal restrictions); do not trust row IDs or scope values from the browser.
7. Validate and bound pagination, filters, sorting, uploads, file types, text lengths and bulk operation sizes.
8. Protect state-changing browser requests against CSRF if cookie sessions are used; if bearer sessions are used, keep tokens out of URLs and logs.
9. Use idempotency keys for retries of financial or other non-repeatable actions.
10. Never port Laravel's session/cookie/CSRF implementation into a Worker by copying middleware names or templates. Re-implement equivalent guarantees in Worker contracts and tests.

## Target Happy Live admin architecture observed

The target already has a distinct admin application at `frontend/web/admin/index.html` and Worker API routes in `backend/worker/src/index.ts`. The target's existing admin authentication and roles are documented in `docs/admin-dashboard-status.md`:

- Admin accounts, roles and sessions are separate from ordinary users.
- Admin login uses `POST /api/v1/admin/auth/login`; the Worker hashes session tokens and enforces expiry.
- Current roles are `owner`, `admin`, and `moderator`; the Worker resolves roles from D1, not browser-supplied role values.
- Existing dashboard, statistics, users, account status, kick, rooms, moderator assignment, audit, room moderation and Agora functions have real API contracts.
- The existing sign-in page and admin session behavior must remain intact.

Therefore the TGParty panel should be ported as a new feature area inside the existing Happy Live admin application, not by replacing its login page or installing Laravel Admin. The existing target admin API and UI are the integration host.

## Porting plan by risk and dependency

| Workstream | Source area | Required target treatment | Gate |
|---|---|---|---|
| Panel navigation and screen registry | Base menu, menu order, portal screens, feature manifests | Add TGParty navigation sections to existing admin UI; derive visible items from server-provided capabilities | First |
| Base dashboard and operational reports | MainController, statistics, dashboard cards, operation log | Rebuild Worker read models from verified target data; no fabricated metrics | After endpoint inventory |
| Admin users, roles and permissions | Auth/RBAC controllers, middleware, menu permissions | Map into existing Happy Live admin account/session model; no imported TGParty principals | Dedicated authorization tests |
| General settings, languages, pages, notifications | Base controllers and settings screens | Port only settings owned by TGParty feature DB; avoid target auth/config collisions | Schema ownership review |
| Banners and themes | Banners, Themes | New TGParty-owned tables; asset ownership and user references converted to external Happy Live IDs | Identity/media review |
| Levels, ranking, rewards, daily prize, events | Corresponding modules | Rebuild calculations, schedules and grants with idempotent Worker operations | Logic parity tests |
| Mall and profile/social tools | Mall, Profile, Moment | External identity references; moderation, ownership and storage boundaries | Data model review |
| Chat and live stream controls | Chat, Live | Replace Laravel broadcasting/Redis/provider assumptions with explicit Worker/realtime/provider contracts | Realtime/security review |
| Gifts and room economy | Gifts, Wallet dependencies | Ledger-first design; no balance writes until all writers and reversal paths are inventoried | Financial invariant tests |
| Payment gateways, topups, withdrawals, agencies | PaymentGateways | Provider-specific signed callbacks, state machine, reconciliation and separate audit | Sandbox and finance approval |
| VoiceRooms admin and internal UI | VoiceRooms | Inventory only; internal room UI remains paused | User authorization required |

## Known non-portable dependencies

- Laravel Admin resource controllers, Blade views, Form/Grid abstractions, policies, middleware, and service container.
- MySQL-specific migrations, SQL behavior, decimal handling, foreign keys, and migration history.
- Redis cache/session/queue assumptions, Octane lifecycle, Pusher Channels broadcasting, Laravel events/jobs/scheduler.
- S3/Firebase/provider integrations and their credentials/configuration.
- TGParty user/admin numeric IDs and role bindings.

Each must be replaced with an explicit target-side contract. A route or page is not considered migrated until its UI, API, authorization, validation, persistence, audit behavior, and tests all exist.

## Immediate next implementation gates

1. Convert the source screen/route/controller inventory into a machine-readable screen registry with source path, module, read/write operations, permission slug, data dependencies, and risk.
2. Compare every source screen against the current target admin pages and endpoints to identify true gaps rather than duplicating existing Happy Live capabilities.
3. Add TGParty admin capability metadata to the isolated TGParty module registry, but keep all modules disabled until their backend and tests are complete.
4. Port a low-risk read-only catalog screen first, behind a dedicated feature capability and target admin authorization check.
5. Add contract tests for unauthorized access, forged roles, cross-scope access, audit events, pagination limits, and no access to Happy Live D1 from TGParty feature repositories.
6. Port financial and identity-sensitive screens only after their independent schema and service contracts pass review.

## Explicitly not done

- The TGParty admin UI has not been copied or declared complete.
- No TGParty admin login, account, password hash, cookie, session, CSRF token or role binding has been imported.
- No TGParty admin page has been enabled in the live Happy Live console.
- No financial, payment, wallet, agency or withdrawal endpoint has been ported by this audit.
- No VoiceRooms internal UI has been changed.
- No Happy Live D1 schema, login flow, or production deployment has been changed by this audit.
