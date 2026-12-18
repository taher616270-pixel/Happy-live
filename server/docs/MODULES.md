# Building a feature

A feature is a folder under `Modules/<Name>/` (`nwidart/laravel-modules`) that is installed into the base and removed from it. The
base never names it, imports it or asks whether it is installed; the feature reaches into the base through the places the base
leaves open (see `ARCHITECTURE.md`, "Places the base leaves empty"). This page is the checklist for making one.

## 1. The folder

```
Modules/<Name>/
  module.json                 name, alias, the service provider(s)
  feature.json                the manifest (section 2)
  FEATURE.md                  what it does, what it needs, how it joins the base, how it is removed
  CHANGELOG.md                a dated block for every released version
  composer.json
  Providers/<Name>ServiceProvider.php   registers everything the feature adds, from boot()
  Providers/RouteServiceProvider.php    mapApiRoutes() and mapWebRoutes()
  Entities/ Services/ Http/ Admin/      the feature's code
  Routes/api.php  Routes/web.php
  Database/Migrations/                  its tables and guarded additions to shared tables
  Database/users-columns.json           columns it adds to `users` (and user-settings-columns.json)
  Resources/lang/{en,ar}/ and {en,ar}.json   its words, asked for as `<alias>::group.key`
  Resources/lang-moves.json             keys it took over from another owner (section 6)
  Resources/public/                     public files it owns (section 7)
  Resources/views/
  deploy/supervisor/{jobs,workers}/*.conf   queue workers it needs
  Tests/{Feature,Unit,Fixtures,Support}
```

The namespace is `Modules\<Name>`, autoloaded by `composer.json` (a new module only needs `composer dump-autoload`).

### Composer packages

A feature lists the packages only it uses in its own `Modules/<Name>/composer.json` (`require`). The root `composer.json` carries
`wikimedia/composer-merge-plugin` (`extra.merge-plugin.include: Modules/*/composer.json`), so the packages of the modules that are
present are installed with the base's own, and a base without that module never asks for them. A package shared by two features is
declared in both. Packages that ship Laravel auto-discovery (providers and aliases) are not listed in `config/app.php`; their config
overrides live in the feature (`Modules/<Name>/Config/`, merged by its provider).

One exception stays in the root: `extra.google/apiclient-services` (the list of Google API services kept in vendor). Composer does not merge `extra` of the features, and `google/apiclient` is a base package (the FCM access token), so an empty list would make the cleanup step skip and install every Google service (hundreds of MB) on each install. The list names `FirebaseCloudMessaging`, the one Google API the base itself talks to (push notifications), so the base names no feature's service.
`composer.lock` is the lock of the tree it was generated on. After adding or removing a module (or its `require`), refresh it with
`composer update wikimedia/composer-merge-plugin --no-scripts` (run it twice the first time: the plugin is active from the second run).
A distribution without `Modules/` regenerates its lock the same way, which drops the feature packages.

Adding a feature to a tree whose lock does not list its packages (a distribution that dropped them): put the module in `Modules/`, run
`composer update <package> --no-scripts` for each package the install names (it adds that package and what it needs, every other locked version stays),
commit `composer.lock`, then `feature:install`. Three places refuse a gap instead of letting the feature fail at run time with "Class not found":
the contract item `packages` (`feature:contract`, `feature:validate`, the signing), `feature:install` (the lock, and `vendor` when the lock was
updated but `composer install` was not run) and the image build (`tools/feature-packages.php`, after `COPY . /app` in both Dockerfiles).
Only the packages of the modules that are on disk are in the lock, so nothing is installed for a feature that is not there.

A route file is wrapped by its provider in `Route::middleware(...)->namespace('Modules\<Name>\Http\Controllers')`. Do not put a
`namespace` inside the route file: Laravel merges the two and the controller class stops resolving. Write `Controller::class`.

## 2. feature.json

`app/Features/FeatureValidator.php` is the schema; `php artisan feature:validate <slug>` runs it without booting anything. The
identity block is `contract`, `slug`, `kind` (a feature, or an `addon` with a `parent`), `version` (`major.minor.patch`), `name` and
`description` (translation keys of the feature's own namespace, never free text), `namespace`, and optionally `app_switch` (the
feature's own slug or `slug.something`), `icon`, `capabilities`, `min_app_version`.

Dependencies are explicit:

- `requires`: the base (`base:<component>@<level>`, below) and other features (`other@^1`). A feature that uses another feature's public
  interface must require it.
- `optional`: a feature it can use when present. Optional use goes through a place the consumer owns, never through the other
  feature's classes.
- `conflicts`: features it cannot live beside.
- `requires_services`: the outside services the base configures and the feature cannot work fully without, for example `["pusher"]`. It is not a
  dependency on a feature: the feature installs anyway, `feature:install` prints a warning when a service is not set up, and the panel's Features page shows
  a "Requires" badge and a link to the settings page. A key the base does not know (`App\Support\ExternalServices`) is refused by `feature:validate`. See `docs/FEATURE-CONTRACT.md`.

**What the base offers (`base:<component>@<level>`).** The base keeps a table of its components and the level of each (`App\Features\BaseCapabilities::LEVELS`):

| Component | Level | What the level has |
|---|---|---|
| `users` | 1 | the `users` table and the `User` model with the places a feature extends it through |
| `auth` | 1 | the sign-in methods (`LoginMethod`, `BindsIdentity`, `AuthMethodRegistry`) |
| `settings` | 1 | the settings store (`Setting`, `SettingsService`) and the panel's settings pages |
| `notifier` | 2 | 1 = `Notifier::send` and the inbox; 2 = `opts.replace` (a notice that repeats updates the earlier row instead of adding one) |
| `version_payload` | 3 | 1 = `VersionPayload::register/value/all/nested`; 2 = `VersionPayload::takeOver` (the key moves to the feature that took it over whichever provider boots first; the older owner's `register` is ignored with a warning); 3 = a key is sent only when announced (`register(..., public: true)` or `LEGACY_PUBLIC_KEYS`), and no secret-named key leaves the public answer at any depth (`withoutSecrets`) |
| `boundaries` | 1 | `App\Support\Boundaries` (`today()`, `startOfDate()`, `range()`, `window()`): the day from 00:00 GMT, the week from Sunday, the month, with no setting; the `->atUtcDay()` schedule macro; the `week_cutover` of a server whose old week was not Sunday |
| `stream_engine` | 1 | what the voice rooms and the live streams share: `App\Contracts\StreamEngine` (engine port; no engine = `NullStreamEngine`), `App\Support\StreamData` and `PushStreamDataJob` (data channel), `UtdStreamWebhookReceived`, `App\Contracts\GiftRooms` (+ `GiftRoom`) and `StreamPkBattles` |

A feature writes the lowest level that has everything it uses, for example `"requires": ["base:users@1", "base:notifier@2"]`. A level only goes
up, and a level includes everything of the levels below it. The commit that gives a component a new capability raises its level in `LEVELS` and in
the table above; a feature that uses the capability then names the new level. A base that is older does not take the feature:

- `feature:install` stops the plan with a sentence in the console's language ("The feature … needs notifier at level 2 from the base, and this base
  has level 1. Update the base first.") before any migration runs, for the feature and for anything it requires;
- `feature:upgrade` refuses an installed feature the same way and plants nothing for it;
- the registry leaves an installed one out of `all()` and keeps the sentence in `failed()`, which `feature:cache` prints and `feature:validate`
  prints and fails on.

A `base:` entry that is not written `base:<component>@<level>` (a name in lower case and a whole level from 1), or that sits in `optional` or
`conflicts`, is an error in the manifest, caught by `feature:validate` and by the registry. Writing a new level in a feature's `requires` is a change
of the feature: raise its version, add the dated block to its `CHANGELOG.md` and sign it (section 9).

`provides` lets a feature bring a panel or a position of its own: `{"portals": ["x"], "positions": ["x"]}`. Only a signed first-party
feature can provide a name, and any manifest may then name that portal or position in its panel slots.

**Scoped portals (the `tenant` flag).** A portal registered with `tenant => true` (`AuthenticateWeb::registerPortal`) is a role portal whose
accounts form a tree: its first account type is the root, its other types are the root's sub-accounts, and the records it sees are narrowed
to the areas (the territories) the account owns (`PortalScope`, the `AdminRecordScope` contract). The base defines this shape only; it names no
area, region or country. A feature that has such a territory binds `AdminRecordScope`, and a base without one has no scoped portal and no area
to carve, so a platform account reaches everything. The flag keeps its name because the identifiers built on it (`tenantTypes()`,
`tenantSegments()`, `PortalScope::tenantTeam()`) are used by installed features.

`slots` is what the feature adds. The official names are `FeatureValidator::SLOTS`: `routes`, `data` (tables, columns it alters,
legacy migrations), `panel_menu`, `panel_screens`, `panel_permissions`, `panel_settings`, `panel_profile_tabs`, `panel_assets`, `handle_actions`,
`schedules`, `queues`, `events`, `translations`, `translatable`, `realtime_events`, `components`, `hooks`,
and the app-facing ones (`bottom_nav`, `home_sections`, `profile_tabs`, `settings_entries`...). A migration that writes into a shared
table declares it in `slots.data.alters` with the reason; one that alters a column or key of a base table is refused at install.

A menu entry of `slots.panel_menu` may carry `"platform_only": true` (a page only the platform administrator opens: the `*` grant, as a coin price or a wallet freeze). The sidebar draws it for
the administrator role and for a role holding `*`, and for nobody else: a role binding or a permission of the same name does not show it (`MenuVisibility`, the uri names the row, so a rebuilt
menu keeps it). The entry then declares no permission (`feature:contract` takes it), and the page itself still checks `*` in its controller: the sidebar is not the guard.

Panel files of a feature (`slots.panel_assets`): `{"css": ["css/x.css"], "js": ["js/x.js"]}`. Each value is a path inside `public/` of a
file the feature ships in `Resources/public/` (published by `FeatureAssets::publish`). The validator refuses `..`, a link, `//`, an absolute path
and any extension but the list's own (`.css` / `.js`). The layout loads them once, after the base bundles, for the enabled features only
(`App\Admin\Support\FeaturePanelAssets`), with the file's modification time as the version. A feature never calls `Admin::css/js` itself.

After-install hook (`slots.hooks.after_any_install`): `{"after_any_install": ["<slug>:<command>"]}`. `feature:install` runs each listed command once, in a
PHP process of its own (`php artisan <command> --no-interaction`, 120 seconds), after the last feature of the plan is installed, so the command sees every
feature that is now on. Only the features that are switched on count. The validator refuses a command that does not start with the feature's own slug and a
colon, one the module does not register, a second copy of the same command and any hook name but `after_any_install`. The result is in
`after_install` of what the install returns (`{command: {ran, ok}}`); a command that fails or times out is a warning in the log, not an error, so the
command must be idempotent. Nothing runs under phpunit unless a test hands the installer a runner (`FeatureInstaller::runHooksWith`).

The base knows no feature's vocabulary. A feature that needs a `slots.<name>` key of its own registers it from its provider with
`ManifestSlots::register(<slug>, <name>, 'list'|'object', <rules>)` and brings the rules that check the shape of the value; a manifest
that carries a slot nobody registered is an `unknown_slot` violation. In the same way a feature that keeps state a removal must not
strand registers a `RemovalChecks::register(<slug>, fn ($slug, $manifest) => ['blockers' => [...], 'notes' => [...]])` check that
`feature:remove` runs: each blocker refuses the removal, each note is printed in the plan.

Panel rows follow insert-if-missing (`app/Features/PanelSlotsApplier.php`): a permission key starts with `<slug>.`, a setting is
stored as `feature.<slug>.<key>`, and a key that is guarded (`"guarded": true`, or named by a feature through `registerSensitiveWords`) is refused. Removing the feature deletes none of them; the menu
rows are hidden while the module is off.

## 3. Joining the base from the provider

The provider's `boot()` registers into the base's places. A feature that is not installed registers nothing, so the base answers
with its own default. Pick the place by what you add:

| You add | Register with |
|---|---|
| a part of an API user resource | `UserPayload::register('key', '<slug>', fn ...)` (design and rules: [design/user-payload.md](design/user-payload.md)) |
| a relation, attribute, method or scope on `User` | `User::resolveRelationUsing`, `UserExtensions::attribute/method/scope/mutator/append` |
| what a screen loads about a user | `UserInfoSections::relations/afterLoad/list` |
| fields in "edit my profile" | `ProfileUpdateParts::register` |
| a way a person is named or found | `IdentityMethods::register` |
| a piece of a panel screen | `PanelSlots::register('<place>', 'key', '<slug>', [...])` |
| a tab of a user's panel profile | `ProfileTabs::register(...)` |
| what the shared grid executors may run | `HandleActionRegistry::register('<slug>', [...])` |
| a feature switch, its URL prefixes, its app card | `FeatureRegistrations::guard/settingSwitch/appSetting` |
| a column of `users` / `user_settings` | `UserColumns` (the json file) / `UserSettingColumns::enable('<slug>')` |
| a prize kind, a reward type | `PrizeKinds`, `RewardPickers` |
| the model class others ask for by key | `FeatureModels::register` |

Every registry has the same rules: one owner per key (a second owner is a `LogicException` at boot, the same owner again replaces
quietly), the default belongs to the asker and is never a fallback for a failure, exceptions reach the caller, and closures keep no
state because the worker lives for thousands of requests.

### Shared helpers the base keeps

Classes a single feature uses live in that feature. These stay in the base because several features use them and none of them names a
feature; a feature that needs something special registers it rather than editing them:

| Helper | What it is for |
|---|---|
| `App\Helpers\WebPHelper` | upload an image as WebP; `registerQuality('<type>', n)` gives a picture type its own quality (default 80) |
| `App\Services\ActionAbuseGuard` | rate guard for repeated actions per user (strikes, then a block) |
| `App\Services\Media\InterventionImage`, `VideoUpload` | image tiling and the sniff-then-hash video upload |
| `App\Http\Resources\Api\V1\ShortUserResource`, `ShowUserResource` | the base user cards; features add keys with `UserPayload::extend('short_user' / 'show_user', ...)` |
| `App\Support\RewardExpireDays`, `App\Services\Rewards\RewardSource` | the day-count expiry and the origin of a reward grant (the reward engine is the base's, each reward type is registered by its owner) |
| `App\Support\EffectSwitches` | the per-user switches (`user_settings` columns) a feature registers |
| `App\Events\UserStatus` | pushes a user's status flags to his own app (the flags are the features') |
| `App\Admin\Support\AccountPickers`, `LocalizedImageUploads`, `ReportRequestGuard` | panel form and report helpers |
| `App\Admin\Controllers\LegacyPanelRedirectController` | keeps a renamed panel URI answering (six features use it) |
| `translateCategory()` | `[value => translated value]` for an option list |
| `App\Support\Seeding\JsonCatalog` | idempotent seeding of a catalogue from a JSON file (used by 4 features' catalogue seeders) |
| `App\Admin\Widgets\InfoBox` | the dashboard stat box (used by 4 features' home screens) |
| `App\Admin\Support\MediaTypeForm` | detects the picture type of an uploaded file on a form (used by 6 features) |
| `App\Admin\Controllers\Concerns\DeletesStoredMedia` | removes a stored media file when its row is taken down (used by 3 features) |
| `App\Admin\Support\PanelActor` | the signed-in panel actor and the platform-admin check, safe under Octane (used by 2 features) |
| `App\Admin\Support\RewardKind`, `RewardKinds` | the registry of reward kinds the super-package screen offers; each kind is registered by its owner (7 features) |
| `App\Features\RewardTypes` | the general registry of reward types; each owner registers its own type, no type name lives in the base |

### Colors: zero fixed colors

A feature is complete only if it follows the app's color system and the panel's color system, with no fixed color in any of its files. Every
color of the app comes from the control panel (Settings > App colors), by **role**, for the light and for the dark look; colors have
nothing to do with themes (a theme is only the shape of a screen).

- **App (Flutter):** read the role, never a value: `AppRole.surface`, `AppRole.textPrimary`, `AppRole.accent`, `AppRole.onAccent`, `AppRole.danger`,
  `ColorManager.palette.border`... The roles and their names are in `App\Support\PanelPalette::ROLES` (`GET /api/colors` serves them as `data.palette.light`
  and `data.palette.dark`, computed from the six colors of Settings > App colors). `Color(0x...)` and `Colors.xxx` are not allowed in a feature's files; a shade is derived from a role
  (`AppRole.accent.withValues(alpha: 0.2)`, `ColorManager.inkOn(surface)`).
  ```dart
  Container(color: AppRole.surface, child: Text(title, style: TextStyle(color: AppRole.textPrimary)))   // not Colors.white / Colors.black
  ```
- **Panel (web):** the kit only: `components/panel`, its tones (`badge`, `stat-card tone`) and tokens. A hex colour in a view is refused by the
  `ui_kit` item of `feature:contract` (`hex_colour`).
- **A surface with no role yet:** ask the base for a new role (a line in `panel-colors.json` plus its two values); never put the value in the feature.

The color check is not part of `feature:contract` yet: it comes in one feature at a time, when the feature is certified.
## 4. Talking to another feature

- A small question or step: `FeatureCalls::register('area.what', '<slug>', fn ...)` in the owner, `FeatureCalls::call('area.what', $default, ...$args)` in the
  asker. The name is the owner's public interface and is written in the owner's `FEATURE.md` with its arguments, its answer and
  what an asker should answer when the owner is absent. `FeatureCalls` is for features. The base uses it for one thing only: to ASK a question whose
  answer a feature owns because the base cannot know it (`user.gender_locked`, `login.bind_asks_missing_method`). The name of such a question is
  written next to the place that asks, with its argument and its answer, and the base keeps its own default for "nobody answers".
- A bigger surface: a contract (interface) in the owner's folder with a null implementation that travels with it. The consumer
  declares `requires` when the use is mandatory; when it is optional, the consumer owns a place and the owner registers into it. A
  null implementation is never resolved from a feature that is not installed.
- An add-on that puts a relation on its parent's model: `ModelExtensions::relation('area', 'name', fn ...)`.

## 5. Migrations

They live in `Database/Migrations`. A migration that touches a shared table must be guarded (`Schema::hasTable` / `hasColumn`) so it
is a no-op where the table is not there, must not call `App\Support` code, and must not alter a column or key the base owns. A move
of an existing migration keeps its name and bytes, so every database's "Ran" row stays valid (`feature:move-migrations`,
`tools/migrations/inventory.json` holds the hashes).

The base has no migration history of its own: `database/schema/mysql-schema.sql` is its baseline, and `database/migrations/` holds only what is
added after it. A new database is built from the schema (`migrate`, then `db:seed`); its `migrations` table holds the one baseline row. A feature that replays a base migration (`BaseMigrationReplay`)
keeps its byte-identical copy in `Modules/<X>/Database/Replays/`, which the migrator does not run.

## 6. Language

Write the feature's words in its own `Resources/lang`. A key that used to live in another owner keeps its stored identity (an
edited translation stays) through `Resources/lang-moves.json`: `{"<group>": ["<key>", ...]}`, applied by `php artisan i18n:sync`
(`app/Support/I18n/KeyRelocations.php`). Json keys are global, so moving one only changes which file holds it. A key used by two
features is duplicated in both: the duplicate is cheaper than a shared owner.

## 7. Public files

Files the feature serves go in `Resources/public/<path under public/>` (`App\Features\FeatureAssets`). Install copies them to
`public/<path>`, removal takes away only what still equals the packaged file and no other enabled feature publishes, and
`php artisan feature:assets` republishes. Two features may ship the same path. Seeders read from the module folder, not from `public/`.

## 8. Tests

Put them in `Modules/<Name>/Tests`, and their helpers in `Tests/Support` (namespace `Modules\<Name>\Tests\Support`). A test runs with the
base, the feature and what it `requires`. The feature's API routes are frozen in `Tests/Fixtures/route-manifest.json`
(`RouteManifestContractTest` compares every installed part with its owner's file).

## 9. Versions and signing

`version` in `feature.json` and a matching dated block in `CHANGELOG.md` go together. Any change that ships (anything but tests and
markdown) raises the version, writes the new block, and re-signs:

```
php artisan feature:catalogue <slug> --sign
```

The signature is the module's own `signature.json` (hash, version, release ledger, Ed25519 by the key `FEATURE_SIGNING_KEY` names; the base only verifies with `app/Features/signing.pub`, offline); a released version is never signed
again with other content. A module whose files differ from its signed version is `STALE`: `FeatureRegistry` drops it and the module
loader does not start it either (`App\Features\FeatureActivator` leaves out whatever the registry lists in `failed()`: a broken
`feature.json`, a requirement that is not installed, a cycle, a signature that no longer matches), so its routes disappear and its
provider does not run until it is signed again. Sign before you run a module's tests in a worktree you have edited it in. A new feature starts at `1.0.0` with its `CHANGELOG.md` and its `signature.json`, in the same change. `feature:catalogue --json` is the single source the market reads.

A released block of `CHANGELOG.md` stays as it was signed: its hash is in the ledger, and the signer refuses the next version when an old block changed or
went. A change that has to happen is declared in `Modules/<X>/CHANGELOG.amendments.json` (version, hash before, hash after or `null`, reason), in the same PR:

```
php tools/changelog/amendments.php --module=<X>                          # what changed and is not declared
php tools/changelog/amendments.php --module=<X> --write --reason="..."   # declares it; the reason ships with the module
```

A block the ledger holds no hash for (older than the ledger) passes and gets its hash at that signing. A module with no difference needs no file.

## 10. Install, remove, check

```
php artisan feature:validate <slug>             # or --all
php artisan feature:contract <slug>             # run it before you hand a feature over: it must say OK (docs/FEATURE-CONTRACT.md)
php artisan feature:install <slug>              # prints the plan and changes nothing
php artisan feature:install <slug> --apply --backup-done --force --no-interaction </dev/null
php artisan feature:open <slug>                 # the install leaves it closed
php artisan feature:remove <slug> --apply       # detaches; nothing is deleted
```

With `APP_ENV=production` the install refuses to run without `--backup-done`. The option takes no backup: it is your word that you have one. Take it and
check it first; the commands for a server are in [INSTALL.md](INSTALL.md), step 5.

Removal closes the feature's row and switches the module off. Tables, rows and permissions stay, and the base keeps working with its
own defaults. Write that behaviour in the feature's `FEATURE.md`, section "How to remove it", and prove it with a test that runs
the base without the feature.

### Permission slugs with historical names

`delete-user-account-switch` and `restore-user-account-switch` (the Deleted accounts screen) and the dynamic `…-switch-<screen>` checks in the base belong to the base. The word "switch" in the slug is historical: it names the on/off action on the screen and has nothing to do with the account-switching feature. The slugs are stored in role grants, so they are not renamed.
