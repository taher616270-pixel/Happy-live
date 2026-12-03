# Changelog

## [1.4.9] - 2026-11-21
- A coin prize in `current-day` also carries `amount` (the number of coins, an integer). The app writes the label itself from its own `Coins` word and the grouped number, so the word follows the app language whatever the server answered. `name` stays as it was.

## [1.4.8] - 2026-11-17
- The name of a prize in `current-day` is a whole translated sentence, not pieces glued with a slash: coins read `5,000 coins` / `5,000 كوينز` (the amount is grouped by thousands, up to 100 billion and more), and a prize with days reads `Gold for 7 days` / `Gold لمدة 7 أيام` (singular and the Arabic plural forms by `trans_choice`). The keys `daily_gift_days` and `daily_gift_coins` are replaced by `daily_gift_coins_amount` and `daily_gift_ware_for_days` (ar, en, lang-moves). Only the text of the prize name changes; the app shows it as it comes.

## [1.4.7] - 2026-11-12
- The dead medal code is gone (a medal is not a prize, owner 2026-11-11): `DailyGift::medal()` and its `medals.find` call, the medal branch and picture of the app payload, the `daily_gift_achievement` word, and the optional medals feature in the manifest. A gift row of type `achievement` that an old server still holds is not payable (nobody serves it): the claim counts the day without a prize and the payload does not show it, as before. No behaviour change.

## [1.4.6] - 2026-11-12
- The picture of the check-in row in the profile menu (`daily_prize.menu.icon`) is declared for the panel: the admin can replace it from Settings > App icons, and the picture bundled in the app stays the default. Its default file ships with the feature. No behaviour change for a server whose admin uploads nothing.

## [1.4.5] - 2026-11-12
- The prizes (the check-in and the tasks add-on, which pays through the same port) are given by the reward engine (`Rewards::give`) on the `daily_prize` surface instead of `Rewards::grant` and a direct `CoinCredit`: each prize is also a row of the engine ledger. The amounts, the DAILY_GIFT ledger line, the stored origin (`daily-gift` for a VIP row, `daily-gifts` for the others) and the refusal of a prize nobody serves are the same. The feature declares its surface and lists its `daily_gift` credit type. No behaviour change.

## [1.4.4] - 2026-11-11
- Texts only: the key `dailyprize::api.no_gift_today` nothing reads any more is gone (ar, en, lang-moves). No behaviour change.

## [1.4.3] - 2026-11-11
- The cycle is a fixed week of 7 days (7 more for each week the admin made), not as long as the number of prizes. The day moves on every day the user checks in; a day with no prize is counted without paying anything and the streak goes on; after the last day it is day 1 again. One prize on day 1 now pays once a week. `current-day` and `receive-daily-prize` use the same day. The cached `daily-gift-count` is gone.

## [1.4.2] - 2026-11-11
- The week on the daily login screen (`current-day`) shows each day's own prize and an empty `{}` for a day the admin gave none. It used to wrap the day by the number of prizes, so one prize on day 1 was shown again on days 2 to 7. The claim itself is unchanged.

## [1.4.1] - 2026-11-10
- A claim that paid no prize (the day's prize is of a closed feature) answers 200 with its own words, `dailyprize::api.day_counted_without_prize` («تم احتساب حضور اليوم»), not «Prize received successfully». A claim that paid keeps `prize_received`.

## [1.4.0] - 2026-11-10
- A prize of a closed feature is not there (a closed feature is as if its code did not exist): today's medal with the medals off is not shown in `current-day`, the claim succeeds as a day without a prize (the streak goes on to the next day, nothing is paid, nothing is recorded as received). It used to answer 400 and stop the streak at that day. `PrizeGranter` still refuses a closed kind for the other callers of `GrantsPrize`. The key `daily_gift_medals_off` is gone.

## [1.3.15] - 2026-11-10
- Texts only: six translation keys nothing reads are gone from en.json and ar.json (Daily Gift, and the lower-case copies of the five permission names: the panel reads the capitalised ones). No behaviour change.

## [1.3.14] - 2026-11-10
- Panel only: The grid action link and the error list of the prize forms are drawn by the kit (KitCell::link, no hand-made button); no behaviour change.

## [1.3.13] - 2026-11-10
- Migrations only: the three panel-menu migrations (06-100000, 06-200000, 08-200000) no longer call the application's PanelMenuGate::forget() (an in-process memo, not data). The rows they write are exactly the same. No behaviour change

## [1.3.12] - 2026-11-10
- Texts only: the keys the base defines in resources/lang and this feature carried again with another text: the base text is the one shown now (cleanup K-1110); this feature drops its copy of Not Found. The panel and the API read the same texts from the base. No behaviour change

## [1.3.11] - 2026-11-10
- Texts only: the keys the base defines in resources/lang and this feature carried again with the very same text (cleanup J-1110); this feature drops its legacy copies, identical to the base text, of Not Found. The panel and the API read the same texts from the base. No behaviour change

## [1.3.10] - 2026-11-10
- The Arabic word of the coins prize line in the app is «كوينز» (owner decision), not «عملات». Words only.

## [1.3.9] - 2026-11-09
- The name and description the manifest asks for as `daily_prize::feature.*` are translated: the feature registers its words under its slug as well as under `dailyprize::` (the panel and the market showed the raw key). The gift page called the prize «هدف المضيفين» / "Host target"; it is now «الجائزة (الكمية أو رقم العنصر)» / "Prize (amount or item id)" under the key `daily_prize_target_label`. A payload test builds its badge as a real row instead of a relation the resource no longer reads. Words and wiring only.

## [1.3.8] - 2026-11-09
- Arabic spelling, second pass: the target label of the gift page is «هدف المضيفين» under a key of the feature (`daily_prize_host_target`, no loanword; the shared word «تارجت» is gone from this feature); the unused key `total_days` is removed (three other features own that key with their own text, so it could not be respelt here without a collision); the guard test also catches «اضافة» and compares the exact texts. Words only.

## [1.3.7] - 2026-11-09
- Arabic spelling of the old texts: the check-in grid column reads the base word "Actions" (الإجراءات; the module no longer has its own misspelt "الاجرائات"), "إضافة هدية", "هدية", "الجائزة", the spaces of the gift page texts, and the description is in plain Arabic. Words only.

## [1.3.6] - 2026-11-08
- The migration of 1.3.5 also gives the direct menu row the permission `browse-daily-prize` while it has none (an install plants a direct item without one), and the older move migration is back as it was (a migration that already ran is never edited): on a new install the page goes into the section and out again in the same run.

## [1.3.5] - 2026-11-08
- The check-in has one page, so its panel menu row stands on its own (a direct item named «الدخول اليومي»), without a section around it. A migration lifts the row of a server out of the "Daily Prize" section (same row, permission and role bindings, the section's place and icon) and removes the empty section, its role bindings and its record; a page an admin renamed or moved, or a section that holds another page, is left as it is. The older move migration leaves a page that is already a direct item where it is.

## [1.3.4] - 2026-11-08
- The panel says one name for the check-in: "الدخول اليومي" / "Daily Check-in" for its section, its page and its page title (the old names were three, one of them cut in the menu), and the spelling "اليومى" is "اليومي" in every Arabic text of the feature. Words only; no row and no table changes.

## [1.3.3] - 2026-11-06
- The listing says no word of the rooms or the mic (owner decision: nothing here names them); a guard test keeps it so. Test only: the shared words of the tests are neutral.

## [1.3.2] - 2026-11-06
- Test only: the weekly check-in gift form keeps what the operator typed for the chosen prize type (the expire is posted once and saved) and draws the shared expire for exactly the types that have days (adopted from the old reward-forms test).

## [1.3.1] - 2026-11-06
- The "Daily Prize" section stands right after the Users section on a server that already ran 1.3.0 (it had been put at the end of the menu); the sections below it move down by one. Nothing else changes.

## [1.3.0] - 2026-11-06
- The daily check-in has its own "Daily Prize" section in the panel with its page inside (it was a leaf of the Users section); the migration moves the row an older server has, with its id, permission and role bindings.

## [1.2.9] - 2026-11-06
- Test only: the panel-kinds test closes the special-ID feature with the other prize features and checks it is offered while on (its number is a prize kind of its own, so a server with it on is right to offer it).

## [1.2.8] - 2026-11-06
- The medal prize is a kind of the Rewards feature like the others: the daily prize has no medal branch of its own (nothing named `achievement` in the prize types or the granter). Rewards offers it once in the form (with its picker and days), names it, checks it and pays it; while the medals are closed it is not offered, is refused at the save and the claim is refused and rolled back (the gift stays claimable). `MedalPrizeUnavailable` is now `PrizeKindClosed`, thrown for any kind whose feature is off, with the same friendly answer.

## [1.2.7] - 2026-11-05
- The length of the cycle is counted from the gifts when the cache is empty (it was guessed as 28, which sent the streak of a shorter cycle to days with no gift); the grid says "Prize" in its own words; the medals feature is called medals in the listing and the page; tests switch the medals and badges off through their switch (the Null catalogues are gone) and skip what needs the VIP or the store when those are not installed.

## [1.2.6] - 2026-11-05
- The check-in texts of the app are in the app bundle (Resources/i18n/app); the reward screen is registered for the pickers; tests run on the feature and its requires and skip what needs another feature.

## [1.2.5] - 2026-11-05
- Translation keys that belong to the features that own them (medals, badges, store) are not copied here.

## [1.2.4] - 2026-11-05
- Comments say what the code does, not its history; the API inventory is in the feature page; tests follow.

## [1.2.3] - 2026-11-05
- Tests follow a closed feature naming nothing (an empty name, not a feature's word).

## [1.2.2] - 2026-11-05
- Tests: the prizes follow the registry (a closed feature offers, names and pays nothing); the empty server and the field names are covered.

## [1.2.1] - 2026-11-05
- A medal prize is given through the medals call of the base (`medals.grant`), the feature names no event class of the medals feature; tests follow the registry.

## [1.2.0] - 2026-11-05
- Prizes go through the Rewards registry (`Support/PrizeTypes`, surface `daily_prize`): the form offers, the grid and the app show, and the claim pays only the kinds a feature installed on the server registered; a prize whose feature is not installed is not offered, shows no name and is not paid (the claim fails and the gift stays claimable). Coins still credit through the wallet ledger line `daily_gift`.
- Requires `rewards@^1.2`; `vip`, `mall` and `badges` are no longer named in the feature.
- The panel grid has no injected script and no raw button HTML (kit button); the two panel page texts say "daily login prize".
- Names and descriptions in Arabic and English; the seven check-in dialog texts of the app (which had no text on the server) are translated; the app dialogs go through `AppDialog.open` and the feature's picture is `daily_prize.webp`.
- The claim log line keeps the class and the code of a failure, not its message.

## [1.1.27] - 2026-10-30
- Panel accounts have no username: the tests sign in and post an e-mail

## [1.1.26] - 2026-10-28
- Base-clean: feature texts moved out of the base language files, small provider registrations

## [1.1.25] - 2026-10-27
- Base-clean round 5: schema baseline, replays, converge migrations, install fixes

## [1.1.24] - 2026-10-27
- Base-clean integration: lang groups, users columns, portal vocabulary and config seams moved into the features

## [1.1.23] - 2026-10-27
- Base clean final: public files, lang keys and helpers of the feature moved here from the base (no behaviour change).

## [1.1.22] - 2026-10-27
- Base clean final merge: the feature calls, slots and moved classes of the base clean-up waves (no behaviour change).

## [1.1.21] - 2026-10-27
- Names the classes at their new homes (ports moved from the base into their owner features); declares the features it now reads in requires (no behaviour change).
- Reads the base-clean ports from their owning features (new namespaces, optional link declared, inert stand-ins from the owner's Ports::fallbacks()); no behaviour change.

## [1.1.19] - 2026-10-27
- VIP card questions via MembershipCard; DayCount/PackDuration/VipDuration split; messages of this feature moved out of the base CustomNotification (no behaviour change)

## [1.1.18] - 2026-10-27
- Tests that named this feature moved in from tests/ (namespaces and paths only).

## [1.1.17] - 2026-10-27
- Tests that named this feature moved in from tests/ (namespaces and paths only).

## [1.1.16] - 2026-10-27
- The Hindi, Indonesian, Turkish and Urdu language files and texts were removed; the base ships Arabic and English only.

## [1.1.15] - 2026-10-27
- Users balances renamed with no alias: users.di is users.coin_balance, users.coins is users.diamond_balance.

## [1.1.14] - 2026-10-27
- The daily-gift medal word comes with the feature.

## [1.1.13] - 2026-10-26
- The race-test worker scripts and fixtures of this feature moved from tests/ into Modules/DailyPrize/Tests (same file names; only the paths changed).

## [1.1.12] - 2026-10-27
- Reads the wallet's classes from their new home (Wallet module) and keeps its tests in its own Tests folder: same code, new namespaces.

Every released version of this module, newest first. The date is the day the version was released; the notes are what a buyer reads.

## [1.1.11] - 2026-10-27
- The unique claim guard on daily_gift_counts is this feature's own migration (it was half of the base 2026_09_07_120000); the replay wrapper is gone.

## [1.1.10] - 2026-10-26
- Its own texts (Arabic and English) now live in this feature's lang files instead of the base's.

## [1.1.9] - 2026-10-25
- Reads the coin-log, exchange-log and coin-report classes from the wallet (moved in from the base, same code).

## [1.1.8] - 2026-10-26
- The texts only this feature uses live in its own language files (moved from the base language files, wording unchanged).

## [1.1.7] - 2026-10-25
- Two of its tests no longer name the medals' classes: they reach the medals through the place the ranking asks (UserPayload user_achievement_levels) and the medals' table; same checks.

## [1.1.6] - 2026-10-25
- Its tests moved into the module (Modules/DailyPrize/Tests) from the base's tests/ folder; same tests, no code change.

## [1.1.5] - 2026-10-23
- Its replay wrappers load the replay helper from database/migrations/support/ by path (it ships with the migrations; a migration names no app code).

## [1.1.4] - 2026-10-23
- The translation keys only this feature's code uses moved from the base's resources/lang/<code>.json into this module's Resources/lang/<code>.json (same texts, every language): the translator reads them while the feature is enabled, and a base installed alone carries none of them.

## [1.1.3] - 2026-10-23
- Replays, on this feature's tables only, the base migrations of after its first create that touched those tables on a build with every module on (index fixes, user id widenings, double-to-decimal/bigint conversions, dead schema drops): a feature installed later on a base installed alone gets the same schema. A no-op on every server that already had the feature and on a build with every module on.

## [1.1.2] - 2026-10-23
- Requires `wallet@^1`: the coin ledger (`user_coin_logs`, the company wallets, the credit/debit services) is the wallet feature's since 2026-10-23 (owner decision: the wallet is not the base); a base installed alone has no ledger.

## [1.1.1] - 2026-10-21
- Reads the items catalogue through the `\App\Contracts\WareCatalog` port (typed questions) instead of naming the bag's classes: nothing outside the bag names `Ware`, its repository or its pickers any more. Behaviour is unchanged.
- The coin-report registry the daily prize registers its coin rows with is now the base's `UserCoinReportSources` (a name of its own); behaviour is unchanged.
- Complete and separate: the daily prize names no other feature. A VIP, store-item or badge gift is paid, and named for the panel and the app, through the base's reward port; the panel offers a gift kind only where the feature that owns it is on, and a claim of a kind whose feature is off is refused and rolled back (the gift stays claimable) instead of being recorded as received.
- The app shows a store-item or VIP gift by the name the owning feature gives it (it used to show the kind of frame); the coin rows of the user's coin report are registered with the base's coin-report registry instead of the events feature's.
- Creating a medal gift from the panel works again (the form posted the medal under a name the save did not read).
- Removed what nothing used: the module's empty config, views, assets, build files and placeholder folders, a duplicated week builder, an unused service method, two translation keys no code read, and the same target-reading code that was written twice in the gift model.


## [1.0.0] - 2026-10-19
- First release as a module of its own: the daily check-in prize. A user opens the prize once every 24 hours and receives the day's gift from a weekly cycle the panel defines (coins, VIP, a store item, an achievement or a badge).
- Panel: the Weekly Check-in page under Users, with its week types and the gifts of each week.
