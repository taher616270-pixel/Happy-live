# Changelog: gifts

## [1.3.11] - 2026-11-25
- The look `snapy` of `gifts.sheet` (a package look, `preset_only`, picked by the Snapy theme): the one-surface sheet in the colours of the Snapy palette. Texts in Arabic and English.

## [1.3.10] - 2026-11-25
- The look `zujaji` of `gifts.sheet` (a package look, `preset_only`, picked by the Zujaji theme): the one-surface sheet in the colours of the Zujaji palette. Texts in Arabic and English.

## [1.3.9] - 2026-11-25
- The look `nuo` of `gifts.sheet` (a package look, `preset_only`, picked by the Nuo theme): the gift sheet of Naddy Star, the mico sheet in the colours of the Nuo palette. Texts in Arabic and English.

## [1.3.8] - 2026-11-24
- Correction of the 1.3.7 note: `mico` is one more value of the existing `gifts.sheet` select, so the admin sees it in the theme form (there is a switch, the select's); the mico theme's preset will choose it once the Themes feature adds that line (it is not in the preset yet). The declaration itself did not change.

## [1.3.7] - 2026-11-24
- The gift sheet (`gifts.sheet`) declares a third look, `mico` (the mico theme's sheet: its own surface, recipients, tabs, grid and send bar). The theme preset chooses it; the panel has no switch for it. Only a declaration: the sheet of `classic` and `modern`, and how a gift is sent, are unchanged.

## [1.3.6] - 2026-11-21
- The comment of the `GiftLedger` port no longer names `NullGiftLedger` (removed in 10-27): a base without the gifts registers no `gift_ledger.*` call and each asking feature answers its own default.

## [1.3.5] - 2026-11-21
- Arabic: `Gift ID` reads `ID الهدية`. ID is never translated (owner rule 2026-11-08). The keys other features also define (`Gift id`, `numid`, `agency_id`, `owner_id`, `box_id`, `from_uid`) are left as they are: changing one module of several would add a new disagreement between them.

## [1.3.4] - 2026-11-20
- The gifts' calls to the other features (`gift_ledger`, `gift_catalogue`, `gift_bag`, `feed_gifts`) are registered by one `registerPorts()`, called from `register()` and again from `registerFeatureCalls()`, so a test that flushes the calls can give them back.

## [1.3.3] - 2026-11-20
- The install no longer refuses the feature on its own widening of `gifts.price` (2026_11_16_200000, an `ALTER TABLE ... MODIFY` that keeps every value and copies the prices first into its backup table): it is listed in `slots.data.legacy_migrations` like the varchar trim before it, so a clean install of the gifts on a server that has no gifts yet goes through. The test that installs the gifts and the lucky gifts on an empty server pins it.

## [1.3.2] - 2026-11-20
- The gifts list draws the gift's own still picture as the poster of its animation (the "Gift animation" column), so on a phone the stage is not empty while the animation waits for one of the places to play. The "Gift icon" column is that still picture itself and carries no poster.

## [1.3.1] - 2026-11-18
- The feature call `gifts.banner_look` (total, sender id) answers `GiftBannerLook::for` for the place that announces a costly gift, so the room names no gift class.

## [1.3.0] - 2026-11-18
- Gift banner by coin range (owner 2026-11-11/12). New table `f_gifts__banner_ranges` (min/max coins as BIGINT, the strip, its type, on/off) and the screen "Gift banner ranges" in the Gifts menu (the feature's own permissions `gifts.browse|create|edit|delete-banner-ranges`, named in every language): a range may not share a coin with another active one, the last may have no end, nothing exceeds 9x10^15. Gift Settings has a "Gift banner" section: the coin value a gift must reach to draw a strip (the setting `total_gift_price` the rooms already read; it is now edited here) and the default strip (`gift_banner_default_image`/`_type`; empty = the strip the app carries). `GiftBannerLook::for(total, senderId)` answers the look in the owner's order: the sender's VIP strip, else the range, else the default, else none. The VIP strip comes through the feature call `vip.privilege_item` (owned by the VIP feature, nothing here names it); the feature registers the VIP privilege kind 40 "Gift banner" (mode item, one product per level like the VIP icon). The strip is an SVGA only (the app draws the avatars and the price into it by name): the ranges screen offers that type alone and refuses any other file, the default strip is checked the same way, and the look answers nothing for a strip of another type, so a VIP product that has only a picture draws the next step's strip. The VIP answer is kept 60 seconds per sender: a costly gift is rare, and telling the gifts when a level changes would make the VIP feature name them. Nothing sends the look yet: the place that announces the gift adds it to its payload.

## [1.2.158] - 2026-11-16
- The text of a badge is plain text: markup is stripped and control characters become a space (a badge with no text left is dropped), and the icon must be https (http is dropped). The bag answers the badges of its gifts too: it is the same catalogue call (`gifts/v2?type=-1`), one question for the whole list, and a test pins it. A gift held in the bag is sent without the VIP level (it is the sender's own), for as many units as the bag holds; a test pins that as intended.

## [1.2.157] - 2026-11-16
- Big numbers (owner rule 2026-11-16: a coin value holds up to 9x10^15, a client puts $1 = 50 million coins): `gifts.price` is a BIGINT (was INT, 2,147,483,647 at most) by the migration 2026_11_16_200000, which copies every price first into `f_gifts__price_backup_20261116` and whose down() narrows only when no price is above the INT range. The gift form accepts a price up to 9,000,000,000,000,000. The sending count (`num`, at most 100000 gifts per send) is a count, not a coin value, and stays.

## [1.2.156] - 2026-11-16
- A badge a feature puts on a gift may name its event (`event`: lower case letters and _, up to 32; a name that does not fit is dropped and the badge stays). It is answered per badge in gifts/v2 and in the bag, so the app can style the badge by the event (the app's `gift.badge_style` place, filled by the events feature). GiftBadges.php is now part of the signed content of the gifts feature.

## [1.2.155] - 2026-11-16
- A room send whose `toUid` names an id that is nobody is refused before the charge (translated `gifts::api.gift_no_receiver`, en/ar; the check is in VoiceRooms 1.5.91). The lucky gifts' combo field moved to the Lucky Gift Settings page: Gift Settings keeps the normal combo, the stop switch and the platform cut, and the page text and the three lucky lines left the lang files for the lucky add-on's. The gifts no longer ask the CP section of a gift (there is none).

## [1.2.154] - 2026-11-16
- Owner, 2026-11-16: the gifts box has no VIP section and no CP section. The migration 2026_11_16_100000 moves every gift of a vip/cp category into the first plain ('normal') category in the panel order (sort, then id; the gift's type goes back to 1; its vip_level and everything else stay), turns the lowest vip/cp row into a plain one when the database has none, and removes the vip/cp rows. It saves them first (f_gifts__vip_cp_categories_backup_20261116, f_gifts__vip_cp_gifts_backup_20261116), logs the target category and the moved count ("gifts: vip/cp categories moved"), moves the catalogue stamp, and down() puts the rows and the gifts back. The two category kinds are gone from the code: the category form offers normal and lucky only, Gift::TYPE_BY_CATEGORY_TYPE holds lucky only, the batch move excludes lucky only, the VIP image column of the gift list is gone and the lang lines CP/cp/VIP are removed. The level a gift asks for (`vip_level`) is a field of the gift form in EVERY section (it was drawn only inside a VIP category, so a VIP gift of another section could not be given a level and showed no badge) and a column of the list. A send below the level is refused with a translated text that names the level (gifts::api.gift_needs_vip, en/ar), not the English "vip N to send this gift". New port `Modules\Gifts\Support\Gifts\GiftBadges` (a feature puts a named badge on gifts of any section; gifts/v2 and the bag answer `badges` per gift; one question per response).
## [1.2.153] - 2026-11-15
- A price edited before 1.2.141 never reached the phones that held a copy of the catalogue (gift EEE: 33 in the panel, 0 on the phone): the migration 2026_11_15_100000 moves the `gifts_update_at` stamp once and drops the server's per-gift copies, so every phone reads the catalogue as it is. The entrance effect and the waterfall switch comes back to the gifts that play it: `show_entrance` is registered as a room-effect switch (default ON), declared in the column file, and 2026_11_15_110000 gives the column back (it was dropped by the store on 11-07, so `change_room_effect` lost the key and the app read the missing key as OFF for everybody); the people who had switched it off are put back from the store's backup `f_mall__user_settings_entrance_backup_20261107`, everybody else is ON.

## [1.2.152] - 2026-11-15
- The sender's debit goes through the wallet's one door, `CoinDebit::chargeMerged($user, $total, gifts, $giftName)` (the conditional UPDATE, the history line and the coin ledger pair in one transaction), instead of the raw `decrementUserCoins` plus a hand-written `CoinLedger::record` (the no-raw-door ratchet counted it). Same balance, same history line (with the gift's name), same ledger pair; a negative total is still refused with NotInfMoneyException and a zero one still writes nothing. The gifts no longer name the rooms: the medals of the place a gift was sent at are told through the call `place_medals.add_received` (was `room_medals.add_received`, answered by the room medals add-on, which registers the new name), and the column of the place id is read through `LedgerNames::PLACE_COLUMN`. Test renamed `GiftMedalsAreToldPerGiftAndPerPlaceTest` (it takes the real answer back by the registry's own snapshot, naming no room feature).

## [1.2.151] - 2026-11-15
- (branch 1.2.147) The gift medals and the room medals are told what they need: the sender's coins go to gift_medals.add_sent WITH the gift they were spent on (a gift medal is about one gift; recordSentMedal takes the gift id, no id tells nothing), and a gift sent in a room, to anybody, goes to room_medals.add_received with the room and the value of its rows (once per send, after the commit, nothing for a retried batch that wrote no row). The catalogue answers gift_catalogue.options (id => name of the enabled gifts, in the panel order) and gift_catalogue.images (id => picture url) for the forms that pick a gift.
- (branch 1.2.148) The coins of a gift leave the sender through the wallet's debit statement (UserRepository::decrementUserCoins) in one transaction with the coin ledger pair of the movement (CoinLedger::record, type gifts, the balance after), the user's history line (the gift type's own queued, merged line, now booked beside the debit instead of before it in GiftPayment) and the month's sent counter, instead of a raw UPDATE of users.coin_balance: the movement is no longer missing from the ledger. A refusal still answers with the required/available numbers and writes nothing. The demo send follows the same path.
- (branch 1.2.149) Test only (money review of 1.2.148): the debit of a coin gift is now pinned where it had slipped through: a send called alone, with no outer transaction, goes back whole when it fails after the debit; the history line the send queues carries the balance before (read from the row, not a stale model), a negative amount, the gift's name and the gifts type; a negative total mints nothing, a zero one writes nothing, a deleted sender cannot pay. No code change.
- (branch 1.2.150) Merged int/final-srv (b82f76cf86) into the ranking and medals branch. The old lucky engine stays removed (the branch's lucky edits are not carried); the coin debit through the wallet ledger (1.2.148), its tests (1.2.149) and the gift medals told per gift and per room (1.2.147 branch build) are kept. The test of recordSentMedal follows its three arguments (the gift id). No other change.

## [1.2.148] - 2026-11-14
- Test only: the ownership test no longer names the users settings screen (it is removed); it proves the dashboard charts, the gifts-today card and the kill switch on the Gift Settings page, which stay when that screen goes. No behaviour change.

## [1.2.147] - 2026-11-14
- GiftProfitSources takes the name of its profit column (app_profit_coins by default), so the lucky gifts hand the profit log their rounds table. Comments and docs no longer name the old lucky engine. The tests that named it follow the one lucky engine.

## [1.2.146] - 2026-11-14
- The migration `2026_11_14_300000` (the flowers columns of users, with their backup) is recorded in the module's migration inventory. No code change.

## [1.2.145] - 2026-11-14
- Test only: the flowers-drop test now proves the edges of the backup (the largest unsigned bigint, a 20,4 decimal at its limit, a negative value, NULL beside a value) and that the saved columns are as wide as the source ones; down is compared letter for letter. No behaviour change.
- Data (owner, 2026-11-14: the flowers are removed): migration 2026_11_14_300000 drops `users.flowers` and `users.flowers_value`, which nothing reads or writes any more. Every user who holds a value other than zero is copied first (id and both values) to f_gifts__flowers_backup_20261114; a column that is not there is skipped, so the migration is safe to run again; down puts both columns back with the saved values. The columns are out of users-columns.json and of the casts of the feature. Merge order: after the wallet and agency screens stop reading them.

## [1.2.144] - 2026-11-14
- Two guards of tests/Unit were red after the gift price and detail card work, and the ceilings are untouched: the "Gifts" text was written again in this module's ar and en files although the base defines it (BaseKeysHaveOneDefinerTest): the two lines are gone and the base's identical text answers; and two tests named the old ledger column of the room owner in a literal (OpenFeaturesNameNoRoomTest counted 7 mentions against a ceiling of 5): they read it from LedgerNames::OWNER_COLUMN, the one file that keeps the stored name.

## [1.2.143] - 2026-11-14
- Inventory only: migration 2026_11_14_200000 (the English gift names folded into the translations) is recorded in `Database/migrations.inventory.json`, so `tools/migrations/inventory.php` stops reporting it as unrecorded. No behaviour change.

## [1.2.142] - 2026-11-13
- Panel and app (owner, gift EEE): the tabs of the gift sheet (Gifts, CP gifts, Lucky Gifts) are named in the language of the user from the translation system (a category with no text of the reader's language falls back to the default text translated, not to English). The gift detail page: the animation is shown inside its own card named Animation (a second card for the second animation), the labels are words (no column names), the thumbnail is small, the page is the head, four figures, the pictures and one details card. Times sent is counted from the sending log (gift_logs) in one read, also in the list (the use_count column is a weekly popularity, not a total). The gift has ONE name field (the default language's text) and the other languages come from the translation page: the old English name (gifts.e_name) is folded into the English translation by migration 2026_11_14_200000 (every row is copied first to f_gifts__names_backup_20261114; a translation somebody wrote is kept; the column stays and mirrors the English translation until its readers move), and the app answers the gift name in the reader's language. The unused English Name labels are gone.

## [1.2.141] - 2026-11-13
- Money (owner, gift EEE): a gift has a price and it is at least 1 coin: the form refuses an empty or zero price, a send of a gift priced less than 1 is refused (it was free to send), the catalogue does not offer it. A price edited in the panel reached the panel and the server's cache but never the phones (they compare a stamp that only the on/off switch and the animation moved): every field a phone shows (name, price, pictures, sort, category, VIP level, enable) now moves the stamp. No schema change.

## [1.2.140] - 2026-11-12
- Themes: the gift sheet and the gift button are pages the active theme can look at differently: points `gifts.sheet` (classic, modern) and `gifts.button` (classic, picture_icons) in `slots.theme_looks`, names in `Resources/lang/{en,ar}/looks.php`. The app draws the classic one when no look is chosen. No data change.

## [1.2.139] - 2026-11-12
- Portals (owner, 11-12): the gifts tab of a user's profile in the country, region and BD portals no longer prints the account's totals of diamonds (received / sent): a portal shows nobody's money but its owner's. The admin panel keeps them; the listed gifts are unchanged.

## [1.2.137] - 2026-11-11
- Panel (owner, v38): the gift form previews the icon and the animation (add and edit alike): the picture at once, the SVGA/MP4 played in place, the kind detected from the file next to it; the animation types of the select are the Animated Media feature's list (`AnimatedMedia::formOptions`).

## [1.2.135] - 2026-11-11
- Panel (owner, v38): the gift category form has ONE title field in the default language, no language tab (the other languages come from the translation page; the title is registered there as a key of `gift_categories.title`); the add-a-gift form and the edit form are one form and the price is required in both; the animation types of the form include PAG; a category is named by the title the admin wrote (default language first) in the filter tabs, the category list, the move pickers and the gift page, whatever its type; the edit form no longer draws an id field the add form lacks.

## [1.2.133] - 2026-11-10
- Test only: the tests follow the dollar wallet into the wallet (`Modules\Wallet\...` instead of `Modules\WalletDollars\...`). No behaviour change.

## [1.2.132] - 2026-11-10
- Tests only: Issue380AdminControllersExceptionLeakTest held ten tests of five features; the four that are the gifts own (gift and gift category cache and order failures) are GiftsAdminControllersExceptionLeakTest now, fixed for the permission check and the order save that names its category, and logging counted once whoever logs it; the other six (store, users, reels) went to their owners as a patch. A dead import of the audio gifts resource is gone from M1PortsFromBaseTest. No behaviour change

## [1.2.131] - 2026-11-10
- Texts only: the gift settings page keys are English texts (they were Arabic sentences used as keys); the Arabic stays in ar.json as before. No behaviour change

## [1.2.128] - 2026-11-10
- Panel kit: no HTML written in PHP in the gifts grid and the gift summary: the gift name is a kit link, the music gift mark is the kit corner badge (a view), the summary card, the refresh notice and the monthly ranking strips are views of the kit (the inline-style buttons are kit pill tabs). The coin amount cells wait for a kit cell. No behaviour change

## [1.2.126] - 2026-11-10
- Panel kit: the gift settings page ends with the kit save bar (was a hand-written submit button), the gift log search and reset buttons are kit buttons, and the switch error is a panel toast instead of a browser alert. No behaviour change

## [1.2.125] - 2026-11-10
- Tests only: the gift categories sort-update and clear-cache routes have tests (order written, api cache key dropped). No behaviour change

## [1.2.124] - 2026-11-10
- Tests only: M1PortsFromBaseTest no longer uses the removed NullEventRewardReports (the events port default is the consumer's own now; that assertion is dropped with the class), and the colour-name test turns the store on before it registers its part. No behaviour change

## [1.2.123] - 2026-11-10
- Migration only: the migration that arranges the Gifts menu section carries the layout rule inline (DB::table on admin_menu) instead of calling the support class, so it runs with nothing but the database. Same rows and order as before; no behaviour change

## [1.2.122] - 2026-11-10
- Texts only: the keys the base defines in resources/lang and this feature carried again with another text: the base text is the one shown now (cleanup K-1110); this feature drops its copy of No data available. The panel and the API read the same texts from the base. No behaviour change

## [1.2.121] - 2026-11-10
- Texts only: the keys the base defines in resources/lang and this feature carried again with the very same text (cleanup J-1110); this feature drops its legacy copies, identical to the base text, of Edit, Sender, Gifts, Level, No data available. The panel and the API read the same texts from the base. No behaviour change

## [1.2.120] - 2026-11-09
- Changed: the text of the instant-send (zero) option of the gift settings page was dialect ("الهدية تروح مع الضغطة على طول من غير كومبو"); the key is the plain text now, in `ar.json`, `en.json` and the page. The app text "If you sell gifts, you'll earn more than 1000 times." reads in plain Arabic ("أكثر", "كوينز").

## [1.2.119] - 2026-11-09
- Changed: the texts of the gift settings page are plain standard Arabic (five keys of the language files and the page were written in dialect: "اللي", "بيستناها", "مفيش", ...); the key is now the text itself, in every language file and in the page. The app text `{price} Coins` reads "{price} كوينز" (it read "عملات"). A guard (`GiftsModulesPlainArabicTest`, in the lucky gifts add-on) keeps dialect and the old coin word out of this feature and its add-on.

## [1.2.118] - 2026-11-10
- Texts only: the keys that several features carried with the same text (and the same spelling mistakes) are defined once, right, in the base (resources/lang); this feature drops its copy of level_num, gift_price, lose. The panel and the API read the same texts from the base. No behaviour change

## [1.2.117] - 2026-11-08
- Changed: the app text `Coin` is no longer defined here; the Wallet owns `Coin` and `Coins` (the term is "كوينز"), and this feature requires wallet@^1.

## [1.2.116] - 2026-11-08
- Tests: the open category tab of the gifts list is marked active (and only it).

## [1.2.115] - 2026-11-08
- Changed: the category tabs of the gifts list and the tabs of the gift summary are the kit tab strip (`panel.partials.pill-tab-strip`), drawn before the grid; the open tab is not read as a filter, so an empty tab shows the plain empty state and Clear filters stays on the tab.

## [1.2.114] - 2026-11-08
- Fixed: editing a gift category with the order field empty answered 500 (the order column is NOT NULL and the observer numbers a new row only); an edit with an empty order keeps the order the category has.
- Fixed: the type of a category is checked against the four known ones (normal, lucky_gift, cp, vip); a wrong one is refused instead of stored.

## [1.2.113] - 2026-11-08
- Fixed: the Arabic of the key `lose` was "صدرات"; it is "الخسارة".

## [1.2.112] - 2026-11-08
- Changed: a gift category needs only its title in the default language: the type defaults to "normal" and the order is numbered when left empty (both were required); the default language is the first tab of the title and marked required.
- Added: a test that no Arabic text of the gifts and the lucky gifts (language files, messages, market listing) is colloquial, and one for the category form.

## [1.2.111] - 2026-11-08
- Changed: a switched-off (or retired) gift is refused for coins only. What is in a user's bag was paid for and stays sendable, so `GiftPayment::charge` looks at `enable` on the coin path and not on the bag path; the feed port and the room gift reader return a gift switched on or off (with its `enable`) instead of hiding it, so the charge decides.
- Added: tests that a switched-off gift in the bag is still sent from the bag and that the same gift is refused for coins with nothing taken.

## [1.2.110] - 2026-11-08
- Fixed: dragging the rows of a category and pressing save did not save (the two routes `POST gifts/clear-cache` and `POST gifts/sort-update` were not declared, so the request fell into `gifts/{type}` and answered 302 while the page said "saved"). Both are declared before `{type}`; they need `edit-gift`, `sort-update` needs the category (422 without it) and only orders that category's own rows.
- Fixed: the inline cell of the list wrote any column (category, price, status) with `edit-gift`; it takes the order (`sort`) only, anything else is 422. The status switch needs `edit-gift` (the `edit_gift_price` slug it also asked for is planted nowhere, so only the wildcard could switch).
- Fixed: a gift with `enable` 2 (the weekly job that retires the least used gifts) read as "on" in the list; only 1 is on.
- Fixed: a gift that is switched off (or retired) could still be sent by id: `GiftPayment::charge` refuses it before any coin or bag unit moves (`gifts::api.gift_unavailable`).
- Added: tests for the drag save, the refusal of an employee who can only browse (403 on order, switch, inline and clear-cache), the inline cell, a retired gift, an unknown category tab, a title with a script, a gift that is off and the sidebar rules (an arranged page, another feature's page).

## [1.2.109] - 2026-11-08
- Fixed: the hint of the lucky gift combo field of Gift Settings asked for a text that is not the one in the language files, so it showed in colloquial Arabic; it now asks for the key that carries the simplified Modern Standard Arabic text.

## [1.2.108] - 2026-11-08
- Changed: the Arabic texts of Gift Settings (the combo), of its messages and of the feature description are simplified Modern Standard Arabic (they were colloquial); the description names no place.
- Changed: the price and the order of the gift form, and the two combo fields of Gift Settings, are text fields with a numeric keypad (a number input draws its digits in the language of the browser interface, tiny Arabic-Indic ones); the type of a category in the categories list is translated; the market listing, the key "reel" and the app text "Lucky gifts" read in simplified Modern Standard Arabic ("videos", "هدايا الحظ").

## [1.2.107] - 2026-11-08
- Fixed: the gifts list had no "Add a gift" button on the "All" tab (the only tab of a new server): the grid disabled the create button and drew a link only inside a category tab. The button is in the toolbar on every tab (on a category tab it opens the form on that category). It was never a permission: the position `admin` holds `create-gift` from the install.
- Added: the gifts list searches by name, filters by category and status, has one tab per category after "All", and an order column the admin edits in the cell (the rows of a category tab can still be dragged). The header of the status column reads "Status", not "Enable/Disable"; the empty buttons of the toolbar are gone.
- Changed: the gift form is name, price, category (a list of the categories made), icon, animation, order and status; only the name is required (the "at least one image" check is gone). With no category yet the page says to make one first and links to the gift categories.
- Fixed: Gift Settings and the lucky reports could stand at the top level of the sidebar (two old migrations planted them next to a page that is not there on a server that installed the gifts alone, and the installer never moves a row whose uri exists). The Gifts section is now: Gifts, Gift Categories, Gift Summary, the lucky gifts pages, Gift Settings last. A fresh install does it (seeder `GiftsMenuSeeder`), an upgrade does it with migration `2026_11_08_000100_arrange_the_gifts_menu_section` and `php artisan gifts:arrange-menu`; a section the admin arranged in Menu Order is left alone. It writes only `parent_id` and `order`.
- Changed: the panel text "lucky gifts" is "هدايا الحظ" in Arabic (was "المحظوظة"), and the note of the lucky category in the gift form is a translated text.
- Added: `GiftsPanelOwnerScreensTest` (create button, tabs, search and filters, inline order, the form, the permissions after the install, the order of the sidebar section).

## [1.2.106] - 2026-11-08
- Fixed: the country senders and receivers boards are registered only where the administrative positions are on the server. They were registered straight from the provider, so a server without that feature died on every artisan boot with Class AreaBoards not found.
- Added: a test that boots the app in a child process with the classes of every feature the gifts do not require refused by the autoloader, and a structural one that bars naming such a class outside callAfterResolving / class_exists.

## [1.2.105] - 2026-11-08
- Fixed: the three migrations that give a ledger column a default (2026_10_30_000300, 2026_11_07_120000, 2026_11_07_130000) read information_schema with the column names aliased, so MySQL 8 (which answers COLUMN_DEFAULT in capitals when nothing is aliased) no longer stops the install with Undefined property stdClass::$column_default. Same statements run on every server; nothing changes where they already ran.
- Added: a test that answers those reads the MySQL 8 way and fails on the unaliased query.

## [1.2.104] - 2026-11-08
- Fixed: the first install of the gifts on a server without another feature's base migration no longer stops half way. The gifts carried a replay of a base migration that only lives in that other feature; it now does nothing (it never changed a row: a replay writes the gifts' own tables only and that migration only reads them). The feature that owns that migration replays it itself.
- Added: a test that installs the gifts, then the lucky gifts, with the real installer on a server with only the base and what they require, and one that fails when any migration of the two loads a file that is not in the base or in their own Replays folder.

## [1.2.103] - 2026-11-08
- Changed: the route baseline no longer lists `POST gifts/send` at all; its entry moved with the route to the patch that brings it back (FOR-VoiceRooms), so the gifts name nothing of where it is sent from.

## [1.2.102] - 2026-11-08
- Changed: `POST gifts/send` (a gift sent inside an audio room or a live) is no longer a route of the gifts: it moved to the rooms patch (`FOR-VoiceRooms`, `Modules/VoiceRooms/Routes/api.php`, same middleware) and comes back when the rooms are installed. Its entry in the route baseline is now required only where the rooms answer (`when_call` `rooms.gift_summary_tab`).

## [1.2.101] - 2026-11-07
- Changed: the app kit names no room and no live stream (362 mentions in 56 files down to the one wire key `room_gift_price`); the gift sheet, the combo and the banners read the place they sit in through `gift.session`, `gift.host` and `gift.open_banner` and report through `gift.sent`. The one-to-one conversation gets a gift card message and a gift entry in its attach menu.
- Changed: the app kit sends one `Idempotency-Key` per tap of the send button on every gift route, and a retry of that tap carries the same key, so a retry after a lost answer is not charged twice.
- Added: tests that pin the refusals of `POST gifts/v2/send` to their statuses (407 for a balance that cannot pay, 422 for a VIP level, a bag without the units, a banned receiver and `num` above 100000), each with nothing charged and no ledger row.

## [1.2.100] - 2026-11-07
- Added: `POST gifts/v2/send` (`place`, `place_id`, `id`, `toUid`, `num`, `type`): one gift to one receiver at any place an installed, open feature registered as `gift_place.<kind>` with a `send_check`. A kind nobody owns, a place whose feature is closed and a place without a `send_check` are one 404 before a coin moves; the place's own `send_record` (inside the transaction) and `send_notify` (after the commit) are optional. Behind `banned:send_gift`, `idempotent:gift.place_send` and its own limit of 120 a minute per user.
- Added: the app text "Send a gift" (the label of the gift entry in a conversation's attach menu), Arabic in `Resources/i18n/app/ar.json`.
- Changed: migration 2026_10_28_000099 backfills `gift_logs.giftName` by id ranges of 5000 instead of one UPDATE over the table (no long lock on a client with millions of rows); still safe to run twice.
- Fixed: the `expire` days of the bag are counted by the database with the clock (`NOW()`) the bag filter uses, not by PHP's: with the two clocks apart a row about to run out could read as two days or more.

## [1.2.99] - 2026-11-07
- Changed: the bag tab of GET gifts/v2 (type=-1) lists one entry per gift holding the sum of its live rows (a gift granted twice was two entries), leaves out a row with no units and a gift that is off sale, and `expire` is the whole days left of the soonest row that expires (0 when none expires) instead of the length granted, which the app prints as "Expires in: N".

## [1.2.98] - 2026-11-07
- Fixed: migration 2026_10_28_000099 gives the gift_logs rows whose giftName is NULL the empty name before 2026_10_28_000100 makes the column NOT NULL; on a strict server that ALTER failed with 1265 on carried-over rows.
- Changed: the market listing names no place any more (the Arabic, French, Turkish, German and Russian texts said rooms and live streams).

## [1.2.97] - 2026-11-07
- Fixed: `GiftLedger::recordCarry` wrote its gift_logs row without `giftName`; the column is NOT NULL since 2026_10_28_000100, so the carry (RemainingDiamondUsersCommand) failed with 1364 on a strict MySQL. The row now carries an empty name.

## [1.2.96] - 2026-11-07
- Fixed: the bag tab of GET gifts/v2 (`type=-1`, what the app sends) now carries each gift's `quantity` and `expire`; they were only added for `type=11`, so the app showed every bag gift as x0.

## [1.2.95] - 2026-11-07
- Changed: the owners' side of the events boards is called `place_owner` (`GiftLedger::SIDE_PLACE_OWNER`); the old word `roomowner` is still read as the same side (`LedgerNames::LEGACY_OWNER_SIDE`) until the PK event pages and the events' `GiftBoards` are changed to the new one, then it goes.

## [1.2.94] - 2026-11-07
- Changed: the ranking sections of the places' owners are the ones the installed places declare (`gift_place.<kind>`: `ranking_section` + `ranking_column`), not a section the gifts name; `LedgerNames::OWNER_SECTION` is gone. With no place that declares one there is no such section.

## [1.2.93] - 2026-11-07
- Changed: the gifts name no place of their own. The send inside an audio room or a live (the route `POST gifts/send`, the room events `RoomGiftSent / RoomGiftCredited / RoomGiftCounted / RoomCharismaCredited`, the banner, the chat line, the `GiftRooms` port, `ReceiverGiftDTO::fromRoom`, `GiftLogService`) is the rooms' code now, and so are the room reads of the ledger (`roomSenders`, `roomBoard`, `roomBoardTotal`, `hourHotTotal`, `topSenderOfRoomOwner`, `listReceived`), the room column of the gift log table, the rooms tab of the Gift Summary page and the two room tabs of the diamond statistics. The rooms register their kinds with `gift_place.<kind>` and read the ledger through `gift_ledger.logs`.
- Added: `GiftLogColumns` (a place feature adds its column to the gift log table of a profile), `LedgerNames` (the one file that names the owner column of the ledger and the owner side of the events boards).
- Changed: `GiftLedger::SIDE_ROOM_OWNER` is `SIDE_PLACE_OWNER`; `DemoGifts::recordRoomGift` is `recordGift($kind, $placeId, $columns)`; `GiftContext::room()/luckyRoom()` are gone (a place builds its context with `GiftContext::at`).
- Fixed: `gift_logs.receiver_obtain` (and total, agency_id, the two family ids) get the default 0 when the table has none (migration 2026_11_07_130000), so a place that asks for no attribution (a moment, a reel) can book its row; it failed with error 1364.
- Removed: the calls `gifts.show_banner`, `gifts.room_totals`, `gifts.room_senders` and `gift_ledger.{room_board, room_board_total, hour_hot_total, top_sender_of_room_owner}`, the room relations on `GiftLog` and the `room` relations the gifts added to the room model (the rooms land them), `NullGiftRooms`, `users.room_coins` (the rooms' column now).

## [1.2.92] - 2026-11-07
- Added: a send is made at a place the gifts know only as a kind and an id (`GiftContext::at`); the place registers `gift_place.<kind>` (its id column, attribution, bucket, batch-key column, ranking section) and a kind nobody owns is refused before a coin moves. Two general events, `GiftCredited` (inside the send, coins only) and `GiftSent` (after the commit).
- Added: a migration that gives `gift_logs.roomowner_id` its 0 default, for sends that name no owner column.
- Removed: `GiftSurface` and the `SURFACE_*` constants of the `FeedGifts` port.

## [1.2.91] - 2026-11-07
- Removed: the country top-senders hook (`CountrySupporters`, `Country::supporters` and its null twin); the profile removed `CountryListParts` it fed (profile 2.10.1) and nothing reads it. Boot no longer touches the profile.
- Changed: `GiftNotSendableException` implements `ToastsItsMessage` (a refusal reaches the panel toast with its message).
- Added: `UpdateUserWhenSendGift::recordSentMedal` tells `gift_medals.add_sent` after the commit of a moment, reel or room send (not the lucky or demo sends); the gift reward kind `GiftRewardKind` (key `gift`), registered only while Rewards is installed.

## [1.2.90] - 2026-11-04
- Merge of the build 10 base, the VIP release (Mokalled) and the store batch: the module takes the merged files; no behaviour change of its own.

## [1.2.89] - 2026-11-03
- Code only: the class names, calls and feature names that pointed at the inventory feature now point at mall, where the bag was merged (renamed, same behaviour); merged with the build 9 releases of this module.

## [1.2.88] - 2026-11-03
- The provider registers the gift class under the key `gift` (`FeatureModels::register`), so the VIP and the rest ask `FeatureModels::of('gift')` and never name `Gift`.
- Fix: The migrations inventory (`Database/migrations.inventory.json`) is regenerated after the build 9 merge; no behaviour change.

## [1.2.87] - 2026-11-03
- The feature validator test moved to the base tests, where it belongs.

## [1.2.86] - 2026-11-02
- The exp key of a gift (`batchKey`) is required by `update()` and `updateUsers()`: every gift path sends one, and a replayed job without it would pay exp twice. Removed the commands `diamonds:recompute-totals` and `gift-logs:fix-total-diff` (unscheduled): `users.total_diamond_send` / `total_diamond_received` are now exp from every source, and recomputing them from `gift_logs` would wipe the exp of the VIP, the mall and the rest.

## [1.2.85] - 2026-11-02
- The exp of a gift goes through the one door `levels.award_exp` instead of the level classes: the sender is awarded wealth exp (source `gifts.sent`) and each receiver charm exp (`gifts.received`), keyed by the send's batch key so a repeat counts once; the two sources are registered in the `levels.exp_sources` slot. The gifts no longer raise `users.total_diamond_send` / `total_diamond_received` themselves (the levels do, with their multiplier and caps) and no longer check or announce a level. Levels is no longer required: without it a gift passes and earns no exp, and the chat line has no level image. Removed `GiftsExpSource` and the two unused exp-percentage labels.

## [1.2.84] - 2026-11-01
- Code only: the follow, UID and country classes it names moved into the profile module (renamed namespaces, same behaviour). The country top-senders relation asks for the Profile module (the PersonalData module is gone).

## [1.2.83] - 2026-10-30
- The gift send has its own per-user limit (120 a minute) in place of the shared throttle:api, and the group no longer strips every throttle (reads keep the default); the lucky send keeps its named limiter

## [1.2.82] - 2026-10-30
- The Gift Settings page draws the lucky combo field only where the lucky add-on is installed, and its hint reads in the panel language (the text key had drifted from its translation); the gift form's music switch uses the shared yes/no states

## [1.2.81] - 2026-10-30
- gift_logs.roomowner_obtain gets its default 0: the send stopped writing it, and on a table built from the migrations every room send died on the missing default

## [1.2.80] - 2026-10-30
- A fresh install seeds the gift send switch (close_open_gifts) as open; an unset switch reads as stopped, so no gift could be sent until an admin found the setting

## [1.2.79] - 2026-10-30
- personal_data is no longer required: the country top senders are offered to its country list only when it is installed

## [1.2.78] - 2026-10-30
- Tests follow the move of the dollar classes to wallet_dollars

## [1.2.77] - 2026-10-30
- The supporters card (get-users-support) is the gifts feature's; its medals come through UserPayload. The receiver's diamonds go through diamonds.* FeatureCalls (agencies answer). The app's Arabic moves to Resources/i18n/app.

## [1.2.76] - 2026-10-30
- Panel preview removed: tests follow it (no is_preview fixtures, no preview-surface tests)

## [1.2.75] - 2026-10-30
- Panel accounts have no username: the tests sign in and post an e-mail

## [1.2.74] - 2026-10-29
- Round 13: portal roles registered again, login/UrlValidator/array-input hardening, generic naming

## [1.2.73] - 2026-10-29
- The gift settings screen no longer sets a blank description; no behaviour change.

## [1.2.72] - 2026-10-29
- Base clean-up round 9: animation formats moved to animated_media, guarded-key registry renamed, ledger settlement slots moved to wallet, dead base code removed

## [1.2.71] - 2026-10-29
- Base clean-up round 7: wording, helpers and wire keys the base owned, moved into the features

## [1.2.70] - 2026-10-29
- Laravel 13: migrations and builders no longer use the removed Doctrine schema manager, unsignedDecimal or the old firstOrCreate signature

## [1.2.69] - 2026-10-28
- Laravel 13: the User/Room scope withoutAppends is now withoutProfileAppends (Eloquent Model gained its own withoutAppends); no behaviour change

## [1.2.68] - 2026-10-28
- Base-clean: the admin_users / user_settings columns this feature owns are added by its own guarded migration; base text and lang cleanups

## [1.2.67] - 2026-10-28
- Base-clean: the base lists no reward type or retired gate of its own (registered here), generic panel class names, tests moved in

## [1.2.66] - 2026-10-28
- Base-clean: feature texts moved out of the base language files, small provider registrations

## [1.2.65] - 2026-10-27
- Base-clean round 5: schema baseline, replays, converge migrations, install fixes

## [1.2.64] - 2026-10-27
- Base-clean round 3: lang, scheduled commands, supervisor files, test names and base-only wording follow the features

## [1.2.63] - 2026-10-27
- Base-clean final pass: feature code and words that lived in the base moved to the features; lang, docs and fixtures follow

## [1.2.62] - 2026-10-27
- Base-clean integration: lang groups, users columns, portal vocabulary and config seams moved into the features

## [1.2.61] - 2026-10-27
- Base clean final: public files, lang keys and helpers of the feature moved here from the base (no behaviour change).

## [1.2.60] - 2026-10-27
- Base clean final merge: the feature calls, slots and moved classes of the base clean-up waves (no behaviour change).

## [1.2.59] - 2026-10-27
- Names the classes at their new homes (ports moved from the base into their owner features); declares the features it now reads in requires (no behaviour change).
- Base clean: rooms card, hidden columns, membership rows, room card and ware reads registered by their features
- Base clean: declares its protected settings keys (MoneyKeyGuardService::protect), owns the transfer floor, target rate key and withdrawal rate it used to read from Common; places region and country senders of official messages; room members scope
- Base clean: public calls and slots in place of base-owned user-hub code (badge.grant, balance column and card, events winner card, no-family filter, level image)
- No longer requires realtime_server and no channel mapper registration (the base has one public ticker and one private user channel).
- Base clean-up (group B): the ports, events and resources of this feature that sat in the base now live here, and the features that read them take their inert stand-ins from this feature's Ports::fallbacks(); no behaviour change.
- User hub cleanup 10-27: macros, statistics, rooms tab and list slots moved to their features; call sites and tests follow
- Base clean wave A: ports, helpers and exceptions that only this feature used moved here from the base (namespaces and references updated).
- Imports the ladders catalogue from the levels feature it requires.

## [1.2.52] - 2026-10-27
- Tells the realtime mapper its public channel by full name.

## [1.2.51] - 2026-10-27
- The level card, the level-up message, the target message, the VIP grant message, the room-boom prize step and the UserCommon forwarders moved to their owners (no behaviour change)

## [1.2.50] - 2026-10-27
- The user switch show_git of the close-effect screen is registered from here (RoomEffectSwitches).

## [1.2.49] - 2026-10-27
- The charges ledger (Charge, ChargeInvoice) and the coin-movement code that read it (CoinMovement*, ChargePartyPresenter, ChargeActors, ProfileChargeTab, the charge portal traits and screen, the actor show pages) live in Wallet; the base names none of them (FeatureModels 'charge', the User charges relation).

## [1.2.48] - 2026-10-27
- The VIP card is asked as FeatureCalls vip.card (no behaviour change)

## [1.2.47] - 2026-10-27
- VIP card questions via MembershipCard; DayCount/PackDuration/VipDuration split; messages of this feature moved out of the base CustomNotification (no behaviour change)

## [1.2.46] - 2026-10-27
- The new-gift flag of the me answer is registered from here.

## [1.2.45] - 2026-10-27
- Models of this feature moved in from app/Models (namespaces only); the in-room data channel is carried here (RoomDataChannels).

## [1.2.44] - 2026-10-27
- The DiamondReadService parity test and its row in the ports test are gone with the service (moved to AgencyApp).

## [1.2.43] - 2026-10-27
- Requires levels (the exp source reads total_sender_diamonds from Levels).

## [1.2.42] - 2026-10-27
- The gold and flowers_value casts of a user row are registered from here; User.php no longer declares them.

## [1.2.41] - 2026-10-27
- The new_gift flag raised when a user's coin balance goes up is registered from here; User.php no longer raises it.

## [1.2.40] - 2026-10-27
- The rooms and gifts canary-gate tests live here (split from the base test).

## [1.2.39] - 2026-10-27
- Tests that named this feature moved in from tests/ (namespaces and paths only).

## [1.2.38] - 2026-10-27
- Tests that named this feature moved in from tests/ (namespaces and paths only).

## [1.2.37] - 2026-10-27
- Tests of this feature moved in from tests/ (names unchanged)

## [1.2.36] - 2026-10-27
- The Hindi, Indonesian, Turkish and Urdu language files and texts were removed; the base ships Arabic and English only.

## [1.2.35] - 2026-10-27
- Its users columns now live in its own Database/users-columns.json. Its dashboard card URLs are registered here.

## [1.2.34] - 2026-10-27
- Users balances renamed with no alias: users.di is users.coin_balance, users.coins is users.diamond_balance.

## [1.2.33] - 2026-10-27
- The gl:refactor command and its SQL moved here from the base.

## [1.2.32] - 2026-10-27
- Adds the gifts part of the data-user answer.

## [1.2.31] - 2026-10-30
- Adds the gifts sent / received rows and cards to the user statistics screen; registers its queue.

## [1.2.30] - 2026-10-30
- The race-test worker scripts and fixtures of this feature moved from tests/ into Modules/Gifts/Tests (same file names; only the paths changed).

## [1.2.29] - 2026-10-30
- Tests helpers that named this feature moved into Modules/Gifts/Tests (names identical; namespace and paths only).

## [1.2.28] - 2026-10-25
- Its tests and race workers live under the module's Tests folder (moved as they were: namespace and path only).

## [1.2.27] - 2026-10-25
- The gift and lucky-gift requests, the gift banner and the lucky win banner name the place place_id (room_id is refused).

## [1.2.26] - 2026-10-27
- Reads the wallet's classes from their new home (Wallet module) and keeps its tests in its own Tests folder: same code, new namespaces.

## [1.2.25] - 2026-10-26
- The API replies carry uid and id only (public_id / base_id are gone); the draw of the UID belongs to the UID add-on.

## [1.2.24] - 2026-10-27
- Merge of parallel releases of this feature; the notes below are kept as written.

## [1.2.23] - 2026-10-27
- The host agency filter of the gift log is the kit's remote-select; its select2 script is gone.
- Merge of parallel releases of this feature; the notes below are kept as written.

## [1.2.22] - 2026-10-27
- Registers its app-check flag cache_update.gifts itself.

## [1.2.21] - 2026-10-27
- Tells the realtime mapper its gift banner (ChannelMapper::registerBanner); the mapper holds no feature name. The stray GiftsServiceProvider.php.orig is gone.

## [1.2.20] - 2026-10-27
- Re-signed after merging the uid codemod with the panel-on-the-kit views of this release (the views of this feature that moved onto the kit keep the uid wording); no behaviour change of its own.

## [1.2.19] - 2026-10-27
- The public number of a user is uid (users.uuid renamed by the rollout migration 2026_10_28_000000); names, keys and texts that said uuid follow; no other change.

## [1.2.18] - 2026-10-26
- Its own texts (Arabic and English) now live in this feature's lang files instead of the base's.

## [1.2.17] - 2026-10-27
- The clean-up of gifts rows that point at a file that never existed (img = 1.png) is this feature's seeder now (GiftCatalogAssetFixSeeder, in slots.data.seeders), no longer a part of the base's CatalogAssetFixSeeder.

## [1.2.16] - 2026-10-27
- Its queue worker keeps the name it had in the base supervisor file (gifts-worker), so a running image sees no program removed.
- More readers of the user's picture (nullsafe chains) ask the avatar place (App\Support\Avatar::of).

## [1.2.15] - 2026-10-27
- The supervisor program(s) of its queue(s) are this feature's: Modules/Gifts/deploy/supervisor/jobs/ and workers/ (the same flags as the base file they came from), gathered by docker/collect-module-supervisor.php when the module is enabled; the base's supervisor files no longer name them.
- The picture of a user is asked of the avatar place (App\Support\Avatar::of) instead of reading the profile row; same picture when the profile feature is installed.

## [1.2.14] - 2026-10-27
- The room of a gift is asked by its KIND: the request field `target` (`room`, the default, or `stream`) says whether the number names an audio room or a live stream, and the GiftRooms port is asked with it (a number that is both a room id and a stream id is never guessed). The in-room frames go out with the kind of the room that was found.

## [1.2.13] - 2026-10-26
- The gift picker is listed once, and only for the screen that still draws it (room-boom-rewards): the weekly-cp, event-period and weekly-star screens ask the gift catalogue port now; no other change.

## [1.2.12] - 2026-10-26
- The texts only this feature uses live in its own language files (moved from the base language files, wording unchanged).

## [1.2.11] - 2026-10-26
- Re-signed after the base batches were merged together (the moved views, tests and places of this release); no behaviour change of its own.

## [1.2.10] - 2026-10-25
- A gift between a couple asks couples.credit_sent_gift (FeatureCalls) instead of the base's CoupleGifts contract, which left the base; same behaviour.

## [1.2.9] - 2026-10-25
- The top supporters of a user are registered as a UserPayload part under the base's own name.

## [1.2.8] - 2026-10-24
- Requires the realtime server feature (`realtime_server@^1`): the Third Party tab that chooses who gets the chat messages and the gift/game banners over the realtime server left the base for that small shared feature (owner 2026-10-23), so installing this feature installs it first. Behaviour is unchanged.

## [1.2.7] - 2026-10-23
- Its replay wrappers load the replay helper from database/migrations/support/ by path (it ships with the migrations; a migration names no app code).

## [1.2.6] - 2026-10-23
- The translation keys only this feature's code uses moved from the base's resources/lang/<code>.json into this module's Resources/lang/<code>.json (same texts, every language): the translator reads them while the feature is enabled, and a base installed alone carries none of them.

## [1.2.5] - 2026-10-23
- Replays, on this feature's tables only, the base migrations of after its first create that touched those tables on a build with every module on (index fixes, user id widenings, double-to-decimal/bigint conversions, dead schema drops): a feature installed later on a base installed alone gets the same schema. A no-op on every server that already had the feature and on a build with every module on.

## [1.2.4] - 2026-10-23
- `2023_01_17_124336_create_rooms_view` makes the `rooms_view_with_today_rank` view only where the rooms' table is there (CREATE VIEW fails on a missing table); a gifts feature installs on a base without the rooms. Same view where it is.

## [1.2.3] - 2026-10-23
- Requires `wallet@^1`: the coin ledger (`user_coin_logs`, the company wallets, the credit/debit services) is the wallet feature's since 2026-10-23 (owner decision: the wallet is not the base); a base installed alone has no ledger.

## [1.2.2] - 2026-10-23
- The kill-switch section of the Gift Settings page carries no inline colour (the panel UI ratchet).

## [1.2.1] - 2026-10-22
- The top gifted rooms chart tells the dashboard its loaded flag (`window.dashboardLoadedFlags`), as the base's dashboard now asks of every feature widget.

## [1.2.0] - 2026-10-22
- The two dashboard gift charts (top senders / top receivers) live in this module now (`gifts::dashboard.top_senders_chart` / `top_receivers_chart`); the base no longer holds their views nor answers `topSender` / `topReceiver` itself.
- Registers the wallet finance section's "gifts today" card (`finance.stat` id `gifts_today`, answered by the wallet's financeCards reply through `compute`); replaces the `gifts.sent_value` call, which is removed.
- The kill switch for every gift send (`close_open_gifts`) is a section of the Gift Settings page (platform admins only); it left the base's users settings screen. The route and the setting are unchanged.

## [1.1.0] - 2026-10-21
- Files of this module were changed by another feature's clean-r3 patch (a dashboard card, a port rename); re-signed. Behaviour is unchanged.
- Answers `gifts.sent_value` (the giftPrice sum of a window by the sender's or receiver's country) for the wallet's money cards; the dashboard used to read `gift_logs` itself.
- Registers the dashboards' `topSender` / `topReceiver` cards (top senders / receivers by gift value) in the base's `dashboard.card` slot; the base no longer reads `gift_logs` for them. Same numbers, same URLs and permission; a server without the gifts answers 404.
- The gift ledger port answers `sentTotal(userId)` (all-time SUM of giftPrice a user sent), so the levels feature reads a user's totals without naming `Modules\Gifts`.
Clean separation (owner's round-3 order): the feature names no other feature, and carries nothing dead.
- **Ports instead of other features' classes.** The room a gift is sent in comes through the `GiftRooms` port (`App\Support\GiftRooms`, answered by the voice rooms feature; `GiftRoom` carries plain values, never a `Room`). What the add-ons inside a room do for a gift is fired as events (`App\Events\Gifts`: `RoomGiftCredited` for the room target, `RoomGiftSent` for the room PK, `RoomGiftCounted` for the room boom, `RoomCharismaCredited` for the charisma add-on). Unit-target accrual goes through the `UnitTargets` port, the sender level of the lucky response through `LevelTierCatalog`, the chat line's bubble / VIP icon / coloured name through the `chat_decor` user payload, the delete guard of a gift held as a boom prize through the `prizes.delete_blocker` feature call. `GiftContext::room()` takes anything with an id, a uid and a type.
- **Relations other features own are theirs to declare:** `GiftLog::room/agency/cps/cp` (rooms, agencies, couples), `Gift::vip` (VIP), `Room::gifts/topUserGift`, `Agency::giftLogs` are registered by those features' providers; the Null relations answer null/empty without them.
- **The Gift Summary page** draws its rooms and agencies tabs (and the room boom's visitors column) from a new registry, `GiftSummaryTabs`; the agency of a user's gifts-tab filter comes through the `agency.member_name` feature call.
- **New ports for the features that use gifts:** `GiftCatalogue` (find a gift, its model class for a relation, its panel picker), `GiftBag` (put gifts in a bag as a prize), `FeedGifts` (pay a moment/reel a gift), `GiftLedger::logs()` (a read-only ledger query); each has a Null for a server without the gifts. `GiftNotSendableException` and `GiftBannerEvent` moved to the base (`App\Exceptions`, `App\Events\Gifts`) so a caller needs no gift class.
- **Moved out:** PK scoring (`PkGiftScoring`), `PKWork` and `RoomJobFactory` to the room PK add-on; the purge-synthetic-rows diamonds tool to the agencies feature (it reads the ledger through the port).
- **Dead code removed:** the API routes `GET gifts`, `gifts/images`, `user-gifts` and `gifts-by-id` (zero requests on every client, no caller in the app, the panel or the server) with `UserGiftsController`, `GiftService`, six unrouted `GiftController` endpoints and their repository methods; the dead twin methods of `GiftLogController` (the 3% coin helpers, the stream helpers, `myGiftInfo`); `GiftLogUtdResource`, `GiftLogExport`, `GiftRoomResource`; `GiftLogRepository::{getRoomRankingData,getByDailyNew,userGiftInfo,listGiftReceiveLive,listGiftReceiveAudio,topUser}`; `UpdateUserWhenSendGift::{updateReceivedLevels,getLevel,getSenderLevel,getReceiverLevel}` and its level ladder; `Gift::{canPassToCp,scopeCpAllowed}`; the shadow-compare diamonds command; the `international_gift` API key.
- **Dead schema removed** (base migration `2026_10_21_110000_drop_dead_gifts_and_lucky_schema`, rows copied to `*_backup_20261021` first): `gift_logs.{room_gift_status,Summited,platform_obtain,room_boom_level,start_boom_ranking}`, `gifts.{hot,international_gift}` and the broken view `rooms_view_with_today_rank`. `gift_logs.roomowner_obtain` stays on purpose (the owner decision of 2026-09-04 keeps its history). The send no longer writes `room_gift_status` (it cost one `app_features` query per room gift) or `platform_obtain`.
- **Nothing else names the gifts (round 3, part 2):** a guard test reads every other module and the base with the tokenizer and finds no `Modules\Gifts` / `Modules\LuckyGifts` name. Features read gift rows through `App\Support\Gifts\Rows` (a read-only `ReadOnlyBuilder`; a write on it throws) and `GiftLedger` (new typed reads: `topSenderOfRoomOwner`, `agencyBoard`, `receivedObtainToday`, `receivedPriceOnDay`, `receivedPriceThisMonth`, `receivedPerDay`, `receivedOnDay`, and the existing `closeAgencyLogs` / `recordCarry` for the only two writes allowed), show them through `GiftPresenter`, the demo seeder sends through `DemoGifts`. `GiftSummaryTabs` / `GiftSummaryCache` moved to `App\Support`; the panel's drag-and-drop ordering of the gift grids is a `SortableModels` registration of the gifts' provider; the gift picker is registered by the gifts in `HandleActionRegistry`; the `Gift` row left `config/feature_observers.php` (the provider already observed it).
- **Money:** `RemainingDiamondUsersCommand` writes its carry row through `GiftLedger::recordCarry` (same columns, plus `gift_logs.source_type = 'carry:<key>'`, idempotent on the key); see FEATURE.md for the before/after.
- Deploy notes: drain the queues before the first deploy (the lucky job payloads and the PK frames job moved class names; aliases are kept); the broadcast `GiftBannerEvent` changed namespace.
- Registers what the country page shows of the gifts (`AreaSources`): the most generous senders and the best receivers of the last 30 days.
- A gift log no longer carries the couples feature's `cps` / `cp` relations (nothing reads them: the couple boards and the weekly CP event add up the couples feature's own record of received gifts). The `gift_logs.cp_id` column stays until this feature drops it (its migration must be dated after `2026_10_21_100000`, which carries the history over).
- The gift ledger answers the events' boards (`eventBoard`, `eventTotal`, `eventTotalsAbove`: the senders, receivers and room owners ranked by the event's gifts inside a window, with the PK filter) and the gifts feature binds a `GiftCatalogue` (the gifts an event picked through its own pivot table, the admin picker, the first gifts of the catalogue), so the weekly star, the PK event, the event period and the weekly CP no longer name a gift class. Nothing else changes.
- Reports the gifts' giftPrice per member to the ranking through its history port when a board is rebuilt. Behaviour is unchanged.

## [1.0.1] - 2026-10-21
- Round 2 gate: stale class names fixed.
- Names the classes it uses by their new place (the agencies, inventory and rooms classes moved out of `app/`; the old names still resolve through an alias, but a type-hint, a `use` or a `::class` is read as written). Behaviour is unchanged.
- Migrations that altered this module's tables moved in from the base (same names, same bytes, listed in `legacy_migrations`): a base-only migrate stopped on them. The base columns they also added are back in the base as one guarded migration. Behaviour is unchanged.

## [1.0.0] - 2026-10-20
First version as a module (the feature used to be spread over `app/` with the base owning its routes, menu rows, permissions and schedules).
- Code moved to `Modules/Gifts` (namespace `Modules\Gifts`): models, the send services (`SendGiftService` stays the only writer of `gift_logs`), repositories, controllers and resources, panel controllers and actions, console commands, observers, support classes, views, factories.
- Routes: the gift API routes (`gifts`, `gifts/v2`, `gifts/images`, `gifts/send`, `gift-categories`, `my_gifts`, `user-gifts`, `gifts-by-id`) are `Routes/api.php` of the module with the same uris, middleware and order. The panel screens (`gifts`, `gift-categories`, `gift-summary`, `gift-settings`, the preview gifts screen, `close-open-gift`) are `panel_screens` of `feature.json`.
- Panel menu section «Gifts» and its 12 permissions are the feature's (`panel_menu`, `panel_permissions`); a migration records the rows a server already has. The base seeders no longer plant them.
- `app_features.gifts` is the feature's switch: open on a server that already has gift data, closed on a fresh install.
- Scheduled `update-gift-weakly:cron` is registered by the provider (it left `Kernel`).
- `User::giftLogs/giftLogsSender/myGifts`, `Room::gifts/topUserGift`, `Agency::giftLogs`, `Country::supporters` are registered by the provider (same names); the base models do not declare them.
- New registries: `GiftSettingsSections` (add-ons draw a section on the Gift Settings page) and the feature call `gifts.combo_payload` (the room entry's gift combo durations).
- Lucky gifts moved out to the add-on `lucky` (`Modules/LuckyGifts`).
- 42 migrations moved with their names and bytes unchanged; shared index migrations that touch other tables stay in `database/migrations`.
- Upgrade note: restart the queue workers and flush the cache after deploy (serialized models and queued jobs name the old classes; the lucky jobs keep their old names as aliases).
- The base installs without the gifts: the rooms view (reads `gift_logs`) and its rebuild migration moved here; the shared index migrations skip a gift table that is not there (guards added; bytes changed, inventory regenerated on purpose); `2026_10_20_120000_ensure_the_gifts_indexes` restores the skipped indexes when the gifts are installed later.
