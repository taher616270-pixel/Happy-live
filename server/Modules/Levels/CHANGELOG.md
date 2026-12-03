# Changelog

## [2.22.1] - 2026-11-18
- Changed (design review): «Apply to levels» is the save bar of the level-curve generator card (disabled until the preview is valid), and the XP-sources note is three short points (multiplier / fixed points / daily limit) instead of one paragraph. No behaviour change.

## [2.22.0] - 2026-11-18
- Changed: the XP settings (XP rates, XP sources, level-curve generator) are a page of the Levels menu («Level Settings», address `level-settings`, the last item of the section, permission `edit-ovip-settings`), no longer a tab of the general settings (owner 2026-11-18: a feature's settings live in the feature's own section). The `settings.section` registration is gone from the provider; the save actions keep their routes and come back to the new page. A server that already runs the feature gets the menu row with `feature:upgrade` (insert-if-missing; the settings-last rule puts it at the end). No stored value, setting or permission is touched. The old `settings?tab=workSettings` address shows nothing of Levels.
- Tests: the general settings carry no Levels tab; save and read from the new page; the menu row is the last leaf and is planted by the upgrade path.

## [2.21.1] - 2026-11-18
- Tests: the setters and the charge-moves tests write the charge ladder they read (they leaned on whatever ladder the database held) and carry `needs:PaymentGateways` and `needs:LevelsCharge`.

## [2.21.0] - 2026-11-17
- Added: the identity of a user in the stream token (plan identity-in-token, S5). The feature registers the attribute `lv` = "wealth,charm,charge": the three stored level numbers (the ones `GET api/levels/identity` draws), "0" for a ladder the user has no level on; one read for any number of users. A change of a level NUMBER (UserLevelChanged) tells the rooms the user is in (`IdentityAttributes::changed`, once per 5 seconds per user); exp that moves no level, and the panel override `sub_*_level`, push nothing.
- Added: `GET api/levels/catalog`: every level picture of the three ladders as id => {img, aspect} (`s5` wealth, `r3` charm, `c2` charge, and level 0 with an empty picture), with an ETag and 304. The catalog and `GET api/levels/identity` read the pictures through one class (`Support/LevelPictures`), so the picture of the number inside `lv` is the picture the identity answer gives.
- Tests: LevelIdentityAttributeTest (parity with the identity answer, fixed query counts, ETag/304, no push for exp, one push for a new level) and NoWriterOfALevelNumberSkipsTheIdentityPushTest (every writer of sender_level, received_level, charge_level raises the model event).

## [2.20.1] - 2026-11-17
- Migration inventory: the migrations this module brought are recorded in `Database/migrations.inventory.json` (no code change).

## [2.20.0] - 2026-11-16
- Added: `GET api/levels/identity` answers the shape of every picture (`sender_aspect`, `receiver_aspect`, `charge_aspect`: width / height measured from the stored file, cached by its path for a day; 228 / 73 when the file cannot be read, kept a few minutes) so the app draws each plate in a box of its own shape.

## [2.19.1] - 2026-11-16
- Fixed (review): the job that pays a level up picks the narrowest interval that covers the level (then the oldest), so a reward put on a level through its Rewards button is paid even when a wide interval covers the level too. The button opens the level's own interval as a plain link when it exists; only the first press on a level without one is a POST, it needs the create permission (a view-only admin sees no create button and gets 403), and two presses at once make one interval (a lock per ladder and level; the second gets 409 while the first holds it). The old `charge-vips` address is a controller route. The menu migration saves the role links of the removed row (admin_role_menu) with the row and `down` restores them.

## [2.19.0] - 2026-11-16
- Added: `GET api/levels/identity?user_ids[]=…` (50 users at most): the wealth, charm and charge picture of every user of a screen in one batch, for the identity row (three pictures instead of the white «Lv.N» chip). A user with no picture for a ladder has an empty string. The charge pictures come from the add-on through the feature call `levels_charge.level_images` (nothing without it).

## [2.18.0] - 2026-11-16
- Added: every level row of the wealth and charm lists has a «Rewards» button that opens the reward editor of that level (the first press makes the level's own interval, min = max = the level; the job that pays a level up already paid by interval). The charge ladder pays no rewards (owner decision of 2026-10-10), so its rows have no button.
- Fixed: the «Rewards» button of the level-intervals list was shown to the super admin only (it asked for a permission name that does not exist); it asks for browse-reward-level-interval now.
- Changed: the level list has one add button (the second «New» button is gone); «Work Settings» is no longer a menu row (the XP settings are a tab of the settings page only; migration 2026_11_16_100000 removes the old row); the old address `charge-vips` redirects to the Charge tab of the level list; the delete rule of the removed charge page is gone from the registration (type 5 rows are deleted under the level permission).

## [2.17.4] - 2026-11-16
- Tests: the own-language-lines test now skips a key when ANY other feature words it differently (2.17.3 looked at the first other feature only).

## [2.17.3] - 2026-11-16
- Tests: LevelsWorkSettingsTabIsTheFeaturesOwnTest compares the feature's own language lines only for keys no other feature words differently (VoiceRooms words "Wealth" as another Arabic text and loads after, so its text wins).

## [2.17.2] - 2026-11-16
- Tests: UserLevelSettersTest and UserRegisteredAndLevelChangedEventTest write the charge columns of the levels_charge add-on, so they skip when that add-on is not installed (they failed there on the parent too).

## [2.17.1] - 2026-11-16
- Fixed (review of 2.17.0): the browse-level-rewards-history permission test compared the manifest name to the English text; it now compares to the translation key and reads the English text through it. The three old permission names an old server may still show (`Browse level user history`, `Edit ovip settings`, `Levels add exp`) have an Arabic text in `ar.json` as a fallback until the upgrade renames them.
- Tests: LevelNoticesGoThroughTheNotifierTest now asserts the icon of the three messages is the level picture and that a notice leaves `User::$withoutAppends` false (the Octane leak guard).

## [2.17.0] - 2026-11-16
- The three messages of the feature (a wealth level up, a charm level up, a level reward) are events of slots.notification_types (`levels.sender_level_up`, `levels.receiver_level_up`, `levels.level_reward`) with en/ar texts and two user types named in both languages (`level_up`, `level_rewards`): the admin edits the texts on the templates page, the user switches a type off on the notifications page, and the base Notifier is the only sender (the recipient's own language, the level picture as image and icon). The raw send is gone from LevelNotifier; the sender is `sendSafely`, so a failing notice never undoes the level, the gift or the charge that reached it. Requires base:notifier@1. The push title is now the upgrade title (it was the app name) and the receiver message stores the full picture URL like the sender one. The five api texts moved into the templates; `lang-moves.json` and the `api` lang files are gone.
- All 21 panel permissions of the feature carry a translated `name` (`levels::feature.permission_*`, English and Arabic; the 19 legacy ones keep their slugs), so the role screen shows an Arabic name for each; the levels block of the notifications and permissions ratchet baseline is removed.
- The inbox row of the three messages now has the shape every Notifier message has: `title` is the heading ("Wealth level upgraded") and `content` is the sentence (it was the other way round for these three: the sentence in `title`, the heading in `content`).
- Tests: LevelNoticesGoThroughTheNotifierTest (new); ReachingALevelSendsTheLevelUpMessageTest and VipLevelConsumersTest plant the templates and read the new row shape.

## [2.16.6] - 2026-11-15
- Changed: the app text `Lv.{level}` is Latin in Arabic too («Lv.{level}»), as the identity-row spec says (`Lv` is a glossary term). Text only.
- New: the users cards (`user_v1`, the answer of `users/details` and the other lists) carry `level.sender_level` (the number of the sender level) beside `level.sender_img`, as `my-data` already does; no query added (the sender level relation is already loaded). Tests: LevelsSenderLevelKeyTest (the card key, my-data, and that the level queries of users/details do not grow with the number of users).

## [2.16.5] - 2026-11-15
- Fixed: the Arabic of the app text `Lv.{level}` is «مستوى {level}» (the translation guard needs an Arabic value; a Latin one only passes for glossary terms). Text only.

## [2.16.4] - 2026-11-15
- New app text `Lv.{level}` (Arabic the same): the level chip of the identity row, put in the row by the levels module with the number held in the user answer (`level.sender_level`). Text only on the server side.

## [2.16.3] - 2026-11-15
- (branch 2.15.3) Changed: the level form of the two level medals (wealth and charm) asks for a level, not a number: the kinds hand the medals feature a form (`target_label_key`, `target_options`), so the target is a pick from the ladder of its own kind (wealth = the sender ladder, charm = the receiver ladder; each option is "Level N" or "Level N - name"). The medal is granted when the user reaches the picked level, never below it. New texts `levels::medal.target_wealth_level`, `target_charm_level`, `level_option`, `level_option_named` (English and Arabic). Test: LevelMedalKindsTest.
- (branch 2.15.4) Fixed: the Arabic texts `receiver_id`, `owner_id` and `box_id` say «ID المستلم», «ID المالك», «ID الصندوق» (the technical term ID stays English, as the base text and the owner rule have it); the test that reads the feature files against the loaded translations was red on it. Text only.
- (branch 2.15.5) Changed: the names of the two level medals say «ميدالية الثراء» / «ميدالية الجاذبية» (English: «Wealth medal» / «Charm medal»), like the other medal kinds, without the word "level" (`levels::medal.level_wealth_reached`, `level_attraction_reached` and the two app texts in `Resources/i18n/app/ar.json`). Text only. Test: LevelMedalKindsTest.

## [2.16.2] - 2026-11-14
- Fixed: the one-name-column migration now drops the level caches (`level_tiers`, `levels_chunks`, `level_tiers_grouped_by_type`) however it ends (finished, `name_en` kept, or the columns already gone), because `LevelTier::getCached()` keeps Eloquent models built from the old columns forever and the next read after the migration would have served them. Tests added: `name_en` stays while an English name has no translation value and goes on the next run; the cache is dropped on every path; the migration does not fail when the columns were dropped before it ran.
- Removed: the `Levels` line of `tests/baselines/per-language-fields` (the per-language ratchet): the feature no longer has a `name_ar` / `name_en` field.
- A level row has ONE name column (`name`, the panel's default language) instead of `name_ar` + `name_en`; the other languages are written on the translation screen (the level names are declared translatable). The ladders the catalogue answers carry each name in the reader's language, then the default language, then English, read in one lookup per ladder. A migration copies every row whole to `level_tiers_names_backup_20261113`, turns the old English name into a translation value (the old Arabic one when the default language is English), renames `name_ar` to `name` and drops `name_en` only when every English name is in the translation system; safe to run again. No key the app reads changed (no API returned the name before).

## [2.15.2] - 2026-11-13
- A preload-only user payload key `level_badges` (the two ladders' steps with their image and level): a list of users drawn with their badges (the moments feed) asks it by `UserPayload::preload` and the badges load once for the list, not one query per user. Nothing else changes. Test: LevelBadgesPreloadKeyTest.

## [2.15.1] - 2026-11-12
- Fixed: the bulk image page declared one route name (`admin.level-bulk-images`) for its GET and its POST, so `php artisan route:cache` failed with "Another route has already been assigned name" and a client that caches its routes could not start. The upload (POST) is now `admin.level-bulk-images.upload`; the page and its URLs are unchanged.

## [2.15.0] - 2026-11-12
- Added: the icon of the levels row in the profile menu is changeable from the panel (Settings > App icons): `slots.app_icons` declares `levels.menu.icon` (surface menu, a coloured 192 px picture the app never tints, webp or png up to 64 KB). The picture that ships in the app is the default; the server keeps a copy of it (`Resources/public/app-icons/levels/menu_icon.webp`, same bytes as the app's `levels.webp`) for the panel, and "use the default" brings it back. The panel names the icon with the translated text `levels::app_icons.menu_icon` (English and Arabic). `docs/app-icons.json` lists it for the app's contract tests.

## [2.14.6] - 2026-11-12
- Changed: the level rewards (coins, vip, ware) of the two reward jobs are given through the reward engine (`Rewards::give`, surface `level_interval`, declared by this feature with the coin reason `level_interval`). Each reward is a row of the engine's ledger named `level_interval:{user}:{interval}|{reward row}`, a second guard behind the once-per-interval lock: a retry of a payment already made gives nothing and writes its winner row back. What is given, the amounts, the days, the order, the stop at a reward whose product is gone, the winner rows and the notification are as they were. A badge reward a form may still offer is not given, as it never was.
- Removed: the direct calls to the wallet and to the older reward port from the jobs and from `LevelRewardGrant`.

## [2.14.5] - 2026-11-12
- Changed: texts only: the two app texts of the levels page said «بيزوّد» (spoken Arabic), now «يزيد»; the progress line of the wealth medal says «الثراء» like every other text of the feature. The rest of the Arabic app file was read: no other spoken form.

## [2.14.4] - 2026-11-12
- Added: the app texts «Wealth Level Medal» and «Charm Level Medal» (the names of the two level medal tabs of the app, `Resources/i18n/app/ar.json`); the Arabic names of the two kinds use «ميدالية» (the medals word), not «وسام».

## [2.14.3] - 2026-11-12
- Removed: the reward type «achievement» (a medal) from the level rewards: the form, the grid filter and the history screen no longer offer or show it, and the two reward jobs no longer give it (the medals feature hands nothing out as a reward since 11-11). Rows of that type already saved are left as they are (nothing deleted): they give nothing, are not recorded as won, and the rewards grid does not list them (the history of wins already recorded is kept).
- Added: two medal kinds, `level_wealth_reached` and `level_attraction_reached` (tabs 4 and 10: the numbers 1, 2 and 3 are taken by the other medal add-ons, and the medals feature's own tests use 5 to 9), registered through `medals.register_kind` (unit: count; a server without the medals feature registers nothing and loses nothing). The admin fills the medal levels in the medals panel; the progress of a user is the level he is on. Every writer of a stored level ends in `UserLevelChanged`, and the listener (`LevelMedals`) queues a job (`FeedLevelMedal`, queue `level_rewards`) that tells `medals.add_progress` only the difference from what it already told (`f_levels__medal_progress`), so a level that drops and returns is not counted twice.
- Added: `php artisan levels:feed-medals [--chunk=500]`: gives users already on a level their progress once; safe to run again, chunked; run it after the migration and again if the medals feature was installed later.

## [2.13.5] - 2026-11-12
- Fixed: a level medal reward (`achievement`, level and level-interval jobs) read its `expire` as a date; it is a day count, so 7 days became 1970-01-01 and 0 (never) became a zero date. Both jobs now use the shared `RewardExpireDays::toDateOrNull`: N days = now + N days, 0 = no end date. No other behaviour change.

## [2.13.4] - 2026-11-10
- Texts only: the keys the base defines in resources/lang and this feature carried again with the very same text (cleanup J-1110); this feature drops its legacy copies, identical to the base text, of View, Level, File, Reason, Date, User, Points. The panel and the API read the same texts from the base. No behaviour change

## [2.13.3] - 2026-11-10
- Removed: the language keys `members`, `Procedures` and `Fast orders` from the JSON files; the base now defines them with the same meaning (the nav category, the procedures column), and `members` was only a grid column id here, never translated.

## [2.13.2] - 2026-11-10
- Changed: the Arabic feature description is plain Arabic now (no spoken forms).

## [2.13.1] - 2026-11-10
- Changed: the help line under the Exp field of the level form says «كوينز» instead of «عملة» (owner decision: the word is «Coins» in every text); it moved from the shared JSON key (four modules held the same key) to its own `levels::form.exp_help`, so a text of one module can never collide with another. No other text of the module used the old word.

## [2.13.0] - 2026-11-08
- Changed: the level curve generator takes the first level and the LAST level (in coins, 1 coin = 1 point) instead of a growth rate, spreads the levels between them and rounds each to an easy number (`LevelCurveService::generateToTarget`); the last level is exactly what the admin typed. The preview shows how many coins the last level needs, folds a long ladder to its first 10 and last 5 levels with «Show all», and the figure cards and the table fit a phone.
- Changed: the XP sources page is grouped by the level it feeds (wealth, attraction), every source has its name, a line saying what it counts, and a short explanation of «1 coin = 1 point» on top. The default of every source stays 1; saved values are untouched.
- Added: the page «Grant level points» (`level-grants`, in the Levels menu): the one way a panel user gives exp by hand. The user is chosen by the UID the app shows (`x-panel.user-picker`, the server acts on `users.id`), the level type, then the points or the wanted level (each works out the other, live); it always adds points through `ExpAwarder`, a reason is required, one grant per form token, and a log of who granted whom, how many points, the level before and after, the reason and the time sits under the form (`f_levels__exp_grants`). Permission `levels.add-exp` (any role can be given it). The preview, the prefilled user and the log follow the account's area exactly like the picker (`PanelUser` / `PanelUserLookup`): an area account sees nobody outside it.
- Removed: the direct edit of `total_sender_level` / `total_received_level` (`POST /admin/edit-level`, its event, listener and form), `POST /admin/add-exp`, the `$loggedInUserId == 1 || 2` check and the add-exp fields of the shared user form (now a link to the grant page), and the editing form of the portals' level tab (now a link). The two manual-grant sources are no longer listed on the XP sources page and always give exactly the points asked.
- Changed: the bulk-create page (`level-bulk-images`) and the `levels:seed-ladders` command take the last level too (in coins) instead of a growth rate, so no screen or command can make astronomical figures any more; the growth-rate generator `LevelCurveService::generate` is removed.
- Changed: the levels register their condition of the games (`games.unlock_conditions`, key `level`, from `boot()` and only while the games are installed): a user whose wealth level reaches the games' own number `games_min_level` (default 10, 0 = closed) sees them.
- Removed: the permission `level-switch-users` (nothing asks for it any more) by the migration `2026_11_08_110000`, with the role links that held it; the rows are saved to `storage/app/backups/levels-removed-permission-*.json` first and `down` restores them.
- Changed (panel audit 2026-11-08): the level list names its ladder in the add button («Add wealth level») and the add / edit pages carry the ladder as their title instead of a bare «Level»; the Arabic of a few texts that read as speech is plain Arabic now.
- Changed: the curve generator rounds the DIFFERENCE between one level and the next (three significant digits) and never lets it fall: the climb only gets steeper, by an even rate (no more +60, +80, +60, +100). The thresholds are the sums of those differences; the last level is exactly the number the admin typed (the few points left over by the rounding go to the last difference). The first row of the preview shows a dash instead of its whole threshold as a step, the ratio card stays left to right in Arabic, the level type list says «no levels» for an empty ladder (and follows the Arabic plural), the grant button sits in the foot of the form card and opens as soon as a user, points and a reason are filled, and an empty ladder in the level list is an ordinary empty list with an add button.
- Tests: the generator reaches the admin's last value exactly and only rises (`LevelCurveToTargetTest`).

## [2.12.8] - 2026-11-06
- Changed: the level list names its receiver ladder «Receiver» (the word the feature already had) instead of «broadcaster», and the `broadcaster` text is gone from the language files; the comments of `VipController` no longer name the broadcast. No other behaviour change.
- Tests: the guard `LevelsKnowsNoRoomTest` also looks for the broadcast, the mic, the seats and the PK, and now reads the feature's tests and docs too (the migrations, their replays and this changelog stay out until the central clean-up). The tests of the room directory and of the home couples strip left `K1PortsTest` (they test the rooms and the ranking, not the levels).

## [2.12.7] - 2026-11-06
- Tests only, no behaviour change from 2.12.6: the level reward tests that lived in the Badge and daily-prize suites now live here and run on Levels + its requires only (`LevelRewardBadgeRelationTest`: the Badge feature gives the level reward its `badge` relation; `Admin/LevelRewardFormKeepsTheChosenTypesValuesTest`: the expire typed for the chosen reward type is saved, and the shared expire is drawn for exactly the offered types).

## [2.12.6] - 2026-11-05
- Added: the level reward form (`reward-level-interval`) registers itself as a reward screen (`PanelSlots` slot `reward.screen`, owner `levels`), so the panel offers its badge picker there. No other behaviour changes.

## [2.12.5] - 2026-11-05
- Docs only: the wording of the data note for the permission rename in `feature.json` (the room guard test reads that file). No behaviour change from 2.12.4.

## [2.12.4] - 2026-11-05
- Fixed: the permission of the winners page was renamed by slug only (2026_11_05_100000), so the role screen still showed «Browse room level history». `feature.json` now names it «Browse level rewards history» (`name_ar` «استعرض سجل مكافآت المستوى»), and the migration `2026_11_05_200000_name_the_level_rewards_history_permission` changes the name of the existing row only while it still has the old name and the new name is free (id, slug and roles untouched; any number of runs).

## [2.12.3] - 2026-11-05
- Fixed: `GET levels/badges` cut every ladder in chunks of ten, so ten charge levels uploaded from the panel gave one row "1-10" with the picture of level 10. A ladder of up to 30 levels (`LevelTierRepository::SHOW_EVERY_LEVEL_UP_TO`) now answers one row per level, each with its own picture; a longer ladder is still in chunks of ten. The saved tier already cleared `levels_chunks` (observer `saved`/`deleted`); `ShortLadderShowsEveryLevelTest` proves the next read sees a create and an update.
- App (separate commit): a range of one level shows one number ("3"), not "3-3".

## [2.12.2] - 2026-11-05
- Test: `LevelsKnowsNoRoomTest` skips `Database/migrations.inventory.json` (it lists the name of a migration that already ran on live servers and is named after the room; a name cannot change). No behaviour change.
- App (separate commit): the levels page tabs share the width of the page (`AppTabBar`, as a pushed page; it was the compact header row of a main tab); its back arrow and the Arabic "Refresh" were checked: the page is a pushed route so it has the arrow (test), and "Refresh" is `تحديث` in the live dictionary (`database/i18n/app/ar.json`), the shot was taken with no dictionary loaded.

## [2.12.1] - 2026-11-05
- The app side of the feature draws its own 3D icon (app kit); no server behaviour change.

## [2.12.0] - 2026-11-05
- Removed (owner 2026-11-05: nothing of a feature that is not installed is in the levels; each feature adds its own when it is installed): the room level. `GET user-levels` no longer answers `room_level` (`UserLevelsAnswer::roomLevel`); the level intervals screen offers the receiver and sender ladders only (no `room` type, in the list, the filter or the form); the listener of `rooms.level_up` (`RewardRoomLevelWinner`) and its registration are gone; the `*-room-vip` permissions and the room cache key are no longer the levels'; the room words are out of the dictionaries (panel and app: `Room`, `Room Level`, `Room level {level}`, `Room level description`, the room description) and the feature's description. The `level_tiers` rows of the room ladder stay as they are (nothing is deleted).
- Changed: the winners page of the level rewards (`winner-level-intervals`) lists the winners of every level reward, so it is `Level Rewards History` with the permission `level-rewards-history` (was `room-level-history`); the migration `remove_the_room_and_cp_leftovers_from_the_levels_panel` renames the slug on the same row (roles keep it), removes the old menu row `vips-cp` (a menu row only), forgets the feature's record of the five `*-room-vip` permissions (the permissions stay) and can run any number of times. The reward screens say "reward" where they said "gift" (`Level Rewards`, `Reward type`, `Reward`).
- Changed: the message to a user who won a level reward is `levels::api.level_reward` ("You reached level :level and got the reward :reward", with the picture of the ladder step he reached); it was a "your room reached a VIP level" text read from the user's room, and the coin reward's reason is `level_interval`, the one the wallet already lists for the interval rewards (was `room_level`).
- Test: `LevelsKnowsNoRoomTest` fails when a file of the levels or the charge add-on says room or CP, when the answer carries `room_level`, and proves the old-server migration; it also proves the charm exp the reader uses is the feature's own `total_diamond_received` + the admin offset (there is no agency column of that name).
- App (separate commit): the room level card, page, route `/tiers_view`, the `levels.room_page` place, the room badges request and its bloc event, model, entity and strings are gone; the app has a guard test.

## [2.11.0] - 2026-11-05
- Removed (owner 2026-11-05: the CP is not built, its levels are not the levels' to show): the `CP Levels` menu row and its `vips-cp` page (`VipController::cpIndex`, the `Appcp`/`Approom` form tabs and type labels), the `exp_cp_percentage` and `exp_room_percentage` rates (settings page, `EXP_KEYS`, `ExpPercentages`, `ExpConfigsSeeder`; nothing read them) and their translation keys. The CP and the rooms bring their own ladder and exp sources when they are installed. The `configs` rows and the `type` 3 and 4 rows of `level_tiers` on a server stay as they are (nothing is deleted). The curve generator offers the wealth and charm ladders and, while the add-on answers, the charge ladder.
- Changed: the XP rate box of the charge ladder shows only while the charge add-on is installed. The XP sources section of Work Settings is one card per source (name, ladder, the switch, then multiplier, fixed XP and daily limit, each under its label) instead of a table whose headers fell into one line.

## [2.10.0] - 2026-11-05
- Changed (owner 2026-11-05: the levels come in empty, the admin adds them): the install makes no level. Removed `DefaultLevelBadgesSeeder` (100 charm and 150 wealth levels with the exp of Meow Live), `Resources/badges` (`ladders.json` and the 250 pictures) and `Support/DefaultBadges`; the curve generator and `levels:seed-ladders` create levels with an empty picture the admin sets. The two legacy migrations that wrote levels (`reset_charge_levels_curve_to_ten`: ten charge levels with pictures; `fix_duplicate_vip_exp_levels`: exp of demo wealth levels) do nothing now, on up and down; a server that already ran them keeps its rows, nothing here deletes any. `ExpConfigsSeeder` (the three exp percentages, 1 each) and `LevelTierAssetFixSeeder` (blanks a `1.png` picture) stay: settings and a clean-up, no level.
- Test: `LevelsStartEmptyTest` fails when any seeder or migration of the feature writes a level, and proves a user with no ladder keeps and gains exp, has level 0 and no badge in every answer, and is levelled by the first level the admin adds without losing exp.

## [2.9.4] - 2026-11-05
- Removed: the levels no longer register their two level relations (`receiverLevel`, `senderLevel`) for the `user_search_hand` screen (`LevelsServiceProvider::registerUserInfoSections`): the people-search screen is gone from the base (ammar/base-rest), so the relations were loaded for a screen nobody draws. The other five screens keep them; `LevelsUserInfoSectionsTest` reads the registry for the six.

## [2.9.3] - 2026-11-05
- Fix: the migration `start_both_ladders_at_level_zero` forgot the ladder caches only in a run that moved a step. A run cut off after the ladder moved left the old steps in a file cache, and the run that finished it had no move to make, so the old steps stayed (a user who had just been lowered to 0 could be put back to level 1 by the next award). It forgets them at the end of every run.
- Fix: the level gifts form offered the `coins` reward on a server with no wallet (the label came out as the raw word, and the coins were never paid). It offers it only while the wallet answers.
- App: the badges request is `GET levels/badges` with no `?type=` (the server stopped asking for it in 2.9.0).

## [2.9.2] - 2026-11-05
- Fix: the three level routes of the app (`GET user-levels`, `GET users/level`, `GET levels/badges`) kept answering when the levels switch was closed (the app hid the row but the routes stayed open); they now carry `appFeatureEnable:levels` like the routes of every other feature, and the app hides what calls them (the level bar of the gift sheet, the refresh and the room-level page) with the same switch.
- Fix: on the level gifts screen of an interval (`reward_level_interval/{interval}/{reward}`) the eye button opened, and the delete button deleted, the reward whose id equals the INTERVAL's id (the first route parameter), not the reward on the row. `show` and `destroy` read the reward from the route like `edit` and `update` already did.
- Fix: the "type" column of the level gifts list said `room`, `receiver` and `sender` in English whatever the language of the page (the word `room` had no entry in this feature's dictionary); the show/edit/create pages of the level change history were titled with the class name; the room-level message names the reward kind (`ware`, `vip`, `coins`, `achievement`) in the owner's language instead of the raw word.
- Removed: three variables of `UserLevelsAnswer::roomLevel()` that were computed and never read, and a commented line of the level gifts screen.
- Docs: FEATURE.md (and the provider comment) named the ports `App\Contracts\UserLevelReader` and the event `App\Events\Users\UserLevelChanged`, which are not in the server (the example code would not run); they are `Modules\Levels\Contracts\UserLevelReader` and `Modules\Levels\Events\UserLevelChanged`, and there is no Null reader when the feature is not installed.
- App: `RoomLevelEntity` drops `currentImg`, `nextExp` and `nextImg`, `RoomLevelBadgeEntity` drops `exp` and `BadgesEntity` drops `room` (nothing read them; the server still sends the room keys).

## [2.9.1] - 2026-11-04
- Fix: the level part of my data (`GET my-data`; the older level page of the app shows its `next_sender_level` as "next to level N") said `next_sender_level` 0 for a new account (level 0 has no row on the ladder) and for a user at the top, where the level card and the bar of the gift sheet say level 1 and the top level itself. It says what they say now. Its `remaining_to_next_level` (the share of the gap to the next level that is still to earn, from 0 to 1) took the user's experience from an attribute no user has and the start of the gap from a column my data does not load, so it was more than 1 for anybody who had earned something and 0 for a new account; it is the real share now (150 exp between the steps 100 and 300 leaves 0.75).
- Fix: the page of the bulk creation of levels laid its notice, its progress bar and its "Create the levels" button one under the other with nothing between them (0px). They are parts of the one form card now: the notice and the progress on the card's grid, the button in the card's foot. The progress was out of sight (the kit's progress with a label of its own is clipped to 8px, the label takes them and the bar is under it); it is the bar alone now with "Uploading 40%" as the label of its field, and the script sets the figure and `aria-valuenow`. A test opens the page in Arabic and in English: the notice reads Arabic (the unreadable letters of 2.8.0 were in this notice) and no text of the page is UTF-8 read as Latin-1.
- App: the faint coin (wealth, charge) or diamond (charm) behind the level card is one shade of the card now, the card moved a tenth away from its ink (black under a light ink, white under a dark one), not the picture in its own colours, so the labels over it read 4.5:1 or better on any colour the panel gives the app (a gold coin over a red card took "Level 13" to 4.43:1).

## [2.9.0] - 2026-11-04
- Fix: `GET users/level` (the bar of the gift sheet) answered `next_sender_level` 0 for every user, so the bar said "you still need 150 experience to reach level 0". It read an attribute of `User` that this feature took out of the model (`next_sender_level_info`); it answers the step the remaining experience counts to now: level 2 for a user at level 1, level 1 for a new account at level 0, and the top level itself for a user already there (the same as the level card).
- Removed what nothing reads or calls (each one was searched for in the whole server, its tests and the app before it went): the `level_data` attribute of `User` and `User::getTotalChargeLevel()`; the relations `vipImage`, `totalSenderLevels` and `totalReceiverLevels` of `User`; `LevelTierCatalog::expFor()` and the constant `TYPE_BY_KIND` of that contract (`find()` answers the exp); `whereIn`, `select`, `count` and `find` of the tier collection builder (`where`, the order methods, `limit`, `first` and `get` stay: the level reader and a test helper of the inventory feature call them); `LevelCurveService::TYPES`; the cache keys `level_tiers_data` and `level_tiers_by_type` (nobody ever stored anything under them, so clearing them did nothing); `BadgesRequest`; `exp_receiver` of `GET users/level` and of the level part of my data (the app does not read it).
- `GET levels/badges` no longer asks for `type`: it never used it (the answer holds every ladder), so a request without it, or with a number outside 1 to 5, gets the list instead of a validation error. The app still sends `?type=` and is not affected.
- The migration `remove_created_by_and_updated_by_from_level_tiers` drops the columns `level_tiers.created_by` and `level_tiers.updated_by` (added in 2025, never filled or read). The id and the values of the rows that hold one are saved to `storage/app/backups/level-tiers-created-by-updated-by-<date>.json` first (a file that cannot be written stops the migration before any column goes), and `down` puts the columns back with them.
- Cleaned: commented-out code of the level card and of three panel pages, five imports nothing used, four panel texts nothing shows (`uploadReel`, `uploadMoment`, "Configure experience, charge and work-related settings" and "Save conversion rates") and four app texts that the features which use them carry themselves ("Coin", "Next Level", "Top 1", "Earned").

## [2.8.0] - 2026-11-04
- Fix: twenty Arabic texts of the panel dictionary (`Resources/lang/ar.json`: the XP sources table, the recalculation status, "Add XP", the admin grants) were saved as UTF-8 that had been read as Latin-1 and encoded again, so the panel showed unreadable letters; they are the Arabic itself now ("الخبرة", "مصادر الخبرة", "إعادة الحساب خلصت"...), and a test fails on any such text in the language and text files of the feature.
- Fix: the level-up message is sent again. When the gifts moved their exp to the one door `levels.award_exp` nobody said `users.level_up` any more, so the push and the official message "you reached level N" never went out. The door says it once per award that moved the level up, after the award committed (a send that rolls back tells nobody); the recalculation of a ladder does not. The texts say "wealth level" and "charm level" like the rest of the feature ("مستوى الثراء", "مستوى الجاذبية") instead of "sender level" and "receiver level".
- Fix: the migration `start_both_ladders_at_level_zero` can be run again after it was cut off. It moved the ladder first and the users after, so a run stopped in between (a deploy, a lock wait) left a ladder already at 500 and users still at level 1 with less experience, and the next run saw nothing to move and finished nobody. The users are now finished from the file the move was saved in, for every row still at the step the migration set (not for a step the admin changed since); each batch is its own transaction that is tried three times on a deadlock and checks the user again where it writes (somebody who passed the step a moment ago stays at level 1). Tests cover the cut-off run, that race, the charm offset, a charm ladder after an untouched wealth one, and the three guards and the file choice of `down`.

## [2.7.0] - 2026-11-04
- The first level of the wealth and charm ladders is 0 with zero experience: a user with no experience is level 0 on both (the owner: "anyone who enters the app is zero on these two levels"). The shipped wealth ladder starts its level 1 at 500 experience like the charm one (it was 0), and the migration `start_both_ladders_at_level_zero` moves a ladder whose level 1 is still at 0 up to 500 (or one below the next level) and takes the users who sit at level 1 with less experience down to 0. A ladder whose level 1 is already above zero is not touched; `down` puts the moved steps back from the file saved before. Running it on a client server lowers those users' level: roll it out on purpose.
- App texts: the levels page follows the light and the dark look and its cards are the accent of the app (app side). The tab and card names are this feature's own keys with the level inside the text (`Wealth level {level}` -> "مستوى الثراء {level}"), "الثراء" is one word everywhere, "الخبرة للمستوى التالي" has no colon, and the dead keys of the old page are out of the Arabic file.

## [2.6.3] - 2026-11-04
- App: the profile menu row of the classic card is named "Level" (it was "My level"); the Arabic "My level" line is gone (the existing "Level" line carries it).

## [2.6.2] - 2026-11-03
- Fix: The migrations inventory (`Database/migrations.inventory.json`) is regenerated after the build 9 merge; no behaviour change.

## [2.6.1] - 2026-11-03
- Fix: installing the feature no longer fails on the new ladder seeder while the switch is still closed (it cleared the ladder caches through a catalogue that is only bound once the feature is open); the install test now proves the two ladders (100 and 150 levels, each with its picture) come out of a real install.

## [2.6.0] - 2026-11-03
- Installing the feature makes the two ladders of Meow Live when they are empty: 100 receiver levels and 150 sender levels, each with the exp Meow Live has for it (`Resources/badges/ladders.json`) and its picture. A ladder that has any level is not touched at all (its exp, its pictures and its blank pictures stay as the admin left them), so the seeder no longer fills blank pictures of existing levels.

## [2.5.0] - 2026-11-03
- The level badges of Meow Live ship with the feature: 100 receiver and 150 sender pictures, one per level, the same pictures in the same order (`Resources/badges/<receiver|sender>/lv-NNN.png`). They are put on the media disk at `files/levels/<receiver|sender>/lv-NNN.png` (the path Meow Live already uses) when the feature is installed, a file that is already there is never written again, and every level the ladder generator or `levels:seed-ladders` creates gets its picture (a level past 100 or 150 stays blank for the admin). The seeder gives a default to a receiver or sender level that has no picture and touches no other. The admin still changes any badge from the level list.

## [2.4.0] - 2026-11-03
- App: the level pages are `AppScaffold(fixedDark)` and read the fixed dark roles (`AppRole.fixedDark*`) instead of a private palette (only the two card accents and the gold stay in the feature); the progress bar keeps the height and background the caller sends; the percent circles use the kit progress with their own line width and track.

## [2.3.0] - 2026-11-03
- App: the level screens use the kit: progress bars (`AppProgress`), the caption text style and a border role replace the `percent_indicator` package, a hand-made text style and a raw grey; the package is no longer a dependency of the feature. Tests cover a failed request (the screen leaves loading), a saved session with old level data (the page asks again) and the shape of the wealth and charm progress against the API.

## [2.2.0] - 2026-11-03
- Granting exp to a user from the panel has its own permission, `levels.add-exp` (it is no longer the level-switch grant of the users screen), logs which admin gave how much to which user, and gives once per form: a double click or a repeated submit of the same form gives nothing the second time.

## [2.1.0] - 2026-11-02
- The experience multiplier is per source only: the global sender and received multipliers (`exp_sender_percentage`, `exp_received_percentage`) are gone from the settings, the level card and the level calculation, and the `send_world_chat` setting is removed with them (a migration saves the three rows to a backup file first; `down` puts them back).
- The level reader and the level badges of lists read the experience stored on the user (the one `levels.award_exp` writes); they no longer ask a gift ledger, so a server without gifts shows the right badges.
- Bulk creation of levels with images: one panel page takes many pictures at once, each to its own level by the number in the file name or by the order of the files, and can create the missing levels with the exp of a curve. New command `levels:seed-ladders` fills the wealth and charm ladders with the recommended curve (100 levels, 1000 exp for the first, 12% harder each level) on request.
- Fixes: the coin and medal rewards of a level-up ran into a broken call name; a source with a fixed exp now gives it even when the caller sends 0; the same key for two different users gives each his exp; the ladder recalculation locks each user row; the admin exp grant key carries the admin id.

## [2.0.0] - 2026-11-02
- Breaking: exp is given through one feature call, `levels.award_exp(userId, wealth|charm, source, amount, key)`; the same key gives nothing twice. The LevelExp port, ExpSources/ExpSource, the `level_exp` payload key and the old buy/purchase/reel/world-chat exp functions are gone (world chat was removed from the product).
- Features declare their exp sources with `ExpSourceCatalog::register` (slot `levels.exp_sources`); the Work Settings tab lists them with on/off, a multiplier, a fixed exp per action and a daily limit per user. Two sources of its own: an admin grant of exp, from the user form and from the portal profile.
- A level is always the one of the user's exp and the ladder as it is now. When an admin edits a level, deletes one or applies a curve, a queued job sets every user's level again in chunks, up or down; the status shows on the levels pages and the reward of a level is still given once.
- No dependency on the wallet or the gifts: `requires` is the base users; coin rewards go through `wallet.credit_coins` and medal rewards through `medals.grant`, skipped when those features are not installed. Two new tables, `f_levels__exp_awards` and `f_levels__exp_source_settings`.
- `GET users/level` no longer carries dead code; it answers the same keys.

## [1.3.2] - 2026-10-30
- Tests only: the panel test reads the gift ledger through its feature calls, and the Arabic words of two keys match the base wording.

## [1.3.1] - 2026-10-30
- The level reader asks the gift ledger by name (`gift_ledger.sent_total`, `gift_ledger.received_total`) instead of naming the gifts feature; without the gifts feature the totals are zero. Tests that read other features (gifts, VIP, voice rooms, payment gateways) skip when those are not installed.

## [1.3.0] - 2026-10-30
- The levels app fills the profile's `profile.tiers` place (the two plates next to the name) from its own code; it no longer ships the shared `user_tiers` component, and its words are served from this module (`Resources/i18n/app/ar.json`).
- Feature name and description in English and Arabic; the three dropped tables (vips, user_level_logs, earned_diamonds) are listed as grandfathered; the two level events are declared in `slots.events`.
- The room-level rewards screen opens the winner's rewards as a page (a link) instead of a modal built by injected JavaScript; two screens no longer inject JS/CSS from PHP. Panel words follow the glossary (control-panel user, ID).

## [1.2.52] - 2026-10-30
- Panel preview removed: tests follow it (no is_preview fixtures, no preview-surface tests)

## [1.2.51] - 2026-10-30
- Panel accounts have no username: the tests sign in and post an e-mail

## [1.2.50] - 2026-10-29
- Base clean-up round 9: animation formats moved to animated_media, guarded-key registry renamed, ledger settlement slots moved to wallet, dead base code removed

## [1.2.49] - 2026-10-29
- Base clean-up round 7: wording, helpers and wire keys the base owned, moved into the features

## [1.2.48] - 2026-10-28
- Laravel 13: the User/Room scope withoutAppends is now withoutProfileAppends (Eloquent Model gained its own withoutAppends); no behaviour change

## [1.2.47] - 2026-10-28
- Base-clean round 6: base menu cut, dev routes and test names removed, feature-owned code (UserFollowed, DeveloperSettings, countries, map assets, chat switch, is_mic) moved in

## [1.2.46] - 2026-10-28
- Base-clean: feature texts moved out of the base language files, small provider registrations

## [1.2.45] - 2026-10-27
- Base-clean round 5: schema baseline, replays, converge migrations, install fixes

## [1.2.44] - 2026-10-27
- Base-clean round 3: lang, scheduled commands, supervisor files, test names and base-only wording follow the features

## [1.2.43] - 2026-10-27
- Base-clean final pass: feature code and words that lived in the base moved to the features; lang, docs and fixtures follow

## [1.2.42] - 2026-10-27
- Base-clean integration: lang groups, users columns, portal vocabulary and config seams moved into the features

## [1.2.41] - 2026-10-27
- Base clean final: public files, lang keys and helpers of the feature moved here from the base (no behaviour change).

## [1.2.40] - 2026-10-27
- Base clean final merge: the feature calls, slots and moved classes of the base clean-up waves (no behaviour change).

## [1.2.39] - 2026-10-27
- The LevelExp port moved in from the base (no behaviour change).
- Reads the base-clean ports from their owning features (new namespaces, optional link declared, inert stand-ins from the owner's Ports::fallbacks()); no behaviour change.
- Base clean: declares its protected settings keys (MoneyKeyGuardService::protect), owns the transfer floor, target rate key and withdrawal rate it used to read from Common; places region and country senders of official messages; room members scope
- User hub cleanup 10-27: macros, statistics, rooms tab and list slots moved to their features; call sites and tests follow
- The levels answer of the user (gift and room level) and the level relations of the user screens moved here from the base.
- Owns the ladders catalogue (LevelTierCatalog, LevelTierData, NextLevel, NullLevelTierCatalog), answers levels.tier_image and the levelForExp kind of levels.card, and owns the next sender level helper.

## [1.2.35] - 2026-10-27
- Tests and notes follow the charged-total writer moving to the wallet.

## [1.2.34] - 2026-10-27
- The rewards modal title is interpolated as {$modalTitle} (the ${var} form is deprecated and printed a notice on every panel boot of the page).

## [1.2.33] - 2026-10-27
- The level card, the level-up message, the target message, the VIP grant message, the room-boom prize step and the UserCommon forwarders moved to their owners (no behaviour change)

## [1.2.32] - 2026-10-27
- Tests name the classes at their new homes.

## [1.2.31] - 2026-10-27
- The sender and receiver level pictures of the portal user profile are profile.row slots from here.

## [1.2.30] - 2026-10-27
- The VIP card is asked as FeatureCalls vip.card (no behaviour change)

## [1.2.29] - 2026-10-27
- VIP card questions via MembershipCard; DayCount/PackDuration/VipDuration split; messages of this feature moved out of the base CustomNotification (no behaviour change)

## [1.2.28] - 2026-10-27
- The level blocks of the user answers, the user-levels and users/level endpoints and their controller moved in from the base.

## [1.2.27] - 2026-10-27
- The sender/received total levels (reading, assigning, appended to the user array), their casts and the charge ladder step lookup are registered from here; User.php no longer defines them.

## [1.2.26] - 2026-10-27
- level_data and the diamonds behind the sender / received levels of a user row are registered from here; User.php no longer defines them.

## [1.2.25] - 2026-10-27
- The sender and received levels of the shared user form are drawn from here (users.form_field), moved from the base's form.

## [1.2.24] - 2026-10-27
- Tests moved in from tests/; two unused test imports removed (namespaces and paths only).

## [1.2.23] - 2026-10-30
- The feature's tests moved from tests/ into Modules/Levels/Tests (file names and test names identical; only the namespace and paths changed).

## [1.2.22] - 2026-10-27
- The Hindi, Indonesian, Turkish and Urdu language files and texts were removed; the base ships Arabic and English only.

## [1.2.21] - 2026-10-27
- Its users columns now live in its own Database/users-columns.json.

## [1.2.20] - 2026-10-27
- Users balances renamed with no alias: users.di is users.coin_balance, users.coins is users.diamond_balance.

## [1.2.19] - 2026-10-30
- Reads the wallet's classes from their new home (Wallet module) and keeps its tests in its own Tests folder: same code, new namespaces.

## [1.2.18] - 2026-10-30
- Tests moved from tests/ (names identical); one test skips its own file when it scans Modules.
Every released version of this module, newest first. The date is the day the version was released; the notes are what a buyer reads.

## [1.2.17] - 2026-10-27
- Merge of parallel releases of this feature; the notes below are kept as written.

## [1.2.16] - 2026-10-26
- The admin screens, registrations and commands of this feature follow the panel kit and the nav_tab / observer / command moves (re-signed after the uid rename).

## [1.2.15] - 2026-10-27
- The public number of a user is uid (users.uuid renamed by the rollout migration 2026_10_28_000000); names, keys and texts that said uuid follow; no other change.

## [1.2.14] - 2026-10-26
- Its own texts (Arabic and English) now live in this feature's lang files instead of the base's.

## [1.2.13] - 2026-10-27
- The clean-up of level_tiers rows that point at a file that never existed (img = 1.png) is this feature's seeder now (LevelTierAssetFixSeeder, in slots.data.seeders), no longer a part of the base's CatalogAssetFixSeeder.

## [1.2.12] - 2026-10-27
- The supervisor program(s) of its queue(s) are this feature's: Modules/Levels/deploy/supervisor/jobs/ and workers/ (the same flags as the base file they came from), gathered by docker/collect-module-supervisor.php when the module is enabled; the base's supervisor files no longer name them.
- More readers of the user's picture (nullsafe chains) ask the avatar place (App\Support\Avatar::of).

## [1.2.11] - 2026-10-25
- The level screens say user.levels_viewed when a user opens them and this feature corrects the stale ladder when it hears it (the base no longer asks the LevelExp contract).

## [1.2.10] - 2026-10-26
- The texts only this feature uses live in its own language files (moved from the base language files, wording unchanged).

## [1.2.9] - 2026-10-25
- Its tests moved into the module (Modules/Levels/Tests) from the base's tests/ folder; same tests, no code change.

## [1.2.8] - 2026-10-26
- Re-signed after the base batches were merged together (the moved views, tests and places of this release); no behaviour change of its own.

## [1.2.7] - 2026-10-25
- Answers levels.list_badges (the level badges of the people on a list) with the code that used to be the base's ProfileRelationsService (moved as it was: ListLevelBadges); same behaviour.

## [1.2.6] - 2026-10-25
- The grouped level tiers are registered as a UserPayload part under the base's own name.

## [1.2.5] - 2026-10-23
- Its replay wrappers load the replay helper from database/migrations/support/ by path (it ships with the migrations; a migration names no app code).

## [1.2.4] - 2026-10-23
- The translation keys only this feature's code uses moved from the base's resources/lang/<code>.json into this module's Resources/lang/<code>.json (same texts, every language): the translator reads them while the feature is enabled, and a base installed alone carries none of them.

## [1.2.3] - 2026-10-23
- Replays, on this feature's tables only, the base migrations of after its first create that touched those tables on a build with every module on (index fixes, user id widenings, double-to-decimal/bigint conversions, dead schema drops): a feature installed later on a base installed alone gets the same schema. A no-op on every server that already had the feature and on a build with every module on.

## [1.2.2] - 2026-10-23
- Requires `wallet@^1`: the coin ledger (`user_coin_logs`, the company wallets, the credit/debit services) is the wallet feature's since 2026-10-23 (owner decision: the wallet is not the base); a base installed alone has no ledger.
- The permission `level-switch-users` is declared by this feature (`panel_permissions`) instead of being seeded by the base.

## [1.2.1] - 2026-10-23
- The Work Settings tab no longer declares a sidebar-button flag (the settings page shows every feature tab in its tab strip). Behaviour is unchanged.

## [1.2.0] - 2026-10-22
- The Level List tab bar view (admin/tabs) moved into the module (levels::admin.tabs), and the permissions of the Fast orders level editor (browse-edit-level, edit-edit-level) and of the room level ladder page (room-vip: browse, create, delete, edit, show) are declared in feature.json instead of the base. Behaviour is unchanged.
- The Work Settings tab of the settings page (the XP rates and the level-curve generator) is the feature's own: its view, its save actions (level-exp-rates, level-curve-preview, level-curve-apply) and its words are in the module, and the tab is registered through the settings.section slot. The VIP switches keep their own save (ovip-config).

## [1.1.0] - 2026-10-21
- Files of this module were changed by another feature's clean-r3 patch (a dashboard card, a port rename); re-signed. Behaviour is unchanged.
- The levels panel is the feature's own: the Level List, CP Levels and Level Change History pages, the level-interval reward pages, the "Levels" menu section (with its Work Settings link) and the level permissions (level, level-user-history, level-interval, reward-level-interval, room-level-history) are declared in feature.json and planted on install. Closing the module hides them.
- The level reader asks the gift ledger port for the sent and received totals instead of naming the gifts feature: without gifts the levels read as 0.
- Removed what nothing called: the tables user_level_logs (written on every level read) and earned_diamonds (one row per exp action), neither ever read (rows are copied to *_backup_20261021 first; the exp itself, users.total_diamond_send, is unchanged), the vips-receiver and vips-room pages, GET api/levels-ranges with its service and repository, and the unused repository methods, and the receiver service copy of addDiamond/uploadMoment (a += then save() on the exp counter, no caller).

## [1.0.0] - 2026-10-19
- First release as a module of its own: the wealth, charm and charge level ladders, level-up rewards paid once per level, and the room level ladder's panel screens.
