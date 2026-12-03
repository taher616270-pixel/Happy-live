# Changelog: profile

## [2.11.47] - 2026-12-01
- Profile header update in the app (تحديث رأس البروفايل في التطبيق): repack of the feature so that the app part it ships is the current one (`nuo_header.dart` and its test were older than int in 2.11.46, which is published and cannot be replaced). No server code changed.
- Comment in `PersonalData/Entities/Country.php` reworded to give its reason (name and e_name are both NOT NULL) instead of calling the columns "legacy": `ProfileCommentsAreNotStoriesTest` is green again. Comment only, no behaviour change.

## [2.11.46] - 2026-11-30
- Test `ProfileNeverNamesPalestineTheTerritoriesTest`: the old ICU names of Palestine («الأراضي الفلسطينية», "Palestinian Territories") may not return as data in any file of the profile (the rewriting migration, tests, changelog and comments are exempt).
- Removed the dead `welcome` text (`profile::api.welcome`, «مرحبا :name فى :app_name» / "welcome in :app_name") left from the welcome notice that `2026_11_16_100000` removed: nothing in the server or the app calls it, and the translation importer refused the pair (`:name` in Arabic only). `lang/ar/api.php` and `lang/en/api.php` held only that key, so both files go; `api.welcome` is out of `lang-moves.json`. Test: `ProfileHasNoDeadWelcomeTextTest`.

## [2.11.45] - 2026-11-30
- Palestine is named Palestine in every language, never "the Palestinian territories" (owner rule, KB: «Israel is not a country, there is Palestine only»). `WorldCountriesSeeder` takes the names of PS from its own list (`FIXED_NAMES`, the 20 languages of `Country::NAME_LOCALES`: فلسطين, Palestine, Palestina, 巴勒斯坦, Palestin, Filistin, Палестина...) instead of ICU («الأراضي الفلسطينية», "Palestinian Territories", 巴勒斯坦领土, Wilayah Palestina...), and its English dataset name is "Palestine".
- Migration `2026_11_30_100000_name_palestine_palestine_in_every_language`: on the row `iso = 'PS'` (never by id), `e_name`, `name`, every language of `translations`, the translation page's key and values, and the text columns `profiles.country`, `form_requests.country`, `additional_infos.country` take our name, ONLY where the value is, whole, ICU's old name in that language (ICU 72's list plus the server's own ICU): a hand edit stays, a row that already says Palestine is not touched. The old values are written to `storage/app/oneoff/palestine-names.<time>.json` before any change (no file, no change); `down()` puts them back where they still hold the new name. Nothing is deleted. Test: `PalestineIsNamedPalestineTest`.

## [2.11.44] - 2026-11-29
- `MoveIsraelRowsToPalestine` (review of 2.11.43): base tables only (views skipped); every number column that holds a countries.id (foreign key to `countries.id`, `country_id`, `*_country_id`, `old_country`: so `home_carousel_displays.booked_country_id` and `change_country_requests.old_country` too); where a unique key (`region_countries.country_id`) already holds Palestine the Israel link row is deleted instead of failing `feature:upgrade`; the text columns `profiles.country`, `form_requests.country`, `additional_infos.country` (IL, ISR, the flag, Israel) become the Palestine one. People the old migration cleared to NULL stay NULL. Tests: the unique-key case, the other column names, the text columns. Needs a release signature.

## [2.11.43] - 2026-11-29
- Upgrade task `MoveIsraelRowsToPalestine` (owner order, tracker 162: Israel is not shown anywhere): every `country_id` of every table that still points at Israel (a row the migration `2026_11_02_100000` kept) is pointed at Palestine (PS), then the Israel row is deleted, in one transaction, nothing else deleted; no Palestine row = the Israel row becomes it in place; a unique key Palestine already holds fails the task with the table named. Test: `MoveIsraelRowsToPalestineTest`. Needs a release signature.

## [2.11.42] - 2026-11-29
- The friend search (`search/user-friends`, the CP send sheet) now finds a friend by the special id he wears and by the one he changed away from, through the `DisplayId` port (ids up to 20 letters), still among friends only. It no longer matches the internal `users.id` (rule 11-05). Tracker 142.

## [2.11.41] - 2026-11-27
- App text: the Arabic of `LV.{level}` (the level badge of the Nuo «me» profile), in `Resources/i18n/app/ar.json`, so a client without RoomBoom shows it in Arabic.

## [2.11.40] - 2026-11-27
- App text: the Arabic of 'Recharge for the first time' (the first-recharge badge of the Nuo «me» profile), in `Resources/i18n/app/ar.json`.

## [2.11.39] - 2026-11-27
- App text: the Arabic of 'Not obtained' (the Nuo «me» profile, a badge or level the user has not got yet), in `Resources/i18n/app/ar.json`.

## [2.11.38] - 2026-11-25
- App text: the Arabic of 'Broadcaster Center' (the Mico «me» page), in `Resources/i18n/app/ar.json`.

## [2.11.37] - 2026-11-24
- Arabic for «Recharge» and «Withdraw» (the two pills of the Snapy «me» page).

## [2.11.36] - 2026-11-24
- New FeatureCall `social.followed_of(userId)`: the ids of the people the user follows, newest first, one read, at most 500 (`SocialServiceProvider::FOLLOWED_OF_MAX`; `SocialGraph::followedIds` takes an optional `$limit`, cut in the query). `[]` for a user who follows nobody. Used by the live-streams Follow tab.

## [2.11.35] - 2026-11-20
- Tests only: the same user uploading the same picture twice (the sign-up upload, the photo posted with a user save, the app's profile update) gets another address each time, from requests that loaded the user before either upload; /storage is served immutable for 30 days, so an address reused would show the old picture for a month.

## [2.11.34] - 2026-11-20
- The country flag and name the users list reads once per request are held by the request, not by a closure that lives as long as the worker: under Octane an admin who changed a flag or a name saw the old one on the next request of the same worker.

## [2.11.33] - 2026-11-20
- Every way a picture comes onto a profile asks the queue for its thumb, medium and large (the sign-up upload, the sign-up from an https address and the photo posted with a user save did not, so the app downloaded the full picture everywhere; 19 PNG avatars on appgo-test had no `_thumb`). The job is queued after the save is committed and after the row names the file, from one place (`ProfileAvatarStore::optimizeLater`); the app's profile update saves the row first and queues after, so a fast worker can no longer be overwritten by the row's old name.
- The number in a picture's file name is taken with its add in one transaction (`ProfileAvatarStore::nextCount`): two uploads of one user from two requests that both loaded the same old count no longer write the same file.

## [2.11.32] - 2026-11-18
- Tests only: the VIP icon of the people lists is one ask of the store for the following, followers, friends, visitors and another person's following lists (2 people and 8), and the test is in the `needs:Levels` group.

## [2.11.31] - 2026-11-18
- A person of the following / followers / friends / visitors lists carries the VIP icon he wears and the shape of its picture inside his `vip` block (`vip_img`, `vip_aspect` = width / height; the old `img` stays), so the app draws the badge fitted and not stretched. The icons of the whole page are one ask of the store (`mall.vip_icons_media`, through `ListedVipIcons`), the same for 2 people and for 14; a server without the store sends neither key.

## [2.11.30] - 2026-11-17
- Tests only: the gallery replace answers the generic text for a fault that is not a refusal (its words never leave) and keeps the own words of an HttpException (a type the upload does not accept).

## [2.11.29] - 2026-11-17
- Replacing a cover with a file over the size limit answers the size: the refusal of the upload is a `ValidationException` now, and the gallery controller reads the words of a refusal with `SafeRefusal::message` (an HttpException for a type the call does not accept keeps its own words) instead of letting only a plain `xception` through, which had turned the size into "something went wrong". The answer stays 400.

## [2.11.28] - 2026-11-17
- Creating a user schedules no identity push: the first letter picture of a user created a moment ago is written without the model's events (`ProfilePicture::ensureLetter`); a letter given later to a user who exists goes through `update()` and is pushed. The picture and the changes of the picture say nothing about rooms in the comments any more.

## [2.11.27] - 2026-11-17
- A changed profile picture tells the base's identity push (`IdentityAttributes::changed`) after the commit, from the `updated` event of `Profile` (a save that changes nothing fires none, and `wasChanged` of such a save still answers the one before) (the sign-up picture, the edit-my-profile call, the panel form and the letter-avatar backfill all save the model). The push only goes out when the base's send switch is on. Test: ProfileAvatarChangeSchedulesTheIdentityPushTest (a changed picture schedules one push; the same picture, another column and a profile with no user schedule none) and NoWriterOfProfileAvatarSkipsTheIdentityPushTest (no query-builder or raw write of `profiles.avatar` in the app or the features).

## [2.11.26] - 2026-11-16
- The cached list of the enabled countries is forgotten again once the transaction that saved or deleted a country commits (`DB::afterCommit`), besides at once: a request that rebuilt the list from the old rows between the delete and the commit (`CountryRemoval::remove` deletes inside a transaction) kept it for the 5 minutes.

## [2.11.25] - 2026-11-16
- A refusal of what the user sent on the edit-my-profile call (a picture the media check refuses, a date of birth under 18) is a `CValidationException`: HTTP 422 with its translated message. `ProfileNameController::update` no longer lets the text of any other exception reach the user: a fault of the server answers 500 with the generic text and the real one goes to the log only.

## [2.11.24] - 2026-11-16
- A moving avatar or cover refused for want of the VIP privilege 22 answers HTTP 422 with the translated message (the replace-a-cover call too, which answered 400), not 500: the app shows the refusal and no longer treats it as a server fault. The refusal is a `CValidationException`.

## [2.11.23] - 2026-11-16
- The enabled countries (the list every panel page asks for: the header pickers and the profile forms) are cached for 5 minutes (`countries.enabled.v1`); saving or deleting a `Country` forgets the copy at once. Measured by Basma: the cold query was 65 ms on the user page. A write that skips the model (a raw query on the table) shows after at most 5 minutes; nothing writes the shown columns that way today (the raw writes touch `coins` only).

## [2.11.22] - 2026-11-16
- Review fixes: the panel's `portal-users` cover field (open to agency owners and BDs) drops a moving cover unless the user holds 22; a webp with an `ANIM` chunk alone counts as moving; an svg `<svg:animate>` counts as moving. Tests: staff exemption, `MassSendersSkipLoggedOutUsersTest` stops writing the removed `wares.name_en`.

## [2.11.21] - 2026-11-16
- A picture that moves is the VIP privilege 22 for every picture a person puts on his profile (owner order 2026-11-16: "are you sure nobody but the holder can set a moving picture?"). The old check only looked for the mime `image/gif`, so an animated WebP and an APNG (an animated PNG) came in as a free user's avatar and cover. The rule is now `AnimatedPicture` (new, `Support/`), which asks the base `MediaTypeDetector::isAnimated` (reads the file's bytes, never the name or the mime the client sent: any gif, one frame or many; a webp with the animation flag or an ANIM/ANMF chunk; a png with an acTL/fcTL/fdAT chunk; a video, an svga or an svg that animates; anything unreadable counts as moving). It is applied to the avatar upload (`ProfileService`), the avatar of a sign-up, file or https address (`ProfileAvatarStore`), the covers added with the profile update (all the files are read before any is stored), the replacing of one cover (`GalleryImageController`, answers 400 with the same text), and a `photo` posted with a user save by anyone but the panel's staff (`ProfilePicture`; before, that hook stored any posted photo with no VIP check at all). The panel's own user form (staff) is not changed. Text: `profile::api_responses.gifImage` (already in en and ar). Test: AnimatedPictureVipOnlyTest (real fixtures: still png/jpg/webp are kept for everyone; animated webp, apng, one- and two-frame gif are refused for a free user and kept for a holder of 22) and the base unit test MediaTypeDetectorIsAnimatedTest.

## [2.11.20] - 2026-11-16
- The profile has no welcome of its own. The welcome of 2.11.18 and 2.11.19 (the event `profile.welcome`, the type `profile_welcome`, its template and texts, and the code in `ProfileService` that sent it) is removed: it could never fire in production, because the profile row is created at sign-up (`CreateProfileRowOfNewUser`) and the older users got theirs from a migration, so `firstOrCreate` never returns a row that was just created, and the base already sends the one welcome of the account (`account_welcome`). The 2.11.19 line above that says the welcome now goes out is wrong. The migration 2026_11_16_100000 deletes the template row `profile.welcome` (only a row of the profile feature), the text keys and values of that row, and the choices people saved for the type `profile_welcome`; a server that never had the row changes nothing. Test: ProfileOwnsItsNotificationsAndPermissionNamesTest (no welcome event or type, the first save sends nothing, the migration removes the old row and leaves others).
- Known defect, not changed here: the news to the followers (`SendNotificationToAllFollowers`, event `profile.followers_news`) is registered but nothing sends it. Its three callers (`EnteranceRoomServices.php` lines 93 and 306, `UtdStreamController.php` line 749) call the job with no type and no text, so the job returns early. The event waits for a feature that sends it with a type and a text; the callers belong to other features and are not touched.
- The Arabic text of the switch of the country status is fixed (`زر الحالة`, in ar.json and in the name_ar of the permission status-switch-country).

## [2.11.19] - 2026-11-15
- The welcome now goes out: since `->fresh()` was added to the profile row, the check `wasRecentlyCreated` read a new model that forgets it was just created, so the welcome of 2.11.18 (and the raw one before it) never fired. The flag is read before `fresh()`. The news to the followers and the welcome are tested through the recording push provider. Test: ProfileOwnsItsNotificationsAndPermissionNamesTest (the first save sends one welcome, a later save none).

## [2.11.18] - 2026-11-15
- The profile owns what it tells people (owner rule 2026-11-15). The welcome (first save of a profile) is the event `profile.welcome` (type `profile_welcome`, a template the admin edits, text in both languages) sent with `Notifier::sendSafely`, so a push that is down never fails the save; it was a raw official message. The news to the followers (`SendNotificationToAllFollowers`) is the event `profile.followers_news` (type `profile_followers_news`), push only as before, in the reader's language, sent with `Notifier::sendSafely`; it was a raw Firebase call. The visit notice `profile.visit_profile` gets the type `profile_visit`, so the person can switch it off (migration 2026_11_15_100000 fills the type on a server that has the row without one; a type already set is never touched). The three new types are translated (name and description) in en and ar. The ten panel permissions that carried a name and name_ar now have their English text as a key of the feature's en/ar json (the role screen shows `__(name)`). The Profile block leaves tests/baselines/feature-notifications-permissions.json. Test: ProfileOwnsItsNotificationsAndPermissionNamesTest.

## [2.11.17] - 2026-11-14
- Tests only: FollowCounterRewireShapeTest no longer reads the wallet admin screen `users-settings` (UserSettingController, which the owner removed); the test that only checked that form's counter fields is gone, the other checks of the follow counters stay.

## [2.11.16] - 2026-11-14
- The profile reports page (`profile/reports`, permission `profile.browse-reports`) is drawn under the Support section of the panel menu instead of "Profile" (owner order 2026-11-14). The route, the permission and the page are the same. Support installed: the page sits in its section, ahead of its settings page. Support not installed: this feature plants a Support section of its own that holds the page, so it never disappears. A server that already drew it under "Profile" is moved by the migration 2026_11_14_100000 (skips a row the owner arranged by hand, and a server with no Support section; removes the Profile section only when it is left empty). A Support section planted by a feature that is closed stays drawn while a row of an open feature (this page) sits in it (PanelMenuGate), the closed feature's own pages stay hidden. The migration never shifts a hand-arranged row. Test: ProfileReportsUnderSupportTest. Also: ProfileReportsTest::test_a_person_who_was_removed_cannot_be_reported removes the person without the account settling (an old red since a delete became a recorded give-up: the settling refuses on a server that has features closed; the test is about the report, not the settling).

## [2.11.15] - 2026-11-14
- The social graph port has `friendsAmong($userId, $ids)`: of a page of ids, the ones that are the user's friends, in two statements (the friendship row keeps the smaller id first, so one per side). The moments feed asks it for the authors of a page instead of `isFriend` for each card. No behaviour change for the existing methods. Test: SocialGraphFriendsAmongTest.

## [2.11.14] - 2026-11-14
- Tests only (review of 2.11.13): the migration's check is proved to count a name that differs from the backup as missing (FoldCountryNameCopiesTest); the old en / ar keys of the app settings are proved to carry their own language's text.

## [2.11.13] - 2026-11-14
- Review fixes of 2.11.12. The country-name migration lets the column win: when `name` / `e_name` differs from the ar / en entry of `translations` the column is the later write and the entry takes it (it only filled empty entries before, so an edit made after the fold was lost and the mirror wrote the old text back on the next save); the check counts a difference as missing too. The VIP privileges this feature registers (hide visits, hide country, animated avatar) pass the translation keys `profile::vip.<key>` and `profile::vip.<key>_page` as `name` and `description` (no `name_en` / `description_en`); the keys are in the ar and en `vip` files. Tests: FoldCountryNameCopiesTest (column wins, adds the language it needs), CountriesNameIsOneBoxTest (the old English column follows the box).

## [2.11.12] - 2026-11-13
- One country name, not two. The Countries form has ONE name box (the panel's default language; the other languages are corrected on the translations page) instead of "Name (Arabic)" and "Name (English)", and the list has one name column (the reader's language) instead of two; the search finds a country by any of its names. The name typed is the default language's entry of `countries.translations`; the old `name` (Arabic) and `e_name` (English) columns stay as a mirror of the ar / en entries for the features that still select them (they are dropped in a later release). The API says the name in the reader's language with the fallback (reader, default language, English): the country search (`countries`) answers one name where it answered "Arabic - English", `auth/all-countries` and the profile's `country` answer `name` in the reader's language, and `e_name` stays in the answers (same text as `name`) for the apps that still read it. `e_name` read from the model answers with the reader's language too. Migration 2026_11_13_100000 copies every country (id, name, e_name, translations) to f_profile__countries_names_backup_20261113, fills an empty ar / en entry of `translations` from the old columns and gives the other languages their translation values (a value somebody wrote is kept). Tests: CountriesNameIsOneBoxTest, FoldCountryNameCopiesTest.
- Tests only: two tests that insert a `level_tiers` row (PeopleListsShowTheRightLevelBadgesTest, ProfileServiceUsesTheSingleRelationsServiceTest) write the single `name` column (Levels 2.16.1 dropped name_en and name_ar); no other file in the profile reads or writes them on level_tiers.

## [2.11.11] - 2026-11-12
- Fix: the people lists (following, followers, friends, visitors; `UserRelationsResource`, `UserVisitorResource`) threw a BadMethodCallException on a server without the Levels feature: the two level badges are asked of the user method `getImageReceiverOrSender` that only Levels adds. They are asked only when a feature registered that method; without it the badges are empty strings and the levels 0. Test: ListsPeopleWithoutLevelsTest (red on the old trait: the exception; a feature that adds the method still gets its badges drawn).

## [2.11.10] - 2026-11-12
- The texts of the "me" page looks (lib/src/features/profile/me_looks/me_strings.dart) have their Arabic in the profile's own Resources/i18n/app/ar.json, the @app namespace the app reads (2.11.9 put four of them in Resources/lang, the panel's files, which the app never reads: they are out again): Agency, Tasks, My Wallet, View wallet and the nine that only other features carried. The wallet button's key is `View wallet` (the app changed it from `Check`, which is the check-in text of Theme1). Test: ProfileMeStringsTranslatedTest (the profile carries each key itself; no other feature gives one of them another Arabic; with I18N_APP_REPO it reads me_strings.dart).

## [2.11.9] - 2026-11-12
- The four texts of the "me" page looks that had no translation on the server (`Agency`, `Check`, `My Wallet`, `Tasks`, used by lib/src/features/profile/me_looks/me_strings.dart) are in the profile's en and ar files (Arabic in plain standard language). Test: ProfileMeStringsTranslatedTest.

## [2.11.8] - 2026-11-12
- Fix: the UID field of the admin user form (`admin/users`, and the shared user form of `admin/free-users`) ignores the row being edited through `unique:users,uid,{{id}}` (the key of the form model) instead of the route parameter `user`/`id`; the free-users screen names it `free_user`, so the ignore was null and every save of an existing user answered "The UID has already been taken." Test: Modules/Profile/Tests/Feature/Uid/UserUidEveryScreenTest (own UID passes and another person's UID is refused, on both screens).

## [2.11.7] - 2026-11-12
- The Top Followers dashboard card names its portals (`admin`, `country`, `region`): a dashboard card that names none is drawn for the owner only, and the owner decided that a country and a region manager see the statistics of their own area. Test: the card is registered for the three portals and each of the two managers is served it.

## [2.11.6] - 2026-11-12
- Security: the dashboard Top Followers card (`statistics/top-followers`, owner, country and region portals) answers an explicit list (id, name, uid, avatar_url, followers_count) instead of the whole account rows of ten users, which carried email, phone, push token, social ids, location and balances to a country or region manager. The panel reads only name, avatar_url and followers_count. Test: tests/Feature/Security/StatisticsCardsNeverCarryPersonalDataTest.

## [2.11.5] - 2026-11-10
- Texts only: the keys the base defines in resources/lang and this feature carried again with another text: the base text is the one shown now (cleanup K-1110); this feature drops its copy of Settings updated successfully!, Profile, uid. The panel and the API read the same texts from the base. No behaviour change

## [2.11.4] - 2026-11-10
- Texts only: the keys the base defines in resources/lang and this feature carried again with the very same text (cleanup J-1110); this feature drops its legacy copies, identical to the base text, of profile updated successfully, Live, Country, You cannot use this special ID, uid, View, Settings updated successfully!, Profile. The panel and the API read the same texts from the base. No behaviour change

## [2.11.3] - 2026-11-08
- The bell row of a friend request is settled through `AfterCommit::guarded` (accepted, declined, taken back, blocked): once the request is closed in the database, a failure of the bell is logged and the person gets his answer, not a 500 for a request that is already closed. Tests: the row of another kind, or of another user, with the same request id is left alone (the `user_id` and `kind` conditions of `FriendRequestNotices::rowsOf`); a bell that throws does not fail accept, decline or the block.

## [2.11.2] - 2026-11-08
- The profile no longer asks for texts inside `boot()`: the Arabic and English texts of its three VIP privileges (`__('profile::vip...')`) are read in `$this->app->booted(...)`, like Mall and Chat do, so the translator is never asked before the base has added the JSON text folders of the other features. The registered data is the same. (Measured: the profile's own calls found their lines and did not by themselves freeze the Arabic; the call that did, in this build, is `VipServiceProvider::boot` line 60, reported to its owner.)

## [2.11.1] - 2026-11-08
- The migration of 2.11.0 is renamed `2026_11_08_120000_settle_the_friend_request_notices_already_answered` (it was dated in the future, `2026_11_21_100000`); the content is the same, the only server that had run the old name is a local test database. Nothing else changes.

## [2.11.0] - 2026-11-08
- The bell's row of a friend request follows the request. It stayed with Accept and Decline after the request was accepted from the friends page (pressing Accept then answered "This request is not available" with no reason), because nothing told the row. Now, from whichever place the request is answered: accepted, the row becomes "You and X are now friends" (kind `profile.friend_request_accepted`, a tap opens his profile) and loses its `request_id`, so an app of any version stops drawing the buttons; declined, taken back by the sender or ended by a block, the row leaves the receiver's bell (its read marks with it). Both rows of two crossed requests are settled by one acceptance. The receiver's open bell is told by the realtime `official-messages` event with `settled=true` and the row's id. New: `FriendRequestNotices`, texts `notices.friends_now` / `notices.request_gone`.
- Migration `2026_11_21_100000_settle_the_friend_request_notices_already_answered`: rows written before this get the same state by what became of their request (accepted: friends now; declined, taken back or gone: a plain line "no longer available"; waiting: untouched). It only updates, nothing is deleted; running it again changes nothing. down() has nothing to undo.
- App: a stale Accept / Decline (the request is no longer waiting) now says what became of it (friends now / not available) and reads the inbox again; a settled-row event reads the open inbox again.
- Tests: `FriendRequestNoticeFollowsRequestTest` (server, 10); `friend_request_inbox_routes_test`, `social_counters_test` (app).

## [2.10.3] - 2026-11-06
- Removed the `switch` key from the three VIP privileges the profile registers (19, 13, 22); nothing in VIP read it (owner 2026-11-06). The keys `payload`, `card_flag` and `user_switch` stay. Tests: `ProfileRegistersItsVipPrivilegesTest`, `ProfileHonoursTheVipSwitchesTest` assert the key is absent.

## [2.10.2] - 2026-11-06
- Build: merge of the VIP switch branch (2.10.1) with the 2.9.3 line (duplicate country index migration removed, `UserUidTest` rule); signed again on the merged content. Code unchanged by this entry.

## [2.10.1] - 2026-11-06
- Removed (owner 2026-11-06; only the home country strip of the closed rooms and themes called them): `GET countries` and `GET countries/categories` with `CountryController::allCountries` / `countryCategory`, `CountryService::indexByHotAndSupporters` / `countryCategory`, `CountryRepository::orderByHotAndSupporters`, `CountrySupportersResource`, `CountryListParts` (the hook the gifts and the rooms added keys to that list with), the error `profile.countries_fetch_failed` with its `errors.fetch_failed` text, the text `No countries available`, and the cache keys `countries_hot_supporters_*`. `countries/change-request`, `me/country`, `auth/all-countries` and `search/countries` stay. The table `country_categories` was already dropped by `2026_08_14_120001`; no migration is added or touched.
- Tests: `CountriesStripEndpointsAreGoneTest`; the two routes leave `route-manifest.json` and `ProfileInstallRemoveTest`.

## [2.10.0] - 2026-11-06
- Changed (owner 2026-11-06: the member can switch off any privilege he holds): the three privileges the profile reads are registered with `user_switch` (19 hide visits, 13 hide country, 22 animated picture; 22 gets the switch name `animated_avatar`), and each reader asks the one generic call `vip.privilege_has` (true only when he holds it and his switch is open; without an answer it is false): the visit of a visitor who hides his visits (`EloquentProfileVisits::visit`, kind 19) and the country shown on every profile card (`CountryResourceParts`, kind 13) no longer read the user payload keys `hide_visits` / `hide_country`; the animated picture (22) already asked it. The payload keys stay registered by the privileges owner for the other features that read them.
- Removed (app, same day): the chain the home country strip fed on, which only the rooms and the themes called (both closed): `FetchHomeCountriesEvent`, `homeCountries`, the categories read, the place ops `load_categories` and `refresh_categories` of `country.picker`. The server routes `GET countries` and `GET countries/categories` stay for the builds that still call them.
- Tests: `ProfileHonoursTheVipSwitchesTest` (per privilege: held with the switch open acts, held with the switch closed does not; `vip.privilege_has` is planted by the test); `HidesVisitsHolders` plants the generic call instead of the payload key.

## [2.9.3] - 2026-11-06
- Removed: the migration `2026_08_19_121001_drop_the_duplicate_country_indexes_of_users`. It dropped `idx_country` and `users_id_country_id_lat_long_index` of `users`, two indexes the VoiceRooms migrations create, so installing the profile on a server that already had them changed base structure and the installer refused (`BaseTableChanged`). The profile keeps only its own `idx_users_country_id`; the duplicates, where they exist, are VoiceRooms' to drop. The name stays in the `migrations` table of servers that ran it (nothing reads it back).

## [2.9.2] - 2026-11-06
- Tests: `UserUidTest` stated the old rule of the shown number (a number that is one person's uid and another's id names both). The base now lets the uid win and answers by the small id only while no one has that number as his uid (`fix/user-number-prefers-uid`), so the test expects the uid owner only and a new case proves the id still finds its owner when no uid equals it.

## [2.9.1] - 2026-11-06
- Removed (app, with the same commit of the app): the country strip and the full country list of the home (`home.country_bar`, `home.country_dialog`): only the rooms and the themes drew them, and both are closed. The rows of the two places leave FEATURE.md and the sentence of LISTING.md. The server keeps what they read (`countries` and their categories); the rooms bring their own filter when they are installed again.
- Tests: `PeopleListsLoadOnlyTheirOwnRelationsTest` starts from the lists with no relation registered by any feature (VIP registers `UserVip` for them when it is installed, which made the profile-alone test ask for a relation a server without VIP does not have); `UserServiceFeaturePortsTest` no longer expects `couples.room_pairs`.

## [2.9.0] - 2026-11-06
- Removed (owner 2026-11-06: no feature names the rooms): the profile's lang keys `rooms` (`ar.json`, `en.json`) and `api.enter_room` (both languages, and its line in `lang-moves.json`); the field `total_rooms` of the country payload (`CountryResource`); the FEATURE.md row of the slot `room.flag` and the words of the rooms in FEATURE.md, LISTING.md and `market/listing.json`; the comments of the rooms in `SocialGraph`, `SocialServiceProvider`, `UserRelationsResource`, `CountryServiceProvider` and `PresenceLocation`.
- Changed: `SendNotificationToAllFollowers` no longer holds a room push. It takes the push type and the text per language from the feature that has the news (`new SendNotificationToAllFollowers($userId, $type, ['ar' => '...', 'en' => '...'])`, `:name` is replaced with his name) and sends nothing without them; the rooms name their push when they are installed again.
- Tests: `ProfileKnowsNoRoomTest` (no file of the profile outside its tests, migrations, replays and changelog names a room, a mic, a seat or `room_boom`) joins the line of `LevelsKnowsNoRoomTest`; `RoomDirectoryPortTest` (a port of the rooms) is removed; the worn-items golden no longer holds `room_hidden` and `mic_wave_id`; the word room leaves the other tests of the profile.

## [2.8.2] - 2026-11-06
- Tests: `CountriesPageTest` no longer fails four ways on a machine that is not set up like the one it was written on. The two refusals that name what still uses a country (`country_admin.in_use`) start from a fresh translator, because Mall reads `__()` while it boots, before the base adds the modules' JSON folders, and the early copy made every feature text read as its key; the two bundled-flag tests skip, saying `php artisan feature:assets`, when `public/images/flags` is not published. No code of the feature changed.

## [2.8.1] - 2026-11-06
- Fix: the Countries form (admin/countries) refuses to save only when the name of the panel's DEFAULT language is empty. The Arabic name and the English name were both fixed `required`; each now takes `DefaultLanguageText::rules` (`ar`, `en`): required when that language is the default, otherwise it may stay empty (its other rules, `string` and `max:191`, and the English-name duplicate check still apply when something is typed). The two rows leave `tests/baselines/fixed-language-required.json`.
- Tests: `CountriesNamesFollowDefaultLanguageTest` (default Arabic with an empty English name saves; default English with an empty English name is refused).

## [2.8.0] - 2026-11-05
- Added: the profile registers its three VIP privileges from its own provider, as `switch` kinds in the panel slot `vip.privileges` (owner `profile`): 19 hide profile visits (`switch visit`, payload `hide_visits`, card flag `visit_hidden`, the member's own button governs), 13 hide country (`switch country`, payload `hide_country`, card flag `country_hidden`, own button) and 22 animated profile picture (card flag `vip_upload_gif`). The registration names no VIP class and `requires` has no vip: without VIP it is never read, with the profile off nothing of it is listed. Texts in `Resources/lang/{ar,en}/vip.php`.
- Changed: a GIF as the profile picture (upload, picture from a link at sign-up, edit) asks `vip.privilege_has` 22 (the level carries it and the member did not switch it off) and no longer the store pack of type 22; without VIP the answer is false and the GIF is refused as before.
- Removed: the lists 4 (followed people who have an open room) and 5 (followed rooms) of `GET relations`; they were rooms, not profile. The app asks types 1 to 3 only; 4 and 5 answer the 422 of any unknown type. `open_room_owner_ids` and the `followed-rooms` list are no longer asked by the profile (the rooms feature adds its own list when it is installed again).
- Removed (app and its string `liveTrackBadge`): the "live in a room" badge on a visited profile, the field `now_room`, the `from_room` flag and the rooms place; a test keeps them out. The rooms add their own through a slot when installed again.
- Tests: `UserServiceFeaturePortsTest` asks the visit rule directly (the visitor is asked for 19) and no longer expects a rooms list; the animated-picture guard asks the VIP privilege.

## [2.7.5] - 2026-11-05
- Fix: the six permissions of the role editor (`profile.browse-country-settings`, `profile.edit-country-settings`, `profile.browse-profile-settings`, `profile.edit-profile-settings`, `profile.browse-reports`, `delete-profile-switch`) get their Arabic name on a server that held them before 2.7.3: the panel-slot applier never rewrites a permission it already recorded, so `name_ar` stayed NULL there. Migration `2026_11_05_100000_give_the_six_profile_permissions_their_arabic_name` fills `name_ar` of those six rows where it is empty, never over a name already there; running it twice changes nothing; `down()` has nothing to undo.
- Fix (app): the male mark of the age badge was `AppRole.info` straight on the light chip (3.13:1 in most identities, 1.02:1 on nightblue); it is tinted until it reads, as the female one is, and the test holds both marks on the eight identities in both looks.
- Text: `The image size is too large. Please select an image smaller than 2 MB` reads the same as the VoiceRooms file that wins the bundle when both are installed (`... يرجى اختيار صورة أصغر من 2 ميجابايت`), so the profile says one thing alone or with the rooms.
- Tests: `UserServiceFeaturePortsTest` skips (instead of erroring) the store-ware test without Mall and the charge-ladder test without LevelsCharge.

## [2.7.4] - 2026-11-05
- Merge of menna/follow-friends-srv (beeac8a62) into the final batch: that line's 2.6.0 to 2.7.3 (below, as they were) and the batch's own 2.5.5 and 2.5.6 (below them, as they were: the numbers are lower than the line's and were signed in the batch before the line's ledger came in) meet here. The line's tree differs from the signed one in the three places the batch renamed: `optional` of feature.json names `mall` and not `inventory`, and `Services/ProfileAvatarStore.php` and `Services/ProfileService.php` call mall (the 2.5.5 rename, same behaviour); version = the line's highest plus a patch, re-sign pending.
- (the batch) Removed: the profile no longer registers the country relation for the `user_search_hand` screen (`UserInfoSections::relations`, `PersonalData/Providers/CountryServiceProvider.php`): the people-search screen is gone from the base, and the relation loaded for a screen nobody draws. `my_data` and `profile_data` keep it; `CountryRelationSectionsTest` reads the registry for the three.

## [2.7.3] - 2026-11-05
- Fix (app): the brand colour of the panel is a fill, not an ink. The profile screens drew text, icons and field lines in it, which read 1.43:1, 1.38:1, 1.35:1 and 1.06:1 on the page for a yellow on cream, a pastel, a yellow and a white identity in the light look (and 1.2:1 on the dark page). The names of the picked country, its check mark, the lines of the edit and first-info fields and the birthday line, the camera mark of the first-info photo, the plus mark of an empty picture slot, the ring of the profile-completion percent and the sex mark of the age badge are now the action ink of the kit (the brand colour where it reads 4.5:1, the same colour a little deeper where it does not); the number on the red dot of a counter is the ink of a brand fill (it was the page text ink, 1.19:1 on a yellow dot). A test draws these on the eight identities in both looks (16 looks).
- Fix: the two refusals of the birthday (`Please select your date of birth`, `sorry you can't use this app because you are Under 18`) had no Arabic in the feature's own lang file (the Arabic lived in the app strings only), so a request in Arabic that reached the 422 of the birthday field read English. Both are in `Resources/lang/ar.json` and `en.json`. The Arabic wording of five keys that said `معرّف` or `معرف` says `ID` (the one term).
- Fix: the refusal of an animated picture (`profile::api_responses.gifImage`) named "Aristocracy" (the old name of VIP) in both languages and began with a stray `gif`: it says VIP, in a plain sentence.
- Fix: the five permissions of the role editor (country settings, profile settings, profile reports) and the legacy `delete-profile-switch` carry their Arabic name (`name_ar`).
- In the app: the crop preset of the picture editor is named `2x3`, not by an English label.
- Tests: `RoomDirectoryPortTest` no longer calls `CommunityController::merge_search`, the route and method the base removed (the merged search the app uses, `mergeSearchV2`, stays asserted).

## [2.7.2] - 2026-11-04
- Fix: a follow tap no longer answers a 500 on a rare race. Two taps at the same moment make the second one meet the unique key of the pair; it then reads the row of the first, and when an unfollow took that row in the moment between the refusal and the read, the read gave nothing and `followUser` failed on it. The tap asked to follow, so it now writes its own row, at most three times; a tap that loses all three gets the refusal of the key as its error, and any other database error goes up at once as before. Tests make that shape on the way to the database (the write finds the other tap's row, the read after the refusal finds it gone).
- Removed: `PersonalData/Selectables/Countries.php`, the country picker no screen draws. Since banners 1.3.x the banner form chooses its countries with a plain multiple select, and the Form module (1.0.53) no longer lists the class among the pickers the panel serves. Upgrade note: remove it only on a server that has banners 1.3.x and Form 1.0.53, as the old banner form (`HomeCarouselController`) and the old Form provider still name this class.
- In the app: another feature reading my friends through the place `social.friends` (the friend picker of the chat, the CP store, the group members, the PK sheet), the friends that come back after an unblock, and the pages those pickers scroll to, now say `refresh=1`. That is the app reading the list for a feature, not a person looking at his new friends, and it used to clear the red dot of the friends. Only a person opening the friends list of the profile clears it.
- In the app: the list a person has on the screen when a push about the people around him arrives is asked as his opening was (no `refresh`), so the server moves its mark; when its answer is in, my data is asked again, so the dot the push raised for that list goes to the server's 0 and does not stay at 1. The other three lists still say `refresh=1`. A list that is on no screen asks nothing more than before.

## [2.7.1] - 2026-11-04
- Fix: the red dots of the people lists no longer go by themselves. The app asks for the four lists again on its own (a push about a follow, a friend request or a visit while it is open, and the pull down of the menu page), and every read of a list moved the mark of that list, so the dots of new followers, new friends and new visitors went at the first push or pull down with no list opened. `GET relations` (types 1 to 4) and `GET profile/visitors` take `refresh` (a boolean): with it the read leaves the mark where it is; without it, or with `refresh=0`, the read is the person opening the list and clears that list's dot as before. In the app the four asks of the refresh carry `refresh=1`; the asks of a person opening, scrolling, searching or pulling down a list do not.
- Fix: a person who never opened the friends list or the visitors list had no mark, so no dot at all (my-data answered 0, and the dot the app raised from the realtime event died at its first refresh). The first visit of a day to him, and the first friend who accepts the request he sent, give him the mark one second before that row, as a new follow already did; a mark he has stays where it is. The one who accepts a request is not told and has no dot.
- Fix: `GET profile/get/{id}` moved the caller's own visitors mark to now on every call, so reading another person's profile that way cleared the caller's new-visitors dot. It no longer touches it. (No app version calls the route.)
- Tests: a follow whose job waits in the queue longer than a second still raises the new-followers dot (the mark is one second before the follow row, whatever time the job runs; the old test ran the job in the same second as the follow, so counting the mark from the job's own time passed 7 of 7). The fixture that tells the three counts apart uses three different numbers (3 fans, 4 followings, 2 friends), so a reader of my-data that mixes two cannot pass.
- In the app: the four list events and the parameter of the ask carry `refresh` (false unless the app asks by itself). Tests pin that opening another person's profile asks for him once with `is_visit=true` (every visit and every push start there), a pull down asks again without it, "try again" asks with it, and my own page asks for nobody (the test that read the source text of the page is gone); that the push listener is registered by the module and reached through `onForegroundPush` in both shapes the server sends; and that Cancel in the unfriend question sends nothing.
- Docs: list type 6 ("people who follow me and I do not follow back") is not served (the server answers 422 and no app sends it): it is out of FEATURE.md and out of the comment of the app's parameter.
- Upgrade note: 2.7.0 removed `POST countries-in-polygon`. The app of `origin/sale` and `origin/main` does not call it, but the old region panel of the server (`Modules/Region/.../RegionAccountsController.php`, the polygon picker of the countries) does, on both branches. A server still on that panel must move to the new region page (`Modules/AdminPositions/Region`, which has no polygon picker) in the same batch before Profile 2.7.x is installed on it.

## [2.7.0] - 2026-11-04
- Requires `base:notifier@2`: the notice of a visit sends the notifier's `replace` option (level 2 of the base's notifier), which an older notifier drops without a word, so a visitor's return the same day added a bell row each time. The installer now refuses Profile on such a base, and an installed one is left out of the registry with the sentence. A test fails when the code stops sending `replace` and the requirement stays, or when the requirement goes and the call stays.
- Removed: five endpoints no app calls (checked on the profile app branch, `hosny-int`, `origin/main` and `origin/sale`). `GET users/stats/{id?}` (the app reads its own numbers from `my-data` and another person's page from `users/{id}`), `GET countries/users`, `POST countries-in-polygon` (with the `profile.country.google_maps_api_key` config key), `GET countries/{id}` and `GET countries/{id}/html` (with the error code `profile.country_not_found` and its words). The `social_counts` user payload key and the `user_stats` screen, which only the stats endpoint used, go with it. `GET countries`, `countries/categories`, `countries/change-request`, `auth/all-countries` and `search/countries` stay.
- Removed: code nobody calls. The three development seeders of the social folder, `CountryService::index` / `findById` / `countryDetails` and `CountryRepository::getCountries` / `findByPhoneCode` / `findById` (`index2` is `index` now), the two relations of `SocialBlock`, `EloquentSocialGraph::followedSince`, and two translation keys ("profile photo" in lower case, "You must be at least 18 years old").
- In the app: a push about a follow, a friend request or a visit that arrives while the app is open refreshes the counts and the lists again. The refresh read the type from a key the server never puts it in (it is `message-type`, with its quotes for a push to one person), so it never matched; its tests send the shapes the server builds.
- In the app: nine events of the countries bloc that nothing sent (and the unselect event, which repeated a state) go with the state fields only they wrote. `relationType`, `index` and `userModel` leave the follow events, the follow bloc, the social service and the `social.follow` place; the place ignores a `relationType` key that other features still send. No behaviour changes.

## [2.6.2] - 2026-11-04
- Fix: the red dot of new followers works. A new follow moved the person's mark to now, and the dot counts the follows newer than the mark, so my-data sent 0 and the dot died at the first refresh. The mark is made once (one second before the first follow) and only opening the list of his followers moves it. A follow tells the person once, not twice (the second realtime event raised a counter no card shows).
- Fix: opening a list clears the dot of that list only (the people I follow, the people who follow me, the friends). All three used to clear the friends dot, and nothing cleared the new-followers dot.
- Fix: a newcomer whose date of birth is already stored (the panel can write it) is no longer refused with "date of birth is required" on every Send of the details screen, which draws no field for a stored date. With none stored the 18+ gate still asks.
- Fix: `profile/get/{id}` records a visit and sends the push only with `is_visit=true`, like the other two ways in. Any call used to be a visit and a push.
- The migration that makes the visit pair unique merges the doubled pairs 5000 pairs at a time, three statements a batch (20 thousand doubled pairs took 227 seconds). Tests cover it, the four mutations that survived the review (a new pair after a return on the same connection, midnight sharp, the plain-read event, a deadlock tried again up to three times) and the second realtime event.
- Arabic: the too-large-image toast of the report sheet has its Arabic in this feature's own file, the title "Social" of the dashboard Overview section is translated, and three wordings take the one the product decided for the same key.
- In the app: the new-followers dot is on the card of the people who follow me (it was on the card of the people I follow), a follow raises one dot, an unfollow from a profile counts whichever list is loaded and the number of the people I follow stops at zero, a follow reaches the person's rows in the friends and visitors lists too. Dead code of the profile and the follow lists is removed: CoinsOrAgency, TabBarWidget, the search icon, the commented copy of EditInfoScreen, five text constants, FollowLoadingState, updateFollowAndUnfollow, findUser and four unread members.

## [2.6.1] - 2026-11-04
- A visitor's return the same day moves the bell row instead of leaving it behind. The bell keeps ONE `profile.visit_profile` row per visitor and day (`Notifier::send` with `opts.replace`, since the start of today): the first visit of a day adds it, a return the same day moves it to now and makes it unread again (the push of the return opens that row), and another visitor, or the same visitor on another day, has a row of his own. The red dot of the visitors list and the counter event still count the first visit of the day only. Needs the base `Notifier` with the `replace` option.
- In the app: a tap on "Followed" in the people lists unfollows at once and asks nobody (the owner's decision); when the server refuses, the button, the row and the number go back as they were. "Unfriend" still asks first. The button next to a person has one width for every label it can show (Followed, Follow back, Follow, Unfriend), so it no longer jumps a few dp when a tap changes its label. The text "Do you want to unfollow?" and its Arabic are gone.
- In the app: the birthday field's focus line and the corner stripe of the cover photo take the accent of the theme, no longer a fixed green and a fixed red.

## [2.6.0] - 2026-11-04
- Fix: the people lists drew "follow" next to a person I had already followed. `relations` (the people I follow, my followers, my friends, another person's following) and `profile/visitors` sent `is_follow` and `is_followed` the other way round from every other payload, so only a mutual follow showed "followed" and the first reload undid the app's own change. `is_follow` is now "I follow him" and `is_followed` "he follows me" everywhere.
- A visit is ONE rule on all three ways a profile is opened (the screen's queued job, the v2 screen, the plain `profile/get` read, which used to write silently): the pair keeps one row, every visit moves its visit time and pushes the visited person, the first visit of a day is the only one that counts (the counter event, the bell row, the red dot of the list), and the visitor's hide-visits privilege leaves no trace. A return the same day used to do nothing at all. Two visits at the same moment are one row (migration `2026_11_04_100000` makes the pair unique; duplicates are copied to `f_profile__profile_visitors_duplicates_backup` first, down() puts them back). The bell row of a return is not written (a push only) until the notifications owner adds a replace option to `Notifier::send`.
- Fix: two follow taps at the same moment told the person twice (both looked for the row before either wrote it; the unique key made the second a no-op but its notification went out anyway). Only the call that wrote the row notifies now.
- In the app: "My following" says "Followed" next to everyone (a tap asks, then unfollows at once, the number drops); "My followers" says "Follow back" (the Arabic "رد المتابعة") until I follow him, then "Followed"; "Friends" has only "Unfriend" (asks first, he leaves the list at once, the friends number drops, the follows stay; it comes back if the server refuses). The three lists, the numbers and the buttons of a person's page change together. A pull down on a visited profile is the same visit: it no longer sends `is_visit`.

## [2.5.6] - 2026-11-03
- Fix: The docs name the store (mall) for the animated picture. No behaviour change.

## [2.5.5] - 2026-11-03
- Code only: the class names, calls and feature names that pointed at the inventory feature now point at mall, where the bag was merged (renamed, same behaviour); merged with the build 9 releases of this module.

## [2.5.4] - 2026-11-03
- Fix: The migrations inventory (`Database/migrations.inventory.json`) is regenerated after the build 9 merge; no behaviour change.

## [2.5.3] - 2026-11-03
- The country model is asked by the key `country` (`FeatureModels::of('country')`), so the payment gateways name no profile class. The following, followers and friends pages page in a fixed order (users.id breaks ties). Three older migrations (UID backfill, folded words, cover photos move) run with nothing but the database, with the same result.

## [2.5.2] - 2026-11-03
- The app word "Block list" (the list of blocked people) has its Arabic. Nothing else changes.

## [2.5.1] - 2026-11-03
- New FeatureCalls name `profile.blocked_ids(int $userId): array<int>`: everybody blocked by that person or who blocked him (status on, either direction) in one query, for a chat status over thousands of contacts. Without the feature the caller gets its default (`[]`). `SocialBlockService::idsAround` is now one query too (it read the two directions with two).

## [2.5.0] - 2026-11-03
- A person reports another person from his profile (owner decision 11-03: every feature carries its own report; the user-safety component is gone): `POST api/profile/reports` (`user_id`, `type`, `details` 10 to 2000 characters, optional `image`), never himself (422) and the reported person must exist, five a minute per person on a named limiter `profile-report` of its own. Stored in `f_profile__reports` (migration `2026_11_03_150000`, down drops it). The panel gets a Profile section with a read-only Profile Reports page (permission `profile.browse-reports`, filters type, reporter, reported). In the app: a Report button in the More sheet of a visited profile opens a kit sheet.

## [2.4.1] - 2026-11-03
- Migration `2026_11_03_140000`: a chat block row whose user is the blocked one (a person blocking himself) is not copied. Tests: `social.unblocked` is not sent when nothing was lifted or the other person still blocks.

## [2.4.0] - 2026-11-03
- One block of a person by a person, owned by the profile (owner decision 11-03): the names `profile.block_user`, `profile.unblock_user` and `profile.is_blocked` (FeatureCalls) and the text event `social.unblocked`; in the app the place `user.block` (ops `confirm`, `block`, `unblock`, `is_blocked`) and the blocked list screen (settings row, `profile.blocked_list`), built on the kit, reading `relations/blocked`.
- Migration `2026_11_03_140000_copy_the_chat_blocks_into_social_blocks`: the blocks the chat kept in `chat_blocks` become `social_blocks` rows (INSERT IGNORE, chat table only read, a second run changes nothing).

## [2.3.5] - 2026-11-03
- Tests: a soft-deleted account that follows and is followed is counted neither by `my-data` nor by the follow-pair migration's recount.

## [2.3.4] - 2026-11-03
- The migration that makes a follow pair one row no longer calls the application's code: it recounts fans and followings of the people it touched with its own SQL (the helper also read the friendships table, which the migration after it creates, so an upgrade stopped half way with the doubled rows already gone and the numbers not recounted).
- `my-data` counts fans, followings and friends from the follow rows, not from the stored numbers, so a stale stored number can no longer show on the owner's own profile (after an upgrade run `php artisan users:recalc-follow-counters` once to repair the stored numbers other screens read).

## [2.3.3] - 2026-11-03
- Tests: the profile no longer reads the chat's source (a feature does not test another feature); the chat counts friends live and checks its own code.

## [2.3.2] - 2026-11-03
- The migration that makes a follow pair one row now copies the rows it removes, whole, to `f_profile__follows_duplicates_backup` first; `down()` puts them back (after dropping the unique key) and drops the copy.
- Unfriend answers at most ten calls a minute.

## [2.3.1] - 2026-11-03
- The follow-back notification is removed completely: the type `profile.follow_back` (its template, texts and switch share) is gone from the feature, nothing sends it, and a migration deletes the row an existing server has after copying it to `f_profile__follow_back_template_backup` (down puts it back). The app no longer lists the `followBack` push type.

## [2.3.0] - 2026-11-03
- Friendship is its own relation, as decided: a friend request and its acceptance, not two people following each other. A new table `f_profile__friendships` (one row per pair, written only when a request is accepted) answers `is_friend`, `number_of_friends`, the friends list (`/api/relations?type=3`), the friend search, the stats, the unread friends dot and the agency numbers; the old reading of "he follows me and I follow him" is gone from all of them.
- Accepting a request writes no follow, and unfriending removes no follow: each of the two relations moves alone (a follower is not a friend, a friend need not be followed). A new request after unfriending works, either way round. A block still ends the friendship together with the follows.
- Two new events for the other features, carrying both user ids: `social.friended` (a request was accepted) and `social.unfriended` (a friendship ended, by unfriending or a block). `social.followed` now means only "a follow was made" (it no longer fires on acceptance); a follow back is a plain follow, with no "now you are friends" notice.
- Data: a migration turns the accepted requests into friendships and counts `number_of_friends` again (the old numbers are kept in `f_profile__friend_counts_backup`; `down()` puts them back). Pairs who only followed each other were never asked and accepted, so they are NOT turned into friendships: before a client is updated Salim decides whether any of them should be, and nothing does it by itself.
- App: after a request is accepted the follow button reads what the follow really is (it is no longer "Followed" by itself), the friends count and list are the friendships, the follow lists no longer label a person "mutual follow", and the three dots' Unfriend says that following stays.

## [2.2.0] - 2026-11-03
- One follow row per pair: accepting a friend request after he already followed her no longer writes a second follow (the person showed twice in the lists and the counts were one too many). A migration removes the doubled rows (the oldest stays, active if any was), counts the people again and adds the unique key `follows_pair_unique`.
- Unfriend: `POST /api/friend-requests/unfriend/{userId}` ends the two follows, counts both again, and is refused (409) between people who are not friends. The visited profile's three dots offer Unfriend after a question; the bar of friends is chat and Followed only.
- The visited profile asks for the friend state again each time it opens (it kept the state of the first visit), and a push that someone asked or accepted refreshes the held states, the counts and the lists.
- With chat, follow and the friend request the request takes the full row above, so no label is cut on a small phone.
- Pulling a profile down refreshes it: the own page also when it is shorter than the screen, a visited page asks for that person again. A visited page without tabs that fits the screen stays still; a longer one scrolls, and what scrolls away never shows through the status bar.
- Notification settings: new switches for new followers (follow and follow back), friend requests and accepted friend requests, with their texts in English and Arabic; a closed switch sends no push and no inbox row. A migration gives the rows already planted their type.
- `php artisan profile:first-info-report [--apply]`: lists the accounts let in with the first-login flag down and no birthday, gender, name, photo or country; with `--apply` raises the flag on them so the next sign-in sends them to the details screen. One-off, dry run by default.

## [2.1.9] - 2026-11-02
- App: pulling the own profile page down refreshes it even when the page is shorter than the screen, and pulling another person's page down (in its general tab too) asks for that person again and waits for the answer.

## [2.1.8] - 2026-11-02
- App: each card of the follow row (following, followers, friends, visitors) reads its own unread badge by an explicit key, not by comparing the translated title; the people I follow no longer show the visitors' count.

## [2.1.7] - 2026-11-02
- Default cover photo: a Profile tab in Account Settings ("Default cover photo") where the admin uploads the cover a person with no cover photos is shown, with a button back to the picture the feature ships (a bridge at night, 1080x760, Pexels 29516360 by Hao Liang, Pexels License). The app reads its link from `/config/settings` (`profile_default_cover`), so a new one shows without an update of the app. New permissions `profile.browse-profile-settings` and `profile.edit-profile-settings`.
- Visited profile (app): chat, follow and the friend request are one row of kit buttons of one size (the request answers, accept and decline, sit in a row above when he asked me); the gold strip behind the ID is gone; the "Joined on" line is a quiet line, with no white card when there is no bio; the three dots stand upright and open the kit options sheet, and blocking asks first; the picture opens in the kit viewer.
- Last seen is read on the phone's clock (a time with a zone is that instant, one without is UTC) and says the day when it is not today; the visitors' times say "5 minutes ago" in the language, not English.
- The people lists: the row button says Follow (it asked for the key of a list name), unfollowing asks with the kit dialog, and the row is the kit user row.
- Tests compare every text of the profile's strings files with the bundle the importer builds (the English "Request sent" on the owner's phone), and walk the screen for each of the above.

## [2.1.6] - 2026-11-02
- The follow lists are named from the side of the page: on my page «أتابعهم» (the people I follow) and «يتابعوني» (the people who follow me), on another person's page «يتابعهم»; in English both pages read Following and Followers. They are three keys of their own (`My following`, `My followers`, `Their following`, English in the new `en.json`), so the shared `Following` key (the reels tab uses it) is no longer what the profile screens ask for. The test reads the key from the app's strings file and looks it up in the bundle the importer builds.

## [2.1.5] - 2026-11-02
- A social block shuts the direct-message door between the two people, in both directions: the profile registers a gate for the `dm.open` context (true denies), and an unblock opens it again.

## [2.1.4] - 2026-11-02
- Profile final build: the people-list loading of 2.0.14 and the friend requests of 2.1.0 to 2.1.3 together (the friend request tab of the follow screen and its `Friend request` app string are gone; the people lists keep their own wording).
- Comments say a reason the code does not show and nothing else (no history, tickets, names or dead code), with a guard test on the server and the app; the gender mark migration test runs on a users table of its own in a scratch database, so other tests cannot change its result; "Search by ID or name" keeps ID in Arabic; a test for `countries/{id}/html`. The profile tests no longer use the world chat (its jobs are gone).

## [2.1.3] - 2026-11-02
- Friend requests under load: two sends of the same pair at once are one request (the second answers with the state, no 500, no second notice); two acceptances at once write and notify once (the request row is locked and read again inside the transaction); sending is limited to 10 a minute per person.
- App: the rows of the friend requests page and the buttons of a visited profile are off while an answer is on its way; a state the server has not answered yet draws no button (not "add friend").

## [2.1.2] - 2026-11-02
- The test of the gender mark migration puts the gender marks of the accounts it found back, so it leaves the users table as it found it.

## [2.1.1] - 2026-11-02
- The friend request list of the old follow screen (`relations?type=6`, the people who follow me and I do not follow back) is removed from the server with its code and tests: no old app calls it. A type that is not 1 to 5 answers 422.
- Arabic for the message of a friend request that can no longer be answered.
- App: friend request buttons on a visited profile (ask, cancel, accept, decline; none for friends or for my own profile); the notifications bell carries accept and decline on a waiting request and opens the profile for an accepted one.

## [2.1.0] - 2026-11-02
- Friend requests, the one place a request lives: send, accept, decline and cancel (`/api/friend-requests`), the two lists with the unseen number, the state with one person; accepting writes the two follows (friends stay mutual follows), asking each other makes friends, nobody asks himself or a blocked person, a block ends the waiting requests, and a request that is not yours to answer is a 404. New table `f_profile__friend_requests`. Two notification types (profile.friend_request, profile.friend_request_accepted, Arabic and English). The old friend-request tab of the follow screen (list type 6) is removed from the app; the server list type stays for apps that still call it. App: the friend requests page, the add-friend icon on the friends list with the unseen number, and the place social.friendship (state, send, accept, decline, cancel) for other features.
- The FeatureCalls name `social.is_friend(a, b)` (bool, the same answer as SocialGraph::isFriend) for features that read friendship (the chat's limit on messages to strangers); a test beside the other FeatureCalls.

## [2.0.14] - 2026-11-02
- The people lists (following, followers, friends, visitors, friend search) load only the profile's own relations: a server without another feature's relation (ware, chat rooms, levels) answered relations type 1/2 with HTTP 500. Other features add theirs through the relations_list / visitors_list / friend_search sections and the relations_list_item extras. Covers and the gallery live in the profile/ folder (upload scope profile_cover) with a migration that moves the old ones. Countries-in-polygon refuses bad input (422); the country seeder fills blank flags from the bundled library; app: follow and unfollow change lists and counts at once, the menu page is the pull-down refresh.

## [2.0.13] - 2026-11-02
- The me tab user card no longer has the person+pencil edit icon (app): the header actions (the notification bell) take its corner, and the profile is edited from inside the profile page (tap the personal data, then its edit button). The now unused icon file is removed.

## [2.0.12] - 2026-11-02
- The Countries leaf of the Settings menu shows in Arabic (الدول): its title had no Arabic key in the profile language file. Every other panel_menu title of the profile was checked: Settings is translated by the base.

## [2.0.11] - 2026-11-01
- The Countries page ownership claim runs only at the end of a migrate up (not a rollback, not --pretend: those write nothing); tests for rollback, pretend and the missing panel table.
- The Profile first-info form takes the sign-in prefill through the base place firstInfoPrefillPlace (app); tests for the Countries browse view (search by name) and for the bundled-flag path check.

## [2.0.10] - 2026-11-01
- The delete button of the Countries page works: it was refused (403) for everyone, administrator included, because the action was not registered in the panel's action list. It is now, for the permission delete-country (the administrator always may); the tests press it over the real action route.
- On the Countries page, who may only browse sees no add button, no edit link and no row selector again, and the batch delete is off for everyone (it sent a delete the page does not take).
- A new flag uploaded over a country whose flag is a bundled file (images/flags/xx.svg) no longer deletes that shared file; only a flag uploaded from the panel is replaced. The upload accepts PNG, JPG and WEBP up to 512 KB; GIF, SVG and bigger pictures are refused (tested with real picture content).
- The Countries page refuses an ISO code that is missing, not two letters or already taken, and an English name already taken in any letter case (the guards of the old admin_positions screen, now tested here).
- Installing admin_positions after the profile no longer makes it a second owner of the Countries menu leaf and permissions (its own record migration did, and the sidebar hides a row when any owner is off): the profile takes the records back at the end of every migrate run. A record only, nothing created or removed.
- Tests: the Israel migration for a row another table still uses (kept, logged, no cascade) and its column scan and iso/iso3 match; the Countries page tests use made-up ISO codes (they failed on a database that has the world seeded) and clean up the tables they create.

## [2.0.9] - 2026-11-01
- Israel is out of the list the profile plants: not in the world seeder, no flag file, no name in the language files. A migration removes the row from a server that has it, and the people whose country it was get no country (NULL) and choose again; if another table still points at the row it stays and is logged, never cascaded.
- The Countries page (admin/countries, Settings menu) is the profile's now (it was admin_positions'), rebuilt on the kit: flag, the Arabic and English names, ISO code, dial code, users and status, a search over the names and the ISO code, add (the flag may be uploaded as PNG, JPG or WEBP; without one the flag of the ISO code is used) and edit. Delete asks for a confirmation: the users of the country are left with no country; a country that agencies or any other table still uses is refused and the message names what uses it. A removed country's ISO code is remembered (setting `deleted_country_isos`) so the seeder does not bring it back; adding it again by hand clears it. It keeps the permissions browse-country, create-country, edit-country, delete-country and status-switch-country; a migration records the page's menu leaf and permissions as the profile's.
- The country settings (how a country is set, optional at sign-up) are a tab of Account Settings (`account_settings.tab`), no longer a leaf of the Users menu; `profile/country-settings` redirects to the tab and a migration removes the old menu row.
- The settings `country_optional` and `deleted_country_isos` are declared in feature.json.
- The texts of the details screen now live only in the profile: the base's own copies are removed in the same release (the 2.0.8 entry below says the base no longer owns them, which became true with that removal, not before it).
- Saving the Country tab is covered over HTTP: `country_optional` 1 lets a person without a country through the details screen, 0 asks for it.

## [2.0.8] - 2026-11-01
- The texts of the details screen (intro, name, gender, male, female, submit, required, photo choices) are the profile's own now, with their Arabic in the profile's file; the base no longer owns them.

## [2.0.7] - 2026-11-01
- The details screen ("tell us about yourself") belongs to the profile: the profile tells the app what a new person still lacks (name, photo, date of birth, gender, country) and the app asks only that, with a required photo. The base asks nothing itself.
- The first-entry flag is no longer lowered by the profile save: the base lowers it only when nothing is missing any more. No letter avatar stands in for the photo while the person is still at the details screen.
- A new panel setting, Country at sign-up (required or optional), on the Country settings page.
- The numbers of followers, friends and visitors of another person are not sent (his own are); `user_id[]=1` and the like on the relation lists answer 422.
- Arabic for the new texts.

## [2.0.6] - 2026-11-01
- The gender is marked as chosen in the same call that names it (the answer to the base's `user.gender_locked` does it), also when the call carries no birthday; a save that names no gender (a name, a photo) leaves a new account open. A test runs the migration that adds `users.gender_chosen`.
- Under 18, or no date of birth at sign-up, answers 422 with the message on the `birthday` field (it was a bare 400).
- Arabic for Edit profile, Name, Bio, Change name and Edit bio; a test compares every text of the app's profile strings files with the Arabic file.
- Another person's followers, friends, visitors and the other relation lists answer 403 (`relations?user_id=`, `profile/visitors?user_id=`); the people he follows are open to visitors. A person's own lists are unchanged.

## [2.0.5] - 2026-11-01
- Choosing "female" at sign-up no longer fails for an account made by e-mail: the gender is locked after the first explicit choice (a new column users.gender_chosen, raised by the call that names a gender), not after the default value it starts with. Accounts that exist keep their gender locked.

## [2.0.4] - 2026-11-01
- Tests only: the step that fails is really run and its report is asserted; the guard on users.lat / users.long and the rows moved by the words migration (feature slug, no value left behind) have their own tests.

## [2.0.3] - 2026-11-01
- The country the sign-up screen pre-selects comes from the phone number or the IP of the request, never from the device region (an emulator or a travelling phone named another country); when neither answers, nothing is pre-selected and the person picks.

## [2.0.2] - 2026-11-01
- The Me tab no longer fails with "something went wrong" on a server that has the base and the profile alone: the location the app sends on every my-data call is written to users.lat and users.long only where the server has those two columns (the voice rooms add them); the country from the location is kept as before. A failure of this step is reported and never takes the my-data call down.
- A migration moves the words of the three folded add-ons (namespaces social, useruid, personaldata in translation_keys) to the profile: a text an admin wrote is kept under profile (one already written under profile wins), the old rows go.
- The preferred-size lines of the cover and photo pickers have Arabic.

## [2.0.1] - 2026-11-01
- Documentation only: the comments inside the code blocks of the developers section in FEATURE.md are in English (the market shows the blocks as they are in every language).

## [2.0.0] - 2026-11-01
- The profile is one feature now: following and friends, visitors, personal blocks, the user's unique number (UID), the birthday and the country are parts of it (folders Social, Uid and PersonalData), with one provider, one language namespace (`profile::`), one routes file and one switch (`profile`). The three add-ons (social, user_uid, personal_data) are gone as separate features.
- The routes, the answers and the stored data are the same; the only change is the switch the follow, block, visitor and country routes sit behind: `profile`. Data is untouched: a server that had the add-ons keeps its uid, follows, visitors, blocks, birthdays and countries; a migration retires the old add-on rows from the feature list and the module status files.
- The two country permissions are profile.browse-country-settings and profile.edit-country-settings (were personal_data.*): the upgrade migration renames them in place, so every role keeps its grant. The country settings follow the config name too: profile.country.* and the env names PROFILE_COUNTRY_TRUST_HEADER and PROFILE_COUNTRY_CDN_RANGES (were PERSONALDATA_*; set them again in .env if you used the old ones). The country-settings admin page is profile/country-settings (was personal-data/settings); its stored menu row moves with the same migration.
- Features that read the country or the follow graph read them through the profile.

## [1.0.62] - 2026-11-01
- Tests only: the add-on number tests draw their own numbers.

## [1.0.61] - 2026-11-01
- Tests: a male or female sign-up from the app is saved and read back as chosen; a male's edit keeps him male.

## [1.0.60] - 2026-11-01
- The photo, avatar, bio and covers fields sit in their sections of the user form (picture column, under the name, last).

## [1.0.59] - 2026-11-01
- The cover photos on the panel's user EDIT form: the pictures the user has are listed (each with a remove button that names its id) and a box adds more; before, the form showed "Nothing here yet" over existing covers. Saving removes by id (only the user's own) and adds the uploaded files; the app and the panel share one write (`CoverGallery`).

## [1.0.58] - 2026-11-01
- The admin's user page: ALL the covers of the user are the banner (the slot `profile.cover` gives the whole list, newest first, as full links), so the "Cover photos" row under it is gone. The Profile listing calls the add-on number UID.

## [1.0.57] - 2026-11-01
- Cover photos: a photo is removed by naming its id (`delete_multi_image[]`, own photos only) and the answer to the save lists the gallery as it is now. The app no longer sends the list of paths it holds (`old_multi_image`, still honoured for older builds): a list one save old took neighbours along with the photo the user removed or replaced. App: several photos can be picked at once; every save adds beside what is there.

## [1.0.56] - 2026-11-01
- The admin's user page: the last cover picture of the user is the banner behind the avatar (the base slot `profile.cover`), and the older covers are a gallery titled "Cover photos" in the overview (`profile.fact`, kind html) instead of small pictures in the header. The covers are no longer called "Profile Images"; the avatar is "the profile photo" (Arabic: الصورة الشخصية) on the panel and in the app texts.

## [1.0.55] - 2026-10-31
- App: the edit form sends no default gender; a photo the server answered is dropped from the form; the sheet title is bounded; the visitor page, the me tab's edit icon, report/block and the identity card follow the installed features; texts that land while a screen is open are reloaded in place. Server: the save is walked with the app's own form.

## [1.0.54] - 2026-10-30
- A photo, a cover or a bio posted by a user whose server has the profile without the social feature failed with a server error: the picture counter column `users.profile_count` was made by the social feature. The profile now owns it (a migration that adds it only when missing).
- Every user gets a profiles row at install (one insert for the users who have none); the profile card carries `joined_at` (the day the account was made); the supporters moved to the gift app feature, the gender is edited no more from the profile screen; the edit icon of the me page asks the new app place `me.edit_action`.

## [1.0.53] - 2026-10-30
- The one-off `drop-profiles-gender.php` writes its copy outside the module (a file inside a module folder breaks its signature); no change to the add-on itself.

## [1.0.52] - 2026-10-30
- The province and the city are no longer part of the profile row (the add-on of the personal data keeps the date of birth only); the country moved into the personal data add-on.
- LISTING.md and the market listing: three add-ons (social, personal_data, user_uid), the public number is called the ID, the counters are not shown (not zero) without social.

## [1.0.51] - 2026-10-30
- Two tests follow the base: the admin account is made with the email column, and the removed profile.edit_field place is named by its string; no other change.

## [1.0.50] - 2026-10-30
- The Arabic of 'Take photos' is the base's one (التقط صورة): the two files said it two ways; no other change.

## [1.0.49] - 2026-10-30
- One Arabic text uses the glossary word for feature; no other change.

## [1.0.48] - 2026-10-30
- Signed again against the app of the profile wave (the sticky tab bar, the country add-on without any import from the rooms)

## [1.0.47] - 2026-10-30
- LISTING.md: the follow and visit notifications are Social's own types now

## [1.0.46] - 2026-10-30
- LISTING.md: the page for the buyer (the four add-ons, requirements, FAQ, and what the feature and each add-on add to the base); market listing without the nickname and the gender; a test installs and removes each add-on on its own
- The chat id is no longer named here: the chat feature judges and writes its own field through profile.rules

## [1.0.44] - 2026-10-30
- The nickname is gone (a copy of the name): the profile call no longer writes it. The country (`country_id`) and the `uid` check are no longer named here: the country add-on judges and writes its own field through profile.rules
- profiles.gender is no longer created (the gender is `users.gender`); an existing server drops the dead column with `deploy/oneoff/drop-profiles-gender.php` (dry run, backup file, undo)
- The bio gets its row in the panel's user page and its field in the quick edit (profile.fact / profile.edit_field), with its own rule and write
- The default male/female picture is gone: a person with no photo has the letter picture
- The app's texts of this feature ship in `Resources/i18n/app/ar.json` (Arabic corrected); `optional`: inventory (animated photo)

## [1.0.43] - 2026-10-29
- A new user's profile row no longer carries a gender (it is a column of the user); the profile knows its user and the user's profile relation sets it back, so the profile cards read the gender without one more query per row

## [1.0.42] - 2026-10-29
- POST profile/notification-id (the push token) is a base route too: the base's push needs it with or without this feature; profile/update (base) also stores the notification_id it carries

## [1.0.41] - 2026-10-29
- POST profile/update is the base's route again (the name); this feature's fields ride on it through profile.rules with the same checks, answers and writes

## [1.0.40] - 2026-10-29
- Base clean-up round 7: wording, helpers and wire keys the base owned, moved into the features

## [1.0.39] - 2026-10-28
- The profiles table belongs to this feature (created here, skipped where a server already has it); the features that read or alter it require profile; Chat reads the picture through the base avatar slot

## [1.0.38] - 2026-10-27
- Base-clean round 5: schema baseline, replays, converge migrations, install fixes

## [1.0.37] - 2026-10-27
- Base-clean round 4: dead code, files, dependencies and tables follow the features

## [1.0.36] - 2026-10-27
- Base-clean round 3: lang, scheduled commands, supervisor files, test names and base-only wording follow the features

## [1.0.35] - 2026-10-27
- Features install alone on a base: unique keys declared as slot alters, guarded reads of users.phone, idempotent renames

## [1.0.34] - 2026-10-27
- Base-clean integration: lang groups, users columns, portal vocabulary and config seams moved into the features

## [1.0.33] - 2026-10-27
- Base clean final: public files, lang keys and helpers of the feature moved here from the base (no behaviour change).

## [1.0.32] - 2026-10-27
- Base clean final merge: the feature calls, slots and moved classes of the base clean-up waves (no behaviour change).

## [1.0.31] - 2026-10-27
- Names the classes at their new homes (ports moved from the base into their owner features); declares the features it now reads in requires (no behaviour change).
- Base clean: rooms card, hidden columns, membership rows, room card and ware reads registered by their features
- Base clean: public calls and slots in place of base-owned user-hub code (badge.grant, balance column and card, events winner card, no-family filter, level image)
- Reads the base-clean ports from their owning features (new namespaces, optional link declared, inert stand-ins from the owner's Ports::fallbacks()); no behaviour change.
- User hub cleanup 10-27: macros, statistics, rooms tab and list slots moved to their features; call sites and tests follow
- Registers the images relation for the user screens; tests follow the moved level answer.

## [1.0.24] - 2026-10-27
- The level card, the level-up message, the target message, the VIP grant message, the room-boom prize step and the UserCommon forwarders moved to their owners (no behaviour change)

## [1.0.23] - 2026-10-27
- Tests name the classes at their new homes.

## [1.0.22] - 2026-10-27
- ProfileGallary is the profile feature's: the cover-pictures relation (User images), their fields on the panel user forms and user page, and the replace write live here; the base no longer names the model.

## [1.0.21] - 2026-10-27
- The extra pictures of the user answers and the replace-picture endpoint (update-user-image) moved in from the base.

## [1.0.20] - 2026-10-30
- The feature's tests moved from tests/ into Modules/Profile/Tests (file names and test names identical; only the namespace and paths changed).

## [1.0.19] - 2026-10-27
- The Hindi, Indonesian, Turkish and Urdu language files and texts were removed; the base ships Arabic and English only.

## [1.0.18] - 2026-10-30
- The pictures upload folder is called avatars (it carried this feature's name); profile:move-uploads-to-avatars moves the files and rewrites the stored paths once per server. The mini and short user cards get their profile.image from here.

## [1.0.17] - 2026-10-26
- The user page (profile_v2) loads the profile row from here; the base asks for the picture through the avatar preload.

## [1.0.16] - 2026-10-26
- The profile model (Modules/Profile/Entities/Profile) and its factory moved here from the base; the profiles table is claimed by this feature.

## [1.0.15] - 2026-10-26
- The profile photo field of the panel user forms (users.form_field photo, avatar) and the avatar preload of user lists are drawn here; the base reads the picture through Avatar::of.

## [1.0.14] - 2026-10-26
- The picture of the profile row is written from here: a photo posted with a user form, the letter picture, what a sign-up brings (FeatureCalls profile.store_avatar, moved from AuthService), and what the panel user form carries (base.user_form_saved).

## [1.0.13] - 2026-10-26
- The feature's tests moved from tests/ into Modules/Profile/Tests (file names and test names identical; only the namespace and paths changed).

## [1.0.12] - 2026-10-26
- The feature's tests moved from tests/ into Modules/Profile/Tests (file names and test names identical; only the namespace and paths changed).

## [1.0.11] - 2026-10-27
- The seeder block that dropped the duplicate profiles leaf of Users is this feature migration now: 2026_10_29_100700.

## [1.0.10] - 2026-10-27
- The public number of a user is uid (users.uuid renamed by the rollout migration 2026_10_28_000000); names, keys and texts that said uuid follow; no other change.

## [1.0.9] - 2026-10-26
- Its own texts (Arabic and English) now live in this feature's lang files instead of the base's.

## [1.0.8] - 2026-10-26
- The gender, date of birth and personal fields are read from the personal data add-on (user payload parts), not from the profile columns by name; the profile keeps the picture and the bio.

## [1.0.7] - 2026-10-26
- Re-applied on the current base: the follow and visit interfaces live in the social add-on (Modules\Social\Api); the numbers ask Social::graph() and Social::visits(); the social feature is an add-on of the profile.

## [1.0.6] - 2026-10-27
- Adds the user payload part 'avatar' (the picture of a user): the base asks for it through App\Support\Avatar::of() instead of reading profiles.avatar.

## [1.0.5] - 2026-10-26
- Re-applied on the current base: the follow and visit interfaces live in the social add-on (Modules\Social\Api); the numbers ask Social::graph() and Social::visits().

## [1.0.4] - 2026-10-26
- A user found by the app search carries the profile card (the picture among it) through the user payload; the base search answers the users alone.

## [1.0.3] - 2026-10-26
- Its tests moved into the module (Modules/Profile/Tests) from the base's tests/ folder; same tests, no code change.

## [1.0.2] - 2026-10-26
- Its doc now says the like / ignore tables are dropped by the hand command appgo:drop-dead-tables (a dump first, the owner's go-ahead), not by a migration; nothing else changed.

## [1.0.1] - 2026-10-25
- The edit-my-profile request merges the rules the features add (ProfileUpdateParts) and hands them their validated fields after the base's own are written; the phone number's unique rule is the phone add-on's.

## [1.0.0] - 2026-10-25
- The profile screen leaves the base and becomes a feature: opening a person's profile (profile/get) and editing your own (profile/update, notification-id).
- The fields other features add to a profile (ProfileFields) are put on the signed-in user's own answer through UserPayload's my_data places. The photo, bio, gender and birthday (the profiles table) stay in the base.
- Deleted, not moved (the current app never calls them): liking, ignoring and the people-near-you list (profile/liked, profile/ignored, profile/users), the tables profile_user_likes and profile_user_ignores (a migration drops them, guarded by hasTable) and the user relations on top of them.
- The translation key only this feature uses moved from the base's resources/lang to this module's Resources/lang.
