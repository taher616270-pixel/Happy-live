# Changelog: voice_rooms

## [1.5.251] - 2026-12-20

### Update notes
- Needs base 1.1.4 or newer. New app build: yes. Migrations: none.
- When the owner of an audio room opens it, his followers get a push notification, at most once an hour for each room. Nobody is told of a hidden room or of an owner who entered as a hidden person.
- The text and the switch are on the notification templates page of the panel ("voice_rooms.owner_opened"). A user can turn it off in his notification settings, and it does not reach somebody who turned off "News from people you follow".
- In the app: a tap on the notification opens the room. A room locked with a password asks for it, from the notification and from a shared link. An app built before this version shows the notification, and a tap on it only opens the app.
- In the app: the header of a page opened over a room, a chat for example, no longer covers the clock of the phone.

### For developers
- Added: the event `voice_rooms.owner_opened` (`slots.notification_types`, type `voice_rooms_owner_opened`), sent by the job `TellFollowersRoomIsOpen` from `enterRoom`. One job reads 500 followers and queues the next 500 after itself on `notification_heavy`.
- Added: `rooms.owner_opened_quiet_minutes` (`ROOMS_OWNER_OPENED_QUIET_MINUTES`, 60; 15 at least).
- Added: `EnterRoomErrorMessageState.needsPassword` and `RoomStateManager.askRoomPassword`.
- Fixed: `RoomShellLayer` took the padding of the system bars away from every screen while an audio room was open. The room screen does that for itself.

## [1.5.250] - 2026-12-19

### Update notes
- Needs base 1.1.4 or newer. New app build: no. Migrations: none.
- Better protection for rooms locked with a password.

### For developers
- Changed: an app reads whether a room is locked from `password_status`.

## [1.5.249] - 2026-12-15

### Update notes
- Needs base 1.1.4 or newer. New app build: yes. Migrations: none.
- The server no longer writes an error line to its log about the engine's app key.
- The rooms stopped offering that key to the answer the app reads when it opens; the base refused it already, so the apps get the same answer as before.
- In the app: another feature can bring a mode of the room. The owner or an admin starts it from the mode cards; it uses the seats after the owner's and shows its own space under them, and the room's seat layout stays as it is.
- Another feature can ask the server who sits on the mic seats of a room, who is inside it, and who manages it.

### For developers
- Removed: the `utd_stream_app_key` registration, flat and under `voice_rooms`, in `VoiceRoomsServiceProvider`. The base refuses a key of that name in the public answer (`VersionPayload::isSecretName`). Test: `StreamSecretIsNotShippedToClientsTest`.
- Added: `Modules\VoiceRooms\Ports\RoomSeats` (`seated`, `isInRoom`, `isManager`), answered by `RoomSeatsAnswer`: the seats from the rooms' seat source and one read of the users; a closed room (`room_status` 2) answers nothing. Test: `RoomSeatsForOtherFeaturesTest`.
- Added: `roomSeatChangeListeners` (`room.scene.seat_change`) and `roomOutgoingMessageListeners` (`room.scene.outgoing_message`) in `room_scene.dart`. Test: `room_seat_change_and_outgoing_message_listeners_test`.
- Added: `roomSceneModes` (`room.scene.mode`): while one runs, a layout with its own container draws seat 0, the mode's seats 1 to N and its view, then the other seats. Test: `room_scene_mode_test`.
- Changed: the room tests name the people they draw `Guest 1`, `Guest 2` and so on, and a stale `TEMP` comment left `room_controller.dart`.

## [1.5.247] - 2026-12-15

### Update notes
- Needs base 1.1.4 or newer. New app build: yes. Migrations: none.
- In the app: in the rooms of 20, 30 and 40 seats the charisma number is inside the picture of its level, as in every other room. It used to stand beside a very small picture. Long names in the rooms of 40 no longer touch.
- In the app: when the charisma of a room is closed and opened again, or reset, the seats start from 0. They used to keep the old numbers until the next gift.
- Somebody who enters a room, for the first time or again, sees the charisma number of every seat at once. The numbers of the guests used to read 0 until the next gift. Both the server and the app must be updated.
- The ninth seat of the cinema room can be taken. The room shows 9 seats, and a guest who chose the last one was refused.

### For developers
- Removed: `CharismaBadge.diamond`. `RoomSeatContext.levelWidth` takes its place: the width a narrow seat has for the level picture. A seat that sets it writes the total short from 10,000 (12.5K). Test: `star_seat_count_in_level_picture_test`.
- Deprecated: `RoomSeatContext.diamond`. The rooms no longer set it, so it is false. It stays so that an app built with an older charisma addon still compiles, and it will be removed in a later version.
- Fixed: `InitCharismaEvent` empties the totals; `copyWith(data: null)` kept them. Test: `charisma_starts_again_from_zero_test`.
- Added: the answer of a room's entrance carries `receiver_charisma_totals`, `{userId: total}` as the gift frame does: an empty object when nobody received or the charisma is closed.
- Added: one read of the store gives the entrance at most 200 people. In a room with more, the seated come first (`RoomSeats::occupants`), then the highest.
- Added: the app draws `receiver_charisma_totals` when it is there, so it works with a server that does not send it. `microphones[].charisma_total` stays for older apps; it knows only a guest with a row in `room_microphones`.
- Added: tests for the entrance totals in every mode: `TheCounterIsWrittenInARealRedisTest` and `a_guest_who_comes_back_sees_the_totals_test`.
- Removed: `RoomModeService::MAX_GUEST_MIC_POSITION`. `maxGuestMicPosition()` is the mode's `seats` less one, so only the cinema changes (7 to 8).
- Added: one table of the modes and their seats on both sides: `EveryModeHasOneNumberOfSeatsTest` and `every_mode_has_one_number_of_seats_test`.

## [1.5.246] - 2026-12-14

### Update notes
- The charisma counter under a seat counts again. In 1.5.245 it stayed at 0: gifts, coins and levels were counted as they should, only this counter was not written. It starts from 0 and counts from the moment you update.
- The charisma levels page that went out of the panel menu after somebody tried to install the old charisma add-on comes back by itself within the hour. The charisma is part of the rooms: do not install the old add-on.
- Choosing a store item or a VIP level as a room level reward opens its list for the full administrator. It was refused when no other reward screen was installed. An admin with limited permissions still cannot open the two lists; a later base update opens them for him.
- In the app: a room sent to a friend in the chat shows as a card with its picture and name, and a tap enters it. It used to be a picture with unreadable words under it. When the followed rooms, the new rooms or the list of countries cannot be loaded, the user is told so and has a "Try again" button.
- The room categories that come ready made (General and Party) no longer come back with every update after you delete them or change their English name.
- Two commands that tried the rooms out with test users are out of the rooms: `sim:engine` and `sim:activity`. They ran only when somebody typed them on the server. If you started one of them yourself, stop it before you update.

### For developers
- `CharismaRegistrar::register()` set the whole of `Config/redis.php` under `database.redis.fairluck`, so the connection was one level too deep and had no host. It sets the connection itself now; one that is already there is kept. Test: `TheCounterIsWrittenInARealRedisTest` writes, reads and resets the counter in a real Redis.
- The form of a room level reward is registered as a `reward.screen`, so the store and the VIP offer it their pickers.
- App: `HomeRoomsEmpty` (the failure or the "no rooms" panel, both pullable) stands in the rooms tabs of the home looks, and `CountriesWait` (8 seconds, then the failure and a retry) in the two country sheets. Test: `home_lists_say_a_failure_test`.
- App: `roomSharedItemOpener` (`chat.shared_item`) gives the chat its `card`. The chat draws a share only with the card of the feature that owns it. A broadcast that live 1.0.127 and older sent as a room is told by its cover (`streams/`) and opens nothing. Test: `shared_room_card_test`.
- The rooms register `room` in `chat.message_types` with its share wire, so the chat's push and previews read it. Test: `SharedRoomInChatTest`.
- `DefaultRoomCategorySeeder` runs with every update of a server and now writes only into an empty `room_categories`. Test: `DefaultRoomCategoriesStayDeletedTest`.
- `sim:engine` and `sim:activity` are removed. A server that ran one of them can delete `storage/sim` and `storage/logs/sim`, and the access tokens named `sim`. `NoTryOutCommandShipsTest` checks the names of every command the rooms register.
- `CharismaPanelRecords::takeBack()` runs hourly: while the old add-on is not on, its records in `feature_panel_rows` become the rooms'. The upgrade task of 1.5.245 uses the same class.
- The rooms list the room target's `RoomTarget` in `HandleActionRegistry` after every provider has booted and only when nobody listed it; every other class they list is their own. Test: `RoomsShareTheRoomTargetClassTest`.
- `CHANGELOG.amendments.json` declares the entries of released versions whose wording changed.

## [1.5.245] - 2026-12-13

### ملاحظات التحديث / Update notes
- حدّث الأساس لـ1.1.4 أو أحدث الأول، وبعده الغرف. على أساس أقدم التحديث بيترفض ومابيغيّرش حاجة.
- الكاريزما والرسالة المميزة بقوا جزء من الغرف نفسها. لو عندك الإضافتين القدام، التحديث بيقفلهم لوحده، وكل حاجة بتفضل زي ما هي: المستويات والسعر والفتح والقفل. وشيلهم من التطبيق قبل ما تبنيه.
- الرسالة المميزة اللي تتبعت من غرفة عليها باسورد أو مخفية بتظهر جوه الغرفة بس. ولو النت قطع قبل ما الرد يوصل وبعتّها تاني، مابتتخصمش مرتين.
- مكافآت مستوى الغرفة رجعت: صاحب الغرفة بياخد مكافأة كل فترة مرة واحدة، وشاشاتها بقت في قايمة الغرف في لوحة التحكم. وبعد التحديث أعد تشغيل حاوية المهام علشان المكافآت تتصرف: docker compose restart appgo-jobs.
- بانر الهدايا وبانر الدخول بيظهروا دايمًا للمستخدم اللي ماقفلهمش من إعداداته، ومعاهم تحسينات استقرار في الغرف ولوحة التحكم.
- Update the base to 1.1.4 or newer first, then the rooms. On an older base the update is refused and changes nothing.
- The charisma and the special message are now part of the rooms. If you have the two old add-ons, the update switches them off by itself and everything stays as it is: the levels, the price, what is open and what is closed. Take them out of the app before you build it.
- A special message sent from a room with a password or a hidden room shows inside that room only. If the connection drops before the answer comes and you send it again, it is not charged twice.
- The room level rewards are back: a room owner gets the reward of each interval once, and their screens are in the Rooms menu of the panel. After the update restart the jobs container so the rewards are paid: docker compose restart appgo-jobs.
- The gift banner and the entrance banner always show to a user who never switched them off, with stability improvements in the rooms and the panel.

### للمطوّرين / For developers
- A first install of the rooms alone plants the setting `charisma_badge` (`1`), so the charisma levels page and `GET charisma-levels` are open from the start. The default was declared in the boot, which the installer does not reach. A value a server already has is not changed. Test: `AFreshInstallOpensTheCharismaTest`.
- Admin: the form of a room level reward opens when none of the features that give a prize with a duration (store item, VIP, medal) is installed.
- **Requires base 1.1.4 or newer:** `base:stream_engine@1` is in `requires`. The parts the rooms and the live rooms share are in the base from that version on, and so is the rule that a switch two features carry stays with the one that stays. On an older base, `feature:upgrade` and `feature:install` refuse 1.5.245 with a clear sentence before planting anything: update the base to 1.1.4 first.
- **يتطلب أساس 1.1.4 أو أحدث:** `base:stream_engine@1` في `requires`. الأجزاء المشتركة بين الغرف والبث بقت في الأساس من النسخة دي، ومعاها قاعدة إن السويتش اللي شايلاه ميزتين بيفضل مع اللي فاضلة. وعلى أساس أقدم، `feature:upgrade` و`feature:install` بيرفضوا 1.5.245 بجملة واضحة قبل ما يزرعوا أي حاجة: حدّث الأساس لـ1.1.4 الأول.
- App: `components/utd_stream/close_effect_model.dart` is the copy of gifts 1.3.16 (a switch the answer does not carry reads as on): the older copy here was laid over it in the app of a customer who has both.
- The special message accepts an optional `Idempotency-Key` header (the app keeps one per message until the server takes it): the same key for the same room and text is charged and sent once. Security and stability improvements in the special message.
- الرسالة المميزة بتقبل هيدر `Idempotency-Key` اختياري (التطبيق بيثبّت مفتاح الرسالة لحد ما السيرفر يقبلها): نفس المفتاح لنفس الغرفة والنص بيتخصم ويتبعت مرة واحدة. تحسينات أمان واستقرار في الرسالة المميزة.
- The charisma is a setting of the rooms, not an add-on: the charisma add-on's code moved into the rooms, server (`Charisma/`: the toggle, the levels and the reset routes with the same uris and middleware, the panel screen `charisma-levels` with its five permissions, the gift listener and the per-room totals on Redis) and app (`features/room/charisma/`). Same table `charisma_levels`, same columns `rooms.charizma_status` and `charizma_timestamp`, same switch row `app_features.charizma` (now a legacy switch of the rooms), same Redis keys: nothing on a server moves. Four of the add-on's migrations come with it byte for byte under the same names (a server where the add-on ran them never runs them again; each creates only what is missing), and `2026_12_12_100000` records the levels menu row and permissions that already exist as the rooms' own. The upgrade switches the old module `Modules/Charizma` off itself (`SwitchOffTheAddonsTheRoomsTookIn`, once); until then the rooms register none of it, so a gift is credited once. Tests: `CharismaIsASettingOfTheRoomsTest`, `CharismaStatusToggleTest`, `TheOldAddonsAreSwitchedOffByTheUpgradeTest` and the moved charisma tests.
- The special message is a part of the rooms, not an add-on (the broadcast keeps its own): the paid route `POST api/special-message` (same uri, middleware and refusals: 400 for a bad room, 407 for a balance below the price, 403 while its switch is closed: the base's `appFeatureEnable`), the charge through the wallet's `CoinDebit` before the broadcast in one transaction, the price `configs.special_message_coin` (default 50, 0 is free) and its place in the enter-room answer moved into the rooms (`SpecialMessage/`, app `features/room/special_message/`). Same switch row `app_features.special_message` (a legacy switch of the rooms now), same price row, same migration names. Delivery: it flies in every room, every broadcast and every other screen through the app-wide public Pusher channel (`ticker`), and the engine carries no copy any more; the message of a room with a password or a room its owner hides never leaves it: no ticker at all, it comes on that room's own frame (`SendRoomDataJob`, type `specialMessage`, from the server only) to the people inside it. The sender's public name and picture travel with it (`messageContent.sender`), so the apps that get it do not each ask the server who sent it (an app on an older server still asks). The upgrade switches the old module `Modules/SpecialMessage` off itself (the same task); until then the rooms register none of it. Tests: `SpecialMessageIsPartOfTheRoomsTest`, `SpecialMessageRaceTest` (two real processes, a balance for one: one sent, one refused), and the moved charge, route, filter and enter-room price tests.
- **Upgrade, for a server that has the old charisma or special message add-on:** (1) the base must be 1.1.4 or newer; (2) `php artisan migrate --force` on an existing server ends with the sync, which runs `feature:upgrade --all --apply`, and that switches the two old modules off; run by hand, `php artisan feature:upgrade voice_rooms --apply` does the same. Nothing moves: the table, the levels, the two switches as the admin left them, the price, the menu row and its permissions stay (their records in `feature_panel_rows` become the rooms', so the page stays in the menu), and the rooms answer from the next start on; in `modules_statuses.json` `Charizma` and `SpecialMessage` become `false`, and they stay so (with them on, the old behaviour comes back); (3) no `feature:remove` is needed; (4) `feature:validate --all` run before step 2 names `charizma` ("declared by both"): step 2 is not done yet, and it is gone after it; (5) remove the two add-ons from the app before the build (the folders `features/charizma` and `features/special_message` and their lines in the features): the rooms carry the same modules, and with both the build fails. The broadcast's own copy (`special_message_live`) is not touched.
- **للعميل اللي عنده إضافة الكاريزما أو الرسالة المميزة القديمة:** الأساس لازم يبقى 1.1.4 أو أحدث. `php artisan migrate --force` على سيرفر شغال بيشغّل `feature:upgrade --all --apply` في آخره، وده بيقفل الموديولين القدام لوحده (وبإيدك: `php artisan feature:upgrade voice_rooms --apply`)، ومفيش حاجة بتتنقل: الجدول والمستويات والسويتشين زي ما الأدمن سايبهم والسعر وصف المنيو وصلاحياته بيفضلوا، والغرف بترد من التشغيلة اللي بعدها. في `modules_statuses.json` الاتنين `Charizma` و`SpecialMessage` بيبقوا `false` ويفضلوا كده، ولو رجعوا `true` السلوك القديم بيرجع. مش محتاج `feature:remove`. ولو شغّلت `feature:validate --all` قبل الخطوة دي هيذكر `charizma` ("declared by both")، وده بيروح بعدها. وشيل الإضافتين من التطبيق قبل الـbuild (فولدر `features/charizma` و`features/special_message`)، لأن الغرف فيها نفس الموديولين، ولو الاتنين موجودين الـbuild بيقع. ونسخة البث (`special_message_live`) مابتتلمسش.
- التطبيق والسيرفر: الرسالة المميزة بقت جزء من الغرف مش إضافة، بنفس الراوت والسعر والخصم. وبتطير في كل الغرف والبثوث وأي شاشة عن طريق القناة العامة، مش عن طريق المحرّك. والغرفة اللي عليها باسورد أو المخفية، رسالتها ماتطيرش برّه الغرفة خالص، وبتظهر جوه الغرفة بس.
- التطبيق والسيرفر: الكاريزما بقت إعداد جوه الغرف مش إضافة. نفس الجدول ونفس الأعمدة ونفس صف السويتش ونفس مفاتيح Redis، فمفيش بيانات بتتنقل. والتحديث بيقفل الموديول القديم لوحده، فالهدية بتتحسب مرة واحدة.
- Tests (the run with every other feature installed): `RestoreLiveFeatureTablesTest` and `RestoredTablesTheirOwnersRetiredTest` run the migrations on throwaway tables in the job's own database, under a table prefix (`Tests/Support/PlantsScratchTables`), instead of a database of their own that the test user may not create; `RoomsWorkWithoutRoomTargetAndCharizmaTest` switches the room-target add-on off through a proxy of the real module repository; `GiftLedgerRowContractTest` and `RoomGiftsFeedTheRankingTest` carry `needs:Ranking`, so that run installs ranking and runs them.
- Admin: the screens of the room level rewards come to the rooms, as the levels had them at `17913cb` (`level-intervals`, `reward_level_interval/{id}`, `winner-level-intervals`), on the rooms' tables: `room-level-intervals` (the intervals; the type the levels' shared table needed is not asked, every interval here is a room one), `room-level-interval-rewards/{interval_id}` (coins, VIP, ware, medal; the name and picture of a ware or a VIP come from the reward port) and `room-level-winners` with `room-level-winners-rewards/{user_id}/{interval_id}`, in the Rooms menu, under the rooms' keys `voice_rooms.{browse,show,create,edit,delete}-level-intervals`, `voice_rooms.{browse,show,create,edit,delete}-level-rewards` and `voice_rooms.browse-level-winners` (each action checks its key itself: the base reads a right as `<verb>-<permission_name>`, which a `voice_rooms.` key never is; until the base reads such keys, the row's delete button of the grid is drawn for the platform admin only, the resource's delete route checks the key). The coins of a reward are a whole number of at least one, on a new reward and on an edit (the levels took any number, a negative or a fraction too). Migration `2026_12_12_210000` gives every role and account that held a levels key of these screens the rooms key of the same screen and verb; the levels' keys, grants and tables are not touched, and a rerun gives nothing twice. The levels keep their own screens until they remove them.
- Admin: the rewards page of one winner (`room-level-winners-rewards/{user_id}/{interval_id}`) needs `voice_rooms.browse-level-winners`, the right of the list it is opened from; the levels' page (`winner-level-intervals-rewards`) asked for none, so any panel account could open it.
- Room level rewards: a level two intervals cover pays the narrowest of them, the oldest of equals, as the levels pick it (`RoomLevelRewardInterval::covering`; it took whichever row came first). An achievement reward is given for its `expire` days from now (`Carbon::parse` read the number of days as a date and threw).
- مكافآت مستوى الغرفة: لو فيه فترتين بيغطّوا نفس المستوى، بتتدفع الأضيق، ولو متساويين الأقدم، زي Levels. ومكافأة الإنجاز بتتدي لعدد أيامها من دلوقتي.
- Room level rewards: an interval an owner won stays taken by him when the panel changes its bounds afterwards (`RoomLevelRewardOnce::taken` reads the interval id only, no longer its min and max as they were when he won). Before, widening a won interval (5-10 to 5-12) and the room reaching 11 paid the same interval again.
- مكافآت مستوى الغرفة: الفترة اللي صاحب الغرفة كسبها بتفضل محسوبة عليه حتى لو الأدمن غيّر حدودها بعد كده، فمابتتدفعش تاني.
- Room level rewards come back, paid by the rooms (the levels dropped their listener of `rooms.level_up` that day and nobody paid since). A room reaching a level pays its owner the rewards of the room interval that covers it, once per interval: the levels' `RewardRoomLevelWinner`, `RewardWinnerLevel` (type 3), `LevelRewardOnce` and `LevelNotifier::RoomLevel` as they were at levels `17913cb`, with the same amounts, intervals and recipient (`Listeners/PayRoomLevelReward`, `Jobs/PayRoomLevelRewards` on the `room_level_rewards` queue, `Services/LevelRewards`). The coins go through `wallet.credit_coins` under the rooms' own reason `room_level` (`slots.wallet_credit_types`) with a key per (owner, interval, reward). Migration `2026_12_12_200000` makes `f_voice_rooms__level_intervals`, `__level_rewards`, `__level_winners` and brings the levels' type-3 intervals, their rewards and their winners (ids kept in `legacy_id`; the levels' tables are not touched; safe to rerun). An owner the levels already paid for an interval is not paid again, and a server still on a levels build that pays the room rewards itself is left to it.
- مكافآت مستوى الغرفة رجعت والغرف هي اللي بتدفعها: نفس المبالغ والفترات ومين بياخد زي Levels قبل 11-05، مرة واحدة لكل فترة، والـmigration بتنقل فترات الغرف ومكافآتها والفايزين من جداول Levels من غير ما تلمسها.
- Tests: `GiftFrameIsPublishedAfterCommitTest`, `RoomGiftCouplesDeadTransactionTest` and six more gift tests of the rooms (`GiftFrameCarriesTheSendKeyTest`, `GiftSendAwardsExpTest`, `GiftSendOverHttpTest`, `LuckyGiftCountsInRoomCharismaAndRankTest`, `RoomGiftWithTheCouplesOnTest`, `RoomRankSendTest`) used the gifts' test trait `Modules\Gifts\Tests\Support\RequiresFeatures`, which does not exist on gifts main, so the suite stopped on main. They use the rooms' own `Modules\VoiceRooms\Tests\Support\RequiresFeatures` (same `requireFeatures`).
- App: 13 gaps of the room screens written as raw numbers equal to a kit step (4, 8, 12, 16) now name the step (`AppSpace.xs/sm/md/lg`): the same pixels. The room feature had 35 raw gaps for a kit-guard baseline of 33, so every install of the rooms refused to sign it and no test ran, here and in every feature that installs the rooms (live). The other raw gaps are sizes off the kit's steps and stay (the baseline allows them).
- التطبيق: 13 مسافة في شاشات الغرف كانت مكتوبة بأرقام بتساوي درجة في الكِت (4 و8 و12 و16)، بقت بتستخدم الدرجة نفسها، بنفس البكسلات. ده بيرجّع الغرف تحت حد حارس الكِت، فالتركيب والتستات يشتغلوا تاني هنا وفي البث.
- Admin: the rooms grid (`/admin/rooms`) lists the rooms on a server without the levels feature. It selected the owner's `users.sender_level` and `received_level`, which only the levels feature adds, so the page showed laravel-admin's error box instead of the grid; the two columns are now selected only when the server has them.
- Tests: the rooms' own run is 100% its own behaviour. The tests that need another feature carry `needs:X` (lucky gifts, the live and room PK, moments, reels, VIP), the money tests stop writing `users.is_host` (a column of another feature that nothing here reads), the gift-combo test follows the gifts 1.3.15 rule that lucky gifts have no combo (what went is in `Tests/REMOVED.md`), and no test is skipped.
- Tests: the stream consumer check moves here from the base: `Deploy/RoomsStreamConsumerIsARegisteredCommandTest` reads `deploy/supervisor/jobs/stream-handling.conf` and holds that it runs `app:handling-room-stream-requests` and that the command is registered, and that every supervisor program of the rooms names a registered command. No skip.
- Admin: the rooms grid also asks for the owner's `senderLevel` / `receiverLevel` relations only when the user model knows them (the levels feature registers them); without it the page showed laravel-admin's error box (Call to undefined relationship [senderLevel]).
- Tests: the room gift tests that never read the exp (`RoomBagGiftIsPaidTest`, `GiftFrameIsPublishedAfterCommitTest`, `GiftFrameCarriesTheSendKeyTest`, `RoomRankSendTest`) no longer install the gifts' fake levels answer, which writes `users.total_diamond_send` (a Levels column): without Levels the send failed inside its transaction and answered "Oops". `GiftsR3MoneyGuardsTest` and `RoomBagGiftIsPaidTest` read the diamond ledger (`user_diamond_logs`, the agencies' table) only where it exists. `BansGridShowsEveryBanTest` counts the cards of the type step's own section, not the page's outer section (an empty grid draws the create drawer twice).

## [1.5.233] - 2026-12-10
- A user the engine reports gone (`participant_left`: the app killed, a crash, a dead network) no longer keeps his seat in the rooms' mirror (`room_microphones`). The in-app exit leaves through the engine and never called the server (only the app kill did), and the webhook freed the visitor row and the mic timer but not the seat, so the grid and the fallback read kept a seat the engine no longer had. The webhook now lets go of that user's seat in that voice room the way the quit-room path does, only his, and a failure is logged, not thrown (the webhook owes the engine a 200). The `seat_*` events are still the kit's. A `participant_left` that arrives late, after the same user came back on a new connection, lets go of nothing: the connection the engine last told us about at `participant_joined` (`participant.sid`, kept for a day) is the one that runs, and the end of another one is ignored. The seat is looked up by the room's own id, not by the owner's (an owner with two voice rooms lost the wrong one), and a failure is logged at error level. There is no grace step and no second question to the engine before the seat is let go: the event is the engine's own word. A user who reconnects at once takes his seat again through the kit, and the kit decides where the mirror and it differ (the rooms read the kit first, the mirror is only the fallback).
- App: entering a broadcast through the room manager no longer sends the voice room's `POST rooms/enter_room` with the broadcast's id (404 on every entry): the tap-time dispatch is skipped for a broadcast, which enters by its own call. A room whose stream type says live is a broadcast whatever the flag says.
- App: a seat name that is cut (the party seat's role mark takes part of the line) is read in the direction of the name itself, so a Latin name in the Arabic app is cut at its end («user 10…»), not at its start.

## [1.5.232] - 2026-12-10
- `animated_media` is required, not optional: the rooms' app code imports it in twelve files (entrance banner, rank page, seat avatar, the result bodies and others), so a server without it would ship an app that cannot draw. The declaration only; the move of those imports to the core's `AnimatedAsset.auto` comes after the APK.

## [1.5.231] - 2026-12-10
- Arabic for the three texts of the broadcast chip's empty list that the rooms' home draws (No live broadcast right now, When someone starts broadcasting it will appear here, Go live now): the rooms own the Arabic of every text their app draws, whether or not the broadcast feature is installed beside them.
- App: a card of the mico home's Trend grid that is a voice room (`streamType` `audio`) opens as a room (`room.enter` with the room's own json, `isLive: false`); only a stream's card opens as a stream. The grid entered every card as a stream, so a voice room on the Trend list asked the broadcast for a stream that does not exist (404 on `/live/streams/{id}/enter`). The test that held this lived in the broadcast (`live_trend_card_opens_a_voice_room_test`) and left with the grid; it lives with the rooms now (`test/features/room/mico_trend_grid_opens_a_voice_room_test.dart`).

## [1.5.230] - 2026-12-10
- App: the web_view component imports nothing of the rooms: the `open_games:room` page-host test lives in `test/features/room` and the component's fake web platform is its own test helper. The web page's one sentence 'This feature is not available yet.' has its Arabic.

## [1.5.229] - 2026-12-09
- Who sits on which seat of a room is one port, `RoomSeats`, answered from the real-time kit and from the rooms' own `rooms.microphone` column only when the engine cannot answer (the code the room-PK add-on carried inside its team split, moved here as it was). The add-on asks the port and reads no seat column of the rooms and talks to no engine; a round's seat snapshot (`mics`) is the port's `snapshot()`. The lucky gift's seat of a receiver (`GiftRooms::findWithMics`) reads the port too (the first seat a user holds, by seat order) and no longer loads the `room_microphones` table. No behaviour change.
- Arabic for the 14 texts the rooms draw in the app that the Arabic reader saw in English: Empty, Joined, Voice rooms, No voice rooms here right now, When a room opens in this country it will appear here, No countries available right now, Explore, CP, Trending, Room background, Minimize, Host, Admin, Lucky Box.
- The kit's answer of a room's seats is kept 3 seconds (the lucky gift reads the seats on every send, so a slow kit no longer waits once per send), and when the rooms column answers instead of the kit it is logged (`room seats: ...`, with the room id and the reason), never silent; a kit that did not answer is not asked again for those 3 seconds either (one wait, not one per send).
- App: the room report and the active-countries reads go through `ApiClient` (not a `DioFactory` of their own), and the unban's `remove-block` call has no empty `catch` (its failure was swallowed; the call answers a result and nothing waits on it). The rooms' words about the excluded region are neutral. The web page's one sentence 'This feature is not available yet.' has its Arabic here too, and the `open_games:room` page-host test lives with the rooms (`test/features/room`), not in the web_view component.

## [1.5.225] - 2026-12-09
- CI: `GiftSendAwardsExpTest` and `GiftSendOverHttpTest` write `users.total_diamond_send` (a Levels column) from their factories, so they carry `needs:Levels` and require it.

## [1.5.224] - 2026-12-09
- CI: the rooms declare `gifts` as an optional feature (the room gift code, its ledger, rank and outbox, runs on the gifts feature) and the CI installs it next to the rooms (`CI_EXTRA_FEATURES: gifts`), so the gift tests run on what they test. POST gifts/send is registered only while the gifts feature is installed (without it the uri is 404, not a 500 from a controller whose classes are not there).

## [1.5.218] - 2026-12-09
- Server: the same list also asked for the owner's chat relations (`chatRoomsAsUser`, `chatRoomsAsUser2`) by name; a user's room answered 500 without the chat feature. Asked only when the user model knows them.
- App: the popular list of the home drew a blank page when its request failed (the owner read it as "the feature is gone"): it now says so and offers the retry, like the other home looks.
- Server: the room lists, the caller's room and a user's room answered 500 ("Call to undefined relationship [medals] on model User") as soon as one room existed on an install without the medals feature: RoomRepository asked for the owner's medal relations by name. It now asks only for the ones the user model knows (KnownRelations). The app showed an empty Most Popular and «could not load» in More Rooms.

## [1.5.214] - 2026-12-09
- Server: the rooms work without the add-ons that are not in their requires. RoomListController no longer asks the container for the boom add-on's presenter in its constructor (every route of it was a 500 without that add-on): the presenter is looked up on use, `open_boom` is null and the owner's medals are read by the rooms themselves when it is absent. RoomEarningsRepository does not build the room-target add-on's model unless that add-on is installed (no earnings, a cut is refused with `Low Balance`). EnterRoomCollection asks the charisma store only when its class exists (a charisma total of 0 otherwise).

## [1.5.213] - 2026-12-08
- Install: 2026_11_16_130000_widen_room_amounts_to_bigint keeps its two backup creates inside `if (! Schema::hasTable(...)) { if (rows exist) { create } }` (the one-condition form was not read as a guard), and 2026_11_16_130000 and 2026_11_16_140000 (both `->change(`) and 2026_11_15_100000 (a `Schema::dropIfExists` of a table that is empty) are listed in `slots.data.legacy_migrations`, so the signed 1.5.212 install check no longer stops on them. The replay 2026_09_06_140001 asked the base for 2026_09_06_140000_backfill_room_target_lifetime_from_gift_logs, which now lives in RoomTarget and is not there on an install without it: its copy is in Database/Replays like the others, so the install no longer stops with a missing file. No behaviour change in the migrations.

## [1.5.212] - 2026-12-07
- Money: a room gift whose transaction the database ended inside the couples credit (a lost connection, a deadlock victim) fails whole. The catch around `couples.credit_sent_gift` rethrew only when `PDO::inTransaction()` said false, and after a dead connection or a real deadlock it still says true: the debit was gone with the transaction, and the send went on in autocommit, credited the receivers' diamonds, logged the gift and answered success. It now also rethrows a database error (`PDOException`, Laravel's `DeadlockException` among them) and any fault after which the transaction level dropped (the same guard as the gifts' levels award). A fault of the couples that is no database error, with the transaction alive, still never stops a paid gift. The same fix as 1.6.2 on the main line.
- Carries everything of 1.5.211 below (the three on both mico headers, the openers as panel icons, the banner as wide as the cards) and of 1.5.210 (the admin permissions dialog). 1.5.211 was never released: a server on the 1.5 line takes this version.

## [1.5.211] - 2026-12-06
- App (mico look): the header of the broadcast page (the mico home) and the header of the Audio page carry the same three, in this order after the tabs: the page's opener (the live feature's go-live camera on the broadcast page, the user's own room on the Audio page), then search, then the ranking trophy. Before, the broadcast page had search and the trophy only and the Audio page had its opener only (the 11-27/11-29 rule of one opener per page is cancelled).
- App: the two openers are panel icons drawn through the app icon (`live.home.start_live_broadcast`, the live feature's key, and `voice_rooms.home.open_room`); an upload comes out at the size of search and the trophy (before, an upload of the room button filled its whole cell, about half again bigger). With no upload the room button is a house (it was the camera picture) and the go-live button the mico camera. The panel's default picture of `voice_rooms.home.open_room` is the same house.
- App: the rooms banner of the mico pages is as wide as the grid of cards under it: the page keeps the grid's side and asks the banner strip for no margin of its own (`sideMargin` 0) and for the design proportions (`aspectRatio`, 132 high on the 390 design). It needs banners_splash 2.2.14 (the size options), taken together with this version. With 2.2.13 the strip ignores both options and keeps its own margin of 16 and its height of 132: in the mico pages the banner stays as it was (20 from the screen edge), but in the Naddy Star theme's party tab it comes 6 further in on each side (26 instead of 20), because that tab now gives it the side of its own grid (10) and not mico's (4). No server change besides the default picture.

## [1.5.210] - 2026-12-04
- App: the room admin permissions dialog keeps its Save and Cancel buttons on the screen (the list of powers is scrollable inside the space left; before, it filled the screen and pushed the buttons out, so the ticks were never saved), and its "all permissions" switch is on when every known power is ticked. Hotfix of 1.5.209 on the 1.5 line; the same change goes into 1.6.1.

## [1.5.209] - 2026-12-03
- App: the room counter is not 0 when the room is entered from a share link, second part: the entry screen takes the answer of the enter-room once. The room screen asks the same bloc for the success again while the entry screen is still leaving, and the entry screen closed the room that had just opened and pushed it again (the first room screen left the room on the server after the second had joined). No server change.

## [1.5.208] - 2026-12-03
- App: the room counter is not 0 when the room is entered from a share link (the link takes the enter-room answer once, and the same link delivered twice opens one entry screen).
- App: a seat keeps the frame after a seat change (the frame is not sent again, so the seat reads the one the device holds), and a person who wears no frame publishes `fr` "0". No server change.

## [1.5.207] - 2026-12-03
- App: a seat no longer loads a frame named "0" (a person with no frame has the value 0, and the seat asked the server for an image of that name). No server change.

## [1.5.206] - 2026-12-03
- App: a seat and a gift recipient show the person's profile picture when he has one, and the first letter only when he has none (the seat drew the letter over a picture that was there). No server change.

## [1.5.205] - 2026-12-02
- The rooms have a default background of their own: a picture that ships with the rooms (`images/room-defaults/background.webp`, purple; the dark indigo one is kept as a ready picture to upload: `images/room-ready/background_indigo.webp`), and the admin's own in Room Settings > **Room background** (upload, and "back to default"), with no store and no add-on. A room that has none of its own opens with it; it is also in the app-check (`default_room_background`), which the rooms register themselves after every provider has booted. What an admin already uploaded through the room backgrounds add-on is the same `default_room_background` row: it stays and is read as it is (no data moves).
- The rooms own the app-check key `default_room_background`, also when an older room backgrounds add-on (before 1.3.21), open or closed, registered it first: the rooms take it over after every provider has booted (`VersionPayload::takeOver`, a request to the base; a base without it leaves the key to the add-on and writes a warning, as before). The shared cache keeps only what the admin set; the address of the shipped picture is built at each read.
- The complete fix of the default background needs a base with `VersionPayload::takeOver` (base 1.1.2): the rooms take the app-check key over from an older room backgrounds add-on with it. On an older base the rooms keep the old behaviour (they leave the key to the add-on and write a warning in the log): if the add-on 1.3.20 is installed there (closed, as on a fresh install), the cold start carries no default background and the rooms stay without one until that add-on is updated to 1.3.21 or removed (the rooms themselves still answer it in every room list and entrance). `room_backgrounds` 1.3.21 leaves the key to the rooms when they are 1.5.205 or newer and answers it itself when they are older (tested both ways).
- The empty seat has a light ring inside a dark one, so it shows on a light and on a dark room (app).

## [1.5.204] - 2026-12-02
- App: the audio room's tools sheet has a tile for the lucky box (it opens the box page with the room's id; the box shows inside the room). It is drawn only while the lucky box feature is open. No server change.

## [1.5.202] - 2026-12-02
- App: a seat is drawn only while its occupant is in the room (the seat push can be late or lost). No server change.

## [1.5.201] - 2026-12-01
- A guest who is first into a room saved in the cinema (mode 5) gets the cinema back from the stream token, not the default 9-seat layout: `RoomModeService::savedModeIds()` is the seat layouts plus the cinema while its add-on is installed, and `StreamTokenMinter::withSavedLayout` reads it (the seat count is the cinema's own). A cinema that is not installed, switched off or blocked (YouTube off) still gives the default layout; a text such as `cinema` from the client is still downgraded.

## [1.5.200] - 2026-12-01
- The in-room data channel is part of the rooms: `Modules\VoiceRooms\Support\RoomData` (sendToStream, sendToStream_2, sendToStream_4) over `rooms.push_stream_data`; the rooms' own files call it, and `room_data@^1` is no longer required. The old `room_data` feature stays installed until the add-ons that still use it move to this class.
- Dead games cleaned: `RoomHelper::gameWhoWin` / `gameWhoWinInZahr`, and the `game` key of the room, the entering-room and the now-room payloads (nothing answered `room_game.payload`: the key was an empty object or absent; the app reads it only when it is a map).
- Panel (room profile): the mode under the room name and the empty values read in Arabic (the mode name translated; an empty value shows a dash; the old modes 0 and 4 still show their seat count, 10 and 4, and a number nobody knows shows a dash).

## [1.5.199] - 2026-12-01
- Panel (Room Settings): a new Add-ons tab with one switch for Charisma and one for the special message (both are part of the rooms). Each flips the add-on's own app switch and shows only while the add-on is installed. Nothing is removed and no data is touched (`charisma_levels` stays).
- Panel (Room Modes tab): the picture of a mode uses the same styled slot and «Choose file» button as the mic pictures under it (it was a bare browser file input). The field name is the same.

## [1.5.198] - 2026-12-01
- Panel (Room Settings, Room Modes tab): the names of the modes read in Arabic in the Arabic panel (9, 12, 16, 20, 22, 30 and 40 Seats, Cinema, Date, Arab Majlis, Couples (CP)). Only the panel text changes: the stored names (`room_mode_name_*`) and the labels the API gives are untouched. A name an admin stored shows translated too when it equals a known text (the input keeps the stored value).

## [1.5.197] - 2026-12-01
- App texts (Arabic): the quick game key `Rock Paper Scissors` reads «حجر ورقة مقص» (the app key was renamed from `rps`; the Arabic was missing). The English key is its own text.
- The panel hint of the new-room days («الغرفة التي أُنشئت في آخر أيام ...») is plain standard Arabic (it read in dialect, which `RoomModulesArabicSpellingTest` rejects).

## [1.5.196] - 2026-12-01
- Code comments and the description of `rooms:sync-occupancy` name the engine only as UTD Stream. A test (`NoEngineVendorNameTest`) fails when any file or file name of the module names the engine's vendor.

## [1.5.195] - 2026-11-30
- The room country filter (`RoomReads`) leaves out the excluded regions through `App\Support\Regions\ExcludedRegions` (the one place of the server that names their codes; the owner-rule country guard) instead of literal codes. Same rows as before; the filter stays for a database that still holds an old row.
- The migration inventory records `2026_11_29_150000_give_back_the_arabic_of_the_mine_tab` (it ran unrecorded; `tools/migrations/inventory.php` reported it NEW).
- 1.5.194 was never released.

## [1.5.193] - 2026-11-29
- App texts (Arabic): the first tab of the Naddy Star theme's home reads from its own key `My rooms` («غرفي»). The key `Mine` of 1.5.185 clashed with the base key of the bottom «Me» tab («أنا»), which read «غرفي» with the feature on. A migration gives `Mine` («أنا») back on a server that imported it (a text typed in the panel is not touched).

## [1.5.192] - 2026-11-29
- App texts (Arabic): the Country tab of the Naddy Star theme's home («دولة»), its panel title «البلد الموصى به»; the chip «New rooms» now reads «غرفة جديدة».

## [1.5.191] - 2026-11-29
- The rooms declare the mic session as timed for the daily tasks (`daily_tasks.timed.up_mic`): the session is raised with its seconds, and without the declaration a mic task counted the seconds as times (a task to take the mic 3 times was done after 3 seconds) and the API answered `times`. Now the task counts minutes. Ships in the same update as daily_tasks 1.7.3. Nothing else changes.

## [1.5.190] - 2026-11-29
- `enter_room` refuses a blocked person in the language of the request (it was fixed to Arabic), so the app shows the kick with its minutes or the ban in the user's language.

## [1.5.189] - 2026-11-29
- Review fixes for kick / ban. The room token gate no longer depends on the `service` the client names: any person on the block list of an audio room (by the room's own type) is refused, with `service=streaming` too.
- `enter_room` refuses a person on the room's block list (403, `code: user_banned`, with `kick_type` and the `remaining_time` of a kick) for audio rooms; before, the check was switched off and the person was written as a visitor of the room until the token refused him. Live streams keep their own flow.
- A weaker ban never replaces a stronger one: `RoomBlacklistRepository::addBan` takes the room's row lock and keeps a permanent ban or a longer kick that stands; the kick endpoint reads and writes under the same lock, so a ban and a kick sent in the same moment cannot leave the kick on top.
- `remove-block` lifts the engine first and answers 502 (the block stays on the list, so it can be done again) when the engine did not take it; before, it said done.
- `kick_out_of_room` for a user that does not exist is refused (422) before anything is written or sent.

## [1.5.188] - 2026-11-29
- Room entry: `room_rule`, the first line of the room chat, is the admin message from the panel (Room settings, Additional settings) in the reader language; when nothing is written it is the built-in etiquette line (Arabic, English; English for the rest) instead of an empty text, and a text of spaces counts as nothing.

## [1.5.186] - 2026-11-29
- Global sheet: `GET /room-countries?with_rooms=1` answers only the countries with an open room (same meaning of open as the room list), each with `iso`, `name` (reader language, Arabic by default), `flag` and `active_rooms`, biggest first. `rooms_count` and `country_id` stay as before. One grouped statement, kept 30 seconds.
- The excluded region (`IL` / `ISR`) is never in the answer, with or without the flag. The answer without the flag is otherwise unchanged.

## [1.5.185] - 2026-11-29
- App texts: the Arabic of «Mine» (the first tab of the Naddy Star theme's home, the only text of that home that had no Arabic; «New rooms» = «غرف جديدة» was already there).

## [1.5.184] - 2026-11-29
- App texts: the Arabic of «{minutes} min left», the time a kick still has in the room's banned list (the list shows the ban or the kick with its minutes left, and the unban lifts the room's block list and the engine ban).

## [1.5.183] - 2026-11-29
- Room token gate: a person on the room's block list (a ban, or a kick whose minutes are not over) is refused a token for that audio room with 403 `user_banned`, even when the engine's own ban was never written (its call failed). The room's owner is never refused; other rooms are not touched; the token comes back when the minutes are over.
- A kick is at most 1440 minutes (the dialog's last choice): a bigger number is cut to it, in the list and in the engine, and is never turned into a ban (the old 525600-minutes signal no longer means a ban; only `type=ban` does).
- A kick of a person who already has a longer ban still takes him out of the room (remove participant), without shortening the ban in the engine.

## [1.5.182] - 2026-11-29
- Lucky gift in a room: the room-boom count of the gift is the hosts' share as the round paid it (`coins_for_receiver`, a whole number), not `(int)(total * percentage)`, which dropped a coin in about one case in twenty-five.
- Kick and ban. A kick (`kick_out_of_room`) puts the person out at once and keeps him out for N minutes: the engine gets `POST /rooms/ban` for that room with `duration = N * 60` (before, it only called "remove participant", which lets him walk back in at once). A ban (`type=ban`, and `add-block`) puts him out at once and the engine ban has no end until `remove-block` lifts it (`DELETE /rooms/ban` for that room). `add-block` now also takes him out of the room (before it only wrote the room's list). If the engine does not take the ban, the old remove-participant still puts him out, and the room's list refuses his next token.
- The minutes of a kick: what the app sends (the kick dialog's choice); a kick without a number is 5 minutes. A shorter kick never shortens a longer ban that already stands, in the room's list or in the engine.
- App texts: the Arabic of «You were kicked from this room for {minutes} minutes» and «You were banned from this room» (what the room tells the person put out).
- Kick protection (VIP 9) and ban protection (VIP 15) are unchanged and tested; the one code path for putting a person out is `Domain/Services/RoomExpulsion`.

## [1.5.181] - 2026-11-28
- Room list: the Room Rank reconcile writes zero for every open room that has no gift this month (it wrote only the rooms with gifts), and it also runs at 00:01 on day 1, so the first list request of a month, or after a flushed cache, no longer runs one `SUM(giftPrice)` over the gift ledger per room.
- The zero is written only where the room has no line yet (`Cache::add`), so a gift that lands after the reconcile read the ledger is never covered by it; a closed room is not written.

## [1.5.180] - 2026-11-27
- App texts: the Arabic of «Seat» and «Country/Region» in this feature's own app texts.

## [1.5.179] - 2026-11-27
- New rooms: the home tab «New rooms» (and the panel filter) lists the rooms created in the last N days, N from the new room setting «New rooms: days» (default 7, 1..30), instead of a fixed 3 days.
- App texts: the Arabic of the home chip «New rooms» («غرف جديدة») in this feature's own app texts.

## [1.5.178] - 2026-11-27
- The week always runs Sunday to Saturday: the rank sheet's "this week" window, and the weekly rooms and hosting figures of the dashboard (the SQL groups by `YEARWEEK(x, 0)`, which starts on Sunday, where `WEEK(x, 1)` started on Monday, and the labels are the Sunday week). `HostingHours::activeOwnersByPeriod('week')` keys are the Sunday week.

## [1.5.177] - 2026-11-27
- The rooms' tab on the App Appearance page (bottom-bar icons) is named «حفلة» / Party (was «الرئيسية / Home»). Only the shown name changes: the slot key, the nav tab and the icon the admin uploaded stay.

## [1.5.176] - 2026-11-27
- `GET room-countries?with_rooms=1` lists only the countries that have an open room (an audio room with `room_status` 1, owner still there, owner not a hidden-room VIP), each with `rooms_count` and `country_id`, biggest first (ties by id). Without `with_rooms` the answer is exactly what it was. One grouped query, no query per country. A deleted (soft) owner's country is not listed.

## [1.5.175] - 2026-11-27
- The default picture of the room bar's games icon (`voice_rooms.bar.games`) is the yellow game-pad of the Naddy Star theme (was the old 3D picture). The key stays its own, so the admin can still give the room bar a different picture.

## [1.5.174] - 2026-11-27
- Merged with the integration line (1.5.172: the «open your room» icon key) over the mode-names work (1.5.162/1.5.163: seat-mode names and the Quick Games sheet title).

## [1.5.172] - 2026-11-27
- The «open your room» icon of the home header is changed from the panel (icons page): new icon key `voice_rooms.home.open_room`, its default is the camera picture the header draws today.

## [1.5.163] - 2026-11-27
- Quick Games: the room's interactions sheet section title `voice_rooms.quick_games.title` is translated («الألعاب السريعة» / Quick Games).

## [1.5.162] - 2026-11-27
- The catalogue labels of the modes (Room Settings) are the owner's names: 9, 12, 16, 20, 22, 30 and 40 Seats, and Arab Majlis for the 8-seat mode; the Arabic of "9 Seats" (the default layout, the app text that was "Classic").

## [1.5.155] - 2026-11-26
- The market page no longer lists Quick Games as an add-on (since 1.5.120 the dice, rock-paper-scissors and lucky-number games are part of the room), and the Seat Modes line now names the Star modes (20, 30 and 40 seats) in all 12 languages. `FEATURE.md`: the real dependencies, the migration count, the nine seat-mode add-ons, the background add-on, and the stale changelog line is gone.

## [1.5.154] - 2026-11-25
- App texts: the Arabic of 'For You', 'Country', 'New' and 'Family' (the tabs of the rooms home looks) in this feature's own `Resources/i18n/app/ar.json`, where the coverage guard looks for the texts the rooms use.

## [1.5.153] - 2026-11-25
- The number under an empty or locked Star seat is a translation key (`No.{number}`, Arabic in the app texts), not a literal in the app.

## [1.5.152] - 2026-11-25
- The V-One look (a package look, `preset_only`, picked by the V-One theme) of `voice_rooms.top_bar`, `voice_rooms.comments` and `voice_rooms.bottom_bar`: the shapes of the Naqi look in the colours of the V-One palette (no screenshots of such a room exist, so it is made like an existing look). Texts in Arabic and English.

## [1.5.151] - 2026-11-25
- App text: the Arabic of 'Global' (the rooms home of the V-One look had none), in `Resources/i18n/app/ar.json`.

## [1.5.150] - 2026-11-25
- The look `mico` (a package look, `preset_only`, picked by the Mico theme) of `voice_rooms.top_bar`, `voice_rooms.comments` and `voice_rooms.bottom_bar`: dark see-through surfaces. Texts in Arabic and English.

## [1.5.149] - 2026-11-25
- The look `zujaji` (a package look, `preset_only`, picked by the Zujaji theme) of `voice_rooms.top_bar`, `voice_rooms.comments` and `voice_rooms.bottom_bar`: glass surfaces. Texts in Arabic and English.

## [1.5.148] - 2026-11-25
- The look `naqi` (a package look, `preset_only`, picked by the Naqi theme) of `voice_rooms.top_bar`, `voice_rooms.comments` and `voice_rooms.bottom_bar`. Texts in Arabic and English.

## [1.5.147] - 2026-11-25
- The look `asri` (a package look, `preset_only`, picked by the Asri theme) of `voice_rooms.top_bar` and `voice_rooms.comments`, and the new point `voice_rooms.bottom_bar` (looks `classic` = the default, and `asri`): the room's bottom bar, the third part the theme draws. Texts in Arabic and English.

## [1.5.146] - 2026-11-25
- The points `voice_rooms.top_bar` and `voice_rooms.comments` (looks `classic` = the default, and Naddy Star, a package look picked by the Naddy Star theme): the parts of the room the theme draws (the top bar, the strip of tabs and the lines of the comments), after the decision that the seats are the mode's and the bars, the comments and the gift box are the theme's. Texts in Arabic and English.

## [1.5.145] - 2026-11-25
- The point `voice_rooms.header_image` (looks `classic` = the default: the colours and gradient, `header`, `background`): whether the rooms home draws the picture that comes with the theme (uploaded in the themes page, light and dark) over its header or behind the whole page. Texts in Arabic and English.

## [1.5.144] - 2026-11-24
- The feature notes list the three Star seat-mode add-ons (`room_mode_star20`, `room_mode_star30`, `room_mode_star40`). Nothing changes in behaviour.

## [1.5.143] - 2026-11-24
- The seat mode catalogue knows modes 11 and 12, "Star 30" and "Star 40" (kit ids `star30` and `star40`, 30 and 40 seats, owned by the add-ons `room_mode_star30` and `room_mode_star40`): their entries, engine names, guest limits (29 and 39) and the 31 and 41 microphone slots the room observer lays out. The modes exist only while their add-ons are installed; nothing changes for the other modes.

## [1.5.142] - 2026-11-24
- The seat mode catalogue knows mode 10, "Star 20" (kit id `star20`, 20 seats, owned by the add-on `room_mode_star20`): its entry, its engine name, its guest limit (19) and the 21 microphone slots the room observer lays out for it. The mode exists only while its add-on is installed; nothing changes for the other modes.

## [1.5.141] - 2026-11-24
- The V-One look (a package look, `preset_only`, picked by the V-One theme) of the rooms home, its card and its header (`voice_rooms.home`, `voice_rooms.card`, `voice_rooms.header`). Texts in Arabic and English.

## [1.5.140] - 2026-11-24
- The engine's webhook (`utd-stream-webhook`) tells the features that follow the engine's rooms and tracks (`UtdStreamWebhookReceived`) the events they need, by the event's own name and with the body as it came: `track_published`, `track_unpublished`, `participant_left`, `room_finished`, `live_ended`, `pk_started`, `pk_ended`. It is dispatched before the voice room's own handler runs, so a handler that returns early never hides it; the voice rooms behave as before.

## [1.5.139] - 2026-11-23
- Charging coins from the room owner shows the service refusal (a bare Exception it throws on purpose) and answers any other failure with the generic translated line, the exception goes to the log.

## [1.5.138] - 2026-11-23
- Arabic: `e_name` reads `الاسم بالإنجليزية` (it read `الاسم الإلكتروني`, the electronic name).

## [1.5.137] - 2026-11-23
- Arabic text `missing param` reads «بيانات الطلب ناقصة» (one text with the wallet's, the json key collision ratchet). Nothing to migrate.

## [1.5.136] - 2026-11-23
- App text (Arabic) for the layout the server refused after the engine had already taken it (the seats went back to the room's previous layout).

## [1.5.135] - 2026-11-23
- The stream token's layout downgrade tells the engine the fallback LAYOUT's seat count, no longer the number of `room_microphones` rows of the room (1.5.134 counted them): in production that table is a mirror, empty or left with one row by change_room_mode, so a downgraded host's room could come up with one seat.

## [1.5.134] - 2026-11-22
- The stream token's layout downgrade counts the room's microphones by the room id the app sends as `room_name` (it looked for a room NAME or numid, which an id never matched, so a downgraded host was told the layout's seat count instead of the room's own). The tests that minted a host token for a room with no row (so the granted role was audience) now create the room and send its id.

## [1.5.133] - 2026-11-22
- Stream token layout: only the granted host's own `mode_id`, `seat_count`, `seat_mode` and `host_seat` reach the engine; a guest's or an admin's are dropped, so nobody but the owner can choose the seat count of a room the engine opens for him. A saved mode that is not an open seat layout (none saved, an add-on that is not installed, mode 4, the cinema, a layout switched off in the settings) sends the default layout instead of nothing.

## [1.5.132] - 2026-11-22
- `POST /stream/token` for an audio room carries the layout the room was saved with (`mode_id` from rooms.mode, `seat_count` of that layout) on every mint, not only the host's: the engine sets the seat grid up from a mint when the room was closed and has none, and a guest who came in first asked for no layout. The client's own values win. (1.5.129 is the kit 4.0.3 texts, on its own branch.)

## [1.5.129] - 2026-11-22
- App texts (Arabic) for the microphone refusal (kit 4.0.3 `onError` code `mic_permission_denied`: the seat is not taken without the microphone) and its Open settings button.

## [1.5.128] - 2026-11-21
- App texts (Arabic) for the room's seat-lost notice (kit 4.0.2 `onSeatLost`): the seat was released while the connection was down, and someone else took it.

## [1.5.127] - 2026-11-21
- Broken references cleaned: an unused import of the missing `App\Models\Request` (RoomResource), an unused import of the missing `CpServices` and its dead comment (MicrophoneController), and a dead `RoomRepoInterface` line in MovedClasses whose target does not exist. Tests: RoomHandsTest no longer names the gone RoomTrait, RoomBoomRewardMissingTargetTest no longer names the gone AchievementGranted event, and the ranking-feed test binds its own no-op feed instead of the removed NullRankingFeed.

## [1.5.126] - 2026-11-21
- Signed again on the app kit with the final reconnecting bar (a 30px capsule on the strong scrim). Tests only: `RoomTextIsFilteredTest` writes the forbidden words by language and term (`SensitiveWord::addTerms`), as the word filter reads them since 1.1.0; it ran with the filter installed and passed 12 of 12 (5 failed before).

## [1.5.125] - 2026-11-21
- The text of the room's reconnecting bar (`Reconnecting...`, Arabic added): the app shows it while the audio kit gets a dropped connection back.

## [1.5.124] - 2026-11-21
- The games button of the room's bottom bar: its name `voice_rooms.games.title` (Games / الألعاب) and its panel icon `voice_rooms.bar.games` (slot `app_icons`, default file `games.webp`).
- The word filter, when installed, refuses a listed word in the room's name and announcement (create and edit) and in a private comment: the feature declares those fields in the `text.fields` slot. The chat is not filtered.

## [1.5.123] - 2026-11-21
- The keys `Room ID`, `room_id` and `roomowner_id` keep their old Arabic text: they are shared with other modules and change together in one card.

## [1.5.122] - 2026-11-21
- The word ID is no longer translated in the Arabic text: ten texts that said «معرّف» or «معرف» now say ID (Room ID, owner_id, receiver_id, box_id, from_uid, numid, roomowner_id, room_id, and the audio engine settings help).

## [1.5.121] - 2026-11-21
- The English text of the room interactions' name (`voice_rooms.interactions.title`): Room Interactions.

## [1.5.120] - 2026-11-21
- The room's interactions (dice, rock-paper-scissors, lucky number) are part of the room, no longer an add-on: the market listing `quick-games` is removed, and the launcher's name is the translation key `voice_rooms.interactions.title` (Arabic added).

## [1.5.119] - 2026-11-20
- Tests only: the tests that read the gift-frame outbox rows start from a table with no `room_frame` row. The rows are ordered per sender, so a pending row left by a test that committed for real (or by a killed run) for the same user id held the next test's row back. The production outbox is unchanged.

## [1.5.118] - 2026-11-20
- The generic delete of a room report is owned by its screen (`room-reports`): HandleActionPolicy had no owning screen for `RoomReport`

## [1.5.117] - 2026-11-20
- The room is told about a paid gift by an effect-outbox row (`room_frame`, one per send, keyed by the frame id) written inside the transaction that takes the coins: the frames exist if and only if the gift was paid, and a worker on the `roomFrames` connection publishes them after the commit, so nothing reaches the room before the debit commits and a process that dies right after the commit no longer loses the gift (the sweeper dispatches the row again). The gift chat line is built by that worker from the row. A row run again after its publish went out does not publish again (a marker by frame id; the one window left publishes a second frame with the same `frame_id`, which the clients drop). The rows of one sender are published in the order they were written; a row left running by a dead worker holds the sender's next gifts back for its 8 second lease and no longer; a gift does not go out before the one sent before it while that one is pending (a retry waiting out its backoff included) and younger than 60 seconds, and a gift that finds the older one never picked up tells it to a worker and looks again in 3 seconds. The publish runs outside a transaction and its done row is written after it, so a failed push on the after-commit connection is retried (same `frame_id`) instead of being lost; a failed attempt schedules its own look at the backoff time.

## [1.5.116] - 2026-11-20
- A room card gets its small picture: the room list and the room entry asked for `_thumbnail.webp`, the file the optimise job writes is `_thumb.webp`, so every card fell back to the full picture. A cover with no thumb still gives the original.

## [1.5.115] - 2026-11-20
- The visitors icon of a room card (`voice_rooms.card.visitors`) is declared in `slots.app_icons`: the panel lists it under Settings > App icons with a default picture, so the admin can swap it. The app already asks for this key (the classic home's card draws the moving flame until a picture is uploaded).

## [1.5.114] - 2026-11-20
- The room gift route (`POST gifts/send`) takes its idempotency key inside the transaction that takes the coins (`idempotent:gift.send,inline`): the claim, the charge and the recorded answer are one commit instead of three (measured +137ms p50 for the two extra commits). A short cache reservation answers a duplicate that arrives while the first runs; the guarantee is the unique index on the claim row, so a flushed or unreachable cache cannot make one key charge twice. A request that throws is rolled back with its claim (the key is free for the retry); a throw after the commit keeps the paid charge, is reported, and is answered as the unknown-outcome JSON 500 (recorded, never freed). A deadlock victim is run again up to three times: the gift's own transaction is nested in the guard's, so Laravel hands the deadlock up as a `DeadlockException` and the controller no longer answers it as a refusal; the guard rolls the whole request back and runs it again.
- A gift run again after a deadlock credits the room charisma once: `RoomCharismaCredited` carries the send's key (sender + `Idempotency-Key`) and the counter (a Redis increment, which the rollback does not undo) is read instead of added to the second time.

## [1.5.113] - 2026-11-20
- The `showGifts` frame of a room send and the answer of `gifts/send` carry `client_nonce`: the `Idempotency-Key` of the send, only when it is a plain key (letters, digits, `.-_`, up to 64). The sender draws its own gift at the tap under that key and does not draw the frame of the same send a second time. No key (an old build) = no field, the frame is drawn as before.

## [1.5.112] - 2026-11-18
- The gift banner carries the strip the gifts feature chooses (`gifts.banner_look`: VIP strip, coin range, default): `banner_img` and `banner_type` join the payload of the public ticker and of the frame inside the room, only when there is one (no look = the old payload). A frame that the strip would push to 1024 bytes goes without it. The rooms' settings screen no longer has "Total Gift Price" (it is edited in the gifts' settings, same setting).

## [1.5.111] - 2026-11-18
- A token the engine refused or could not be reached for (a 500 "Failed to generate token") now leaves a warning in the log: user, room, the engine's status, reason, code and message. No credential, header or app key is written.

## [1.5.110] - 2026-11-18
- The Arabic of the cinema tab "Gifts" is in the rooms' own app texts.

## [1.5.109] - 2026-11-18
- The room rank sheet carries `vip_aspect` (the shape of the worn VIP icon, from `mall.vip_icons_media`, one read for the whole sheet) beside `vip_level_img`, so the app draws the icon at its real ratio.

## [1.5.108] - 2026-11-18
- A room cover that moves (a gif, an animated webp or apng, read from the file bytes) is the VIP privilege 22 on create and on edit; a free member gets a translated 422 `animated_cover` and nothing is saved.

## [1.5.107] - 2026-11-18
- Adds the text "Classic" (Arabic "كلاسيك"), the name of the default 9-seat layout (mode 3) on the room cards and the mode picker

## [1.5.106] - 2026-11-17
- Fixes after the split: `chargeCoins` (the paid private comment's debit and ledger row) moved word for word out of `RoomCreator` into its own `RoomCoinCharge`; the dead `UtdStreamController::onRoomStarted` site left the notifications baseline; the room modes' FEATURE.md name `RoomModeSwitcher` as the writer of `rooms.mode`. No behaviour change.

## [1.5.105] - 2026-11-17
- Voice-rooms split card 6: `UtdStreamController::token` is `StreamTokenRequest` (the fields and limits), `StreamClientHints` (device id, engine type, public client address), `StreamRoleResolver` (the role a person may join with) and `StreamTokenMinter` (engine check, layout downgrade, ban gate, identity attributes, the engine call and its answers); the controller keeps the route and the refusal code. The engine tab of the room settings has the switch "Send identity data in the token" (`voice_rooms.utd_stream.identity_attributes_send`). No behaviour change.

## [1.5.104] - 2026-11-17
- Voice-rooms split S2: the token of a room (`POST stream/token`, rooms only) carries the person's identity attributes (`IdentityAttributes::forToken`) when the base switch and the new rooms' send switch (`voice_rooms.utd_stream.identity_attributes_send`, closed by default) are both open; a 422 on them is asked again without them. `RoomIdentitySink` registers the rooms' engine as a receiver of the base push (`UtdStreamEngine::putUserAttributes`, `PUT /users/:id/attributes`). The six room classes got their blank lines between methods. Nothing changes while the switches are closed.

## [1.5.103] - 2026-11-17
- Voice-rooms split card 5: `Domain/Services/RoomRepoService` (834 lines) is six classes: `RoomCreator` (create, `chargeCreateRoom`, `chargeCoins`: the money), `RoomReads`, `RoomSettingsWriter`, `RoomModeSwitcher`, `RoomExit` (`quiteRoom2`), `RoomPrivateComments`. Same bodies, same order of charge and write; the five controllers take what they use. The never-read `countryRepository` and `RoomRepoInterface` constructor arguments went with the old class. No behaviour change.

## [1.5.102] - 2026-11-17
- Voice-rooms split card 4: `Api/V1/RoomController` (1283 lines) is five controllers by what they do: `RoomListController` (lists and reads), `RoomLifecycleController` (create, password, image, mode, mic mode), `RoomMembersController` (visitors, quit, kick), `RoomAdminsController`, `RoomModerationController` (block list, writing, comments, private comment); the shared failure message is the trait `Concerns/RoomFailureMessage`. Every route keeps its uri, verb, name and middleware (`RoomApiRoutesSnapshotTest`); no behaviour change. The unused `RoomRepoInterface`/`RoomService`/Boom presenter constructor arguments of the old class went with it.

## [1.5.101] - 2026-11-17
- Voice-rooms split card 3: `UtdStreamController` keeps only what the app reaches (`token`, `grantedRole`, `publicClientIp`, the refusal code). The 43 methods under it had no route (the engine admin calls were taken out, the live webhook is `UtdStreamWebhookController::handle`) and the private `verifyWebhookSignature` had no caller; they are gone. No behaviour change: the route guard `UtdStreamRoutesGuardTest` and `StreamApiRequiresRoomAuthorityTest` pin it.

## [1.5.100] - 2026-11-17
- Voice-rooms split card 2: removed the dead `RoomController::enter_room`, `enterTheRoomCreateOrUpdate`, `room_type`, `updateMicrophone` (entry is `EnteranceController`, no route reached them) and `RoomRepoService::quiteRoom` (no caller; `quiteRoom2` is the live one). No behaviour change.

## [1.5.99] - 2026-11-17
- Amounts hold 9e15: `rooms.exp`, `rooms.total_game_coins` and `room_private_messages.price` are BIGINT (migration `2026_11_16_130000_widen_room_amounts_to_bigint`, the rows copied first into `f_voice_rooms__room_amounts_backup_20261116` and `f_voice_rooms__private_message_price_backup_20261116`), and the room settings accept up to 9e15 for `paid_room_amount`, `private_comment_price`, `total_gift_price` and `special_message_coin` (they stopped at 1e8 / 1e9).
- A hidden room (VIP privilege 16) is also left out of another person's page of the owner's rooms (`GET rooms/user/{id}` answers an empty room) and of the random pick (`RoomRepository::randomOwner`, `enter_room` type random).
- An anonymous entry (17) sends nothing to the room's stream: no entrance message carrying his name, id and picture, and no "joined" line; it no longer asks the store's pack (`mall.has_in_pack`).
- The panel's kick of a visitor no longer refuses a holder of kick protection (9): protection is for the app's owners and admins, the panel is moderation.
- `VipRoomPrivileges::holders` preloads every id of the list in one read (commented where `usersRoom` calls it).
- The four VIP privileges that belong to the rooms work again: 9 protected from a kick, 15 protected from a ban, 16 hidden room, 17 anonymous entry. The rooms register them as `switch` kinds of the panel slot `vip.privileges` from their own provider (`registerVipPrivileges`, texts in `Resources/lang/{ar,en}/vip.php`) and ask `vip.privilege_has` through `Support/VipRoomPrivileges`. A kick is refused for 9, a ban and an add-block for 15 or 9 (the union the rooms always had); the room's people list leaves out who holds 17; the lists, the search and the admin's hidden-rooms tab leave out the owners who hold 16 (the cached list is worked out from the owners of the open rooms, no longer from packs); the user card's `room` is empty for a holder of 16 (it asked a payload key nobody answered). With the VIP off, or the kind unregistered, nobody is protected, hidden or anonymous.
- `vip` joins `optional` (the registration is read only when it is installed).

## [1.5.98] - 2026-11-16
- The couples call of a room gift sends the old fixed `false` for the gift-section flag (there is no CP section any more); the CP feature's next version takes the call without it, and dropping the argument is then a one-line follow-up. No other change.
- A room gift to the same receiver listed twice ("5,5") is ONE receiver: the ids are made distinct before the price is multiplied by their count, so the sender is charged once and the receiver gets one gift (before, the sender was charged for two receivers and one received). The couples are asked without a gift-section flag (every gift counts for them; the CP feature takes the call without it).
- A room gift whose `toUid` names an id that is nobody (a wrong or deleted user) used to charge the sender and send the gift to no one. The receivers are now checked before the charge: an unknown id, or an empty list, refuses the whole send with `gifts::api.gift_no_receiver` and charges nothing. The gift's section no longer decides whether the couples count it (the CP section is gone): `couples.credit_sent_gift` is told the gift is not of a CP section and counts it by the couples' own switch.

## [1.5.97] - 2026-11-16
- A publish that finds a mic timer open for more than 12 hours (a forgotten one) ends it with zero hours first, under the same user lock, and then opens the new session's own timer; before, the forgotten timer counted as the open one and the whole new session was ended with zero.

## [1.5.96] - 2026-11-16
- Mic hours, the closing itself: two closers of one session credit it once (the user's row and the open timers are locked, read again under the lock, and a timer another closer ended writes nothing, so the rows of the next day are written only by the closer that ended it); two racing publishes open one timer (check and create under the same lock); when more than one timer is open the oldest is the session and the rest are ended with zero hours.
- A session open for more than 12 hours with no close event is ended with ZERO hours and a warning (it replaces the 24 hour cap of 1.5.95: nobody saw the host on the mic). `voice-rooms:end-stale-mic-timers [--dry-run]` ends every such timer at deploy time.
- Hours are kept to five decimals, cut down (migration `2026_11_16_140000_live_times_hours_hold_five_decimals` widens `live_times.hours` from decimal(10,2) to decimal(12,5); no stored value changes); a session under 30 seconds counts nothing.
- A seat taken through the API opens no mic timer (`MicService::upMic`/`upMic2`, `LiveTimeRepository` is gone): the timer opens only when the engine confirms the audio (`track_published` AUDIO).

## [1.5.95] - 2026-11-16
- A session is credited at most 24 hours (`MicSessions::MAX_SESSION_SECONDS`): a timer whose close never came does not turn into days of hours when it is closed late.

## [1.5.94] - 2026-11-16
- Security (money): the mic hours are the server's clock only. `POST rooms/liveTime` no longer reads the seconds the app sends (it answered by writing them as mic hours, so anyone could write himself hours and collect a target); old apps still get a success, with the hours the server has for him today. The hours are the time between the moment the timer opened (seat taken / audio track published) and the moment it closes.
- A session over midnight is cut at every midnight of the app timezone: one row per day, each with its own hours (23:00 to 01:00 gives an hour to each day). Every closer (`MicDayTimer`, `RoomHands`, the two room controllers) is one place now (`MicSessions` through the HostingHours port) and finds the open timer whatever day it was opened; the stream webhook no longer deletes yesterday's open timers (their hours were lost) and opens no second timer beside an open one. `track_unpublished` of the audio track (its type left out by the raw engine event counts as audio) closes the timer.
- The achieved day is the `hours_days` setting everywhere (`MicDayTimer::requiredHours`, two hours when never set), no fixed hour and no `(int)` cut of the hours (1.9 hours reach a 1.5 setting): the day counter, `daysWithHoursUpTo`, `daysOnDate`, `daysInMonthForUsers`; `windowTotals` counts days that reached the setting, not rows.

## [1.5.91] - 2026-11-16
- The room-earnings-to-coins conversion names its source (`room_earnings`) to the commission port; nothing else changes. There is no commission on converted earnings.

## [1.5.90] - 2026-11-15
- Room Rank: the number beside the cup in the room header, on the room cards and in the gift frames is what was sent in the room this month (the app's calendar month), lucky gifts included, and it moves with every gift. It is no longer the room target ladder's lifetime counter, which no lucky gift ever reached. A counter per room and month (`RoomRank`, in hundredths of a coin so a price with a fraction adds up like the ledger's SUM) is moved by a send that is IN the ledger: the GiftSent event, dispatched after the commit that wrote the rows, adds it once per send (the batch key is remembered, so a retried send or a re-delivered event counts once, and a send that rolled back never counts), with no SUM over the ledger per gift. The credit the send makes inside its transaction no longer moves it. The gift frame carries the figure the send leaves as `room_rank`; a lucky gift, which the server books after the fact, tells the room the new figure once its ledger row is in
- The in-room gift frame is published again: its after-commit closure read `$room` without taking it in (`Undefined variable $room`, swallowed and logged as 'in-room gift effect dispatch failed'), so no `showGifts` frame (animation, room figure, gift line) ever reached the room; it takes the room's kind in now
- The counter is written from the ledger when it is missing, when the sheet's monthly tab is read, and every hour by `voice_rooms:room-rank-reconcile` (one grouped read for all the rooms), so whatever a crash between a commit and its event, or a flushed cache, left out is put right without anybody opening the sheet
- The room's rank sheet (POST `ranking/one-room`, `roomId`, `class` 1 diamonds / 2 coins, `type` 1 today / 2 week / 3 month) answers again: the ranking feature dropped the route on 2026-11-06 with its room section and nobody took it over, so the sheet read 'something went wrong'. The monthly tab is Room Rank, so the figure on top of the room is the sum of that tab. Every row carries the medals the achievement feature answers for the person (`achievement_images`) and the colour of the name the person wears (`color_name`); the empty rows carry the same keys as the rows they stand in for. The periods 0 (hour) and 4 (open) that the ranking's old route took are gone: the app never sent them, and the request is refused (422) like any other value
- The sheet is for the people the room lets in: a person the app bars from rooms, a closed room, a person the room blacklisted, and, for a room with a password, anybody who is not its owner, one of its admins or already inside it, are refused (403) before any name is read

## [1.5.88] - 2026-11-15
- Fix: the gift frame (`showGifts`: the animation and the gift line) was never published to the room. The closure that runs after the commit read `$room` without taking it in (`Undefined variable $room`), the catch logged 'in-room gift effect dispatch failed' and went on, while the gift was paid for. The closure now takes the room's kind in. Test `GiftFrameIsPublishedAfterCommitTest` sends a real gift over HTTP and finds the frame queued.

## [1.5.87] - 2026-11-15
- Room earnings turned into coins (RoomEarningsToCoins) no longer call the recharge medals by name: the wallet's CoinsRecharged event (the credit is an app_charge ledger line) is the one count, so the progress does not double. No other change

## [1.5.86] - 2026-11-15
- Review of 1.5.85 (money): the couples' call is ONE savepoint (the first receiver's credit no longer stays written when the second throws: all receivers or none); when the fault killed the transaction itself (a deadlock victim, `inTransaction()` false) the send fails whole instead of logging a gift that was never charged; the log line names the sender, the receivers, the gift and the price so what the couples did not credit can be made good. The gift id of the request must be a whole number (`required|integer|min:1`): `12abc`, `1.9`, an array or `0` were read as another gift by the `(int)` cast.

## [1.5.85] - 2026-11-15
- The room gift send (POST gifts/send) handed the couples' port the gift id as the text the app sends, and the port takes a number: with the couples installed every send died as a TypeError, which is not an Exception, so no catch saw it and nothing reached the log. The id is now a number from the start, a fault of the couples never stops a paid gift and is written to the log, and the controller catches any Throwable: an unexpected fault is logged and answered with the fixed message (the transaction goes back whole, the sender keeps the coins).

## [1.5.84] - 2026-11-15
- (branch 1.5.80) Tests only: the rebuild test no longer lists the dead wallet table, and its reference check needs the room target feature. No behaviour change
- (branch 1.5.81) A follow-up migration drops, when it is empty, a table that the 2026-09-16 restore builds again after its owner retired it (a clean install that runs the wallet and its drop first and the rooms after leaves an orphan wallet history table); a table that holds rows is left alone and logged. No behaviour change on a host that already has no such table
- (branch 1.5.82) The manifest no longer lists the retired wallet history table (the base contract check now knows a table that its owner dropped). No behaviour change
- (branch 1.5.83) The follow-up migration that drops an empty restored table whose owner retired it logs a table it leaves (one that holds rows) at error level, so it is written on a host running at LOG_LEVEL=error. No other change

## [1.5.81] - 2026-11-15
- (branch 1.5.80) The room gift send tells the gift medals which gift the coins were spent on (the gift id), as the gifts feature now asks. No other change.

## [1.5.79] - 2026-11-14
- Tests only: the admin-save guards (the save must not sign the user out, rewrite the remember token, the room the user is in or the family) now drive admin/report_user, the screen that still edits a users row, because admin/users-settings is removed; the room-cover XSS guard no longer names that screen. No behaviour change

## [1.5.78] - 2026-11-14
- The manifest no longer claims the pk_room app switch (a wrong entry from the 10-27 move of the legacy switch table; it is the room PK feature's own switch). No behaviour change

## [1.5.77] - 2026-11-14
- The room ladder seeder writes the level name in the DEFAULT language of the panel (Arabic or English) into the one `name` column and the file's other language as its translation, instead of always English; a test for each default
- The room level name is ONE column, `name` (Levels 2.16 renamed level_tiers.name_ar to name and dropped name_en): RoomLevelTier fills and translates `name`, the room-levels panel draws one box in the default language with the translation link (no per-language pair), and the room ladder seeder writes `name` (English) and its translation key; the rooms leave the per-language ratchet for the ladder

## [1.5.76] - 2026-11-14
- Migration inventory of the module lists the three migrations of 1.5.68-1.5.75 (MigrationInventoryIsClean).

## [1.5.75] - 2026-11-14
- The gift banner threshold migration no longer moves a `configs` value into `settings`: that row was never read, so the number really in force was the `settings` row or the reader's default (2000), and moving it would have changed every server that has one (a 0 would put the banner on every gift). The row is logged and deleted, the value in force stays; tests for the migration, the list order (people, pin, is_top), the permanent-versus-timed ban in the list and the room rule cache

## [1.5.73] - 2026-11-14
- Room settings, Additional settings: the gift banner threshold (Total Gift Price) is saved in `settings`, where GiftLogService reads it (the form wrote `configs`, so what the admin typed changed nothing; a blank field removes the row and the default 2000 applies); 2026_11_14_100000 moves a value that is in configs only to settings and deletes the configs row (logged first). The PK Background field is gone: nothing read it (a request that still sends pk_background is refused, 422)

## [1.5.72] - 2026-11-14
- The entrance's background (`EnterRoomCollection::getRoomBackground`) gives the black cinema picture only to the cinema room (mode 5); mode 3 is the default layout (topCenter) and every layout but the cinema wears what Room::final_room_image says (PK-custom picture, the room's own background, the preset, then the default background)

## [1.5.71] - 2026-11-13
- The app texts of the new Me tab of the rooms have their Arabic (Live now, My room, {count} in the room, Enter the room, Open the room, You have no room yet, Create your room and invite your friends, Create my room, Your friends' rooms now, Rooms of the people you follow now, Newest rooms, Room owner: {name}, {count} listeners, Explore rooms, Enter); Create my room reads «إنشاء غرفتي» (one translation for the key); Friends, Following, Newest and the two empty-state texts already had theirs. The app texts are the English words themselves, so there is no English file

## [1.5.70] - 2026-11-13
- The room lists (the list, my room, a user's room, the entrance) and the me answer read the default background from one place, `DefaultRoomBackground` (the backgrounds feature's `default_room_background`, one cache `rooms:default_background`, dropped the moment the admin saves or removes it): they asked the registry for `store.default_background`, a name nobody registers any more, so a room without a background of its own came back with none. The cinema/default-layout question in the entrance payload is not changed here

## [1.5.69] - 2026-11-13
- The room rules are one text in the default language (table f_voice_rooms__room_rules, row 1, declared in slots.translatable) and the other languages come from the translation system; the «Room Rule en» box and the room_rule_en config row are gone (2026_11_13_110000 moves the old Arabic and English texts into the default text and a translation, then deletes the two config rows only when both are in place). The enter-room payload reads the text in the user's language, falling back to the default language's text. A request that still sends room_rule_en is refused (422)
- Room settings, Additional settings tab: the star stays only on the room rule; the PK background, the private comment price, the total gift price and the special message coin may be left blank (a blank one removes its row so the reader's own default applies, instead of storing a price of nothing)

## [1.5.68] - 2026-11-13
- Every open room is listed in the app's Most Popular (and the rooms grid) even when nobody is in it; a closed room, a room whose owner is gone and a room of a hidden owner stay out. People first: pin, the top-room flag, visitors, hour hot, then the newest. The «Make all rooms to top» setting (`make_rooms_top`, its panel box, `POST admin/rooms/make-top`, its cache and its texts) is gone; 2026_11_13_100000 deletes the row (logged first). Live streams are not touched. Tests: the empty room is listed whatever the old value, people before empty, closed/orphan hidden, queries do not grow with the page

## [1.5.67] - 2026-11-12
- The room visitors resource looks the sender badge up in the sender badges (it asked whether the RECEIVED badges were empty, so a visitor who sent and never received showed no sender badge); the room users resource already did it right and is held by a test too

## [1.5.66] - 2026-11-12
- The room users and the room visitors resources draw the level badges only when the Levels feature registered its user method (no badge and level 0 otherwise), as the profile lists do: a server with the rooms and without Levels threw BadMethodCallException on every room user and visitor list

## [1.5.65] - 2026-11-12
- 2026_11_12_100000 (the rooms.type audio default) is listed in slots.data.legacy_migrations: its ALTER ... MODIFY only restores the default and the installer counted it as destructive, so feature:install and feature:upgrade refused the module; a test runs the upgrade on a database with rooms of every type

## [1.5.64] - 2026-11-12
- The app texts Lv.1, My Following, Recently and Recommend (used by the rooms home looks) have their Arabic in the rooms' own app file

## [1.5.63] - 2026-11-12
- The migrations inventory lists 2026_11_12_100000_give_rooms_type_its_audio_default_back
- The stats card tile link refuses `..` anywhere in the path, the card's view answers the admin panel when it is given no base (no undefined variable), and a base that is a real panel but not one of the dashboards (bd, live) falls back to the admin panel (tests)
- rooms.type has its 'audio' default again (2025_09_07_120332 dropped it with ->change(): a room made without a type, such as the region's and the country's create form, failed with "Field 'type' doesn't have a default"); the live-room cases leave the rooms' tests (the broadcasts have their own table and screens); test fixes: the gift ledger list test's class name, import and relations
- The stats card tiles (Audio and the registered figures) open the page of the panel the dashboard is in (/admin, /region or /country), not always the admin's
- The stats card tile of a registered figure links only to a path inside the panel: a link with a scheme (https:, javascript:), a host (//) or a leading slash is not drawn; tests: the label is read through the translation, escaped, and an unnamed figure shows its own name

## [1.5.60] - 2026-11-12
- The app text Trend reads «الرائج» in Arabic (Most Watched stays «الأكثر مشاهدة»)

## [1.5.59] - 2026-11-12
- The mico look on the rooms home, card and header points (voice_rooms.home / card / header: mico, the same name in every language); the controls look extra_emoji is gone (no code in the app); the app texts Most Watched and Trend have their Arabic; the privilege gate test no longer expects has_anti_ban (removed 11-06)

## [1.5.58] - 2026-11-12
- Merge of the theme looks declaration (1.5.55) and the rooms stats card figures (1.5.56); no change of its own.

## [1.5.57] - 2026-11-12
- The rooms' stats card draws a tile for every figure registered with `dashboard.room_stat`, after Audio and in their order (label: a translation key, icon, href: optional); the rooms name none of the features

## [1.5.56] - 2026-11-12
- The rooms' stats card (`statistics/room-stats`) carries the figures other features register with `dashboard.room_stat` (value(DashboardCardScope): int, order?), keyed by their name in the answer; they never replace the card's own `audio`, and one that throws is reported and left out

## [1.5.55] - 2026-11-12
- The rooms declare their theme looks (slot theme_looks): voice_rooms.home, card, header, controls, visitors and room_layout, each with its looks and an Arabic and English name; nothing renders from them yet (the app registers the looks per point)

## [1.5.54] - 2026-11-12
- The rooms' distribution card on the dashboards takes the rows other features register (`dashboard.distribution_row`: label, value(scope), order?), drawn in order between the card's own rows (10, 20, 30); a row that throws is reported and left out. The rooms name none of those features

## [1.5.53] - 2026-11-12
- The app text Related (the home's related tab) has its Arabic in the rooms' own app file (ذات صلة)

## [1.5.52] - 2026-11-12
- The seat port reads a page of rooms at once: `RoomSeatSource::currentMany(roomIds)` (Null answers none), `RoomResource::collection()` preloads the ids of its page into the request (Support\RoomMicImages), so a list asks once, not once per card; the three texts of the removed background tab and the key cost_request_background leave the rooms' language files (the backgrounds add-on has them); tests: the tab is gone and every tab of the page is reserved against an add-on

## [1.5.51] - 2026-11-12
- The seat a room wears: a new port `Contracts\RoomSeatSource::current(roomId): ?{open, close}` (Null bound by default; the feature that sells seats binds the real one), and the key `mic_images` ({open, close} or null) in the room payload of EnterRoomCollection and RoomResource through one helper (Support\RoomMicImages). The general pictures (app-check and the rooms' settings) are as before

## [1.5.50] - 2026-11-12
- Settings: the "Custom Background settings" tab leaves the rooms' settings page, and the keys cost_request_background and background_expiration leave OWNED_KEYS and the value rules: the price and the length of an uploaded background are the backgrounds add-on's, on its own section and route (room_settings.section)

## [1.5.49] - 2026-11-12
- The rooms' lists eager-load a room's own background as the relation by name only: the columns of the old requests table are no longer listed (the background comes from the bag through the one store); without the backgrounds add-on nothing is loaded, as before

## [1.5.48] - 2026-11-12
- The dashboard's rooms cards say which dashboards draw them: the statistics (rooms activity, distribution, room stats, active rooms, peak hours, the session lists) and the Rooms tab are the platform admin's and the country's and the region's (each sees its own scope); the gifted rooms, which add up gift prices, stay the platform admin's only, and the tab leaves that chart out of the scoped dashboards

## [1.5.47] - 2026-11-12
- Settings: `room_settings.section` lets an add-on put its own section (a tab with its own form) on the rooms' settings page; the room's background, when it has none of its own, is what the backgrounds feature answers for `default_room_background` (null when none is set: the room opens without a background, no catalogue row is picked in its place); the V2 user resource's room card has its test here

## [1.5.46] - 2026-11-11
- The app texts the room reads from other features (Try again, the leaderboard and profile menu words, the report and share words) are in the rooms own Arabic file, so a rooms-only install shows them in Arabic instead of English; no code change

## [1.5.45] - 2026-11-10
- The Arabic text of "Deleted!" is the one RankingReward has ("تم الحذف"): no key has two texts in the JSON language files; the rooms-menu migration creates its two backup tables with CREATE TABLE IF NOT EXISTS (the install guard refused the unguarded raw create), the existing hasTable guards stay

## [1.5.44] - 2026-11-10
- Merge of int/final-srv (00f03b73b6) into the rooms branch: the 1.5.35 dollar-wallet test follow-up of core-r2 and the rooms changes 1.5.36 to 1.5.43 on one line of versions; no code change of its own

## [1.5.43] - 2026-11-10
- The cache key user_rooms_<id> (nothing reads it since the users/rooms route left) is no longer forgotten on a user's update, delete or balance write. Correction to 1.5.37: the two reward-target tests (an empty submission never blanks a target / a target cannot be created empty) left OneOffRepairRoutesPurgeTest because they test the Events prize guard (Modules/Events/Support/HoldsPrizeTarget, EventChargeKing RewardTarget), not the rooms; they did NOT move yet: the patch is pending-patches/events-reward-target-tests.patch, for the Events owner (the guard has no test until it lands)

## [1.5.42] - 2026-11-10
- Tests only: the seat routes (lock, unlock, mute, unmute, kick_microphone, quit_room) and the admin, ban, chat and room-state routes the app dials (add_admin_to_room, admins, remove_admin, update_admin_permissions, check-admin-owner, black-list, remove-block, comment_status, chat_tabs, disable-writing, check-room, firstOfRoom, getRoomUsers, invite-user, send-private-comment, extra-data x2, room-countries, level-badges, room-user) are answered over HTTP in RoomMicApiTest and RoomModerationApiTest

## [1.5.41] - 2026-11-10
- The engine server and callback secrets (voice_rooms.utd_stream.server_secret, callback_secret) are declared in slots.data.secrets, so the vault encrypts them and secrets:encrypt no longer refuses; EngineSecretsAreDeclaredTest proves it. No behaviour change

## [1.5.40] - 2026-11-10
- The contract gap events is closed: slots.events declares the UtdStreamWebhookReceived event the webhook controller dispatches. No behaviour change

## [1.5.39] - 2026-11-10
- Tests only: api/room_settings and api/search/users7 are answered over HTTP in RoomSettingsAndOwnerPickerApiTest

## [1.5.38] - 2026-11-10
- Tests only: the room boom ware ping test asks the store for the grant by its generic call (wares.grant); the achievement tests of the room boom reward say they need the medals feature

## [1.5.37] - 2026-11-10
- Tests only: the create test follows the audio-only rule (another type is refused with 400 and stores nothing); the two reward-target tests leave the one-off repair test (they test the Events prize trait and move to EventChargeKing)

## [1.5.36] - 2026-11-10
- Dead api routes are removed: room_category/classes, room_category/types_by_class/{id}, rooms/room_background_list, search/owner-rooms, user-room and users/rooms/{id?} (the app asks for none of them, nothing else on the server uses them) with their controllers and the service and repository methods only they used

## [1.5.35] - 2026-11-10
- The panel room picker (`filter-rooms`) needs the `browse-rooms` permission (any panel account could list the rooms); the room-mic page (the people on a room microphones) is removed: nothing linked to it and it had no permission check
- Test only: the tests follow the dollar wallet into the wallet (`Modules\Wallet\...` instead of `Modules\WalletDollars\...`). No behaviour change.

## [1.5.34] - 2026-11-10
- The rooms-menu migration calls no application code (no panel cache call); the regression test of the one-off repair routes follows the moved gift-log service and the reward-target feature

## [1.5.33] - 2026-11-10
- POST rooms/micWaves is removed (its function, its route and its tests): it answered the speaking wave of the people in the room, the wave is gone and the app no longer asks

## [1.5.32] - 2026-11-10
- The dead speaking-wave calls leave the rooms: the mic_wave_preload and mic_wave_fields reads in the room users, the seats of the entry, the visitors list and the owner resource (the wave went with the store's speech-wave kind); POST rooms/micWaves now answers only the ids of the people in the room

## [1.5.31] - 2026-11-10
- The migration that gives the rooms their own menu section also removes the old Rooms & Live root, with its role links, once nothing is left under it (both copied first, to f_voice_rooms__menu_backup and f_voice_rooms__role_menu_backup), and renews only the panel menu's cache instead of flushing the whole cache

## [1.5.30] - 2026-11-10
- The rooms have a panel section of their own, Rooms (they shared Rooms & Live with the live broadcast): a migration moves the rooms' screens (by uri) from the old root, after a copy

## [1.5.29] - 2026-11-10
- The stream consumer app:handling-room-stream-requests is registered (supervisor started it every 3 seconds for a command nobody registered); the top room gifts card orders by an explicit alias (the default one named a column that does not exist)

## [1.5.28] - 2026-11-10
- The app texts of the room when the audio engine cannot be reached: the message, the bottom bar text and the note a button that needs the engine shows (the try-again button uses the base text)

## [1.5.27] - 2026-11-10
- The engine tab of the room settings: the Webhook URL is the kit's copy field with a hint saying where to paste it (the UTD Stream panel, the Webhook field), and the Base URL box arrives filled with the real default address, which the admin can change

## [1.5.26] - 2026-11-10
- The share-a-room push to one device asks the mall (FeatureCalls mall.has_in_pack) whether the sender has the colour name, false without the mall; it asked a base helper that moved to the mall, the call died and the push was never sent

## [1.5.25] - 2026-11-10
- The third list of the mine tab is named Newest (it shows the newest rooms of everybody, not rooms the user creates) and says «No new rooms now» when empty; the text No recent rooms now leaves

## [1.5.24] - 2026-11-10
- The app texts of the empty lists of the mine tab: No rooms of your friends now, No rooms of the people you follow now, No recent rooms now, They will appear here when they open

## [1.5.23] - 2026-11-10
- The app text of the start-live icon label (accessibility): Start a live

## [1.5.22] - 2026-11-10
- The empty rooms list texts (app): No rooms now, Rooms will appear here when they open

## [1.5.21] - 2026-11-10
- The room tells the result of a lucky gift from the server: RoomLuckyPlace implements TellsLuckyResult and publishes the result frame (lucky_gift_result), the winner banner of a win of 50 times or more and the win sound to the people in the room through the stream, with the numbers the lucky engine worked out. Nothing goes to the public ticker. The room only shows what the gifts decide (needs lucky_gifts 1.0.62)

## [1.5.20] - 2026-11-10
- The app texts the live translation was missing: More Live Streams, No banned users, NO, Room Level, Me, Live, Room

## [1.5.19] - 2026-11-10
- Boot without the administrative positions: the rooms figure and board are registered only where AdminPositions is installed (it took a site down with a 502 when it was not); the manifest names the realtime channel in requires_services (pusher)

## [1.5.18] - 2026-11-10
- The dead text key silver (Silver Coins) is removed from the rooms language files: the silver coin is gone from the wallet and nothing in the rooms reads it

## [1.5.17] - 2026-11-10
- The coin is called كوينز in the Arabic texts of the rooms: «لا تملك كوينز كافية لإنشاء غرفة»، «سعرًا لا يقل عن 1 كوينز»، «قيمة الدولار الواحد بالكوينز» and the app text of the special message cost («كل رسالة تكلّف {amount} كوينز»). The silver coins text is left (the silver coin is another currency, removed from the wallet)

## [1.5.16] - 2026-11-10
- The exp help of the room vip form (`RoomVipController`) says «كوينز» (the coin is called كوينز), the same text as the Levels, CP and LevelsCharge modules write: «المرسل: 1 كوينز = 1 خبرة -- المستلم: 1 كوينز = 1 خبرة»

## [1.5.15] - 2026-11-10
- The two «Exp must be strictly ascending» messages of the room levels have the feature's prefix as keys («Room level: Exp must be strictly ascending: ...»; same English, same Arabic). They had the same key as the Levels module's twins with a different Arabic, and the key-collision ratchet refuses one key with two texts

## [1.5.14] - 2026-11-10
- Shared keys: the 21 texts the base now defines once (Add, Back to default, Choose file, Country, Features, Inactive, Level, Live, No data available, Remove, Sender, level_num, amount_type, party, img1, lose, pid, members, get_type, earnings_transfer_enabled and the default-picture question) leave this module's ar.json and en.json; the module takes them from the base. 'Operator' (the administrators column of the room profile) and 'already have normal ban' mean something specific in the rooms, so they keep their own text under the module's own keys ('Room operator', 'Room already has a normal ban'), as the key-collision ratchet asks

## [1.5.13] - 2026-11-10
- Dialect out of the Arabic texts: the exp-ascending and last-seating-mode messages and the default-picture question are plain standard Arabic (لازم، ما ينفعش، هيتم), and the feature description too (بيفتحها، بتدخل، بتدير، بتضاف). Tests: the spelling guard now also refuses the common dialect words and verb forms (مش، اللي، هيتم، عشان، دلوقتي، كده، إزاي، عايز، بيـ، بتـ ...)

## [1.5.12] - 2026-11-10
- Spelling: the hamza and the ta marbuta of the Arabic texts (إعدادات، الإجراءات، إغلاق، الإرسال، الأب، الأعضاء، إيقاف، الأساسي، الأكثر تفاعلًا، الأعلى، تكلفة الخلفية، الإدارة)، "في" for "فى", "أنت" and "متأكد" in the confirm text. Tests: `RoomModulesArabicSpellingTest` keeps the words out of the rooms and their add-ons

## [1.5.11] - 2026-11-10
- App texts: the six older texts that said «المايك» (mic mode, the mode choice, the invitation to the mic with and without the seat, the join request, the invitation to turn on the mic) say «الميكروفون» (plain standard Arabic, no colloquial words); the join-request sentence no longer has two «إلى» in a row

## [1.5.10] - 2026-11-10
- App texts: the Arabic of 'Remove from mic/stage' and 'Invite to mic/stage' says «الميكروفون» (plain standard Arabic) instead of the colloquial «المايك»

## [1.5.9] - 2026-11-10
- App texts: the Arabic of the 17 texts the rooms and the live stream share and nobody had translated (the ten permission names, the mute and unmute texts, 'Admin assigned', and the two empty-list texts) is in `Resources/i18n/app/ar.json`, in plain standard Arabic. 'No available rooms !!' has the same Arabic as in the themes

## [1.5.8] - 2026-11-10
- The rooms list names its owner when it announces its banner place (`StripPlaces::announce('rooms_list', 'voice_rooms', ...)`); the same owner announcing again replaces the entry, so the once-per-process guard of 1.5.7 is gone

## [1.5.7] - 2026-11-10
- The banner place announcement of the rooms list is made once per process: `StripPlaces` refuses a second announcement, and the provider boots more than once in a test app (it threw "already announced")

## [1.5.6] - 2026-11-10
- The rooms list announces its banner strip (`StripPlaces::announce('rooms_list', ..., country: true)`): the banners feature shows its panel banners, and the banner of a country manager, in the rooms list. The list itself asks for them in the app

## [1.5.5] - 2026-11-09
- The queued ticker job fires its one public `Ticker` only when `PublicRoomAnnouncement::allowsPayload` says so (a payload that names no room, such as the greeting video, is for everybody; one that names a room goes out for a public room only). Tests: the guard now requires each public broadcast to sit inside its own `PublicRoomAnnouncement::allows*` condition

## [1.5.4] - 2026-11-09
- Security: the lucky-gift win banner on the public `ticker` channel (`RoomLuckyPlace::announce`) named the room (name, cover, owner, password flag) of any room; it now goes out for a public room only (`PublicRoomAnnouncement`), and a gift room whose model cannot be read is never announced. The in-room frame is unchanged
- Tests only: the box and gift fixtures set `rooms.type` and `giftName`; the guard checks that every public ticker in a room module asks the rule; the guards-closure test takes the context argument the log spy does not send

## [1.5.3] - 2026-11-09
- The rooms answer the lucky box's place calls (`box_venue.find/members/card/frame/cards/owned_in/is_public`) and show a Boxes tab in the room profile when the lucky box is installed; `box_venue.is_public` is true only for a public room (no password, not hidden by its owner), so the super-box banner of the whole app never names a private room

## [1.5.2] - 2026-11-09
- Security: the gift banner on the public `ticker` channel (`GiftBannerEvent`) and the special message ticker named the room (name, cover, owner, password flag, session) of ANY room, hidden and password rooms included. Both now go out for a public room only (`PublicRoomAnnouncement`: not a room its owner hides, not one with a password), and the gift banner is cut to the 14 keys the app reads (the in-room frame is unchanged)

## [1.5.1] - 2026-11-09
- Paid room: the price is taken through the wallet (`wallet.charge_coins`, reason `create-room`, ledger type `create_room` listed in `slots.wallet_charge_types`) instead of the wallet's removed enum case, which made creating a paid room fail with an undefined constant
- The room gift events and the gift lines moved from the gifts module into voice_rooms (`Modules\VoiceRooms\Gifts\*`): `RoomGiftSent`, `RoomGiftCredited`, `RoomGiftCounted`, `RoomCharismaCredited`, the room gift ledger and the gift chat line. Same behaviour, the room classes now live with the room

## [1.4.6] - 2026-11-09
- Security: the room Pusher channels are gone (`room-{roomId}`, `room-{roomId}-{userId}`, `enter-user-room`). The first answered with the user for any name, and `room-5-7` matched it, so anyone could join another room's presence channel and sign a private one; nothing sent on them (the dead `RoomEvent` is removed). Rooms talk to the app over UTD Stream only. Guard test `RoomsHaveNoPusherChannelsTest`

## [1.4.5] - 2026-11-09
- Fix: the module boots again. `CountryRoomCounts` registered the rooms into `CountryListParts`, a Profile class that left with the home country strip (Profile 2.10.1), so the provider threw "Class not found" on every artisan command and request the moment the module was on. The class and its one `register()` call are removed (the rooms' own `room-countries` route does not use it)
- Text: the Arabic of `Coins` is الكوينز (it said العملات المعدنية)

## [1.4.4] - 2026-11-04
- Merge of the build 10 base, the VIP release and the store batch: the module takes the merged files; no behaviour change of its own.

## [1.4.3] - 2026-11-04
- Fix: the restore migration 2026_09_16_120000 no longer stops an install when the module that owns one of its tables is gone from disk (`WalletSilver`, removed 2026-11-03: `Module::isEnabled()` threw "Module [WalletSilver] does not exist!"); a table of a removed module is not planted. Tests: an install with the silver add-on gone; the sixteen are fourteen now (silvers and silver_histories left with the currency).
- Code only: the class names, calls and feature names that pointed at the inventory feature now point at mall, where the bag was merged (renamed, same behaviour); merged with the build 9 releases of this module.

## [1.4.2] - 2026-11-03
- Fix: The migrations inventory (`Database/migrations.inventory.json`) is regenerated after the build 9 merge; no behaviour change.

## [1.4.1] - 2026-11-03
- The room user report is limited by its own named limiter (voice-rooms-report, ten a minute per person), so the mic-wave calls no longer use up a person's reports

## [1.4.0] - 2026-11-03
- The room's own user report: POST /api/rooms/report-user (the reported person, the room, a kind, the words, an optional picture; never about oneself; ten a minute at most) saves into its own table f_voice_rooms__reports, and the panel has a Room Reports page in the Rooms section behind the voice_rooms.browse-room-reports right (read only)
- Tests only: the status-code test no longer drives the user_safety controller

## [1.3.134] - 2026-11-01
- Code only: the follow, UID and country classes it names moved into the profile module (renamed namespaces, same behaviour). It requires profile@^2 (the profile 2.0.0 holds personal data, follow and the UID).

## [1.3.133] - 2026-10-31
- Declares the two upload scopes the code really writes: the room cover (create and edit, 8 MB for a gif) and the room-mode / mic pictures of the admin page

## [1.3.132] - 2026-10-31
- Tests only: the gift-summary XSS fixture fills receiver_obtain and opens the gifts switch a fresh install ships closed

## [1.3.131] - 2026-10-31
- Today's total_room_gifts row of a room (RoomStateService::getOrCreateTotalRoomGift) is made by one caller with an exclusive upsert on (room_id, day) and returned locked, so the gifts of one room count one after the other and six simultaneous first gifts make one row (room_boom 1.1.49)

## [1.3.130] - 2026-10-31
- Turning a room's earnings into coins takes a whole positive number of dollars only, checked in the service and the route: a fraction (0.49) minted coins at the full rate while the INT cut_amount rounded to zero, so a $1 salary could be converted again and again
- The ledger line of that conversion names the room owner as a `user` sender (it said `host_agency`, so an agency numbered like the user's id saw the transfer in its own portal)
- The user's room eager list no longer names `room.background` (Room has no such relation; the Inventory take-off read it)

## [1.3.129] - 2026-10-31
- The room lists (nearby, popular, my rooms, a user's room) and the profile/my-data room sections asked the database for the `background` and `defaultBackground` relations of Room, which have not existed since the backgrounds left the base: every list with a room in it answered 500 (RelationNotFoundException); the picture of a room is read through final_room_image, which never used them
- Turning a room's salary into coins wrote the ledger line with users.user_type, a column and attribute that no longer exist (NULL into charges.user_type NOT NULL): the conversion answered "An error occurred" every time; the line says 'user' as every other writer of `charges` does

## [1.3.128] - 2026-10-31
- The room create/edit form passed a View object to Admin::html (which casts it with (array)): the page threw "Object of class Factory could not be converted to string" and answered 500 to everyone, and a refused employee got 500 instead of the 403 page; it passes the rendered text now
- Tests of the panel follow the kit markup (image slot, fold, tab links) and the engine form that posts to its own route

## [1.3.127] - 2026-10-31
- Leaving the mic / closing the live time no longer writes users.today_days (the agencies' column): the rooms ask agency.count_hosting_day and, when nobody answers, there is no day to count (it was an Unknown column 500 on a server without the agencies)
- Tests name the features they need (agencies, admin positions, mall, user uid, achievements, payment gateways, task stream) with requireFeatures; room fixtures no longer insert the live column is_broadcasting, and set rooms.type (no default)

## [1.3.126] - 2026-10-31
- The app screens carry their Arabic here (i18n/app/ar.json) and use the UI kit; no raw texts left in the app.

## [1.3.125] - 2026-10-31
- Name and description texts (en, ar); the lucky switch is no longer a legacy switch of the rooms (the Lucky pages answered 403 without the rooms); schedules, room tables and the Room Levels menu entry are declared; the dashboard widgets, the room profile page and the room form are on the panel kit (no jQuery, no hard-coded colours, no injected styles); terminology: ID, room manager.

## [1.3.124] - 2026-10-30
- The room search answer no longer carries the nickname key (the user has no nickname any more).
- Panel preview removed: tests follow it (no is_preview fixtures, no preview-surface tests)

## [1.3.123] - 2026-10-30
- The nickname (a copy of the name) is gone from the panel screens and searches; the gender is read from the user, not the profile row; no other change.
- Panel accounts have no username: the tests sign in and post an e-mail

## [1.3.122] - 2026-10-29
- The unnamed-user fallback is the base's one (UserName), so the panel and the API read the same

## [1.3.121] - 2026-10-29
- Language keys usd/withdrawal owned by the module; neutral comments and wording; no behaviour change.

## [1.3.120] - 2026-10-29
- Neutral wording and comment cleanup from the final base review; no behaviour change.

## [1.3.119] - 2026-10-29
- Animation formats moved to animated_media, guarded-key registry renamed, ledger settlement slots moved to wallet, dead base code removed

## [1.3.118] - 2026-10-29
- Wire keys and the all-users notification job moved to their features, panel room widgets moved to VoiceRooms, generic wording, unused imports removed

## [1.3.117] - 2026-10-29
- Wording, helpers and wire keys the base owned, moved into the features

## [1.3.116] - 2026-10-29
- Laravel 13: migrations and builders no longer use the removed Doctrine schema manager, unsignedDecimal or the old firstOrCreate signature

## [1.3.115] - 2026-10-28
- Laravel 13: the User/Room scope withoutAppends is now withoutProfileAppends (Eloquent Model gained its own withoutAppends); no behaviour change

## [1.3.114] - 2026-10-28
- The profiles table belongs to this feature (created here, skipped where a server already has it); the features that read or alter it require profile; Chat reads the picture through the base avatar slot

## [1.3.113] - 2026-10-28
- Base menu cut, dev routes and test names removed, feature-owned code (UserFollowed, DeveloperSettings, countries, map assets, chat switch, is_mic) moved in

## [1.3.112] - 2026-10-28
- Base-clean: test helpers only this feature's tests use live in its Tests/Support

## [1.3.111] - 2026-10-28
- Base-clean: app-check keys and the levels menu gate are this feature's registrations

## [1.3.110] - 2026-10-28
- Base-clean: the base lists no reward type or retired gate of its own (registered here), generic panel class names, tests moved in

## [1.3.109] - 2026-10-28
- Base-clean: feature texts moved out of the base language files, small provider registrations

## [1.3.108] - 2026-10-27
- Converge migrations of 2026-10-29 are declared legacy so the feature installs on its own

## [1.3.107] - 2026-10-27
- Schema baseline, replays, converge migrations, install fixes

## [1.3.106] - 2026-10-27
- The presence sessions table migration is guarded

## [1.3.105] - 2026-10-27
- Dead code, files, dependencies and tables follow the features

## [1.3.104] - 2026-10-27
- Lang, scheduled commands, supervisor files, test names and base-only wording follow the features

## [1.3.103] - 2026-10-27
- Base-clean final pass: feature code and words that lived in the base moved to the features; lang, docs and fixtures follow

## [1.3.102] - 2026-10-27
- Base-clean integration: lang groups, users columns, portal vocabulary and config seams moved into the features

## [1.3.101] - 2026-10-27
- Base clean final: public files, lang keys and helpers of the feature moved here from the base (no behaviour change).

## [1.3.100] - 2026-10-27
- Base clean final merge: the feature calls, slots and moved classes of the base clean-up waves (no behaviour change).

## [1.3.99] - 2026-10-27
- The room ports (presence, directory, stage, chat rooms, repository, box, stream PK), the stream engine, the in-room frame push, the room tabs/effects/exceptions moved in from the base; the engine ban and unban are now the rooms' ban hooks (same order, same steps).
- Base clean: declares its protected settings keys (MoneyKeyGuardService::protect), owns the transfer floor, target rate key and withdrawal rate it used to read from Common; places region and country senders of official messages; room members scope
- Base clean: rooms card, hidden columns, membership rows, room card and ware reads registered by their features
- ConstrainsRoomsToPortal: the portal room scope hooks ask the regions feature calls (no narrowing without it).
- The global banner fires the base Ticker event; no longer requires realtime_server.
- Reads the base-clean ports from their owning features (new namespaces, optional link declared, inert stand-ins from the owner's Ports::fallbacks()); no behaviour change.
- User hub cleanup 10-27: macros, statistics, rooms tab and list slots moved to their features; call sites and tests follow
- The room-owner pickers, the room part of the me answer and the room relations of the user screens moved here from the base.
- Base clean wave A: ports, helpers and exceptions that only this feature used moved here from the base (namespaces and references updated).

## [1.3.91] - 2026-10-27
- The level card, the level-up message, the target message, the VIP grant message, the room-boom prize step and the UserCommon forwarders moved to their owners (no behaviour change)

## [1.3.90] - 2026-10-27
- Tests name the classes at their new homes.

## [1.3.89] - 2026-10-27
- The my-store room salary test loads the section directly (the load moved to the store).

## [1.3.88] - 2026-10-27
- The charges ledger (Charge, ChargeInvoice) and the coin-movement code that read it (CoinMovement*, ChargePartyPresenter, ChargeActors, ProfileChargeTab, the charge portal traits and screen, the actor show pages) live in Wallet; the base names none of them (FeatureModels 'charge', the User charges relation).

## [1.3.87] - 2026-10-27
- The user_settings switches belong to their features: each declares its column (Database/user-settings-columns.json, UserSettingColumns), starts a new row at its default and answers its own key; the base keeps the row only.

## [1.3.86] - 2026-10-27
- The VIP card is asked as FeatureCalls vip.card (no behaviour change)

## [1.3.85] - 2026-10-27
- VIP card questions via MembershipCard; DayCount/PackDuration/VipDuration split; messages of this feature moved out of the base CustomNotification (no behaviour change)

## [1.3.84] - 2026-10-27
- The shared room-list cache config moved in from the base.

## [1.3.83] - 2026-10-27
- The User Reports page and the report API moved out to the new user_safety feature (Modules/UserSafety).

## [1.3.82] - 2026-10-27
- Calls the in-room data channel through the new room_data feature (Modules/RoomData) instead of the base's Common::sendToStream*; requires room_data.

## [1.3.81] - 2026-10-27
- Models of this feature moved in from app/Models (namespaces only); the in-room data channel is carried here (RoomDataChannels).

## [1.3.80] - 2026-10-27
- is_in_live of a user row is registered from here; User.php no longer defines it.

## [1.3.79] - 2026-10-27
- Installs on a fresh base through the installer: the 2026-10-29 menu repair (or the guarded rename) of this module is listed in slots.data.legacy_migrations, so the destructive-migration check no longer stops the install.

## [1.3.78] - 2026-10-27
- The rooms and gifts canary-gate tests live here (split from the base test).

## [1.3.77] - 2026-10-27
- Tests of this feature moved in from tests/ (names unchanged)

## [1.3.76] - 2026-10-27
- Tests that named this feature moved in from tests/ (namespaces and paths only).

## [1.3.75] - 2026-10-27
- Tests that named this feature moved in from tests/ (namespaces and paths only).

## [1.3.74] - 2026-10-27
- Tests of this feature moved in from tests/ (names unchanged)

## [1.3.73] - 2026-10-27
- The Hindi, Indonesian, Turkish and Urdu language files and texts were removed; the base ships Arabic and English only.

## [1.3.72] - 2026-10-27
- Its users columns now live in its own Database/users-columns.json. Its dashboard card URLs are registered here.

## [1.3.71] - 2026-10-27
- The personal block left the room entry and the room search (each feature keeps its own).

## [1.3.70] - 2026-10-27
- Users balances renamed with no alias: users.di is users.coin_balance, users.coins is users.diamond_balance.

## [1.3.69] - 2026-10-30
- rooms.room_intro is renamed room_description (migration 2026_10_28_000002); the socket key roomIntro is now roomDescription.

## [1.3.68] - 2026-10-27
- Reserves the room profile's own tabs; clearAgencyCache is asked through the agencies feature call.

## [1.3.67] - 2026-10-30
- The gift and lucky-gift requests, the gift banner and the lucky win banner name the place place_id (room_id is refused).
- Reads the wallet's classes from their new home (Wallet module) and keeps its tests in its own Tests folder: same code, new namespaces.

## [1.3.66] - 2026-10-30
- receiver_level replaces reciver_level in the room user, visitors and top-user resources.

## [1.3.65] - 2026-10-26
- The feature's tests moved from tests/ into Modules/VoiceRooms/Tests (file names and test names identical; only the namespace and paths changed).

## [1.3.64] - 2026-10-26
- The feature's tests moved from tests/ into Modules/VoiceRooms/Tests (file names and test names identical; only the namespace and paths changed).

## [1.3.63] - 2026-10-26
- PrivilegeGate (the VIP privilege reader) lives in the VIP feature; Inventory and VoiceRooms ask it through the vip.privilege_* / vip.kick_protected / vip.ban_protected calls (false without VIP).

## [1.3.62] - 2026-10-27
- Merge of parallel releases of this feature; the notes below are kept as written.

## [1.3.61] - 2026-10-26
- The API replies carry uid and id only (public_id / base_id are gone); the draw of the UID belongs to the UID add-on.

## [1.3.60] - 2026-10-27
- Merge of parallel releases of this feature; the notes below are kept as written.

## [1.3.59] - 2026-10-27
- The room profile's sender, receiver and visitor pickers are the kit's remote-select; their select2 scripts are gone.
- Merge of parallel releases of this feature; the notes below are kept as written.

## [1.3.58] - 2026-10-27
- Merge of parallel releases of this feature; the notes below are kept as written.

## [1.3.57] - 2026-10-27
- room-vips (the redirect of the old room-level page) closes with the room levels screen: declared here (guard_paths), no longer in config/feature_screens.php.

## [1.3.56] - 2026-10-27
- room-vips (the redirect of the old room-level page) closes with the room levels screen: declared here (guard_paths), no longer in config/feature_screens.php.
- Merge of parallel releases of this feature; the notes below are kept as written.
- Owns the room owner's earnings-to-coins conversion (service and endpoint) that the charging service carried.

## [1.3.55] - 2026-10-27
- The admin screens, registrations and commands of this feature follow the panel kit and the nav_tab / observer / command moves (re-signed after the uid rename).
- Re-signed after merging the uid codemod with the panel-on-the-kit views of this release (the views of this feature that moved onto the kit keep the uid wording); no behaviour change of its own.

## [1.3.54] - 2026-10-27
- The public number of a user is uid (users.uuid renamed by the rollout migration 2026_10_28_000000); names, keys and texts that said uuid follow; no other change.

## [1.3.53] - 2026-10-26
- Its own texts (Arabic and English) now live in this feature's lang files instead of the base's.

## [1.3.52] - 2026-10-27
- Merge of two parallel releases (the move of base files into this feature and a second change); the notes below are kept as written.

## [1.3.51] - 2026-10-27
- The clean-up of the never-uploaded pk_background config value is this feature's seeder now (PkBackgroundAssetFixSeeder, in slots.data.seeders). The test-account activity commands sim:engine and sim:activity (script-driven room activity, test servers only) moved here from the base's app/Console/Commands, unchanged.

## [1.3.50] - 2026-10-27
- The clean-up of the never-uploaded pk_background config value is this feature's seeder now (PkBackgroundAssetFixSeeder, in slots.data.seeders). The test-account activity commands sim:engine and sim:activity (script-driven room activity, test servers only) moved here from the base's app/Console/Commands, unchanged.
- Merge of two parallel releases (the move of base files into this feature and a second change); the notes below are kept as written.

## [1.3.49] - 2026-10-27
- The room factory moved here from the base database/factories (Database/Factories/RoomFactory.php in this module); no behaviour change.
- More readers of the user's picture (nullsafe chains) ask the avatar place (App\Support\Avatar::of).

## [1.3.48] - 2026-10-27
- The supervisor program(s) of its queue(s) are this feature's: Modules/VoiceRooms/deploy/supervisor/jobs/ and workers/ (the same flags as the base file they came from), gathered by docker/collect-module-supervisor.php when the module is enabled; the base's supervisor files no longer name them.
- The picture of a user is asked of the avatar place (App\Support\Avatar::of) instead of reading the profile row; same picture when the profile feature is installed.

## [1.3.47] - 2026-10-27
- The rooms followed people have open (the followed-rooms list) are built by this feature, no longer by the base user repository.
- Its broadcast channels (room-{roomId}, room-{roomId}-{userId}, enter-user-room) are registered from Modules/VoiceRooms/Routes/channels.php, no longer from the base's routes/channels.php.

## [1.3.46] - 2026-10-26
- Re-applied on the current base: the follow and visit interfaces live in the social add-on (Modules\Social\Api); the numbers ask Social::graph() and Social::visits(); the social feature is an add-on of the profile.
- The migration that adds lifted_at and lifted_by to bans_rooms moved here from the base's database/migrations (same name, same bytes, so the migrations table still says Ran).

## [1.3.45] - 2026-10-27
- Declares the moved migrations and re-signs after the base files that only this feature used moved here.

## [1.3.44] - 2026-10-27
- A gift to a voice room no longer dies on a server without the charisma add-on: the gift send's reads name `rooms.charizma_status` only where the column exists (the add-on adds it) and the room's charisma is off where it does not (`EloquentGiftRooms::columns`).
- `2026_10_04_220000_add_lifted_columns_to_bans_rooms` (it only touches `bans_rooms`, the rooms' own table) moved here from the base's `database/migrations`, same name and bytes, listed in `legacy_migrations`.

## [1.3.43] - 2026-10-27
- Step E2/E3 of the live/rooms split: the rooms are audio rooms only. `type = 'live'` is gone from the lists (`RoomRepository`), the search (`RoomDirectory`), the dashboard cards (the live-room tiles), the create and the enter paths (`enterLiveRoom`, the live ban answer, the live branch of `RoomController` and `EnteranceController`), the occupancy reconciler and `rooms:sync-occupancy` (no `is_broadcasting`), the engine webhook (no owner-left broadcast flag) and the payloads (`mine` and `getUserRooms` no longer carry a `live` key; the enter payload no longer carries `is_live`, `live_viewers_total`, `live_taps_total`). A request that names `type=live` is refused (`Room type not matched`). `UpdateRoomTypeSeeder` (the one-off that turned old types into live) is deleted. The streams are the live feature's: `api/live/streams/*`.

## [1.3.42] - 2026-10-25
- Reads the coin-log, exchange-log and coin-report classes from the wallet (moved in from the base, same code).
- The rooms found by the app search are added to the search answer by this feature (the search_sources place); the base answers the users alone.

## [1.3.41] - 2026-10-27
- The room cards ask the user payload for the owner's country card (no longer the base's CountryResource).

## [1.3.40] - 2026-10-27
- Step E of the live/rooms split (first part): the rooms no longer answer `rooms.live_room_of` / `rooms.live_rooms` (the live feature answers `live.*` from its own table) and no longer give users the `ownerLiveRoom` relation. The rest of the live code in the rooms (type 'live' in the lists, the enter and create paths, the occupancy reconciler) goes in the next parts.

## [1.3.39] - 2026-10-26
- Re-signed after the base batches were merged together (the moved views, tests and places of this release); no behaviour change of its own.

## [1.3.38] - 2026-10-26
- The texts only this feature uses live in its own language files (moved from the base language files, wording unchanged).
- The restore-live-tables migration's test lives with the migration (Modules/VoiceRooms/Tests), reads what down() drops from the migration, and checks that a table whose owner feature is not installed is not planted; no code change.
- Tests of this feature that failed on a base installed alone moved into the module (Modules/VoiceRooms/Tests) and follow the code where it is now; no code change.

## [1.3.37] - 2026-10-25
- The restore-live-tables migration's test lives with the migration (Modules/VoiceRooms/Tests), reads what down() drops from the migration, and checks that a table whose owner feature is not installed is not planted; no code change.

## [1.3.36] - 2026-10-25
- Tests of this feature that failed on a base installed alone moved into the module (Modules/VoiceRooms/Tests) and follow the code where it is now; no code change.

## [1.3.35] - 2026-10-26
- Re-signed after the base batches were merged together (the moved views, tests and places of this release); no behaviour change of its own.

## [1.3.34] - 2026-10-25
- Tells the mic seats by named events (voice_rooms.mic.seated / seat_left / left, voice_rooms.room.left), asks a room entry's couple pairs by couples.room_pairs and its user lists by levels.list_badges (FeatureCalls) instead of the base's CoupleSeats contract and ProfileRelationsService, which left the base; same behaviour.

## [1.3.33] - 2026-10-25
- The room users of an owner's room are called directly by its room resources (the base has no helper for them); the app-check flag of the room PK switch (is_pk_room_active) is its own VersionPayload part.

## [1.3.32] - 2026-10-26
- No longer lists the word filter as an optional feature: it is the base's own now.

## [1.3.31] - 2026-10-24
- The translation key "Interested" (the rooms tab filter) moved here from the base's resources/lang/<code>.json (ar, en, hi, id, tr, ur); same texts.

## [1.3.30] - 2026-10-24
- The room image constants (`PK_IMAGE`, `BACKGROUND_IMAGE_MODE_8`, `CINEMA_IMAGE`) are class constants of `Room` now instead of global constants of the base's helpers; the same files.

## [1.3.29] - 2026-10-24
- Requires the realtime server feature (`realtime_server@^1`): the Third Party tab that chooses who gets the chat messages and the gift/game banners over the realtime server left the base for that small shared feature, so installing this feature installs it first. Behaviour is unchanged.

## [1.3.28] - 2026-10-23
- The panel's Default App Screen Settings offer this feature's tab through PanelSlots 'default_screen.option' (registered here) instead of the base naming it; translation keys only this feature uses moved here from the base's resources/lang.

## [1.3.27] - 2026-10-23
- Classes of this feature that lived in the base's app/ moved here (same behaviour; references updated).

## [1.3.26] - 2026-10-23
- Its replay wrappers load the replay helper from database/migrations/support/ by path (it ships with the migrations; a migration names no app code).
- `DefaultRoomCategorySeeder` (the starter room categories) and `RoomMaxAdminSeeder` moved here from the base's database/seeders; the first is declared in `slots.data.seeders`.

## [1.3.25] - 2026-10-23
- The translation keys only this feature's code uses moved from the base's resources/lang/<code>.json into this module's Resources/lang/<code>.json (same texts, every language): the translator reads them while the feature is enabled, and a base installed alone carries none of them.

## [1.3.24] - 2026-10-23
- Drops the replay of the base's `create_user_presence_sessions_table` added in the previous version: that table is the base's.

## [1.3.23] - 2026-10-23
- Replays, on this feature's tables only, the base migrations of after its first create that touched those tables on a build with every module on (index fixes, user id widenings, double-to-decimal/bigint conversions, dead schema drops): a feature installed later on a base installed alone gets the same schema. A no-op on every server that already had the feature and on a build with every module on.

## [1.3.22] - 2026-10-23
- `2026_05_05_084856_add_columns_to_profiles` adds `profiles.avatar_thumb/_medium/_large` only when missing (a base installed alone already has them: the base ensures them since 2026-10-21), and neither it nor `2025_06_29_131626_create_image_size` drops those base columns on the way down. `2026_05_18_052949_optimize_status_type_columns` converts `user_unions` (dropped by the base) and `record_room_games` (the games feature's) only where those tables are there. `2026_05_25_000001_add_performance_indexes` indexes `family_user` (the families feature's) only where it is there and not indexed yet. `2026_09_16_120000_restore_live_feature_tables` restores a table of another feature (the silver, wallet, payment, room target, admin position and games-utd tables) only while that feature's module is installed, and its down() drops only the rooms' own tables: installing the rooms on a base without those features no longer plants their tables, and removing the rooms no longer drops them. `2026_05_18_053056_optimize_varchar_lengths` no longer shortens the users columns: they are the base's (its new `2026_10_23_210000` gives every server the same shapes). A rooms feature installed on a base installed alone now installs cleanly.

## [1.3.21] - 2026-10-23
- The filter-rooms picker (`filter-rooms`, legacy), the room pickers (`api/search/owner-rooms`, `users7`), the room-subcategories picker, the `room-vips` aliases, `rooms/{room}/pin`, `update-rooms` and `update-rooms-microphone` are registered by this feature instead of the base route files; same uris, names, verbs and middleware (the full route table of a build with every module on is unchanged). A base without the feature has none of them.
- Requires `wallet@^1`: the coin ledger (`user_coin_logs`, the company wallets, the credit/debit services) is the wallet feature's since 2026-10-23 (the wallet is not the base); a base installed alone has no ledger.
- Thirteen base migrations that also touch the rooms' tables (the index fixes and drops, the bigint widening of the user references, the dead columns of rooms and profiles, the dead gifts and lucky schema) are replayed right after the feature's own creates (`BaseMigrationReplay`, a no-op on a build with every module on and on a server that already ran them): a feature installed later on a base installed alone gets the same schema as a build with every module on.
- `2025_06_29_131626_create_image_size` adds `profiles.image_size` only when the column is not there yet (a base install already has it); same schema.
- `UpgradeRoomLevelServices` (the room level-up) moved in from the dissolved Public module (`Modules\VoiceRooms\Services\UpgradeRoomLevelServices`); same behaviour.
- `2025_08_03_091633_add_indexes_to_tables` and `2025_08_05_075309_add_indexes` index `packs` (the inventory feature's table) only when that table is there; a server without the inventory installs the rooms cleanly. Same schema where it is.

## [1.3.20] - 2026-10-22
- The Rooms dashboard tab registers its loaded-flags in `window.dashboardLoadedFlags` (roomsActivity, roomsDistribution, roomStats, avgSessionDuration) instead of resetting them itself on pjax: the base's dashboard resets whatever the features list.

## [1.3.19] - 2026-10-22
- The engine webhook (`api/utd-stream-webhook`) adds itself to the maintenance exceptions (`MaintenanceExcept`), so the base list no longer names it.

## [1.3.18] - 2026-10-22
- The engine secrets (`voice_rooms.utd_stream.app_key|server_secret|callback_secret`) are guarded by the rooms' own settings rule (`EngineSettingsRule`, registered as `voice_rooms_engine`): a blank write never wipes them and a generic settings writer never writes them.
- The engine client's tunables moved in from the base: `Config/stream.php`, merged as `voice_rooms.stream` (`base_url`, timeouts, retries, seat probe); `StreamSettings` no longer falls back to the old `configs` rows (a migration moved them).

## [1.3.17] - 2026-10-22
- The app-check payload carries the engine's public side from the rooms' own settings: the flat keys `utd_stream_app_id`, `utd_stream_app_key`, `utd_stream_host` (older apps) and the same three under `voice_rooms` (never the secrets). The base no longer writes them.

## [1.3.16] - 2026-10-22
- Its migrations moved in from the base (same names, same bytes): 2022_11_27_014958_create_mics_table.php, 2026_05_14_064136_create_streaming_room_sessions_table.php, 2026_05_14_064138_create_streaming_participant_sessions_table.php, 2026_05_14_064140_create_streaming_tracks_table.php, 2026_05_14_064142_create_streaming_analytics_table.php, 2026_05_14_070015_add_total_messages_to_streaming_analytics_table.php. Tables declared: mics, streaming_room_sessions, streaming_participant_sessions, streaming_tracks, streaming_analytics.

## [1.3.15] - 2026-10-22
- The room ban types (`enter_rooms`, `open_room`, `mic`) carry an icon and a help line for the base's ban form; the help lines are in `Resources/lang/<locale>.json` (ar, en, hi, id, tr, ur; the other languages show the English line).

## [1.3.14] - 2026-10-22
- Declares the Room Levels page's permissions (`browse/create/delete/edit/show-room-vip`, category Room, admin) in feature.json: the base seeder skips them and they are planted at install.

## [1.3.13] - 2026-10-22
- Re-signed: other features' edits to this module's files (ban restrictions, translations). Behaviour is unchanged.

## [1.3.12] - 2026-10-22
- Re-signed after other features' changes to this module's files (the ban list / ban resources the base's ban restrictions touch). Behaviour is unchanged.

## [1.3.11] - 2026-10-22
- The engine (UTD Stream) client is this feature's: `UtdStreamEngine` implements the base port `App\Contracts\StreamEngine` (the old `UtdStreamTrait`, now deleted; the base binds `NullStreamEngine` without the rooms). Its settings are the rooms' own (`voice_rooms.utd_stream.base_url|app_id|app_key|server_secret|callback_secret`, read by `StreamSettings`, falling back to the old `configs` rows until they are moved), edited in the Room Settings page (new section, `POST room-settings/stream`).
- The engine's webhook route (`POST api/utd-stream-webhook`), its signature middleware (`verify.utdstream.webhook`, registered here) and the token route (`POST api/.../stream/token`) moved in from the base's route files.
- The `make-top` switch (every room list puts the chosen rooms first) is this feature's: `POST admin/rooms/make-top` (`RoomController::makeTop`), platform administrators only.

## [1.3.10] - 2026-10-22
- `word_filter` is declared optional: the rooms clean the chat through the word filter when it is installed and show the text as it is without it (the app's `BadWordsPort`).

## [1.3.9] - 2026-10-22
- The UTD Stream credentials card is the base's (engine infrastructure, like the Realtime tab): the rooms register no card and carry no copy of its view.

## [1.3.7] - 2026-10-22
- The Room Levels page (`room-levels`, `RoomVipController`) moved in from the base; it runs on the rooms' own `RoomLevelTier` entity (type 4 only) and is declared in `panel_screens` (admin and preview), no longer in the base's portal_screens / feature_screens.
- The room profile no longer names the bag: its default tab is `admins` (the old `packs` default matched no tab of this page).

## [1.3.6] - 2026-10-22
- Views that only the rooms use moved in from the base: `room_profile` (+ its css), `admin/room_settings`, `admin/partials/mic-image`, `admin/grid/users/RoomsChange`; they are drawn as `voice_rooms::...`. The Rooms dashboard tab keeps its widgets here (`avg_session_duration_chart` too) and defines `window.dashboardTabInit.rooms` for the base's generic tab hook.

## [1.3.5] - 2026-10-22
- The Rooms tab of the dashboards is this feature's (`PanelSlots dashboard.tab` key `rooms`, view `voice_rooms::dashboard.rooms_tab`); its widgets (`room_stats`, distribution, activity, average session) moved in from the base. A server without the voice rooms has no such tab.
- The rooms' scheduled tasks (`app:reset-top-room-rank`, `update-room-ban`, `rooms:probe-seat-mirror`, `rooms:sync-occupancy`, the hourly `ExpireRoomBans`) are registered by this provider, no longer by the base Kernel: a server with the feature off schedules none of them.
- Migration `2026_10_22_100000_add_the_live_times_uid_created_index` makes `idx_lt_uid_created` on `live_times(uid, created_at)` (idempotent; the base migration only did it when the table existed).
- New port `RoomStreamJobs` (+ `NullRoomStreamJobs`): the stream command no longer names the PK add-on's factory. `RoomPks::runningStatuses()` answers the banner cards' PK state, so the provider no longer reads the `pks` table. The two PK entries of `Support/MovedClasses` are the PK add-on's own registry's.
- The `room-target` panel keys are declared in `RoomTarget`'s feature.json (see its changelog).

## [1.3.4] - 2026-10-22
- Files of this module were changed by another feature's clean-r3 patch (a dashboard card, a port rename); re-signed. Behaviour is unchanged.
- Closing the day's mic timer adds its seconds to the engine's month usage by one atomic UPDATE (`increment`), not `+=` and save() (two hosts leaving at once lost seconds; `MicCloseCountsEverySecondTest`).
- `HostingHours::windowTotals` answers the hours as the log keeps them (a decimal string): the salary engine prints them. Behaviour is unchanged.
- `HostingHours::hoursByUserWindows` answers any number of per-user windows in ONE statement (the agency profile screens count their queries per page).
- No file outside this feature names `live_times` or `LiveTime` any more: the old agencies names are gone (no alias). `HostingHours` gained the typed reads the agencies, the user grids and the dashboards needed (hoursTotal, daysOnDate, hoursOnDateInWindow, daysInMonthForUsers, hoursInMonthForUsers, dailyHours, hoursByUserWindows, qualifiedDaysInMonth, busiestHourToday).
- The user relations `liveTime`, `UserliveTime` and `liveTimes` (the mic hours of a user) are registered here (`registerHostingRelations`), not by the agencies.
- The cards `peakHours`, `topUsersData` and `topUsersVisits` of the dashboards (they read the mic-hours log) are registered here with the other rooms cards.
- `LiveTimeRepository` keeps only what `MicService` asks (create, today's hours, the open timer).
- The mic hours (`live_times`) are this feature's: the `LiveTime` entity and `LiveTimeRepository` moved in from the agencies (the old names keep answering through `Support/MovedClasses`), and the table with its three single-table migrations is declared here (`tables`, `legacy_migrations`).
- New base port `HostingHours` (closeTodayTimer, hoursToday, hoursBetween, hoursInMonth, hoursOnDate, daysWithHoursUpTo, windowTotals, removeMonth, activeOwnersByPeriod), answered by `EloquentHostingHours`; `NullHostingHours` without the rooms. The agencies, the dashboards and the end-of-day timer read the mic hours through it.
- The `averageActiveRooms` dashboard card (the ten hosts with the longest average session) is registered here with the other rooms cards.
- The dashboards' Rooms tab is ready here as views (`voice_rooms::dashboard.rooms_tab` with the room counters, the distribution and the activity charts); the base keeps drawing its own copy until its `dashboard.tab` slot takes this one. The view namespace `voice_rooms` is registered.
- The owners-who-went-live count of the rooms activity card comes from the base port `LiveSessions` (the live feature answers it; `NullLiveSessions` without it: every count is zero) instead of reading `live_times`.
- The rooms cards of the dashboards (rooms activity, distribution, room stats, most gifted rooms) are registered by this feature as `dashboard.card` slots (`RoomDashboardCards`); the base dashboards no longer read `rooms` for them, and without the rooms their URLs answer 404. The owner's own dashboard still counts every room; a region or a country counts the rooms whose owner lives in its countries.
- Behaviour with the feature installed is unchanged.
- New add-on `special_message` (was the chat's yellow banner): the enter-room payload carries its price (`special_message_coin`) only while the add-on is installed (through `FeatureCalls`); the room-settings key `special_bar_coin` is `special_message_coin`; the add-on table of the FEATURE lists it.
- Behaviour with the add-ons installed is unchanged apart from those names.
- Clean separation: the rooms no longer name the PK add-on. A port, `Modules\VoiceRooms\Contracts\RoomPks` (`NullRoomPks` without the add-on), answers "the PK running in a room", mirrors the seats into it, hands it a gift score and closes it when the room goes offline.
- `Room::pks` and `Room::lastPk` moved to the PK add-on (it registers them on `Room`; without it they read as none, like the other add-on relations). The panel room profile no longer renders a PK tab: the add-on registers its own through `RoomProfileTabs`.
- Dropped the dead import of `TaskStreamService` (the live team-PK feature) from `RoomRepoService`, and the unused `Room::totalRoomGifts` relation.
- One `changeBackground` frame builder (`ChangeRoomMode`) instead of six copies in the rooms code, the PK controller and the cinema job.
- `HandlingRoomStreamRequests` and `RoomJobClass` (the lucky-gift PK pipeline) moved to the PK add-on; `Support/MovedClasses` now lists only the rooms' own classes, each add-on keeps the old names of its own.
- `Support/MovedClasses` now lists only the rooms' own classes, each add-on keeps the old names of its own.
- Answers the base port `RoomStage` (`EloquentRoomStage`, from the lucky-box owner's patch) so the lucky box reaches a room without naming this feature.
- Two legacy index migrations (`2025_08_03_091633`, `2025_08_05_075309`) no longer name the lucky-box tables: `ensure_the_luckybox_indexes` of the lucky box creates those indexes.
- Dropped the commented-out `getBoxes` block of `EnterRoomCollection`.
- Behaviour with the add-ons installed is unchanged.
- Answers `FeatureCalls` `rooms.member_room` (the room an owner runs and whether the asking user is in it): the VIP wabble pop-up asks it instead of naming the room repositories. Nothing else changes.
- The room service and the provider take the room repository through the base port (with the base cleanup). Behaviour is unchanged.
- The user's and the country's room relations are registered here (`UserRoomRelations`), the now-room card and current room id are user payload keys (`NowRoomCard`, `NowRoomResource` moved in), and `RoomRepoInterface` is back in the base as the port. Behaviour is unchanged.
- Answers the chat's port `App\Support\Rooms\RoomsForChat` (`Services/EloquentRoomsForChat`): the room card a conversation header shows. Without the rooms the base binds `NullRoomsForChat`: no room is shown.
- The rooms screen that the country and region portals show now belongs to this feature: `CountryPortalRoomController`, `RegionPortalRoomController` (declared in this `feature.json`) and the shared `PortalRoomsController`. They moved here from the administrative positions; the routes, the permissions and the behaviour are the same.
- Registers what the country page shows of the rooms (`AreaSources`): the number of rooms of the country's users and the busiest rooms of the last 30 days.
- Reads the items catalogue through the `\App\Contracts\WareCatalog` port (typed questions) instead of naming the bag's classes: nothing outside the bag names `Ware`, its repository or its pickers any more. Behaviour is unchanged.
- Listens to `App\Events\Users\MicWaveChanged` (the bag dispatches it when a speaking wave is put on or taken off) and sends the `micWaveChanged` frame to the room the user is in: `MicWaveRoomNotifier` moved here from the bag, which no longer names the rooms.
- Answers the new base port `RoomStage` (find a room, its banner card and list card, send a frame into it, the room model class) so the lucky box reaches a room without naming this feature. Behaviour is unchanged.

## [1.1.2] - 2026-10-21
- The changelog listed a 1.0.0 that was never signed or released (the first release is 1.1.0); its notes are kept below and the entry is gone. Behaviour is unchanged.
- First version as a feature of its own (the rooms were part of the base before).
- Routes: the rooms API (rooms, seats, categories, room settings, room countries, room level badges) moved from `routes/api.php` to `Routes/api.php`, same uri, middleware and order, now under `appFeatureEnable:voice_rooms`.
- Panel: the screens (`rooms`, `categories`, `room-mic`, `bans-rooms`, `room-settings`, admin and preview), their menu rows under "Rooms & Live" and their legacy permissions are declared in `feature.json`; the base seeders, the portal screen registry and the core screens list no longer carry them. A migration records the rows a server already has as the feature's own.
- Data: 53 migrations that create or change only room tables moved in (same name, same bytes, so the `migrations` rows stay Ran). Eight migrations that also touch other features' tables stay in the base.
- Switch: `app_features.voice_rooms`, opened by migration on a server that already has rooms, closed on a fresh install until `feature:open`.
- Add-ons closed with it: `music`, `emoji`, `room_boom`, `charizma`, `room_target`, `room_cinema`, `pk_room`, and the six seat-mode add-ons (`room_mode_party`, `room_mode_12`, `room_mode_date`, `room_mode_22`, `room_mode_8`, `room_mode_cp`): a mode other than the default layout exists only while its add-on is installed (`RoomModeService::modes()`).
- Not closed in this version: quick games (app only, inside the games feature). The room classes are still under `app/` (claimed by the feature), moving them needs the queue drained first (queued jobs carry the class name).
- Behaviour with the feature installed is unchanged.

## [1.1.1] - 2026-10-21
- Names the classes it uses by their new place (the agencies, inventory and rooms classes moved out of `app/`; the old names still resolve through an alias, but a type-hint, a `use` or a `::class` is read as written). Behaviour is unchanged.
- Migrations that altered this module's tables moved in from the base (same names, same bytes, listed in `legacy_migrations`): a base-only migrate stopped on them. The base columns they also added are back in the base as one guarded migration. Behaviour is unchanged.
- Stale class names fixed.

## [1.1.0] - 2026-10-20
- Separation completed: every room class (controllers, services, models, jobs, commands, panel controllers: 136 in all) moved from `app/` into the modules, with `class_alias` under the old names (`Support/MovedClasses`, a lazy autoloader), so jobs already in the queue keep working. The app side of every add-on is its own feature folder registering into the room's places (`api.dart`).
- Behaviour with the feature installed is unchanged.
