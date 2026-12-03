# Changelog: mall

## [2.1.128] - 2026-11-29
- Reward tiles (charge king, weekly star, every event page) no longer get a clip as the picture of a product: the labels of `ware` and `event_ware` give `image` = the still (`show_img`, else a still `img2`), and a clip in `img2` (svga, mp4 ...) travels as `media` with the still as `badge`. Before, `img2 ?? show_img` handed the svga to an <img> and the tile fell back to the first letter of the name. One rule, `WareKind::pictures`, for the three label readers. Test: `WareKindTest::test_a_reward_tile_never_gets_a_clip_as_its_picture`.

## [2.1.127] - 2026-11-29
- English text `wareGiftNotification` has a space before `:wareName` ("gift :wareName"), so the translation rule accepts it and the user no longer falls back to the refusal. No code change. Its allowlist line is removed.

## [2.1.126] - 2026-11-29
- Tracker 125 (ZG: items sent from the dashboard "do not work"): the panel's gift of an item (`WareDedicateAction`) asks for the number people see in the app (field `user_uid`: the public uid, the special id he wears, or one he changed away from while he still holds it; letters allowed, up to 20) and finds him like the VIP's recipient lookup (the base resolver `App\Support\Identity\GiftRecipient`, the same as the VIP: two matches name nobody). It never goes by `users.id` any more: a number equal to another person's `users.id` names the holder of that number, a posted `user_id` is ignored. The answer names who got it. The notice the user gets (`api.wareVips`) says the item is in the bag and is put on from there (the duration starts at the first wear). Not changed: what reaches the bag is still not worn (owner decision pending). The row tool `DedicateAction` (not on any screen) is untouched. Tests: `WareDedicateGoesByTheNumberPeopleSeeTest`; the older gift tests post the number.

## [2.1.125] - 2026-11-27
- `GET my-store` adds `has_charged` (bool) to `my_store` when the wallet answers `wallet.has_charged`; the key is absent where the wallet does not say it. Additive: no key changes.

## [2.1.124] - 2026-11-24
- The bag says per pack whether it can be handed over: `sendable` in `GET user_info/my_pack`. One rule, `Pack::scopeSendable` / `Pack::isSendable` (unused, unopened, not a VIP's): `PackRepository::UnusedPack` and `PackSender` read it through the scope, so the Send button of the app and `POST send_pack` cannot disagree. Additive: no key changes. Test: `BagSendableMatchesSendPackTest`.

## [2.1.123] - 2026-11-23
- App text "Wear" in ar.json has no trailing space: one key, one text with the Achievement feature (AppKeyOneValueRatchetTest). No code change.

## [2.1.122] - 2026-11-21
- Arabic text: the generic "ID" in the panel help of the feature key reads "ID" (not «معرّف»), by the owner rule that the word ID is never translated. Text only; the keys are unchanged. The same word in `host_level_id`, `numid`, `receiver_id`, `owner_id`, `box_id` stays: other modules own the same keys.

## [2.1.121] - 2026-11-17
- `mall.vip_icons_media` gives each user's worn icon product id as `id` (the VIP's `vip` identity attribute is "level,productId"), and the new call `mall.vip_icon_catalog` answers every VIP icon product with its picture, product id => {img, anim, anim_type, aspect}, shaped by the same `iconMediaOf` as the worn icon. Additive: the keys the identity row reads are unchanged. Tests: `VipIconMediaCallsTest`, and `VipIdentityAttributeTest` in the VIP.
- The look the bag gives a user next to his name is one of the base's identity attributes (`IdentityAttributes`, S7): `fr` (the worn frame's file), `frt` (its type), `ncolor` (the colour of the name), each "0" when the user has none; the values are what the user answers say now (`UserPackHelper::getFrameImage` / `getFrameType` / `getColorName`, one batched read for many users, constant queries). A file over 128 bytes leaves only its own key out (the base drops it and logs).
- Every writer of what a user wears tells the identity push (`IdentityLook::changed`, after the commit, once per 5 seconds per user): `WearService` wear, unwear, refresh and the switch of the coloured name; writes through the `Pack` model by the new `PackObserver` (a frame put on, taken off, ended, moved to another user, deleted); the builder writes that go around the model say it themselves: the sweep of the ended packs (the schedule `packs:delete-expired`), a product's delete, a subscription taking its items back or handing them over, the removal of an event's packs. Tests: IdentityLookMatchesTheReadsTest, EveryWayOfWearingAFrameTellsTheIdentityPushTest, EveryWriterOfPacksIsClassifiedTest (a file that writes packs and is in no list fails).
- Not told: the edit of a product's picture (every user who wears it keeps the old file in the pushed identity until his next change or entry).
- Review of S7 (hind): a test now proves that the end of an event's frame a user wears (`removeEventsWareFromUser`) tells the identity push (EveryWayOfWearingAFrameTellsTheIdentityPushTest).
- Known limits, written down: the sweep of the ended packs (`deleteExpirePack`) tells only the first 2000 owners of a worn frame it deleted; the rest see the change with their next change or entry. `ncolor` comes from the user's VIP level, so editing the colour of that privilege in the panel leaves the pushed colour old until the user's next change.

## [2.1.117] - 2026-11-17
- Takes abdallah's three-line change of `UserResourceParts` (VIP room privileges 9, 15, 16, 17 work in the rooms again, made on Mall 2.1.108); nothing else changes.
- The store no longer answers the anonymous-entry flag (`bag_anonymous`, the `anonymous` key of the me answer, built from packs of type 17): the anonymous entry is a VIP privilege the rooms register (card flag `anonymous`, kind 17), so the flag comes from the level. `UserPackHelper::hasAntBan` (dead, no caller) is gone.

## [2.1.116] - 2026-11-17
- Migration inventory: the migrations this module brought in batch 5 are recorded in `Database/migrations.inventory.json` (no code change).

## [2.1.115] - 2026-11-16
- A user who was deleted (soft delete) has no VIP icon in `mall.vip_icons_media`; a test now holds that. The refusal text of buying a product above the user's VIP level had doubled spaces in English and Arabic.

## [2.1.114] - 2026-11-16
- Review fixes of 2.1.111 and 2.1.112. A price the caller passes to `SeatCards::sell` is the price of the card `held()` offers that user and of no other product: any other ware id sent with a price is refused (`NO_SUCH_PRODUCT`), so a bigger or longer card cannot be bought at the price of the offered one; `held($userId, $price)` with a price below 1 offers no card. `mall.vip_icons_media` answers at most 50 users, and the cache key of a picture's shape carries the product's last change, so a replaced picture is measured again.

## [2.1.113] - 2026-11-16
- The store's own copy of the SVGA player in the panel is gone (`js/mall-animated-media.js` and the old SVGA library under `public/vendor/mall`): product pictures play with the shared player of AnimatedMedia (1.1.2, which gives the library a canvas), and the store keeps only its stylesheet. `animated_media@^1` was already required.

## [2.1.112] - 2026-11-16
- Two feature calls give the identity row the worn VIP icon with its animation: `mall.vip_icon_media(user)` (`anim`, `anim_type`, `aspect`) and `mall.vip_icons_media(userIds)` (the same by user id, with `img`). The many-call asks the VIP privilege levels once for all of them (`privileges_preload`) and reads the users, their worn icon packs and the products once, so the number of queries is the same for 2 users and for 50; the width/height of a picture is read once per path and kept in the cache. (Patch of the levels/identity work.)

## [2.1.111] - 2026-11-16
- The couple-slots card port takes the price from the caller: `SeatCards::held($userId, ?int $price)` and `sell($user, $productId, ?int $price)`; a price passed in wins over the product's (the charge, the short-balance answer, the zero-price refusal and the product on offer all use it), null keeps the product's. The level gate still comes first. A migration adds the card product (type 100, six slots, 30 days, price 0) when the server has none; a product of the owner is never touched or duplicated, `down()` removes only its own unheld row. (Patch of the couples feature.)

## [2.1.110] - 2026-11-16
- The store no longer answers the anonymous-entry flag (`bag_anonymous`, the `anonymous` key of the me answer, built from packs of type 17): the anonymous entry is a VIP privilege the rooms register (card flag `anonymous`, kind 17), so the flag comes from the level. `UserPackHelper::hasAntBan` (dead, no caller) is gone. (Taken from the rooms' change of the same day, which numbered it 2.1.108.)

## [2.1.109] - 2026-11-16
- The couple-slots card (`POST buy-sets`, the SeatCards port) asks the VIP level like every other sale of a ware: a product with a `level` is refused (404, `mall::api.buyVip` with the level) before any coin moves, and the port answers `LEVEL_REQUIRED`. It used to charge a user with no VIP. A test holds the refusal on both routes and the sale to a holder.

## [2.1.108] - 2026-11-16
- `GET mall/wares` carries `vip_level` on every product (the product's own `level`; 0 = open to everyone), read from the rows the list already loads (no query per product), so a store card can show "VIP n" before the user buys. A purchase or a gift without that level was already refused before any coin moves, in the reader's language with the level in the text; a test now holds both.


## [2.1.107] - 2026-11-14
- The worn-items admin-form test no longer visits the users-settings screen (it is removed): it checks the report_user form, which still shows the worn columns without posting them.

## [2.1.106] - 2026-11-14
- The twin-column drop, with English as the default language, no longer writes the English twin over a product's own `name` / `title` that differs (an admin edit made after the fold): the column wins, the conflict is logged, and the backup table now keeps the own `name` / `title` beside the twins. A twin text still fills an empty column. The English value is looked up in English only (a text in a third language is never touched).
- `UserPackHelper::getGif` and `getVipData` answer only a worn pack (`is_used = 1`), the same with the profile preload and without it.

## [2.1.105] - 2026-11-14
- `profile_active_packs` loads every kind `UserPackHelper` reads from the loaded `packs` relation: the profile frame (28), the wabble (12) and the GIF (22) join the VIP icon (10) and the kinds it already had; a test reads the helper's source, so a kind added to the helper and not to the key fails.

## [2.1.104] - 2026-11-14
- The preload key `profile_active_packs` also loads the VIP icon (kind 10). The pack readers use the loaded `packs` relation as it is, so a screen that preloaded the key (the moments feed) read the VIP icon as empty (`vip` 0) while the user wore it; the frame beside it was right.

## [2.1.103] - 2026-11-13
- A product has one name and one title, nothing per language: the old English copies `wares.name_en` / `title_en` are dropped (the migration first folds any text not yet in the translation system, copies the twin columns whole to `f_mall__wares_twin_columns_backup_20261113`, and lets an English text typed into the column after the 11-08 fold win over the older translation; with no English language row the text stays in that backup table only, logged). The mirror that wrote the English translation back into those columns is gone; the product answers in the reader's language from the translation system only. A caller that still sends `name_en` / `title_en` is ignored. The store's VIP privilege slots (`vip.privileges`) name themselves with one translation key (`name` = `mall::vip.<kind>`), no `name_en`.

## [2.1.99] - 2026-11-12
- The store row of the profile menu declares its icon (`mall.menu.icon`, `slots.app_icons`): the admin can swap it from Settings > App icons; the picture bundled in the app stays the default (same file published as `app-icons/mall/menu_icon.webp`).

## [2.1.98] - 2026-11-12
- A package reward no longer asks the medals feature (`medals.is_medal_type`) on save: a medal is not a prize (owner decision). A row that still carries an old medal type is left as it is: ignored, never deleted or rewritten.

## [2.1.97] - 2026-11-12
- OwnedWares: `heldByMany(array $userIds, int $type)` answers what each of the users holds, in one query: `[userId => the items heldBy answers]`; a user who holds nothing is not in the answer; the Null port answers an empty list. `heldBy` now reads through the same single query (it used to read the packs and then their products).

## [2.1.96] - 2026-11-12
- The product form refuses a kind the store does not offer (a feature that is closed or not installed, or a number nobody offers): the type is checked against the offered kinds on save, plus the kind the product already has when it is edited. Before, only the list the page shows was limited; a posted type 31 or 32 made a product anyway.

## [2.1.95] - 2026-11-12
- The picture fields of the product form take the kind's own names: `StoreTypes::offer($type, $slug, $position, $label, ['show_img' => key, 'img2' => key])` lets a feature that sells a kind name its pictures (translation keys), and the form uses them when the kind is known (the kind's tab, or an edit). The form with no kind yet shows neutral words, «Main image» and «Second image», instead of «Image» and «SVG File». The product form's type list names the kinds the features sell (it used to list only the kinds of the enum, so a kind like 30 or 31 could not be picked on a new product).

## [2.1.94] - 2026-11-12
- The product form of the kinds 30 and 31 (the pictures the features sell through the store) shows what they read: 30 a picture only, 31 the pair (show_img = the open one, img2 = the locked one), none of them half image, key or key list. A kind that needs both pictures (31) is refused when one is missing.

## [2.1.93] - 2026-11-12
- OwnedWares: `heldBy` and `start` also answer `images` => [show_img, img2], the product's raw pictures (an item with an open and a locked picture); `image` is unchanged. `grantOwn` refuses a deleted user and an `image` that is not a plain relative file path (no scheme, `..`, leading slash or backslash, markup or control characters).

## [2.1.92] - 2026-11-12
- OwnedWares, after review: `imagesOfHeld(array $ownerByPack, int $type)` answers a pack only when it is of that type and belongs to the user the caller expects (it used to answer any pack id); `revoke` ends only an item a user put there himself (get_type 5); `grantOwn` refuses to run without a transaction open (LogicException) and refuses an unknown type, an unknown user and a name or image over 255 characters.

## [2.1.91] - 2026-11-12
- `OwnedWares::imagesOfHeld(array $packIds)`: the image of each of the given packs that is still held, by pack id, in one query (an ended, removed or missing pack is not in the answer); the Null port answers an empty list.

## [2.1.90] - 2026-11-12
- New port `Modules\Mall\Contracts\OwnedWares` (bound to `EloquentOwnedWares`; `NullOwnedWares` without the bag): what a user owns of one product type, asked by the feature that lets him use it elsewhere. `heldBy` (the packs still held, newest first, with their source: shop, upload, gift or reward), `start` (the first use: starts the duration from now under a row lock, idempotent, nothing is worn), `grantOwn` (a hidden product the store never lists plus a pack whose time runs from the grant) and `revoke` (the admin's removal: the pack ends now, the row stays). Nothing is written to the coin ledger or broadcast. No change to what the store lists or sells.

## [2.1.89] - 2026-11-12
- Reward engine (P2) review: the older RewardGrant ports of the store (WareRewardGrant, EventWareRewardGrant) hold no logic of their own any more, they answer through WareKind and EventWareKind, so Levels, DailyPrize, Tasks and the CP couple prizes get what the engine gives (a strict product number, a product held for good is told apart). EventWareKind reads a product number strictly ("1e1" is not product 10). No change for the buyer.

## [2.1.88] - 2026-11-12
- Reward engine (P2): the store registers its two product kinds, `ware` (WareKind) and `event_ware` (new EventWareKind, which can also take back the rows of its origin), on the base's one reward registry (the base's RewardKinds), no longer through Rewards' registry. The two stay two kinds on purpose: the shop's pack writer stacks a product the user holds onto one pack, the event's writer writes a new row tagged with the event. The older RewardGrant port keeps both only for the askers that have not moved (Levels, CP). New key `Event prize products` in the 16 languages. No change for the buyer or the user.

## [2.1.87] - 2026-11-11
- The store no longer carries its own copy of the animation formats (WareAnimatedTypes, WareAnimationDetector and their registration in the provider): it requires animated_media, which registers them. The animation-type selects of the ware and the dedicate-ware forms come from AnimatedMedia::formOptions(). No behaviour change on a server that has both.

## [2.1.86] - 2026-11-10
- Clean-up (finish-open-features): the store-types page uses the panel button component for the up and down buttons; the ware form no longer prints a script from a session flag nobody in the store sets; eight translation keys nothing reads are removed from Resources/lang (An error occurred., Server connection error., Please choose an image type, Gift From The Store, country rewards, milestone rewards, Microphone Aperture, update successfully); two routes that had no test (image-intro, profile-frame-wares) got one. Four routes the app never calls are removed with their code (GET mall/best-sale, GET mall/padding, GET mall/wabble, POST user_info/takeOffV2; the app reads mall/wabbleAll and mall/wares): their entries in the route manifest go too.

## [2.1.85] - 2026-11-10
- Text only: the send sheet says «لا يوجد مستخدم بهذا ID» / «No user with this ID» (the ID does not exist: nothing to try again later), the same text as the VIP send sheet. The key is unchanged, so older apps are not affected.

## [2.1.84] - 2026-11-10
- Text only: the empty profile frames tab of the bag says «أضف إطارات الملف الشخصي إلى مجموعتك، وستظهر هنا» / «Add profile frames to your collection, and they’ll appear here.» instead of «try again later». The key is unchanged, so older apps are not affected.

## [2.1.83] - 2026-11-10
- Text only: the line under an empty store tab no longer says «try again later» (it read like an error): «ستظهر المنتجات هنا عند إضافتها» / «Products will appear here once they are added.» Keys unchanged, so older apps are not affected.

## [2.1.82] - 2026-11-10
- The product name fold migration reads the default language the way the language registry does: a deleted language does not count. A permanent test runs the migration as it was (a fixture) and as it is on the same products, for three default-language cases, and compares every row.

## [2.1.81] - 2026-11-10
- Text only: the empty profile frames tab says «لا توجد إطارات للملف الشخصي الآن» and, in English, «No profile frames right now», without the two exclamation marks. The key is unchanged, so older apps are not affected.

## [2.1.80] - 2026-11-10
- The migration that folds the product name and title copies into translations no longer calls application code (the translation value model, the content key and text helpers, the language registry): the same rows are written by `DB::table` and private functions inside it. A database where it already ran is not touched; a new one gets the same rows and values as before.

## [2.1.79] - 2026-11-10
- Texts only: the keys the base defines in resources/lang and this feature carried again with another text: the base text is the one shown now (cleanup K-1110); this feature drops its copy of Icon, user not found, success, missing params, not found, not allowed. The panel and the API read the same texts from the base. No behaviour change

## [2.1.78] - 2026-11-10
- Texts only: the keys the base defines in resources/lang and this feature carried again with the very same text (cleanup J-1110); this feature drops its legacy copies, identical to the base text, of missing params, not found, not allowed, Status, Icon. The panel and the API read the same texts from the base. No behaviour change


## [2.1.77] - 2026-11-10
- Texts only: the keys several features carried with the same text are defined once, right, in the base (resources/lang); this feature drops its copy of dedicate, get_type, img1, Fast orders. No behaviour change.

## [2.1.76] - 2026-11-10
- `WareKind` implements Rewards 1.3.0 `LocalizedRewardKind`: `labelsIn()` gives `labels($targets, $lang)`, so `Rewards::label('ware', id, lang)` names the product in the reader's language.

## [2.1.75] - 2026-11-10
- `WareKind::labels($targets, $lang)` says the product name in the reader's language (translation system, same fallback as the store API); no language asked keeps the default-language name. `WareText::of` takes an optional language.

## [2.1.74] - 2026-11-09
- Tests: every kind the store sells has an Arabic name in the panel words and every text of the app's store bundle file is Arabic; type 12 has the one name «الوابل» in the panel and in the app (key `Entrance Banner`). No code changed.

## [2.1.73] - 2026-11-08
- Tests: 11 tests and one file that pinned removed code, read source text, tested the scanner itself or repeated another test were removed (list and reasons in `_ops/certificate/tests-cleanup-mall-2026-11-08.md`); no money, contract or guard test was touched. No code changed.

## [2.1.72] - 2026-11-08
- Release housekeeping: the migrations added since the last release are recorded in `Database/migrations.inventory.json` (the migration inventory guard). No behaviour change.

## [2.1.71] - 2026-11-08
- Release: signed against the app commit that holds the store tab fix (a tab whose items come from its own feature is not an empty tab; the empty store tab has no refresh button, pulling down refreshes it) and its widget test. No server code changed.

## [2.1.70] - 2026-11-08
- Fix (design review): the purchase level field is named by the store in its own PHP file (`mall::form.buy_gate`), so a JSON key of another feature cannot win it with "vip" in small letters; a media field that is not for the picked type hides with its label (the whole kit field block); every field of the product form sits at the top of its cell, glued to its label (the price no longer sinks under it); a save the form refuses ("Please upload at least one image", an edit with no animation type) keeps the typed values (`withInput()`).

## [2.1.69] - 2026-11-08
- Fix (review): the test of the English name of type 12 reads the file the words ship in (`ware_type_12`) instead of the runtime translator, which only knows the store's words after the translation system has imported them (`appgo:sync` / `migrate`); it no longer turns red on a database that was not synced.

## [2.1.68] - 2026-11-08
- Fix (design review): the products list has ONE picture column (the picture and, beside it, the animation file) and the "get_type" column is "Base type" / «النوع الأساسي» from the translation (`Base type`). Type 12 is "Entrance Banner" in English (the app plays it on arrival with the user's picture and name; the old text "the animation around the picture" was wrong): `ware_type_12`, the app texts, the market listing; Arabic stays «الوابل».

## [2.1.67] - 2026-11-08
- Fix (review P2): `2026_11_08_100000_fold_the_ware_name_and_title_copies_into_translations` folds a product ONCE (the row in the backup table is done) and reads the CURRENT row, in one transaction per batch; a second run no longer puts back an old name, an old source text or an old translation over what an admin changed (tests with English and with Arabic as the default language).

## [2.1.66] - 2026-11-08
- Change: the app texts of type 12 are "Avatar Aura", "No avatar auras available", "Add avatar auras to your collection, and they will appear here." (keys of `i18n/app/ar.json` and of the app strings, in step).

## [2.1.65] - 2026-11-08
- Fix (panel audit, round 2): the add button of a tab takes the text of the kit button (`admin.new`); type 12 is "Avatar Aura" in English (key `ware_type_12`; the animation around the picture); the duration range is isolated left-to-right; the duration stays required; the select placeholders say "Choose the type / level / file type" instead of repeating the label; the price is a whole number of coins with the coin icon (no "$", no "0.00"), like the VIP products.

## [2.1.62] - 2026-11-08
- Fix (panel audit 11-08): the Arabic of the store types help and of "Gift from the store" is proper Arabic; the status column is "الحالة" in the products list and the store types screen.
- Change: the product form has ONE box for the name and one for the title (the default language); the other languages are translations (`slots.translatable` wares.name / wares.title) and the API says them in the reader's language. `wares.name_en` / `title_en` are read into translations by `2026_11_08_100000_fold_the_ware_name_and_title_copies_into_translations` (copy to `f_mall__wares_name_title_backup_20261108`, then compare); the columns STAY and an English translation corrected on the translation screen is written to them too, until the features that still read them move.
- Change: one product form for the All tab and every kind's tab; the type picked in it shows the picture / animation / half-image / developer fields that kind reads, without a reload. The status switch left the form (it is in the list); a new product starts on. "Duration in days" with a hint, "Status", and the VIP purchase level reads in clean Arabic.

## [2.1.57] - 2026-11-07
- Clean: the store no longer ships the three app texts of the special id (`Special Id`, `No Special Id now !!`, `no available Special Id now please try again later...`; the app reads them only in `special_id/special_id_strings.dart`, a feature of its own), and `FEATURE.md` says the special id is its own feature that sells through the store when the store is installed.

## [2.1.56] - 2026-11-07
- Fix: the market listing (`market/listing.json`) no longer says the special id is an add-on inside the store (owner decision 10-16/11-07: it is its own feature), in the summary and the add-on list of every language.

## [2.1.55] - 2026-11-07
- Clean: `user_settings.show_entrance` is dropped by `2026_11_07_110000_drop_the_dead_entrance_switch_of_user_settings` (in `legacy_migrations`): rows whose value is not 1 are copied to `f_mall__user_settings_entrance_backup_20261107` (declared in `slots.data.tables`), the copy is counted, then `DROP COLUMN ... ALGORITHM=INSTANT` (ordinary `dropColumn` when the server cannot); a copy that is not the same logs an error that says the step and drops nothing.

## [2.1.54] - 2026-11-07
- Fix: the copy table of the `dress_4` drop is named `f_mall__users_dress4_backup_20261107` (the contract wants the `f_mall__` prefix) and is declared in `slots.data.tables`; the drop has not been released yet.

## [2.1.53] - 2026-11-07
- Clean: `dress_4` leaves `Database/users-columns.json`. The base now counts a column dropped by a `legacy_migrations` migration of the feature as the feature's own, so `feature:upgrade` accepts the drop of 2.1.52 (needs the base change B1 of the same release).

## [2.1.52] - 2026-11-07
- Clean: `users.dress_4` (the halo on the mic, type 21) is dropped by `2026_11_07_100000_drop_the_dead_users_dress_4_column` (in `legacy_migrations`): ids that hold a value are copied to `f_mall__users_dress4_backup_20261107`, the copy is counted, then `DROP COLUMN ... ALGORITHM=INSTANT`; a copy that is not the same stops the drop. The column STAYS in `Database/users-columns.json` for now: `feature:upgrade` compares `SHOW CREATE TABLE users` before and after, and only a column listed there is exempt, so listing it no more makes the upgrade refuse the drop (proved by a probe on 2.1.52). It leaves the file when the base exempts a dropped own column. `show_entrance` leaves `Database/user-settings-columns.json` (no new user gets the value written; the column itself goes in a later version). `backgrounds` stays, named as deferred in `MallKnowsNoRoomTest`.

## [2.1.51] - 2026-11-06
- Clean: removed `WareCatalog::existsOfType` (contract, Eloquent, Null) and `WearService::switchPrivilegesOfType`; the privacy-tap that called them is gone and nothing else does.

## [2.1.50] - 2026-11-06
- Clean: removed `PackService::changePackMode` and `PackRepository::checkPack` (the privacy-tap, called only by the VIP's removed switcher and its tests; no route, no app call) and the `switch` key of the kind 18 registration (nothing in the VIP reads it). The coloured-name entry keeps `mode`, `user_switch`, `payload` and `card_flag`.

## [2.1.49] - 2026-11-06
- Guard: `VipCallsTest` also holds that the store registers no `vip_bag.*` call beyond the ones the VIP asks (a leftover call such as `privilege_settings` now fails it). Code unchanged.

## [2.1.48] - 2026-11-06
- Clean: removed the dead VIP privilege-settings page from the store: `VipBag::privilegeSettings` (contract, `EloquentVipBag`, `NullVipBag`, the `vip_bag.privilege_settings` call) and its only user, `Support\AllowPacks` (nobody called it once the VIP dropped `PrivacyPackSwitcher`). The user's own buttons are `user_switch` kinds, not this page. Nothing the store sells or hands to the bag changed.

## [2.1.47] - 2026-11-06
- Guard: `MallKnowsNoRoomTest` also names `roomboom`, `room_boom_ware` and `blocking_reward`. The store has registered no room-boom call, observer or reward lookup since 2.1.42; nothing to remove, the test now holds it. Code unchanged.

## [2.1.46] - 2026-11-06
- Fix (app): a comment in the bag named the special ID; the store names no other feature (`mall_names_no_special_id_test`). Signed on the new app head. Server code unchanged.

## [2.1.45] - 2026-11-06
- Fix: the route fixture (`Tests/Fixtures/route-manifest.json`) still listed `api/backgrounds`, a route the store lost in 2.1.43; the entry is gone. Test fixture only; no code, no stored row changes.

## [2.1.44] - 2026-11-06
- Add (owner 2026-11-06, the user's own button for every privilege): the store registers the frame, profile frame, bubble, entrance and wabble kinds with `user_switch`, like the coloured name, so each has a button in the privilege settings. `UserPackHelper` shows a pack that came with a level (`vip_user_id`) only while `vip.privilege_has` answers true for its kind (false when nobody answers); the VIP icon (kind 10) follows its button the same way. What a user bought or was given himself is never hidden by a button. Code only; no stored row is read or changed.

## [2.1.43] - 2026-11-06
- Remove (owner 2026-11-06, no rooms): the kinds speech wave (7), hidden room (16) and seat effect (21) leave the ware-type enum, the dress map, the wear and bag type lists, the product form fields, the type names, the pack notifier texts and the `type16Packs` relation; `MicWave` and the `mic_wave*` payload parts are gone; the texts `room_title`, `sound_effect_*`, `ware_type_speech_wave`, `ware_type_16`, `rooms` and the app texts of the Mic Wave tab are gone. The kinds registry (`StoreTypes::offer`) stays, so a feature that sells its own kind registers it there. The backgrounds catalogue leaves the store (`Background`, its admin screen and its route, `BackgroundService`, `BackgroundRepository`, the api route `backgrounds`, `store.*background*` calls, `RecountBackgroundUseCount`): the room backgrounds feature owns it. The Packs tab of the free-users screen, `DeletePackAction` and `EditPackExpireAction` leave the store: the feature that owns that screen registers them. Code only; no stored row is read or changed (the rows of the removed kinds are removed by the operator with the query in `_ops/certificate`).

## [2.1.42] - 2026-11-06
- Remove (owner 2026-11-06, no rooms): the store no longer names the rooms. Gone: the `mall.room_boom_ware` call and `assignRoomBoomWare`, the user scopes `roomListPacks`, `roomCardPacks` and `withoutAnonymousEntry`, the payload parts `room_hidden`, `visitor_look` and `default_room_background` (user payload and app-check), the effect switch `show_entrance`, `MicWaveRoomNotifier` and its three calls in `WearService`, the `rooms.set_room_status` call of `PackService`, the `room_salary` / `room_target_earning` keys of `my_store`, the `user_room_eager` preload of the bag, and the room-boom wear source. Texts and docs lose their mentions. The user_settings column file, the backgrounds catalogue, the speech wave / hidden room / seat effect kinds and the seats card (the couples' chairs) stay until the owner decides. Code only; no stored row is read or changed.

## [2.1.41] - 2026-11-06
- Fix: `edit-free-users` and `edit-users-family` were recorded as the store's own in `feature_panel_rows` until 2.1.28 and stayed recorded after the manifest dropped them, so `feature:upgrade` kept warning "recorded but no longer in feature.json". A migration forgets those two records of the store (only the records: the permissions, the roles that hold them and the records of the features that declare them stay).

## [2.1.40] - 2026-11-06
- Remove: the store-kind hook `dedicatePermission` (no feature registers it any more) and the branch of the dedicate action that read it; the action asks `create-gift-from-the-store` only. Code only; no stored row is read or changed.

## [2.1.39] - 2026-11-06
- Fix: a kind whose name another feature ships (the seat effect, 21) showed its translation key (`ware_type_21`) as the name of a privilege while that feature was not installed. `WareType::label()` now falls back to the case name in words (Seat Effect). Code only; no stored row is read or changed.

## [2.1.38] - 2026-11-06
- Fix: the profile screen answered 500 (`Call to undefined relationship [nowRoomOwner]`) on a server without the rooms: the store asked the screen to load `nowRoomOwner.packs.ware`, a relation the rooms add. The store names no relation of another feature any more; the preload key `now_room_owner_used_packs` (read only by the rooms) is gone too, the rooms register what they need. Code only; no stored row is read or changed.

## [2.1.37] - 2026-11-06
- Fix: the store's VIP privilege names (frame, profile frame, bubble, entrance, wabble, coloured name) were translated while the provider booted, before the app provider added the other features' JSON folders. The translator keeps the JSON it loaded first, so every key of another feature's JSON (for example `country_admin.in_use`) came out as the raw key on every screen while the store was installed. They are registered once every provider has booted. Code only.
- Fix: `vip_wares.type_options` lists the kinds an add-on offered that the ware-type enum does not hold (for example 29), through `StoreTypes::options`, as the other store screens do. Code only; no stored row is read or changed.

## [2.1.36] - 2026-11-05
- Fix: the screens that may open the product picker are read from the panel slot `reward.screen` (the features that own a reward screen register it, as the badges feature already reads it), not from a list of screen names kept here. `daily-task-reward` was missing from the list, so a limited admin could not open the picker on the daily tasks reward; screens of closed features were in it. A screen whose form draws the by-type grid registers `'ware_picker' => 'by_type'`. Code only; no stored row is read or changed.

## [2.1.35] - 2026-11-05
- Fix: the type dropdown of the dedicate screen's grid (`wares_dedicate`) listed every case of the ware-type enum (badge, kick protection, VIP gifts, ban protection, hidden room, anonymous entry...). It now lists the kinds the screen's own form offers plus the kinds an installed add-on offered (`DedicateWareController::typeNames`). Code only; no stored row is read or changed.

## [2.1.34] - 2026-11-05
- Change: the product form, filter and grid show "buy with a level" (`level`) only while a feature registered a purchase gate in the panel slot `mall.buy_gate` (`label`: translation key, `levels`: closure answering the levels a product can ask for). The store names no other feature for it; with no gate registered the field is gone. The VIP feature registers the gate.
- Remove: the one-off `deploy/oneoff/add-profile-frames.php` (it wrote seven manufactured products; the store arrives empty) and its test. Unused `AgencyApp` imports left `GeneralUserWareResource`.
- App: the gift param is built in one tested place from the small id; the bag page and its confirm dialog are called Bag (`Bag` / حقيبتي), not Mine.

## [2.1.33] - 2026-11-05
- The app side of the feature draws its own 3D icon (app kit); no server behaviour change.

## [2.1.32] - 2026-11-05
- Change: the store no longer decorates `online_time` or defines `hasHideOnlineTime` (`UserPackHelper::hasHideOnlineTime` left): hide last seen is kind 20, the chat's privilege, and the chat registers its own decoration. Fix: the comment in `PackSender` named the special id, which `MallNamesNoOtherFeatureTest` forbids. The two tests that still call `hasHideOnlineTime` are other features' (Chat `PaidPrivilegeDeliveryTest` 155/157, VIP `StoreUserExtensionsTest` 52/60-76).

## [2.1.31] - 2026-11-05
- Change: the store registers its VIP privileges itself, in the slot `vip.privileges` from its provider's `boot()` (`registerVipPrivileges`; no VIP class named, no `requires: vip`): 4 avatar frame, 28 profile frame, 5 chat bubble, 6 entrance, 12 wabble (mode `item`: the admin gives each VIP level its own product) and 18 coloured name (mode `switch`, `has_color_name` / `colored_name` / `has_color_name`, the user's own button governs it). The texts are `mall::vip.*` (ar, en). With the store off or removed the entries leave the VIP level form, the API and the gate; without VIP the calls are never read. Removed `WareType::hiddenFromPrivilegeList()` (the old VIP list filter, no caller). The other old kinds (9, 13-17, 19-22) still in `WareType` / `api.php` (`AllowPacks` privacy settings) belong to Profile, Chat and the closed rooms/gifts features, which register them when they open (rows in `deferred-to-closed-features-2026-11-04.md`).
- Tests: `StoreVipPrivilegesTest` (the store registers its six kinds by itself and names no VIP class; the kinds leave the list when the store is off; with VIP, VIP 1 frame + entrance, VIP 2 other frame + entrance + bubble, each buyer gets his level's own products).

## [2.1.30] - 2026-11-05
- Change: the store no longer needs the `animated_media` feature (owner 2026-11-05 and the rule of 2026-10-29: a feature carries its own copy of what it uses). What the store used of it moved in, under the store's own names: the content detectors that tell svga, VAP, alpha and pag by their bytes (`Support/WareAnimationDetector`), the type strings (`Support/WareAnimatedTypes`), the registration into the base's `MediaFormats` and `GridImage` (`MallServiceProvider::registerAnimationFormats`), and the panel's web player (`Resources/public/js/mall-animated-media.js`, `css/mall-animated-media.css`, `vendor/mall/svgaplayerweb/svga.min.js`, declared in `slots.panel_assets`). `animated_media@^1` left `requires`. Not moved, because the store does not use it: `ImageType` and `LocalizedImageUploads` (the badge and medal screens'), and `GridImage` is the base's own. The one-off `deploy/oneoff/add-profile-frames.php` reads `WareAnimatedTypes`. If both features are installed the second registration of the same type replaces the first (same answer), and the web player binds once per page.
- Tests: `StoreCarriesItsOwnAnimationFormatsTest` boots a server with ONLY the store, uploads an SVGA, a VAP, a PNG, a lying name and a non-media file, and draws them in the products grid.

## [2.1.29] - 2026-11-05
- Fix: the store declared the permissions `edit-free-users` and `edit-users-family`, which belong to the agency and family screens. They left `feature.json`; the family screen's Packs tab (surface, `PackTab` branch, fixture and test) went with `edit-users-family`. The `free-users` tab and the two pack executors still name `edit-free-users` until AgencyApp takes them (row in `deferred-to-closed-features-2026-11-04.md`). `gift-from-the-store` is the store's own admin gift screen and stays.

## [2.1.28] - 2026-11-05
- Fix: the dedicate screen (`wares_dedicate`, its form and type picker), the Packs tab of a user, the API's user packs and `Pack::getType()` named kinds of features that are not installed (badge, kick and ban protection, hidden room, anonymous entry, seat effect, VIP gifts) and two dead kinds (gemstone, card scroll). They are out of the store's lists and the nine words left `Resources/lang/en.json` and `ar.json`. The enum `WareType` and its `ware_type_N` texts stay for now: the VIP privilege list still reads them until each owner registers its privileges. Not removed here (consumers are closed features, slots that Mall registers for them): see the rows of 2026-11-05 in `deferred-to-closed-features-2026-11-04.md`.
- Tests: `StoreNamesNoClosedFeatureKindTest`.

## [2.1.27] - 2026-11-05
- Fix: an empty store said the bag's sentence ("Add Bubbles to your collection, and they'll appear here"). The store page now says "Nothing is on sale here right now. Please check back later." (Arabic key in `Resources/i18n/app/ar.json`); the bag keeps its own sentences.
- Change: the store and the bag tab bars use the kit's one tab system (selected tab `accentText`, its line `accentEdge`); the app files no longer pass their own tab colours.

## [2.1.26] - 2026-11-05
- Change: the store arrives EMPTY (owner 2026-11-05: the admin adds the products from the panel). `WareCatalogSeeder` and its data file `store_wares.json` (the baseline frames, bubbles, entry effects and VIP-level items) are gone, and so are `DefaultBackgroundSeeder` (four room backgrounds), `WareLevelSeeder` and `WarePaddingSeeder` (both only updated rows of `wares`, nothing called them) with the `seeders` entry of `feature.json` and their old names in `legacy_names.php`. No migration deletes rows: a server that already has the products keeps them (the one-off clean-up of a demo server is a script run by the operator, not a migration). The product kinds (`mall_types`) are not products and stay.
- Tests: `StoreShipsEmptyTest` fails when a seeder or a data file ships with the store, when a migration, replay or seeder of the store writes a row of `wares`, and holds that a store with no product answers every kind with an empty list and 200.

## [2.1.25] - 2026-11-05
- Fix: a gift went to the person whose NUMBER was typed, not to the person picked. `POST send_pack` found the receiver with `searchByUid(touid)`, and the number drawn on a name (the public ID, a worn special ID) is a look: two people can show the same one, and the one who shows it is not the one whose small id it is. Owner rule 2026-11-05: the number is for finding and picking a person; what runs goes by the small id (`users.id`), which never changes and never repeats. `send_pack` takes `to_user_id` now: a whole positive id (anything else is 422), found with `User::find`; the old key `touid` is gone (no server or app still sends it). The bag's send button sends the id of the person picked (`BagTabBarView::sendParamOf`) instead of the drawn number. `mall/send` already went by the id (`to_id`) and is unchanged.
- Fix: the panel's gifts (`WareDedicateAction`, `DedicateAction`) found the person by the number typed in a `user_uid` field. The field is `user_id` now, labelled ID (the base's `ID` text), takes a whole id only (`where id`, inside the operator's country filter as before) and the two old texts `user uid` / `user_uid` left this module's files.
- Tests: `SendPackGoesByTheSmallIdTest` (user A shows 5000, user B has id 5000: `to_user_id=5000` reaches B only; the drawn number of the receiver reaches nobody; `touid` and every non-id value are 422 and move nothing); the app's `gift_goes_by_the_small_id_test` holds the request (`to_user_id` with the id, no `touid`). The store's tests and race scripts that sent `touid` / `user_uid` send the id.

## [2.1.24] - 2026-11-05
- Fix: `GET /api/my-store` answered 500 on a server that has the store and the wallet but not the agencies: the answer read `$user->totalUserSalary->sum(...)`, a relation only the agencies add, so it was null there (it hid wherever the agencies' list of null twins was on disk). The two salary figures (`pending_earning_usd` with its `pending_dollar` alias, and `paid`) are read when the relation exists and are 0 when it does not; the rest of the answer is the same. Test `MyStoreWithoutTheAgenciesTest` takes the relations the features add to User away (the shape of that server) and asks the real route: red on 2.1.23 with `Call to a member function sum() on null`.
- Fix: `/admin/wares` answered 500 (`Undefined array key 25`) when the special ID was sold in the store: the product tabs read the name of every kind out of the enum of the store's own kinds, which has no 25. `StoreTypes::offer()` takes the key of the kind's name as a 4th argument, `StoreTypes::label()` / `options()` / `names()` name every kind (the enum's, the one the add-on gave, else its number), and the tabs, the filter, the Type column, the product form and the Store Types screen use them. A kind with no name never breaks a screen. Test `ProductsScreenKnowsEveryKindTest`.
- Tests: four tests of the store assumed what this composition does not have, found by running the store's tests on wallet + store + VIP + special ID + animated media + room data: `MallAttackSurfaceTest::test_C3` registered the key `membership_held` as "a part that is not there" (the VIP owns it: it now uses a key nobody owns), `UserPayloadTest` expected the `profile` avatar in the short user (the profile feature's part: only when it is installed), `DeveloperSettingsSectionTest` hard-coded an Arabic word that comes from another module's file (it asks the translation), `UserDressSlotsAreTheStoresTest` did not clear the static "without profile appends" switch an earlier test leaves set.

## [2.1.23] - 2026-11-05
- Fix: the length a ware lasts was "7 يوم" and "30 يوم" in Arabic on the cards of the store and in the first-wear line of the bag cards: one text for every count. The app picks the form from the plural rules of the language now: this module's app file has `{days} days few` ("{days} أيام") and `{days} days many` ("{days} يومًا") beside the existing `{days} days` (a count of one) and `two days` (the dual, "يومان"). A language with none of them writes the plain text.
- Tests: `MallTextsInBundleTest` holds the two new forms in the Arabic bundle, each with its `{days}`.

## [2.1.22] - 2026-11-05
- Fix: the Arabic of the time a worn item has left was "5 ساعة 7 دقيقة", "3 يوم": one text for every count. The app picks the form from the plural rules of the language now and asks this module's app file for twelve new texts: the dual without a number (`two months`, `two days`, `two hours`, `two minutes`: "شهران", "يومان", "ساعتان", "دقيقتان"), the plural of three to ten (`{count} mo few`, ...: "3 أشهر", "5 ساعات") and the singular of eleven and more (`{count} mo many`, ...: "11 شهرًا"); the four texts of 2.1.21 stay the form for one. A language with none of them writes the plain text.
- Fix: `Purchase`, the label of the store's buy button, had its Arabic ("شراء") only in the file of another feature, so a store installed without it showed the English word. It is in this module's app file now.
- Tests: `MallTextsInBundleTest` holds the twelve forms (each in the Arabic bundle, the dual without `{count}`, the others with it) and `Purchase`.

## [2.1.21] - 2026-11-05
- Fix: the time a worn item has left was written by the app as "14m 1d 1h 2m" in every language: its units were typed into the code and one letter stood for both months and minutes. The app writes it from four texts of this module's app file now (`{count} mo`, `{count} d`, `{count} h`, `{count} min`, each with its Arabic and its `{count}`) and shows the two largest units. Test: `MallTextsInBundleTest` holds the four in the Arabic bundle, each with its count and its unit said in Arabic.

## [2.1.20] - 2026-11-04
- Fix: the by-type product grid is no longer allow-listed for the ranking types screen. 2.1.16 added the all-products grid (`PICK_ALL`) to that screen, the grid its forms really open (the product kind of Rewards names it), and left the older by-type entry beside it; the screen draws no by-type grid, so a permission of it opened a grid that is not on its screen. Tests: `WarePickerAllowListTest` holds both lists (the ranking types permission is refused the by-type grid and still opens the all-products one; the super package reward permission still opens the by-type grid).

## [2.1.19] - 2026-11-04
- Fix: the comment of `PackService::BAG_TYPES` (2.1.18) named another feature, which `MallNamesNoOtherFeatureTest` refuses in the store's server code; it says what the bag asks for (4, 6, 5, 28, 7 and 12) and names nothing else. No behaviour change.

## [2.1.18] - 2026-11-04
- Fix: deleting a product removed whatever its picture columns named, as long as the value had a `/` in it. The disk behind the panel's uploads (`storage/app/public`) also holds the chat media, the avatars and the rest of what the platform stores, so a value like `chat/x.jpg`, `images/../chat/x.jpg` or `/x.png` took that file with the product, and a value that leaves the disk (`images/../../x`) made the disk throw, which was swallowed after the commit and kept the product's other files back. `Support/WarePictures` now collects only what the panel's own upload could have written: a plain path under the image or the file folder of `admin.upload.directory` (`images/` and `files/`), every part after the folder a plain name (no empty part, nothing starting with a dot, so no `.` and no `..`), no backslash (the disk reads it as a slash) and no control character (the disk refuses it). Any other value is no file of the product: the row is deleted and the file stays where it is. Test: `WarePicturesGoWithTheProductTest` holds the rule one value at a time, and deletes products holding each kind of odd value with the file it would reach on the disk (it stays) and the product's own animation (it still goes).
- Docs: `FEATURE.md` says what a delete removes and what it leaves. The 2.1.17 line "a request that names a kind can no longer wipe files ahead of the row" holds for the products screen; the VIP product screens (`wares-vips`, `ware-gifts`) build their form from the request and their delete is the VIP feature's.
- Tests: the fixtures that stand for a product's files sit in `images/` and `files/`, where the panel puts them (they sat in `wares/`, which the rule above leaves alone, so a "the files stay" check would have passed for the wrong reason); `MyPackTypesTest` opens the store's switch itself (it failed 13 of 14 on a database where the switch starts closed), writes the served types out instead of reading them from the constant it checks (1 and 3 were not pinned), and no longer says the app asks `my_pack` for type 22 (neither app line does: they ask 4, 5, 6, 7, 12 and 28; the same fix in the comment of `PackService::BAG_TYPES`); `MallTextsInBundleTest` holds the Arabic `Store` in the bundle the app downloads (nothing failed when the text was deleted from the module file).

## [2.1.17] - 2026-11-04
- Fix: deleting a product from the panel took none of its pictures (orphans since #737: the delete names no kind and the product form is built per kind, so `Form::destroy` found no file field). The store now removes the files of each deleted row itself (`Support/WarePictures`): the picture and the animation its own kind keeps (`WareFormFields::fileColumns`), once the row is gone and the transaction it was deleted in has committed (a delete that rolls back keeps them), and never a file another product still shows (a copy of a product shares its pictures; the last one to go takes the file) nor a bare name like the form's `1.png` placeholder (the panel uploads into `images/` and `files/`). It runs on the model's `deleted` event, so the panel's delete, the row icon, the VIP screens and `$ware->delete()` all do it. The form of a delete has no file field any more, so a request that names a kind can no longer wipe files ahead of the row. A product a feature still gives as a prize is refused before and keeps its files. Test: `WarePicturesGoWithTheProductTest`; the control of `WareInUseDeleteDoorsTest` runs both request shapes.
- Texts: `Store` (المتجر) is in the app texts of the server (`Resources/i18n/app/ar.json`); the app file held it alone.
- Docs: `FEATURE.md` writes `FeatureCalls::call('mall.ware_used_by', [], $wareIds)` (the list itself, not a list holding it) and says what a delete does to the pictures.
- Tests: `MyPackTypesTest` pins `GET user_info/my_pack`: every type of the bag answers, the types the app asks for (4, 5, 6, 7, 12, 22, 28) are among them, and the special ID (25), the bag's gifts (2) and anything else is a 422; the special ID is read from its own feature (`my-special-ids`). No behaviour change.

## [2.1.16] - 2026-11-04
- Fix: the grid of every product that the Rewards forms open to pick a prize (the Wares selectable, `PICK_ALL`) is also allowed from the ranking types screen, so an admin who may edit ranking types but is not a platform administrator can choose the product of a prize (the by-type picker of that screen was listed, the one the Rewards forms use was not). Test: `WarePickerAllowListTest`.
- Tests: the delete guard of a product in use, the parts `WareInUseDeleteTest` leaves out (`WareInUseDeleteDoorsTest`): a batch with the used product first, in the middle or last keeps every row and every file, both as the panel's own delete sends it and as a request that names the kind (the one that wipes pictures); a screen of another model whose number equals a used product's is not refused; every panel door that deletes a product is found in the router (a delete route of a panel controller whose form is built over the product model) and refuses a used product alone and in a batch with the guard standing before it (the products screen, and the VIP screens `wares-vips` and `ware-gifts` when the VIP feature is installed); the retired `ware-management` screen deletes nothing and cuts a batch to its first id. The shared test helper `LogsInAsWareDeleter` can also log in as the administrator.
- Tests: `WareKindTest` and its probe script follow the Rewards API (the surface is the first argument of `payable` and `grant`). No other behaviour change.

## [2.1.15] - 2026-11-04
- Owner decision: both admin gift tools (`WareDedicateAction` and the row `DedicateAction`) give a product that is switched off (`enable = 0`) the way a prize does; a deleted product is refused (the row action reads the product again instead of trusting the model the grid held). A prize-only or VIP-owned product and a kind the store does not offer are still refused. (2.1.7 and 2.1.8 said the opposite for the switched-off product.)
- Tests: `AdminGiftTakesAProductSwitchedOffTest` (runs on the store alone): both tools give a switched-off product with the same pack as one that is on, both refuse a deleted one, and a prize-only or VIP-owned product and a kind the store does not offer stay refused, switched off or not. `AdminItemGrantsUseTheSharedGrantTest` no longer says a switched-off product is refused.

## [2.1.14] - 2026-11-04
- The product is a reward kind of the Rewards feature (`Services/WareKind`): every product of the catalogue, a switched-off one too (hidden from buyers, not from prizes), picked on the products screen and given through the pack engine (a second prize of the same product adds days to the user's pack; a product held for good answers "held" so a payout does not count it as a loss); a deleted product is not payable; a closed store is not offered and pays nothing; a target is a whole positive number only ("12.5", "1e3" and " 7" are not products). The provider registers it on Rewards' registry only when Rewards asks (`callAfterResolving`), so a store without Rewards never loads it. The older `ware` registrations (`RewardGrant`, `RewardPickers`, `RewardTypes`) stay for Levels, DailyPrize, Tasks, CP and the AdminPositions screens. `feature.json` lists `rewards` as optional.
- Comments: the delete guards are named where they are (`WareUsage` and the Room Boom feature's own listener on this model; `WareObserver` has no `deleting()`).
- Tests: `WareKindTest` (registration, offer, closed store, stopped and deleted product, the same prize twice, held for good, odd numbers, same pack as the older port, labels, the older ports still serving, and two child processes: the store without Rewards, Rewards without the store); the naming guard says the store names Rewards only to register this kind, lazily.

## [2.1.13] - 2026-11-04
- Tests: the real pair, Rewards (which registers in `WareUsage`) asking the ranking prizes: a product paid as a ranking prize is refused with the board named, deletes after the prize is removed, a batch is all or nothing, another kind with the same number does not hold it. Runs when both features are installed. The admin helper moved to `LogsInAsWareDeleter`.

## [2.1.12] - 2026-11-04
- Tests: a product that is switched off is still granted as a prize (`wares.grant`, `wares.exists`); only its delete is refused while a feature uses it. No behaviour change; `WareUsage` is what the Rewards feature registers into.

## [2.1.11] - 2026-11-04
- A product a feature still gives as a prize cannot be deleted: a feature registers once in `WareUsage` (the store names none), and before any delete the store asks every one; a product in use is refused with a translated message that says the feature and the prize, and stays. It covers the one, the batch (all or nothing, before any file is touched), the row-delete icon and `$ware->delete()`; `mall.ware_used_by` answers the same question. A disabled product (enable = 0) is untouched by this.

## [2.1.10] - 2026-11-03
- Fix: The guard test covers every feature (the VIP too) and also refuses the retired inventory feature calls and requires; a new test scans every Modules\Mall class the features name and grants a product on the real store.

## [2.1.9] - 2026-11-03
- Fix: The migrations inventory (`Database/migrations.inventory.json`) is regenerated after the store, special ID and banner merge; no behaviour change.


## [2.1.8] - 2026-11-03
- `mall.grant_ware` is registered (through `wares.grant`): RankingReward asked for it and nobody answered, so a product prize was never granted.
- The store registers its parts (`worn_look_v2` and the rest of the user payload, profile tabs, user info sections, user extensions) under its own feature name `mall`, not `store`.
- Both admin gift tools (`WareDedicateAction` and the row `DedicateAction`) give only a product that is enabled, for sale or prize and of a kind the store offers (`StoreTypes::isOffered`).
- Tests: `SendWareGuardsTest` wares are store type 4, `MallAttackSurfaceTest` puts the payload parts back after each test, `StoreKindsAddonTest`/`StoreTypesTest` flush the feature switch, `SeatCardSaleThroughTheWalletCallsTest` opens its switches, a real two-process `send_pack` race (the receiver's row lock), guard tests for the owner name and for `Modules\Inventory` outside the VIP.

## [2.1.7] - 2026-11-03
- `POST send_pack` checks the product's level on the receiver (as a purchase and `mall/send` do) and refuses a receiver who holds the product (it made a second row); a kind the store does not know is not sold or gifted (`StoreTypes::isSold`); the seats card is sold only when it is enabled and on sale, and a free one is refused instead of throwing.
- `GET mall/best-sale` lists only what the store sells now and reads the product's own expire and image; the admin ware gift refuses a stopped, prize-only or VIP-owned product.
- Tests: attack surface (price, quantity, level, kind, IDOR, refund on failed delivery, lost-race send), seats-card race (the window is forced) and extension, wear reconcile, store types; `FEATURE.md` says the bag is part of the store.

## [2.1.6] - 2026-11-03
- `vip_wares.has_color_in_pack` answers the colour as text (it answered true or false, so a VIP card showed `color: false`).
- Four tests that need the VIP (grant announcement, privilege switch, wabble wear, wear service) moved to the VIP's tests.

## [2.1.5] - 2026-11-03
- Test only: the user-screens test of the store checks the store's own names (the profile and relation-list helpers it called no longer exist).

## [2.1.4] - 2026-11-03
- `GET my-store` no longer asks the user for the dollars wallet's relation (`userWallet`): without that feature it answered 500. A test calls every API route of the store as a real user.
- The tests that need the VIP, the levels or the admin positions (ProfileFrameReadsTheWornPack, VipParentReader, StoreUserExtensions, MicWaveTakeOff, StorePackGrantRealRows, StoreSuperPackageKind, StoreRewardSurfaces) moved to their features: the store's tests no longer skip for a feature that is not there.
- The app's store names no special id: a kind a feature registers is its own tab.

## [2.1.3] - 2026-11-03
- The store names no other feature: the packs tab does not use the wallet's class, and no special id appears in the store's code, language files or market text. A test guards it.
- Test fixes: wallet fakes are flushed per test, the switches a test needs are opened, the route-parity fixture address.

## [2.1.2] - 2026-11-03
- `2024_03_27_131442_add_exp_to_wares` is listed in `slots.data.legacy_migrations` like the other migrations that built the wares table (a server that already has the table must not run it again).

## [2.1.1] - 2026-11-03
- The VIP's calls to the store are registered by the store: `vip_bag.*` (15 calls) and `vip_wares.*` (12 calls), plain values in and out (`Tests/Feature/VipCallsTest`).
- The store no longer knows a single-holder kind: `SingleHolderWare`, `WearHooks`, `WareHasHolder` and `mall.single_holder_is_free` are gone (the special id has its own table in the SpecialId feature). A purchase transaction is a plain `DB::transaction` (3 attempts); the receiver's / sender's user row is locked with a plain locking read.

## [2.1.0] - 2026-11-03
- One service provider: `BagServiceProvider` is part of `MallServiceProvider` (the bag methods that shared a name carry `Bag` in it: `registerBagFeatureCalls`, `registerBagRewardSurfaces`, `registerBagHandleActions`).
- `my-store` answers `coins_new` and `coins` from `wallet.coin_balance`, and leaves the two keys out when there is no wallet.
- The app: the bag moved into the store feature (`features/inventory` is `features/mall`), its profile menu row is gone, the store page carries a My Bag button.

## [2.0.0] - 2026-11-03
- The bag is part of the store (owner decision 2026-11-03): `Modules/Inventory` moved into `Modules/Mall`, namespaces `Modules\Inventory\*` are now `Modules\Mall\*` (same sub-paths), the feature calls `inventory.*` are `mall.*`, the bag routes keep their uris and lose the `inventory` switch, `packs`, `pack_logs` and `wares` are registered as grandfathered data. `BagDelivery` is one class (the port and its Null are gone).
- The four store add-ons (`MallFrames`, `MallBubble`, `MallEntrance`, `MallWabble`) are part of the store: their kinds (4 and 28, 5, 6, 12) are `StoreTypes::OWN_KINDS`, `mall/padding`, `mall/wabble` and `mall/wabbleAll` are store routes, the `show_entrance` column and the frames cache key belong to the store. A feature that sells its own kind registers it with `StoreTypes::offer`. Migration `2026_11_03_100000` takes the old switch rows (`inventory`, `mall_frames`, `mall_bubble`, `mall_entrance`, `mall_wabble`) out after copying them to a file; down puts them back.
- The store needs no wallet: payment goes through `wallet.coin_balance`, `wallet.charge_coins` and `wallet.insufficient_response`. Without them the catalogue carries no price, buying and sending answer 422 and the admin can still gift from the panel.

## [1.0.54] - 2026-11-02
- The exp award runs after the purchase commits and is guarded: a failure of `levels.award_exp` is logged and never undoes a paid purchase.
## [1.0.53] - 2026-11-02
- A purchase raises the buyer's wealth exp through the `levels.award_exp` call (once per purchase, keyed by its ledger line) instead of the retired `level_exp` payload; the store registers the `mall.purchase` exp source in the `levels.exp_sources` slot.

## [1.0.52] - 2026-10-31
- The `users.dress_1..4` columns moved to the bag (it decides what is worn); the store migration and `users-columns.json` no longer list them.

## [1.0.51] - 2026-10-30
- Feature name and description (en, ar) added; UID wording follows the glossary (ID); no behaviour change.

## [1.0.50] - 2026-10-30
- Panel preview removed: tests follow it (no is_preview fixtures, no preview-surface tests)

## [1.0.49] - 2026-10-30
- Panel accounts have no username: the tests sign in and post an e-mail

## [1.0.48] - 2026-10-29
- Base-clean round 11: single-feature helpers and statistics sections moved in from the base, neutral language keys and comments; no behaviour change.

## [1.0.47] - 2026-10-29
- Language keys usd/withdrawal owned by the module; neutral comments and wording; no behaviour change.

## [1.0.46] - 2026-10-28
- Base-clean round 6: base menu cut, dev routes and test names removed, feature-owned code (UserFollowed, DeveloperSettings, countries, map assets, chat switch, is_mic) moved in

## [1.0.45] - 2026-10-28
- Base-clean: test helpers only this feature's tests use live in its Tests/Support

## [1.0.44] - 2026-10-28
- Base-clean: feature texts moved out of the base language files, small provider registrations

## [1.0.43] - 2026-10-27
- Base-clean round 5: schema baseline, replays, converge migrations, install fixes

## [1.0.42] - 2026-10-27
- Base-clean round 3: lang, scheduled commands, supervisor files, test names and base-only wording follow the features

## [1.0.41] - 2026-10-27
- Base-clean final pass: feature code and words that lived in the base moved to the features; lang, docs and fixtures follow

## [1.0.40] - 2026-10-27
- Base-clean integration: lang groups, users columns, portal vocabulary and config seams moved into the features

## [1.0.39] - 2026-10-27
- Base clean final: public files, lang keys and helpers of the feature moved here from the base (no behaviour change).

## [1.0.38] - 2026-10-27
- Base clean final merge: the feature calls, slots and moved classes of the base clean-up waves (no behaviour change).

## [1.0.37] - 2026-10-27
- Names the classes at their new homes (ports moved from the base into their owner features); declares the features it now reads in requires (no behaviour change).
- Base clean: rooms card, hidden columns, membership rows, room card and ware reads registered by their features

## [1.0.35] - 2026-10-27
- The level card, the level-up message, the target message, the VIP grant message, the room-boom prize step and the UserCommon forwarders moved to their owners (no behaviour change)

## [1.0.34] - 2026-10-27
- Tests name the classes at their new homes.

## [1.0.33] - 2026-10-27
- GET my-store (MyStoreController, MyStoreResource) moved in from the base; same uri, middleware and answer.

## [1.0.32] - 2026-10-27
- PackageReward (the package_rewards rows) lives in Inventory; the features that register a relation on it or read it require inventory.

## [1.0.31] - 2026-10-27
- The VIP card is asked as FeatureCalls vip.card (no behaviour change)

## [1.0.30] - 2026-10-27
- VIP card questions via MembershipCard; DayCount/PackDuration/VipDuration split; messages of this feature moved out of the base CustomNotification (no behaviour change)

## [1.0.29] - 2026-10-27
- The profile frame keys of the user cards are registered from here.

## [1.0.28] - 2026-10-27
- profile_frame, profile_frame_id and getProfileFrame of a user row are registered from here; User.php no longer defines them.

## [1.0.27] - 2026-10-27
- Tests that named this feature moved in from tests/ (namespaces and paths only).

## [1.0.26] - 2026-10-27
- Tests of this feature moved in from tests/ (names unchanged)

## [1.0.25] - 2026-10-27
- The Hindi, Indonesian, Turkish and Urdu language files and texts were removed; the base ships Arabic and English only.

## [1.0.24] - 2026-10-27
- Its users columns now live in its own Database/users-columns.json.

## [1.0.23] - 2026-10-27
- Users balances renamed with no alias: users.di is users.coin_balance, users.coins is users.diamond_balance.

## [1.0.22] - 2026-10-27
- Its words (lang keys) moved here from the base language files.

## [1.0.21] - 2026-10-30
- The race-test worker scripts and fixtures of this feature moved from tests/ into Modules/Mall/Tests (same file names; only the paths changed).

## [1.0.20] - 2026-10-25
- Its tests and race workers live under the module's Tests folder (moved as they were: namespace and path only).

## [1.0.19] - 2026-10-27
- Reads the wallet's classes from their new home (Wallet module) and keeps its tests in its own Tests folder: same code, new namespaces.

## [1.0.18] - 2026-10-26
- The admin screens, registrations and commands of this feature follow the panel kit and the nav_tab / observer / command moves (re-signed after the uid rename).

## [1.0.17] - 2026-10-27
- The public number of a user is uid (users.uuid renamed by the rollout migration 2026_10_28_000000); names, keys and texts that said uuid follow; no other change.

## [1.0.16] - 2026-10-26
- Its own texts (Arabic and English) now live in this feature's lang files instead of the base's.

## [1.0.15] - 2026-10-26
- Declares the reward type it owns to the reward screens (App\Features\RewardTypes::register) instead of the base naming it.

## [1.0.14] - 2026-10-26
- References to the classes that moved from the base into the inventory, vip and achievement features follow their new names; behaviour is the same.

## [1.0.13] - 2026-10-26
- Re-signed after the base batches were merged together (the moved views, tests and places of this release); no behaviour change of its own.

## [1.0.12] - 2026-10-26
- The texts only this feature uses live in its own language files (moved from the base language files, wording unchanged).
- Tests of this feature that failed on a base installed alone moved into the module (Modules/Mall/Tests) and follow the code where it is now; no code change.

## [1.0.11] - 2026-10-25
- Tests of this feature that failed on a base installed alone moved into the module (Modules/Mall/Tests) and follow the code where it is now; no code change.
## [1.0.10] - 2026-10-25
- Its tests moved into the module (Modules/Mall/Tests) from the base's tests/ folder; same tests, no code change.

## [1.0.9] - 2026-10-25
- The default room background (the feature call for the live rooms stays), the ware field, the ware type options and the VIP ware are registered as UserPayload parts under the base's own names.

## [1.0.8] - 2026-10-23
- Translation keys only this feature uses (some newly, as classes moved out of the base) moved here from the base's resources/lang/<code>.json; same texts.

## [1.0.7] - 2026-10-23
- Classes of this feature that lived in the base's app/ moved here (same behaviour; references updated).

## [1.0.6] - 2026-10-23
- The translation keys only this feature's code uses moved from the base's resources/lang/<code>.json into this module's Resources/lang/<code>.json (same texts, every language): the translator reads them while the feature is enabled, and a base installed alone carries none of them.

## [1.0.5] - 2026-10-23
- The backgrounds catalogue screen (`backgrounds`, legacy: `BackgroundController` still lives in app/) and the app's `GET api/backgrounds` are registered by this feature instead of the base route files; same uris, names, verbs and middleware (the full route table of a build with every module on is unchanged). A base without the feature has none of them.
- Requires `wallet@^1`: the coin ledger (`user_coin_logs`, the company wallets, the credit/debit services) is the wallet feature's since 2026-10-23 (owner decision: the wallet is not the base); a base installed alone has no ledger.
- The backgrounds catalogue left the base: the migrations of `backgrounds` (`2022_11_30_092333`, `2024_01_03_083531`, `2024_03_19_102216`) moved in with the same names and bytes and the four starter backgrounds are planted by `DefaultBackgroundSeeder` (`slots.data.seeders`); the base and the live rooms ask the default room background through `FeatureCalls` `store.default_background`, which this feature answers.

## [1.0.4] - 2026-10-22
- The product form's field table (`WareFormFields`) and the product tabs strip (`ware_tables` view of the dedicate screen) moved here from the base: the base no longer knows what a ware form offers. Behaviour is unchanged.

## [1.0.3] - 2026-10-21
- The exception that rolls back a ware that already has a holder is now `App\Exceptions\WareHasHolder` (it was `SpecialIdTakenException`): it is the bag's and the base's, named for the ware, and the store catches it by that name. Behaviour is unchanged.
- Reads the items catalogue through the `\App\Contracts\WareCatalog` port (typed questions: `model`, `find`, `findMany`, `findOfType`, `vipItem`, `createdOnSaleSince`, the relations and the picker) instead of naming the bag's `Ware` model and pickers. Behaviour is unchanged.
- Clean separation (owner 2026-10-21): the store names no add-on any more. `StoreTypes` keeps only its own kind (7, `OWN_KINDS`); an add-on kind exists when its provider offers it (`offer(type, slug, position)`, `knownTypes()` / `offeredTypes()`), a kind of an add-on that is away stays in the saved `mall_types` and stays closed. Everything that was special to the special id in the store now comes from `StoreKindHooks` (`deletePermission`, `dedicatePermission`, `ownDedicateScreen`, `listTitle`): the `Ware` delete rule, who may gift from the dedicate action, the dedicate list, the best-sellers title. The special id history delete rule and `store.reserved_uid` moved to the special id add-on. Removed as dead: the unreachable special-value column and the hard-coded type-name list of the dedicate grid (it asks `WareType`). `GET image-intro/{id}` no longer reads `pack_logs` (a table nothing ever wrote): its `count` stays in the answer, fixed at 0 and marked deprecated. With the add-on absent none of it leaves a trace; `MallWithoutSpecialIdTest` runs the store that way.

## [1.0.2] - 2026-10-21
- Round 2 gate: the changelog listed a 1.0.0 that was never signed or released (the first release is 1.0.1); its notes are kept below and the entry is gone. Behaviour is unchanged.
- First version as a feature of its own: the store SELLS and hands what it sold to the bag, nothing else (owner decision 2026-10-16).
- **The bag is no longer written by the store.** The purchase (`MallService`) charges the payer, writes the ledger line and hands the item to the bag through the new port `App\Contracts\BagDelivery` (`transaction` / `accepts` / `deliver` / `bestSelling`), all in one transaction. The pack rules (new row, more days on an unopened pack, a later end on a running one, a permanent one refused, an expired one replaced, the special id's one-holder rule) moved unchanged into `Modules\Mall\Services\EloquentBagDelivery`; without the bag `NullBagDelivery` refuses every purchase before a coin moves. The decision is now read once without a lock and verified under the lock in the same transaction (a parallel purchase that committed first is added to, a pack that changed under the buyer is a refusal), instead of rolling back and replaying.
- **Kinds are add-ons.** Frames (4), bubble (5), entrance (6), wabble (12) and the special id (25) are `mall_frames`, `mall_bubble`, `mall_entrance`, `mall_wabble` and `special_id`: the store sells a kind only while its add-on is installed and its switch is open (`StoreTypes::offer` / `isOffered`), and a kind's own rules go through `StoreKindHooks`. `mall/padding` moved to `mall_bubble`, `mall/wabble` and `mall/wabbleAll` to `mall_wabble`, `mall/special-id-categories` to `special_id`. The owner's order and switches (`mall_types`) are kept for a kind whose add-on is away, and come back with it.
- Moved in, same uris, same names, same middleware, same order: `GET mall/wares`, `POST mall/buy`, `POST mall/send`, `GET mall/best-sale` (`Routes/api.php`); `MallController`, `MallService`, `StoreTypes`, `WareLevelGate`, `BestWareSaleResource`; the products, store types, ware dedicate and ware-management screens, `WareDedicateAction`, their views.
- Panel: `panel_screens`, `panel_menu` (the Store section), `panel_permissions` (`store`, `wares`, `gift-from-the-store`) in feature.json; migration `2026_10_20_100000` records the rows a server already has, `2026_10_20_110000` settles the `mall` switch row.
- Removed as dead: `PackAlreadyOwnedException`, and `WareRepository::all/allWithType/getById/getFromType/getAllFromType` (the store reads the catalogue itself).
- `giftOVip` (the VIP profile's gift lookup) moved to the VIP's `OVipController`, and stopped returning the exception text to the client.
- The store reads the catalogue through the bag's port `WareCatalog` (the wares table is the bag's, owner decision 2026-10-20); `requires: inventory`.

## [1.0.1] - 2026-10-21
- Round 2 gate: stale class names fixed.
- Names the classes it uses by their new place (the agencies, inventory and rooms classes moved out of `app/`; the old names still resolve through an alias, but a type-hint, a `use` or a `::class` is read as written). Behaviour is unchanged.
- A product price above what the column holds (4,294,967,295), a negative one or a non-number is refused with a message under the price field instead of a 500 on save; the in-cell price edit answers the same way. Messages in `resources/lang/{ar,en}.json`.
