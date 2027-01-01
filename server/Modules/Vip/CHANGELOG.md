# Changelog

## [1.1.174] - 2026-12-02
- App: the empty state of the VIP screen keeps its contrast (found on LikLok, where the empty text was unreadable). No server change.

## [1.1.173] - 2026-12-02
- The position-rewards label reads "Role Earnings" / «مكتسبات المناصب» (en and ar). Refs voice-room/meow-live-backend#1345.

## [1.1.172] - 2026-12-01
- ZG report (Nuo/Tego/Snapy): in VIP Levels, the privilege picker ("Choose") showed "1 to 10 of 18" and page 2 answered 403. The pager links of the panel base grid carry only `?page=N` (the selectable name and args are dropped), so the shared `_handle_selectable_` executor refuses them. The picker now lists every kind on one page (`Privileges::$perPage = 100`), so there is no page 2. The base pager is reported separately. Test: `PrivilegePickerPageTwoTest` (an ordinary admin sees all the kinds on page one and no pager link; it failed on 1.1.171).

## [1.1.171] - 2026-11-30
- Owner 2026-11-30 (SLEEM voice, 11:21, via customer service): «لا طبعًا، ده شرط غلط، رقم التليفون مالوش علاقة بالـVIP، شيل الشرط ده، الإهداء الـVIP لأي مستخدم». The phone rule of a VIP gift is gone: `GET /vips/recipient` finds a person with no phone like any other, and `buyVip` (`type = 1`) gifts him; `VipService::lacksRequiredPhone` and the translation key `vip::api.phone` are removed. Unchanged: a gift to yourself is 422, a banned account is answered as nobody (404, the send refuses it with 422), and a number that names nobody is 404 (the send answers "not found" for a missing receiver, no longer the phone text). Tests: lookup and gift of an account with no phone (they failed on 1.1.169), the old rule's test replaced.

## [1.1.169] - 2026-11-29
- Tracker 144 (one way of gifting): the resolver of the typed recipient number (`VipRecipientFinder`) moved to the base as `App\Support\Identity\GiftRecipient`, so the store's dedicate form and the VIP's use the same one (public number, special id he wears or changed from while he still holds it, letters allowed, never `users.id`, two matches name nobody). The rule is unchanged; `GET /api/vips/recipient` and `VipDedicateAction` call the base class.
- Tracker 143 (top VIP levels are not kicked or banned): no code here. Kinds 9 (kick) and 15 (ban) are registered by the rooms in `vip.privileges` and are asked with `vip.privilege_has`; a level carries them from the panel (VIP Levels, field Privileges). The deploy command that would have set them was dropped by the owner (the panel does it).

## [1.1.168] - 2026-11-27
- Tracker 94 (ZG: "User not found" when gifting a VIP): the recipient lookup (`GET /api/vips/recipient?number=`) takes letters and digits and finds a person by the special id he wears or one he changed away from while he still holds it (scope `searchByUid`). It never answers by the internal id (a VIP is paid), nor by an ended or unworn number, and two matches answer nobody. The panel dedicate form (`VipDedicateAction`) asks for that number too (field `user_uid`, letters allowed); a post that carries only `user_id` still names that users.id.

## [1.1.167] - 2026-11-27
- The English `api.userVips` text now carries the `:vip` placeholder the notifier sends and the Arabic text already has (it had only `:duration`), so the import guard no longer refuses the Arabic translation.

## [1.1.166] - 2026-11-23
- #380: the commit-time push failure of a VIP grant is logged through a method that takes the exception, so the action never reads the text of an exception next to its toast.

## [1.1.165] - 2026-11-20
- Tests only: `VipWareKindsDoNotCollideTest` no longer names a room feature (its comments and the list of features that may register a store number); the open-features room-name ceiling of Vip goes 24 to 23.

## [1.1.164] - 2026-11-19
- The `badge` of a level reward label takes only an icon product that is enabled AND active for the VIP (`is_active_for_vip = 1`), the smallest id when two run; an old stopped icon product is no longer the badge (a level with only a stopped one falls back to its own still). Tests: `VipRewardLabelBadgeFromIconProductTest` (3 more).

## [1.1.163] - 2026-11-19
- The label of a VIP level as a reward (`VipPackageRewardKind::labels`, `VipKind::labels`, `VipRewardGrant::labels`) carries two more fields next to `name` and `image` (both unchanged): `media` is the raw `img` of the level, even when it is an animation (.svga, .mp4), and `badge` is the still picture of the level's badge: the picture of its VIP icon product (ware type 12, enabled, one read for all the levels; a server without the store has none) else the still of the level, null when it has neither. The events (charge, weekly star) read them through `EventPrizes::tiles`, so a level whose `img` is an .svga with no `image2` is no longer an empty prize. Tests: `VipRewardLabelBadgeFromIconProductTest`; `VipPackageRewardKindTest` expects the new keys.

## [1.1.162] - 2026-11-18
- Gift banner, the VIP side (kind 40: 30 and 31 are the room backgrounds and seats of RoomBackgrounds): new feature call `vip.privilege_item(userId, kind)` answers `{img, type}` of the item privilege on the highest running level that has an enabled product of the kind (null without VIP, switched off, unregistered or no product); the product form of kind 40 (the gift banner the Gifts feature registers) shows a picture and an animation only. Tests: `VipWareKindsDoNotCollideTest` (a number of the product form is one feature's ware type), `VipItemPrivilegeCallTest` (also pins that the kind's pack is written like the icon's and follows the VIP's main switch).

## [1.1.161] - 2026-11-18
- Tests only: `VipIconMediaInUserPayloadTest`, `VipIdentityEndpointTest` and `VipIdentityGuardsTest` carry the group `needs:Mall` too (they ask for the store through `RequiresTheStore`), so no Vip file is left in the needs-features ratchet.

## [1.1.160] - 2026-11-18
- Tests only: `VipIdentityAttributeTest` carries the group `needs:Mall` (it asks for the store), so the needs-features ratchet is green and the file is left out where Mall is not installed instead of skipping.

## [1.1.159] - 2026-11-17
- Identity in the stream token (S4): the `vip` attribute (`Support/VipIdentitySource`) is "level,productId" of the VIP a user runs and the icon he wears, "0" for none ("level,0" for a VIP with no icon worn); two reads for any number of users. New `GET api/vip/catalog` (every VIP icon product, product id => {img, anim, anim_type, aspect}, with an ETag and a 304), shaped by the same class (`Support/VipIconPictures`) as `GET api/vip/identity`, so a picture the catalog gives for the id in the attribute is the picture the identity answer gives for that user.
- The screens a user is on are told (`IdentityAttributes::changed`, once per 5 seconds per user) on every write that moves what he runs: a VIP row saved, deleted or restored (`UserVip` events; a row given to another user tells both), the main switch off (`VipCommon::deactivateVip`), the sweep of ended rows, and his own switch of a privilege (the icon, the coloured name). Needs Mall 2.1.118 (the worn icon's product id and the icon catalog); without the store every user is "level,0" or "0" and the catalog is empty.
- Tests: `VipIdentityAttributeTest`, `NoWriterOfAVipRowSkipsTheIdentityPushTest`. No word of the rooms left in the identity controller or its test (`VipKnowsNoRoomTest`).

## [1.1.156] - 2026-11-17
- `GET api/vip/identity`: the dead route limit `throttle:120,1` is removed. The api group limit (`throttle:api`, 90 a minute) is narrower and is the one that answers, so the route one never bit; one call carries up to 50 ids, 90 is enough. No behaviour change. Test: `VipIdentityGuardsTest::test_the_identity_route_carries_the_api_group_limit_and_no_other_throttle`.

## [1.1.155] - 2026-11-16
- `GET api/vip/identity`: the controller no longer preloads the levels itself (`privileges_preload`): the store call `mall.vip_icons_media` does it, so the reads stay the same for 2 people and for 50. Tests only otherwise: the guards (no token 401, switch off, a hostile list 422, the 91st call in a minute 429 because the api group limit of 90 bites before the route one of 120, an ended VIP / an icon not worn / a deleted user / a missing id all answer the same empty shape) and the read count with a cold cache. Tests: `VipIdentityGuardsTest`, `VipIdentityNeedsTokenTest`, `VipIdentityEndpointTest`.

## [1.1.154] - 2026-11-16
- The `vip` block of a user answer (`worn_vip`: me, the user cards V1, the live room owner, the moments author) carries the animated VIP icon and the shape of the badge for the identity row: `vip_anim` (the product's animated file, '' when it has none), `vip_anim_type` (the type the product says) and `vip_aspect` (width / height of the product's still picture, null when unreadable), next to `vip_img`. Only for a user who wears an icon: a user with none keeps the block exactly as before. They come from the call `mall.vip_icon_media`; a server whose Mall does not answer it keeps the block as before.
- New `GET api/vip/identity?user_ids[]=12&user_ids[]=15` (at most 50, signed in, VIP switch on): the badge of many people in one read, `{"12": {vip_img, vip_anim, vip_anim_type, vip_aspect}, ...}` with empty values for who wears none. The reads are the same for 2 people and for 50 (the levels of the page once by `privileges_preload`, then `mall.vip_icons_media`: users, icon packs and products). Test: `VipIdentityEndpointTest`.
- Removed the one-off script `deploy/oneoff/move-luxury-gifts-to-vip.php` and its test (the VIP section of the gift box was taken out by the owner; nothing runs it). No data change.

## [1.1.153] - 2026-11-15
- `users/details` (the user cards V1 of a list of people) no longer asks the VIP tables twice per user: `UserRepository::getUsersWithDetails` now asks the page's ids once by the payload key `privileges_preload` (the same key the moments feed and the level badges use), so the levels, the kinds every level has and the switches of the whole page cost a fixed few statements (2 users 5 statements and 10 users 21 before; now the same number for both). Test: `PrivilegeSwitchEnforcementTest::test_users_details_reads_the_vip_tables_the_same_number_of_times_for_two_users_and_ten` (red on the old repository: 7 statements for 2 users, 31 for 10).

## [1.1.152] - 2026-11-15
- Tests only, no behaviour change. The VIP products grid test (`VipProductTypesAreTheRegisteredKindsTest`) searched the whole page for the old kind names, so the sidebar entry «Badges» of a server that has the Badges feature failed it (the word «Badge» is in the menu, not in the type column); it now reads the page without the sidebar and first checks that the grid is there. `PrivilegeSwitchEnforcementTest` gains the page case: the payload key `privileges_preload` (what a list of authors, the moments feed, asks once with the page's ids) answers nine users in a few statements and the nine cards then read no VIP table. A list that draws other people's VIP data asks that key once with its ids; the feed of the moments does not yet (its owner adds one line in `MomentFeed::decorate`), so each author still costs two reads of `users_vips` there.
- The tests of the levels that read VIP follow what the code looks like today (nothing was deleted): the admin card badge and the level-up message are read from `CardLevelImages` and `LevelNotifier` (they left `UserPresenter` and `CustomNotification` when the levels became their own feature), `getPackWithType*` ask `vip.privilege_has` (Mall's readers), `chargeLevel` is the LevelsCharge feature's relation (the closed answer without it), the ware has one name (`wares.name_en` was dropped), and the closed level card answers a whole 1 (a float 1.0 cannot survive the JSON of that test).

## [1.1.151] - 2026-11-14
- One-off script `deploy/oneoff/move-luxury-gifts-to-vip.php` prints the gift's name from the translation system (the English value of `content.gifts.<id>.name`, else the name column) instead of the old `gifts.e_name` column. Only the report line changes: which gifts move, and to which level, is the same. No data change.

## [1.1.150] - 2026-11-14
- The fold of `vip_privileges.en_name` / `en_title` (migration `2026_11_13_100000`, not shipped yet, so it is edited in place) keeps what it replaces: every row's four old values go to `f_vip__privileges_language_backup` before the columns are dropped and `down()` puts them back; a translation that already exists and differs from the old column is rewritten to the old column's text and the replaced one is saved in the backup row (`replaced`), so a text typed on either side is never lost. With a default language that is neither Arabic nor English (French...) the column is the English text (the Arabic one when there is none) and the Arabic text is kept as the Arabic translation; it used to take the Arabic text as the column of a French panel.
- `PrivilegeKinds::sync` reads an old registration again (`name` in Arabic plus `name_en` in English) so neither text is dropped: the default language takes its half and the other becomes its translation, until Chat, Mall and Profile register translation keys. `NoSecondLanguageFieldTest` fails when code of the feature names `name_en` / `title_en` / `en_name` / `en_title` / `e_name` anywhere else (the products form, the grid and the privilege form of 1.1.148 read and write the one translated field; `wares.name_en` / `title_en`, which Mall drops, are no longer touched).

## [1.1.149] - 2026-11-14
- The privilege's page text (`description` in the registration of a kind in the slot `vip.privileges`) is a translation key (or a plain text) and is shown in the reader's language (`PrivilegeKinds::describe`); it was printed as the one text the feature registered.

## [1.1.148] - 2026-11-13
- One name and one title per privilege, no language in the field (owner 11-13: «one field, translated»). `vip_privileges` had `name` + `en_name` and `title` + `en_title`; now `name` and `title` hold the text in the panel's default language and every other language is a translation (translation page, key `content.vip_privileges.<id>.name`). The migration `2026_11_13_100000_fold_vip_privileges_language_columns_into_translations` moves every value first (the default language's text becomes the column, the other column becomes the translation of its language, an existing translation is never overwritten), then drops `en_name` and `en_title`; it refuses before writing when the translation tables or the language it needs are missing. The privilege form, the level's products form and the products grid show one box per text (no `name_en` / `title_en`, no mirror between columns), the VIP Settings answer, `vips/user/list` privileges and the panel lists read the text in the user's language with the fallback chain of `Translated::of`. A kind's registration (`PrivilegeKinds::register`) gives ONE `name` (and optional `title`): a translation key such as `mall::vip.frame` (or a plain text); the row's column is its text in the default language and the same key in the other installed languages becomes the row's translations. `name_en` / `title_en` / `description_en` in a registration are no longer read. The labels `Name en`, `Title en`, `en_name`, `title_en`, `e_name` left the lang files. `VipPrivilege` is `TranslatableContent`, and `slots.translatable` lists its two columns so the translation page offers them.

## [1.1.147] - 2026-11-12
- The VIP row of the profile menu declares its icon (`vip.menu.icon`, `slots.app_icons`): the admin can swap it from Settings > App icons; the picture bundled in the app stays the default (same file published as `app-icons/vip/menu_icon.webp`).

## [1.1.146] - 2026-11-12
- `EloquentVipGrant::addVipToUser` (the grant port): inside a caller's transaction (`DB::transactionLevel() > 0` at the call) a deadlock or lock wait timeout (1213 / 1205, or DeadlockException) is thrown, no longer answered false: it ended the whole transaction of the caller. With no transaction around (level 0) the promise stays: logged and false, so the loops of HostLevelService, RoleRewards and CoupleRewards are not cut. Tests: Tests/Feature/Vip/EloquentVipGrantRollsBackAFailedGrantTest (level above 0) and EloquentVipGrantAtLevelZeroTest (level 0); VipRewardGrantTest covers the DeadlockException branch of the reward port.

## [1.1.145] - 2026-11-12
- `VipRewardGrant::grant` no longer swallows a deadlock or a lock wait timeout (MySQL 1213 / 1205, or Laravel's DeadlockException): the database has rolled the caller's whole transaction back, so answering "skipped" let the caller go on over a dead transaction. They are thrown (as `WearService::wearQuietly` does); every other error is still logged and answered "not given". Tests: Tests/Feature/Vip/VipRewardGrantTest.

## [1.1.144] - 2026-11-12
- Rewards engine P2 review (VIP kind): the cost of a level prize in coins is rounded UP on the final result (it used to be floored, which recorded less than what left and showed a higher profit), and the proportion is done in integers (100 coins for 30 days, 7 days given: 24, not 23; the price column is a bigint, so it is already whole coins). The kind's name key `vips` is now translated in all 16 languages of this feature (14 had none). Tests: Tests/Feature/Vip/VipKindTest.

## [1.1.143] - 2026-11-12
- Rewards engine P2, the VIP kind: the level is now ONE reward kind of the engine, `Services/VipKind` (key `vip`), registered once from the provider on `App\Rewards\RewardKinds`. It sits on `VipCommon::createUserVip` and replaces the three ways a level was given as a reward: the reward granter (`VipRewardGrant`), the prize kind's grant (`VipPrizeKind::grant`) and the port's own write (`EloquentVipGrant`): all three now hold no logic and call `VipKind`. `message`, `image` and the receive type come from the `RewardContext` (the Milestones message and picture reach the official message); the ranking origin still adds no message of its own. `Rewards::revoke('vip', ...)` takes back only the levels one origin gave (`removeVipFromUser`). `costCoins` is the level's price pro rata for the days given, written to the ledger row. It does not swallow: no usable duration or a missing level is a Skipped outcome, a database error is the exception (the engine takes the call and its ledger row back); the older granter and the port keep their promise to log and answer "not given".
- Kept on purpose until P3 (callers outside this feature still ask the older registrations by name): the `RewardGrant` registration of `vip` (Levels, the couple rewards), the `RewardPickers` registration (the level-reward forms), the `PrizeKinds` catalogue with its `grant`/`revoke` (ten callers in other features: HostLevel, Milestones, RoleRewards, TribeReward, EventPk, Events, AdminPositions). The catalogue half of `PrizeKind` is not touched. A BOUGHT level (`Api\VipService`) is a purchase with its charge and stays outside the engine; the admin dedicate actions stay for P4. Baseline of `NoRewardGrantOutsideEngineTest`: `EloquentVipGrant` leaves it, `VipService` is now `permanent` with its reason, the maximum drops 37 to 36. Tests: Tests/Feature/Vip/VipKindTest.

## [1.1.142] - 2026-11-10
- Dead code removed (grep over app, Modules, routes, config, resources, tests: no caller anywhere): `OVip::wareIcon10()` (a relation nothing loads or reads) and `ChatPinLimit::forgetColumnCheck()` (a test seam no test calls). No behaviour change.

## [1.1.141] - 2026-11-10
- Panel kit (cleanup): the hand-made HTML of the level grid and of a level's privilege page is drawn by the kit: the back, setting and add buttons are `KitCell::link`; the edit and delete buttons of a product row, the delete button of the user's VIP tab and the link-an-existing-item form are `x-panel.button` in Blade views (`admin/partials/*`); the price cell, the privilege text page and the coin picture are Blade views with kit classes; the failure of the gift dialog is `adminToast` instead of `alert()`. The delete asks through `data-confirm` instead of `confirm()`. No behaviour change.

## [1.1.140] - 2026-11-10
- Dead code removed: the level form printed an alert script when the session held `show_alert_vip`, and nothing in the application ever put that key in the session (grep: only the reader and a forget remained); both are gone. No behaviour change. Test: Tests/Feature/Admin/VipGiftOvipLookupTest covers the one admin route that had no test (admin/gift-ovip).

## [1.1.139] - 2026-11-10
- Texts only: the app text shown when no account has the typed ID reads «لا يوجد مستخدم بهذا ID» / "No user with this ID" (it said «please try again later», wrong: the ID does not exist). The key is unchanged; the English text now ships in Resources/i18n/app/en.json. Test: Tests/Feature/Vip/VipArabicAppTextsFollowTheOneTermListTest

## [1.1.138] - 2026-11-10
- The migration 2026_11_06_100000_fill_blank_privilege_row_titles calls no application code any more (it ran PrivilegeKinds::sync(), which reads the kinds the installed features register at boot): it does nothing, and the same fill (rows of the registered kinds made, blank titles filled, an admin's text kept) happens on the first read, because every reader goes through PrivilegeKinds::query(). The one reader that did not, the privilege page of a level (OvipGiftTapController), read the row straight and showed no picture on a database nobody opened the privilege list of; it goes through PrivilegeKinds::query() too. Test: Tests/Feature/Privileges/PrivilegeRowsAreMadeOnFirstReadTest

## [1.1.137] - 2026-11-10
- Texts only: the keys the base defines in resources/lang and this feature carried again with another text: the base text is the one shown now (cleanup K-1110); this feature drops its copy of Icon, color, days, img, key, level, setting, show, sort, title. The panel and the API read the same texts from the base. No behaviour change

## [1.1.136] - 2026-11-10
- Texts only: the Arabic text «تفعيل/تعطيل» under the key `enable` is removed because it is dead: nothing in the feature reads that key (the base defines `enable` as «الحالة»).

## [1.1.135] - 2026-11-10
- Texts only: the keys the base defines in resources/lang and this feature carried again with the very same text (cleanup J-1110); this feature drops its legacy copies, identical to the base text, of Done, user id, Level, Actions, Created at, ID, Id, Image, Name, Settings updated successfully!, Title, Type, Unknown, Updated at, add, back, bottom, expire, file, image, left, name, num, price, receive_type, right, svg, top, total, type, video, Icon, color, days, enable, img, key, level, setting, show, sort, title. The panel and the API read the same texts from the base. No behaviour change

## [1.1.134] - 2026-11-10
- The 1.1.133 fix did not reach the charge king page: a `vip` prize is read through Rewards, which reads the older RewardGrant port (`VipRewardGrant::labels`), not `VipPackageRewardKind`. That one now hands the still `image2` for an animated `img` too, through the same helper. Test: the Rewards->label('vip') path in Tests/Feature/Services/VipRewardLabelGivesTheStillPictureTest.

## [1.1.133] - 2026-11-10
- A VIP level as a reward (charge king page, super-package screen) hands the still picture `image2` when its `img` is an animation (.svga, .mp4 ...), and no picture when there is none: it used to hand the .svga, which an <img> cannot draw. Test: Tests/Feature/Services/VipRewardLabelGivesTheStillPictureTest.

## [1.1.132] - 2026-11-10
- Texts only: the keys that several features carried with the same text (and the same spelling mistakes) are defined once, right, in the base (resources/lang); this feature drops its copy of dedicate, img1. The panel and the API read the same texts from the base. No behaviour change
- The products grid column heading of `get_type` reads `how_to_get_it` ("How it is obtained" / "طريقة الحصول عليه") under a key of the feature's own: the base now defines `get_type` as "base type" and wins at runtime, which would have changed this heading

## [1.1.131] - 2026-11-08
- The English name of type 12 (`wapel`) is «Entrance Banner», not «Avatar Aura»: it is an arrival banner with an animation holding the player's picture and name.

## [1.1.130] - 2026-11-08
- Like the store: the product form's price is coins (`🪙`, whole numbers: `digits(0)`) as the level form's; the English name of the avatar aura privilege is «Avatar Aura» (was «Wabble»); the range placeholder of the duration field is the same isolated text as the store's.

## [1.1.129] - 2026-11-08
- The designer's notes. Privilege form: the title is optional (only the name is required, in the default language); the two pictures and the type stay required. Product form: «Quantity», «Color» and «SVG» use keys of the VIP's own (the base words them «No», «color», «svg»); the coloured-name product's colour label is «اللون» with no colon and a line under it saying what it colours.
- The level form is in four sections (level, pictures, colours, price and privileges); its pages are named «VIP Levels» / «مستويات VIP» (the create and edit pages were «VIP» / «عضوية مميزة»).
- The duration field's range placeholder is isolated (`⁦1 - N⁩`), so an Arabic page no longer reads it «N - 1» (the base view `admin/fields/duration.blade.php`).

## [1.1.128] - 2026-11-08
- Panel audit 2026-11-08 (VIP rows). The VIP product form has one name and one title in the panel's default language (the other legacy column, `name`/`name_en` and `title`/`title_en`, only mirrors it while blank; an old client that posts the legacy column alone is still read); the product page no longer shows the two English fields; the create form no longer draws an empty disabled ID; the price symbol is the coin like the level form's; the product's status switch/column is «الحالة / Status» and its «active for VIP» switch uses a key of the VIP's own (the base words `active_for_vip` in lower case) (the base wording «ممكن/معطل» is no longer used here).
- «Extra pinned chats» of a level is no longer required (blank means none). The level's price stays required: a level with no price is not for sale.
- Arabic words: the gift page is «إهداء VIP» (was «أهداء vip»), the switch «تفعيل VIP», and the store gate «للشراء بعضوية VIP (أقل مستوى)» like the store.
- A product's level is prefilled from the address on the create form.

## [1.1.127] - 2026-11-08
- The privilege icon's name is asked after the boot (`app()->booted`), not inside `boot()`: asking for an Arabic text there made the translator keep an Arabic that still lacked the other features' JSON folders, so texts of other features came out in English.
- The VIP registers its condition for the games from `boot()` (`games.unlock_conditions`, key `vip`): any non-deleted VIP row, running, ended or a daily gift, opens the games; no number; skipped when the games are not installed. Two keys: `games unlock: has vip`, `games unlock: has vip hint`.
- The coloured-name colour of a product is the panel's HEX input (`<x-panel.color-input>`), validated with `PanelHexColor`; the browser's colour picker is gone from the form.
- The privilege form has one name and one title, typed in the panel's default language and stored in the column of that language (the other legacy column only mirrors it while blank; nothing is dropped). The two pictures stay required and each refusal names its picture (`the active image is required`, `the inactive image is required`).
- Tests: 33 source-reading, removed-feature and duplicate tests removed (list in `_ops/certificate/tests-cleanup-vip-2026-11-08.md`); `VipInstallOnAnEmptyServerTest`, `VipInstallRemoveTest` and `NoStoreHidesNothingTest` follow the base.

## [1.1.126] - 2026-11-06
- The call `vip.set_privilege_switch` is no longer registered: its only caller was the store's removed `PackService::changePackMode`.

## [1.1.125] - 2026-11-06
- `VipWares::existsOfType` is gone from the VIP's port: its only caller was the removed privilege switcher.

## [1.1.124] - 2026-11-06
- The privilege registration no longer has a `switch` name key (nothing in the VIP read it since `PrivilegeKinds::switches()` went); the features that registered it drop it from their side.

## [1.1.123] - 2026-11-06
- Dead code gone with the old privilege settings page: `PrivacyPackSwitcher`, `PrivilegeKinds::switches()` and `VipBag::privilegeSettings` (nothing called them; the VIP center switches through the privilege switches port). The tests that only drove them went too.

## [1.1.122] - 2026-11-06
- The two texts whose meaning the design keeps get a key of the VIP's own instead of the key other features use: the store's charge button `Top up your balance` («اشحن رصيدك») and the bag tile's subtitle `Bag is empty` («فارغة»). The English screen shows the new words. `Empty` and `Recharge` are no longer VIP keys, so the one-value ratchet stays green.

## [1.1.121] - 2026-11-06
- Five Arabic keys of the app took another text than the same key has in other features (`AppKeyOneValueRatchetTest`); the VIP takes the text the others have: `Empty` (لا يوجد شيء هنا), `In use` (مستخدمة), `Try again` (حاول مرة أخرى), `Recharge` (إعادة الشحن), `You need {amount} more coins` (تحتاج {amount} كوينز إضافية). No other feature's text changed.

## [1.1.120] - 2026-11-06
- The store's level line (name and length) is one translation key with two variables, `{name} · {days}`, with its Arabic in `i18n/app/ar.json`; the app no longer writes the separator in code (the i18n coverage guard counted it as a hardcoded text). No server code changed.

## [1.1.119] - 2026-11-06
- The VIP names no room, broadcast, PK, mic, seat, boom or kick any more (owner 2026-11-06: no feature of his mentions the rooms). Removed: the `roomboom.blocking_reward` calls of the level delete (the store's own product guard and `mall.ware_used_by` stay), the `roomMembers` list scope, the room and kick translation keys (`room not found`, `hide room`, `hidden room`, `user ender room anonymous`, `user can not kick out from room`, `NoKick`, `Microphone Aperture`, `anonymous man`), the room words of FEATURE.md, LISTING.md and market/listing.json, `MicWaveTakeOffTest`, the PK reward-reclaim test, and the room kinds (9, 15, 16, 17) of the tests' kind helper. Guard: `VipKnowsNoRoomTest` (migrations, replays, the changelog and the signature are the only files left out).
- The old privilege settings routes `GET getUserHides`, `POST hide` and `POST un_hide` are gone with their controller and list (the centre's `vips/settings` and `vips/settings/switch` are the only page; the app never called the old three). `OldPrivilegeSettingsRoutesAreGoneTest` proves it.
- Tests adopted from the moved set: `VipDedicateAuthorizesLikeItsButtonTest`, `VipTabIsNotDrawnByTheBaseTest`, `VipAbsoluteWritesTest`, `VipPurchaseIsOneTransactionTest`. `VipRewardGrantTest` runs on the VIP alone (the relation on the levels' reward row is judged where Levels is installed). `CatalogAssetFixSeederTest` skips where the seeders' features are absent.

## [1.1.118] - 2026-11-06
- Round 4 of the review. Arabic: the counted texts take the form of their number in the app ("4 من 6 امتيازات", "باقي 3 أيام من 5": few and many forms, 25 new keys), the gift texts are formal («أرسل هدية», «أو أرسله هدية»), and two colloquial lines ("You now have", "You have to buy VIP") are formal. No privilege of the closed rooms is in the settings answer (a test registers one as the rooms' and closes them), and VIP registers none. Not changed here, for their owners: the chat's hidden read receipts (29), the profile's animated picture (22) and the store's frames, bubble, entrance and wabble (4, 28, 5, 6, 12) register no `user_switch`, so they show as a bare "On" with no button.

## [1.1.117] - 2026-11-06
- Round 3 of the review (app side; no server code changed). The guest's "what you get with VIP" tiles and the next-level card show each privilege's own picture; the bag's failed load has a full-width main retry; the gift buttons carry the gift mark. A test pins that one user's 20 recipient lookups do not lock out the next user (`vip-recipient` is per user).

## [1.1.116] - 2026-11-06
- Round 2 of the review. The gift lookup counts on a limiter of its own (`vip-recipient`, 20 a minute per user, registered by this module) instead of the shared unnamed `throttle:20,1`, so other throttled calls of the same user no longer eat its quota. `GET /vips/recipient` answers a banned account with the same 404 as nobody; sending to it is still refused with 422.

## [1.1.115] - 2026-11-06
- Round 1 of the centre's review. A banned account receives no VIP: sending one to it, and buying one for it (before any coin moves), are refused; `GET /vips/recipient` answers 422 for it. `recipient` answers one 404 for every "no such person" (missing, not digits, an array, no phone), has its own throttle (20 a minute), and prefers the exact public number over a small id that happens to be the same digits.
- `state` says `active` only while the gate would give the privileges (switched on and an end that is ahead or permanent); a switched-on row with no end is not `active`.
- The gift-history copy of the older gifts runs when `vip_gift_logs` is empty (not only when the table was just made); a copied purchase is dated by the purchase, a copied send by the row's last touch (approximate: the send moment was never recorded).
- Three Arabic texts for the app ("{count} privileges", "1 privilege", "Confirm the purchase").

## [1.1.114] - 2026-11-06
- The VIP center's server side. Every row of `/vips/user/list` says where it stands in one word (`state`: bag, active, paused, ended) with its end (`ends_at`, null until the first use) and its whole length (`total_days`).
- `GET /vips/settings` lists every privilege the installed features registered with its button, whether his level unlocks it and the lowest level that does; `POST /vips/settings/switch` turns one on or off. A privilege he wears (frame, entrance, bubble) can have a button too (`user_switch`), not only a behaviour: `vip.privilege_has` answers false for it while it is off.
- The Arabic texts of the centre are in the module (VIP Center, Settings, Bag, Store, gift sheet). The old "Vip Privilege" settings text is gone: the settings page lives inside the centre.
- The VIP icon is held by any running level (picked on it or not) and has a button.
- `GET /vips/gifts` is the gift history (sent / received), written with each gift in a new table `vip_gift_logs`; `GET /vips/recipient?number=` finds the person a gift goes to by the number people see and answers the small id.

## [1.1.113] - 2026-11-06
- A privilege kind whose name nobody translated (the store's "ware_type_21" when the rooms feature that translates it is off) is never shown as its key: the name stored with the privilege is shown instead.
- The blank titles of privilege rows are filled when the update runs (a migration the update's `appgo:sync` and `feature:upgrade` run), not only when somebody opens the panel's privilege list.
- Tests only: the privilege tests pass with or without the features that register privileges (Mall, Chat, Profile): the helper takes its kinds back out after each test, a test about VIP alone empties the registry first, the sends and grants use `to_user_id` / `user_id` (the small id), and the tests that drive another feature's screen (SpecialId, Mall, CP, countries) are skipped, with the reason, where it is off.

## [1.1.112] - 2026-11-06
- The privilege form requires only the name and title of the panel's default language (English default: the English ones; Arabic default: the Arabic ones); the other language is optional and comes from the translation system. Before, both were always required.

## [1.1.111] - 2026-11-06
- A privilege row made for a kind a feature registered by name only now carries that name as its title and English title (the form requires both, so no picture could be saved); rows already made blank are filled the same way, a title an admin wrote is kept.
- The privilege form's type select lists every registered kind, a switch kind (the store knows only wares) included, so the type is posted.
- `/vips/list` sends only the privilege rows of kinds an installed feature registered, as `/vips/user/list` already did.

## [1.1.110] - 2026-11-06
- Tests only: the reward-screen picker test checks that the ranking screen is among the screens that open the VIP level picker, not that it is the only one (other features register `cp-level`, `daily-gift`, `reward-level-interval`).

## [1.1.109] - 2026-11-05
- The screens that open the VIP level picker are read from slot `reward.screen` (each reward form's feature registers its own), not from a list of screen names written in the provider: a screen of a feature that is off or not installed is no longer listed, and the daily task reward screen (`daily-task-reward`) opens the picker once its feature registers it.

## [1.1.108] - 2026-11-05
- The VIP products screen takes `expire` 0 (a VIP product lasts as long as the VIP does, and the level form creates its products with 0): the field is a plain number of days, 0 to the column's limit, with its help line; before, the duration field refused 0 with «must be at least 1» and nothing was saved. A refusal shows its message on the page.
- A product saved active for a level (the screen's own switch) makes that level carry its kind (`vip_prev`). A holder is given the active products of the kinds the level carries; a product alone gave nothing, and the next save of the level form switched off every product of a kind the level did not carry (the frame, the entrance and the bubble; only the icon, which every level has, stayed on).

## [1.1.107] - 2026-11-05
- The VIP products screen (`wares-vips`) names the types from the kinds the installed features registered (VIP's own icon included): its grid column and filter no longer carry a list written in the controller («Microphone Aperture», «Badge», «NoKick», «vip gifts», «no pan», «hidden room», «anonymous man» ...). An old product of a kind nobody registers shows its raw value.
- A save naming a kind no installed feature registered writes no wearable field (picture, animation, half image, key): the legacy field groups apply to registered item kinds only.

## [1.1.106] - 2026-11-05
- The user answers carry the card flags the installed features registered (`card_flag` of their privilege kind), not a list VIP wrote with other features' names; a feature that is not installed leaves no key. A flag named `vip_*` stays in the `vip` block.
- The privilege settings page (store-less install) takes each privilege's name and text from the feature that registered it, with a generic line and the registered name when it gave none; the per-feature lines (hide room, sound effect, visit, country, last active, colour name) left the VIP language files.
- A gift or a send names its receiver by `Ids::one`: "12abc", "1.5" and "1e3" are nobody, not user 12/1.
- Removed OVip::getTranslation (read by nothing).
- VIP registers the store purchase gate (slot `mall.buy_gate`, its levels): the store shows its "Buy with VIP" product field only while a feature registers one.

## [1.1.105] - 2026-11-05
- The app side of the feature draws its own 3D icon (app kit); no server behaviour change.

## [1.1.104] - 2026-11-05
- The list of privileges a level can carry comes from the features that are installed, not from a table VIP ships (owner, 11-05: VIP itself has no privileges, the features add theirs). A feature registers each of its own kinds in the panel slot `vip.privileges` from its provider's boot (`PanelSlots::register('vip.privileges', '<kind number>', '<owner>', [...])`; the shape and the two modes, `item` = a store product per level and `switch` = on or off for the level, are written in `Support/Privileges/PrivilegeKinds.php`). VIP registers one kind itself, the VIP icon (10), which every level has without being picked. Gone: `Database/Seeders/VipPrivilegeKindsSeeder.php` and `data/vip_privileges.json` (the seeder is out of `feature.json`), `Support/Privileges/PrivilegeTypes.php` (the fixed numbers 9, 13-20, 22), `PrivilegeSwitches::ENFORCED` (a kind says `user_switch` now), `PrivilegeGate::kickProtectedId/banProtectedId` and the calls `vip.kick_protected` / `vip.ban_protected` (kick and ban protection belong to the rooms, which register them when they open), and the `vip_gifts` answer (the app never reads it). The animated-avatar kind (22) is the PROFILE's, not VIP's (its server check `ProfileAvatarStore.php:52` / `ProfileService.php:156` and the app's `edit_information_bloc.dart:98` read it): the profile registers it with `card_flag => 'vip_upload_gif'` and VIP answers `vip.vip_upload_gif` from the registration (false when nobody registered it). The wabble pop-up (`POST check_wapel`, `WapelController`, `WapelService`) is the rooms' (it sends a command inside a room) and left VIP with its route; `room_data` and `animated_media` left `requires` (VIP used neither). Every reader takes the registered list: the level form (`Admin/Selectables/Privileges`), the products form and grid (`WareVipController`), the privileges grid, the app's `vips/user/list` privileges, the privilege settings page (`getUserHides` lists the registered kinds that name a switch), the user-card flags and payload keys (`UserResourceParts`: a flag nobody registered stays in the answer as false), the gift tab text (a kind's `description`), `OVip::privilegs` and the gate (a kind whose feature is off or removed is not on the level for any reader). With nothing registered the list is the icon alone: an install writes no row, the panel and the API show no privilege, and a level can be created (the level form no longer requires a privilege; saving a level also creates the level's own VIP-icon product). Tests: Vip/Install/VipInstallsEmptyTest, Vip/Privileges/PrivilegeKindsRegistrationTest; the other tests register the kinds they need (`Tests/Support/RegistersLegacyKinds`).

## [1.1.103] - 2026-11-05
- The Arabic of the panel pages reads right: «إعدادات VIP» (was «اعدادات Vip»), «الـVIP» (was «ال VIP»), «إهداء» with its hamza.

## [1.1.102] - 2026-11-05
- A VIP installs EMPTY (owner, 11-05): no level, no item, no subscription, no test account. Gone: `VipCatalogSeeder` (it seeded two levels, `VIP 1` and `VIP 2`, with their links to privilege kinds: `data/ovips.json`, `data/vip_prev.json`), `VipBackgroundImageSeeder` and the seven level pictures it shipped (`Resources/public/images/Vip/vip_background1..7.png`), `CreateUsersAccountsSeeder` (twenty test accounts with a random VIP), `UserVipSeeder` (a one-off repair of old subscriptions, listed nowhere), `OVipAssetFixSeeder` (it cleaned two lost uploads of the removed levels) and `Support/LevelColorDefaults` (it painted the seeded levels; a level added from the panel starts with no colour of its own and the app draws it from its roles). What stays is the list of privilege KINDS (`vip_privileges`: a type number, its name and its icon), now seeded by `VipPrivilegeKindsSeeder` alone: the level form and the item form pick from it and the code reads it, so it is part of the code, not content. No migration deletes anything on a server that already has levels (a one-time clean-up of a demo is a script run by hand). The app's page of a server with no level shows the kit's empty state under the page's own header (no tabs, no buy button). Tests: Vip/Install/VipInstallsEmptyTest (no seeder or migration writes a level, a link or a subscription; every seeder the feature lists leaves the three tables as they were; every reader answers with no level; the panel opens empty and a level added from nothing reaches the app list); the app: vip_installs_empty_test.

## [1.1.101] - 2026-11-05
- A VIP goes to a person by the small id (`users.id`) only. The shown numbers (public id, special id) are for searching and picking; after the pick, the gift and the send run on the id that never changes. `POST vips/buyVip` (type 1) and `POST vips/send-to-user` both take one key now, `to_user_id` (a whole number from 1; anything else is refused with 422 before a coin moves), instead of `to_user` and `user_id`, and look the person up by `users.id` (a person who only shows 5000 no longer takes the gift of the person whose id is 5000). The panel's VIP dedicate form asks for the ID (a whole number, looked up by `users.id`) under the key `user_id`; the old key `user_uid` and its two texts are gone. The app sends `to_user_id` and the picked row's `id`. Tests: Vip/Purchases/VipMoneyGuardsTest (a gifted VIP and a sent VIP reach the small id, the bad keys are refused).

## [1.1.100] - 2026-11-05
- The price and the length of a level in the app's bar under it are written in the form their count takes: Arabic said «5000 عملات» and «30 يوم», and says «5000 عملة», «30 يومًا», «عملتان», «3 عملات», «7 أيام» now (the plain text for a count of one and for a hundred and more, the dual, a few for 3 to 10, many for 11 to 99, the way the store writes the time left). The app texts are the feature's own file: eight keys (`{count} Coins`, `{count} Coins few`, `{count} Coins many`, `two coins`, `{count} days`, `{count} days few`, `{count} days many`, `two days`) replace `Coins` and `days`, which no VIP screen asks for any more (the base key `Coins` stays with the other features that read it). Test: Vip/VipArabicAppTextsFollowTheOneTermListTest (every form, and the owner's terms inside them); the app side is tested against this file.

## [1.1.99] - 2026-11-05
- A level delete removes only a picture the panel's own upload could have written. After the commit it took whatever text sat in `img` and `background_img` off the panel's disk, and that disk also holds what other features keep there (chat media, avatars): a level whose picture column held `chat/x.jpg`, or a path that climbs out of the upload folders, deleted that file. The store keeps the same rule for the pictures of a product (a plain path under `images/` or `files/`, every part after it a plain name); `Support/LevelPictures` carries it here, because VIP stands without the store. A value the rule refuses is left where it is, and keeps no other picture of the level back (the disk throws on a control character, and the throw after the commit is swallowed). Tests: WithStore/Regression/VipLevelOwnImagesGoWithTheRowTest (seven values that point elsewhere in both columns, a control character) and Vip/LevelPicturesRuleTest.
- The log lines the support reads are errors now, not warnings (a client runs at LOG_LEVEL=error, where a warning is written to nothing): a level reward the winner did not get (`VipRewardGrant`), the grant and the take-back that a base without the VIP feature refuses (`NullVipGrant`), and a privacy switch that was not written or a switch table that is missing (`EloquentPrivilegeSwitches`). The tests that pin the lines now ask for `error`.

## [1.1.98] - 2026-11-05
- Deleting a VIP level no longer takes its two pictures (the badge `img` and `background_img`) ahead of the row. Encore's Form::destroy wipes the files of the form's own file fields before `$model->delete()`, and the level form listed both, so a delete that a later listener refused, or whose transaction failed after the pre-checks of the controller, left the level without its pictures with the row still there. The form of a delete now has no file field (`isDeleting()`, the same rule as the products screen) and the pictures go once the delete has committed (`OVip::boot`, `AfterCommit::guarded`; a failed wipe is logged, never shown to the admin). The edit and create forms keep both fields. Test: WithStore/Regression/VipLevelOwnImagesGoWithTheRowTest.
- The product form's colour picker (coloured name, type 18 / 21) opened a product with no colour on a grey written in the controller (`#ccc`, which a colour input does not even accept); it opens on the panel's own strong-border grey now, and the stored colour is escaped where it is written into the page. The level colour defaults (`LevelColorDefaults`) are unchanged: they are the level's own data, written into empty columns of `o_vips`.
- Test: `VipLevelHasNoBottomBarColourTest` no longer skips on a database that never had the `bar_color` column (a skipped test fails the suite): the post of a bottom bar colour must still save the level there, and leave the column empty where it exists.

## [1.1.97] - 2026-11-04
- Saving a product on the VIP products screen (wares-vips) works again. Every update (the edit form, the grid's enable and active-for-VIP switches, the quick edit of the name) answered 500 `Undefined constant self::SPECIAL_ID` and changed nothing: the field table of the screen (`VipWareFormFields`) still named a special-id group whose constant the separation had removed, and every update reads that table to drop the fields the product's kind does not own. A create never reads it, so it kept working and nobody saw it (found in the review of the VIP store branch). The group is gone from the table: the form defines no special-id field and a form writes only the fields it defines, so a posted `value`, `category_id`, `id_animation` or `id_color` is never written by this screen (the test pins it). Test: WithStore/Regression/VipProductSaveWritesTheRowAndItsFilesTest (the saves of the grid, an edit and a create with a picture and an animation, no special-id column written).

## [1.1.96] - 2026-11-04
- The VIP products screen (wares-vips) no longer takes a product's files ahead of its delete. Its form was built from the request even in a delete, so a delete that named a kind (`?type=4` in the address, or a type in the body) gave the form that kind's picture and animation fields, and Encore's destroy removed both files BEFORE the row delete with no way back: when another feature's listener on the product's deleting event then refused it, the row stayed in the panel without its files (found in the review of the store's ware kinds, V4; the panel's own delete icon names no kind, so only a hand-made request reached it). The form of a delete now has no file field whatever the request names, the rule of the store's WareController::isDeleting(); the pictures of a deleted product are removed by the store itself once the delete has committed (Mall 2.1.17 and later, on the product model's deleted event; before it nothing removed them), never by this form ahead of it. The create and edit screens are unchanged. Test: WithStore/Regression/VipProductDeleteTakesNoFileBeforeTheRowTest.

## [1.1.95] - 2026-11-04
- A VIP prize of the ranking adds no message of its own: the payout used to give it with sendNotification 0, the reward port gave it with the VIP's default (1), so the winner got a second official message and a second push beside the ranking's notice (Adam's review of the rewards, owner decision 2026-11-04). VipRewardGrant gives it silent for the origin `gift-ranking`; every other surface that gives a VIP through the port keeps the VIP's own message. Test: Vip/VipPrizeOfTheRankingAddsNoMessageTest.

## [1.1.94] - 2026-11-04
- `Resources/i18n/app/ar.json` carries "VIP" («VIP»): the one Arabic text of the app's own VIP file (lib/src/features/vip/translations/ar.json) that the server did not have. The app file's VIP lines go at the merge. Test: Vip/VipArabicAppTextsFollowTheOneTermListTest.

## [1.1.93] - 2026-11-04
- The level picker (OVips) is offered on the ranking prize screen (`ranking-types`): the screens the panel's `_handle_selectable_` may open it for gain `ranking-types`, like the ware and badge pickers of the same form. A staff account holding only create-ranking-types or edit-ranking-types was refused the VIP picker with 403. Test: Rbac/VipLevelPickerIsOfferedOnTheRankingRewardScreenTest.

## [1.1.92] - 2026-11-04
- The bottom bar colour of a level (`bar_color`) is removed. `git log -S bar_color`: it came with 1.1.75 and nothing ever painted it - the app read it, handed it down two widgets and the bottom bar never used it (the bar is the scrim role, pinned by the app's screen test; the per-level list it replaced went the same way). The level form no longer offers it, `/vips/list` and `/vips/user/list` no longer send it, the entity does not fill it, and the colours migration and the seeded defaults no longer create or fill it (the page background and the two golds stay). A server that already ran the first version of that migration keeps the unused column: nothing reads or writes it, and it is not dropped (that would be a one-off, not a migration). The app side drops it from VipLevelColors / VipLevelLook. Tests: Admin/VipLevelHasNoBottomBarColourTest, Api/VipLevelColorsTest.

## [1.1.91] - 2026-11-04
- The Arabic texts the VIP sends to the app (Resources/i18n/app/ar.json) follow the one-name-per-concept list: "Become VIP" is «كن VIP», "Coins" is «عملات» (it was «كوينز»), "days" is «يوم», and the two "No one with this ID" messages use the base's wording («لا أحد لديه هذا ID !!», «لا يوجد أحد بهذا ID، يرجى المحاولة مرة أخرى لاحقًا...»). Texts only.

## [1.1.90] - 2026-11-04
- Deleting a VIP level whose own product (get_type 1) a feature still gives as a prize is refused BEFORE any file is touched. The panel's destroy asks the store (mall.ware_used_by) about the products the levels of the batch own, next to the Room Boom check, and answers status false with where the product is used (vip::dashboard.levelProductInUse, ar and en). It used to remove both images and only then be refused by the store, leaving the level in the panel without its images, and in a batch the levels before the refused one already deleted. The linked store items (get_type 4/6) are only unlinked by the delete and are not asked about. Test: WithStore/Regression/VipLevelDeleteKeepsItsFilesWhileItsProductIsAPrizeTest.

## [1.1.89] - 2026-11-04
- Tests only. The special id left the store, so the VIP's special id tests are written again on the special id feature's own write path (POST use-special-id and its keeper, buy-special-id, send-special-id, the panel's gift) with the guards the bag's wear had: a stale holder lets go of the value before the UNIQUE index, the clock starts at the first wear and never again, the history is written and moved to the number worn last. New: buying one level twice gives two separate subscriptions that are never merged (one is worn, the other is sent to a friend, and the worn one cannot be sent); the plain `feature:install vip --apply` (no --force) on a server that never had the VIP ends 0, closed.

## [1.1.88] - 2026-11-04
- Money review fixes: a `vip_id` that is not a whole number is refused (422) instead of a 500; a level priced under 1 is not sold (422, `not_for_sale`); "use" on an ended subscription is refused (422, `vip_expired`) instead of giving its items 30 more days; "use" no longer switches back on a product the admin turned off (`enable` is not touched); deleting a VIP grant from the panel (route and grid action) takes what the user wears of it off first, so `users.dress_N` is not left on a deleted item, and the route answers 404 for an id that is not there and runs in one transaction. New guard tests: a charge that returns nothing, the gift to yourself, who may send a VIP, the buy route's idempotency, the 30 day cap of an admin without the full grant. The migrations inventory follows the build 10 base. `VipWorksWhileTheBagIsClosedTest` no longer needs the login phone column.

## [1.1.87] - 2026-11-03
- The profile VIP tab has its delete button back (a kit form with a confirm, posting to admin/delete-user-vip/{id}); its tests and the VIP tests follow the base: the store's tests are skipped by name where the store is not installed, the receiver of a VIP is found by the number the server shows.

## [1.1.86] - 2026-11-03
- The gift VIP-tier relation is put on the gifts model through the FeatureModels key 'gift' (the VIP names no class of the gifts); the install and separation tests follow the base (switch gate, users columns).

## [1.1.85] - 2026-11-03
- The VIP no longer names the wallet or the store: it takes coins through the wallet's calls (wallet.coin_balance, wallet.charge_coins, wallet.insufficient_response) and talks to the bag and the wares through its own VipBag and VipWares ports answered by vip_bag.* and vip_wares.* feature calls. Without the wallet the sale is closed (the levels show, the admin can still grant a VIP); without the store a VIP carries no wares. The wallet and the store are optional.

## [1.1.84] - 2026-11-02
- A VIP level carries a number of extra chats its members may pin to the top (set in the level form, 0 = none); the chat reads it through the chat.pin_limit slot. The unused buy_aristocracy setting is gone (nothing read it)

## [1.1.83] - 2026-11-02
- A failure of the exp call (levels.award_exp) no longer cancels a paid VIP purchase: it is asked after the commit, guarded, and logged if it fails

## [1.1.82] - 2026-11-02
- The exp of a VIP purchase goes through the levels feature's call (levels.award_exp, source vip.purchase) instead of the old level-exp port, and the source is registered in the levels.exp_sources slot; nothing is awarded, and nothing breaks, where levels is not installed

## [1.1.81] - 2026-11-01
- Code only: the follow, UID and country classes it names moved into the profile module (renamed namespaces, same behaviour).

## [1.1.80] - 2026-10-30
- The app side installs from a clean base alone: it carries its own idempotency key, price reader, send-to-user row and animated-picture wrapper, reads the rank pictures from profile.tiers and fills user.look / profile.name_look / user.capability with plain values (no outside component)

## [1.1.79] - 2026-10-30
- The level colours are typed as #RRGGBB text (validated): the picker widget rounded every colour a little on each save

## [1.1.78] - 2026-10-30
- The feature carries its own copy of every panel text it uses (47 keys that only other features' files had), and the two raw column names in the products grid (get_type, show_img) read as words; the colour fields of the level form stay left-to-right in Arabic

## [1.1.77] - 2026-10-30
- The VIP level form shows the level ID (the field was bound to no column and drew blank)

## [1.1.76] - 2026-10-30
- A VIP gift no longer fails on a server whose users table has no phone column (the phone rule applies only where the column exists)

## [1.1.75] - 2026-10-30
- The catalogue seeder gives the seeded levels their screen colours (only empty ones are filled)

## [1.1.74] - 2026-10-30
- New feature call vip.valid_ids_query: the ids of the subscriptions that are on, as a query, with the one condition vip.valid_ids uses; buyer-facing LISTING.md

## [1.1.73] - 2026-10-30
- The old index migration no longer needs the customer service table; the app tells the bag a wear changed through a place and gives the profile its name look (plate and level)

## [1.1.72] - 2026-10-30
- A level's screen colours (background, bottom bar, golds) live on the level (o_vips), are edited in the panel and sent with the list; the app has no hex colours of its own
- Feature name/description texts, glossary terms, the vip_auth table declared; grid scripts injected from PHP removed; the privileges screen no longer redirects with a literal type; the ware type select navigates through the kit hook
- App texts in Arabic (Resources/i18n/app)

## [1.1.71] - 2026-10-30
- Panel preview removed: tests follow it (no is_preview fixtures, no preview-surface tests)

## [1.1.70] - 2026-10-30
- Panel accounts have no username: the tests sign in and post an e-mail

## [1.1.69] - 2026-10-29
- Base-clean round 11: single-feature helpers and statistics sections moved in from the base, neutral language keys and comments; no behaviour change.

## [1.1.68] - 2026-10-29
- Base clean-up round 9: animation formats moved to animated_media, guarded-key registry renamed, ledger settlement slots moved to wallet, dead base code removed

## [1.1.67] - 2026-10-29
- Round 8 clean-up: wire keys and the all-users notification job moved to their features, panel room widgets moved to VoiceRooms, generic wording, unused imports removed

## [1.1.66] - 2026-10-28
- Base-clean: test helpers only this feature's tests use live in its Tests/Support

## [1.1.65] - 2026-10-28
- Base-clean: feature texts moved out of the base language files, small provider registrations

## [1.1.64] - 2026-10-27
- Converge migrations of 2026-10-29 are declared legacy so the feature installs on its own

## [1.1.63] - 2026-10-27
- Base-clean round 5: schema baseline, replays, converge migrations, install fixes

## [1.1.62] - 2026-10-27
- Base-clean round 3: lang, scheduled commands, supervisor files, test names and base-only wording follow the features

## [1.1.61] - 2026-10-27
- Base-clean final pass: feature code and words that lived in the base moved to the features; lang, docs and fixtures follow

## [1.1.60] - 2026-10-27
- Features install alone on a base: unique keys declared as slot alters, guarded reads of users.phone, idempotent renames

## [1.1.59] - 2026-10-27
- Base-clean integration: lang groups, users columns, portal vocabulary and config seams moved into the features

## [1.1.58] - 2026-10-27
- Base clean final: public files, lang keys and helpers of the feature moved here from the base (no behaviour change).

## [1.1.57] - 2026-10-27
- Base clean final: test and baseline files moved next to their feature (no behaviour change).

## [1.1.56] - 2026-10-27
- Base clean final merge: the feature calls, slots and moved classes of the base clean-up waves (no behaviour change).

## [1.1.55] - 2026-10-27
- The VIP ports (VipCatalog, VipGrant, the privilege reader/switches) moved in from the base (no behaviour change); the features that read them require vip.
- Base clean: declares its protected settings keys (MoneyKeyGuardService::protect), owns the transfer floor, target rate key and withdrawal rate it used to read from Common; places region and country senders of official messages; room members scope
- Base clean: rooms card, hidden columns, membership rows, room card and ware reads registered by their features
- Reads the base-clean ports from their owning features (new namespaces, optional link declared, inert stand-ins from the owner's Ports::fallbacks()); no behaviour change.
- Registers the VIP relations for the user screens.

## [1.1.50] - 2026-10-27
- Tests follow CustomNotification::charges being renamed sendTranslated.

## [1.1.49] - 2026-10-27
- Tells the realtime mapper its public channel by full name.

## [1.1.48] - 2026-10-27
- The level card, the level-up message, the target message, the VIP grant message, the room-boom prize step and the UserCommon forwarders moved to their owners (no behaviour change)

## [1.1.47] - 2026-10-27
- Tests name the classes at their new homes.

## [1.1.46] - 2026-10-27
- The privilege answers the base screens ask by name (hide_country, anti_ban, hide_room, anonymous_entry, colored_name, hide_visits, hide_last_active, vip_upload_gif) are payload keys registered from here.

## [1.1.45] - 2026-10-27
- PackageReward (the package_rewards rows) lives in Inventory; the features that register a relation on it or read it require inventory.

## [1.1.44] - 2026-10-27
- The VIP card is asked as FeatureCalls vip.card (no behaviour change)

## [1.1.43] - 2026-10-27
- VIP card questions via MembershipCard; DayCount/PackDuration/VipDuration split; messages of this feature moved out of the base CustomNotification (no behaviour change)

## [1.1.42] - 2026-10-27
- The vip block and the anti-ban flag of the me answer and the user cards are registered from here.

## [1.1.41] - 2026-10-27
- Calls the in-room data channel through the new room_data feature (Modules/RoomData) instead of the base's Common::sendToStream*; requires room_data.

## [1.1.40] - 2026-10-27
- vip_data of a user row is registered from here; User.php no longer defines it.

## [1.1.39] - 2026-10-27
- Tests that named this feature moved in from tests/ (namespaces and paths only).

## [1.1.38] - 2026-10-27
- Tests that named this feature moved in from tests/ (namespaces and paths only).

## [1.1.37] - 2026-10-27
- Tests of this feature moved in from tests/ (names unchanged)

## [1.1.36] - 2026-10-27
- The Hindi, Indonesian, Turkish and Urdu language files and texts were removed; the base ships Arabic and English only.

## [1.1.35] - 2026-10-27
- Its users columns now live in its own Database/users-columns.json.

## [1.1.34] - 2026-10-27
- Users balances renamed with no alias: users.di is users.coin_balance, users.coins is users.diamond_balance.

## [1.1.33] - 2026-10-30
- Its words (lang keys) moved here from the base language files.

## [1.1.32] - 2026-10-30
- Tests name rooms.room_description (it was room_intro).

## [1.1.31] - 2026-10-30
- is_bought replaces is_buyed in the VIP resources; the tests that moved in earlier keep their names.

## [1.1.30] - 2026-10-30
- is_bought replaces is_buyed in the VIP resources; the tests that moved in earlier keep their names.

## [1.1.29] - 2026-10-30
- Comments and docs name CoinReclaim, not the removed takeBackCoins.
- Reads the wallet's classes from their new home (Wallet module) and keeps its tests in its own Tests folder: same code, new namespaces.

## [1.1.28] - 2026-10-30
- is_bought replaces is_buyed in the VIP resources; the tests that moved in earlier keep their names.

## [1.1.27] - 2026-10-26
- The feature's tests moved from tests/ into Modules/Vip/Tests (file names and test names identical; only the namespace and paths changed).

## [1.1.26] - 2026-10-26
- PrivilegeGate (the VIP privilege reader) lives in the VIP feature; Inventory and VoiceRooms ask it through the vip.privilege_* / vip.kick_protected / vip.ban_protected calls (false without VIP).

## [1.1.25] - 2026-10-26
- The room's people list asks the VIP feature for each person's highest level (user scope roomListVip) instead of the base reading users_vips.

## [1.1.24] - 2026-10-26
- The VIP background image seeder lives in the feature (moved from the base's database/seeders unchanged).

## [1.1.23] - 2026-10-27
- Merge of parallel releases of this feature; the notes below are kept as written.

## [1.1.22] - 2026-10-27
- Its VIP spending is a line of the user statistics it registers (UserStatisticParts), not one the base computes.

## [1.1.21] - 2026-10-26
- The admin screens, registrations and commands of this feature follow the panel kit and the nav_tab / observer / command moves (re-signed after the uid rename).

## [1.1.20] - 2026-10-27
- The public number of a user is uid (users.uuid renamed by the rollout migration 2026_10_28_000000); names, keys and texts that said uuid follow; no other change.

## [1.1.19] - 2026-10-26
- Its own texts (Arabic and English) now live in this feature's lang files instead of the base's.

## [1.1.18] - 2026-10-27
- The clean-up of the two o_vips rows whose uploaded file was lost is this feature's seeder now (OVipAssetFixSeeder, in slots.data.seeders), no longer a part of the base's CatalogAssetFixSeeder.

## [1.1.17] - 2026-10-27
- Merge of two parallel releases (the move of base files into this feature and a second change); the notes below are kept as written.

## [1.1.16] - 2026-10-26
- The VIP subscriptions of the admin user-detail answer come through the user payload (show_user).

## [1.1.15] - 2026-10-27
- The clean-up of the two o_vips rows whose uploaded file was lost is this feature's seeder now (OVipAssetFixSeeder, in slots.data.seeders), no longer a part of the base's CatalogAssetFixSeeder.
- The picture of a user is asked of the avatar place (App\Support\Avatar::of) instead of reading the profile row; same picture when the profile feature is installed.
- Declares the reward type it owns to the reward screens (App\Features\RewardTypes::register) instead of the base naming it.

## [1.1.14] - 2026-10-26
- Classes that only this feature used moved here from the base unchanged (their names now start with Modules\Vip); behaviour is the same.

## [1.1.13] - 2026-10-25
- The ware form's field-group class is VipWareFormFields (it shared the short name WareFormFields with the store's); same behaviour.

## [1.1.12] - 2026-10-26
- The texts only this feature uses live in its own language files (moved from the base language files, wording unchanged).

## [1.1.11] - 2026-10-25
- The official message form draws this feature's own audiences in the places the base leaves (moved from the base form as they were).

## [1.1.10] - 2026-10-26
- Re-signed after the base batches were merged together (the moved views, tests and places of this release); no behaviour change of its own.

## [1.1.9] - 2026-10-25
- Its VIP level box is filled into the place PanelSlots 'users.filter'; the membership card, rank, wares, images and held-level answers are registered as UserPayload parts under the base's own names (the feature calls other features ask stay).

## [1.1.8] - 2026-10-23
- Translation keys only this feature uses (some newly, as classes moved out of the base) moved here from the base's resources/lang/<code>.json; same texts.

## [1.1.7] - 2026-10-23
- Its replay wrappers load the replay helper from database/migrations/support/ by path (it ships with the migrations; a migration names no app code).
- The VIP catalogue (`ovips.json`, `vip_privileges.json`, `vip_prev.json`) moved here from the base's CatalogSeeder: `VipCatalogSeeder`, declared in `slots.data.seeders`; the two level images whose uploads were lost ship empty. `CreateUsersAccountsSeeder` and `UserVipSeeder` moved here from the base's database/seeders.

## [1.1.6] - 2026-10-23
- The translation keys only this feature's code uses moved from the base's resources/lang/<code>.json into this module's Resources/lang/<code>.json (same texts, every language): the translator reads them while the feature is enabled, and a base installed alone carries none of them.

## [1.1.5] - 2026-10-23
- Replays, on this feature's tables only, the base migrations of after its first create that touched those tables on a build with every module on (index fixes, user id widenings, double-to-decimal/bigint conversions, dead schema drops): a feature installed later on a base installed alone gets the same schema. A no-op on every server that already had the feature and on a build with every module on.

## [1.1.4] - 2026-10-23
- The VIP settings saver (`ovip-config`) is registered by this feature instead of the base route files; same uris, names, verbs and middleware (the full route table of a build with every module on is unchanged). A base without the feature has none of them.
- Requires `wallet@^1`: the coin ledger (`user_coin_logs`, the company wallets, the credit/debit services) is the wallet feature's since 2026-10-23 (owner decision: the wallet is not the base); a base installed alone has no ledger.
- The `ovip-config` saver is this feature's own controller (`Modules\Vip\Http\Controllers\web\OvipConfigController`), moved from the dissolved Public module's `UpgradeLevelController`: same uri, name, gate, owned keys, validation and answer; the screen row is no longer legacy.
- `2025_08_31_122929_add_receive_type_to_packs_and_users_vips_tables` adds `packs.receive_type` only when `packs` (the inventory feature's table) is there, and `2026_05_04_075938_add_performance_indexes_to_tables` indexes `live_times` only when that table (the rooms') is there; a server without them installs the VIP cleanly. Same schema where it is.

## [1.1.3] - 2026-10-22
- The level items form keeps its own copy of the ware field table (`Admin/Support/WareFormFields`), so it needs no other feature's class (the base's copy went to the store feature).

## [1.1.2] - 2026-10-22
- The panel pages of the VIP moved in from the base's views: `vip_settings`, `ovip_profile`, the privilege tabs form and the profile "vips" tab (`vip::` views, same markup). The user grids show the VIP filter only while the VIP feature is on.

## [1.1.1] - 2026-10-22
- Merge of the clean-r3 round: the catalogue port `model()` is back to the blank-model form (the by-id use is `tier()`), the host-level reward reads the tier through the reward row. Behaviour is unchanged.

## [1.1.0] - 2026-10-21
- Reads the items catalogue through the `\App\Contracts\WareCatalog` port (typed questions) instead of naming the bag's classes: nothing outside the bag names `Ware`, its repository or its pickers any more. Behaviour is unchanged.
- Answers the bag by name: FeatureCalls `vip.user_vips` (the user's own VIP rows, the type-22 tab of the bag) and `vip.delete_expired` (clears the ended ones on the bag's schedule). `VipService` asks the bag to clear ended packs by name (`inventory.delete_expired_packs`) instead of injecting its repository.
- `VipCatalog` answers three more questions for the screens that hand out tiers (the administrative positions' reward pools): `model()`, `findModel()` and `relation()`. Nothing else changed.
- `VipRewardGrant::check()` now also refuses a VIP that has no usable duration (the reward's own days, else the level's own): it answers `no_duration` up front, as `grant()` always did, so a payer that must be atomic (the couples level prizes) can tell "nothing to give" from a failed write.
- `VipCatalog::relation()`: the tier a prize row points at, for the event prize screens and the winners commands (they used to name the VIP model). Nothing else changes.
- The VIP catalogue port also answers whether the feature is on and hands out a tier object, so the ranking prizes can offer and pay a VIP prize without naming this feature. Behaviour is unchanged.
Clean separation (owner decision 2026-10-21).
- The VIP names no class of another feature. The items a level carries go into the bag through the new base port `App\Contracts\VipBag` (Null without the Inventory feature: the level is bought, switched on and off, handed over and deleted with no item written; the real one is `Modules/Inventory/Services/EloquentVipBag`, the pack code moved there unchanged). The wabble pop-up asks `FeatureCalls` `rooms.member_room`, and deleting a level asks `roomboom.blocking_reward`. The relation `vip` on the Levels reward row is registered only when that class exists.
- Removed, dead: `WareSaveService`, `VipDatabaseSeeder`, the module scaffolding (package.json, webpack, Config, composer.json, .gitkeep), `getWareVip` with its request and `VipService::wareVip`, `OVip::wareIcon10`, 17 unused repository methods, `UserVip::packs()`, `VipAuth` with its panel screen (uri `vip_prev`) and table, unused imports.
- Removed routes `POST vips/use-pack` and `POST vips/buy-vip-percentage` (with `VipController::pack_use`/`buyVipPercentage`, `VipService::usePack`/`buyVips`, `BuyVipPercentageRequest`, `UserVipRepository::togglePackUsage`): no caller in the app, and none in any published app branch (play/*-live-published-1015, hotfix/*-2026-10-*).
- Migration `2026_10_21_120000` drops table `vip_auth` and column `o_vips.privileges` (rows, if any, first go to `vip_auth_backup_20261021` / `o_vips_privileges_backup_20261021`) and deletes the old base menu row `vip_prev`.

## [1.0.3] - 2026-10-21
- `2025_08_31_122929_add_receive_type_to_packs_and_users_vips_tables` now checks `hasColumn` before adding `packs.receive_type` and `users_vips.receive_type`: the base migration `2026_10_21_100000` already adds `packs.receive_type` on a server that never ran this file, so installing the VIP on it later no longer stops on a duplicate column. A server that already ran the file is unaffected (it never runs again). `down()` no longer drops `packs.receive_type` (a base column, so a rollback or removing the VIP would have broken the base); it drops only `users_vips.receive_type`, and only if it exists.

## [1.0.2] - 2026-10-21
- Round 2 gate: stale class names fixed.
- Names the classes it uses by their new place (the agencies, inventory and rooms classes moved out of `app/`; the old names still resolve through an alias, but a type-hint, a `use` or a `::class` is read as written). Behaviour is unchanged.
- `2023_02_11_140722_add_vip_to_users_expire_to_ovip` (adds `o_vips.expire` and the unused `users.vip`) moved in from the base: it altered a table the base alone does not have, so a base-only migrate stopped on it. Same name, same bytes; listed in `legacy_migrations`. Four more moved in with it (`add_exp_to_o_vips` from Public, and the `receive_type` and two index migrations on `users_vips` from the base).

## [1.0.1] - 2026-10-20
- Names the rooms' classes by their new place (the rooms feature moved them from `app/` into its modules; the old names still resolve, but a type-hint or a container key is read as written).
- Behaviour is unchanged.

## [1.0.0] - 2026-10-20
- The VIP closes as a feature: `feature.json` (slug `vip`, switch `vip`), panel screens / menu / permissions in the manifest, the 22 original migrations inside the module, the admin controllers and actions and `VipAuth` under `Modules/Vip`.
- Switch row `vips` is renamed `vip` in place (state kept) by `2026_10_20_100000`; code, seeders and reward-type owner use `vip`.
- `Routes/web.php` removed: its admin routes are `panel_screens` (same URIs; the dead duplicate `ware-gifts/{id}/...` routes behind the resource are gone).
- The level-ladder pages (`vips`, `vips-cp`, `room-levels`...) no longer close with the VIP: they follow the `levels` switch until the levels panel batch moves them.
