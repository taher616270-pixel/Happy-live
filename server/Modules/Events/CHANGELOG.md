# Changelog: events Listing `requires` now names the parent and the real dependencies in market slugs, the same shape in every event listing. The admin button is described as revoking a prize (not taking it back, which reads as a refund).

## [1.4.24] - 2026-12-01
- Tests only: the events-tab card order test lists the official PK card (`pk_event`, 50), and a test proves `/api/events` returns PK while its round runs. / تستات بس: ترتيب كروت تاب الفعاليات فيه كارت الـPK، وتست بيثبت إن `/api/events` بيرجّع PK لما جولته شغالة.

## [1.4.23] - 2026-12-01
- The "General rules" box (PK, weekly star) opens on the tab of the panel's own language, not always on English. / صندوق «القواعد العامة» (PK والنجم الأسبوعي) بيفتح على تاب لغة اللوحة الحالية (العربي للأدمن العربي) بدل ما يفتح دايمًا على الإنجليزي.

## [1.4.22] - 2026-11-30
- Tests only: `WeeklyCpWinnerRanksThroughThePortTest` runs on a Sunday (2026-11-29), the day the next round opens on since the Sunday week (owner 11-27); it ran on a Wednesday and expected the next round to open that day. No code change.

## [1.4.21] - 2026-11-27
- New `events:align-sunday-week` (`--dry` prints, `--apply` writes, `--to=2026-11-29`): one-time move of the weekly rounds onto the Sunday week (owner 11-27). The running weekly star, weekly CP and PK rounds end on the Sunday 2026-11-29 (Saturday night); rounds prepared for later start on Sundays, one week after the other; nothing is deleted and a second run changes nothing. `SundayStart` (Sunday on or after a date, and the panel rule that refuses a start date that is not a Sunday). `EventModel::scopeNewestFirst`: the round read as "the current one" is the newest (on the day one ends the next has started, so two are current).

## [1.4.20] - 2026-11-26
- Market page (`market/listing.json`): the name, summary and description are in all 12 languages (ar, en, fr, hi, bn, ur, tr, fa, de, ru, zh, ko) and say what the code does today. FEATURE.md: the developers section is titled `## للمطورين` and covers the slots, the events, the actions, the wallet and what it needs. No code change. It also fixes the old text: four ports (not three) in `Modules\Events\Ports`, the events tab API `GET /api/events` and its app feature, no `WebviewLook`, and the custom-period event is gone from the add-ons list.

## [1.4.19] - 2026-11-23
- Tests follow the weekly CP rewards sheet that lists the prizes only (the winners are the new last-week tab): `EventPagesWordsTest` no longer feeds the page last week's winners, and the couple-names test goes with the word `weekly_cp_couple_names`; the first-letter swap of a picture is tested on the wheel's cabin partial.

## [1.4.18] - 2026-11-23
- The word CP is not translated (owner): the Arabic texts of the feature description and of the weekly CP line of the market listing say «CP», never «الثنائيات»; the English description and the weekly CP line of the other languages of the listing say CP, not couples.

## [1.4.17] - 2026-11-21
- The charge tiers (RechargeTotals, the sum the charge king page, API and claim stand on) leave out a store test purchase (`coin_logs.is_test`, payment_gateways 1.10.162): a Google Play license tester paid nothing. Probed: a server without the column sums as before.

## [1.4.16] - 2026-11-21
- Arabic texts: a general ID is written `ID` (owner 2026-11-08, the word is never translated); only the keys this feature owns alone, the keys other features also write are unchanged.

## [1.4.15] - 2026-11-20
- Test support `RunsVisibilityScript` skips (does not fail) when node is not installed.

## [1.4.14] - 2026-11-20
- Test support `RunsVisibilityScript`: runs the page's real `visibilitychange` listener in node and returns the root class after each step (used by the weekly CP and weekly star page tests).

## [1.4.13] - 2026-11-20
- `RewardCardResource` (the coin prize card of the app API: the events add-ons and the host levels) returns the wallet coin picture (`EventPrizes::coinPicture()`, `wallet.coin_image_url`: the admin image, else the shipped one) instead of the fixed `coin.png`; with no wallet it is empty. New `RewardCardResourceCoinPictureTest`.

## [1.4.12] - 2026-11-20
- A prize is drawn by its STILL picture on the event pages, never by its animation: a product whose store label answers an animation (svga, mp4, ...: a frame, an entrance, a bubble) gets its main picture from the store's catalogue (`WareCatalog::findMany`, one read for all of a page's products), and a prize that has no still shows no picture instead of an empty frame. `EventPrizes::isAnimated()`.

## [1.4.11] - 2026-11-20
- One coin picture for the whole app (owner 2026-11-19): `EventPrizes::coinPicture()` asks the wallet (`wallet.coin_image_url`: the admin's image, else the shipped one) and the prize tiles, `EventPrizes::image()`, the prize grids and the winners report use it; no event names a coin path of its own (`coin.png` is gone from the prize code). With no wallet the answer is empty and nothing is drawn. New `EventPrizes::url()` reads an address or a stored path.

## [1.4.10] - 2026-11-20
- The test-data seeders of the events (charge-king:seed-levels, weekly-star:seed-prizes, weekly-cp:seed-prizes) are gated by one explicit flag, `SEED_TEST_DATA=true` in the .env of a test server (`config('events.seed_test_data')`, `Modules\Events\Support\TestDataSeeding`), not by APP_ENV: the test server runs APP_ENV=production, and any other environment name would have been let through. Closed unless the flag is exactly true.
- `EventsPortsCutTest` no longer fires `AchievementGranted` on `custom_achievements` (both went with the custom medals, Achievement 3.0.0).
- New tests `TestDataSeedingFlagTest` and `EventPluginPaletteTest` (the plugin palette file is custom properties only; the colour ratchet does not count that file and counts everything else).

## [1.4.9] - 2026-11-20
- `EventPrizes::labels()`: the labels of many prizes with one read for each kind, keyed by the prize's id (the same answer as `label()` for each).

## [1.4.8] - 2026-11-20
- `EventNumber::adaptive()`: the one figure rule of the event pages (a small number in full, from 100,000 short), the same as the app's `AppNum.adaptive`.

## [1.4.7] - 2026-11-20
- The charge agent rule (`ChargeAgentRule`) is gone: the charge events are for people, an agency owner takes part like any user (owner 11-20).

## [1.4.6] - 2026-11-19
- `EventAssets::url()`: the address of a file an event page serves from its plugin, with the plugin's version on it (`?v=`), for the year-long cache.
- `EventPrizes::pictures()`: the still picture of a prize is the VIP level's `badge` when the kind has one, else its own `image`; the raw `media` (maybe an animation) is carried apart (`tiles()` returns both). `RealProducts`: the real products of the store a prize can be (read only), for the one-time test-server seeders.

## [1.4.5] - 2026-11-16
- Rewards' where-is-it-used question (`rewards.used_by`) now answers for this event's prizes: one reporter, one read for all the targets, a closed event not asked.

## [1.4.4] - 2026-11-16
- Every gift badge carries `event` (weekly_cp / weekly_star) so the app paints it with that event's own theme.

## [1.4.3] - 2026-11-16
- EventGiftBadges: an event kind that picks gifts registers once and the events answer the gifts' badge call (gift_badges.events) with one read; a gift a round that is on counts wears the event name, in any section of the gifts box. A round that ended or an add-on that is off puts no badge.
## [1.4.2] - 2026-11-16
- The migrations inventory lists `weekly_star_prizes_and_winners_by_side_and_rank_range` (it was missing, so the inventory check failed). No behaviour change
## [1.4.1] - 2026-11-15
- The medal tab names a weekly-star prize by its place range (TOP 1, TOP 2-3, TOP 4-10) instead of "top {level}"; the weekly-star wallet reason reads «النجمة الأسبوعية» in Arabic; the add-on is listed under its English name; the text says the top ten.
## [1.4.0] - 2026-11-15
- Each event page is drawn in its own plugin's look: the shared `events::webview.look` stylesheet and `WebviewLook` (the app/panel theme tokens and the `theme=dark` switch) are gone. The charge king, the weekly star and the weekly CP carry their own tokens, rules and pictures.
- `EventPrizes::tiles()`: the product tile (picture, name, days) of every prize an event page lists, asked of each reward kind once for all its prizes; an amount (coins) shows the number and the kind with the coin.
- `GiftBoards::ranked()` (a board with no user read) and `UserAvatars::profiles()` (the names and pictures of every user a page lists in one read): a page with two boards reads its users once.
- `UserAvatars::byId()` and `profiles()` load the pictures of all the users with them (one read of the pictures, not one per user).
- Migration `weekly_star_prizes_and_winners_by_side_and_rank_range`: `rewards.side`, `rewards.rank_from`, `rewards.rank_to` and `winners.side`; the one-winner-per-user guard of a week becomes one per user and board. Nothing is deleted or rewritten; a prize with no range still pays the one place its `level` names.

## [1.3.10] - 2026-11-14
- The manifest no longer claims the weekly_star and target_events app switches (wrong entries from the 10-27 move of the legacy switch table; weekly_star is the weekly star feature's own switch). No behaviour change

## [1.3.9] - 2026-11-14
- RechargeTotals leaves out every earnings-to-coins conversion, not only the user's: charger_type 'user', 'host_agency' (the agency's dollars) and 'bd' (owner, 2026-11-13: real money only).

## [1.3.8] - 2026-11-13
- RechargeTotals counts real money only (owner, 2026-11-13): charges made by a payment gateway, a charge agent or the admin, and paid coin logs. Coins a user converted from his own earnings (charger_type 'user', to himself or to another) are not a recharge. The per-user sums for the ranking (`sums()`) are gone with the ranking.

## [1.3.7] - 2026-11-13
- Tests only: the charge agent rule is tested without the charge king ranking (it is gone).

## [1.3.6] - 2026-11-12
- Taking back a prize of type achievement no longer fires AchievementRevoked (the event is gone with the custom medals, owner decision 2026-11-11)

## [1.3.5] - 2026-11-12
- Test only: the podium badge test reads the badge's colours as panel tokens.

## [1.3.4] - 2026-11-11
- English countdown units for exactly two (event_countdown_day_two, _hour_two, _minute_two) read "2 days", "2 hours", "2 minutes" without a {count} placeholder, matching the Arabic dual forms; the translation guard (placeholders rule) rejected the Arabic rows otherwise, so they never reached the database.

## [1.3.3] - 2026-11-11
- The events tab: a weekly round (weekly star, weekly CP) ends at 00:00 of its end date, when the gifts stop counting and the winners are paid, not at the end of that day. On the end day the round that opened that day is shown live.

## [1.3.2] - 2026-11-11
- The events tab texts are keyed by the feature's own names (event_tab_*, event_section_*, event_state_*, event_countdown_*) with full English (Resources/i18n/app/en.json) and Arabic, so no key is shared with another feature. English reads "Live now", "6 days 19 hours", "1 day".

## [1.3.1] - 2026-11-11
- The app texts of the events tab (Resources/i18n/app/ar.json): tab, groups, states, countdown units, empty and failed panels, in Arabic.

## [1.3.0] - 2026-11-11
- New api GET /api/events: the cards of the app events tab (type, translated title and subtitle, state live/upcoming/ended, start and end, page url, order), one per kind of event whose feature is on. Each add-on registers its card (EventHubCards) and the feature opens the events home tab (HomeTabs).

## [1.2.16] - 2026-11-10
- Banners: the kind(s) "event" are announced to the banners feature (BannerEventTargets) with a translated name, so the banner forms offer them while the events is on. Needs Banners 2.1.0.

## [1.2.15] - 2026-11-10
- the starter-event helper GiftFields::linkFirstThree and GiftCatalogue::firstIds are removed with the demo seeders that were their only callers.

## [1.2.14] - 2026-11-10
- three resources of the weekly star API (TopWeeklyStarUsersResource, WeeklyEventResource, weeklyGiftResource) are removed with the API that was their only reader. No behaviour change in the panel or the pages.

## [1.2.13] - 2026-11-10
- the add-prize button and the title of a prize level are drawn with the kit (PrizeGrid::levelTools, no markup built in PHP). No behaviour change.

## [1.2.11] - 2026-11-10
- The event reports' "return" button is the panel kit button with its own data-id / data-type and a confirm step (it printed a button and a script from PHP); a new text, event_report_return_confirm, asks before a prize is taken back. The take-back itself is unchanged.

## [1.2.10] - 2026-11-10
- The weekly star report shows the default coin picture for a winner whose reward row is gone (it showed an empty cell since 1.2.x). Tests only otherwise: the old tests now skip with a reason when a feature they need is not installed, and two tests of removed ports are gone.

## [1.2.9] - 2026-11-10
- Texts only: the keys the base defines in resources/lang and this feature carried again with the very same text (cleanup J-1110); this feature drops its legacy copies, identical to the base text, of Gifts. The panel and the API read the same texts from the base. No behaviour change

## [1.2.8] - 2026-11-10
- Arabic: the three wallet reasons say «الكوينز» (the owner's word for the coins), not «العملات».

## [1.2.7] - 2026-11-10
- A prize is named in the reader's language: EventPrizes::label hands the language to Rewards::label (Rewards 1.3.0, LocalizedRewardKind), which asks the kind; the event no longer looks products up itself. Needs Rewards 1.3.0.

## [1.2.6] - 2026-11-10
- Texts only: the keys that several features carried with the same text (and the same spelling mistakes) are defined once, right, in the base (resources/lang); this feature drops its copy of amount_type. The panel and the API read the same texts from the base. No behaviour change

## [1.2.5] - 2026-11-09
- The Arabic name of the events is spelled with the hamza («الأحداث») in the menu, the reports page and the gift list.

## [1.2.4] - 2026-11-08
- Declares the ledger types its coin payments are written on (slot wallet_credit_types: weekly_cp, charge_event, weekly_star).

## [1.2.3] - 2026-11-08
- Events requires the wallet (its coin payments go through wallet.credit_coins).

## [1.2.2] - 2026-11-08
- The name a prize is listed with in the apps ("<days> days /<name>") comes from a translation key in the reader's language (it was written in the code), and the pages' tests cover the prize code. The weekly CP's coin reason is written on its own ledger type (weekly_cp), not the CP feature's.

## [1.2.1] - 2026-11-07
- The countdown of the pages reads days first from the reading side (it was forced left to right), a product prize is named in the page's language, and the event pages' words are checked by a test.

## [1.2.0] - 2026-11-07
- Events is a feature and the events are add-ons inside it: the period event is removed, the charge targets are folded into the charge king, the prizes of every event go through Rewards (EventPrizes), the pages read the app's light or dark look (theme) and language (lang) and share one stylesheet (webview/look).

## [1.1.42] - 2026-11-03
- Code only: the class names, calls and feature names that pointed at the inventory feature now point at mall, where the bag was merged (renamed, same behaviour); the migrations inventory is regenerated.

## [1.1.41] - 2026-11-03
- Code only: the class names, calls and feature names that pointed at the inventory feature now point at mall, where the bag was merged (renamed, same behaviour)

## [1.1.40] - 2026-10-30
- Tests: the database connection key is username again

## [1.1.39] - 2026-10-30
- Panel accounts have no username: the tests sign in and post an e-mail

## [1.1.38] - 2026-10-28
- Base-clean: feature texts moved out of the base language files, small provider registrations

## [1.1.37] - 2026-10-27
- Base-clean round 5: schema baseline, replays, converge migrations, install fixes

## [1.1.36] - 2026-10-27
- Base-clean round 3: lang, scheduled commands, supervisor files, test names and base-only wording follow the features

## [1.1.35] - 2026-10-27
- Base-clean final pass: feature code and words that lived in the base moved to the features; lang, docs and fixtures follow

## [1.1.34] - 2026-10-27
- Base-clean integration: lang groups, users columns, portal vocabulary and config seams moved into the features

## [1.1.33] - 2026-10-27
- Base clean final: public files, lang keys and helpers of the feature moved here from the base (no behaviour change).

## [1.1.32] - 2026-10-27
- Base clean final merge: the feature calls, slots and moved classes of the base clean-up waves (no behaviour change).

## [1.1.31] - 2026-10-27
- Names the classes at their new homes (ports moved from the base into their owner features); declares the features it now reads in requires (no behaviour change).
- Base clean: public calls and slots in place of base-owned user-hub code (badge.grant, balance column and card, events winner card, no-family filter, level image)
- The event winner card call is named event_spotlight.previous_winner_card
- Test follows the agency feature calls.
- Base clean-up (group B): the ports, events and resources of this feature that sat in the base now live here, and the features that read them take their inert stand-ins from this feature's Ports::fallbacks(); no behaviour change.

## [1.1.24] - 2026-10-27
- The level card, the level-up message, the target message, the VIP grant message, the room-boom prize step and the UserCommon forwarders moved to their owners (no behaviour change)

## [1.1.23] - 2026-10-27
- Tests that named this feature moved in from tests/ (namespaces and paths only).

## [1.1.22] - 2026-10-27
- Tests of this feature moved in from tests/ (names unchanged)

## [1.1.21] - 2026-10-27
- The Hindi, Indonesian, Turkish and Urdu language files and texts were removed; the base ships Arabic and English only.

## [1.1.20] - 2026-10-27
- Users balances renamed with no alias: users.di is users.coin_balance, users.coins is users.diamond_balance.

## [1.1.19] - 2026-10-27
- Its words (lang keys) moved here from the base language files.

## [1.1.18] - 2026-10-30
- Comments and docs name CoinReclaim, not the removed takeBackCoins.
- Reads the wallet's classes from their new home (Wallet module) and keeps its tests in its own Tests folder: same code, new namespaces.

## [1.1.17] - 2026-10-30
- The feature's tests moved from tests/ into Modules/Events/Tests (file names and test names identical; only the namespace and paths changed).

## [1.1.16] - 2026-10-26
- The API replies carry uid and id only (public_id / base_id are gone); the draw of the UID belongs to the UID add-on.

## [1.1.15] - 2026-10-26
- Role box, general-rule tabs and the report tabs are kit cards and tabs; the unused vite/sass/js scaffolding is removed.

## [1.1.14] - 2026-10-27
- The public number of a user is uid (users.uuid renamed by the rollout migration 2026_10_28_000000); names, keys and texts that said uuid follow; no other change.

## [1.1.13] - 2026-10-26
- Its own texts (Arabic and English) now live in this feature's lang files instead of the base's.

## [1.1.12] - 2026-10-27
- Merge of two parallel releases (the move of base files into this feature and a second change); the notes below are kept as written.

## [1.1.11] - 2026-10-26
- The general roles type enum lives in this feature's folder (only its general-role screen used it); no behaviour change.

## [1.1.10] - 2026-10-26
- More readers of the user's picture (nullsafe chains) ask the avatar place (App\Support\Avatar::of).

## [1.1.9] - 2026-10-25
- Reads the coin-log, exchange-log and coin-report classes from the wallet (moved in from the base, same code).
- The picture of a user is asked of the avatar place (App\Support\Avatar::of) instead of reading the profile row; same picture when the profile feature is installed.

## [1.1.8] - 2026-10-26
- The texts only this feature uses live in its own language files (moved from the base language files, wording unchanged).

## [1.1.7] - 2026-10-26
- Re-signed after the base batches were merged together (the moved views, tests and places of this release); no behaviour change of its own.

## [1.1.6] - 2026-10-24
- Translation keys only this feature uses moved here from the base's resources/lang/<code>.json; same texts.

## [1.1.5] - 2026-10-23
- Its replay wrappers load the replay helper from database/migrations/support/ by path (it ships with the migrations; a migration names no app code).

## [1.1.4] - 2026-10-23
- The translation keys only this feature's code uses moved from the base's resources/lang/<code>.json into this module's Resources/lang/<code>.json (same texts, every language): the translator reads them while the feature is enabled, and a base installed alone carries none of them.

## [1.1.3] - 2026-10-23
- Replays, on this feature's tables only, the base migrations of after its first create that touched those tables on a build with every module on (index fixes, user id widenings, double-to-decimal/bigint conversions, dead schema drops): a feature installed later on a base installed alone gets the same schema. A no-op on every server that already had the feature and on a build with every module on.

## [1.1.2] - 2026-10-22
- The winners report grid no longer eager-loads the special-id relation through the bag port (edited by the special-id owner); re-signed.
- The role box of the event screens left the base (`components/panel/event-role-box`) and is this module's `<x-events::role-box>` now; the four event add-ons use it. Behaviour is unchanged.

## [1.1.0] - 2026-10-21
- Files of this module were changed by another feature's clean-r3 patch (a dashboard card, a port rename); re-signed. Behaviour is unchanged.
- Reads the items catalogue through the `\App\Contracts\WareCatalog` port (typed questions) instead of naming the bag's classes: nothing outside the bag names `Ware`, its repository or its pickers any more. Behaviour is unchanged.
Clean separation (owner, 2026-10-21): the events and their add-ons name no other feature's class.
- The VIP tier of a prize row is read through the VIP port (`VipCatalog::relation`), the gifts an event counts through the gifts port (`GiftCatalogue`), the gift boards through the gift ledger port (`GiftLedger::eventBoard` / `eventTotal` / `eventTotalsAbove`). With no VIP or gifts feature a prize has no tier and an event counts no gift: nothing throws and nothing is left behind.
- The banner's linked rule is added to whichever model the banners port hands out. The Room Boom reward delete guard is no longer registered here (it is Room Boom's, which registers it itself).
- One place for what the add-ons shared: `GiftBoards` (the boards the gift events rank on, dressed with their users), `GiftFields` (the three-gift picker, the list of an event's gifts, the starter event's first three gifts), `PrizeChoices` (the VIP tiers a prize can give), `PrizeGrid` (the name, the picture and the "add a prize" tool of a prize list), `RechargeTotals` (what a user recharged in a window). The two prize report grids (weekly star, event period) are one builder.
- The Charge King's ranking left the core (`ChargeKingRepository` is the charge_king add-on's now); the monthly recharge sum both add-ons stand on stays here as `RechargeTotals`.
- Removed: the unused `WeeklyStarGift` model and `WeeklyStar::WeeklyStarGifts()`, `WeeklyStar::scopePeriod`, `Reward::getAppends2`, the duplicate `dayEnd` scope (the same as `endToday`), the unused `previousNewEvent` scope and `start_date_local` setter, unused imports and commented-out code.
- Behaviour with every neighbour installed is unchanged: same screens, same answers, same prizes.

## [1.0.2] - 2026-10-21
- Names the classes it uses by their new place (the agencies, inventory and rooms classes moved out of `app/`; the old names still resolve through an alias, but a type-hint, a `use` or a `::class` is read as written). Behaviour is unchanged.

## [1.0.1] - 2026-10-20
- The provider names the Room Boom reward guard by its new class (`Modules\RoomBoom\Http\Middleware\RoomBoomRewardDeleteGuard`): the guard moved with the Room Boom add-on, which is the rooms' now.
- Behaviour is unchanged.

## [1.0.0] - 2026-10-20
First version as a feature of its own (the module existed before; its parts are now add-ons).
- The events feature keeps what every event shares: the tables of the weekly stars, their gifts, ranks and prizes (`weekly_stars`, `weekly_star_gifts`, `rewards`, `winners`, `winner_rewards`) and the event rules pages (`general_roles`), the "Event Reports" and "Event Rules" screens, and the three ports the base asks (`EventRewardReports`, `EventSpotlight`, `EventMedalCatalogue`).
- Each kind of event is an add-on that registers itself with the feature: `weekly_star`, `period_event`, `pk_event`, `target_events`, `charge_king`. A report tab, a previous-winner card, a medal source or a prize take-back of an add-on that is not installed is simply not there.
- Behaviour with every add-on installed is unchanged.
