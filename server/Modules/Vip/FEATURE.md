# VIP

## What it does
- VIP levels (`o_vips`) with a price, a duration, an image and a background. A user buys a level for themselves, or as a gift for someone else, with coins (`POST vips/buyVip`; the recipient is `to_user_id`, which is `users.id` only), then uses it or sends it to another user (`vips/use`, `vips/send-to-user`).
- Each level gives **store items** (frame, entrance, bubble...) that are prepared for the subscriber and switched on by using the VIP, and **privileges** (`vip_privileges`, linked to the level in `vip_prev`) that behaviour code reads through `PrivilegeGate` (hide country, hide visits, coloured name...).
- A user's subscription (`users_vips`): `expire` is the end timestamp, and `NULL` means it has not been activated yet. Prize subscriptions are created "staged" and their duration starts when they are used.
- The VIP center in the app, the VIP data on the profile (icon and coloured name), and a "vips" tab on the user screens of the admin panel.
- A user can switch off and on a privilege they hold (`user_privilege_switches`; a missing row means on).

## Add-ons
None. By design, protection from a ban or removal, the hidden-person mode and the like are **privileges inside the VIP**, not add-ons. Charge levels (`levels_charge`) are an add-on of **Levels**, not of the VIP.

## What it depends on
- Wallet (optional): a purchase is paid in coins through `wallet.coin_balance` and `wallet.charge_coins` (reason `vip`; the charge and the ledger entry are inside the same transaction) and `wallet.insufficient_response` for the not-enough-balance answer, all through `Support/VipPayment`. Without the wallet, selling is closed (422), levels are still listed, and an admin can still gift a VIP (`VipSaleNeedsTheWalletTest`). Experience points go through the call `levels.award_exp` (source `vip.purchase`, the wealth ladder, key `vip:<purchase row>`; it returns 0 when Levels is not installed), and the source is registered in the `levels.exp_sources` slot.
- Store (Mall, optional): the level's items (frame, entrance...) are written, worn and removed through the port `Modules\Vip\Contracts\VipBag` (and the product catalogue `VipWares`), which the store answers with the calls `vip_bag.*` and `vip_wares.*` when it is installed. The VIP never names a store class. Without the store a level is still bought, activated and sent as usual, and no item is written (`VipWorksWhileTheBagIsClosedTest`).
- Catalogue: `Ware` and `WareType` are a model and a type of the store catalogue in `app/` (the VIP reads the items of its level and sets `is_active_for_vip` on them).
- `Modules/Levels` is optional: the VIP works while Levels is off (`VipWorksWhileLevelsAreClosedTest`). The `vip` relation on the Levels reward row is registered only when its class exists.
- Feature switch: `app_features.vip`.

## How it joins the base
- **API routes** (`Routes/api.php`): `vips/{theme-settings,list,user/list,buyVip,use,send-to-user,gifts,recipient}` under `appFeatureEnable:vip` (`buyVip` is idempotent, `recipient` is rate limited), `vips/settings` (GET) and `vips/settings/switch` (POST) (privilege settings, the VIP center), and `vip/identity` and `vip/catalog` (GET).
- **Panel** (`feature.json`): `panel_screens` (ovip + ovip-settings, vip_privilege, ware-gifts + ware-gift, delete-user-vip, wares-vips, vips_dedicate, and the preview copies), `panel_menu` with a "VIP" section after "Banners & Splash", `panel_permissions` (23 legacy permissions), and the `?type=vip` parameter on the prize screens.
- **The "vips" tab** on the user profile (`ProfileTabs`), the portal tab data of country/region/BD (`ProfileTabData portal.vips`), and the `_handle_action_` buttons (`HandleActionRegistry 'vip'`).
- **Ports from the base** (the feature binds the implementation; without it the Null one answers): `Modules\Vip\Contracts\VipCatalog` (`NullVipCatalog`), `Modules\Vip\Support\VipGrant` (`NullVipGrant`), `Modules\Vip\Contracts\VipBag` and `VipWares` (answered by the store with `vip_bag.*` / `vip_wares.*` calls), `PrivilegeReader` (`NullPrivilegeReader`), `PrivilegeSwitches` (`NullPrivilegeSwitches`), and the `vip.*` `FeatureCalls` (without them they return the caller's default and an empty card).
- **`User` relations** (`resolveRelationUsing`): `UserVip`, userVip, userHaveVip, Ovip, haveVip, userVips. **They are case sensitive.**
- The VIP prize in user levels and in `RewardGrant` (`VipRewardGrant`), and the "vip" kind in the super package (`VipPackageRewardKind`).
- Migration `2026_10_20_100000` moves the switch row from `vips` to `vip` in place (the state is kept), and `2026_10_20_110000` registers the existing menu and permission rows as the feature's rows (registration only).
- **`VipCatalog` (2026-10-21 split):** it also answers `findModel()`, `model()` and `relation()`, so the admin-position reward screens can show and grant the VIP without naming its class.

## Files
- `Modules/Vip/**`: Entities (`OVip`, `UserVip`, `VipPrivilege`), Services (`Api/VipService`, `VipCardData`, `Eloquent*`, `GatePrivilegeReader`...), Helpers (`VipCommon`: granting and activating), Http (API + `web/` + `Resources`), Admin (`Controllers`: `WareVipController`, `DedicateVipController`; `Actions`: `VipDedicateAction`, `DeleteUserVipAction`; `UserVipsTab`).
- Tables: `o_vips`, `users_vips`, `vip_privileges`, `vip_prev`, `user_privilege_switches`, `vip_gift_logs`. The original migrations (22 files) live inside the module, and `2026_10_21_120000` drops the dead `vip_auth` table and the dead `o_vips.privileges` column (a `*_backup_20261021` backup if they held rows) and the old `vip_prev` menu row.
- App: `lib/src/features/vip/**` (see "App").
- Tests: `tests/Feature/Vip/*`, `Regression/Vip*`, `Rbac/Vip*`, `Admin/UserVip*`.

## How to remove it
1. `php artisan feature:remove vip --apply`: the module is closed, its routes, menu, screens and tab disappear, and the `vip` switch is closed.
2. Tables, subscriptions, rows and permissions stay as they are.
3. The base carries on with the Null ports: no privileges, buying is 404, the VIP card is empty, and VIP prizes in rewards are skipped.

## App
The feature lives in `lib/src/features/vip/` and registers with `VipModule` (`tools/features.yaml`: `vip`). The base imports nothing from it. Its only meeting point is `VipUpsell` (`core/base/vip_upsell.dart`): the feature provides the opener, and without it the button does nothing. The `vips` notification opens the screen through `notificationRoutes`.

## Left behind when installing
- The level-list screens (`vips`, `vips-cp`...) used to be locked by the VIP switch; they were moved to the `levels` switch and move to `Modules/Levels` with the Levels panel.
- The `OfficialMessageJob` audience `vips` uses the `UserVip` relation directly: without the feature that relation does not exist, so choosing that audience needs a guard from the owner of official messages.
- `users.vip` (a pointer column in `users`; migration `2023_02_11_140722` stays in the base because it touches `users`).
- Migrations of shared columns (`add_receive_type_to_packs_and_users_vips_tables` and the performance indexes) stay in the base because they touch tables that are not the VIP's.
- `ovip-config` (saving the VIP settings) is served by `OvipConfigController` inside the feature itself (it was `UpgradeLevelController` in `Modules/Public`, which was dissolved).

## Stored values that need care
- The `app_features` row: `vips` was renamed `vip` in place. A server where the row is closed stays closed. A server running an older copy of the code that reads `vips` sees the row missing, which means open, until the new code is deployed; so the migration and the code are deployed together.
- Subscriptions with `expire = 0` (permanent) and `NULL` (not started yet) are two different causes for the same look in the panel; confirm which one it is before fixing anything.

## For developers: how to use this feature from yours
**In short:** the VIP offers other features **4 server ports** (`VipCatalog`, `VipGrant`, `PrivilegeReader`, `PrivilegeSwitches`: the ones other features bind or ask; `VipBag` and `VipWares` are the two the store answers), **`FeatureCalls` for the card**, and **one app extension point** (`VipUpsell`). Do not call any class inside `Modules/Vip` directly.

### Install and remove
- **Install:** `php artisan feature:install vip --apply` (without `--apply` it is a dry run). It seeds the menu, the permissions and the switch row **closed**; open it with `php artisan feature:open vip`. **The install is empty:** no level, no item, no subscription, no demo account; the admin adds levels from the panel. The only thing seeded is the list of privilege kinds (`vip_privileges`: kind number, name and icon, which the code reads), by `VipPrivilegeKindsSeeder`. A test stops any seeder or migration from writing a level (`Tests/Feature/Install/VipInstallsEmptyTest`).
- **Remove:** `php artisan feature:remove vip --apply`. The data stays.
- **Requires:** `base:users@1` only.

### Ports (server)
All of them live in the base; the feature binds the implementation from `VipServiceProvider::register()`, and without the feature the Null one answers.

| Port | What it asks / does | Without the feature |
|---|---|---|
| `Modules\Vip\Contracts\VipCatalog` | `all()`, `find($id)`, `byIds($ids)`, `idsByLevel()`: the levels as data (`id`, `name`, `level`) | empty |
| `Modules\Vip\Support\VipGrant` | `addVipToUser(...)` / `removeVipFromUser(...)`: gives a level or takes it back (inside a transaction, rolled back on failure) | `false` |
| `Modules\Vip\Support\Privileges\PrivilegeReader` | the behaviour privileges in effect for a user (`has`, `color`) | no privileges |
| `Modules\Vip\Support\Privileges\PrivilegeSwitches` | the user's choice to turn a privilege on or off | everything on |

- Get them from the container: `app(\Modules\Vip\Contracts\VipCatalog::class)`; they are always bound.
- **Do not bind another implementation**, and do not read `o_vips`, `users_vips` or the `User::UserVip` relation directly.
- **Granting from your feature (a VIP prize):** use `RewardGrant` with kind `vip` (the feature registers `VipRewardGrant`), or `VipGrant`. `check()` answers `target_missing` when the level does not exist and `no_duration` when there is no duration to give (the prize's days or the level's duration). Ask it before `grant()` if you pay inside one transaction and want to tell "nothing to give" apart from a failed write.

### `FeatureCalls` (the VIP card and images)
- `vip.card`: one call, with the kind as the first argument. Kinds: `card`, `cardV2`, `rank`, `rankImage`, `rankImageV2`, `ware`, `wareV2` and `colorV2`. Each feature asks it directly: `FeatureCalls::call('vip.card', <default>, <kind>, $userId, <context>)`; the default is the caller's.
- `vip.announce_grant`: the message that tells a user a VIP was granted (default `null`).
- `vip.valid_ids($userIds)`: `userId => [vipId => true]` for the running subscriptions. `vip.valid_ids_query()`: the same rows as a query with the `id` column only, for a sub-select (not deleted, `is_used = 1`, and `expire = 0` or not yet passed). The default is the caller's.
- `vip.holds_level`: `FeatureCalls::call('vip.holds_level', false, $userId, $level)`. A missing key returns the default (used by `MiscHelperService::userVipLevel`).
- `vip.ovip_options`: `id => level` for every level (a filter list, used by the families' user filter).
- `vip.user_vips($userId)` and `vip.delete_expired()`: the bag lists a user's own VIP rows and clears the ones that ended.

### `FeatureCalls` for the bag (the store asks them without `requires`)
`vip.never_activated` (a subscription id: was it never activated? default false), `vip.activate_on_first_wear`, `vip.level_prices` (cacheKey, seconds), `vip.dedicate_level` (the "gift a VIP level" branch of the bag action). `vip.privilege_has` is in the list below. The model `user_vip` is registered in `FeatureModels`.

### Events
- The feature **does not emit** real-time events. It sends a VIP-granted notification (an official message plus Firebase) when a VIP is granted.
- **What it listens to:** nothing.

### Data you can read
**Read through the port, not the table.** The six tables belong to the feature. App routes: `GET api/vips/list`, `GET api/vips/user/list`, `POST api/vips/buyVip`, `POST api/vips/use`, `POST api/vips/send-to-user`, `GET api/vips/theme-settings`, `GET api/vips/gifts`, `GET api/vips/recipient`; all of them are guarded by `appFeatureEnable:vip`.

### Slots (app)
`VipUpsell.provide(opener)`: your feature calls `VipUpsell.open(context, level: n)` to open the VIP center at a given level; without the feature nothing happens. The `vips` notification is `NotificationRoute(id: 'vips', feature: 'vip')`.

### Server example: a feature asks "does the user hold a VIP of level 3 or more?"
```php
use App\Support\FeatureCalls;

// false when the VIP is not installed
$ok = (bool) FeatureCalls::call('vip.holds_level', false, $user->id, 3);
```

### Add an add-on inside the VIP
The VIP **has no add-ons today** (by design: protection, hiding and the coloured name are **privileges** inside the feature, not add-ons). If you want to build an add-on on it, the shape is the same as any add-on in the repo (real examples: `Modules/LevelsCharge/feature.json` on `levels`, and `Modules/ChargeAgency/feature.json` on `payment_gateways`):
```json
{
  "contract": "2.1",
  "slug": "vip_xxx",
  "kind": "addon",
  "parent": "vip",
  "version": "1.0.0",
  "app_switch": "vip_xxx",
  "requires": ["base:users@1", "vip@^1"],
  "slots": { "routes": { "api": { "file": "Routes/api.php" } } }
}
```
- In the app: `of: vip` in `tools/features.yaml` instead of `parent`.
- **Files:** `Modules/<X>/{feature.json,module.json,FEATURE.md,Providers/<X>ServiceProvider.php,Routes/api.php,Database/Migrations}`, and your tables are declared in `slots.data.tables`.
- **Where it registers itself:** in `Providers/<X>ServiceProvider` (like `LevelsChargeServiceProvider`): `register()` binds the port with `bind` (not `bindIf`), and `boot()` loads the migrations and routes and registers `FeatureCalls::register('<slug>.<name>', '<slug>', fn...)`.
- **Do not call** `Modules/Vip` classes directly: read through `VipCatalog` / `PrivilegeReader` / `FeatureCalls` above, and grant through `VipGrant`. A new column on `users_vips` or `o_vips` is a migration in your module, not a change in the VIP.
- **Install and remove:** `php artisan feature:install vip_xxx --apply` and `php artisan feature:remove vip_xxx --apply`; the app: `python tools/apply_features.py`.

### Settings, permissions and menu
- **Settings (table `configs`, model `App\Models\Config`, from the `ovip-settings` screen):**
  - `enable_vip_auto`: turns the automatic system on or off in the settings screen.
- **Chat pin limit:** the column `o_vips.chat_pin_limit` (0 = no increase) is set from the level form. The feature registers `PanelSlots::register('chat.pin_limit', 'vip.level', 'vip', ['limit' => fn (User) => int])`, and the chat takes the largest value between its own setting and every limit (the largest limit among the user's running VIP levels, 0 for a user without VIP).
- **Feature switch:** `app_features.vip` (closed by `feature:remove vip`, opened by `feature:open vip`).
- **Feature permissions (23 legacy, category `Vip`, default `admin`):**
  - `browse/create/edit/delete/show-VIPs` (levels)
  - `browse/create/edit/delete-vip-gift`
  - `browse/create/edit/delete/show-vip-privilege`
  - `browse-ovip-settings` and `edit-ovip-settings`
  - `browse/create/edit/delete/show-wares-vips`
  - `browse-gift-VIP` and `gift-switch-gift-VIP`
- **Menu rows (section "VIP", after "Banners & Splash"):**

| Title | uri | Permission |
|---|---|---|
| VIP Privileges | `vip_privilege` | `browse-vip-privilege` |
| VIP Dedicate | `vips_dedicate` | `browse-gift-VIP` |
| VIP Levels | `ovip` | `browse-VIPs` |
| VIP Wares | `wares-vips` | `browse-wares-vips` |
| VIP Settings | `ovip-settings` | `browse-VIPs` |

### UserPayload keys

The `App\Support\UserPayload` keys this feature registers or answers (the base does not know feature names; the explanation is here). The default is written by the caller.

- **Keys it adds to an answer (`UserPayload::extend`):** `my_data`: vip and image. `user_v1`: vip. `user_v1` and `user_v2`: has_color_name and visit_hidden (each is the matching privilege). `user_v2` and `user_search_v1`: vip. `user_search_v1` and `search_user`: has_color_name. `mini_user`: colored_name and has_color_name.
- `hide_country` (13), `colored_name` (18), `hide_visits` (19), `hide_last_active` (20), `vip_upload_gif` (22): does the user hold the privilege? (bool; user cards, the `me` answer, search, user data; default false: without a VIP nobody holds a privilege)
- `privileges_preload`: the ids a list is about to ask about.

### Registered FeatureCalls

Small questions other features ask with `FeatureCalls::call` (the name, who asks, and what it answers; the default is the caller's when the feature is not installed):

- `vip.privilege_has` (the store (a worn pack of a behaviour type, the pack helpers), the pack screens: does he hold the privilege and has not switched it off (false without VIP))
- `vip.privilege_holds` (the store (is_allow: he holds it, switched off or not; false without VIP))
- `vip.privilege_color` (the store UserPackHelper (the colour a privilege gives, '' without VIP))
- `vip.privilege_item` (the gift banner (userId, kind): the picture {img, type} of the item privilege on the highest running level that has an enabled product of it; null without VIP, switched off, or no product)

## Changelog
- **1.0.4 (clean split 2026-10-21):** `VipCatalog::findModel/model/relation`.
- **1.0.0 (split, batch 1):** the original migrations (22), the screens and the menu (VIP section), the permissions (23), the controllers, the actions and the `VipAuth` model inside the module; the feature switch `vips` became `vip` (its state is kept); `Routes/web.php` deleted (the screens became `panel_screens`); the level screens moved to the `levels` switch.
- **1.1.0 (clean split 2026-10-21):** the VIP no longer names another feature's class: bag items go through the `VipBag` port (answered by the store with `vip_bag.*` calls), and the levels sit behind a class_exists guard. Removed: `WareSaveService`, `VipDatabaseSeeder`, the module scaffold, `getWareVip`, 17 dead methods, two routes nobody called in the app or in any published version (`vips/use-pack`, `vips/buy-vip-percentage`), and the `vip_prev` screen (`VipAuthController`) with its table.
