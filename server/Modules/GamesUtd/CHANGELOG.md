# Changelog: games_utd

## [2.3.5] - 2026-12-15
### Update notes
- Needs base 1.1.3 or newer. New app build: no. Migrations: none.
- In an Arabic panel, App Appearance settings name the games tab of the bottom bar in Arabic only. If you edited this text, your edit stays.

### For developers
- Added: an Arabic section in FEATURE.md on how to use UTD Games from your own feature.
- Fixed: the Arabic text of the games tab name (`nav_label` of the `default_screen.option` slot) has no English in it. The key is the same.
- Removed: three texts that nothing reads: the panel keys `recharge balance` and `agency_count` (the agencies feature has its own), and the app text `Please check your internet connection`.

## [2.3.4] - 2026-12-15
### Update notes
- Needs base 1.1.3 or newer. New app build: no. Migrations: none.
- The update no longer stops at the feature check on a server that still has the folder of the old Games feature.
- Coming from 2.3.1: the notes of 2.3.2 and 2.3.3 apply too. Run the database migrations, and build the app again for the new game screens.

### For developers
- Fixed: the texts added since the old Games feature are asked by the feature's own name, `games_utd::`, so `feature:validate` and the translator never look for them in an old `Modules/Games` folder.
- Fixed: `games_utd::dashboard.try_again`, the retry button of the duplicate orders report's error page, has its English and Arabic text.

## [2.3.3] - 2026-12-14
### Update notes
- Needs base 1.1.3 or newer. New app build: no. Migrations: 1, adds a column.
- The admins get an alert when the first studio sends a make-up order with no bet behind it, or one above a limit you set in Games > Games Settings. The order is paid as before. You can edit the alert's text or switch it off in the notifications page.
- A new optional list in Third Party Settings > Games: the first studio's addresses. A signed call from another address sends an alert; nothing is refused, and an empty list checks nothing. Wins with no matching bet shows each win's address.
- The Arabic of the app's empty and error screens is formal Arabic. It comes from your server, so no new app build is needed.
- The feature's name on the market is now UTD Games in every language, as in the panel.

### For developers
- Added: `Support/ProviderWatch` sends the alerts after the call is settled; a failure in it is logged only. One address is told once in an hour, and at most 20 alerts of one kind go out in 10 minutes, then one line says there are more.
- Added: `Support/Studios/StudioAddresses` is the one check of an address list, for both studios.
- Added: `f_games_utd__game_win_marks.source_ip` holds the address of every win, matched or not.
- Changed: `WinMarker::record()` returns whether the win has a bet, or null when the mark could not be written.
- Added: two rows in `configs`: `games_utd_studio_addresses` and `games_utd_make_up_alert_limit`.
- Fixed: the second studio's staff notices (`StudioWallet`) are sent after the win's transaction is committed, so a notice that cannot be written never takes a win back.

## [2.3.2] - 2026-12-14
### Update notes
- Reports: "Game profits", the games part of a user's statistics and the games tab of the coins report now count the whole period you choose. Before, they counted the plays of today only.
- The app: a game that does not load shows a clear message with a retry and a close button, on the full page and in the small sheet.
- Importing games again keeps the names you changed and updates the links only. The import checks the security certificate of the address, so an address with a bad one is refused.
- New messages you can edit or switch off in the notifications page: the games opened for a user, a held win was paid, and a held win was not paid.
- The alerts about the second studio are in the notifications page too, so you can edit their text.
- The report of duplicate game orders opens for every platform admin. Before, it was refused to an admin whose role holds only the full permission.
- The reports and the import window follow the language of the panel.
- The Arabic of the app screens, the panel, the alerts and the market page is clearer and formal.
- No table or setting changes. Rebuild the app to get the new game screens.

### For developers
- `Support/PlayTotals` is the one source of play totals: the daily totals plus the raw rows around them.
- `coin_game:archive` and `coin-game:aggregate` return a failure code and log the reason when they fail.
- The staff's alert moved from the type `warning` to `games_utd_studio`, event `games_utd.admin_studio_alert`. Its data keys are the same.
- `GamesVisibility::unlock()` returns whether the games were closed until then. Opening a user's form in the panel writes no unlock.
- Removed, with no route or caller left: `MeasureRequestTimeMiddleware`, `orderDetails` and `userDuplicateOrders` of the archive report.

## [2.3.1] - 2026-12-14
- Stricter source check for studio calls: the second studio opens only after its addresses or its signing secret are saved in Third Party Settings > Games studio. Without one its games are not offered and its calls are refused, and the admins are told. Local addresses, and the address of the admin who saves the list, are not accepted in it. The signing secret must differ from the app keys.
- Before you open the second studio, get the addresses of its servers or a signing secret from the provider. If it is open now without one of them, its games stop after this update until you add it.
- The limits of the whole studio count every win that was saved before, also when several players win at the same moment.
- A win uses up its bet. An equal win with no new bet behind it waits in Games > Held studio wins with its reason, and is neither paid by itself nor lost.
- `GAMES_UTD_TEST_HOST` names a server used for testing only. It is empty by default.
- The guide and the comments are in short English.

## [2.3.0] - 2026-12-12
- The Games feature is now inside UTD Games: the catalogue, the visibility rules, the play log and its reports, and the games tab of the panel and the app. It is no longer a feature of its own.
- It needs the wallet. On a server without it the install stops and says so.
- No data is deleted or changed. The update switches off the old module `Modules/Games` once; its folder can be deleted after the update.
- `feature:remove games` is refused, because the coin history lives in this feature.
- Games open on a server without the VIP feature; the level sent to the provider is 0 there.
- The icon key is `games_utd.menu.icon`. A picture uploaded under `games.menu.icon` is moved to it. Rebuild the app with this version.
- A purchase from a virtual world that is not installed is refused with 4004.
- All replay migrations are recorded in the migrations inventory.

## [2.2.1] - 2026-12-07
- The held-win and app-session columns come from a migration of their own. The tables end up the same.

## [2.2.0] - 2026-12-03
- More than one games studio: each has a number, a switch and its own settings, and several can be open together.
- New second studio, called with a launch token: `GET wave/game/userInfo` and `POST wave/game/submitFlow`.
- New card Third Party Settings > Games studio: switch, environment, keys, limits on wins and the base address to hand over.
- Limits on wins for a player and for the whole studio. A win above a limit is held, not paid.
- New page Games > Held studio wins: pay a held win, leave it unpaid, or lift a full hold.
- Optional: accept the studio's calls only from saved addresses, or only with a signed body.
- A ban or a logout ends the running game session.
- App: `GET games-utd/studios`, `POST games-utd/studios/launch` and `GET games-utd/studios/held`. Games of a closed studio leave the catalogue.

## [2.1.26] - 2026-12-02
- UTD Games is a feature of its own, not an add-on. The games catalogue comes inside its package.
- Closing the `games` switch refuses new bets only; a win of a round that already started is still paid.
- Nothing is migrated, and the switch of a server that already had it is not changed.

## [2.1.25] - 2026-12-01
- The provider's card shows the three call paths of this server again, for reference.

## [2.1.24] - 2026-12-01
- The titles of the provider's card are translated.

## [2.1.23] - 2026-12-01
- A virtual world purchase shows in the coin log under its own reason, and is signed with the world's own key.
- A repeated world order is answered as a success and charged once.

## [2.1.22] - 2026-11-27
- Inventory only: a migration is recorded. No code change.

## [2.1.21] - 2026-11-26
- Purchases of the virtual world are charged through `change-balance`, with a launch token of their own.

## [2.1.20] - 2026-11-23
- Arabic texts are in standard Arabic. No behaviour change.

## [2.1.19] - 2026-11-23
- One Arabic text is the same as in the withdrawal feature. No behaviour change.

## [2.1.18] - 2026-11-21
- Arabic texts: "ID" is not translated. No behaviour change.

## [2.1.17] - 2026-11-21
- Arabic texts: "ID" is not translated. No behaviour change.

## [2.1.16] - 2026-11-15
- Inventory only: two migrations are recorded. No code change.

## [2.1.15] - 2026-11-15
- Faster and exact search of a round in the archive, so a win finds its bet. New index on `coin_game_users_archive`.

## [2.1.14] - 2026-11-15
- New page Games > Wins with no matching bet, with an alert limit. The win is paid as before and only marked.

## [2.1.13] - 2026-11-14
- A bet is taken through the wallet's merged debit. No change in balances or answers.

## [2.1.12] - 2026-11-14
- A bet above the wallet's limit for one call answers 4004. A deleted player gets 10003 on a win and 4004 on a bet.

## [2.1.11] - 2026-11-14
- Every bet and win moves coins through the wallet, in one transaction with its history line. Answers are unchanged.

## [2.1.10] - 2026-11-10
- The provider's key is declared as a secret, so `secrets:encrypt` covers it. No behaviour change.

## [2.1.9] - 2026-11-10
- The provider's page uses the standard save bar. Pusher is declared as a needed service.

## [2.1.8] - 2026-11-10
- Texts the base already has are read from it. No behaviour change.

## [2.1.7] - 2026-11-09
- Wording only. No behaviour change.

## [2.1.6] - 2026-11-09
- The big-win banner carries only what it draws.

## [2.1.5] - 2026-11-09
- Release housekeeping. No behaviour change.

## [2.1.4] - 2026-11-09
- A saved provider key written as plain text is read as it is.

## [2.1.3] - 2026-11-09
- When the server's encryption key changes, the saved provider key counts as missing and must be entered again.

## [2.1.2] - 2026-11-08
- The smallest win of the games bar is set on Games > Games Settings.

## [2.1.1] - 2026-11-06
- The session reference in `get-user-info` is optional.

## [2.1.0] - 2026-11-06
- The feature does not depend on rooms any more. A game opens full screen from the games tab.

## [2.0.39] - 2026-11-06
- App: the loading screen of a game follows the app's colours, light and dark.

## [2.0.38] - 2026-11-06
- App: the Arabic of "Please wait" is corrected.

## [2.0.37] - 2026-11-05
- A bet raises the activity `games.match_played` once for each order, so a daily task can ask for game rounds.

## [2.0.36] - 2026-11-05
- New `API-INVENTORY.md`, and tests of the provider's calls.

## [2.0.35] - 2026-11-05
- App: two texts have their Arabic.

## [2.0.34] - 2026-11-05
- An error in a provider's call answers a fixed text; the cause goes to the log.

## [2.0.33] - 2026-11-01
- The provider's calls have no rate limit. The signature is still checked.

## [2.0.32] - 2026-10-31
- The provider's calls keep one ceiling of their own.

## [2.0.31] - 2026-10-31
- Tests only: the ones that need the rooms feature run where it is installed.

## [2.0.30] - 2026-10-31
- The feature's name, description and app texts are in English and Arabic.

## [2.0.29] - 2026-10-30
- Tests only: panel accounts sign in with an email.

## [2.0.28] - 2026-10-29
- Wording only. No behaviour change.

## [2.0.27] - 2026-10-29
- Texts and helpers moved from the base into the feature. No behaviour change.

## [2.0.26] - 2026-10-28
- Texts moved from the base into the feature. No behaviour change.

## [2.0.25] - 2026-10-27
- Migrations that bring an older server to the same tables as a new install.

## [2.0.24] - 2026-10-27
- Texts and scheduled commands moved from the base into the feature.

## [2.0.23] - 2026-10-27
- Follows the new places of the base's classes. No behaviour change.

## [2.0.22] - 2026-10-27
- The big-win banner uses the base's ticker event.

## [2.0.20] - 2026-10-27
- The banner names its realtime channel in full.

## [2.0.19] - 2026-10-27
- Ships in Arabic and English. Other languages come from the translations page.

## [2.0.18] - 2026-10-27
- Follows the new column names of the wallet: `coin_balance` and `diamond_balance`.

## [2.0.17] - 2026-10-27
- Clearing the agency cache goes through the agencies feature.

## [2.0.16] - 2026-10-27
- Follows the wallet's classes to their new place. No behaviour change.

## [2.0.15] - 2026-10-26
- Tests moved into the module. No code change.

## [2.0.14] - 2026-10-27
- Registers its big-win banner with the realtime channels.

## [2.0.13] - 2026-10-27
- Release housekeeping. No behaviour change.

## [2.0.12] - 2026-10-26
- Its texts are in its own language files.

## [2.0.11] - 2026-10-26
- A user's picture comes from the shared avatar helper.

## [2.0.10] - 2026-10-26
- Release housekeeping. No behaviour change.

## [2.0.9] - 2026-10-25
- Tests moved into the module. No code change.

## [2.0.8] - 2026-10-25
- The general settings form refuses the fields of the provider's card.

## [2.0.7] - 2026-10-25
- The provider's key is saved from its own card only.

## [2.0.6] - 2026-10-25
- The provider's card reads its own status, and `appgo:watch-disk` reports it.

## [2.0.5] - 2026-10-23
- A replay migration loads its helper by path. No behaviour change.

## [2.0.4] - 2026-10-23
- Its texts moved from the base into the module.

## [2.0.3] - 2026-10-23
- Replay migrations, so a late install gets the same tables as an early one.

## [2.0.2] - 2026-10-23
- It needs `wallet@^1`.
- An unknown provider path answers 4005 from this feature.

## [2.0.1] - 2026-10-22
- The provider's card moved from the base into the feature.

## [2.0.0] - 2026-10-21
- Breaking: the games played on seats inside a room are removed, with their routes and tables. A table that has rows is left in place.
- Columns of `game_provider_settings` that nothing reads are dropped; their values are copied to a backup table first.
- The big-win banner has a job of its own.
- The provider's calls and card are unchanged.

## [1.0.1] - 2026-10-20
- Follows the new place of the rooms' classes. No behaviour change.

## [1.0.0] - 2026-10-20
- First version: the provider's calls, settings and launch link, moved from the base into a module. Routes and answers are unchanged.
