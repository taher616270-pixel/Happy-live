# The feature contract: what a feature gives the base

The base is free, and its upkeep is ours. Each feature is sold on its own. This page is the complete list of what a feature can add to the base, and
which items are required and which are optional. The Arabic version is [FEATURE-CONTRACT.ar.md](FEATURE-CONTRACT.ar.md).

**The rule:** when a required item is missing, `php artisan feature:validate` fails and the install (`feature:install`) is refused, and the message names
what is missing with its file and line. An optional item is only reported.

**How to run it:**

```
php artisan feature:contract <slug>            # the table of one feature
php artisan feature:contract --all             # every feature
php artisan feature:contract --all --json      # to hand out to the owners (by_item + rows)
php artisan feature:contract --all --json --owners=owners.json   # each row carries the name of the feature's owner
```

The command reads files only (like `feature:validate`): no module boots and no database is used. Each item has one of these states:
- `ok`: present and complete.
- `missing`: missing, with the file and the line.
- `na`: does not apply, because the feature does not need it (for example, no code sends a notification).

**The app's interface (`ui_kit_app`) is checked at signing, not at install:** `php artisan feature:catalogue <name> --sign --app-repo=<path of the app
repository>` (or `APP_REPO_PATH`) runs the app guard (`tools/ui_kit_guard.py --backend-slug`) on that checkout. With no repository path, a slug that has
no map, a checkout with uncommitted changes, or any violation, there is no signature. The signing prints the commit it checked. The buyer does not run
Python: they receive a clean, signed feature. You can see the row without signing with `feature:contract <slug> --app-repo=<path>`.

The command exits with code 1 when any required item is missing. This is the same condition as the gate.

**Before you hand over any feature, run `php artisan feature:contract <slug>`: it must answer `OK`.**

## Required items (a missing one means the feature does not install)

| Item | Code | What is required | Why it is required |
|---|---|---|---|
| The switch | `switch` | every feature with `slots.routes.api` has an `app_switch` | without the switch, the app and the panel cannot close the feature |
| Notifications | `notifications` | every `Notifier::send('x')` with a fixed key has a template (`slots.notification_types` with the key `<slug>.<event>`, or an event of the base's catalogue). Every type of `Notify::feature(slug, type)` is registered (in the provider or in `notification_types`) | without a template the send is skipped silently, and the user cannot turn the type off |
| Translations | `translations` | every key `ns::group.key` the code asks for has an English text in `Resources/lang/en` of the module that owns the namespace | without it the user sees the raw key |
| Permissions | `permissions` | every menu item has a declared `permission` (in `slots.panel_permissions` or in the base) | a menu item with no permission shows to every admin. A screen with no permission of its own is listed in the `menu` report for review only (`admin.rbac` is not a permission gate for every route: it protects the super surfaces and the owner and admin accounts, and stops the "view only" role from writing, nothing more; so a screen with no `browse-` and no permission check in its controller is open to any admin who is signed in) |
| Tables | `tables` | every `Schema::create('x')` in the feature's migrations is listed in `slots.data.tables` (or `grandfathered`) | a clean removal relies on the list; otherwise the table stays |
| Files | `files` | the controller of every `panel_screens` entry has a file, and every scheduled command in `slots.schedules` has a class with the same `$signature` | otherwise the route or the schedule fails at run time |
| The panel's interface from the kit | `ui_kit` | every panel interface of the feature comes from the panel kit, with no copies and no raw HTML or CSS (`App\Admin\Support\KitViolations`) | one look for the whole product |
| The feature's name and description | `feature_text` | `name` and `description` are declared in `feature.json` and have an English and an Arabic text in `Resources/lang/en/feature.php` and `Resources/lang/ar/feature.php` | they show on the Features page and in the market; a feature with no translated name is not sold |
| Terms | `terminology` | the texts of `Resources/lang` (Arabic and English) hold no word the glossary retired (`docs/GLOSSARY.md`, `App\Support\I18n\Glossary::RETIRED`) | required, with no warning stage and no ratchet |
| Tests | `tests` | real tests of the feature itself: at least one `*Test.php` file in the module's own `Tests/`, with a real test method (an empty file does not count) | a feature with no test is not handed over |
| Composer packages | `packages` | every package in `Modules/<Module>/composer.json` (`require`) is in the main `composer.lock` (compared by name; `php` and `ext-*` are not packages). The report prints the file, the line and the command: `composer update <package> --no-scripts` | the merge plugin merges the file, but the image installs what the lock holds. Without the package the feature fails at the buyer with `Class not found`. `feature:install` refuses with the same message, and also refuses when the package is in the lock but not installed in `vendor` (`composer install --no-scripts`), and the image build stops (`tools/feature-packages.php` in the Dockerfile) |

## Optional items (reported only)

| Item | Code | What is wanted | Why it is optional |
|---|---|---|---|
| Arabic for the keys | `translations_ar` | every key in use has an Arabic text | English covers it, but the app is mainly Arabic |
| Arabic for notifications | `notifications_ar` | `texts.ar` for every event | English is the last fallback |
| Menu | `menu` | every screen has a menu item (unless it is a sub-page opened from another page) | a sub-screen normally has no menu item |
| Settings | `settings` | `slots.panel_settings` for the settings the panel edits (count only) | not every feature has settings |
| Events | `events` | when the module has `Events/`, `slots.events` is declared | internal events can stay inside the feature |
| Images and files | `uploads` | code that stores a file comes with `slots.data.upload_scopes` | some features use an existing scope |
| Secrets | `secrets` | every settings key the code marks as secret (`SettingsGuard::secrets(...)` or a panel field with `'secret' => true`) is listed in `slots.data.secrets.settings` (lower case). This list encrypts the value in the database (`SecretVault`) and hides it from the log, the flash messages and Telescope. Columns outside `settings`: `slots.data.secrets.columns` = `[{"table":..,"column":..}]` | optional for now (stage 1 of secret encryption); it becomes required once every feature declares its keys |
| Scheduled tasks | `schedules` | every `->command('x')` in the provider is declared in `slots.schedules` | information for operations |
| Logs | `logs` | the channel of every `Log::channel('x')` is in `config/logging.php` | Laravel falls back to the emergency channel |
| Documentation | `docs` | `FEATURE.md` and `CHANGELOG.md` | required at release, not at run time |
| Slots | `slots` | the list of slots the feature fills (information) | for reference |
| Outside services | `services` | feature code that uses the realtime channel (`RealtimeGate`, `RealtimeWatchlist`, `Ticker`, `UserStatus`, `ShouldBroadcast`, `PrivateChannel`, `Broadcast::channel`) comes with `"requires_services": ["pusher"]` in `feature.json` | a report only: the feature works without the declaration, but the buyer and the panel will not know it needs Pusher |

## A feature brings its own notifications, templates and permissions

Every message a feature sends to a user or a staff member is an event in `slots.notification_types` (`key`, `type`, `channels` and `texts.ar/en`), sent with
`Notifier::send`. This is what shows it on the Templates page (the admin edits the text) and in the notification settings (the user turns the type off).
`Common::sendOfficialMessage`, `Common::send_firebase_notification`, `CustomNotification::send*` and raw Firebase jobs are not allowed. The name and the
description of a type are `notification_types.<type>` and `.description` in `Resources/lang/en.json` and `ar.json` (a type registered in a provider with
`NotificationTypes::register` follows the same rule). The `name` of every permission is a translation key with an English and an Arabic text, and every panel
controller has a declared `browse-<permission_name>` or checks a declared permission (`Permission::check`, or `->can` with a fixed key or one joined with `.`;
the guard understands the joining). `admin.rbac` is not a replacement: it is not a permission gate for every route (it only protects the super surfaces,
the owner accounts and the "view only" role).

The guard: `tests/Feature/Features/FeatureOwnsItsNotificationsAndPermissionsTest.php` (a ratchet in `tests/baselines/feature-notifications-permissions.json`,
**one key per feature**: what the scan finds must equal the feature's block exactly (a new call, or a second call inside an existing function, fails the test,
and a fixed one must leave the block), and the `max` of each list must equal its contents; a feature that is not in the file starts from zero).

## Outside services: `requires_services`

A feature that does not work fully without an outside service the base configures (Pusher, for now) writes it in `feature.json`:

```json
"requires_services": ["pusher"]
```

- The field is optional: a list of keys with no repeats, and each key must be in the base's register `App\Support\ExternalServices`
  (`ExternalServices::keys()`). An unknown key or a wrong shape fails `feature:validate` with the code `bad_requires_services`.
- **A service is not a dependency.** The feature installs even when the service is not set up. `feature:install` (the plan and the run) prints a warning with
  the translated name and the link to the settings page, and goes on. `feature:contract` reads the field, together with the optional item `services` (above).
- **The panel:** the feature's card on the Features page shows a "Requires Pusher" badge, and when the service is missing a notice with the link to its
  settings (Third Party Settings > Pusher).
- **The feature's code asks through the same port:** `\App\Support\ExternalServices::available('pusher')` (a bool; an unknown key is false). Do not check
  before you publish an event (the base ignores it quietly when there are no keys); use it for a decision in the interface or a message to the user.
- **The app:** `GET /api/config/settings` has `services: {"pusher": true|false}` (with no secret key). `realtime_enabled` is unchanged.
- A new service (another provider, for example) is added with one line in `ExternalServices::known()`: its translated name, the link to its settings in the
  panel, and the `configured()` check.

## A hidden internal unit: `bundles`

The market sells a package (a ZIP with `server/` and `app/`) and the buyer copies it; nothing resolves dependencies there. A feature that depends on another
feature that is not offered on the market (an internal unit) ships it inside its own package:

```json
"requires": ["base:users@1", "base:features@1", "wallet@^1", "games@^1"],
"bundles": ["games"]
```

- **`base:features@1` is required** with `bundles` (`bundles_need_base_level`): a base older than this key refuses the `feature.json` with `unknown_key`,
  and the requirement makes it say plainly "update the base first". The feature's listing must say that it needs base 1.1.3 or newer.
- `bundles`: a list of slugs with no repeats and without the feature itself, and each one must also be in `requires` (`bundle_not_required`; a wrong shape
  is `bad_bundles`). `requires` makes the installer install the unit before the feature; `bundles` tells the build to ship it inside the package. The other
  dependencies (wallet, profile and so on) stay ordinary `requires`, and the buyer gets them from the market.
- The package: `server/` and `app/` for the feature, and `bundled/<slug>/server` and `bundled/<slug>/app` for the unit (an exact copy of its repository, with
  its signature), and `repo.json` with `bundles` (slug and version). The buyer copies `bundled/<slug>/server` into `Modules/<Module>` like any feature. The
  unit does not count as a second feature to buy and has no listing.
- **A buyer who already has the unit at a newer version than the package:** `repo.json` gives the version of every bundled unit, and the buyer compares it
  with their `Modules/<Module>/feature.json` **before** copying: when theirs is newer or the same, they do not copy `bundled/<slug>` (copying does write the
  files, and the installer then refuses to go back to an older version, `downgradeProblem`). The README inside the package says so.
- **The version guard:** the bundled unit is part of the feature's package, so any change in the unit must ship a new version of the feature. The first line of
  the feature's `CHANGELOG.md` must say `Bundles <slug> <version>` with the unit's current version, and the test `BundledFeatureVersionIsInTheChangelogTest`
  fails otherwise. The package build (`build.py` with `--since-server`) fails when the bundled unit changed since the last upload and the feature's `version`
  is still the same.

### The feature's own add-on (a child) in `bundles` without `requires`

A feature that ships its own add-on (`kind: addon` with `parent` = the feature, such as Live → `live_beauty` and Wallet → `levels_charge`) puts it in `bundles`
**without** writing it in `requires` (the child already requires its parent, so the parent cannot require the child).
- **The validator:** the child must be in a folder next to the feature's folder on disk (`Modules/<child>/feature.json`) with `kind: addon`. When its
  `parent` is another feature: `bundle_parent_mismatch`. When it is not on disk or is not an add-on: `bundle_not_required`.
- **The installer (`plan`):** the parent first, then its bundled children: the plan of `live` is `[live, live_beauty]`. A child in the folder that is not in
  `bundles` is not installed with the parent. Installing the child alone installs its parent first, as before.
- **The package (`build.py`):** a bundled unit that is the feature's own add-on does not have to be written in `requires`, and its dependency on its parent
  (the feature that bundles it) is accepted.
- **An upgrade does not install the child:** `feature:upgrade` on an older server that does not have the child does not install it (that is an install, not
  an upgrade). There is no option yet that installs bundled children during an upgrade.
- **Removal:** `feature:remove <parent>` refuses while the child is installed (the child does not work without its parent), and `--cascade` removes the child
  first.

## The home page: `HomeScreens`

The admin chooses, in the panel's settings (Default App Screen), the screen the app opens on, among the features that registered "I have a home page". The
base owns the setting (`home_screen`) and the app-check key `home_screen` = `{id, source, available}`.

```php
if (class_exists(\App\Support\HomeScreens::class)) {   // an older base without it: the registration is skipped and the old key still works
    \App\Support\HomeScreens::register('live', 'live', ['label' => 'Live Broadcast', 'order' => 20, 'enabled' => fn (): bool => ...]);
}
```

- Four ids only, each for one feature: `room` (voice_rooms), `live` (live), `moment` (moments) and `reels` (reel). An id outside the four, or a feature that
  does not own the id, gives a line in the log and the registration is skipped (no exception, and the boot goes on). The order: 10, 20, 30 and 40.
- **Do not write `base:home@1` in `requires`**: it would stop the feature from upgrading on any older base. The guard is `class_exists`.
- `enabled` is called in app-check: read the switch from the cache (`FeatureSwitch`/`AppFeatureService`), with no new query.
- `source`: `stored` (the admin's choice), `legacy` (the old value `default_screen` matches one of the four), `first` (the first open feature by order; the
  app reads its old key first) or `none` (no feature at all).
- The old key `audio_room_enabled.metadata.default_screen` stays for installed apps, and its value comes from `HomeScreens::legacyValue()`.
- **Rooms closed and no saved choice:** the home is the first open feature by order (`source=first`), and the old key
  `audio_room_enabled.metadata.default_screen` returns the value of that open feature (for example `live`), not `audio_room`. `audio_room` is returned only
  when no feature is registered.
- A wrong registration (an id outside the four, or a feature that does not own it) is logged and not registered, without stopping the boot. An `enabled`
  that throws is a closed screen.
- A server that had chosen `game` or `chat` on the old page: the migration does not move it, and the app opens on the first feature by order
  (`source=first`).

## Restrictions of a feature

The base has only the account ban and the device ban. Any other restriction belongs to the feature whose action it stops (rooms, reels, writing in the
chat, gifts and so on): the feature registers it from its provider through the general engine (`App\Support\BanRestrictions::register('<slug>', '<key>',
[...])`, with `label`, `help`, the `sweep`/`lifted` handlers, and the route barriers `banned:<key>`). With no feature installed there is no restriction
option in the panel or the app. The notification templates `restriction_*` are general, with a text that names no feature, and the feature passes the name
of the restriction in `{what}`. A feature that takes part in another feature's restriction (the rooms in the chat-writing restriction) registers this itself
through `BanRestrictions::enforce` and the `role` key, not by name.

## Realtime

The base itself works without Pusher (the bell and the bans use Firebase). A message to one person, or a notification, is Firebase through `Notifier::send`;
a repeated event inside an open screen is Pusher, and the base holds the connection. A feature publishes through `Ticker` (a public announcement),
`UserStatus` (a flag for one user) and its own private channel, authorized in `Routes/channels.php`. Without Pusher keys all of this is ignored quietly (do not
check, and do not throw). The details are in `docs/REALTIME.md`.

## The feature's colors: zero fixed colors

**To be complete, a feature follows the app's color system and the panel's color system, with not one fixed color in its files.** All the colors come from
the panel (Settings > App Colors), for both modes: light and dark. Colors have nothing to do with themes: a theme is only the shape of the screen.

**The app (Flutter):**
- A color is read by its role from `AppRole` / `ColorManager` (the roles and their names come from `GET /api/colors` in `data.palette.light` and
  `data.palette.dark`): `background`, `card`, `border`, `text`, `text_secondary`, `icon`, `primary`, `secondary`, `on_primary`, `danger`, `success`,
  `warning`, `info`, `header`, `nav_*` and others.
- `Color(0x…)`, `Colors.xxx` and any color constant are not allowed in the feature's files. Another color is derived from a role:
  `AppRole.accent.withValues(alpha: 0.2)` or `ColorManager.inkOn(...)`.
- An example: `Container(color: AppRole.surface, child: Text(t, style: TextStyle(color: AppRole.textPrimary)))` instead of
  `Container(color: Colors.white, ... Colors.black)`.
- A feature that needs a surface with no role in the base (such as the background of a composer) asks the base's owner for a new role, and does not put a
  value in the code.

**The panel (web):** from the panel kit only: the `components/panel` components, the tones (`badge` and `stat-card tone`) and the tokens. A hex value is not
allowed in any view (the `ui_kit` item catches it: `hex_colour`).

**The check:** the check of a feature's colors (hard-coded) is **not enforced by `feature:contract` yet**. It comes in step by step: each feature's colors are
checked when it is certified (before signing), then the feature joins the list of features that may not use fixed colors (a ratchet that only shrinks), and
once every feature passes it becomes the required item `colors`.

## The feature's slots: `manifest_slots`

A feature that owns a concept (such as Wallet and `wallet_credit_types`) declares the slot in its own `feature.json`:
`"manifest_slots": {"wallet_credit_types": {"shape": "list"}}` (`shape` is `list` or `object`). The rules that check its value stay registered at run time with
`ManifestSlots::register` from the provider.

- **Why:** on a clean install the plan is validated before the provider of the slot's owner runs, so it used to refuse `unknown_slot`.
- **Who sees it:** the plan reads `manifest_slots` from every feature in `requires`, transitively (a feature that requires a feature that requires the slot's
  owner). A feature that does not require the slot's owner (directly or transitively) does not see its declaration.
- **The rest stays closed:** a slot that nobody in the `requires` chain declared (or registered at run time) stays `unknown_slot`. The declared shape is
  checked (`slot_shape`).
- **`bad_manifest_slots`:** the declaration itself is wrong: not an object, a name that is not lower case letters, digits and `_`, the name of an official slot
  of the base (such as `routes`), a `shape` other than `list`/`object`, or an extra key.

## Composer packages missing from the lock: `--update`

When a feature is copied into `Modules/` after the lock was made (the export removes the features' packages from it), `composer install` refuses a merged
package that is not in the lock. Before it, run `php tools/feature-packages.php --update`: it runs `composer update <the missing packages> --no-scripts
--no-interaction` once and downloads nothing else. Without `--update` the tool only reports (the file, the line and the command), and `feature:install`
refuses with the same message.

## Upgrade tasks: `slots.data.upgrade_tasks`

Work that runs once after the migrations and cannot be a migration (it needs something registered at run time: the add-ons registry, the gateways' packages
and so on, and a migration may not use the application's code). The feature declares a list of classes in `feature.json` under `slots.data.upgrade_tasks`;
each class `Modules\<Module>\Database\UpgradeTasks\<Name>` implements `App\Contracts\FeatureUpgradeTask` (`run(): int`).

- They run in `feature:install --apply` (after the backfills and before the module is switched on) and in `feature:upgrade --apply` (after the migrations and
  the panel rows). The dry run says "would run" and runs nothing.
- When `run()` returns, the base records a row in `feature_upgrade_tasks` (the feature and the class), and the task never runs again for the same feature.
- When `run()` throws: it is not recorded, and the install or the upgrade stops with a message that has the class and the reason (in an upgrade only this
  feature stops: its version is not recorded, the other features go on, and the command returns FAILURE at the end with its name), and the next run tries it
  again. So a task must accept being run again after it stopped halfway.
- It runs under a database lock named after the database and the feature (`GET_LOCK('feature_upgrade:<database>:<slug>')`, with md5 when the name is longer
  than 64 characters; a GET_LOCK name is global to the whole MySQL server, so two databases on one server do not wait for each other; it works on MySQL 8 and
  MariaDB, and its wait is `app.feature_upgrade_lock_wait` = 60 seconds): when two servers reach the feature together, the second waits, and after the lock it
  reads again what is not recorded yet (and before each task), so what the first recorded does not run again. When the lock is not taken within the wait,
  the upgrade stops for this feature with a message, and nothing has run. A duplicate ledger row at recording means "done", not a failure.
- The dry run of `feature:install` prints the tasks that will run (`would run upgrade task <Class>`), like the upgrade.
- The ledger (`feature_upgrade_tasks`) **is not cleared by `feature:remove`** (removal detaches the feature and its data stays), so when the feature is
  installed again, the recorded tasks **do not run again**. A task that has to run again after a reinstall gets a new class name.
- A task must be **idempotent**: it runs again after a stop halfway (it failed, or the lock was lost before it was recorded), so it must work correctly when
  part of what it did is still there.
- `feature:validate` refuses: a class that is not under the feature's own `Database\UpgradeTasks` (`upgrade_task_not_own`), a missing file
  (`upgrade_task_file_missing`), a class that does not implement the contract (`upgrade_task_not_a_task`), and a shape that is not a list
  (`upgrade_tasks_shape`).

## Changing an identity value? Call `changed`

Any feature whose value shows next to the user's name (a level, a badge, a frame, VIP and so on) registers `IdentityAttributes::source(<slug>, <source>)` in
`boot()` of its provider, and the source implements `App\Contracts\IdentityAttributeSource` (one batched read; `"0"` means no value). From **the only place
that writes** the value (not the controller) it calls `IdentityAttributes::changed($userId)`: the call is deferred until after the commit, batched to once
every 5 seconds, and its failure does not break the write. The key is `^[a-z][a-z0-9_]{0,7}$`, and the value is text of at most 128 bytes; anything else is
dropped and logged. The receiver (`IdentityAttributeSink`) is registered by the rooms or live feature, and all sending is closed until the switch
`identity_attributes_send` is on.

## Items already in `feature:validate` (not repeated here)

The identity, the version and the dependencies, the `*_key` keys in the feature's namespace, the table names `f_<slug>__`, the prefix of permissions and
commands, `upload_scopes`, the seeders, the backfills and the upgrade tasks, the namespace, the foreign key to users, and a migration that writes outside the
feature. The contract is counted on top of them.

## The base alone

The base alone has no `feature.json` in `Modules/`, so the gate does not touch it. The gate runs on every feature on disk at `feature:validate`,
`feature:install` and `ReleaseSigner`. Removal (`feature:remove`) is not blocked by the contract, so that an incomplete feature can be removed.
