# Architecture

This is not a tour of the folder tree: `ls` does that better. It is the set of decisions that shaped the base, so that when you
find something that looks odd you can tell whether it is a mistake or a deliberate choice.

The base is a product on its own. It runs, serves its mobile app and its admin panel, and holds nothing that belongs to a feature.
Features are separate packages that are installed into it and removed from it. Everything below is written from that point of view.

## The shape of it

One Laravel application serving three audiences over the same database:

```
Mobile app  ──HTTPS──┐
                     ├──► Caddy ──► appgo-app (Octane/Swoole) ──► MySQL
Browsers (/admin) ───┘        │                    │
                              │                    └──► Redis (queue, cache, locks, sessions)
Mobile app  ──WSS──► Pusher Channels (hosted) ◄── publish ── appgo-app

                   appgo-jobs (queue workers + scheduler + cron) ──► same MySQL/Redis
```

`appgo-app` answers requests. `appgo-jobs` runs everything asynchronous. They are built from the same source with different
Dockerfiles, and they must always be deployed together: the workers execute job classes serialised by the app, so a version skew
between them fails at deserialisation.

## Octane, and what it costs

The app runs on Swoole workers that stay alive across requests. That is where the throughput comes from, and it is also the
constraint behind a lot of otherwise strange code.

- **Anything static or singleton survives the request.** Config mutated at runtime, a memoised registry, a facade root holding a
  user: all of it leaks into the next request, served to a different person. `config/octane.php` (the one file the image ships;
  nothing is copied over it) registers the request-reset listeners plus explicit `warm` and `flush` lists for exactly this, and
  `app/Http/Middleware/OctaneCacheClearing.php` runs first in the web stack to clear the per-request state the panel package parks
  in singletons. The same rule binds every registry described below: it is filled once at boot and keeps no per-request state.
- **Redis is not optional.** `Cache::lock()` and the scheduler's `withoutOverlapping()` only mean anything if every worker, and the
  separate jobs container, sees the same store. With a per-worker `array` or per-host `file` driver the guards silently stop
  guarding, so `AppServiceProvider` upgrades an `array` cache back to Redis when Redis is configured, rather than let a
  misconfiguration pass quietly.
- **Build-time artisan is restricted to file-based work.** The Dockerfiles call `config:clear`, `route:clear`, `view:clear` and
  `view:cache`, never `optimize:clear`: that bundles `cache:clear`, which opens a Redis connection that does not exist during a
  build and aborts before the useful clears run.

Locally, none of this applies: `artisan serve` is one process per request. It is also why an Octane-specific bug can be invisible
on your machine.

## The base and the features

`app/` is the base. `Modules/<Name>/` is one feature (`nwidart/laravel-modules`): its entities, controllers, routes, migrations,
seeders, language files, public files, tests and a `feature.json` that describes it. `modules_statuses.json` is the runtime on/off
state of the modules on one server; it is written by the installer, not by hand, and a server without a feature simply has no
folder for it.

The dependency runs one way. A feature may use the base. The base never names a feature, never imports one, and never asks whether
one is installed. A base with no feature installed has to boot, migrate, seed, serve every route it owns and draw every screen it
owns; `tests/Feature/Migrations/BaseOnlyServesItsAppTest.php` starts a child process with every module off and checks exactly that.
Anything the base needs a feature for, it asks through a place the base owns (below); anything that only a feature uses lives in
the feature.

A feature that uses another feature does it through that feature's public interface, written in its `FEATURE.md` and declared as
`requires` in its `feature.json`. A use that is optional is a place the consuming feature owns, and the other feature registers into
it. The base is never the go-between.

## Places the base leaves empty

The base never grows a branch for a feature. It names a place, gives it a closed shape and its own default, and a feature that is
installed fills the place from its service provider's `boot()`. A feature that is not installed registers nothing, so the answer is
the base's own. Every registry follows the same rules, and the tests hold them: the default belongs to the call site and is never a
fallback for a failure; a key is registered by one owner (a second owner is a `LogicException` at boot, the same owner again replaces
quietly because a provider can boot twice in one process); the closure's exception reaches the caller; and nothing keeps state,
because the worker lives for thousands of requests.

| Place | What a feature adds | Where |
|---|---|---|
| `UserPayload` | its part of the API's user resources, keyed by name, with the resource's own default | `app/Support/UserPayload.php` |
| `UserExtensions` and `User::resolveRelationUsing` | relations, attributes, methods, scopes and mutators on the `User` model, never shadowing what `User` declares | `app/Support/UserExtensions.php` |
| `UserInfoSections` | what a screen loads and lists about a user (`with()` names, after-load steps, named lists) | `app/Support/UserInfoSections.php` |
| `UserColumns`, `UserSettingColumns` | the columns it owns on `users` and `user_settings`; the base answers only the installed ones | `app/Support/UserColumns.php` |
| `ProfileUpdateParts` | its fields and rules in the "edit my profile" request | `app/Support/ProfileUpdateParts.php` |
| `IdentityMethods` | the ways a person is named or found (a number, a handle, a phone) | `app/Support/Identity/` |
| `FeatureCalls` | a small question between features, answered by whichever one owns the data, with the caller's own default | `app/Support/FeatureCalls.php` |
| `FeatureModels`, `NullPorts`, `NullRelations` | the class a feature owns, asked by key; without the feature an empty model, so a base relation over it is empty | `app/Support/` |
| `FeatureRegistrations`, `HomeTabs` | its URL prefixes for the feature-switch guard, its card on the "App features" page, its setting switch, the tabs the app draws | `app/Support/` |
| `PrizeKinds`, `RewardPickers` | a kind of prize, a reward type with its picker | `app/Support/` |
| `PanelSlots` | a piece of a base panel screen: dashboard tabs and sections, settings tabs, portal menu entries, dashboard data endpoints, profile chips and actions, user list filters and form fields | `app/Admin/Support/PanelSlots.php` |
| `ProfileTabs`, `HandleActionRegistry` | a tab of the panel's user profile; what the shared grid executors may run for its screens (fail-closed) | `app/Admin/Support/` |
| `feature.json` panel slots | menu rows, screens, permissions and settings, planted when the feature is installed | `app/Features/PanelSlotsApplier.php` |

The reasoning behind the shape is practical. A boolean or a class name in base code is a dependency nobody can see; a registry is a
list that can be printed (`registered()` reports who owns what), checked for collisions, and emptied by uninstalling.

## What a feature is made of

`Modules/<Name>/feature.json` is the manifest. `app/Features/FeatureValidator.php` is its schema: identity (slug, kind, version),
`requires` / `optional` / `conflicts`, and the slots the feature declares (panel menu, screens, permissions, settings, schedules,
queues, translations, events, ban types, notification types and the rest of `FeatureValidator::SLOTS`). One broken manifest never
takes the others down: `FeatureRegistry` puts it in `failed()` with the reason, and whatever needs it fails with it.

Next to the manifest:

- `CHANGELOG.md`, with a dated block for the version in `feature.json`.
- `Resources/lang`, the feature's own language files and keys. A translation key moves between owners without changing its identity
  through `KeyRelocations` (`Resources/lang-moves.json`), so the app's text for a message never changes when a key changes owner.
- `Resources/public`, the public files the feature owns (`App\Features\FeatureAssets`). They are copied to `public/<same path>` when
  the feature is installed and taken away when it is removed, so a URL that is already stored stays valid.
- `Database/Migrations`, the feature's tables and its guarded additions to shared tables, and `Database/*-columns.json` for the
  columns it adds to `users` and `user_settings`.
- `deploy/supervisor/jobs/*.conf`, the queue workers it needs. `docker/collect-module-supervisor.php` gathers those of the
  enabled modules into the folder the base supervisor file includes, so a base alone has no program for a queue it does not have.
- `Tests/`, the feature's own tests (the `Modules` suite in `phpunit.xml`), and `Tests/Support` for what only those tests use.

A release is signed: `php artisan feature:catalogue <slug> --sign` writes `Modules/<X>/signature.json` (hash, version, release ledger, Ed25519
signature; the base holds only the public key `app/Features/signing.pub`, the private key stays outside the repository). A module whose files differ from its signed version is `STALE` and `FeatureRegistry` drops it, so any change to a
module's files goes with a version bump, a changelog block and a new signature.

## Installing and removing a feature

- `php artisan feature:install <slug> --apply --force --no-interaction </dev/null` (`FeatureInstaller`; without `--apply` it only prints the plan) plans first (dependencies, conflicts,
  validation, pending and destructive migrations) and only then applies: it runs the feature's migrations, plants its panel rows,
  publishes its public files, enables the module and creates its `app_features` row **closed**. Re-running it is safe. A feature
  migration that alters something that existed outside the feature stops the install (`BaseTableChanged`) before the module is on.
- `php artisan feature:open` and `feature:close` flip the row the app reads; a closed feature answers 404 at once.
- `php artisan feature:remove <slug> --apply` (--force when nobody can answer the question) (`FeatureRemover`; without it a dry-run report) **detaches**: the row is closed and the module is switched off, so its
  routes, schedules, listeners and registrations are not made on the next boot. It never runs a DDL statement and never deletes a row:
  tables, rows and permissions stay, and the plan prints exactly what stays. A feature that holds state a removal must not strand
  registers a `RemovalChecks` check (see `docs/MODULES.md`); the base has no list of such reasons.
- `feature:validate`, `feature:cache` / `feature:clear` and `feature:assets` check, freeze and republish what is installed. The frozen registry keeps a hash of the module statuses it was frozen from: a process that runs with other statuses (`MODULES_STATUSES_FILE`, or `modules_statuses.json` edited after `feature:cache`) does not read it, and **until `feature:cache` is run again every request of that process scans all the `Modules/*/feature.json`** (one `Log::warning` per process says so).

Removing a feature is therefore the same state as never having installed it, as far as the base is concerned: the places it filled
are empty again and the base answers with its own defaults.

## The admin panel

`encore/laravel-admin` is mounted for the platform administrators at `/admin`, and `/preview/admin` re-mounts the platform
controllers for a read-only preview session. Other panels (a position's portal with its own login, menu and permissions) are
brought by the feature that owns the position: the feature declares `"provides": {"portals": [...], "positions": [...]}` and
registers its screens, menu entries and permissions into the base's portal framework (`app/Features/FeaturePortals.php`,
`PanelSlots`). The base knows only its own panels.

The panel has one UI kit (`docs/PANEL-UI-KIT.md`). Screens are drawn from kit components, not from copied markup.

Who may enter which door is `admin_users.type`, and the decision lives in one place per surface:

- `app/Admin/Controllers/Concerns/AuthenticatesPanelStaff.php`: panel staff are `type = 'employee'`, and nothing else. It exists
  because `/admin/login` and `/preview/admin/login` had drifted apart, and every portal account could walk into the full panel
  through the second one.
- `app/Http/Middleware/AdminRbacGuard.php`: one choke point on every admin route in every group. Role and permission management,
  the terminal and scaffold tools are super-only; a non-privileged staffer cannot edit a protected account or hand out a privileged
  role; a read-only role is refused every mutating request even if the target controller forgot to check. It is registered on every
  panel stack, because a guard that covers all but one door covers none.

The menu is built from the base's own rows (`AdminMenuRebuildSeeder::tree()`) plus the rows each installed feature planted.

## Realtime

The realtime channel is the hosted Pusher Channels service (no server of ours). The app opens one connection and subscribes to its
own `private-user.{id}` channel (account events, e.g. a ban); the panel's notifications use `admin.notifications`. Features publish
their own events through the same connection and declare them in their manifest.

Private channels are authorized by the application against live data: `POST /api/broadcasting/auth` answers only the channel's own
user and refuses a banned one with `403 {"error":"user_banned"}` (`routes/channels.php`, `RealtimeGate`). The keys (app id, key,
secret, cluster) are the panel's Settings → Third Party Settings → Pusher tab; the app is given the key and the cluster only.

Media streaming is not here. It runs through a separate service, which the app reaches with credentials served from
the panel via `/api/config/settings`. This backend never sees the media path.

## Contended values

The base holds no value that concurrent requests race to change. A feature that keeps one (a counter, a stock, a quota) follows three
rules, and a deviation from them is the kind of bug this codebase has actually shipped.

1. **Atomic.** Every write that belongs together commits in one `DB::transaction`, or none of them do. A `return` inside the
   closure commits.
2. **Locked before the check.** The row is read with `lockForUpdate()` before the sufficiency test. Without it, two
   concurrent requests read the same value and each acts on it once.
3. **Locks are taken in one global order,** the same direction everywhere, so two flows can never form a cycle and deadlock.

A retryable endpoint carries an idempotency key; a client's outbox retries aggressively, and without the key a flaky connection
repeats the action. `AfterCommit` and `TransactionLeakGuard` exist so that a side effect (a push, a broadcast, a job) never runs for a
write that rolled back.

## White-label resolution

Every per-deployment value resolves in the same order:

```
DB setting (admin panel)  →  .env  →  empty
```

The panel wins, so a deployment can be rebranded entirely without a code change or a redeploy, and the `.env` entry is only the
fallback for a setting left blank.

The exception is deliberate: **raw secrets stay in `.env` and are never moved into the database** (`APP_KEY`, the database password,
a feature's secret). A second exception in the other direction: values that would break clients if they changed at runtime
(`SESSION_DOMAIN`, `CORS_ALLOWED_ORIGINS`) are `.env`-only, with no panel field at all. A feature's own settings are rows named
`feature.<slug>.<key>`, planted when it is installed; `SettingsGuard` refuses a key that looks like a secret or is guarded from any
page that is not the one that owns it.

Media URLs are a single source on purpose: `getDriverUrl()` reads the default filesystem disk's `url` and nothing else. A second,
panel-editable `storage_url` once existed alongside it, and a deployment where the two disagreed broke every image: each half
looked correctly configured on its own, which is exactly why it went unnoticed.

## Language

Text lives in the database (`translation_keys` / `translation_values`), read through `DbBackedLoader`, and is edited in the panel
(`/admin/translations`). The files under `resources/lang` are the base's defaults; every feature ships its own under
`Resources/lang`, and `php artisan i18n:sync` loads them. The default language is always complete. A key is owned by exactly one
place, and moving it keeps its identity (`KeyRelocations`).

## Queues

Work is split across named queues by class of workload, not by feature, so one slow category cannot starve another. The base's
workers (`docker/jobs-supervisor.conf`) run the scheduler, the default and notification
queues, media optimisation and the failed-job sweep. A feature that needs a queue of its own declares it in `slots.queues` and ships
the supervisor program in `deploy/supervisor`; installing the feature brings the worker, removing it takes the worker away.

Every worker uses `--max-jobs=1000` so it is recycled periodically and a leak can never accumulate; supervisord respawns it. The
scheduler runs as `schedule:work` in the same container.

The whole set is a hard dependency, not an optimisation. With no worker running, nothing asynchronous happens, and nothing anywhere
reports an error, because the jobs are queued successfully.

## Caching

Two patterns, used consistently:

- **Registries.** Reference data that is read constantly and written rarely (languages, settings, colors) is cached whole and
  invalidated explicitly on write: see `App\Models\Language::registry()` / `flushRegistry()`. Do not add a read path that bypasses
  the registry; it serves stale data on some workers and fresh data on others, which is close to impossible to reproduce.
- **Locks.** Anything that must happen once across all workers takes a `Cache::lock()` on the shared Redis store.

## Deployment model

The shipped path is Docker Compose (`docker-compose.example.yml`): build the images, run migrations, restart. `deploy/admin-menu.manifest`
lists every page the base's admin menu must contain; `php artisan appgo:menu-manifest` regenerates it, and a deploy of your own can
compare the live menu against it.

`VERSION` holds the release number (`1.0.0`), with no commit hash and no date: `docker exec <app> cat /app/VERSION` says which
release an image is. The panel's fragment cache puts the file in its key, so a new release number refreshes the cached markup.
`BUILD_SHA` (written by the export, next to `VERSION`) holds the commit the archive was cut from, so two copies of the same release can be compared.
`tools/export-base.php` writes both (`--release=X.Y.Z`) and also regenerates `docs/API.md` on every export.

A deploy must not overwrite per-server state: `.env`, the `Caddyfile`, service-account JSONs, `docker-compose*` and the PHP ini
files. A deploy that overwrites them takes the site down.

## Tests

The base's tests live under `tests/` (the `Unit`, `Feature` and `Integration` suites in `phpunit.xml`) and must be green on an
install with no feature. Each feature keeps its own tests, and the helpers only they use, inside `Modules/<Name>/Tests`, and runs
them with the base plus itself plus what it `requires`. A test of a feature that sits in `tests/` is in the wrong place.

The API's routing table is frozen per owner: the base's routes in `tests/Integration/Fixtures/api-contract/route-manifest.json` and
each feature's in `Modules/<Name>/Tests/Fixtures/route-manifest.json`. A route that disappears, a verb that is lost, a name that
changes or middleware that falls off fails the test of the one who owns it.

Coverage is concentrated where it earns its keep: the permission gates, sign-in, the settings guards and the places above. It is
not uniform, and it is not a safety net for a broad refactor.

## Where to start reading

| To understand | Open |
|---|---|
| What the app can ask for | `routes/api.php` |
| What a request passes through | `app/Http/Kernel.php` |
| How a feature joins the base | `app/Support/UserPayload.php`, `app/Admin/Support/PanelSlots.php`, `app/Features/FeatureInstaller.php` |
| What a feature's manifest may say | `app/Features/FeatureValidator.php` |
| Who can do what in the panel | `app/Http/Middleware/AdminRbacGuard.php` |
| How realtime auth works | `routes/channels.php`, `app/Services/RealtimeGate.php` |
| How translations are loaded | `app/Support/I18n/DbBackedLoader.php` |
| What a fresh install ends up with | `database/seeders/DatabaseSeeder.php` |
| That the base runs alone | `tests/Feature/Migrations/BaseOnlyServesItsAppTest.php` |
