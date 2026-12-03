# Changelog: wallet

## [1.26.1] - 2026-11-29
- The English text of `packs.purchase_description` was only `:item ` (no sentence, and without `:amount` that the code sends and the Arabic uses); now a full sentence with both placeholders. Removed its line from the I18n refused-texts allowlist.

## [1.26.0] - 2026-11-27
- New feature call `wallet.has_charged` (user): whether the user ever got coins for real money (a paid gateway order or a charge by a shipping agency, read from the coin ledger; gifts, rewards, test purchases, room earnings and an admin's charge or correction do not count). The my-store answer carries it as `has_charged` (the store adds the key when this call exists; an old app ignores it). Nothing to migrate. Test: HasChargedCallTest.

## [1.25.13] - 2026-11-27
- The migration inventory (`Database/migrations.inventory.json`) records the hash of 2026_11_26_100000_charges_usd_defaults_to_zero, so MigrationInventoryIsCleanTest is green. No migration changed; nothing to migrate.

## [1.25.12] - 2026-11-26
- `charges.usd` has its default 0 back (2024_05_29_073504 dropped it with a change() that named none; the decimal conversion of 2026-09-29 copied the column as it was): a charge written without `usd` no longer fails in strict mode (1364). Migration 2026_11_26_100000 only sets the default, only where the column is NOT NULL with none; no value, type or nullability changes; a second run does nothing. Test: ChargesUsdDefaultTest.

## [1.25.11] - 2026-11-23
- The Wallet settings menu row is `platform_only: true` (no permission): only the platform administrator sees it, as the page and its saves already answered. The grantable `wallet.settings` permission is no longer declared. Arabic texts: `charge system` and `dollar` lose their leading space, `validate` reads «تأكيد», `missing param` reads «بيانات الطلب ناقصة»; five more texts (`Charge switch users`, `Earnings transfer switch users`, `App Wallet`, `usdTransfer`, `transfer from`) lose their leading space. Nothing to migrate. Tests: WalletPanelAuditTest, WalletArabicTextsReadRightTest.

## [1.25.10] - 2026-11-23
- Corrects 1.25.9: the wallet settings page and its three saves stay platform administrators only (`can('*')`; they price every coin and freeze the wallets), nobody who merely holds `wallet.settings` opens them. Nothing to migrate. Test: WalletPanelAuditTest. Open: the menu row still asks `wallet.settings`, so a holder of that slug still sees a row that answers 403, because the feature contract refuses a menu row with no permission and every declared slug is grantable (needs a base rule for platform-only rows).

## [1.25.9] - 2026-11-23
- The wallet settings page and its three saves (freeze switch, coin price, conversion rates) open to one rule: a platform administrator or whoever holds `wallet.settings`, the permission of its menu row (before, the row showed to a holder of `wallet.settings` and the page answered 403 unless they were a platform administrator). Nothing to migrate. Test: WalletPanelAuditTest (the planted row is last and its permission opens the page).

## [1.25.8] - 2026-11-23
- The coin history names the weekly CP type «CP الأسبوعي» in Arabic (`coin_log_type_weekly_cp`): CP is never translated (it was «ثنائي الأسبوع»). Test: WeeklyCpNameKeepsCpInArabicTest.

## [1.25.7] - 2026-11-21
- The app-profit report (AppProfitReport::sales) counts no store test purchase (`coin_logs.is_test`) as income or coins sold (probed). Test: payment_google_play GooglePlayTestPurchaseIsNoRechargeTest.

## [1.25.6] - 2026-11-21
- UserCoinLogType::TEST_PURCHASE (`test_purchase`): the coins of a store test purchase (payment_gateways 1.10.162, a Google Play license tester the admin allows). Not a recharge (rechargeSource null: no CoinsRecharged), its own sub type `test_purchase` (out of every report that sums `charges`) and item name `google_play_test`, a free mint in the ledger (`mint:test`, never MINT_PAID: the earnings page would count it a sale), named in the coin history (`coin_log_type_test_purchase`, Google Play in English in Arabic), and no feature may credit it (CoinCreditReasons::creditable). Test: TestPurchaseCoinTypeTest.

## [1.25.5] - 2026-11-20
- The withdrawal request (`UserWithdrawal`) is registered as a never-deletable model of the generic delete (`HandleActionRegistry` list `neverDeletableModels`, owner `wallet`): the panel's generic delete (`_handle_action_`) refuses it for every admin, a platform administrator included, and the row stays. It stays in `platformOnlyModels` too (the allow-list audit needs an owner). The REST delete refuses on its own (`UserWithdrawalController::destroy`, 403). Corrects the 1.25.4 wording, which said a platform administrator could not delete it while the platform-only list lets a platform administrator through. Nothing to migrate. Test: `WithdrawalIsNeverDeletedByTheGenericDeleteTest`.

## [1.25.4] - 2026-11-20
- The withdrawal request (`UserWithdrawal`) is registered as a platform-administrators-only model of the generic delete (`HandleActionRegistry` list `platformOnlyModels`, owner `wallet`): it is settled with approve or reject only, so the panel's generic delete never removes it and the allow-list audit finds its owner. Nothing to migrate. Test: `WithdrawalIsNeverDeletedByTheGenericDeleteTest`.

## [1.25.3] - 2026-11-20
- A coin prize (`CoinsKind::labels`), the charge report and the page address name `CoinImageMirror::path()`: the admin's coin when one is stored, else the shipped `images/coin.png`, which the application serves itself (`PublicAssetPaths` pattern `wallet`), so a server where nobody uploaded a coin never answers a coin with a 404. A disk that throws shows the default. Nothing to migrate. Test: `CoinPrizeHasTheCoinPictureTest`.

## [1.25.2] - 2026-11-19
- Owner 11-19 (the coin is one picture): a prize of coins (`CoinsKind::labels`) names the coin path the wallet mirrors (`CoinImageMirror::COIN_PATH`, the one constant the mirror writes) instead of no picture, so a charge-event tier whose prize is coins sends the admin's coin image and the app no longer draws a generic gift box for it. The shipped default `images/coin.png` is now the same file as the app's baked default (`wallet/assets/icons/coin.png`), one default on both sides, Khaled's neutral coin (260px here, 136px in the app); the page address of the coin is `CoinImageMirror::url()` (call `wallet.coin_image_url`). Nothing to migrate. Test: `CoinPrizeHasTheCoinPictureTest`.

## [1.25.1] - 2026-11-18
- Design review (Khaled): the coin price card and the Conversion card are kit sections (`x-panel.form-section`, the field gaps) in a form each, ended by the attached `x-panel.save-bar` like the pictures card (the save is still the same fetch, now on the form's submit); the history heading is a label with room above it; the Arabic of `convert_diamond` is «ماس المستخدم إلى كوينز».

## [1.25.0] - 2026-11-18
- Owner 11-18: the Wallet and Conversion tabs leave the general settings page (the `settings.section` slots `wallet` and `wallet_convert` are gone) and become one page of the wallet, `admin/wallet-settings` (`wallet.settings.index`, platform administrators only), the last item of the wallet's menu section ("Wallet settings", permission `wallet.settings`, no default position). Its two tabs are the same cards as before; `?tab=convert` opens the Conversion one. The coin and diamond picture form no longer carries `current_tab`, so a save comes back to this page. The saves (`wallet-settings/freeze`, `convert-rates`, `coin-rate`) and every stored value are untouched: nothing to migrate on an old server (the menu row and the permission are planted from this manifest, insert-if-missing). The old link `settings?tab=walletConvertSettings` opens the general settings' first tab. Tests: `WalletSettingsPageTest`, `WalletPanelAuditTest`, `WalletBaseLeftoversMovedTest`, `ConvertSwitchesTest`.

## [1.24.3] - 2026-11-17
- A diamond conversion that would take the coin balance past 9e15 answers 422 with a translated message (`wallet::wallet.diamond_coin_ceiling`, en and ar) on `wallets/user-diamonds/convert` and on the old `wallets/exchange/v2/make` door, instead of a 500 / a bare 400. `UserDiamondExchange::exchange` returns `COIN_CEILING` (the transaction is rolled back: no diamond line, the key stays free). Tests: `ExchangeLegacyDoorTest` (the ceiling on both doors with a balance of 9e15 - 5; a member of an agency converts his own diamonds and the agency row is untouched).

## [1.24.2] - 2026-11-17
- `AdminBalanceAdjustment::COLUMN_MAX` is empty: `users.total_points` is bigint since Tasks 1.7.1 (migration `2026_11_17_100000`), so no balance column keeps a 32-bit guard and the one bound is `ABSOLUTE_MAX_COINS` (9e15). Tests: `WalletBigNumbersTest`, `BalanceCeilingTest` (100 billion and 9e15 pass on `total_points`, 9e15 + 1 is refused).

## [1.24.1] - 2026-11-16
- Owner 11-16, big numbers (the standard is 9e15): `users.points` (int unsigned) and `usd_transfers.value` (int) become bigint (migration `2026_11_16_100000_widen_points_and_usd_transfer_value_to_bigint`: same default, nullability and unsigned flag, nothing is copied because widening loses no value, a bigint column is left alone, down() narrows back only when no value would overflow; declared in `slots.data.alters`; `users-columns.json` says bigint for a fresh install). `AdminBalanceAdjustment::COLUMN_MAX` drops `points` (the panel no longer refuses a correction below a bigint; `total_points` belongs to Tasks and keeps its guard; `sub_charger_coins` leaves it too, PaymentGateways made that column bigint). `CoinsKind::MAX` (the largest coin prize in one grant) is 9e15, the ceiling of one `wallet.credit_coins` call, instead of 1e12. The conversion example on the settings page counts in BigInt (a float product lost digits). `wallet_templates.transfer_fee` stays decimal(8,2): a fee in dollars, like `minimum`. `AdminBalanceAdjustment::MAX_COINS`, the amount above which an admin must type a correction twice, is 1e12 (about $20,000 at $1 = 50 million coins; it was 1e9); `ABSOLUTE_MAX_COINS` (9e15) stays the one bound nothing passes. The deduct dialog reads that threshold from the page (`data-confirm-above`) instead of a copy of 1e9 in its script, and counts whole coins, diamonds and points without the cents rounding. `total_points` leaves `users-columns.json` (Tasks owns it and creates it itself; the wallet only keeps its panel guard). `CoinRate::MAX` (1e9 coins per dollar, a typing guard) is unchanged. Tests: `WalletBigNumbersTest`, `DeductBalanceTest` (the 1e12 threshold, 9e15 ceiling, the dialog threshold).
- The wallet registers the user's diamond picture with the panel (`DiamondIcon::register('user', 'user_diamond_image')` in boot) and the coin-balance column of the users list draws the diamond through `DiamondIcon::html('user')` instead of a stock `fa-diamond` icon (the stock-icon guard baseline loses the file). Tests: `WalletRegistersTheUserDiamondPictureTest`.
- Review fixes (Youssef) on the big-numbers change, owner 11-16: (1) no balance passes 9e15 (`LedgerKey::MAX_BALANCE`): a coin credit that would leave more is refused with `BalanceCeilingExceeded` inside the same UPDATE under the row lock (no line, the key stays free), the same for the user diamond credit (a replay of a spent key is still a replay), and an admin correction is judged on the balance it leaves (`AdminBalanceAdjustment::exceedsColumn` now also refuses a result past `ABSOLUTE_MAX_COINS`, for every column). (2) The amount past 9e15 stays refused for coins, diamonds and points even with the amount typed twice and a balance that could cover it. (3) `AdminBalanceAdjustment::USD_CONFIRM_ABOVE` = 10,000: a dollar deduction above 10,000 dollars is typed twice (the coin threshold, 1e12, would never ask for dollars); `amountConfirmed($delta, $confirm, ?int $confirmAbove)`; the dialog carries it as `data-confirm-above-usd` and picks the threshold of the chosen unit. Tests: `BalanceCeilingTest`, `DeductBalanceTest` (ceiling, dollars, the two data attributes), `DiamondQuoteNeverAnExtraCoinTest` (Youssef's property probe: exact floor, least cost, never a coin more, 0 to 9e15).

## [1.24.0] - 2026-11-16
- New feature call `wallet.diamond_quote` (diamonds): the coins a number of diamonds buy at the user's own exchange price (`convert_pct_diamond`, the percent of the coin price N), as `{coins, cost, rate_n, bp}` (cost = the least diamonds that buy exactly those coins; the rest stays), or null when no percent is set. A whole number from 0 to 9e15 only (negative, float, string, null or past the ceiling = `InvalidArgumentException`); it reads and writes nothing. The payer of the coins uses the existing `wallet.credit_coins` (reason registered through `wallet.credit_reason` and listed in the feature's `wallet_credit_types`, a key makes a retry credit nothing). `ConvertRates::diamondQuote` now multiplies with bcmath: 9e15 diamonds x 9999 basis points passed 2^63 and wrapped to a wrong (even negative) price in the exchange; a negative amount is refused there too. Tests: `DiamondQuoteCallTest`.

## [1.23.2] - 2026-11-16
- The `RechargeCommission` port takes an optional `source` (the `SOURCE_*` constants) on `book()` and `dispatchForCharge()`, and `NullRechargeCommission` follows: whoever pays a commission decides by source which charges earn it (invitation 1.4.0: real money only). No behaviour change in the base itself; a port test spy follows the new signature. Made by the invitation owner (heba) for the owner's 11-16 rule.

## [1.23.1] - 2026-11-16
- Review fixes (Youssef) on 1.23.0. The three notices (`wallet.recharge_succeeded`, `wallet.withdrawal_approved`, `wallet.withdrawal_rejected`) are `mandatory`: they confirm money, so the user cannot switch the types `wallet_recharge` / `wallet_withdrawal` off in the inbox and an event row switched off on the templates page is still delivered (as before the move to the Notifier, they were always sent). `WithdrawalNotifier::withdrawalApproved/Rejected` take `?User`: a requester deleted before the decision (the relation answers null) gets nothing instead of a TypeError after the commit. Tests: `WithdrawalDecisionNoticeRouteTest` settles real requests through the admin routes (personal and agency, approve and reject) and counts the inbox rows of the owner (one, and none on a repeat); `WalletNotificationsThroughNotifierTest` adds the null user and the mandatory cases.

## [1.23.0] - 2026-11-16
- Owner 11-15: the feature registers its notifications and names its permissions. The recharge notice (`wallet.recharge_succeeded`, type `wallet_recharge`) and the two withdrawal decision notices (`wallet.withdrawal_approved` / `wallet.withdrawal_rejected`, type `wallet_withdrawal`, the app message types `withdrawal-approved` / `withdrawal-rejected`) are events of `slots.notification_types` with en/ar texts; the admin edits them on the templates page, the user switches the two types off on the notifications page, and the base Notifier is the only sender (the recipient's own language; the withdrawal texts had no Arabic before). Both senders use `Notifier::sendSafely`: the credit and the approval are committed before the notice, so a failing notice is logged and never undoes them. Requires `base:notifier@1`. All 26 panel permissions have a `name` key (`wallet::feature.permissions.*`) with en/ar texts and the English text is a key of `ar.json`; the Wallet block leaves the notifications and permissions baseline. `coin_log_type_weekly_star` in Arabic is now «النجمة الأسبوعية». Tests: `WalletNotificationsThroughNotifierTest`.

## [1.22.60] - 2026-11-15
- Owner 11-15 (no reason for a charge, one admin note): `charges.reason_en` / `reason_ar` become one `charges.admin_note` (new migration `2026_11_15_100000_charges_carry_one_admin_note`: copies the Arabic one, the English one when the Arabic is empty, then drops the two columns; the original migration is not touched; a second run does nothing). `Charge` and `ChargeInvoice` hide `admin_note` from JSON. `AdminBalanceAdjustment::recordCharge` writes it; the charge report modal reads it under the label "Admin note". The migration is declared in `slots.data.legacy_migrations` (it drops columns that hold data; without it `feature:upgrade` refuses it). Removed `AdminBalanceAdjustment::REASON_REQUIRED_ABOVE_USD` and `chargeReasonMissing` (the admin charge asked a reason above 10,000; nobody else used them: the deduction still checks `reasonIsValid`). Tests: PaymentGateways `AdminChargeNoteTest`, `AdminNoteMigrationTest`; `DeductBalanceTest` reads the new column.

## [1.22.59] - 2026-11-15
- `CoinDebit::chargeMerged($user, $amount, $type, ?string $itemName = null)`: an optional name for the history line (a gift's name) when it is not the type's own. Default null = the previous behaviour. First caller with a name: the gifts' sender debit. Tests: `CoinDebitMergedTest`.

## [1.22.58] - 2026-11-15
- Removed `CoinDebit::chargeWholeUnits` (the lucky-gift bet's old debit, no caller left in the code since GamesUtd moved to `chargeMerged`) with its three tests (`CoinDebitWholeUnitsTest`, `CoinDebitUnitsRaceTest`, `coin_debit_units_worker.php`); `NoCoinHelperWriteOutsideLedgerTest` no longer lists it as a door (the baseline did not hold it, so it does not grow).
- New upgrade task `ForgetTheRetiredDollarSwitchAnswer`, declared after `CloseTheRetiredDollarWalletSwitch`: that task closed the `wallet_dollars` row through the query builder and the cached answer (Redis) stayed "open". The first task is not edited (it has run); the follow-up forgets the answer through `AppFeatureService::forgetStatus` and writes nothing to the table. Tests: `ForgetTheRetiredDollarSwitchAnswerTest`.
- The migration inventory (`migrations.inventory.json`) now lists `2026_11_13_200000_drop_the_reset_balance_menu_row` (it was missing: `tools/migrations/inventory.php --check` complained). Recorded with the current hash; the migration itself is not touched.

## [1.22.57] - 2026-11-14
- New `CoinDebit::chargeMerged($user, $amount, $type): int` for the debit of a MERGED ledger type (`coin_game`: its history line is folded by a queued job, so `charge()` with a key refuses it). The conditional UPDATE, the history line and the coin ledger line are written together inside the caller's transaction; no key (the caller's own claim, a provider's order id, is the once-only guard); a balance that does not cover the amount throws `NotInfMoneyException` and writes nothing; a type that is not merged is refused. First caller: GamesUtd's provider bet (replaces `chargeWholeUnits` there, which has no caller left in the code). Tests: `CoinDebitMergedTest`.

## [1.22.56] - 2026-11-14
- Review of K1 (Adam). **The wallet's names of the three base classes are the same classes now (`class_alias`), not subclasses** (`Modules\Wallet\Exceptions\NotInfMoneyException`, `Modules\Wallet\Support\WithdrawalWindow`, `Modules\Wallet\Support\DollarPots`). With a subclass, a `catch (Modules\Wallet\...\NotInfMoneyException)` (about 24 places, `WithdrawalService` among them) missed a throw by the base's name and the request answered 500. Now a catch by either name catches a throw by the other, in both directions, and an `instanceof` is the same. The provider loads the three aliases at boot (a catch of a class nobody named yet does not autoload it), and gives the base the translated sentence of an empty message (`NotInfMoneyException::describeAnEmptyMessageWith`).
- `user` and `agency` of the dollar pots are reserved to the owner `wallet` by the registry itself, whatever the order the providers boot in: any other owner asking for one is an `InvalidArgumentException` (as before K1), and a feature that boots first can no longer crash the wallet's boot. The wallet's two kinds are registered by `WalletOwnPots::register`, handed to the registry as the wallet's registrar (`DollarPots::registrar`): the registry runs it at boot and after every `flush`. `registerOwn` is gone.
- **For K2 (the engine of the withdrawal in the base):** (1) `WithdrawalService.php:330` and `OldMoveBlockers.php:357` call `WithdrawalLedger::approved` directly: K2 REPLACES them with `FeatureCalls::require('wallet.record_withdrawal', ...)`, it does not add the call on top of them. (2) The legs of the ledger of a `host_agency` withdrawal are written on `account: user` (the requester), as the parent does; the snapshot freezes it, keep it. (3) The catch of the engine names the base's `App\Exceptions\NotInfMoneyException`.
- The frozen snapshot (`Tests/Fixtures/money-snapshot-1114.json`) is wider and is taken again from the parent `a902326cc1`: the history lines of each pot (`wallet_logs`, `agency_wallet_logs`, the BD's `f_bd__wallet_logs`: count, operation, type, amount, before and after), amounts that do not divide (a coin price of 70 and of 7777, a fee that rounds, half a cent), a BD request of 70 over two months of 60 and 40, a hold that is partly gone before the verdict, the host as a host IN an agency, and the conversions of the host AND the BD (`DollarPots::cut('bd')`, also to a charge agency) at three amounts each. New: `BootRegistersTheWalletsOwnPotsTest` (a clean process with the wallet alone has its two pots and the alias catch).
- Version note: this was 1.22.54 on walid/k1-wallet-ports-1114; the merge into int/final-srv numbers K1 as 1.22.55 and this review as 1.22.56 (1.22.53 and 1.22.54 are the merge fixes of the admin charge ledger).

## [1.22.55] - 2026-11-14
- K1 of "the dollars and the withdrawal belong to the agencies" (plan of 2026-11-14): the pieces the engine of the withdrawal and the features that pay from a dollar pot need are no longer reached through the wallet's classes. **No change in what the money does** (a frozen snapshot of the four withdrawal kinds and the three conversions of dollars into coins, `Tests/Fixtures/money-snapshot-1114.json`, taken before this card, is the same file after it).
- New feature call `wallet.record_withdrawal` (request id, requester, kind key, priced by the coin price, gross, payout, fee, net, rate, admin id): `WithdrawalLedger::approved` behind a call, so the engine of the withdrawal writes the payout without naming a class of the wallet. Same arguments and the same answer (the group id, null when the ledger is off); asked with `FeatureCalls::require`.
- The refusal of a spend (`NotInfMoneyException`) and the days of the month of the withdrawal (`WithdrawalWindow`) are the base's now (`App\Exceptions\NotInfMoneyException`, `App\Support\Withdrawal\WithdrawalWindow`); the wallet's classes of the same names extend them, so every `throw` and `catch` that names the wallet's class works as before and a catch of the base's name catches what the wallet throws. The only part left in the wallet is the translated sentence of an empty message.
- The registry of dollar pots is the base's (`App\Support\Money\DollarPots`: register, lock, available, cut, balances, kinds; it names no table and no feature). The wallet's `DollarPots` is the same registry and registers the wallet's own kinds `user` and `agency` at boot (`registerOwn`) and after `flush`; another owner taking one of them is a `LogicException` (it was an `InvalidArgumentException`: the kinds were refused by name). The lock, the available and the cut of those two kinds are the same code, moved.
- Tests: the money snapshot (`MoneySnapshot/WithdrawalAndConversionSnapshotTest`), `RecordWithdrawalCallTest`, `BaseOwnsTheSharedMoneyPiecesTest`; `DollarPotsTest` follows the owner rule.

## [1.22.54] - 2026-11-14
- Tests only: NoCompanyWalletsLeftTest BASELINE drops the two PaymentGateways files (the agency coins ratchet no longer names the old wallet after the merge of payment_gateways 1.10.109); 6 files of other owners remain (Invitation, LuckyGifts lang, RoomTarget, VoiceRooms). Version note: 1.22.53 is signed in the same merge.

## [1.22.53] - 2026-11-14
- Tests only (merge of fady/admin-charge-ledger-1114 into int/final-srv): NoCoinWriteOutsideLedgerTest BASELINE drops UsersChargeAction and ChargeRepoService (converted to the ledger by payment_gateways 1.10.108) and keeps the lucky round and the two other writers (3 files); the old lucky engine and post job stay gone.

## [1.22.52] - 2026-11-14
- **App Earnings** (`/admin/app-earned`) is the page the owner reads: four cards (money in, money out, net, owed) for this month and all time, a month-by-month table, where the app profit comes from (deleted users, agencies, BDs and charge agencies, the lucky margin, withdrawal fees, the target and gift shares), profit and loss by feature, what the app owes (hosts', agencies' and BDs' dollars, user diamonds at the coin price, the largest balances, a pending withdrawal shown inside them and not added twice) and the coins that were paid for and not spent yet (reported apart: not cash owed). Every figure the ledger knows is read from the coin ledger in three grouped reads for all months (`Support/AppProfit/AppProfitReport`); a feature's profit is the net of its own accounts (`feature:*`, `pool:*`) plus what the app kept out of it (a burn_final leg) less what the app issued for it (a mint leg), each leg counted once. The sales and the old withdrawals tables still give the money in and out of the months before the ledger (marked "before the ledger"), and the NEW withdrawals are in the money out (the page read only the old table). It is the first item of the Wallet menu.
- **Deduct balance** on the user's profile (the wallet tab): one button, one of coins, diamonds, dollars or points, an amount, a reason and (above the ceiling of one correction) the amount typed again. It only takes: anything that is not a positive number is a 422, a balance is never taken below what the user holds (the test is inside the UPDATE), a deleted account is refused. Coins keep their ledger line and charges row, diamonds their own line, dollars a `usd` line in the coin ledger (`CoinLedger::recordDollarDeduction`, burn_adjust). New permission `wallet.deduct-user-balance`.
- Gone from the panel: the Application wallet page and its transfer, the Wallet Transactions page of those transfers (`core-wallets`, `core-wallet-transactions`), the Balance Correction page (`users-settings`, which still raised diamonds, dollars and points), the standalone `user-wallets` and `wallet-transactions` pages (the user's profile wallet tab and the dashboard wallet log read `wallet_logs` and stay; the largest balances are in the earnings page), and the coin reports leave the menu (the page stays, opened from a feature's row of the earnings page). Their permissions `browse-app-wallet`, `transfer-switch-app-wallet`, `browse-user-setting` and `create-user-setting` are no longer declared.
- The company wallets are gone: the tables `core_wallets` and `core_wallet_transactions` are dropped by a new migration (2026_11_14_200000; the backup every deploy takes first is the way back), with the models `CoreWallet` and `CoreWalletTransaction`, the names registry `CoreWalletNames` and its panel slot `core_wallet`, the feature call `wallet.payout_names`, both seeders and the screens' views. The same migration removes the retired menu rows and permission rows with their role links. The features that wrote to them (invitation, lucky box, lucky gifts, room target) record their money in the ledger.
- Follow-up of the design review (same version, not released yet): the earnings page has a fifth card "Left for you" (all-time net minus what is owed today) and says in each card which period it counts; the net card says it is before what is owed; the column "App profit" of the monthly table is gone (it was a part of the net, shown as a second profit), and "Where the net comes from" says that its lines are already inside the net; the coins sold of a month are the coins of its sales (the admin's sales were left out); the coin figures carry their unit; the money out says "all time" with this month beside each line; the internal words (ledger, feature tables, before the add-on) are gone, the ledger start is a footnote under the two tables it limits; a zero is grey with no sign; "VIP", "CP", "BD" are written in capitals; the feature table is titled "Coins spent inside the app, by feature" and its dollar result is the prominent column. The deduct dialog shows the current balance and the balance after the deduction, the unit of the amount, a required reason (the button waits for a valid amount and a reason of 10 characters, the errors show under their field), the confirmation field only above the ceiling, and its sentence is "Deduct only: the balance goes down by the amount and can never be raised from here"; both red buttons are the kit's danger button. The profile chip is "Available dollars" with its unit.
- Second design review (same version, not released yet): "Where the net comes from" is one line above its table, with the numbers of the cards ("This month: sales $X − withdrawals $Y = net $Z", and the same for all time); under it, "What the app kept" is a list of its own (deleted accounts, the lucky margin, withdrawal fees, the target and gift shares) that says it does not add up to the net and is not taken from it (a test proves the list moves while the net does not); the descriptions of the sections sit in the card head (they sat outside the card on a phone); the table of the features says it is a different figure (coins spent inside the app); the largest balances are a card per row under 720px. The deduct button stays disabled above the ceiling until the confirmation field holds the same amount: a small error under the field ("This does not match the amount above") and the amount written with thousands separators (a test runs the dialog's own script). The kit's danger button reads 5:1 in both looks (`PanelTheme`: its fill is moved until the text on it reaches 5:1; it was 4.5:1 in the dark look).
- Follow-up of the review of the deduction (Youssef): (1) the profile's cached data (`data_user_<id>`) is forgotten after the deduction is committed, as the report user and the charge action do. (2) A deduction of DIAMONDS or POINTS names the administrator and the reason: `f_wallet__diamond_logs` gets `actor_admin_id` and `reason` (new nullable columns, migration `2026_11_14_210000_deduction_lines_name_the_admin_and_the_reason`), and the points, which had no line, get `f_wallet__points_logs` (same shape, one line per deduction). The coins go through `CoinDebit::charge` with the administrator and the reason on both legs of the ledger; the dollars already named both. (3) One press is one deduction: the dialog carries a `key` (a uuid made at each opening of the dialog and at each render of the profile), the deduction is written under `admin-deduct:<unit>:<key>`, the same key again is `200 {replayed: true}` and moves nothing (read under the user's row lock, before the balance, so a second press after the balance fell below the amount is still a replay), the same key with another amount is `422 key_conflict`, and a post without a valid uuid is `422 key_required`. The charges row of a coin correction is written by `AdminBalanceAdjustment::recordCharge` (the part of `record` that is not the ledger). Tests: the cache, the diamond and points lines, the two-press replay of each balance, the lower bound `exchange_diamonds >= ?`, the sign of the `CoinDebit` line (`-$amount`), and the earnings report mutants (left = net - owed with something owed, `charger_type='dash'`, the `feature <> 'wallet'` filter, `burn_final` on the burn side only).
- The version number follows 1.22.50 (`CoinDebit::charge` carries the admin and the reason, below) and 1.22.51 (the manifest slots, declared on its own branch). The App Earnings page and the Deduct balance button above were first written as 1.22.49 on a branch, before the admin-coins-only 1.22.49 reached the integration branch.
- Tests (merge into int/final-srv): NoAdminDiamondDollarIncreaseTest follows the page that replaced the Balance Correction screen (the profile Deduct balance, two pinned writes); NoCompanyWalletsLeftTest BASELINE keeps the 8 files of other owners that still name the old wallet on int/final-srv (Invitation, LuckyGifts lang, PaymentGateways ratchet, RoomTarget, VoiceRooms), and the two guards that name the old wallet to say it is gone (Games, LuckyBox) are KEPT.

## [1.22.51] - 2026-11-14
- The wallet declares the manifest slots it owns in its `feature.json` (`manifest_slots`: `ledger_accounts`, `wallet_credit_types`, `wallet_charge_types`, all lists), so a clean install of a feature that uses them is not refused before the wallet's provider has registered them at run time. A test pins the declaration to what `SettlementHooks::register` registers.

## [1.22.50] - 2026-11-14
- `CoinDebit::charge` takes `?int $actorAdminId = null` and `?string $ledgerReason = null` (same order as `CoinCredit::credit`) and puts them on the ledger line, so an admin's deduction names the admin and the reason. Both default to null: a call without them writes the line as before. Tests: `CoinDebitActorTest` (admin and reason on both legs, the old call writes none).
- A user's own diamonds convert to coins whatever the account is: a host, an agency owner or a BD with `exchange_diamonds` exchanges them like anyone (owner decision 11-14: "in the end I am a user"). `UserDiamondExchange::mayExchange` and the type check are gone, `can_exchange` of `GET wallets/user-diamonds` no longer depends on the account type, and the `diamond_host` message ("You are a host...") is removed from both language files. The host's earnings are another matter and are untouched. `UserDiamondExchange::HOST` stays as a constant only because the legacy exchange in AgencyApp still matches on it; nothing returns it. Test: a host (and a type-3 and an ordinary user) exchange, the balances, the diamond line and the coin line are right.

## [1.22.49] - 2026-11-14
- `total_charge_coins` (the charge king's prizes in real money are computed from it) and `sub_charger_coins` join `AdminBalanceAdjustment::NO_INCREASE_COLUMNS`: an admin charges and deducts only (owner decision), a raise answers 422 `admin_increase_forbidden`, a deduction passes.
- `AdminDiamondDollarGuard` counts a NULL original value as zero. `is_numeric(null)` is false, so a panel form that raised a nullable column (`users.points`) from NULL to 99999 made no delta and passed. Tests: both charge columns (422 on a raise, a deduction passes), a NULL `points` raised by a panel form is refused.
- An admin cannot raise POINTS either (owner decision 11-14): `points` and `total_points` join `AdminBalanceAdjustment::NO_INCREASE_COLUMNS`. A positive correction of either on the Balance Correction screen answers 422 `admin_increase_forbidden`; a deduction (negative amount) still passes. Their fields say so with a translated help (`points_deduction_help`).
- FLOWERS are removed from the wallet (owner decision 11-14: the flowers are long gone): `flowers` and `flowers_value` are no longer on the Balance Correction screen (list, detail, form, adjustable columns), the labels are out of the language files and `Charge` no longer lists `4=flowers`. The columns of `users` themselves belong to Gifts, which drops them. The comment of the old charges migration stays (it already ran). Tests: points raise 422 and deduction passes, the page has no flowers, and a ratchet that fails on any `flower` in the wallet.
- `AdminBalanceAdjustment::refuseIncreases` refuses any value that is not a number, not only a positive one. A JSON `true` in `<column>_adjustment` passed `is_numeric` (false) and Laravel's `integer` rule, and the writers cast it with `(int)`, so a diamond or dollar column rose by 1 on every request. Now nothing typed (null, empty text) is skipped, an int, a float or numeric text is judged by its sign, and anything else (a boolean, an array, text) answers 422 `admin_increase_forbidden`. Tests: a JSON `true` on every column of `NO_INCREASE_COLUMNS` through `users-settings`, and the unit cases of the function.
- Tests only: the mark of a panel form on a user is not cleared by the save of ANOTHER user inside the form's saving hook, and only the very object the form saves is judged, not a second instance of the same row. No code change.
- `AdminDiamondDollarGuard` (the second layer of "an admin adds coins only") judges a panel FORM's own write only, no longer every save of a user while a panel account is logged in. It was too wide: the system's own bookkeeping inside a panel request was refused too, e.g. moving a host with the panel action (`HostTermCloser` -> `HostEarningsService::calculateTarget` writes `users.target_usd`) under the tiered target system. Every Encore form now marks the model it is about to save (`Form::init`, in the request's attributes); the model's `saving` judges that very object and its `saved` clears the mark. A raise is answered with the same 422 the screens give (`admin_increase_forbidden`, translated message, the column in `errors`) as an `HttpResponseException`, not a 500 `DomainException`. Tests: `NoAdminDiamondDollarIncreaseTest` (form 422 and its rendering, the system's save passes, the mark is cleared, a non-numeric delta), `PanelHostMoveRaisesTargetTest` (a real host move by the panel action under the tiered system).
- A migration removes the sidebar row of the retired "Negative Balance Fix" screen (`reset-balance`, and the old `reset-salary` uri) with the roles bound to it. Only the menu row: no balance and no permission row is touched.
- An admin adds COINS only (owner decision 11-13). `AdminBalanceAdjustment::NO_INCREASE_COLUMNS` (every diamond column and every dollar figure of a user) and `refuseIncreases()`: an increase of any of them answers 422 `admin_increase_forbidden`, with a translated message. The Balance Correction screen (`users-settings`) no longer offers a correction of the diamond balance, the diamond counters (`total_diamond_received`, `monthly_diamond_send`, `total_diamond_send`) or the dollar figures (`old_usd`, `target_usd`, `target_token_usd`): they are gone from its form, and a hand-made POST that names one with a positive amount is refused. `exchange_diamonds` is the one diamond column an admin may still DEDUCT (negative amount, with the diamond ledger line as before). The `diamond_balance` label that read "Coins" now reads "Diamonds". A second layer: `AdminDiamondDollarGuard` stops a save of a user by a panel account that raises one of those columns. Tests: `NoAdminDiamondDollarIncreaseTest` (the screens and the scan that fails on a new door), `UserSettingDiamondWriteTest` follows the new rule.

## [1.22.46] - 2026-11-13
- The charge reports (`ChargeReportTrait`: the user, region and country reports) no longer offer the export by default. 4df8afa683 opened `_export_` and the export button for all three; the trait now asks `chargeReportAllowsExport()` (false), and only a report that overrides it with `true` (the user charge report, on purpose) exports. The region report, the country report and the country aggregate answer 403 to `_export_` again.

## [1.22.45] - 2026-11-13
- The give-up of a deleted user's dollar wallet no longer sets `balance = cut_amount` when nothing is given up: with an orphan hold and a pot below its cut (balance 10, cut 40, pending 5) it raised the balance to 40, 30 dollars from nothing and with no ledger line. The balance is emptied only when `balance - cut_amount` is above zero; otherwise only the hold goes (`pending_amount = 0`).

## [1.22.44] - 2026-11-13
- The give-up of the dollar wallet of a deleted user is `balance - cut_amount` (what the pot really holds, as the reconciliation counts it), not the whole balance column: a user who had 40 paid out of 100 gives up 60. The wallet row is left at `balance = cut_amount, pending_amount = 0` (a hold nobody can decide any more goes with it).

## [1.22.43] - 2026-11-13
- What a deleted user holds is settled through the base's port: the wallet declares `account_settlers: ["user"]` and registers its settler (coins, user diamonds, dollar wallet given up as the app's profit at the delete, in the delete's transaction, not at the nightly cleanup alone). The key of a give-up carries the settling round (`forfeit:<user>:<round>:<feature>:<thing>`, round = `AccountForfeiters::current()`), so delete, restore, delete again is a new line each time and the same round asked twice is one line. The caller of `wallet.record_forfeit` is known whether it asks with `FeatureCalls::call` or `::require` (the settlers of the account port ask with `require`).
- `wallet.record_forfeit` on a LIVE user is accepted only while a settling of the account port is open (a user's delete, for that user; an agency's or a BD's; or a late one for what is already gone) and only from the feature whose settler is running (`current()['feature']` is the caller), so no feature can write a profit on a user because some other delete is going on. A user who is already deleted is accepted as before.
- `wallet.record_forfeit` inside the settling of an AGENCY or a BD (its delete, or a late credit that reaches an entity that is already gone) is written on the account of that entity itself (`account_kind` agency or bd, `account_ref` its id, no user), by the feature whose settler is running. The user given to the call is not read there (null or any id), so a settler of an agency cannot write a profit on an unrelated user; a user's settling is still for that user only. The key carries the subject (`forfeit:agency:<id>:<round>:<feature>:<thing>`, round 1), so agency 5 and user 5 never meet, and a late credit names itself in `<thing>`. The diamonds of an entity are recorded by their dollar value.

## [1.22.41] - 2026-11-13
- `POST api/wallets/transfer` (a transfer to a user) no longer asks the withdraw days: it is a charge (one of the three prices of the wallet), open on any day (owner decision 11-13). The other gates (frozen charging, frozen sender or receiver, the one dollar floor) stay.

## [1.22.39] - 2026-11-13
- Arabic texts only (the old reds of the wallet's gate): the two panel texts that wrote BD in Arabic words keep the name BD (`add_bd_profit`, `bd_to_agency`), and the amount and the unit of the two conversion examples are bound by a no-break space (`convert_example_usd`, `convert_example_diamond`: «:coins كوينز» could be split across two lines). No code, no key added or removed.

## [1.22.38] - 2026-11-13
- The wallet declares the other four keys of the withdrawal requests screen (`browse-user-withdrawal`, `create-user-withdrawal`, `delete-user-withdrawal`, `show-user-withdrawal`; it already declared `edit-user-withdrawal`). The old salary withdrawal module declared them, so a server without it planted none and the screen opened for `*` only. Nothing else changes.

## [1.22.37] - 2026-11-13
- The wallet no longer answers `POST api/wallets/withdraw` and `GET api/wallets/withdraw-methods` (the two routes and their controller methods are gone; nothing else used the methods): the withdrawal add-on owns those doors now and answers 410 "update the app" there. A wallet alone has no withdraw door.

## [1.22.36] - 2026-11-13
- `Database/users-columns.json` declares that `coin_balance` was named `coins` (`renamed_from`). The install guard reads the old name as the wallet's own while the rename runs, so a Meow server (still on `users.coins`) installs the wallet and keeps every balance; an old column that is gone with no `coin_balance` in its place is still refused. The rename migration itself is not changed.

## [1.22.35] - 2026-11-13
- `wallet.record_forfeit` after the second review. The dollar value of given-up diamonds (a feature's, or the wallet's own user diamonds) is written to the system account `burn:forfeit_diamonds` (against `burn:forfeit`, the app's profit) and no longer to the dollar account of the user: that value never sat in `users_wallets`, so every deleted account with diamonds made the dollar reconciliation not clean for good. The line keeps the user id (the key and the replay read it) and the value; the dollars a user really held (`usd`) still leave his own account. Tested: a deletion with diamonds leaves the reconciliation clean and the profit line carries the value; a key that is not the caller's is refused. FEATURE.md says the call must come from a class inside the feature's own module.

## [1.22.34] - 2026-11-13
- `wallet.record_forfeit` after the review. It is accepted only while THIS account is being deleted (the base's `AccountForfeiters` says so; until it is in the base, a soft-deleted account counts), a live account is refused and nothing is written. The key is now `forfeit:<user id>:<feature>:<thing>` where the feature is the one that asked (read from the class that called, it cannot be claimed), so two features never share a key; `coins`, `user_diamonds` and `dollars` are the wallet's own balances and only the wallet records them, a call from another feature is refused. `AccountForfeit` writes the same keys (feature `wallet`), so a balance the call recorded and then `AccountForfeit` is one line, not two. The call takes the account's row lock first and reads the existing line with a locking read: two deletions of one account queue and both answer the same line (no deadlock error). Diamonds: the count is always written to the diamond log (even when worth less than 0.0001 dollar); another feature's diamonds are not priced with the price of the user diamonds: the owner sends the value as a sixth argument `usd` (a plain decimal string), with none only the count is recorded and the answer is null. A repeat compares the unit and the reason as well as the amount. `AccountForfeit` no longer waits for the end of the restore period (owner decision: a deleted account that comes back comes back with zero), so `DeletedAccount::isRestorable` is not asked there; `DeleteTrashedUsers` runs as before and writes nothing for an account already at zero.

## [1.22.33] - 2026-11-13
- The call `wallet.record_forfeit` (user, unit, amount, reason, key): a balance of an account that is being deleted becomes the app's profit, written to the ledger as `burn_forfeit` (the wallet's own class). The feature zeroes its own balance inside the transaction of the deletion and records it here. Units: `coins` (a whole number), `usd` (a plain decimal string up to 4 places), `diamonds` (a whole number, valued at the day's price like the user diamonds; the count is in the line's meta; a count worth less than 0.0001 dollar writes no line and answers null). Reason `account_deleted_<thing>`, key `forfeit:<user id>:<thing>`: the same thing of the same account again is the same line (the first line's id is answered), another amount under that key is an `IdempotencyKeyConflict`. It is refused outside a transaction, ignores the ledger mode (always written) and a refusal or a failure is thrown so the deletion is cancelled with it. `CoinLedger::recordForfeit` takes the key and the meta of the line as two optional arguments; `AccountForfeit` is not changed.

## [1.22.32] - 2026-11-12
- The switches of the three dollar conversions (`charge_user_to_self`, `charge_user_to_user`, `charge_user_to_agent`: a host to himself, to a user, to a charging agent) are on the wallet's Conversion tab, each beside its own price, and are saved with the prices by the same call (`POST wallet-settings/convert-rates`; one price that is refused refuses the switches too; a switch that is not sent stays as it was). They keep their names, so the values a server holds stay as they are and what reads them (the charge doors, the BD wallet) is not changed. Charging has no days of the month: the withdrawal's days are the withdrawal's only.

## [1.22.31] - 2026-11-13
- The migration that seeds the coin price history (`2026_11_12_120000`) no longer calls the wallet's coin rate class: the rule that turns a held value into the first price is written out in the migration (a migration runs with nothing but the database, and `--migrate-first` ships it against the code still in the container). The number it writes does not change for any held value, nor the words of the refusal (a test keeps the two equal).

## [1.22.30] - 2026-11-13
- `wallet.credit_coins` refuses an admin that was deleted (soft, `admin_users.deleted_at` not null) like one nobody holds: a deleted admin issues nothing.

## [1.22.29] - 2026-11-13
- `wallet.credit_coins` refuses an `actorAdminId` that no admin holds (`admin_users`): the ledger line would name nobody, and nothing is credited. A type that more than one feature lists in `wallet_credit_types` is issued under `wallet` with the type as its reason (tested). FEATURE.md says what the place of an issue is: the lines of direction credit (a positive amount on the user's leg), grouped by `feature`; a debit is written under its feature too.

## [1.22.28] - 2026-11-12
- The coins an admin issues are recorded with the admin and with the place they came from. `wallet.credit_coins` (one more optional argument) and `CoinCredit::credit` (two more: the admin and the reason) take the admin id that issued them, written as `actor_admin_id` on both legs of the ledger line; a bad id (not a positive whole number) is refused. A ledger line of a type a feature owns (the one signed feature that lists it in `wallet_credit_types`) has that feature in the column `feature` instead of `wallet`, and the reason the feature gave in `reason` (the type stays in `legacy_type`), so a report can group the coins that left by place. The wallet's own types stay `wallet`.

## [1.22.27] - 2026-11-12
- The run again of `CoinLedger::recordFeature` (1.22.24) is for a deadlock only (1213, SQLSTATE 40001): a lock wait timeout (1205) is thrown at once, where it was run again six times (up to five minutes of waiting). The loop is its own method (`runAgainOnDeadlock`) and the number of attempts is a constant (`FEATURE_ATTEMPTS`) the tests pin: the last attempt may succeed, one more deadlock is thrown, a call inside a caller's transaction runs once.

## [1.22.26] - 2026-11-12
- A deadlock in `CoinLedger::recordFeature` is run again when the call owns its transaction (no caller's transaction is open; up to six attempts), and is thrown when a caller's transaction is open (a deadlock cancels the whole transaction it happens in, so only the caller can run all of it again: `DB::transaction($fn, $attempts)`). Cause: when the first caller of a key rolled back while two or more others waited for it, the waiters all took the key's lock together and deadlocked on each other, so one wrote and the others were cancelled. (An `INSERT ... ON DUPLICATE KEY UPDATE` that would take the exclusive lock at once is not possible: the ledger refuses every UPDATE, a trigger fires even for a key set to itself.) Test with real processes: the holder rolls back and three waiters take turns, in both shapes, three rounds.

## [1.22.25] - 2026-11-12
- The class of a feature's movement is tied to the other side and to the direction of the amount, in `CoinLedger::recordFeature` and in `record()`: `mint_paid`, `mint_dollar`, `mint_exchange` and `burn_forfeit` are the wallet's and are refused for a feature; `mint_free` goes with `mint:<name>` and a positive amount on the account; `burn_final`, `burn_claim`, `burn_partner`, `burn_adjust` go with `burn:<name>` and a negative amount; `transfer` goes with another account of a feature. A user and a feature account (`pool:lucky`) trade as `transfer`, whatever class the type says, and any other class is refused. The account shape is an allowed list (`pool` today, in `CoinLedger::FEATURE_ACCOUNT`): `record()` refuses a side that is not mint:, burn:, feature:, user: or such an account. The named lock of 1.22.21 is gone: the first leg claims the key at the unique index (account, key), the second process waits for it and answers it with a shared locking read, so there is no ten second wait that shadow mode swallowed. KNOWN GAP: a feature names its own account and its own key, so nothing stops two features from sharing an account name or a key space; the key is the feature's own to keep apart.

## [1.22.24] - 2026-11-12
- `CoinLedger::record` takes a feature's own account (`pool:lucky`, the shape of `recordFeature`) as the counterparty of a user's movement and writes the other leg on that account (account_kind `feature`, account_ref the account, the user's leg names it too). Before, any such name turned into the name of the feature and was lost, so the player's bet and payout were not on the account that the feature's feeds and sweeps are written on, and its balance from the ledger could not match the pool's own table.

## [1.22.23] - 2026-11-12
- `CoinLedger::recordFeature(feature, account, delta, class, counter, reason, key, actorAdminId, balanceAfter)` (and the feature call `wallet.record_feature_movement`): a movement of a feature's own coin account with no user in it, such as feeding the prize pool `pool:lucky` or sweeping what is left to `burn:lucky_app_profit` (`burn_final`). Two legs that sum to zero (account_kind `feature`, the account as ref); the account has a locked shape (`<kind>:<name>`, never `mint`, `burn`, `feature`, `region`, `country`, `user`, `agency` or `entity` as its kind), the class is one of the closed list, and the key (account, key) makes a repeat the same operation (a key used for another amount, class or other side is an `IdempotencyKeyConflict`). Two processes with one key are serialized by a named lock, so exactly one writes; a deadlock or lock timeout is thrown, never swallowed. Same shadow / strict / off modes as the rest of the ledger.

## [1.22.22] - 2026-11-13
- Correction of the comment of `CoinsKind` and of the 1.22.12 and 1.18.6 notes: there is no owner decision of 11-12 that offers coins at every surface. The decision of 10-08 stands: the admin package, the agency positions and the country and region rewards carry no coins, and a surface says so by declaring `excludes: ['coins']` in `RewardSurfaces` (`RewardKinds::offers` refuses the kind there, in the choices and in the payment). The kind itself still answers `offeredAt` true and names no surface. Comment only: no code changed.

## [1.22.21] - 2026-11-13
- The wallet row of the profile menu declares its panel icon (`wallet.menu.icon`, `slots.app_icons`, label en/ar): the admin can swap it from Settings > App icons; the 192 px webp bundled in the app stays the default (the same file published as `app-icons/wallet/menu_icon.webp`).
- The diamond exchange (`UserDiamondExchange`) writes its coin ledger line: the coins it mints are a `mint_exchange` movement against `burn:diamonds` (the user's leg tied to the coin log row and keyed `exchange:<key>`, like the diamond line), once, a replay writes nothing. Before, the exchange moved the balance and the coin log and left the coin ledger without a line, so the coins it minted were missing from the mint side of the ledger.

## [1.22.20] - 2026-11-13
- The item name and the sub type a feature gives in the slot of its reason are cut at 100 BYTES between letters (`mb_strcut`), not in the middle of one: a name with three-byte letters cut by `substr` was refused by the database (error 1366) and the whole credit failed. Same cut for the name and sub type of a feature's own type (`RegisteredCoinLogType::fromSlot`). An empty item name is no item name (the type's own is written), a longer one is cut to 100.
- `wallet.credit_coins` takes the `item_name` a feature put in the slot of its reason (`CoinCreditReasons::itemNameOf`) and writes the line under it, also for a type that is a case of the wallet's enum. Before, the slot's item name was read only for a feature's own type, so the CP level reward (type `cp`, item name `cps`) was written as item name `cp` and classified `burn_adjust` instead of `mint_free`. A reason with no `item_name` writes exactly what it wrote before.

## [1.22.19] - 2026-11-12
- The wallet's own dollar pots (`user`, `agency`) pay `balance - cut_amount - pending_amount`: what is held for a withdrawal request not yet decided is not payable, in the read and in the UPDATE of the cut (before, a cut could spend the dollars a request held and the approval then took them again). A wallet below zero answers `0` (a decimal string) and the cut is refused with the same RuntimeException as any other. The reference of a conversion (`UsdToCoinLedger::record`) takes no `:`, so it cannot collide with the key of the coins of another conversion (`usd_to_coin:<kind>:<refType>:<refId>:coin`). `DollarPots::register` says that the caller cuts, records the conversion and credits the coins in one transaction.

## [1.22.18] - 2026-11-12
- `DollarPots::register` documents that a feature's `cut` must carry the sufficiency test inside its own UPDATE statement (zero affected rows is a refusal); the locking read of `available` is not the guard, a test pot without the test let two concurrent cuts pass.

## [1.22.17] - 2026-11-12
- The reason `usd-charge` of `wallet.credit_coins` pays only the user its conversion names: `UsdToCoinLedger::record` (and the call `wallet.record_usd_to_coin`, two more optional arguments: the admin actor and the receiver) keeps the receiver with the operation, and the credit is refused for any other user, or for a conversion that named nobody, so the same key can never pay a second user. The same reference with another receiver is a key conflict, like another amount or other coins.

## [1.22.16] - 2026-11-12
- Documented on `DollarPots::register`: a feature's `available` must read with a locking read, a plain read inside the transaction sees the snapshot from before the lock waited and two concurrent cuts both pass (the wallet's own `user` and `agency` kinds already read with `lockForUpdate` and their cut tests the balance in the UPDATE; the six-process race test covers them).

## [1.22.15] - 2026-11-12
- `wallet.credit_coins` takes the reason `usd-charge` (the wallet's own): the coins a conversion of dollars gives. The user's line is the `app_charge` line the direct credit wrote (type, sub type, item name and balance unchanged), the ledger's is `mint_dollar` against `mint:dollar` (new coins for dollars, not a transfer), under the key `usd_to_coin:<kind>:<refType>:<refId>:coin` the reconciliation ties to the conversion. It is accepted only when the ledger holds a conversion under that key for exactly those coins (no dollars, no coins) and a retry of the key credits once. `CoinCredit::credit` takes the class and counterparty of the ledger line as two optional arguments.

## [1.22.14] - 2026-11-12
- A dollar pot can be paid from: `DollarPots::register(kind, lock, owner, balances, available, cut)` takes two more functions (`available(id)`: the dollars it can pay now, a plain decimal string; `cut(id, usd)`: takes them off on the rows the lock took), and `DollarPots::available` / `DollarPots::cut` are the one way in: inside the caller's transaction only, the pot locked first, never above what is available (a refusal is a RuntimeException and writes nothing). The wallet's own `user` and `agency` kinds cut `cut_amount` of their wallet row (users_wallets, agency_wallets) with the test in the statement as well. A kind registered without both functions has no cut.

## [1.22.13] - 2026-11-12
- The wallet's files name no room (the wallet knows no room): the test of the user resource that built a voice room card is gone (it tested another feature's data), a comment says `margin` where it said a word that only contained the letters, and the two tests of the migrations that handle other features' old tables are named as database history in the counter of open features.

## [1.22.12] - 2026-11-12
- A portal account (country, region, BD, the agencies' own) sees the money of its own account and nothing of anybody else's (owner decision 11-12): the coin balance column and the `?have_coins=1` filter belong to the platform admin's users list only, the coins figure of the stat strip of a user's profile in the portals and the wallet's two money tabs there (charge reports, coin log) and their views are gone. The platform admin keeps everything.
- The coins reward kind (`coins`) is the wallet's: it moved here from the rewards feature (`Services/Rewards/CoinsKind`) and is registered from the wallet's own provider. Same key, same amount rules and the same `costCoins`. Coins are now offered at EVERY surface, the admin package, the agency positions and the country and region rewards included (owner decision 11-12: they are granted with their record, never refused): every coin a reward gives is a ledger line (`mint_free`, with the class and counterparty the feature that owns the reason declared in the slot of its reason). The surface's own `coinReason` is the reason it is logged under, else the origin. The old registration in the rewards feature is gone from its provider; the old class name `Modules\Rewards\Kinds\CoinsKind` is not kept (nothing outside the wallet called it).

## [1.22.11] - 2026-11-12
- L3e review: a feature's balances reader that throws costs the reconciliation that feature's kind only (the kind is marked in `unreadable_kinds`, the report is not clean, its ledger accounts show as mismatches and the other kinds are still compared); the key of a `usd_to_coin` operation always carries the kind (`usd_to_coin:<kind>:<refType>:<refId>`), so a reference that looks like another kind's key cannot collide with it; the owner of a pot kind is plain text and a balances reader given for `bd` is not used (documented).

## [1.22.10] - 2026-11-12
- L3e review: a dollar pot kind belongs to the feature that registered it (another owner taking it is a LogicException, the ledger's own account names are refused as kinds) and may give a reader of what its accounts hold; `usd_to_coin` finds an earlier operation by account kind and account (account 5 of two kinds are two accounts); the reconciliation judges the registered kinds too (a kind without a reader shows its ledger side as a mismatch) and the rule of clean is one tested function.

## [1.22.9] - 2026-11-12
- `Support/DollarPots`: the places dollars are held, by kind of account. `user` and `agency` are the wallet's own; any other kind is registered by the feature that owns the pot with one function that locks its rows and says whether it exists. `UsdToCoinLedger` accepts any kind that has a pot, locks it first and writes the leg on that account (kind and ref). The wallet never names the feature or its tables.

## [1.22.8] - 2026-11-12
- The coin field of the admin is a DEDUCTION the admin types as a positive whole number (how many coins to take); zero, a negative, a fraction or a text is refused with 422 and the code `coin_deduction_invalid`, so the sign is never guessed. `AdminBalanceAdjustment::deductionDelta` is the one reader of the field (every screen that carries it calls it); the ledger line is still the delta, negative. The number above the ceiling is confirmed by typing the same number again.

## [1.22.7] - 2026-11-12
- An admin only DEDUCTS a user's coins (owner decision: no increase by hand, whatever the size; coins come in through the charging path at the one coin price). The coin correction of the user settings refuses a positive amount with 422 and the code `coin_increase_refused` before anything is written, `AdminBalanceAdjustment::record` refuses an increase for every screen that uses it, and the field is named «Deduction» with a help text that says to type a negative number (en, ar). The other balance columns are unchanged.

## [1.22.6] - 2026-11-12
- L3e review: `MonthlyProfit` refuses a misspelled, missing or unknown name (it counted as zero and moved the profit by its whole size); `wallet.record_usd_to_coin` is documented in FEATURE.md (the tie by the key `usd_to_coin:<ref>:coin`, the known reference types).

## [1.22.5] - 2026-11-12
- L3e review: the reconciliation judges ACCOUNT BY ACCOUNT (users, agencies, BDs: a total hid two opposite errors), lists the mismatched accounts (the largest first), the sum of their differences and the conversions whose coins did not arrive under the key `usd_to_coin:<ref>:coin` (or arrived as another number); the exit code is 1 when it is not clean, with or without --json. A payout above what the coins of a coin withdrawal are worth is refused by the ledger, and one that is there anyway is a `rounding_loss` of its own, never netted against the gain.

## [1.22.4] - 2026-11-12
- L3e review: `usd_to_coin` locks the payer's wallet row first (eight processes with one reference no longer deadlock; one operation is written, the others answer it), refuses a payer without a dollar wallet, and takes the same reference with other coins or another destination for a conflict, not a replay (the coins and the destination are kept in the legs' meta).

## [1.22.3] - 2026-11-12
- Fix: the page of the admin's user settings (`admin/users-settings/{id}/edit`) had no input for the coin correction. The strip of the fields whose column is not on `users` judged the virtual correction fields (`coin_balance_adjustment`, its reason, the confirm amount) by their own names and took them out; they now stay with the balance they correct. The POST was never affected.

## [1.22.2] - 2026-11-12
- L3e: `Support/MonthlyProfit`, the realized profit of a month computed from above (cash in - cash out - increase of the liabilities - reward items) and from below (the realized items), and `settleTarget` (the shares of a reached target level: host, agency, BD by basis points, the app keeps the rest). Pure arithmetic; the month of example 3-c (N = 10,000) is a fixture that closes on 19,142$ both ways.

## [1.22.1] - 2026-11-12
- L3e: the reconciliation of the dollars, `php artisan wallet-ledger:reconcile-dollars [--json]` (reads only): what the dollar pots hold (users_wallets, agency_wallets, the BD's earning rows) against the usd legs of the ledger by class, the difference between them (exit code 1 when there is one), and, apart from it, the rounding gain of the app (what the cut-down payout of a coin withdrawal leaves, under 0.01 each).

## [1.22.0] - 2026-11-12
- L3e: the dollar side of a conversion of wallet dollars into coins (`UsdToCoinLedger`, class `usd_to_coin`, the call `wallet.record_usd_to_coin`): one operation in usd, three legs that sum to zero (the payer, the value of the coins, the conversion fee as the realized revenue). A repeat of the reference writes nothing; a conversion that gives more coins than the price N says is refused. The coins arrive through `wallet.credit_coins` with the same reference. `CoinLedger::isConcurrencyFailure` is public.

## [1.21.2] - 2026-11-12
- Merges the account removal fix of 1.20.4 and the install fix of 1.19.6 (no change of its own).

## [1.21.1] - 2026-11-12
- Merges the account give-up, the conversions, the coin price and the ledger fixes of 1.20.3 (no change of its own).

## [1.21.0] - 2026-11-12
- An approved withdrawal is written to the coin ledger (`WithdrawalLedger`, called by the withdrawal add-on): the dollars that leave the app (class `withdraw_paid`, the cash that left), the method's commission (`withdraw_fee`, the admin's revenue) and, for a shipping agency that withdraws coins, the coins that left plus the dollars they are worth (`agency_coin_withdraw`, one group id). A refusal writes nothing: the hold of a request is not a ledger movement. Same modes as the rest of the ledger (shadow logs a failed write, strict and a deadlock throw).

## [1.20.4] - 2026-11-12
- The command that removes accounts whose restore period is over also keeps every account when the feature that keeps the balances is on disk but its module is not enabled (a server where the wallet was removed with its data kept): its provider is not loaded, so nothing could record the give-up. Merges the install fix of 1.19.6.

## [1.20.3] - 2026-11-12
- The percents seeded from the old conversion prices are rounded DOWN, in favour of the app (the rule of every conversion): an old price of 100 coins a dollar at the coin price 150 seeds 66.66% and not 66.67% (which gave 100.005), and 7 diamonds per coin seeds 14.28% and not 14.29%. A user never gets more coins than the old price gave.

## [1.20.2] - 2026-11-12
- Review fixes of the account give-up: the command that removes accounts whose restore period is over keeps every account when the feature that keeps the balances is installed but switched off (nothing could record what is given up, so nothing is removed); the refusal of the ledger to write a movement of a deleted account is thrown in every mode, like a deadlock (a correction of a deleted account can no longer land without its ledger line); the admin balance form refuses a deleted account. Merges the coin price and the conversions of 1.19.5.

## [1.20.1] - 2026-11-12
- Merges the ledger review fixes, the coin price and the conversions of 1.19.1 (no change of its own).

## [1.20.0] - 2026-11-12
- A deleted account's balances are given up, not lost: after its restore period (60 days by default) and BEFORE the account is removed for good, the call `wallet.forfeit_account` (asked by `users:delete-trashed-users`) writes its coins, its user diamonds (valued at diamonds / N dollars that day) and its dollar wallet balance to the coin ledger as `burn_forfeit`, one operation each, and sets them to zero in the same transaction. Inside the period nothing is touched and a restore brings everything back. A live account, or one that can still be restored, is refused; a second run writes nothing. If the balances cannot be recorded the account is kept for the next run. The ledger refuses an admin correction on a deleted account.

## [1.19.6] - 2026-11-12
- Merges the install fix of 1.18.5 (the ledger and price history tables are created with CREATE TABLE IF NOT EXISTS; no change of its own).

## [1.19.5] - 2026-11-12
- Merges the coin price of 1.18.4 (a held price that is no plausible price stops the seed) and the class table of 1.17.3 (no change of its own).

## [1.19.4] - 2026-11-12
- The migration that turns the old conversion prices into percents refuses and stops (nothing written) when an old dollar price is above the coin price, naming the keys and values, instead of cutting it to 100% in silence. Correction of the 1.19.0 entry: it is the diamond exchange that keeps the price and the percent it used on its row, not every conversion (the dollar conversions are priced from the percents; keeping them on their rows belongs to the features that make them).

## [1.19.3] - 2026-11-12
- A class and counterparty a feature declares in the slot of its reason now WIN over the wallet's own row for the same type and direction (a credit reason classifies credits, a charge reason charges); the rows stay as the defaults. The class table and its tests name no room (the wallet knows no room).

## [1.19.2] - 2026-11-12
- Merges the coin price review fixes of 1.18.3. A feature that registers its own `class` / `counterparty` in the slot of its credit or charge reason is classified by it: the wallet's fixed table no longer holds the rows of three types that features register themselves (`room_target`, `room_boom`, `create_room`): a type with no class in its slot is `unclassified` until its feature declares one. The `private_comment` row names no feature of its own.

## [1.19.1] - 2026-11-12
- Merges the ledger review fixes of 1.17.2 and the coin price of 1.18.2 (no change of its own).

## [1.19.0] - 2026-11-12
- The conversions are percents of the one coin price N, never a price of their own and never above 100%: dollar to coins for myself, for another user and for a shipping agency, and the user diamond exchange (10,000 diamonds at 80% = 8,000 coins). A new Conversion tab of the settings page holds the four percents with a worked example each (the old diamond card and its route are gone). `UserDiamondRate` and `WithdrawalRate` answer from the percents and the price (the three `withdrawal_rate_user_to_*` settings and `diamonds_per_coin` are no longer read; a migration seeds the percents from them once and leaves them in place). The diamond exchange writes the price and the percent it used on its row (`f_wallet__diamond_logs.rate_n`, `convert_bp`, new, nullable).

## [1.18.5] - 2026-11-12
- The coin ledger and the coin price history tables are created with `CREATE TABLE IF NOT EXISTS` (the install guard refuses a raw CREATE TABLE without it, even with a hasTable test around it): the wallet installs and upgrades again. The install test now runs the real `feature:install wallet` with these migrations pending (a server that has the wallet from before them): the guards pass, both tables and their triggers are created, a server with no price is seeded with 10,000, a held price is kept, a held price that is no price stops the install.

## [1.18.4] - 2026-11-12
- A server that holds a coin price in `configs.one_usd_value_in_coins` that is not a plausible price (below 100, not a number, or above the largest price: the old seeder wrote `10`) is not seeded with it or with 10,000: the migration refuses and stops, naming the key and the value, so a person decides the price. Only a server that holds NO price is seeded with 10,000. Merges the class table fix of 1.17.3.

## [1.18.3] - 2026-11-12
- Review fixes of the coin price: typing the price again brings a drifted `configs.one_usd_value_in_coins` back to it (no history row is added); the change lock is named with the database; a stored price far out of range (`1e20`) is no price instead of wrapping; three comments no longer name a deleted repository method.

## [1.18.2] - 2026-11-12
- Merges the ledger review fixes of 1.17.2 (no change of its own).

## [1.18.1] - 2026-11-12
- Review fixes of the coin price: the first price reads the stored number as a number (`7000.00`, `7,000`, `1e4`), the migration leaves `configs.one_usd_value_in_coins` equal to the newest price, and a change takes a database lock so six at once all succeed in order instead of dying as deadlock victims.

## [1.18.0] - 2026-11-12
- The coin price N (coins per 1 USD) is one port: `App\Contracts\CoinRate` (the base answers `CoinRateUnavailable` without the wallet, never a default) bound by the wallet to `Modules\Wallet\Support\CoinRate`, which reads the newest row of the new append-only `f_wallet__coin_rate_history` (the call `wallet.coin_rate` answers the same number). A new server is seeded with 10,000; a server that already held `configs.one_usd_value_in_coins` keeps that number as its first row. The settings page gets the price with its history: a whole number from 1, typed twice, no cap on lowering it (the page warns in text). `configs.one_usd_value_in_coins` is kept equal to the newest row for the readers that still read it by name.

## [1.17.3] - 2026-11-12
- The class table of the coin ledger names no room (the wallet knows no room): the rows of three types that features register themselves (`room_target`, `room_boom`, `create_room`) are gone from it, a type with no class is `unclassified` until its feature declares one in the slot of its reason, and the `private_comment` row names no feature of its own.

## [1.17.2] - 2026-11-12
- The three repository methods nobody calls and that moved coins without a ledger line (`incrementUserCoins`, `incrementCoinsById`, `decrementCoins`) are gone; `decrementUserCoins` and `decrementCoinsById` stay (the ledger and its owners use them). No behaviour change for any caller.

## [1.17.1] - 2026-11-12
- Review fixes of the coin ledger: a deadlock or lock wait timeout in the ledger write is thrown up even in shadow (the caller's transaction is already rolled back); the migrations create a missing trigger instead of dropping and re-creating it and are no longer listed as legacy migrations; `CoinLedger::recordEntity` is idempotent by its key per entity (unique `account_ref` + `idempotency_key`), and nothing calls it yet (the entry of 1.17.0 that said the entity wallet service does was wrong); App Earnings reads the game profit day by day (a day with an aggregate row from it, any other day from the raw rows with a game, live and archive) so a failed or late aggregate day is neither lost nor counted twice.

## [1.17.0] - 2026-11-12
- The coin ledger (L1, shadow): the table `f_wallet__coin_ledger` (append-only, two legs per movement that sum to zero, refused UPDATE/DELETE by triggers) is written inside `CoinCredit`, `CoinDebit`, `CoinReclaim` and `AdminBalanceAdjustment` next to the user coin log. Nothing reads it for a balance; a failed write is logged and the movement goes on. Every ledger type is classified in one fixed table (`CoinLedgerClasses`); a type with no class is `unclassified`.
- App Earnings: google_pay is counted as a sale (it was left out); an old month is converted at the rate its own charges were made at (`charges.rate_n`, new, nullable, written on every new charge and, once the payment gateways add the column, on every new purchase row `coin_logs.rate_n`) and says when it fell back to today's rate; the game profit is read from one source (the daily aggregate, then the live rows only after its newest day) instead of the live table alone, which the daily archive empties.
- Entity accounts (regions.coins / countries.coins) can be recorded in the same ledger (`CoinLedger::recordEntity`, called by the entity wallet service inside its own transaction); a ratchet holds their raw writer where it is.

## [1.16.0] - 2026-11-11
- The user diamond is a currency of the wallet (owner decision 2026-11-11): every user holds it (`users.exchange_diamonds`, added when missing), its ledger is `f_wallet__diamond_logs` (the lines of the older ledger classified as this currency are copied, never moved, with `legacy_id`), and `api/wallets/user-diamonds` answers the balance and the price, previews and makes the exchange for coins (any whole amount: coins = floor(amount / diamonds per coin), the rest stays; one idempotency key per attempt) and lists the ledger. The settings page's Wallet tab gets the user diamond picture (`user_diamond_image`, mirrored to `user_diamond.png` like the coin) and the price (`diamonds_per_coin`). The convert call takes the coins the screen promised (`expected_coins`): a price that moved answers 409 with the new price and converts nothing; the balance answer carries `min_diamonds` (one coin's price). The app texts of the tab are in `Resources/i18n/app`. New calls: `user_diamonds.credit` (credits the receivers who are not hosts, returns the ids it credited; asks the optional `diamonds.host_ids`) and `wallet.user_diamond_balance`. A retry with a key already spent answers its first result before the balance and the promised coins are looked at again (a full-balance conversion retried is a replay, not a refusal); the same key for another amount is a 409; the debit tests the balance in its own UPDATE (the affected rows are the answer); a host (type other than 0 and 3) cannot exchange (`can_exchange` false, 422). The credit call refuses an over-long key or a huge amount (invalid argument), counts `total_diamond_received` where the column exists, and refuses a key reused for another amount.
- The diamond exchange adds the coins through CoinCredit::add (the one door of the coin balance) and writes its own ledger line, so the coin-balance caller ratchet holds.

## [1.15.6] - 2026-11-10
- The Arabic file no longer defines the key "Wallet": the base defines it (BaseKeysHaveOneDefinerTest)

## [1.15.5] - 2026-11-10
- The charge repository loses two readers nobody calls (the charge history of one charger to users and to agencies; the routes that asked for them left with the payment gateways chain). No behaviour change.

## [1.15.4] - 2026-11-10
- Correction of the notes of 1.15.0 (texts only). Before the merge, the app_features row `wallet_dollars` of the add-on closed the dollar routes (`api/wallets/*`) with a 404 when it was closed. Since the merge (owner decision 2026-11-10: the dollar is part of the wallet, not an add-on) the dollar opens and closes with the wallet: on a server where that row was closed, or where the add-on was not installed, the dollar routes are open after the upgrade. The old state is kept in `f_wallet__app_features_backup`. The wallet and the withdrawal add-on are deployed together, so the withdrawal is gated by the registered kinds of withdrawer from the first moment.

## [1.15.3] - 2026-11-10
- The old withdraw endpoint (`POST api/wallets/withdraw`) answers 403 to every account that is not a registered kind of withdrawer (owner decision 2026-11-10: an ordinary user withdraws nothing). It asks the withdrawal add-on through the call `withdrawal.is_withdrawer` before it looks at the amount, the method or the balance; without the add-on nobody can ask. Nothing is held for a refused account.

## [1.15.2] - 2026-11-10
- Texts only: the buyer page names the withdrawal add-on (`withdrawal`, an add-on of the wallet) now that it exists.

## [1.15.1] - 2026-11-10
- Texts only: the Arabic text of the menu title `Wallet` («المحفظة») is the wallet's own key again (the menu audit reads it from the wallet's ar.json).

## [1.15.0] - 2026-11-10
- The dollar wallet is part of the wallet (it was the add-on `wallet_dollars`, owner decision 2026-11-10: the dollar is in the wallet like the gold coin). Nothing in the data moves: the tables `users_wallets`, `wallet_logs`, `user_withdrawals`, `wallet_templates`, `wallet_fields` and `usd_transfers`, their migrations (same names, same bytes) and every balance stay as they are; the classes moved from `Modules\WalletDollars` to `Modules\Wallet`, the panel screens, the permissions and the routes (`api/wallets/*`, the withdrawal queue) are the wallet's, and the texts are in the wallet's `wallet::` namespace. The other features that required `wallet_dollars@^1` require `wallet@^1`. A dollar-credit job queued under the old class name still unserializes (class alias), and a failed one is still kept by the prune. The migration 2026_10_30_100000 (the switch row of the retired add-on) only guards itself with `Module::has('WalletDollars')` now, because the module no longer exists and `isEnabled` would throw on a server that never ran it; it still inserts nothing new and every migration keeps its name (the inventory shows the 27 dollar migrations byte for byte, but that one guard). A server that had the add-on switched on is upgraded by one task: the migration 2026_11_10_100000 copies its `app_features` row to `f_wallet__app_features_backup`, and the upgrade task `CloseTheRetiredDollarWalletSwitch` closes that row (never deletes it) and switches the entry `WalletDollars` of `modules_statuses.json` off; no dollar table is touched. Dead code that named a room is gone (`UserProfitLogResource`, imported and never used), so the wallet still names no room.

## [1.14.7] - 2026-11-10
- Texts only: the wallet drops its key `Gold` («الذهب»): nothing in the wallet, the panel or the app reads it (no `__('Gold')`, no dynamic label), and it clashed with the base's `Gold` (the adjective «ذهبي»).

## [1.14.6] - 2026-11-10
- Texts only: the keys the base defines in resources/lang and this feature carried again with the very same text (cleanup J-1110); this feature drops its legacy copies, identical to the base text, of Points, Bio, Lang, Deleted successfully, View, Online, Action completed successfully!, Done, Sender, Add, Phone, Pending, Recipient, Wallet, Gold. The panel and the API read the same texts from the base. No behaviour change

## [1.14.5] - 2026-11-10
- Texts only: the keys that several features carried with the same text (and the same spelling mistakes) are defined once, right, in the base (resources/lang); this feature drops its copy of Procedures, you should exchange number of diamond, recipient, amount_type, total_days, balance_before, balance_after, party, earnings_transfer_enabled, get_type. The panel and the API read the same texts from the base. No behaviour change

## [1.14.4] - 2026-11-10
- Arabic spelling: hamza and ta marbuta corrected in the wallet's texts (إجمالي، إعدادات، الأكثر، إنفاق، المضيفين، المحفظة، القيمة ...), and a typo in `app earned` (بوبات). The keys shared with other modules (`Procedures`, `amount_type`, `balance_before`, `balance_after`, `earnings_transfer_enabled`, `party`, `recipient`, `total_days`) keep their old text until those modules are fixed, as the one-value ratchet requires. A new unit test refuses these misspellings. Texts only.

## [1.14.3] - 2026-11-09
- Test only: the credit-if-positive test uses a neutral ledger type (it named a type the wallet no longer has).

## [1.14.2] - 2026-11-09
- Examples, comments, messages and tests of the registered ledger types use neutral names (`my_feature_prize`, `my_feature_price`): the wallet names no feature. No behaviour change.

## [1.14.1] - 2026-11-09
- Test only: the check of the manifests' listed types accepts a type of a feature's own (`room_boom`) in the right form, in the credit or the charge slot, and still refuses a duplicate between features or between the two slots, a bad form, and a wallet type listed as a charge type.

## [1.14.0] - 2026-11-09
- A feature brings its own ledger types, with no case of `UserCoinLogType` naming it. Credit: `PanelSlots::register('wallet.credit_reason', <reason>, <slug>, ['type' => <its own type>, 'title' => <translation key>, 'sub_type' => ..., 'item_name' => ...])` and `"slots": {"wallet_credit_types": [{"type": <its type>}]}` in its feature.json. Debit: the same with `wallet.charge_reason` and `wallet_charge_types` (new manifest slot), instead of the closed list of `wallet.charge_coins` (packs, special_id_purchase and vip stay as they are). A type value is a lowercase word (`[a-z][a-z0-9_-]*`, up to 64), never a case of the wallet's enum on the charge side, and either a credit type or a charge type of one feature; a reason of a feature that does not list its type, or that is off, is refused. The line is written under that type, the coin log shows the feature's title and the line's item name, and under a registered charge reason the reason is part of the idempotency key. The ledger functions take a `CoinLogType` (the enum implements it; `RegisteredCoinLogType` is a feature's own type).

## [1.13.18] - 2026-11-08
- The wallet owns the app keys `Coin` and `Coins` (the coin's name, singular and plural: «كوينز»), by the plan of 2026-11-08 (the other features drop their copies). `Wallet coins` and `Coin unit.*` stay. Texts only.

## [1.13.17] - 2026-11-08
- Correction to 1.13.16: the app keys `Coin` and `Coins` are shared with other features (gifts, lucky gifts, rankings, room backgrounds, room boom, Google Play payment) and keep one value for all: the wallet's file has them again as «عملة» / «عملات». The wallet's spend sheet reads its own key `Wallet coins` («كوينز»; en «Coins») for the plain word, and `Coin unit.*` («كوينز») stays its own.

## [1.13.16] - 2026-11-08
- Arabic: the coin is «كوينز» in the spend confirmation sheet too (`Coin`, `Coins` and every `Coin unit.*` plural form read «كوينز»; they read «عملة / عملتان / عملات»), and no Arabic text of the wallet says «عملة» or «عملات» any more (descriptions of a payment, an exchange, a pack and a game result, the exchange / charge / coin picture titles, the feature description). The amount and the unit of a description are bound by a no-break space (`:amount كوينز`). Texts only; the app code is unchanged.

## [1.13.15] - 2026-11-08
- The Wallet Settings screen no longer names `Modules\Wallet\Admin\Actions\ChargeSwitchAction`, a class the wallet has not held since the earnings-transfer switch moved to the payment gateways (it does not exist in the wallet). The owner's decision of 2026-11-08 removes that button altogether; the wallet has no part of it and no permission of its own for it. The freeze-all-wallets switch (`stop_charge`) is another switch and stays. `users.earnings_transfer_enabled` is not touched. The wallet's test of that button's presence is gone with the button.

## [1.13.14] - 2026-11-08
- Review of 1.13.13 (karam): the Balance Correction list needs `browse-user-setting` (it asked for `browse-users`, so any staff member with the users list saw names and balances) and its balance column is drawn only for the roles holding `wallet.view-coin-balance`; its search leaves out `users.phone` on a server that has none (the column is the phone login's). The wallet declares the permissions of its own Application wallet page, `browse-app-wallet` and `transfer-switch-app-wallet` (they were only declared by WalletDollars), so the menu item shows without it.

## [1.13.13] - 2026-11-08
- Khaled's notes on the panel: the page of the wallet transactions has the name of its menu item («حركات المحافظ» / Wallet Transactions; it read «معاملات المحفظة الأساسية»), and the Arabic search hint of Balance Correction keeps ID and UID in their own direction. Texts and one page title only.

## [1.13.12] - 2026-11-08
- Panel audit (khaled): the wallet has its own section «Wallet» in the panel menu (icon, after Users) with Application wallet, Wallet Transactions, Coin Reports and Balance Correction (the users-settings page, last). Balance Correction was an empty page: it now lists users with a search by ID, UID, name or phone and an edit link to the correction form (the correction itself is unchanged: a ledger delta with a reason). Company wallet names read from `CoreWalletNames::label()` (the wallet's `owner_wallet` reads «محفظة المالك»; a feature gives its own with `'title'` in its `core_wallet` registration, else its name is the key). The coin report cards read «إجمالي الربح / الخسارة / التكلفة».

## [1.13.11] - 2026-11-08
- Correction to 1.13.10: the items of the slot `slots.wallet_credit_types` are objects, `{"type": "weekly_cp"}` (the base validator asks every item of a slot list to be an object, so the plain strings of 1.13.7/1.13.10 were refused at install). The tests now run the real validator on a manifest carrying the slot.

## [1.13.10] - 2026-11-08
- The wallet registers the games' unlock condition `recharge` (place `games.unlock_conditions`, only where the games are installed): a user whose coins charged in total plus the sub charger offset reach `games_min_recharge` (0 or unset = any charge) opens the games. The amount stays the config `games_min_recharge`; the page texts are the keys `games_unlock_recharge_*` (en, ar). The manifest key of a credit type (1.13.7) is the wallet's own slot `slots.wallet_credit_types` (checked by the wallet, not by the base validator), and only a signed (first-party) manifest owns a type.

## [1.13.9] - 2026-11-08
- Arabic: the coin is «الكوينز» everywhere in the wallet's texts. `coins` read «النقاط» (points) and `Coins` / `My Coins` / `Coins record` read «العملات المعدنية»; the coin report, coin log and users-coins titles that said «عملات» say «الكوينز». The user's points balance and XP keep «النقاط». Texts only.

## [1.13.8] - 2026-11-08
- The coin balance readout on the shared-users form is governed by the declared panel permission `wallet.view-coin-balance` (default position: admin; the super admin has it) instead of the admin account numbers 1 and 2. The field only displays the balance (disabled, ignored on save); a balance is corrected on the Users Setting screen, through the ledger. No change to any write.

## [1.13.7] - 2026-11-08
- Review round 2 of `wallet.credit_coins` (adam). The owner of a ledger type is the feature whose signed feature.json lists it (`"wallet_credit_types": ["weekly_cp"]`, a new top-level manifest key checked by the validator), no longer a first-come claim at boot (`wallet.credit_type` is gone): a feature that registers a reason for a type it does not list gets nothing, and a type two features list is nobody's. `family`, `background_images` and `comment` join the types no reason can name. `cp`/`cps` belong to the CP once it lists them. The payout key is `<len(reason)>:<reason>|<key>`, so a `|` in a reason or a key cannot make two operations one. The coin-lines relation of the shipping agency is picked by `WalletServiceProvider::coinOwnerClasses()` (tested without the class). `gift-ranking` and `level_interval` stay registered by the wallet under `ranking_rewards` / `levels` until those list their type. `FeatureSwitch::manifests()` added.

## [1.13.6] - 2026-11-08
- `wallet.credit_coins`, review of 1.13.5 (adam): a ledger type has an owner, the feature that claims it (`PanelSlots::register('wallet.credit_type', <type value>, <slug>, [])`, one owner per type); a reason is accepted only when registered by the owner of its type. A spend type (vip, packs, private_comment, special_id_purchase), an operator type (admin_reward, admin_adjustment, return_charge, transfer_out) and a recharge or merged type cannot be named by any reason. `gift-ranking` and `level_interval` are claimed and registered under their features (`ranking_rewards`, `levels`), so they are refused while those are off. The payout key is scoped by the reason (`<reason>|<key>`; a long one is hashed): one key under two reasons of one type paid once for two before. New ledger type `weekly_cp` (sub type `weekly_cps`, item `rewards`, title `coin_log_type_weekly_cp`) for the events; `cp` and `cps` stay the CP's. The shipping-agency coin-lines relation is added only where its class exists. `PanelSlots::ownerOf()` added. No change to lines already in the log.

## [1.13.5] - 2026-11-07
- `wallet.credit_coins` accepts the reasons the features register, not a list of the wallet: a feature adds `PanelSlots::register('wallet.credit_reason', <reason>, <slug>, ['type' => <ledger type value>, 'title' => <translation key>])` (`Support/CoinCreditReasons`). The reason may be spelled as the feature likes (`charge-event`); the line is written under the named ledger type, and the coin log shows the title the feature gave for that type. An unregistered reason is refused with a message that lists the registered ones; a recharge type, an adjustment, a transfer or a merged type cannot be named. `gift-ranking` and `level_interval` are registered by the wallet for now (their owners, RankingReward and Levels, move them to their providers). Lines already in the log read as before.

## [1.13.4] - 2026-11-06
- The users-settings screen no longer shows `users.dress_4` (view, form) nor lists it among the columns it drops from a request: the Mall removes the column, and the form drops any column it does not draw anyway. `room_coins` and `now_room_uid` are unchanged. No server behaviour change.

## [1.13.3] - 2026-11-06
- Correction to 1.13.2: the app's `ignorePluralRules: false` (on the root `EasyLocalization`) is the base's to set, not the wallet's; the wallet's change no longer touches `lib/main.dart`. Until the base sets it, the Arabic forms for 3 to 10 and for 11 and over read as the default form; the wallet's tests ask for the rules in their own harness. No server behaviour change.

## [1.13.2] - 2026-11-06
- The coin unit of the app's spend dialog is a plural of the translation: `Coin unit.zero|one|two|few|many|other` (ar: عملة, عملة واحدة, عملتان, عملات, عملة, عملة; en: `coin` for one, `coins` for the rest, in the new `Resources/i18n/app/en.json`). The app picks the form with the language's own plural rules (it now asks for them: `ignorePluralRules: false`), so 1,000,000 reads «عملة» and 3 reads «عملات». The key `Coins` is no longer read by the wallet. No server behaviour change.

## [1.13.1] - 2026-11-06
- The app side of the wallet: the spend confirmation dialog shows the unit beside every amount (price, balance, balance after purchase): the coin picture and the word `Coins` (a translated key, so the owner's own wording in the translations page wins). The feature that asks sends no unit. The dialog title is optional (`title` of `wallet.confirm_spend` / `SpendGuard.confirm`): a caller can send its own (VIP: "Confirm purchase"), without one the wallet shows `Confirm purchase`. New app key `Confirm purchase` (ar: تأكيد الشراء). No server behaviour change.

## [1.13.0] - 2026-11-06
- The wallet no longer knows the rooms (owner, 11-06). The coin log types of the room target, room boom, room cup, room level, room creation and the PK are not cases of `UserCoinLogType` any more, and the history screens' room texts (`gift_room`, `room_target`, `room_cup`, `room_boom`, `create_room`, `pk_event`, 19 keys in en and ar) are gone. A ledger row that still carries one of those types is shown under the generic name ("Wallet activity") in both histories (`UserCoinLogResource` and `UserCoinLogItemResource`); its stored type is passed through untouched and the screen never fails on it.
- The `user_rooms_{id}` cache key is no longer forgotten by the balance writers (`CoinBalance`, `UserCoinsRepository`, `CoinReclaim`, the users-settings screen). `wallet.credit_coins` no longer accepts the reason `room_level`. The users-settings screen no longer lists `room_coins` as an adjustable balance or `now_room_uid` as a runtime-owned column; the two columns themselves are dropped in the central tables cleanup. The Special Message ledger rows are written with sub_type `special_messages` (was `rooms`) and the CP rows with item_name `cp` (was `room_target`).
- Tests: `WalletKnowsNoRoomTest` (guard: no file of the wallet names a room, a PK or a seat; the retired types are not cases; old rows render generically). The room tests are gone (the PK / room target render cases, the two users-settings room-marker cases), the `edit-rooms` / `browse-rooms` permissions in the fixtures are `edit-exchange` / `browse-exchange`, and the golden of the command registries has no room boom entries. The tests of the seed migrations keep their names until the tables cleanup.

## [1.12.3] - 2026-11-06
- Tests adopted from Family (11-06): the atomic debit of `users.coin_balance` (`DecrementUserCoinsAtomicTest`: NULL wallet refused, free item, exact balance, two concurrent charges, synced model, no gift badge) and the coin report readers that match FQCN and legacy `user_type` rows (`CoinReportReadersFqcnAndLegacyTest`). No behaviour change.

## [1.12.2] - 2026-11-05
- The permission-gate regression test no longer depends on the reels gallery screen (`/admin/view/reels`): its two reels cases are the reels feature's.

## [1.12.1] - 2026-11-05
- A fresh install of the wallet alone no longer plants or draws the company wallets of other features: `shipping_agents`, `payment_gateways`, `mall`, `vip`, `ads` and `invitation_code_wallet` are out of the registered names (`OWN_CORE_WALLETS`), of `CoreWalletsSeeder` and of the seed migrations (2026_08_29_010000, 2026_09_17_200000); only `app_wallet` and `owner_wallet` are the wallet's. A row a server already has is kept with its balance, and a credit to a name nobody registered still creates the row. The feature that writes a wallet registers it with PanelSlots `core_wallet` (the invitation code wallet is a payout wallet: Invitation registers it with `payout` true).
- The finance section of the dashboard is drawn on the platform dashboard only (with the money permission); the country and region portals draw none.
- The empty file `Modules/Wallet/field` is gone.

## [1.12.0] - 2026-11-05
- The charge Super Admin position is cancelled (owner, 11-05): the wallet keeps the token `shipping_super_admin` (old charges and coin-log rows name it as an actor and still render), the country wallet movement filter adds `country_to_shipping_agency` (the old `country_to_shipping_admin` stays for old rows), and the comments name the shipping agency coins engine. Tests follow payment_gateways 1.8.0: the claim test reads `ShippingAgencyCoinsEngine::MAX_COINS`, the unused engine credit worker is gone, and the kill-switch test no longer expects `shipping_super_admin_stop_charge`.

## [1.11.12] - 2026-11-05
- The app side of the feature draws its own 3D icon (app kit); no server behaviour change.

## [1.11.11] - 2026-11-05
- Fix: `UserCoinsRepository::decrementCoins` takes the small id (`int $userId`, users.id) and nothing else. It looked a number up as the shown number first (uid, special id) and then as the id, so a debit of 5000 could land on the person wearing the number 5000 instead of the user whose id is 5000 (owner rule 11-05: everything is done by the small id, the shown number is only a look on the name). No caller in a feature passes a shown number (the paid paths use decrementCoinsById).

## [1.11.10] - 2026-11-05
- The users-settings screen (show, create, edit) no longer draws the fields of features that are not installed: room coins, the room the user is in, the room chat, the family, the game, the moments type, and the agency identity (agency id, host, join date, charger agency), with their texts (ar, en). The balance guard of `room_coins` stays in the controller (a posted value is still refused, not written).

## [1.11.9] - 2026-11-05
- The company wallets (core_wallets) of a feature that is not installed are no longer planted or drawn by the wallet: the game wallet, lucky box, lucky gifts, host agency, agency, Chinese games, games, room target, room cup target and salaries are out of the seed migrations (2026_08_29_010000, 2026_09_06_160000 is now empty, 2026_09_17_200000) and of CoreWalletsSeeder; the Application wallet page and its transfer window list only the wallets the wallet knows (its own and the ones an installed feature registers with `PanelSlots::register('core_wallet', '<name>', '<slug>', ['icon' => '🎲', 'payout' => false])`, `Support\CoreWalletNames`); the payout wallets (`wallet.payout_names`) come from the same registrations. A row a server already has is kept with its balance (nothing is deleted) and a credit to a wallet that is not there still creates it, so no writer needs the row.

## [1.11.8] - 2026-11-05
- The route manifest of the wallet (Tests/Fixtures/route-manifest.json) lists the routes the wallet registers, three: api/coins-log, api/coin-reports and api/event-coin-reports. The other twenty left with 9078bd3f8 and are no longer the wallet's: api/exchange/* and api/wallets/exchange/* and api/wallets/diamonds-statistic went to the agencies feature, api/wallets/* (withdraw, transfer, profits, history, ...) to wallet_dollars, api/trxs to payment_gateways; RouteManifestContractTest was red on every install with the wallet (twenty ROUTE REMOVED). Test fixture only, no behaviour change.

## [1.11.7] - 2026-11-04
- The Arabic panel writes a product name and a technical term in English, as the owner decided (10-19, 11-01, 11-02): Google ID, Huawei ID, Facebook ID, WhatsApp, "إصدار Android", "إصدار Huawei", "دفع Google" and Google Pay (they were written in Arabic letters); the number of a record is ID (twenty texts said «معرّف», «معرف» or «آيدي»; "Now room uid" and "Ref ID:" had dropped the word), "Target token usd" keeps Token, and UID, UID: and Operation UID say UID in the Arabic and the English panel; the app text `Order ID: {id}` says ID. Texts only, no behaviour change; WalletTextsKeepProductNamesAndTermsTest holds every text of the feature (each language file, the group files and the app file) to Glossary::KEEP, to Huawei and Apple, to the Arabic letters of the names and to the 10-30 words.

## [1.11.6] - 2026-11-04
- Merge of the build 10 base, the VIP release and the store batch; no behaviour change of its own.

## [1.11.4] - 2026-11-04
- The earnings-transfer row button (ChargeSwitchAction), its registration and the charge-switch-users grant moved to payment_gateways 1.6.0 (its API enforces the switch); the wallet no longer names them. Its six texts moved with it

## [1.11.3] - 2026-11-04
- Fix: The migrations inventory (`Database/migrations.inventory.json`) follows the build 10 base (the channel cap migration); no behaviour change.
- The users-settings screen draws and saves without `users.earnings_transfer_enabled` (a column the agencies feature adds): a posted value for it is ignored, and nothing opens the earnings transfer.

## [1.11.2] - 2026-11-03
- `wallet.charge_coins` takes the reason `vip` (the VIP purchase), with the existing ledger type and line title.

## [1.11.1] - 2026-11-03
- The recharge reports (`coin-reports?type=recharge`, `class=shipping`) answer an empty list, without asking the `coin_logs` table, when no payment gateway sells coins or the table is not there (a 500 on a server without the payment gateways).
- A replayed `wallet.charge_coins` answers the balance now (a current read), not the one after the first debit; an item name past 255 characters is cut instead of a database error after the claim; the reason `special_id_purchase` joins `packs`, with its own ledger type and line title (ar, en).
- The charge-switch button is drawn only where `users.earnings_transfer_enabled` exists.

## [1.11.0] - 2026-11-03
- The coin reports draw an empty state (kit) until a feature adds a tab, instead of an error page; the charge-switch action is declared on the wallet's own panel screen.
- ChargePartyPresenter is one party() builder (357 lines to 209) and a charge whose agency row is missing no longer raises; the two coin-profit jobs share one claim-then-write base; the unused UsersColumns class (a copy of the base AddsUsersColumns) is gone; the historical comments are cut.

## [1.10.2] - 2026-11-03
- The recharge report asks the payment gateways through the feature call `payments.coin_package_types`; the retired `huawei_pay` type is gone from the type list (old ledger rows still show their stored word); ticket tags cut from comments.
- Code only: the class names, calls and feature names that pointed at the inventory feature now point at mall, where the bag was merged (renamed, same behaviour); merged with the build 9 releases of this module.

## [1.10.1] - 2026-11-03
- `coin-reports` answers an empty recharge list instead of a 500 on a server without the payment gateways; the unused InsufficientBalanceException is gone; comments cut to what the code needs.
- Code only: the class names, calls and feature names that pointed at the inventory feature now point at mall, where the bag was merged (renamed, same behaviour)

## [1.10.0] - 2026-11-03
- Feature calls `wallet.coin_balance`, `wallet.charge_coins` (a keyed debit that answers null when the balance is short) and `wallet.insufficient_response`, so the store and the inventory can sell without naming the wallet classes

## [1.9.0] - 2026-11-03
- The silver coin is removed (owner decision): the add-on `wallet_silver` is gone; the users-settings form and the actor card no longer show the `gold` (silver) balance; its texts and the add-on notes leave the feature docs and the market listing

## [1.8.6] - 2026-11-03
- Code only: the class names and docs that named the charge agency module (Modules\ChargeAgency, the charge_agency feature) now name payment_gateways, where it was merged (renamed, same behaviour)
- Fix: The migrations inventory (`Database/migrations.inventory.json`) is regenerated after the build 9 merge; no behaviour change.

## [1.8.5] - 2026-11-02
- `wallet.credit_coins` accepts the reasons level_interval and room_level (the levels feature pays its coin rewards through it; before, the call threw)

## [1.8.4] - 2026-10-31
- Comments no longer name the portal controllers or the shipping wallet service of other features

## [1.8.3] - 2026-10-31
- The users-settings form drops the fields of users columns the server does not have (base + wallet alone has no phone, vip, country_id: saving the form failed); the core wallets seeder gives new rows their coins

## [1.8.2] - 2026-10-31
- The wallet tab of the settings page has its root class settings-section back (the page script shows and hides tabs by it)

## [1.8.1] - 2026-10-31
- The rename step of users.coins is listed in slots.data.legacy_migrations (reviewed: it only renames the wallet's own users column when the old name is still there), so the install scan does not refuse it

## [1.8.0] - 2026-10-31
- New feature call `wallet.credit_coins` (user or id, a whole positive amount, a reason from the closed list [gift-ranking], an optional key): adds the coins and writes the ledger line in one CoinCredit transaction; a key makes a retried payout credit once. The ranking feature pays its coin prizes through it
- Migration 2026_10_31_100000 renames users.coins to users.coin_balance on a server built before the rename (idempotent, a table with both names is left alone, keeps every value); the Arabic texts of the bill history pages (the coin report the wallet serves) are in the wallet's app translations

## [1.7.7] - 2026-10-30
- The class_alias of Modules\Wallet\Jobs\IncreaseDiamondJob moved to the agencies provider (the diamonds belong to that feature)

## [1.7.6] - 2026-10-30
- The charge level field of the user settings form is drawn by levels_charge, which owns the column (1.7.4 and 1.7.5 name other features); the finance cards ask the payment gateways (payments.purchased_coins_total, payments.recent_purchases) for the coin purchases instead of reading coin_logs

## [1.7.5] - 2026-10-30
- The charge level field of the user settings form is drawn by the payment gateways feature (it owns the column), not by levels_charge as the 1.7.4 note says

## [1.7.4] - 2026-10-30
- The user settings screen no longer reads the charge level (the levels_charge add-on draws it through the users.form_field place); users.exchange_diamonds and its two migrations belong to the agencies feature with the diamonds

## [1.7.3] - 2026-10-30
- A job queued under the wallet name of the diamond job (IncreaseDiamondJob) still unserializes to the agencies job

## [1.7.2] - 2026-10-30
- Review test of the replay wrappers (every wrapper finds its base migration)

## [1.7.1] - 2026-10-30
- The replays of the base migrations that touch only the dollar wallet tables (wallet_logs, users_wallets, usd_transfers) moved to wallet_dollars, with the no-op replay of the performance indexes removed: the wallet replays only what touches its own tables, so installing it alone no longer looks for a replay file that lives in another feature

## [1.7.0] - 2026-10-30
- The dollar wallet leaves as the wallet_dollars add-on and the diamonds (exchange, user_diamond_logs, monthly_diamond_receives) go to the agencies feature: tables, migrations, screens, permissions, routes and tests moved with them. The coin report and the admin balance form ask the agencies feature through diamonds.exchange_report and diamonds.log_admin_adjustment; the monthly diamond helpers moved too

## [1.6.95] - 2026-10-30
- Country names and flags in the charge party cells come from the personal data feature by the countries.names question; the wallet no longer requires personal_data. The finance cards skip the payments part where the payment gateways table is missing

## [1.6.94] - 2026-10-30
- A coin credit works on a server without the gifts feature (the new_gift flag is raised only where that column exists); the ledger tests run on the wallet alone
- Export on the logs (core wallet transactions, wallet transactions, coin reports); unused panel style partials and jQuery in two views removed
- The app texts moved to Resources/i18n/app; feature name and description texts; the retired words (UID, admin) out of the language files
- The tables of the dollar and diamond parts are listed (still inside this module until they are split); FEATURE.md, LISTING.md and the market page rewritten to what the module really holds

## [1.6.93] - 2026-10-30
- Panel preview removed: tests follow it (no is_preview fixtures, no preview-surface tests)

## [1.6.92] - 2026-10-30
- Tests: the database connection key is username again

## [1.6.91] - 2026-10-30
- The nickname (a copy of the name) is gone from the panel screens and searches; the gender is read from the user, not the profile row; no other change.
- Panel accounts have no username: the tests sign in and post an e-mail

## [1.6.90] - 2026-10-29
- Base-clean round 11: single-feature helpers and statistics sections moved in from the base, neutral language keys and comments; no behaviour change.

## [1.6.89] - 2026-10-29
- Language keys usd/withdrawal owned by the module; neutral comments and wording; no behaviour change.

## [1.6.88] - 2026-10-29
- Neutral wording and comment cleanup from the final base review; no behaviour change.

## [1.6.87] - 2026-10-29
- Base clean-up round 9: animation formats moved to animated_media, guarded-key registry renamed, ledger settlement slots moved to wallet, dead base code removed

## [1.6.86] - 2026-10-29
- Base clean-up round 7: wording, helpers and wire keys the base owned, moved into the features

## [1.6.85] - 2026-10-28
- Laravel 13: the User/Room scope withoutAppends is now withoutProfileAppends (Eloquent Model gained its own withoutAppends); no behaviour change

## [1.6.84] - 2026-10-28
- Base-clean: the admin_users / user_settings columns this feature owns are added by its own guarded migration; base text and lang cleanups

## [1.6.83] - 2026-10-28
- Base-clean: the base lists no reward type or retired gate of its own (registered here), generic panel class names, tests moved in

## [1.6.82] - 2026-10-28
- Base-clean: feature texts moved out of the base language files, small provider registrations

## [1.6.81] - 2026-10-27
- Converge migrations of 2026-10-29 are declared legacy so the feature installs on its own

## [1.6.80] - 2026-10-27
- Base-clean round 5: schema baseline, replays, converge migrations, install fixes

## [1.6.79] - 2026-10-27
- Base-clean round 4: dead code, files, dependencies and tables follow the features

## [1.6.78] - 2026-10-27
- Base-clean round 3: lang, scheduled commands, supervisor files, test names and base-only wording follow the features

## [1.6.77] - 2026-10-28
- Test that every money kill switch stays declared by its owning feature

## [1.6.76] - 2026-10-27
- Base-clean final pass: feature code and words that lived in the base moved to the features; lang, docs and fixtures follow

## [1.6.75] - 2026-10-27
- Base-clean integration: lang groups, users columns, portal vocabulary and config seams moved into the features

## [1.6.74] - 2026-10-27
- Base clean final: public files, lang keys and helpers of the feature moved here from the base (no behaviour change).

## [1.6.73] - 2026-10-27
- The stop_charge settings-saver bypass test lives here (it was a base test, but the key is this feature's).

## [1.6.72] - 2026-10-27
- Base clean final merge: the feature calls, slots and moved classes of the base clean-up waves (no behaviour change).

## [1.6.71] - 2026-10-27
- Base clean: declares its protected settings keys (MoneyKeyGuardService::protect), owns the transfer floor, target rate key and withdrawal rate it used to read from Common; places region and country senders of official messages; room members scope
- Base clean: public calls and slots in place of base-owned user-hub code (badge.grant, balance column and card, events winner card, no-family filter, level image)
- UserTypeEnum (the ledger party types) lives here; the portal sub account search takes the sub type from the registered panel.
- Reads the base-clean ports from their owning features (new namespaces, optional link declared, inert stand-ins from the owner's Ports::fallbacks()); no behaviour change.
- Base cleanup: BD questions are feature calls, positions part of the panel-account screen, portal registry (login gate and sidebar), regions asked as feature calls
- User hub cleanup 10-27: macros, statistics, rooms tab and list slots moved to their features; call sites and tests follow
- Registers the wallet relation for the user screens and the recharge commission booking helper.
- Base clean wave A: ports, helpers and exceptions that only this feature used moved here from the base (namespaces and references updated).

## [1.6.63] - 2026-10-27
- Owns the charged-total writer ChargeTotal::add (moved out of the base UserCommon::addChargeLevel).

## [1.6.62] - 2026-10-27
- The charges ledger (Charge, ChargeInvoice) and the coin-movement code that read it (CoinMovement*, ChargePartyPresenter, ChargeActors, ProfileChargeTab, the charge portal traits and screen, the actor show pages) live in Wallet; the base names none of them (FeatureModels 'charge', the User charges relation).

## [1.6.61] - 2026-10-27
- The VIP card is asked as FeatureCalls vip.card (no behaviour change)

## [1.6.60] - 2026-10-27
- VIP card questions via MembershipCard; DayCount/PackDuration/VipDuration split; messages of this feature moved out of the base CustomNotification (no behaviour change)

## [1.6.59] - 2026-10-27
- The coins and balance of the panel user answer and of the portal profile are registered from here.

## [1.6.58] - 2026-10-27
- Models of this feature moved in from app/Models (namespaces only); the in-room data channel is carried here (RoomDataChannels).

## [1.6.57] - 2026-10-27
- The coin_balance cast of a user row is registered from here; User.php no longer declares it.

## [1.6.56] - 2026-10-27
- coins_string and salary of a user row are registered from here; User.php no longer defines them.

## [1.6.55] - 2026-10-27
- The coin balance's write guard and read-out on the platform admin's user forms are drawn from here (users.form_field), moved from the base's forms.

## [1.6.54] - 2026-10-27
- The 2026-10-29 menu repair it carries is listed in legacy_migrations (it came from the base seeder), so a fresh install of the feature passes the installer destructive check.

## [1.6.53] - 2026-10-27
- Base tests moved here: the tests of this feature that were in the base tests folder now live in the module's Tests folder (same code, new namespace).

## [1.6.52] - 2026-10-27
- CoinBalanceIncreaseCallersRatchetTest moved in from tests/ (the base holds no money).

## [1.6.51] - 2026-10-27
- Two more tests moved in (the recharge commission port and the idempotent charge middleware); namespaces and paths only.

## [1.6.50] - 2026-10-27
- Tests moved in from tests/; two unused test imports removed (namespaces and paths only).

## [1.6.49] - 2026-10-27
- Tests that named this feature moved in from tests/ (namespaces and paths only).

## [1.6.48] - 2026-10-27
- Tests of this feature moved in from tests/ (names unchanged)

## [1.6.47] - 2026-10-27
- The Hindi, Indonesian, Turkish and Urdu language files and texts were removed; the base ships Arabic and English only.

## [1.6.46] - 2026-10-27
- Its users columns now live in its own Database/users-columns.json. Names the core wallets that count payouts (wallet.payout_names) and registers its dashboard card URLs.

## [1.6.45] - 2026-10-27
- The coin-balance label reads 'Coin balance' (the old Di key and its texts are gone).

## [1.6.44] - 2026-10-27
- Users balances renamed with no alias: users.di is users.coin_balance, users.coins is users.diamond_balance.

## [1.6.43] - 2026-10-27
- Adds the wallet balance to my-data; its words (charges, exchanges, coin logs) come with it.

## [1.6.42] - 2026-10-30
- Adds the recharges, coin logs and exchange rows and cards to the user statistics screen; registers the coin-recharge portal landing and its queue.

## [1.6.41] - 2026-10-30
- Tests helpers that named this feature moved into Modules/Wallet/Tests (names identical; namespace and paths only).

## [1.6.40] - 2026-10-30
- The race-test worker scripts and fixtures of this feature moved from tests/ into Modules/Wallet/Tests (same file names; only the paths changed).

## [1.6.39] - 2026-10-30
- Tests helpers that named this feature moved into Modules/Wallet/Tests (names identical; namespace and paths only).

## [1.6.38] - 2026-10-25
- Its tests and race workers live under the module's Tests folder (moved as they were: namespace and path only).

## [1.6.37] - 2026-10-25
- Comments and docs name CoinReclaim, not the removed takeBackCoins.

## [1.6.36] - 2026-10-25
- Failed-job notes say queue:retry <uuid> (the failed_jobs column that name carries).

## [1.6.35] - 2026-10-27
- The wallet's ledger, balances, jobs and profile tabs live here (same code, new namespaces); the company wallet transfer takes an Idempotency-Key (idempotent:wallet.core_transfer).

## [1.6.34] - 2026-10-27
- The transfer window keeps its Idempotency-Key on 409 and 429 too (the first request may still be running), not only on a 5xx or a lost answer.

## [1.6.33] - 2026-10-27
- The transfer window renews its Idempotency-Key when the server answered below 500 (a refusal then a new amount is a new transfer) and keeps it on a 5xx or a lost answer.

## [1.6.32] - 2026-10-27
- The core wallet transfer sends its idempotency key as the Idempotency-Key header (kept across a failure or retry, renewed after a success), instead of a body field.

## [1.6.31] - 2026-10-27
- The core wallet transfer window sends operation_uid, a new key for every opening, so the server can treat a repeat as the same transfer; the connection-failure message tells the admin to check the wallet log before retrying.

## [1.6.30] - 2026-10-27
- The core wallet transfer button is disabled from the send until the answer is back (kit data-busy), so a second click cannot send the transfer twice.

## [1.6.29] - 2026-10-27
- Panel on the kit: the core wallets page (cards, kit transfer window), the finance section of the dashboard (kit grid, chart card, tables, people grid), the coin report tabs and cards, the wallet settings card; the legacy report-cards stylesheet and its global reset are gone.

## [1.6.28] - 2026-10-27
- Merge of parallel releases of this feature; the notes below are kept as written.

## [1.6.27] - 2026-10-26
- The API replies carry uid and id only (public_id / base_id are gone); the draw of the UID belongs to the UID add-on.

## [1.6.26] - 2026-10-27
- The core wallet name guard and the user_coin_logs base column are this feature's own migrations (they were halves of base migrations); their replay wrappers are gone.

## [1.6.25] - 2026-10-27
- The texts only this feature uses moved here from the base language files (tools/i18n/move-feature-lang-keys.php); same texts.

## [1.6.24] - 2026-10-27
- The seeder block that dropped the old charging leaves and the dead Commissions leaf, and named the two withdrawals leaves, is this feature migration now: 2026_10_29_100400.
- References follow the moved charging classes to their new namespaces; no behaviour change.

## [1.6.23] - 2026-10-27
- The public number of a user is uid (users.uuid renamed by the rollout migration 2026_10_28_000000); names, keys and texts that said uuid follow; no other change.

## [1.6.22] - 2026-10-26
- Its own texts (Arabic and English) now live in this feature's lang files instead of the base's.

## [1.6.21] - 2026-10-27
- Merge of two parallel releases (the move of base files into this feature and a second change); the notes below are kept as written.

## [1.6.20] - 2026-10-25
- The user's purchase transactions (GET trxs, trxLog) are served by the wallet's coin-report controller; TrxResource moved in from the base.

## [1.6.19] - 2026-10-25
- The coin log, the exchange log, the coin-report API (controller, resources, the user-coin-report sources place), the coin-log owners place and the coin-log repository/helper moved in from the base (same code); the wallet registers the coinLogs / exchangeLogs relations of the base models.
- Merge of two parallel releases (the move of base files into this feature and a second change); the notes below are kept as written.

## [1.6.18] - 2026-10-25
- UpdateChargesSeeder moved in from the base seeders, same code.

## [1.6.17] - 2026-10-25
- The two core-wallet seeders (CoreWalletsSeeder, CoreWalletTableSeeder) moved in from the base seeders, same code, namespace Modules\Wallet\Database\Seeders.

## [1.6.16] - 2026-10-26
- More readers of the user's picture (nullsafe chains) ask the avatar place (App\Support\Avatar::of).
- The coin picture (setting coin_image) is the wallet's: its file field is in the Wallet tab of the settings page, the key is declared with the settings guard and a save mirrors the bytes to the paths the API reads (moved from the base's brand tab and settings controller; the stored value and key are unchanged).

## [1.6.15] - 2026-10-26
- The names of its permission rows (coin logs, core wallet transactions, user setting) answer in Arabic and English from its own language files; no code change.

## [1.6.14] - 2026-10-26
- Re-signed after the base batches were merged together (the moved views, tests and places of this release); no behaviour change of its own.

## [1.6.13] - 2026-10-26
- The texts only this feature uses live in its own language files (moved from the base language files, wording unchanged).
- Tests of this feature that failed on a base installed alone moved into the module (Modules/Wallet/Tests) and follow the code where it is now; no code change.

## [1.6.12] - 2026-10-25
- Tests of this feature that failed on a base installed alone moved into the module (Modules/Wallet/Tests) and follow the code where it is now; no code change.

## [1.6.11] - 2026-10-26
- Re-signed after the base batches were merged together (the moved views, tests and places of this release); no behaviour change of its own.

## [1.6.10] - 2026-10-25
- The payable balance of a user is registered as a UserPayload part under the base's own name.

## [1.6.9] - 2026-10-24
- Translation keys only this feature uses moved here from the base's resources/lang/<code>.json; same texts.

## [1.6.8] - 2026-10-24
- The delete rules of its screens (wallet transactions, user wallets, wallet fields, wallet log, wallet templates) and the monthly-diamond relation of a user are registered here (HandleActionRegistry, resolveRelationUsing) instead of being named by the base; same behaviour.

## [1.6.7] - 2026-10-23
- Classes of this feature that lived in the base's app/ moved here (same behaviour; references updated).

## [1.6.6] - 2026-10-23
- The former UsersWallet coin-log resource is `UserCoinLogItemResource` (was `UserCoinLogTransactionResource` in 1.6.0); same output.

## [1.6.5] - 2026-10-23
- Translation keys only this feature uses (some newly, as classes moved out of the base) moved here from the base's resources/lang/<code>.json; same texts.

## [1.6.4] - 2026-10-23
- Classes of this feature that lived in the base's app/ moved here (same behaviour; references updated).

## [1.6.3] - 2026-10-23
- Its replay wrappers load the replay helper from database/migrations/support/ by path (it ships with the migrations; a migration names no app code).

## [1.6.2] - 2026-10-23
- The translation keys only this feature's code uses moved from the base's resources/lang/<code>.json into this module's Resources/lang/<code>.json (same texts, every language): the translator reads them while the feature is enabled, and a base installed alone carries none of them.

## [1.6.1] - 2026-10-23
- Replays, on this feature's tables only, the base migrations of after its first create that touched those tables on a build with every module on (index fixes, user id widenings, double-to-decimal/bigint conversions, dead schema drops): a feature installed later on a base installed alone gets the same schema. A no-op on every server that already had the feature and on a build with every module on.

## [1.6.0] - 2026-10-23
- The app earned screen (`app-earned`), the wallet and exchange exports, `exchange-coins`, the withdrawal requests preview, the exchange API (`api/exchange/*`), the coin reports (`api/coin-reports`, `api/event-coin-reports`), the withdrawal aliases and the user profile's earnings transfer switch (`users/{id}/toggle-earnings-transfer`, now this feature's `EarningsTransferSwitchController`) are registered by this feature instead of the base route files; same uris, names, verbs and middleware (the full route table of a build with every module on is unchanged). A base without the feature has none of them. Several still name controllers in app/ or in the UsersWallet module (legacy rows).
- The coin ledger is this feature's (owner decision 2026-10-23: the wallet is not the base): the migrations of `user_coin_logs`, `charges`, `charge_winners`, `core_wallets`, `core_wallet_transactions`, `exchanges`, `exchange_logs`, `monthly_diamond_receives`, `usd_transfers`, `user_coupons`, `wallet_idempotency_keys`, `coin_log_dispatch_claims` and `increase_diamond_dispatch_claims` moved in from the base with the same names and bytes (`legacy_migrations`): a server that ran them does not run them again; a base installed alone has none of these tables and this feature creates them when it is installed. The cross-cutting base migrations that also touch them (index fixes, user id widening, decimal conversions, the core wallet name uniqueness) are replayed on such a base right after the creates (`BaseMigrationReplay`, a no-op everywhere else).
- The UsersWallet module (no feature.json) is merged into this feature: its classes are `Modules\Wallet\*` now (same sub-paths; its `UserCoinLogResource` is `UserCoinLogTransactionResource` beside this feature's own), its 24 migrations (`users_wallets`, `wallet_logs`, `user_withdrawals`, `user_diamond_logs`, `wallet_templates`, `wallet_fields` and the `all_user_logs` view) moved here with the same names and bytes, its routes (`api/wallets/*`, the withdrawal requests and wallet templates screens) are mounted by this provider with the same uris, names and middleware, and its feature calls (`wallet.available_by_user`, `wallet.recent_logs`) and the `User::userWallet` relation are registered here.
- The `exchange-coins` saver is this feature's own controller (`Modules\AgencyApp\Admin\Controllers\ExchangeCoinsController`), moved from the dissolved Public module's `UpgradeLevelController`: same uri, name, gate, minimum pair and answer.
- The permissions `charge-switch-users` and `earnings-transfer-switch-users` are declared by this feature (`panel_permissions`) instead of being seeded by the base; the earnings-transfer switch (`users/{id}/toggle-earnings-transfer`) is this feature's own controller (`EarningsTransferSwitchController`, `Routes/admin.php`) instead of a method of the base users screen; same uri, name, gate and answer.

## [1.5.2] - 2026-10-23
- The profile ledger tab (`wallet::profile.logs`) and the dashboard finance section's filter button are drawn with the panel kit (`x-panel.table`, `badge`, `field`, `empty`, `button`, `toolbar`): no inline style, no own colours, no copied markup. Same data, filters and pagination.

## [1.5.1] - 2026-10-23
- The panel's user profile (`admin/users/{id}`) no longer knows the wallet; the wallet draws its part itself: the dollar ledger as a profile tab (`ProfileTabs` key `wallet_logs`, `Admin/ProfileLogsTab`, view `wallet::profile.logs`, permission `browse-core-wallet-transactions`, same filters and pagination as before) and the dollar balance as a chip (`PanelSlots` place `profile.chip`, key `balance`).
- **Permission (a change, on purpose):** both are behind the wallet's own permission, `browse-core-wallet-transactions` (or `*`), not the profile's `browse-users`: an account that may browse users does not thereby read their money. The old tab and chip were drawn for anyone who opened the profile. For an account without it the chip's `visible()` is false, so the profile view never asks for the balance and no query is made on the wallet tables.
- The dashboard's wallet-logs table registers itself with the overview's loader (`window.dashboardOverviewInit`): the base's chart view no longer names `loadWalletLogs`.

## [1.5.0] - 2026-10-22
- Two more screens left the base for this module, same uris and permissions, menu rows shown only while the wallet is installed: `exchanges` (`Admin/Controllers/ExchangeController`, the coin/diamond exchange records; its generic delete is registered here in `HandleActionRegistry`) and `coin-reports` (`Admin/Controllers/CoinReportController`, view `wallet::admin.report.coins`; the games and lucky-gift tabs still come from the `coin_report.tab` slot). Admin and preview panels both.
- Declares the panel permissions of the screens it owns (legacy keys): `user-setting` (browse, create), `exchange`, `wallet-template`, `wallet-fields` (browse, create, edit, delete, show) and `user-coin-report` (browse; the games and lucky gifts keep asking for this slug by name). The base seeder no longer plants them; the `user-setting` write gate is registered by the wallet.
- The balance screen (`users-settings`) lost the switches box (it now opens on its title only).

## [1.4.1] - 2026-10-22
- The `transfer_salary` setting default (the earnings-transfer stop switch) is the agencies feature's, registered there; the wallet no longer registers it (one owner per key).

## [1.4.0] - 2026-10-22
- What the base still held that is the wallet's moved here and is gone from the base (owner 2026-10-22, no trace left):
  - **User balances screen** (`users-settings`, permission `user-setting`): `Admin/Controllers/UserSettingController` (the show page and the balance-correction form: every correction an atomic amount to move, with a reason and a ceiling) left the base for this module, same uri and permission; the menu row shows only while the wallet is installed.
  - **The earnings-transfer button** of the user lists (`ChargeSwitchAction`, `charge-switch-<screen>` permission): moved to `Admin/Actions`; the wallet registers it in `UserRowActions` (key `charge-switch`, screens `users` and `hosts`) and in `HandleActionRegistry`; the base drew it itself in two list screens and in `HandleActionPolicy`, all removed (`charge-switch` left `UserRowActions::BASE_KEYS`).
  - **Freeze the wallets of every user**: a Wallet tab on the main settings page (`settings.section`, key `wallet`, platform administrators only) with the switch; `POST admin/wallet-settings/freeze` (`Admin/Controllers/WalletSettingsController`) writes the `stop_charge` money kill-switch (same key, same fail-closed readers).
  - **Charge transfer settings page** (`charge-transfer-settings`): deleted whole (controller, view, two routes, ratchet lines, 13 texts in every language). It was a second editor of the five `charge_*_to_*` switches that Withdrawal Settings owns since 2026-08-19, and no menu row opened it.
- `finance.stat` cards take `unit`: `money` (default, "n $") or `count` (a bare number), so a feature can show a count (payment-gateway operations) without a second card style.
- Tests: `tests/Feature/Wallet/WalletBaseLeftoversMovedTest.php`.

## [1.3.1] - 2026-10-22
- `finance.stat` cards may carry `compute` (closure(Request, DashboardCardScope): int|float, keyed by `key`, default the id); `financeCards` answers it with the wallet's own numbers, so a feature adds a card without a route. The gift value card (`today_balance`, `gifts.sent_value`) left the wallet: the gifts feature registers its own.

## [1.3.0] - 2026-10-22
- The company-wallet and user-wallet screens left the base for this module (same uris, same permissions, same menu rows): `core-wallets` (the application wallet, with its transfer form `wallet-transfer/submit`), `core-wallet-transactions`, `user-wallets`, `wallet-transactions` (`Admin/Controllers/*`, registered in `slots.panel_screens`; the preview panel's `core-wallets` too). Their views (`wallet::admin.core_wallets.index`, `wallet::admin.grid.common.CoreWallet`) and the three wallet style partials (`wallet::panel.partials.wallet-{card,transfer-form,transfer-modal}-styles`) moved with them; the BD / country / region wallet pages include the partials with `@includeIf('wallet::...')`, so they still render when the wallet is off (without the shared styles).
- The menu rows of the four screens now show only while the wallet is installed (`BaseMenu::leaves`).
- Declares `browse-app-wallet` and `transfer-switch-app-wallet` (category Wallet) besides the coin-log and wallet-transaction permissions.
- Stays in the base on purpose: the `core_wallets` table and the `CoreWallet` model (the lucky box, lucky gifts, invitation and room target credit the company wallets with `CoreWallet::credit`; the wallet only shows and transfers them).
- Tests: the existing wallet and portal tests point at the new paths.

## [1.2.0] - 2026-10-22
- The whole finance section of the dashboards' Overview is the wallet's now (the base draws nothing of it): the view moved from the base (`admin/dashboard/widgets/overview_tab`) to `Resources/views/dashboard/finance_section.blade.php` and is registered in the `dashboard.section` slot (key `finance`; on the platform's own dashboard it shows only to accounts holding `browse-reports`, as the endpoints always required).
- Its four data endpoints are cards of the wallet in the `dashboard.card` slot: `financeCards`, `financeTables` (payments, withdrawals, biggest payers), `financeChartIndex` (charge revenue) and `ajaxWalletLogs` (`Dashboard/FinanceCards`). They left `HomePortalTrait` / `AllStatisticController`; same URLs, same permissions (`browse-reports`, wallet log `browse-core-wallet-transactions`), same caches, same scope per portal (the owner with no country filter still counts every row).
- New slot `finance.stat` for the first row of cards: `{label, icon, uri, key?, order?, visible?}`; the wallet draws its own and the targets total / gift value only while `earnings.target_totals` / `gifts.sent_value` have an owner. Any feature adds a card with one `PanelSlots::register('finance.stat', ...)` and no change here.
- Declares its panel permissions (`browse-coin-logs`, `*-core-wallet-transactions`) in `panel_permissions` instead of the base seeder.
- Tests: `tests/Feature/Wallet/FinanceCardsSlotTest.php`.

## [1.1.1] - 2026-10-21
- Files of this module were changed by another feature's clean-r3 patch (a dashboard card, a port rename); re-signed. Behaviour is unchanged.
- The money cards of the dashboards (GET `dashboard/finance/cards`, action `financeCards`) are the wallet's now: registered from its provider in the base's `dashboard.card` slot (`Dashboard/FinanceCards`). Same four numbers, same 60 s cache, same `browse-reports` permission, same scope per portal (the owner counts a gift by its receiver, a region or a country by its sender). The charges and coin purchases are read here (base tables); the targets total and the gift value are asked of agencies and gifts through `earnings.target_totals` / `gifts.sent_value` and are 0 without them.
- Without the wallet the base draws no card, the URL answers 404 and no money table is read (a base-only server stopped querying them for the dashboard).
- Test: `tests/Feature/Wallet/FinanceCardsSlotTest.php`.

## [1.0.1] - 2026-10-21
Clean separation (owner 2026-10-21). Checked, nothing to remove in the feature itself: every file of `Modules/Wallet` has a caller, it reaches no other feature (only base classes: `UserCoinLog`, `UserCoinLogType`, `Common`), it owns no table (`data.tables` is empty), and the app side (`features/wallet`) imports only the base (`CoinRecords`, `AppFeatures`, `DioFactory`, `Routes`).
- Docs only: the add-on `wallet_silver` no longer lists the dead table `silver_histories` (dropped by the add-on, see its CHANGELOG 1.1.0).
- Test: with the feature off the route is 404 and the record button is not drawn (pinned by `CoinsLogEndpointTest` / `WalletInstallRemoveTest` and `test/features/wallet/wallet_coin_record_test.dart`); `DeadSilverHistoriesTableTest` also pins that `Modules/Wallet` and `Modules/WalletSilver` reach no other feature.

## [1.0.0] - 2026-10-20
First version as a feature (the coin record was part of the base before).
- Moved into the feature: `GET api/coins-log` (was `ChargeController@coinsLog`) and its row shape `UserCoinLogResource` (was `App\Http\Resources\Api\V1\UserCoinLogResource`). Same uri, middleware, 15 a page, same search, same row keys; only the signed-in user's own rows are read.
- Stays in the base on purpose (every coin-moving feature uses it): the balance `users.di`, the ledger `user_coin_logs` with its idempotency key, `CoinCredit`, `CoinDebit`, `CoinReclaim`, `AdminBalanceAdjustment`, `CoinBalance`. This change moves no balance code and writes no balance.
- App switch row `app_features.wallet`: created OPEN by a migration on a server that already has the module on, CLOSED by `feature:install`.
- Without the feature: the route is gone (404), the app draws no "record" button on the coin card; balance, recharge and spending are unchanged.
- Add-on `wallet_silver` (dormant, closed by default): the silver rates panel screen, see its own CHANGELOG.
- Not in this version: a ledger port that would let the base run without the balance code.
## The add-on wallet_dollars (retired in 1.15.0)
- Its last release as an add-on was 1.1.4; its history is in git (Modules/WalletDollars/CHANGELOG.md before 1.15.0).
