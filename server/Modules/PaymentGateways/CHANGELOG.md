# Changelog: payment_gateways

## [1.10.186] - 2026-11-30
- The type column of the charge values grid (`ChargeValueController::grid`) printed the raw English words `coin` and `silver coin` on the Arabic panel: both go through `__()` now, and `coin` and `to` (the date filter label of the coin log, `CoinLogController`) are added to `Resources/lang/ar.json` and `en.json` beside `silver coin`. Test: `ChargeValueTypeColumnIsArabicTest`.

## [1.10.185] - 2026-11-28
- `feature:install payment_gateways` on an empty server refused two of the feature's own migrations as destructive (`2026_11_16_300000` widens three columns with `->change(`, `2026_11_18_120000` drops the old unique index): both are listed in `slots.data.legacy_migrations` (no migration file changes). Test: `PaymentGatewaysInstallOnAnEmptyServerTest`.

## [1.10.184] - 2026-11-28
- Tracker 126 (Mariam, money P2): a paid order whose owner is gone (a charging agency deleted between the open order and the confirmed payment, or a deleted user) was answered 404 with the row left at status 0 and no reason, seen nowhere but `Log::critical`: the payer had paid and nobody could see the order. `PaymentTrait::webhookPayment` now writes `pending_reason = owner_missing` (`HeldOrderDelivery::REASON_OWNER_MISSING`) on that order after the callback rolled back; the answer, the 404 and the critical log are unchanged, and not one coin, ledger line or refund row is written. The "Held paid orders" screen (`HeldOrdersController`, `HeldOrderDelivery::heldQuery`) lists both reasons with a "why it is held" column and shows an agency owner as "Charging agency #id"; the staff refund the payer at the bank or press deliver (the same idempotent path: it moves coins only if the owner exists again, else the press answers failed and the row stays). An order with nothing to credit (0 coins) is not marked owner_missing (`PaymentNothingToCreditException`). Test: `PaidOrderOfMissingOwnerIsHeldTest`. A zero-coin order (a user's, or a live agency's refused by the seam) is not marked owner_missing: the owner is there (tests for both).

## [1.10.183] - 2026-11-28
- The held-order notice (`payment_gateways.held_order_delivered`, type `wallet_recharge`) is now `mandatory`: planted without it by 1.10.156, it made the whole type not mandatory (a type is mandatory only when every event of it is), so the user could switch the recharge confirmation off. The planter never rewrites a row that exists, so the upgrade task `MakeTheHeldOrderNoticeMandatory` sets that one row once (no other row or column). Tests: `HeldOrderTrailTest` (the manifest says it; the task flips the old row and touches no other).

## [1.10.182] - 2026-11-27
- Tracker 94 (Ashraf complaint): the transfer screen (`GET agencies/resolve?q=`, `AgencyResolveService`) finds a person by the special id he wears and by the one he changed away from while he still holds it, through the `searchByUid` scope. Two people for one typed number (a special id of one equal to the UID of the other) are both returned (`many`) with name and picture so the agent chooses. An ended special id, one never worn, and the internal id of a person still find nobody. Test: `AgencyResolveFindsSpecialIdTest`.

## [1.10.181] - 2026-11-27
- The week of the charging agency home (`AgencyActivityService::since`) starts on Sunday, explicitly (`startOfWeek(Sunday)`), as the week is fixed Sunday to Saturday in every app. No read of the retired week settings here. The chart of the week runs from the Sunday.

## [1.10.180] - 2026-11-26
- Tests only: `ChargeAgencyAccountSettlerTest::test_a_host_agency_is_not_this_features_balance` now checks that THIS feature settles and records nothing for a host agency (type 1); it no longer asserts the balance, because the agencies feature settles a host agency in the full app.

## [1.10.179] - 2026-11-26
- Tests only: `ApiInventoryTest` pins the 12 agency-app routes this feature already serves (agencies/activity, resolve, stats, topup/*, withdraw/*); `DecimalColumnsReachTheWireAsNumbersTest` no longer lists the two columns of `agency_earning_transfers` (the table left with the old salary withdrawal) and now reports every missing or non-decimal column at once.

## [1.10.178] - 2026-11-26
- The two registry gaps the base tests flagged: the notification type `wallet_recharge` (used by `payment_gateways.held_order_delivered`) now has its name and description in this feature's own `en.json` and `ar.json` (the type is right: the coins are credited to the wallet, the same type the wallet uses); the permission `payment_gateways.browse-refunds` is named "See the log of refunds taken by the bank" (and its Arabic text is in `ar.json`, where the Arabic panel looks it up).

## [1.10.177] - 2026-11-25
- Payment refunds (owner 2026-11-25, the rule he made for Google Play on 2026-11-21, for every gateway): a purchase a gateway or the bank took back after its coins were delivered (a refund, a chargeback, a dispute) is recorded once on ONE page, "Payment refunds" (`payment-refunds`, permission `payment_gateways.browse-refunds`), the admin is told (`payment_gateways.refund_recorded`), and NOTHING of the buyer's balance, ledger or order is touched; the admin decides. `Services/PaymentRefunds::record(gateway, reference, orderRef, methods, via, ...)` is the one writer; the table is `f_payment_gateways__refunds` (migration `2026_11_25_100000`), one row per gateway, reference and order (the same event sent again is the same row), with a `gateway` and an `event` column.
- The page, the table, the notification and the permission moved here from the Google Play add-on. Migration `2026_11_25_110000` copies the rows of `f_payment_google_play__refunds` (left as it is) into the new table as gateway `google_pay`, once each however often it runs, and gives `payment_gateways.browse-refunds` to every role that holds `payment_google_play.browse-refunds`.
- The refund row also records what the gateway really gave back (`refunded_usd`, in USD, when it says), so a partial refund does not look like a full one on the page.

## [1.10.176] - 2026-11-25
- FEATURE.md: charge_agency is a part of this feature (merged 2026-11-03), not an add-on; the cut line of the agent withdraw requests is complete; the developer sections are in order 1 to 4; the change log has the entries after 1.10.102. `MaintenanceExceptListTest` pins `api/payment-callback` (OPay) as exempt.

## [1.10.175] - 2026-11-23
- #380: charging a user or an agency shows the refusals the services throw on purpose and answers any other failure with the generic translated line (logged); deleting a payment method that requests point at throws PaymentMethodInUse.

## [1.10.174] - 2026-11-23
- Seven JSON keys of this feature's lang files had a second text in another feature (ModuleJsonKeyCollisionRatchetTest): Agency name, Total Coins, charge system, dollar, e_name, missing param, validate. Six were not read by this feature's code: they leave its ar.json and en.json (the other feature's text is the one shown). The one it reads, the dollar column of the charge report, now asks its own group key `paymentgateways::admin.dollar`.

## [1.10.173] - 2026-11-23
- Arabic texts (admin, api, api_responses, account, the app strings and the market listing): the Egyptian colloquial is gone (held orders, confirm amount, the charge key conflict, the agency delete guards, the sending-to-self and full-balance refusals, the market page), spelling and grammar fixed (a typo in a wrong-case coin word, an agent word for a country list, a missing hamza, double or edge spaces), "Move up/Move down" are "نقل للأعلى / نقل للأسفل" like CP, and "receive money" is no longer "withdraw money". No code change.
- App key `Date` leaves the feature's Arabic file: another feature (room mode date) holds the same key with another word, the importer takes the last one, so the agency wallet's date column showed the wrong word. The feature now has its own key `Request date` ("تاريخ الطلب"); the app reads it (agency_wallet_strings.dart requestDate).

## [1.10.172] - 2026-11-23
- Tego complaint (special, custom and store-bought numbers find nobody in the charging agent's search). Diagnosis: both doors the agent's app uses (POST search-user-agency, GET charges?type=user) already ask the DisplayId port and the custom uid; the hole was the add-on's port, which left out permanent special ids (special_id 1.3.50). Test: ChargeAgentSearchFindsEveryNumberTest (timed store-bought, timed admin-given, permanent, custom uid; both doors). The small id of a person whose uid was changed to a custom one is not found by search-user-agency (the shown number is the key): unchanged.

## [1.10.170] - 2026-11-23
- App texts follow the one-text rule (AppKeyOneValueRatchetTest): Agency, Commission, Commission {percent}%, History, Move down, Move up and You will receive in ar.json take the text the other features already give the key. Texts only, no code change.

## [1.10.169] - 2026-11-22
- Youssef P1 (privacy): `POST charge_history` with no `type`, `type=zzz` or `type[]` returned the host_agency charges of every user to anybody logged in: `ChargeHistory::getChargeUserHistory` applied the person filter only for received or sent. Any other type now returns no rows (the same service serves `charge_co_for_usersHistory` and `charge_dollar_for_OwnerHistory`), and `charge-agent-history` (ChargeAgentLookupsController) refuses a type other than sent or received with 422 (it listed every agency's charges). Tests: ChargeReadDoorsAreSafeTest (a user with no charges, another user's charge in the table, 0 rows).
- Array query values answered 500 (cast to string): `AgencyActivityController` `period`, `type`, `status` (an array is the default), and `search-user-agency` `id[]` (`ChargeRepoService::userAgencySearch`, both branches; an array id is no id). Tests for all three.
- Tests added for the 1.10.168 work: a wrong `page` is really page 1 (current_page 1 and 10 rows, and page 2 is honoured), and a valid `by_date` filters (today finds the row, 2099 finds none).

## [1.10.168] - 2026-11-22
- Youssef follow-ups of 1.10.167. (1) `GET charges` (ChargeAgentsController): `page[]=x`, `page=abc`, `page=1e99` reached `FilterChargeService::__construct(int $currentPage)` and answered 500 (TypeError) on all five types; the page is now a whole number from 1 (`filter_var` with min_range 1), anything else is page 1. (2) `charge_history` and `user-charge-coins` (ChargeHistory::getChargeUserHistory): `by_date[]=x` was put in a LIKE string (Array to string conversion, 500); a `by_date` that is not a string is read as no date. (3) The `q[]` test covers the bd and dash types too. Tests: ChargeTypeMustBeAStringTest.

## [1.10.167] - 2026-11-22
- Youssef P3 follow-ups of 1.10.166. (1) The controller guard of `charge_from_agency_to_another` (type is a string, user or agency) has its own test: the service is a mock that must not be called, so removing the guard in the controller no longer hides behind the service guard. (2) `GET charges?type[]=x` (ChargeAgentsController / FilterChargeService::result) used the array as a key and answered 500 (TypeError); a non-string type now answers 400 `Invalid type`, like an unknown string, and a `q[]=` search key that is not a string is read as no key. The other readers of `type` in the feature were read again (history, lookups, payment coins, charge doors): all compare strictly or already refuse a non-string. Tests: ChargeTypeMustBeAStringTest.

## [1.10.166] - 2026-11-21
- Youssef P1: `charge_from_agency_to_another` (POST agencies/charge-agency) tested `$request->type == "user"` loosely and ran a loose `switch` in `ChargeRepoService::chargeAgencyToAnother`; JSON `true` (also 1, "1") passed the pre-check as a user, so only the agent-to-user switch was read, and the switch took its first case, agency: an agency moved coins to another agency past a closed `charge_agent_to_agent`. The type is now a string, user or agency exactly, judged first (422 `Type Not Found`), compared with `===` in the controller, and the service refuses anything else before it opens a transaction (the switch runs on strict comparisons). `CoinController::paymentCoin` refuses an array or an unknown type with 422 (user, shipping, shipping_agency; none still means user). The other `type` readers of the feature were read: the admin charge actions already validate theirs strictly, the history and lookup readers only filter.
- Tests (ChargeTypeMustBeAStringTest): JSON true, 1, "1", an array and an unknown string move no coin and answer 422 with the switch closed; the service itself refuses a loose type; no type goes to the user branch of ChargeDollarForOwner and to the agency branch of chargeTo (told apart by which branch method runs).

## [1.10.165] - 2026-11-21
- Fix (Youssef P3): `type[]=` (an array) or a value other than user/agency on `charge_dollar_for_owner` (`ChargeDollarForOwner`) and `charge_to` (`chargeTo`) used the array as a key and answered 500; both now answer 422 (`Type Not Found`). No type still means the old default (user / agency). Same shape checked on the other `type` readers of the feature (history, lookups, payment coins, charge agents): they compare with ===/== or isset, never use the value as a key, so they are untouched. Test: ChargeTypeMustBeAStringTest.

## [1.10.164] - 2026-11-21
- Owner rule 2026-11-21, a wallet spends its own balance only (he tried it on Tego as a charge agent: "I charge from the charge agency"). The charge agent who sends coins to himself from his agency spends the agency coins: the app no longer turns his dollars as a host into coins on the agency screen (that is the host wallet, inside his agency page). The server already took a transfer of the agency to its own owner (charge-agency, type user); the app texts of the dollars form are removed from i18n/app/ar.json (Dollars to coins, Your dollars, You will get about, The conversion price is not set, Converting to your own wallet is closed, the personal-balance banner, Your dollars after the transfer). `Amount in dollars` stays: the BD screens use it.
- The old door of the charge agent (POST agencies/charge_co_for_users, `ChargeRepoService::sendMoney`, kept for the apps in the stores) is now the same execution as the transfer of the agency to a person (`processUserCharge`): it cut the agent personal coins (users.coin_balance, a TRANSFER_OUT line), now it cuts the agency coins under the agency row lock. The same guards: stop_charge and charge_agent_to_user (it checked neither), the frozen or inactive agency. Sending to himself is allowed (it was refused: the cut and the credit landed on one row, which is no longer so). The commission and the charge level are those of a sale of the agency (agency_sale, ChargeTotal) instead of a transfer of held coins (coin_transfer, no level). The charge row names the agency as the payer (charger_id = the agency id; it named the user, so the activity of the agency whose id equals that user id counted it) and the one who pressed (action_user_id, which the old sent history reads; set on the agency transfer to a person too). The request and the answer keep their shape (`coins` is the agent own coins, `usd` his dollars). Rows written before keep charger_id = the user id: not changed here.
- Tests: ChargeAgentSpendsOnlyAgencyCoinsTest (both doors: to himself the agency is cut, his host dollars and own coins are not; commission and level as anyone; the same switches refuse both; the old door cannot spend more than the agency holds), ChargeAgentSendRaceTest (two real processes: one send through on coins for one, two that fit both land with one row each, never below zero). The tests that pinned the personal cut follow.
- Mariam P2: the host agency wallet (`ChargeDollarForOwner_to_users` / `_to_agency`, POST agencies/charge_dollar_for_owner) read none of the admin's switches of a transfer of dollars to coins, so a switch the admin closed did not close it. It now refuses like every other wallet (chargeToUser, chargeToAgency, the BD's), with the same 403 words: to himself `charge_user_to_self`, to a user `charge_user_to_user`, to a charge agency `charge_user_to_agent`. Her tests are in the module: HostAgencyWalletOwnerAndSwitchesTest (only the owner spends it, the three switches; question 3 now pins that SELF-priced coins cannot leave through the charging agent's send, which spends the charge agency's coins) and HostAgencyWalletRaceTest (two real processes on one wallet). FrozenAgencyLocksOnlyItsOwnerTest sets the USER price its host transfer needs.
- The admin charge of a user (UsersChargeAction) asks the amount typed again above one billion coins (`CONFIRM_ABOVE`, the rule AdminChargeTakesCoinCountOnlyTest holds); it followed the wallet's own correction threshold, raised to 1e12 in wallet 1.24.1, and took 1,000,000,001 coins in one press.
- Youssef Y1/Y3 in ChargeAgentSpendsOnlyAgencyCoinsTest, both doors: a stranger naming an agency in the body, and the owner of an empty agency naming a rich one, spend nothing.
- One confirmation figure for every admin charge of this feature (salim): `Support\AdminChargeConfirm::CONFIRM_ABOVE` = one billion coins, read by the user charge (UsersChargeAction), the charge agency charge (ChargeAction2) and the owner's top-up of an agency (ShippingAgencyCoinsEngine::ownerAdjustAgency), and by the help line of both forms. ChargeAction2 and the engine followed the wallet's own correction threshold (1e12 since wallet 1.24.1). Test: AdminChargeConfirmThresholdTest (each door: 1e9 goes through, 1e9 + 1 asks the amount again and goes through with it).

## [1.10.163] - 2026-11-21
- The in-app and Stripe tiles of the charge reports (ChargeReportController::tiles) sum no store test purchase (`coin_logs.is_test`): the row is listed, it is no sale. PurchasesAnswer probes the column (code deployed before its migration ran keeps the finance cards up). Test: ChargeReportTilesFollowTheGridTest::test_a_store_test_purchase_is_in_no_payment_tile.

## [1.10.162] - 2026-11-21
- `makePayment(..., testPurchase: true)`: a store purchase that took no money (a Google Play license test the admin allows) is delivered as UserCoinLogType::TEST_PURCHASE (wallet 1.25.6: not a recharge, a free mint), its order row says `is_test` = 1 and `paid_usd` = 0, and neither ChargeTotal nor the invitation commission runs; a test never takes over a held paid order. `coin_logs.is_test` (migration 2026_11_21_200000, default 0). The purchases of the finance cards (PurchasesAnswer) leave test purchases out.

## [1.10.161] - 2026-11-21
- Fix: the "Coin packages" button of the recharge centre (and the add-package link of "Complete the data") opened a 404. The packages screen is `coins/{paymentGatwayId}` (the gateway is in the path), while the links were built with a query (`coins?paymentGatwayId=`, `coins/create?paymentGatwayId=`) and the package switch sent its change to `coins/{id}`. All of them are built in one place now (`GatewayActivation::packagesUrl` / `addPackageUrl` / `packageUrl`) and `CoinController` reads the gateway from the route. HTTP tests open every link and answer 200.
- "Complete the data" is an ordered list of what is still missing, each step with its own link: 1) the access keys, 2) the settings (both on the edit form of the row), 3) an open coin package (the new package form when the gateway has none, the list when its packages are all switched off). The button goes to the first open step. Test per missing step of each gateway.
- App texts (`Resources/i18n/app/ar.json`): the Charge tab of the agency operations log (what the agency bought from the gateways, read from the wallet's `coin-reports?class=shipping`, which stays where it is for the old apps) adds "Charging", "No purchases yet" and its hint, "Ref" (the wallet's Arabic); "Recharge record" is removed (nothing used it). The record icon of the buy-balance screen opens it through this feature's own app place `charge_agency.purchase_history` (the bill history it used to open is gone from the app).
- Owner 2026-11-21: the Google Pay gateway is shown as **Google Pay** (it was "Google Play") in every language of the panel and its reports. The gateway's seeder rows are now `google_pay_package_name` and `google_pay_service_account`; migration `2026_11_21_120000` removes the two settings rows of the old middle server (`google_pay_payment_url`, `google_pay_node_server_name`) after logging what they held (never the key). A ratchet test fails if the middle server's settings, config keys or url come back into the gateways' code.

## [1.10.160] - 2026-11-21
- Tests only (no code change): `AgencyRequestDecisionHandleTest` calls `handle()` of the four decision buttons directly, the way `_handle_action_` posts to them without passing `authorize()`. A country account holding the permission, and a staff account holding only the other kind's permission, are answered `you dont have permission` and the service's `decide` is never called; the panel's own staff with the permission reaches `decide` once with the request and the admin who pressed. Mutants killed: the verdict check disabled (`if (false)`), panelOwnsType removed, the permission check removed.

## [1.10.159] - 2026-11-21
- Tests only (no code change): `AgencyRequestDecisionGuardTest` pins who may press the four decision buttons of the charging agencies' requests (`AgencyRequestDecision::mayDecide` and the model check of each action). The holder of the permission of that kind of request, or `*`, is accepted; no permission, the other kind's permission, an unrelated one, or nobody is refused; a country, region, sub, agency or BD account, an empty or null type is refused even holding the permission and `*`; a button on the other kind of request is refused. Mutants killed: panelOwnsType removed, permission check removed, `*` removed, own permission ignored, the model check removed from each of the four actions.

## [1.10.158] - 2026-11-21
- Tests only (no code change): `HeldOrderCommitAbortedTest` pins how a delivery tells an aborted commit from a throw after the commit. With real committed rows, a commit the server aborts is a failure that moved nothing (a `failed` row only); an ok row of the press with the order still unpaid, a paid order with another press's ok row, a row of the press's id that is not an ok row, and a paid order with no ok row are none of them a delivery.

## [1.10.157] - 2026-11-21
- Held orders: a throw after the commit of the delivery (an unguarded callback or listener of the commit) is still a delivery: the press's own ok row and a paid order are read from outside the transaction, and then the answer is delivered and the buyer is told; no false `failed`/`exception` row beside the `ok` row. Before the commit nothing changes (rollback, `failed` row).
- Tests: the throw after the commit; the `not_delivered` path; the notice goes to the buyer's id (not the order's) and not at all for a shipping agency order; a real-process race test of the order row lock (`HeldOrderRaceTest`, four presses, the losers answer already-released).

## [1.10.156] - 2026-11-21
- Held orders: every press of "Deliver" now leaves a permanent row in the feature's own table `f_payment_gateways__held_order_log` (migration `2026_11_21_100000`, declared in `data.tables`): `coin_log_id`, `admin_id`, `coins`, `result` (`ok` / `already_released` / `failed`), `reason` (`not_held`, `no_order`, `buyer_at_ceiling`, `not_delivered`, `exception`) and `created_at`. The row is written in the same transaction and under the same row lock as the credit, so a credit and its row stand or fall together; a press that throws leaves its `failed` row after the rollback (best effort). A buyer still at the ceiling is `failed` / `buyer_at_ceiling`. The one-line `Log::info` stays as a second record. No foreign key: the trail outlives the order.
- The buyer is now told when a held order is delivered (`payment_gateways.held_order_delivered`, push and in-app, ar and en, declared in `slots.notification_types`): the order was held because the balance was at the maximum and has now been delivered. Sent after the commit, only for a buyer who is a user, so a failed push never undoes the credit.
- Rollback: `php artisan migrate:rollback --path=Modules/PaymentGateways/Database/Migrations/2026_11_21_100000_create_the_held_order_log_table.php` drops the log table (the trail is lost; no coins are touched).

## [1.10.155] - 2026-11-20
- The coin picture in the agent requests list is escaped before it goes into the `<img src='...'>` attribute (the address is now the admin's uploaded picture, not a fixed `asset()`); test: an address holding a quote cannot close the attribute.
- Tests: the generic delete refuses the three money approval records (top-up, withdraw, agent earnings withdrawal) even to an employee holding the delete slug of the screen that lists them; `LinkRowAction` runs only for `history-switch-charge-to-user` and only on a user row.

## [1.10.154] - 2026-11-20
- The link line of the users grid (charge reports) is listed in the panel's allow list (`LinkRowAction`, for the holder of `history-switch-charge-to-user`).
- The three approval records of money (`AgencyTopupRequest`, `AgencyWithdrawRequest`, `AgentEarningWithdrawalRequest`) are named in the allow list as deleted by platform administrators only (what an unlisted model already was).
- Owner 11-19 (the coin is one picture): the charging screens (package list, charge list, reports, the agent requests) draw the coin through the wallet's `wallet.coin_image_url` (`GridCells::coinIcon()`) instead of the shipped `images/coin.png|jpg`, so the picture the admin sets shows on them; no path of the coin is left in this feature. Test: `ChargeScreensDrawTheAdminCoinPictureTest`.

## [1.10.153] - 2026-11-19
- Tests only, plus one rule: a RIFF file that is not WEBP is refused as a receipt whatever its name; the products list and the price after the discount keep the exact digits of a price above the float range; the same Idempotency-Key with another receipt is a duplicate reply; every receipt type has its own test.
- The package form of the admin takes a price that is a number and not below zero (`numeric|min:0`): a price of -5 was shown with a negative price after the discount.

## [1.10.152] - 2026-11-19
- Tests only: two approvals of two different top-up requests of the same agency at once cannot pass the 9e15 balance ceiling (a real two-process test holds the first after it read the balance; the agency row lock was already in `decide`).
- The same `Idempotency-Key` pressed twice at once answers the first request again (the second press checks the key again once it holds the agency lock) instead of a unique-key 500.
- The receipt is checked by its first bytes (PNG, JPEG, WEBP), not only by its extension.
- The price of a package reaches the request and the quote as the DECIMAL string (`Coin::usdExact`), with no float on the way to `bcadd`.
- `EarningsTransfer::blocked` given null, an array or a scalar answers blocked (it was a TypeError).

## [1.10.151] - 2026-11-18
- The verdict notice to the agent is sent by the registry: four events of this feature (`payment_gateways.agency_topup_approved/rejected`, `agency_withdraw_approved/rejected`, type `agency_wallet` with its translated name and description) through `Notifier::sendSafely`, not by hand.
- The permissions `agency-topup-approve` and `agency-withdraw-approve` have their Arabic text; the two request screens check their declared permission by its key.

## [1.10.150] - 2026-11-18
- The `charge-reports` line of the user list asks the panel user's permission only when there is a panel user (a call with none, from a scan or a console, answered by a fatal on null); with none it is not shown.

## [1.10.149] - 2026-11-18
- A `users.earnings_transfer_enabled` that is NULL is not a block (it reads as 0, the way the BD grid draws it); only 1 blocks. Production: 30 BDs with NULL were refused as suspended after the upgrade. A row that does not carry the column at all is still blocked. Tests: `ChargeBlockedWithoutTheColumnTest`.
- The conversion rates link of the charges settings opens `wallet-settings?tab=convert` (the wallet moved the tab).
- Tests: the transfer door refuses the agent's own agency (HTTP) and writes nothing.

## [1.10.148] - 2026-11-18
- The verdict on a top-up or withdraw request is moved by ONE statement, `UPDATE ... SET status = ... WHERE id = ? AND status = 'pending'`, and the coins or the hold move only when exactly one row moved (in the same transaction, with the row lock kept). A second press, even one holding a model read before the first, is refused with nothing written. Tests: two stale presses on one request credit once and write one ledger row; an approval and a rejection at once settle the hold once.

## [1.10.147] - 2026-11-18
- Tests only: one withdraw request (and its quote) cannot pass the 9e15 ceiling, and exactly the ceiling is allowed (`AgencyWithdrawFlowTest`).

## [1.10.146] - 2026-11-18
- The Arabic plural forms of the wallet home have the zero form (`{0} ...`): zero transfers was drawn as the raw `[11,*]` template.

## [1.10.145] - 2026-11-18
- For the wallet screens: a top-up request names its method and gives the receipt URL; a resolved person carries the UID the agent typed; a withdraw method carries `min_coins` / `max_coins` (the dollar limits at the coin price N: the minimum rounds up, the maximum down).

## [1.10.144] - 2026-11-18
- `agencies/stats` also answers `series`: the coins transferred in each slice of the period (day: 4 slices of 6 hours, week: 7 days from the Monday, month: 10 slices), one grouped query, for the small chart of the home. The title of the wallet screen has its own key (`Shipping agency wallet`, Arabic in `Resources/i18n/app/ar.json`).

## [1.10.142] - 2026-11-18
- The Arabic of the words of the agency wallet screens of the app (`Resources/i18n/app/ar.json`, 105 keys: top-up, withdraw, transfer, history, home). `agencies/withdraw/overview` also answers `balance` (the coins of the agency: what a transfer can spend; `available` is that less what is held).

## [1.10.140] - 2026-11-18
- Tests only: `AgencyTopupReceiptDiskTest` declares its web disk (a disk that serves a URL) in the config, which is what `Common::webDisk()` reads.

## [1.10.139] - 2026-11-18
- Fix: the top-up receipt was read from the `public` disk by name, but the signed upload writes it to `Common::webDisk()` (the default disk when it serves a URL): on a server whose files are elsewhere every receipt was refused. The service and the requests screen use `Common::webDisk()` (`AgencyTopupService::receiptUrl`). `AgencyTopupReceiptDiskTest` pins the read, the refusal of a file that is only on `public`, and the URL.
- Tests: `PackOpenRuleEverywhereTest` pins the one rule for a pack on sale in `coins/list` and in the count that closes a gateway (two mutants of the buyCoins fix had survived: no test asked these two places).

## [1.10.138] - 2026-11-18
- Tests only: the activity query-count test stamps its rows so a page holds 10 top-ups and 10 transfers in both reads (a page of only top-ups reads no names).

## [1.10.137] - 2026-11-18
- Tests only: the activity query-count test compares two reads whose page is full (25 and 75 rows of each kind), so the shape is the same.

## [1.10.136] - 2026-11-18
- The panel refuses to OPEN (closed to open) a gateway of a charging agency that is not a manual transfer; one that is already open stays editable. `GatewayActivationNeedsSecretsTest` pins both; the activity query-count test warms the first request before it compares.

## [1.10.135] - 2026-11-18
- Fix: only ONE manual transfer could exist for the charging agencies: `payment_coins` was unique on (type, package_type), so a second bank collided (1062) when the admin added it. `2026_11_18_120000` makes the key (type, package_type, title). `manual_transfer` is a gateway type of the install (`GatewaySecrets::GATEWAY_TYPES`: its `is_manual_transfer_active` switch is not writable by anyone else).
- Tests: the resolve tests set the UID the way the repo does; the query-count test compares 3 rows with 15 (no fixed budget); `OffersAndPurchaseCallsTest` pins the closed door (a package of a charging agency is refused by `buyCoins` whatever the agency state).

## [1.10.134] - 2026-11-18
- A charging agency tops its balance up by a manual transfer the admin approves, and takes its balance out through methods set in the agency settings (owner 2026-11-18). No coin arrives by itself: `buyCoins` refuses a package of a charging agency and the panel opens only a `manual_transfer` row for it.
- Top-up: `agencies/topup/*` (methods, packages with the admin discount and the price after it, a request with a required receipt, its state); the approval adds the coins once, under the lock of the request and the agency, past the 9e15 ceiling nothing is written, and the ledger row is written in the same transaction.
- Withdraw: `agencies/withdraw/*` (overview, methods with their own commission and minimum, quote = coins / N, request, state); the coins are held in `pending_coins` by `ShippingAgencyCoinsEngine`, the admin takes or gives back the hold once. No dependence on the withdrawal add-on: `ShippingAgencyWithdrawerKind` is gone and the requests it kept are copied here (`2026_11_18_110000`, nothing touched in the old table).
- The home of the agency: `agencies/resolve` (a UID, an agency number, or the agent himself; a person by UID only), `agencies/stats` (day / week / month), `agencies/activity` (all movements with filters, by cursor).
- Panel: requests screens for top-ups and withdrawals with approve / reject (reason required), the withdraw methods screen, the pending limit (`agency_topup_max_pending`, 5) in the charge settings; two permissions `payment_gateways.agency-topup-approve` / `agency-withdraw-approve`; the agent is told the verdict.

## [1.10.133] - 2026-11-18
- The migration inventory (`Database/migrations.inventory.json`) lists `2026_11_17_100000_coin_logs_carry_pending_reason` and `2026_11_17_110000_super_admin_delivers_held_orders_permission`, which the 1.10.131 batch left out; `MigrationInventoryIsCleanTest` was red on them. No code change.

## [1.10.132] - 2026-11-18
- Fix: a pack with no status (`coins.status` NULL, every pack on a client that never touched the switch) was listed but refused at the tap with "un supported payment gateway". One rule now, `Coin::scopeOpen()` / `isOpen()` (NULL = on sale, only 0 is off), used by the list, the gateway rows, the gateway activation and `CoinService::buyCoins`. `PackStatusAndClosedStartRoutesTest` pins list and purchase on NULL, 1 and 0.
- Fix: a charge agency owner who is also a BD is no longer refused (407 "You are BD") on `charge_co_for_users` and the two owner dollar charges; the roles are independent (owner decision 11-14, 11-18). `ChargeAgencyOwnerWhoIsAlsoBdTest`.

## [1.10.131] - 2026-11-17
- Fix: every PaymentGateways panel screen was a 404 on a server since 1.10.129. The held orders screen declared a `models` entry naming the Wallet's `CoinLog`, and `PanelScreensRegistrar` refuses the WHOLE feature for one class outside its own module, so `/admin/trxs`, `/admin/charge_values`, `/admin/coin-logs-reports` and `/admin/held-orders` all lost their routes. The entry is removed (the button's model rule is in the `HandleActionRegistry`, where it was already). `PaymentGatewaysScreensAreRegisteredTest` composes the real manifest and opens the screens as the super admin.

## [1.10.130] - 2026-11-17
- `PaymentTrait::makePayment` takes `deferHold`: a caller that holds a transaction it rolls back when the credit is refused (OPay, CashFree, through `CreditsPaidOrders::creditPaidOrder`) gets the hold written by `flushDeferredHold()` AFTER its rollback, so a paid order refused for the balance ceiling is no longer lost with it.
- No hold for `google_pay` (`NEVER_HELD_METHODS`): the purchase stays refused (422, not acknowledged) and Google Play refunds the buyer by itself; no pending row, no staff notice.
- `HeldOrderDelivery` hands the gateway's callback path the key it looks the order up by: the `trx` for PayPal, the row's `id` for every other gateway (a PayPal order was never delivered, and a row whose trx equalled a held row's id could be delivered in its place).
- New app string `order_held_balance_full` (en / ar) for a buyer whose paid order is held.

## [1.10.129] - 2026-11-17
- New panel screen `held-orders` ("Held paid orders", Charging menu): the paid orders kept pending with `pending_reason = balance_ceiling` (1.10.128), index only. Its row button "Deliver the held order" (`Admin/Actions/DeliverHeldOrderAction`, registered in the HandleActionRegistry, confirm dialog) runs `Services/HeldOrderDelivery`: the row is locked and judged again under the lock, then the gateway's own `webhookPayment` path delivers it (one idempotent credit key per order). Delivered: the order is marked paid. The balance still full: the order stays held and the admin reads why. Two presses at once add the coins once (the second finds the order no longer held). The press carries no amount: the order's own coins and buyer are the only ones that can move, and an order pending for any other reason is never delivered.
- New permission `payment_gateways.deliver-held-orders` (translated name in `en` / `ar` and `ar.json`), planted by migration `2026_11_17_110000` for the super admin role only; the screen, the menu entry and the button all ask for it.

## [1.10.128] - 2026-11-17
- A gateway payment whose coins would take the buyer's balance past the largest one (`BalanceCeilingExceeded`, 9e15) no longer vanishes: `PaymentTrait::makePayment` (a receipt: Google Play, OPay, CashFree) keeps the paid order as a pending `coin_logs` row (status 0) with `pending_reason = balance_ceiling` and answers "not credited" (the app leaves the purchase open and sends it again); `webhookPayment` (a gateway callback) leaves its order pending with the same reason and answers `failed`. The next delivery of the same reference delivers it once the balance has space (the held row is taken over, never duplicated; another buyer or another gateway cannot take it). The staff get the panel bell `payment_gateways.payment_held_balance_ceiling` once, the first time. Migration `2026_11_17_100000` adds `coin_logs.pending_reason`.
- A charge agent who sends coins to a user whose balance is full (`processUserCharge`, `charge()`) reads the translated refusal `receiver_balance_full` (`Exceptions/ReceiverBalanceFull`) instead of the generic failure; the whole charge rolls back, so the agency's stock is not cut.
- The word "room" is out of this feature's comments and test notes (the repo org name inside issue references): 39 mentions down to 26 (`OpenFeaturesNameNoRoomTest`, ceiling 32, not raised).
- `Resources/lang/ar.json` carries the English text of the permission `payment_gateways.add-coins-charge-agency` (the role screen translates the text), the gap `FeatureOwnsItsNotificationsAndPermissionsTest` found.

## [1.10.127] - 2026-11-17
- The app string `Name, image, countries and payment methods` (kept by 1.10.123 for the old charge agency screen) is out of `Resources/i18n/app/ar.json`: the new screen (the agent's own payment methods, no country) says `Name, image and payment methods`. Merged together with the screen, so the app coverage gate stays green.

## [1.10.126] - 2026-11-17
- App strings of the charge agency screen (`Resources/i18n/app/ar.json`): the five strings of the countries and the panel payment methods the screen no longer has are removed (Available countries, Available payments, Select country, no Countries now, Choose available payment methods), and the new ones of the agent's own payment methods are added (the name and picture that are missing, the load that failed, move up / down).
- A charge or a deduction of a USER above the shared ceiling (`AdminBalanceAdjustment::MAX_COINS`) by a staff member who is not the super admin tells the super admin by the panel bell `payment_gateways.user_coins_big_charge` (`Support/UserCoinsAudit`, the twin of `AgencyCoinsAudit`; Salim's decision on the review of Adam). Declared in `notification_types` with its two texts.
- The amount typed again (`confirm_amount`) is judged against the shared ceiling `AdminBalanceAdjustment::MAX_COINS` (it is the Wallet's: the owner sets it, 1e12 by salim's decision), never a number written here: the help line of both forms shows the constant (`:max`), and the tests ask the constant for the first amount that needs the confirmation.

## [1.10.125] - 2026-11-17
- Tests only: the tests that press the agency charge button speak the rule of 1.10.114 and 1.10.117: the staff account of `ChargeAgencyAddCoinsPanelTest` holds `payment_gateways.add-coins-charge-agency` (the sale permission `add-switch-coin-recharge` no longer opens the direct charge), and the presses of `AgencyCoinsWritersTest` and `AdminChargesAnAgencyWithoutRegionsTest` send the one `admin_note` (a deduction needs 10 characters) instead of the retired `reason_en` / `reason_ar`. `ChargeScreensAreTheKitTest` reads the real action script of the user charge (it also sets the charge key of 1.10.109). They failed with the default server statuses (and on any statuses): the first never charged, the second never deducted.

## [1.10.124] - 2026-11-17
- Migration inventory: the migrations this module brought in batch 5 are recorded in `Database/migrations.inventory.json` (no code change).

## [1.10.123] - 2026-11-17
- The Arabic of the app string `Name, image, countries and payment methods` is back in `Resources/i18n/app/ar.json`: the old charge agency screen (`charge_agency_screen.dart`) still uses it until the new screen (agent payment methods, no country) is merged, and the app coverage gate failed on it. The new screen removes the key again.

## [1.10.119] - 2026-11-16
- Every place that tells the commission port about a charge now names where the coins came from (admin charge, earnings conversion, agency sale, coin / dollar transfer), and a payment through a gateway (`PaymentTrait`: the receipt claim and the webhook credit) now reports itself as `gateway` after the payment has committed, guarded like the other post-commit steps: a failure there is logged and never undoes a payment. No balance, ledger or charge row changes. Made by the invitation owner (heba) for the owner's 11-16 rule (commission on real money only).
## [1.10.118] - 2026-11-16
- Owner rule 2026-11-16, big numbers (9e15; a buyer who sets $1 = 50,000,000 coins reaches 100 billion at once): `agent_earning_withdrawal_requests.coins` and `.usd` and `users.sub_charger_coins` are BIGINT (migration 2026_11_16_300000; the rows are copied first into `f_payment_gateways__big_numbers_backup_20261116`; the offset stays signed and nullable). The charge-agency transfer ceiling `ChargeRepoService::MAX_AGENCY_TRANSFER` is 9e15 (it was the 32-bit range, a technical limit, not a product rule) and the two whole-number checks take 16 digits. The admin charge of an agency (`ChargeAction2`) and of a user (`UsersChargeAction`) takes 16 digits up to 9e15 (`ABSOLUTE_MAX_COINS`); above one billion the press carries the amount typed again (`confirm_amount`, the rule every balance correction has). The coin exchange calculator of the settings page counts in BigInt (the products passed 2^53).
- Review of 1.10.116 (mariam, P3): `search-agent` no longer filters by `country_id` / `payment_id` (an agent sells to anybody); each card of the page carries `payment_methods`, read once for the whole page through the `paymentMethods` relation (no query per card), and no longer `countries` / `payment_getaway`. A huge id in `POST|DELETE agencies/payment-methods/{id}` is a 404 (the route takes 1 to 18 digits), not a 500. A picture is removed from the disk it was uploaded to (`Common::webDisk()`).

## [1.10.117] - 2026-11-16
- Review of 1.10.114 (mariam): the migration of `payment_gateways.add-coins-charge-agency` grants it to the super admin role (`administrator`) ONLY; a staff role, a bd, a country assistant or the shipping super admin that holds `add-switch-coin-recharge` no longer receives it (an admin gives it by hand). Permission types are copied without the region and country ones. The add-coins column of the charge agencies grid is not drawn at all for an account without the capability (the report link keeps its own permission). Tests: the live guards (admin area scope, frozen agency) and the engine itself with the regions port answering false.

## [1.10.116] - 2026-11-16
- Owner 2026-11-16: a charging agent has his OWN payment methods: a free name (his text, not a translation) and a picture he uploads, in the order he sets (table `f_payment_gateways__charge_agency_payment_methods`, migration 2026_11_16_200000; at most 20). `GET|POST agencies/payment-methods`, `POST agencies/payment-methods/{id}`, `DELETE agencies/payment-methods/{id}`, `POST agencies/payment-methods/reorder`: the agency is the one the signed-in user owns, never read from the request, and a method id that is not his answers 404. The picture goes through the normal upload check (jpeg/png/webp, 3 MB). The agency card carries `payment_methods` for the owner and for a user who buys from him.
- The agency has no countries any more: the card and `update-info` no longer carry `countries`, and `update-info` no longer syncs the panel list of payment gateways (`payments`); the old rows stay untouched. The agents list keeps the optional `country_id` filter a user may send.

## [1.10.115] - 2026-11-16
- Owner 2026-11-16: the "Charge reports" link leaves the charge column of the users grid (UsersChargeAction::html draws the charge button only) and is a line of the three-dots menu, registered in UserRowActions (`charge-reports`, order 30, users screen) and shown by `history-switch-charge-to-user` in its `$when`. The charge column is now drawn for `add-switch-charge-to-user` only. Needs `AppAdminActionsinkrowaction` of the users grid card (ayman/users-grid-1116).

## [1.10.114] - 2026-11-16
- Owner 2026-11-16: **the platform admin charges a charge agency directly** (add coins and deduct), beside the chain (admin -> region -> country -> agency), which stays as it is. The R2 refusal of 1.10.56 (`DirectAgencyCharge`, the port `regions.direct_agency_charge_allowed`) is gone from the engine and from ChargeAction2; the port is not asked any more.
- A capability of its own, `payment_gateways.add-coins-charge-agency` (panel name translated, default position admin; migration 2026_11_16_100000 grants it to the roles that hold add-switch-coin-recharge except region/country position roles). ChargeAction2 and its button need it (or `*`) AND an account of the platform panel; the sale of a country keeps add-switch-coin-recharge.
- The charge is the same `charges` row as before (charger_type dash, the admin id, name, IP, agent, balance after) plus the optional admin note (255); a deduction needs a reason of 10 characters in it, as the user deduction does.

## [1.10.113] - 2026-11-15
- Owner 11-15: **no reason for a CHARGE.** The admin charge (`UsersChargeAction`) no longer asks for a reason above 10,000 (any amount up to the ceiling goes through). A DEDUCTION (`charge_type = decrement`) from the same form still needs a reason (owner 11-14): the admin note, 10 characters at least, refused with "A reason is required for a coin correction." before anything is written (a test with 2,000,000 coins and no note, a short note, a non-text note) and its two fields "reason en" / "reason ar" are ONE optional field, "Admin note" (`admin_note`, cut at 255), kept on the `charges` row and its invoice row and shown to panel users only (charge reports); the models hide it from JSON and no API controller or resource names it. `charge_invoices.reason_en` / `reason_ar` become `admin_note` (migration `2026_11_15_100000_charge_invoices_carry_one_admin_note`: the Arabic one, the English one when empty, copied then dropped; a second run does nothing). The labels "reason en" / "reason ar" are gone from the language files; "Admin note" / "ملاحظة الإدارة" are in.
- The ceiling stays one billion coins (owner): over it the operator reads "The most you can charge is 1,000,000,000 coins." (ar: "أقصى مبلغ للشحن 1,000,000,000 كوينز."). Walid's patch (FOR-PaymentGateways-admin-charge-1115) is applied, with one correction from the review: the amount may be typed with Arabic-Indic or Persian digits and with a thousands separator (, ، ٬ or a space) ONLY between groups of exactly three digits (`^[1-9]d{0,2}([,،٬ ]d{3})+$`, or no separator at all); "1,5", "12,34", "1,2345", " 5 " or "5
" used to lose their separator and be charged as 15, 1234 or 5, and are now refused with the digits-only line; a non-number says digits only; the form has no `integer` rule of the library (it refused 999,999,999 before handle() ran). The patch's recharge-medal test is left out (the medal is Walid's, from the ledger).
- The two migrations (`charge_invoices` here, `charges` in wallet) drop columns that hold data, so they are declared in `slots.data.legacy_migrations` of both features (as Achievement and agencies do): `feature:upgrade` no longer stops at them on a running server, which would have left the code writing `admin_note` into a column that was never added. Test: `AdminChargeNoteTest::test_the_two_migrations_are_declared...` (the installer's `destructive()` answers `[]` for both, and refuses them once the declaration is taken out). The privacy test now builds the real app answers (`RecevingReportResource`, `ChargeResourceforAgencyCharge`) on a charge with a note.
- ShippingAgencyCoinsEngine and the charge report controller write and read `admin_note`. Tests: `AdminChargeNoteTest` (999999 with no note, a billion goes and the next is refused with the limit, the note is saved on the charge and the invoice and cut at 255, the note is in no model JSON or API file), `AdminNoteMigrationTest` (old shape put back, data merged, second run nothing), `AdminChargeAmountInputTest` (walid); `AdminChargeTakesCoinCountOnlyTest` now says a big charge needs no reason. The same note rides on the coin ledger line (`reason`); no app-facing controller or resource reads that table and the user coin-history resources do not carry it (test in `AdminChargeNoteTest`). Files of other features touched for the one schema change: wallet 1.22.60 (charges column, models, report), admin_positions 1.9.11 and agencies 1.7.70 (their writers).

## [1.10.112] - 2026-11-15
- The charge doors no longer call the recharge medals by name (ChargeRepoService x2, ChargeController x2, PaymentTrait x1): the recharge medals now count every recharge from the wallet's CoinsRecharged event (admin charge included, owner decision 2026-11-15), so the progress counts once per recharge, and the direct gateway delivery (makePayment), which never called the medals, counts too. No other change. Tests: RechargeMedals ChargeAchievementProgressTest (every kind once, a replayed key not twice, no door counts by itself)

## [1.10.111] - 2026-11-14
- Tests only: the agency coins writers fixture no longer lists LuckyBox BoxService (it has no raw coins write left). Version note: 1.10.110 is signed in the same merge.

## [1.10.110] - 2026-11-14
- Tests only (merge into int/final-srv): the agency coins writers fixture keeps the charge agency settler with its reason and no longer lists the lucky fair-luck sync command (gone with the old lucky engine). Version note: 1.10.109 was signed on fady/admin-charge-ledger-1114 over a tree that still had that command.

## [1.10.109] - 2026-11-14
- The admin charge key (`charge_key`) is one press, judged by the ledger. UsersChargeAction no longer answers Success on a bare exists() of the key: the same key for another amount or direction used to return Success and move nothing (+50 then +9000 under one key left 150 with the operator told it was done; the same for a deduction). The key now goes to CoinCredit/CoinDebit, whose replay (LedgerKey::replayOf) throws IdempotencyKeyConflict when the type or the amount differs, and the operator reads an error (paymentgateways::admin.charge_key_conflict, en and ar) with nothing moved; the same key for the same movement is still a repeat that writes no second charges row, charge total or recharge commission, and a repeat of a deduction that emptied the balance is a repeat, not an insufficient balance. The charge form carries a hidden `charge_key` field filled with a new key every time the modal opens (actionScript), so a double click on one open form is one charge. Tests: AdminChargeKeyIsOnePressTest (different amount, other direction, deduction repeat, the form field and its per-opening key, two presses one charge), AdminChargeRaceWritesOneLedgerLineTest gains two real-process races on one key (increase, deduction): one ledger line, one charges row, one charge_invoices row. Merge order: this branch must merge AFTER walid/app-profit-page-1114 (the drop of CoreWallet): AgencyCoinsWritersRatchetTest is red on this branch alone because CoreWallet still exists, and the ratchet is not changed here

## [1.10.108] - 2026-11-14
- The admin charge and the user-to-user send write the coin ledger (f_wallet__coin_ledger), which was the single source of truth they bypassed: UsersChargeAction moved users.coin_balance with its own raw UPDATE and wrote only the legacy user_coin_logs line, and ChargeRepoService::sendMoney cut the sender with decrement() and a separate logByType. An increase now goes through CoinCredit::credit (admin_charge, class mint_paid, the admin and the reason on the line); a decrease through CoinDebit::charge (admin_adjustment, class burn_adjust, the admin and the reason), which never takes the balance below zero (a short balance is the refusal the operator already saw). The send is one CoinDebit (transfer_out, class transfer) in the same transaction as the receiver CoinCredit. The old raw statements, settleCoins() and the separate legacy log calls are removed: the wrappers write the legacy line once. The charge form accepts an optional `charge_key` (A-Z a-z 0-9 : _ . | -, up to 191): the same key again for the same user moves nothing and writes no second charges row; a malformed key is refused before anything moves. The two agency coins ratchet fixtures name the agency-deletion writer by its present file (AgencyApp renamed AgencyDeletion.php to AgencySettler.php: same one write, same reason, no growth). Tests: AdminChargeAndSendMoneyWriteTheCoinLedgerTest, AdminChargeRaceWritesOneLedgerLineTest (two real processes); the wallet ratchet NoCoinWriteOutsideLedgerTest loses the two files (8 to 6)

## [1.10.107] - 2026-11-14
- The agency coins ratchet lists the two reviewed writers of an agency deletion, each with its reason: AgencyDeletion.php (1) and ChargeAgencyAccountSettler.php (1) zero agencies.coins after wallet.record_forfeit books the coins as the app profit (owner decision 2026-11-13). Exact counts, nothing more. The agency-files ratchet lists the same two. Test: AgencyCoinsWritersRatchetTest

## [1.10.106] - 2026-11-14
- The agency coins writers ratchet no longer names the wallet's core wallet: CoreWallet.php (an allowed engine) and CoreWalletsController.php (3 writes in the baseline) go with the removal of core_wallets (owner decision 2026-11-14). Nothing is admitted in their place: a new coins writer in any file still fails the ratchet. The two Replay migrations 2026_09_28_100000/100100 name core_wallet only in a comment (a filename), so they run on an install without the table. Test: AgencyCoinsWritersRatchetTest

## [1.10.105] - 2026-11-14
- The merge of the two branches that both took 1.10.100 onward (the charge-agency settler line 1.10.103 and the delete-observer line 1.10.104) in one version; no code of its own.

## [1.10.104] - 2026-11-14
- Known limit, open issue: the round of a charge agency's give-up is FIXED at 1 (the key is forfeit:agency:<id>:1:payment_gateways:charge_agency_<id>_coins; an agency has no delete counter like a user's forfeit_round). So the same agency in the same round is the same line: coins put back on a deleted agency and deleted again would meet the first line's key and be zeroed with no line of their own (the second 900 would vanish). Nothing restores a charge agency today; the day a restore is added it must take a NEW round first (and the settler read it), before it can hold coins again. The test that put 900 back and deleted again, and asserted one line, is replaced: it now deletes a deleted agency (nothing held) and asserts the one line; the restore case is not tested as if it were right

## [1.10.103] - 2026-11-14
- The test of the gateway switches no longer takes its list from the constant it judges: the seven types (strip, paypal, cash_free, opay, codapay, nowpayments, google_pay) are written out in AddTargetCannotWriteGatewayKeysTest, a second test pins GatewaySecrets::GATEWAY_TYPES to that list and to the types the registry and the payment_coins rows of the install really have. Removing a type from the constant, or emptying it, now fails both

## [1.10.102] - 2026-11-14
- Deleting the charge agency MODEL settles its coins: ShippingAgency::deleting() runs the base port AccountForfeiters for the agency (the settler of 1.10.100 was registered but nothing asked it, so ShippingAgency::delete() left coins = 900 and no ledger line). The delete itself is one transaction with the settling (ShippingAgency::delete(), which forceDelete() goes through too): a refusal (a withdrawal not yet decided, the wallet absent or failing) is thrown from the event and the agency stays, with its coins and no line. Deleting the same agency again writes no second line. A query that deletes rows without loading the model (ShippingAgency::query()->delete(), a raw DELETE) fires no model event and is not covered. Tests: ChargeAgencyDeleteSettlesItsCoinsTest (on the wallet's real ledger)

## [1.10.101] - 2026-11-14
- A gateway's activation switch (`is_<type>_active`) is owned by the gateways' own writer whether its add-on is installed or not: the settings guard (GatewaySettingsRule::ownsKey) was built from the INSTALLED gateways that hold secrets, so on an install where PayPal (or Google Play, which has no secret) was closed the agency settings editor (POST /admin/targe-percentage, permission edit-agency-settings alone) could write `is_paypal_active`. The list of gateway types is now GatewaySecrets::GATEWAY_TYPES (plus whatever the registry holds). The back button of a user's charge history leads to the charge-to-user grid (/admin/user-charges), not to /admin/reset-balance. Tests: AddTargetCannotWriteGatewayKeysTest (every switch, no add-on needed), ChargeReportExportRefusedTest (the user report serves its export), ChargeScreensAreTheKitTest (the back button); the three medal tests of PortalScopeGapsRoundTwoTest are removed with the feature (retired 2026-11-11)

## [1.10.100] - 2026-11-14
- A deleted charge agency gives its coins to the app (owner decision 2026-11-13: what a deleted account held becomes the app's profit and is recorded). The feature declares `account_settlers: ["user", "agency"]` and registers a settler on the base port AccountForfeiters (Support/ChargeAgencyAccountSettler). For a charge agency (agencies.type = 2) it locks the row, zeroes agencies.coins and pending_coins, and records the coins through the wallet call wallet.record_forfeit (required) on the account of the AGENCY itself (ledger account_kind `agency`, account_ref = the agency id, no user given: the call ignores the user in an agency settling), reason account_deleted_charge_agency_<id>_coins, key ForfeitCall::key(<agency id>, payment_gateways, charge_agency_<id>_coins, null, agency) = forfeit:agency:<id>:1:payment_gateways:charge_agency_<id>_coins. The same delete twice writes one line. An agency with coins and no owner is recorded the same way now (the line no longer needs an owner account; the refusal key agency_has_coins_without_owner is removed). The wallet absent or failing refuses the delete and leaves the balance as it was. A host agency (type 1) is not touched: its gold is the agencies feature's
- The settler also refuses two deletes (owner decisions 2026-11-13): a user who owns a live charge agency (subject `user`: "delete the charge agency first or move it") so no agency is left without an owner, and the panel's delete of a charge agency that has coins held for a withdrawal request not yet decided (the message names the amount). Tests: ChargeAgencyAccountSettlerTest (the wallet's call as a stand-in), ChargeAgencySettlerRealLedgerTest (the wallet's real ledger)

## [1.10.99] - 2026-11-13
- UserChargeReportController answers chargeReportAllowsExport() = true: the export is offered by the user charge report only. The shared ChargeReportTrait (wallet) reads it and refuses the export by default, so the country and region charge reports go back to refusing it (#464).

## [1.10.98] - 2026-11-13
- The migration 2026_11_13_150000 (the follow-up that gives back closed gateway rows): it gives back ANY gateway id that is missing, from the JSON backup of the retired gateways, even one that the admin deleted from the panel after 2026-11-03 (the backup is read as it was written then), and it gives it back CLOSED (status 0) whatever its status was. The type of a pack's lost gateway read from coin_logs.method turns `card` into `strip` (StripeController writes `card`; the gateway row's type is `strip`) and counts card and strip together. The restored packs keep their own status (1) but are not offered: the packs list (CoinRepository::allCoins) and the gateways list (PaymentCoinRepository::index) both take only gateways with status 1, so a pack of a closed gateway is not shown and not bought. The tests make the backups folder first (a clean checkout has none). Tests: KeepOldGatewaysTest

## [1.10.97] - 2026-11-13
- The migration 2026_09_02_000000 (utd_fawry and utd_paymob) closes the two rows (status 0) and keeps their settings instead of deleting them. It is edited, not followed up, on purpose: it kept no backup, so a server that already ran the old version has nothing to give back, and the edit protects only the servers that have not run it yet (the real Meow upgrade, the customers). Test: KeepOldGatewaysTest

## [1.10.96] - 2026-11-13
- A payment gateway row on a running server is never deleted (owner decision 2026-11-13: keep everything on Meow). The seeder PaymentGatewaysSeeder closed-and-kept (status 0) the rows outside the add-ons' list instead of deleting them (it deleted fawry on Meow, id 1, with two packs and 38 coin_logs rows pointing at it). Because 2026_11_03_100000 (it removed the retired gateways, with a JSON backup) already ran on servers it is not edited: the migration 2026_11_13_150000_keep_the_retired_payment_gateways_closed puts back the rows of that backup that are missing (gateways closed, their packs and settings) and gives a pack whose gateway row is gone its row back with the same id, closed, of the type its coin_logs name. Run twice it changes nothing; down() removes nothing. Tests: KeepOldGatewaysTest

## [1.10.95] - 2026-11-13
- The uid rename of the ledger of the country -> agency chain runs from this feature: `shipping_admin_transactions` belongs to the gateways since 1.10.x, but its `operation_uuid` -> `operation_key` rename (and its unique index) was only replayed by the agencies' wrapper, whose table scope no longer includes it, so a server that held the table under the old name (Meow Live) kept `operation_uuid` and `2026_11_03_150000_shipping_admin_transactions_key_belongs_to_its_actor` died on `Unknown column 'operation_key'` (bd install, upgrade rehearsal 6). Two wrappers, `2026_10_28_000001_payment_gateways_replays_rename_uuid_to_uid_everywhere` and `2026_10_28_000003_payment_gateways_replays_repair_null_defaults_after_the_uid_rename`, replay the base migrations from this feature's own `Database/Replays` (the same two copies the agencies, wallet and gifts carry); a server that already has the new names changes nothing. Tested: a ledger with `operation_uuid` and a value gets `operation_key`, the value and the renamed index, and the key migration then goes through.

## [1.10.94] - 2026-11-13
- The charges settings page keeps the rates link on the Wallet settings, Conversion tab with a test that loads /admin/charges-settings and reads the href (ChargesSettingsLinksTheConversionRatesTest); the hint of the minimum field says "in the Wallet settings" (it said the Withdrawal Settings page, which is gone) and the unused key "please set the conversion rate in Withdrawal Settings" is removed (ar and en)

## [1.10.93] - 2026-11-13
- The feature runs without the removed salary withdrawal feature: the charges settings page links the dollar-to-coin rates to the Wallet settings, Conversion tab (it linked to the withdrawal-settings page, which is gone and would answer 404; the wording and the link label are translated, ar and en), the null relation salaryRequests of ShippingAgency is dropped (nobody calls it), and the tests that imported or required the removed feature are out: SalaryTransactionPaginationOrderTest is deleted (its subject is deleted code), the removed controller leaves the list of PaginationOrderRegressionGuardTest, and the withdraw-types / withdrawal-settings parts of WithdrawalsSectionRenameTest are deleted with the pages they test. Tests of the feature pass with SalaryWithdrawal absent

## [1.10.92] - 2026-11-13
- A charge agency's owner who is frozen is refused in the API's own shape: the four screens (a host sending dollars to a charge agency, a charging agent sending coins, an agency owner charging from the agency earnings to a user or to an agency) answer apiResponse with code 403 and the message of this feature (paymentgateways::api_responses.frozen_agency_by_admin, ar and en), instead of an exception thrown before the screen's own try that the general handler turned into the answer. The message is this feature's own text now (it was read from the agencies feature's lang file, and showed as its raw key where that feature is closed). ShippingAgencyHelper::ownerIsFrozen() is the yes/no; assertOwnerNotFrozen() keeps throwing for any other caller
- A frozen agency wallet is refused the same way: chargeDollarForOwner (an agency owner charging from the agency earnings, to a user or to a charge agency) and sendMoney throw AgencyWalletFrozenRefused, which the charge screens answer with apiResponse code 403 and the message paymentgateways::api_responses.frozen_agency (it was a bare exception answered with a generic failure code)
- Decision kept in a test: a frozen host agency locks its owner's role as an agency owner (the agency wallet, chargeDollarForOwner), not the owner as a user or host: he goes on with his own personal earnings (chargeToUser answers 201), as does the manager seat (requestManger) and a charge agency's owner spending his own earnings. Tests: FrozenAgencyLocksOnlyItsOwnerTest

## [1.10.91] - 2026-11-13
- A frozen agency locks its owner only (owner decision 2026-11-13). The guard of the charging screens (ShippingAgencyHelper::assertOwnerNotFrozen: a host sending dollars to a charge agency, a charging agent sending coins, an agency owner charging from the agency earnings) read every agency of any type and also the agency of the person himself (users.agency_id), so a plain host or user in a frozen host agency could not charge or send. It now refuses only the owner of a frozen CHARGE agency (type 2, not deleted; the manager seat mirrors the owner): a host or a user whose agency is a frozen host agency, a member of a frozen charge agency, and the owner of a frozen host agency (judged by chargeDollarForOwner where he acts for it) go on. Tests: FrozenAgencyLocksOnlyItsOwnerTest

## [1.10.90] - 2026-11-13
- The class Support/WithdrawWindow (the days of the month a dollar balance could be sent) is removed: nothing reads it any more (the charge routes stopped in 1.10.82, the BD's wallet in its own feature). The days belong to the withdrawal only. Tests: WithdrawWindowIsGoneTest

## [1.10.89] - 2026-11-13
- The refusal to delete a payment method that withdrawal requests point at looks at the host's request table too (earning_withdrawal_requests, and salary_requests under its old name), not only the charging agents' one: their payment_gateway_id foreign keys cascade on delete as well. Each table is asked only when it exists and has the column. Tests: PaymentGatewayWithRequestsIsNotDeletedTest

## [1.10.88] - 2026-11-13
- A quote of a transfer of dollars to a charge agency: ChargeRepoService::agencyQuote($usd) answers {coins, usd, cost_usd} from the same computation the transfer uses (the whole coins, and the dollars really cut for them, rounded up to the cent of the coins, which can be a cent off the figure typed), and the FeatureCall charge_agency.quote gives it to the BD's wallet without it naming this feature's class. Nothing is written. Tests: AgencyQuoteIsTheCostTest

## [1.10.87] - 2026-11-13
- A payment method (payment_gateways row) that a charging agent's withdrawal request points at is refused a delete, with a clear translated message (the panel's delete and the generic delete both): the foreign key of agent_earning_withdrawal_requests.payment_gateway_id cascades on delete, so the database used to remove the pending requests past their own refusal and leave the amount held on the agency. A method nothing points at is deleted as before. The foreign key is not changed (the table goes with the old withdrawal). Tests: PaymentGatewayWithRequestsIsNotDeletedTest

## [1.10.86] - 2026-11-13
- The generic delete of a charging agent's withdrawal request says why it refuses ("Pending requests are not deleted: they move to the new withdrawal.", in ar and en) instead of answering "Delete succeeded" over a row that stays: the entity refuses with that message (the panel shows it after "Delete failed"). Tests: AgentRequestPanelIsReadOnlyTest; the expected coins of OwnerSelfChargeRateTest are computed from the coin price N (a test change only)

## [1.10.85] - 2026-11-13
- The generic delete action of the panel (POST _handle_action_ with the Delete action) no longer removes a charging agent's withdrawal request: the model is taken off the delete permissions the feature registers (ChargingAgentsServiceProvider::registerHandleActions), and the entity refuses a delete (a platform admin too, who is not asked for a permission), so the request and the hold on the agency cannot part. Tests: AgentRequestPanelIsReadOnlyTest

## [1.10.84] - 2026-11-13
- The migration 2026_11_12_300000 (the default of coin_logs.user_type is the class) names the buyer's class as plain text data (the constant USER_CLASS = 'App\Models\User') instead of importing the User class: a migration depends on no application code. The value written is the same string, the statements and the backup are unchanged; the migration inventory is rewritten for the new bytes (a server where it already ran does not run it again)

## [1.10.83] - 2026-11-13
- The panel lists of the charging agents' withdrawal requests (agent-earning-withdrawal-requests) and of their history (agent-requests-history) are read only: the resources keep index and show, an edit (PUT) or a delete or a create no longer reaches a request (before, a pending request could be edited or removed while the amount held on the agency stayed). Tests: AgentRequestPanelIsReadOnlyTest
- The charge settings page saves only the charging agent switch it is sent (charge_agent_to_user / charge_agent_to_agent): an empty post no longer closes both. The form always sends both, so what the admin presses is unchanged

## [1.10.82] - 2026-11-13
- Charging is open on any day of the month (owner decision 2026-11-13: the days belong to the withdrawal only). chargeTo (a dollar balance sent to a user, himself or an agency) and ChargeDollarForOwner (an agency owner from the agency earnings) no longer refuse outside the days of the withdrawal window. The switches charge_user_to_self / charge_user_to_user / charge_user_to_agent still shut only the kind they name
- API change: the answer of GET api/agencies/charge-rates no longer carries withdraw_window_open, withdraw_from_day and withdraw_to_day (the app does not read them; the days are the withdrawal's). The class Support/WithdrawWindow stays only until the BD wallet stops reading it (it is the BD feature's file to change); this feature no longer calls it
- The two switches of a charging agent's selling, charge_agent_to_user and charge_agent_to_agent (the keys ChargeController already reads, a missing row = on), are saved from the charge settings page of this feature (POST charges-settings/agent-switches, the settings permission) instead of the withdrawal add-on's screen that goes away. Same keys, no data to move; no price on that page (the prices are the wallet's). Tests: ChargeIgnoresWithdrawDaysTest

## [1.10.81] - 2026-11-13
- The old path of the charging agents' withdrawal requests is removed with the old salary-withdrawal system (owner decision 2026-11-13): the routes POST api/salary-transaction-agent/add-request and api/earning-withdrawal-agent/add-request, AcceptAgentRequestAction and RejectedAgentRequestAction (the panel list agent-earning-withdrawal-requests is read only now), AgentSalaryTransactionController (its three lookups the charging screens use, charge-country, search-agent and charge-agent-history, keep their uris and middleware in ChargeAgentLookupsController) and the copy of HasAgencyTransferBalance on ShippingAgency (nothing read it). The feature names nothing of SalaryWithdrawal any more. Tests: OldAgentSalaryPathIsGoneTest; the tests of the removed actions and route went with them

## [1.10.80] - 2026-11-13
- A host-agency owner charging coins from the agency earnings to HIMSELF (ChargeRepoService::chargeDollarForOwner, receiver = the actor) is priced by the SELF conversion percent; any other user stays USER (owner decision 2026-11-13: three prices, SELF / USER / AGENT). Charger type, the agency wallet log and the guards are unchanged. Tests: OwnerSelfChargeRateTest

## [1.10.79] - 2026-11-13
- Tests only for the coin ledger legs of a country sale: a failure of the second ledger leg in strict mode rolls the whole sale back (the country, the agency, the sale legs and the ledger are as before), and a duplicate operation key found at the sale leg (1062, a concurrent press) leaves no ledger leg and moves nothing. No code change
- A country account selling coins to a charge agency (ShippingAgencyCoinsEngine::sellToAgency) now writes the coin ledger: two legs of one transaction that sum to zero (country:<id> out with its balance after, the agency in), class transfer, reason country_sale, actor = the selling account, no rate or dollar value (a free-count chain), inside the sale transaction after the two locks. Before, countries.coins went down and agencies.coins up with only the two shipping_admin_transactions legs and nothing in the coin ledger

## [1.10.78] - 2026-11-12
- The charging agency row of the profile menu declares its icon (`payment_gateways.menu.charge_agency`, `slots.app_icons`): the admin can swap it from Settings > App icons; the picture bundled in the app stays the default (same file published as `app-icons/payment_gateways/charge_agency.webp`)

## [1.10.77] - 2026-11-12
- A conversion of dollars into coins for a USER names its receiver in the coin ledger (wallet.record_usd_to_coin gets the receiver user), as the wallet's usd-charge reason now requires: the coins of the transfer are added only to the user the conversion names. A charge agency receiver has no coin leg and no receiver

## [1.10.76] - 2026-11-12
- chargeFor refuses a payer that is not the person who presses for the kind user (anyone could cut the earnings of another by naming him) and refuses the kind agency (it has no caller); any other kind's payer id is worked out by the CALLER from the token on the server (documented). New tests: the coin ledger off (the coins are added once, one coin log line, the dollars cut), the payer that is not the actor, the agency kind

## [1.10.74] - 2026-11-12
- Tests only: two real processes sending ten dollars each from one dollar pot that holds fifteen (chargeFor): exactly one goes through, the pot is cut once, the other leaves nothing; and the price is read only after the row of the person who presses is locked. No code change

## [1.10.73] - 2026-11-12
- The dollars-to-coins transfer is ONE execution for every kind of payer with a dollar pot (ChargeRepoService::chargeFor / chargeToAgencyFor; chargeTo and chargeToAgency are the host's calls of it, unchanged in what they write and answer): a payer of another kind (the BD) is cut from its pot (DollarPots::cut, locked, inside the transaction, refused without writing when it holds less). Every conversion of dollars also writes the coin ledger: the dollars leg under usd_to_coin:<kind>:charge:<chargeId> and, for a user receiver, the coins against it through wallet.credit_coins (reason usd-charge, mint_dollar; the user's line stays app_charge). With the ledger off the coins go the way they always went

## [1.10.72] - 2026-11-12
- Tests only: the host's dollars-to-coins transfer (to himself, to another user, to a charge agency) is pinned to the letter (the earnings and wallet cut, the coins, the charge row with its price, the coin log, the wallet lines), the net under the move of this path onto the dollar pots. No code change

## [1.10.69] - 2026-11-12
- R5 review: the charge agency picker of a REGION account (and its assistant) is cut too, by the countries of its region from the same account scope (area_ids); before it showed the agencies of every country. Tests: region A does not see an agency in a country of region B, an assistant of a region sees his manager's region, a region with no country sees none; the test seeds the countries it needs and skips only when the regions feature is not installed

## [1.10.68] - 2026-11-12
- Security (R5, IDOR): the charge agency picker of a country account or of its assistant is cut by the territory of the account scope (AdminRecordScope::accountScope()['area_ids']: the manager's country for an assistant), not by the country_id of the signed-in row. An assistant whose manager was deleted had the country his own row still says; he now has no territory (zero agencies), and one whose manager moved sees the new country

## [1.10.67] - 2026-11-12
- The module's migration inventory (`Database/migrations.inventory.json`) names the two migrations of the L3c-ext chain (2026_11_12_200000_charge_agencies_are_the_platform_admins_only and 2026_11_12_300000_charges_carry_the_conversion_percent): written by `tools/migrations/inventory.php --write` at integration. No behaviour changed.

## [1.10.66] - 2026-11-12
- Review of L3c-ext (guards): chargeToAgency returns the dollars it really cut (cost: what the floored coins are worth) with the price, and the notice to the agency owner carries that figure (it said the typed dollars: 0.50 when 0.34 was cut at 3 coins a dollar). Tests now hold the guards of ChargeRepoService: the agency cut is the cost not the typed dollars, the agency price is read after the sender row is locked, a transfer that buys no whole coin is refused in words and cuts nothing, oneself is priced at the self percent and another user at the user percent, a destination with no percent keeps its words, and the notice amount
- R2 review notes: NOTE for operators: the migration 2026_11_12_200000 removes the create / edit / switch grants of a charge agency from every role whose type (or base slug) is region, sub_region, country or sub_country, so a PLATFORM employee who was given a role of one of those types loses those grants too; the removed links are kept in payment_gateways_removed_agency_grants_1112 (holder, holder id, permission id) and can be given back by hand. No code change: the migration test now asserts the backup holds exactly the removed (holder, holder id, permission id) links, and a test for the real answer of the regions feature (no port registered by the test) is skipped until the regions branch (515f8dc739) is merged, then it must pass
- L3c-ext review notes: a dollars-to-coins transfer (user to self, to a user, to a charge agency) is priced INSIDE the transaction, after the sender row is locked, from the dollars alone (the coins a caller computed are no longer passed: chargeTo(from, to, usd) and chargeToAgency(from, agency, usd) return the price); the dollars are whole cents and the same figure is priced, tested against the balance, cut, written on the row and sent in the notice (it used to be priced on two decimals and cut on the full float); the transfer row carries the price it was made at, charges.rate_n = N and the new nullable charges.convert_bp = the percent in basis points (migration 2026_11_12_300000, add-only, old rows keep NULL). Tests on the rounding edge: 1.01 at 33.33%, 0.99 at 90%, 12.34 at 33.33%, a third decimal
- R2: with the regions feature installed a charge agency is charged down the chain (admin -> region -> country -> agency): the engine refuses a direct charge or correction by the admin (port regions.direct_agency_charge_allowed, no answer allows it) and the panel action says so in words. Migration 2026_11_12_200000 removes the create / edit / switch grants of a charge agency from the roles and accounts of region, country and their assistants, keeping every removed link in payment_gateways_removed_agency_grants_1112. No balance or ledger touched
- L3c-ext: the dollar-to-coins charges (user to self, user to user, user to a charge agency, a host agency to a user and to an agency) are priced by the one coin price N times the conversion percent of the destination (the wallet ConvertRates), no longer by a withdrawal_rate_* setting; the screen quote (GET agencies/charge-rates) says the same figure; a destination with no percent has no price and the charge is refused (the host agency to user and the agency to agency paths used to fall back to 1 coin per dollar). Whole coins by floor(usd x N x percent)

## [1.10.65] - 2026-11-12
- Repair of `coin_logs.user_type`: its default was stored as `AppModelsUser` (the migration that gave it the default wrote the class with backslashes the schema builder does not escape, so MySQL read the backslash-M and backslash-U as M and U). The default becomes the class (escaped by the connection; a column with no default, as on a database built fresh, is left as it is) and the rows that took the broken value become the class. Their ids and the old value are copied first to `f_payment_gateways__coin_log_type_backup` (id 0 keeps the old default) and `down()` puts them back; nothing is dropped. The rows are found, copied and rewritten by primary-key batches of 5000 under a wait of 5 seconds for a metadata lock and for a row lock (both put back at the end; like 2026_10_29_000000 on the same table), nothing counts them, and the default is changed alone, which MySQL does without touching a row, BEFORE the rows (a purchase written while the batches run, as the Stripe one without a type, already takes the class).

## [1.10.64] - 2026-11-12
- The purchases a country or region account sees (`PurchasesAnswer`, scoped to its users) count a row with no buyer type as a user's: the column came after the first purchases (added nullable, all of them users') and a database built fresh has it nullable with no default, so such rows fell out of the scoped figures. An agency's row keeps its class and stays out.

## [1.10.63] - 2026-11-12
- L3c-ext: the dollar-to-coins charges (user to self, user to user, user to a charge agency, a host agency to a user and to an agency) are priced by the one coin price N times the conversion percent of the destination (the wallet ConvertRates), no longer by a withdrawal_rate_* setting; the screen quote (GET agencies/charge-rates) says the same figure; a destination with no percent has no price and the charge is refused (the host agency to user and the agency to agency paths used to fall back to 1 coin per dollar). Whole coins by floor(usd x N x percent)
- L3d-ext: the charge agency kind of the withdrawal add-on (ShippingAgencyWithdrawerKind) is priced by the one coin price N (it implements PricedByCoinRate): without the marker the add-on refused it as a coin kind with no price, so an agency could not withdraw. A rate row of the rules is ignored, a change of N is read at once, and an approval writes the coins and the dollars tied by one group in the coin ledger. Tests: the kind, the rate row, the ledger legs, and the race test is N-relative

## [1.10.62] - 2026-11-12
- The big-add notification adds up two running totals over the last hour instead of one: what one staff member added over ALL agencies, and what one agency was given by ALL staff. A count cut into small presses does not slip under 10,000 whether one person spreads it over many agencies or many people pile it on one agency; each total tells once when it crosses. Tests kill the four filters of the totals (staff, agency, additions only, the hour)

## [1.10.61] - 2026-11-12
- Signed again on the app commit that drops the unused transfer-success image. No behaviour changed

## [1.10.60] - 2026-11-12
- The big-add notification no longer slips under the threshold by splitting: what one staff member adds to one agency inside an hour is added up from the charges rows and the press that takes it across 10,000 tells the super admin (told once, not on every press after it). The migration of the audit columns is recorded in the migration inventory. Tests of ChargeAction2 from the side of who presses (alerts, the record scope, a png receipt)

## [1.10.59] - 2026-11-12
- The success page of a transfer is gone from the app (the transfer says it with a toast and goes back), so its three texts leave the Arabic file (Done, Transfer Amount, the money-transferred line). No behaviour changed on the server

## [1.10.58] - 2026-11-12
- The frozen-agency line of the charge agent home reads that transfers AND purchases are stopped (the app closes both doors; the server already refused the purchase with 422). No behaviour changed on the server

## [1.10.57] - 2026-11-11
- The app texts of the charge agent pages that the base already has (All, Try again, User, Yesterday) are no longer repeated in this feature's Arabic file, and the three that collided in meaning with the agencies feature are renamed (Charge agency, Charge agencies, Transfer balance). The panel notification of a big add reaches every staff member who switched the warning type on, not only the super admin (recorded in FEATURE.md)

## [1.10.56] - 2026-11-11
- The panel's add coins to a charge agency is audited by the code, not by a form field: the charges row keeps the balance after, the address and browser and the name of the admin (new columns, written by the engine in the same transaction; the ledger is never pruned, so it outlives the 90 days of the operation log). A deduction, or an addition above 10,000, by a staff member who is not the super admin sends the super admin an Agency balance changed notification. One move is held to 1,000,000,000 coins inside the engine (panelChargeAgency), whoever calls it, not only in the screen. No text field is asked

## [1.10.55] - 2026-11-11
- One more text for the agency data page of the app: Change photo, in Arabic. No behaviour changed

## [1.10.54] - 2026-11-11
- The charge agent's pages of the app get their texts in Arabic (Charge Agency home, transfer, operations log, buy balance). A frozen charge agency can no longer buy balance: POST coins/buyCoins answers 422 with the frozen message and leaves no order (it already could not sell or transfer). The panel's add-coins modal of an agency drops the two reason fields (a free-text entry the admin types is not a translation text) and the invoice field becomes an optional Receipt: a big count no longer needs a reason; the charge row still carries the admin who made it. Texts: Balance Transfer reads «تحويل رصيد»

## [1.10.53] - 2026-11-11
- The third step of How to charge? reads "The coins reach you after the payment is done" in Arabic as «تصلك الكوينز بعد إتمام الدفع» (more exact than the charge). No behaviour changed

## [1.10.52] - 2026-11-11
- Eight texts the app's charge agency profile draws are translated (About the agency, How to charge? with its three steps, Website, Phone number, Copy). No behaviour changed

## [1.10.51] - 2026-11-11
- Six routes nothing calls are removed with their controller methods, resources and texts (30 days of access log: 0 calls; the app has not called them for months): GET coins/user-report, GET coins/shipping-agency-report, POST user-charge-coinsII (its method stays, user-charge-coins calls it), GET users/charger_agency, POST agencies/charges-history, POST payment-gateway/select-payment-get-way. A test keeps each of them at 404. search/charges stays: the admin panel's charge filters call it. Three older routes (charge_co_for_users and its history, charge_dollar_for_OwnerHistory) and coins/list stay until the minimum app version is decided

## [1.10.50] - 2026-11-11
- A test keeps the seven gateway add-ons declaring their secret settings in feature.json (the secrets vault dry run lists none of them as undeclared). No behaviour changed

## [1.10.49] - 2026-11-10
- Panel kit: the charge row buttons (add coins, reports) are kit buttons that carry the row id in a data attribute (the action's own click script copies it into the modal form) instead of an inline onclick and a script printed with the row; the leftover date-picker re-start after the jump to a report is gone; the charge agencies and countries lists draw the agency and the flag with the kit; the charge status words (Increment, Decrement, Success, Failed) come from the translation; the two notices of a gateway card sit in one grid at full width with the standard gap; a new IsolatedText helper puts the English names of a right-to-left notice in their own isolated runs. No behaviour of a charge changed

## [1.10.48] - 2026-11-11
- Panel kit: the region charge report (receiver, type, creator, coins and dollars) draws its cells with the kit (person, badge, amount) instead of hand-written markup with inline style and flex wrappers; no export branch is left in the cells (the grid has no export). The same names, figures and links are shown

## [1.10.47] - 2026-11-11
- Panel kit: the charge reports (all tabs), the charge-to-user list, the charge agencies list, a user's charge history, the details list and a gateway's packages draw their cells with the kit (person, amount, badge, button, stack) instead of hand-written markup with inline style, AdminLTE labels and flex wrappers; the report page and the history tabs no longer wrap the kit in a laravel-admin Box. The same names, figures and links are shown. The figures of the history cells keep their formats
- 1.10.46 was a draft that was replaced by this release (it was never released)

## [1.10.45] - 2026-11-11
- Panel kit: the recharge centre's grid cells (what a gateway still lacks, the row actions, the gateway title) and the gateway edit form are drawn with the kit: the missing list is a kit notice (it wraps) with the complete button, the actions are kit buttons, the gateway switch is the kit switch row (same id), the form ends with the kit save bar (one Save button), GridCells::note is KitCell::badge, and the exchange calculator's minimum message wears the kit's field error class. No inline style is left in these cells. Texts, routes, permissions and what the screens do are unchanged
- (was 1.10.43, a version below the 1.10.44 already released with the withdrawal chain) The Stripe tab of the charge report opens again (it answered 500 to every admin): its dollar column was `coin.usd`, a relation registered at boot that the grid library cannot see, so the grid built a column named display with a closure as its label. The column now reads paid_usd (what the payment paid) from the row itself
- (was 1.10.39, a version the wallet merge had already used) Dead code removed (nothing in the server, the app or the tests calls them): ShippingAgencyRepository getActiveAgency, getAllActiveAgency, getByAdditionalInfoPaginate and getByIds (their twins in the host agencies repository were removed on 2026-09-05 for the same reason), and the relation ShippingAgency::receiveShippingAgencyCharges

## [1.10.44] - 2026-11-11
- The check for agencies.pending_coins remembers only a "yes": a long-running worker (queue, Octane) that booted before the migration counts the held coins as soon as the column exists, without a restart

## [1.10.42] - 2026-11-11
- Coins held for a withdrawal request (agencies.pending_coins) can no longer be spent by any other move of the agency: moveCoinsLocked counts coins minus the held part on the locked read. A refusal of a withdrawal request always succeeds (the hold goes down to 0 at most; an agency row that is gone or no longer a shipping agency just closes the request with no balance touched); an approval with nothing to pay from answers pot_gone or pot_short instead of a server error

## [1.10.40] - 2026-11-11
- The charge agency takes its gold coins out through the withdrawal add-on: a withdrawer kind `shipping_agency` (registered only while the add-on is installed). agencies.pending_coins holds the coins of requests not decided yet; ShippingAgencyCoinsEngine got the hold, release and take steps (the one writer of agencies.coins), a frozen agency does not spend its coins

## [1.10.39] - 2026-11-10
- The dollar wallet became part of the wallet (1.15.0): this feature requires `wallet@^1` instead of the retired add-on `wallet_dollars@^1`, and its code, tests and fixtures name the classes `Modules\Wallet\...` instead of `Modules\WalletDollars\...`. No behaviour change.

## [1.10.38] - 2026-11-10
- The upgrade task CloseTheOpenGatewaysThatCannotSell copies a gateway's state to the backup table (insert-if-missing) before it closes it, so a gateway made after the migration copied the table (a deploy that migrates first) keeps its state before

## [1.10.37] - 2026-11-10
- The migration 2026_11_09_100000 no longer uses application code: it only copies every gateway's (id, status) to the backup table. Closing the open gateways that cannot sell moved to the upgrade task CloseTheOpenGatewaysThatCannotSell (slots.data.upgrade_tasks), which runs once right after the migrations of the same upgrade and marks the rows it closes in the copy. Its down() now leaves the gateways closed (the saved state stays in the copy)

## [1.10.36] - 2026-11-10
- Removed the dead Arabic key from en.json (nothing reads it)

## [1.10.35] - 2026-11-10
- Agent request history: the payment method title reads the English key "payment method" (it read an Arabic key that the spelling fix had renamed, so it showed Arabic in English)

## [1.10.34] - 2026-11-10
- The 24 keys the base now defines once (members, pid, total coin, recipient, img1 ...) are taken out of ar.json and en.json; the module reads them from the base

## [1.10.33] - 2026-11-10
- Removed the unused "lose" key (its Arabic text was a typo) from ar.json and en.json

## [1.10.32] - 2026-11-10
- Spelling: the Arabic texts (ar.json, ar/api.php, ar/admin.php) are spelt right: hamza (إضافة، إعدادات، إجمالي، إيقاف، إلى، أدخل، إلغاء...) and ta marbuta (مشكلة، مرة، المحفظة، الوكالة...); a unit test keeps the old spellings out

## [1.10.31] - 2026-11-09
- The Arabic text of the add coins button (charge agencies grid, charge actions) is spelt right: إضافة كوينز (was a misspelt balance text)

## [1.10.30] - 2026-11-09
- Spelling: the Arabic of the key procedures is الإجراءات (it was الاجرائات)

## [1.10.29] - 2026-11-09
- Migration inventory: the charge agency switches migration (2026_11_08_100000) is recorded

## [1.10.28] - 2026-11-08
- Gateway logos: each add-on ships its own official mark as the default picture; migration 2026_11_08_100000 puts the new logos in place of the old default pictures, only where the row still points at the default path and the file there is still the old default (an admin's own picture is never touched); the Google Play row is headed Google Play in the panel card, the charge report and the translation files (the internal key google_pay stays)
- Recharge centre (owner 2026-11-08): a closed gateway stays in the list (the list opens on All, the status scopes narrow it) with its readiness and a Complete the data button; a gateway opens only with its keys, its settings and one open coin package (refused on the form, the list switch and the settings route, with the missing parts named); the last open package going away or being switched off closes the gateway; packages have an open/closed switch. The grid: Arabic gateway names, Open/Closed switch words, one Actions column, the open-packages count
- The keys, the settings and the switch of a gateway are on its edit form in the recharge centre (slot payment_gateways.edit_form, filled by each add-on) and the general settings page no longer has a payment tab. The wording says Coins (كوينز) and packages, never the metal coins; the activation messages are plain Arabic
- The Charging menu holds the pages that worked by their link only (agent withdrawal requests, agency payment methods, charge values, coin purchases, coin log reports, charge settings last); charge values and coin purchases have a real heading
- The earnings-transfer row button of the user lists (ChargeSwitchAction), its registration, its row-action policy entry, its texts and its tests are removed (owner decision). The column users.earnings_transfer_enabled, the API refusal while it is set and its answer text, and the grants charge-switch-users / charge-switch-hosts stay for the agencies review
- The charge agency form (create and edit) asks only for the agency name, the owner and the country: the owner is picked with the panel's user picker (the UID is typed, the person is shown, users.id is stored and re-checked by the PanelUser rule); the phone, the on/off switch and the verified switch left the form. The list carries the owner, the country and the two switches on every row, each under its own permission (switch-status-charge-agency, switch-trusted-charge-agency; a migration plants them and grants them to the roles holding edit-charge-agency)
- The logo migration never overwrites or claims a file an admin put at the default path of a gateway that had no picture (NOWPayments); PaymentGatewaysInstallRemoveTest is split over three classes (PayPal+Stripe, Codapay+OPay, CashFree+NowPayments) so each run stays under three minutes
- Migration 2026_11_09_100000 closes the users' gateways that are open but cannot sell (no open coin package, or keys/settings not saved) once, after copying every row's (id, status) to f_payment_gateways__status_backup (declared in feature.json; down() gives back the state of the closed rows only); there is no open-but-incomplete state any more

## [1.10.27] - 2026-11-08
- PaymentGatewaysInstallRemoveTest no longer assumes an add-on owns no migration: install must record exactly the migrations the add-on carries that the server has not run (payment_nowpayments carries five), an add-on with migrations must declare them in its feature.json, and remove keeps them with the data

## [1.10.26] - 2026-11-08
- PaymentGatewaysInstallRemoveTest reads the meaning of the refusal (the slug is in the list of children that block the parent) and not the exact sentence, so it holds with Google Play on or with several add-ons on

## [1.10.25] - 2026-11-07
- user_coin_payments remembers obtained_coins and paid_usd (add-only migration): makePayment takes them as pinnedCoins/pinnedUsd, so a package edited between an OPay or CashFree order and its payment does not change what the buyer receives

## [1.10.24] - 2026-11-07
- payments.is_charge_reseller and payments.exclude_charge_resellers (FeatureCalls): whether a charger sells coins on, for the features that rank or reward chargers; the logos moved to the gateway add-ons and the seeder finds them there

## [1.10.23] - 2026-11-07
- The gateway cards write Cashfree and Codapay, the same as the app; a test comment names no person

## [1.10.22] - 2026-11-07
- Comments and test names name no issue or person (no behaviour change)

## [1.10.21] - 2026-11-07
- Tests and texts follow OPay and CashFree being bought through buyCoins (payment-create and cashfree/process are gone); the Codapay switch test stores the settings Codapay needs

## [1.10.20] - 2026-11-07
- The install, open, remove and install-again test now runs once for each of the six gateway add-ons

## [1.10.19] - 2026-11-06
- Fix: refusing a request of a deleted agency judges the admin by the admin's own account, not by the country filter picked in the session. A platform manager who had picked a country in the filter was refused (the filter read as a scope), so the hold could not be released.

## [1.10.18] - 2026-11-06
- Fix: refusing a request of a deleted agency works again for the platform manager. The scope check added in 1.10.17 judged a request whose agency is gone as out of scope for everybody, so its hold could never be released; with no agency the area is read from the admin instead: an admin of no area (the platform manager) may refuse it, an admin limited to an area may not. Tests: both cases.

## [1.10.17] - 2026-11-06
- Security: accepting or refusing a host agency's withdrawal request (AcceptAgentRequestAction, RejectedAgentRequestAction) now checks the admin's area scope on the request's agency, in authorize() and again in handle() under the row lock (the row is found by id alone, so an admin of one country could answer another country's request). A coin acceptance whose coins are not above zero is refused (a negative figure took coins from the agency). Tests: both scope refusals, the coins guard, the host step's own transaction guard (by its message, since the lock helper below throws a LogicException too), and the answered-request tests skip with a reason when salary_withdrawal is not installed.

## [1.10.16] - 2026-11-06
- Tests only: the coins-writers ratchet baseline drops Modules/Tasks/Http/Controllers/TaskRewardController.php (the code has 0 writes there now); the new host-agency engine step was mutation-tested (dropping the type check or the deleted check makes its test fail).

## [1.10.15] - 2026-11-06
- Fix: accepting a host agency's withdrawal request in coins (AcceptAgentRequestAction) was refused as "This agency was not found" for every request since 1.8.3 narrowed adjustAgencyCoinsInTransaction to shipping agencies, while the request belongs to a host agency (type 1). The engine has its own locked step for it, adjustHostAgencyCoinsInTransaction (a live host agency only; a shipping or deleted one is not found, nothing written), and the action uses it. Tests: AgencyCoinsWritersTest guards the new step; MoneyWritesFailClosedTest::an_answered_request_is_not_settled_twice was red on it. ChargeAchievementProgressCallerArgumentsTest gets back the helpers (coinBalance, assertBooked, putSetting, prepareHttpCharges, actingAsUser) that the room cleanup deleted with the room test, so its five tests run again. ChargeAgencyWritersTest skips, with its reason, the tests that move coins when the agencies feature (which answers the host agency directory and wallet) is not installed; with it installed all 38 pass.

## [1.10.14] - 2026-11-06
- The feature no longer names a room (owner decision 2026-11-06): a transfer from a user's earnings (chargeTo, chargeToAgency) is paid from the user's salary only - the room-salary branch (ownerRoom, rooms.earnings_open, rooms.earnings_cut, the isRoomTarget argument, 3 call sites) is gone, so the two methods take (from, to, coins, usd); UserTypeResource no longer reads the user's room; the user_rooms_ cache key is not forgotten any more; the "rooms" text is out of both lang files. Tests: the room-salary tests are removed, the salary fixture of ChargeAgencyWritersTest fills the target-earnings columns that have no default, the others follow the new signature, the permission fixtures use browse-users instead of browse-rooms, and PaymentGatewaysKnowsNoRoomTest guards the files. Migrations and Replays that name room tables are left for the central cleanup.

## [1.10.12] - 2026-11-06
- Tests only: the two column tests (appear_charger_agency, earnings_transfer_enabled) put their column back in its own place in users (AFTER the column that stood before it), so the table ends as it was and both can run together; the Codapay case of GatewayActivationNeedsSecretsTest posts the base URL and the project id with the key (the activation guard asks for them).

## [1.10.11] - 2026-11-06
- POST /api/agencies/search-agent answered 500 "Unknown column appear_charger_agency" on a server without the agencies feature: the column is users.appear_charger_agency, declared and added only by the agencies feature, yet this feature reads it (the picker) and writes it (the agent card). A new migration (2026_11_06_100000) adds it when missing (tinyint(1) NOT NULL DEFAULT 1, a server that has it keeps it), and users-columns.json declares it. Test: the picker answers 200 on a users table that never had the column; the column comes back with the definition every server has.

## [1.10.9] - 2026-11-06
- A gateway driver can now say which of its non-secret settings are missing (PaymentGatewayDriver::missingSettings, default none); the settings page refuses to switch the gateway on while it lists any, with the translated text gateway_settings_missing that names them (the same 422 on the switch field as the missing secrets).

## [1.10.8] - 2026-11-06
- The Arabic value of admin.charge_agency_owner_id is "Owner ID" (technical terms stay English); GatewayTextsKeepProductNamesTest is green. The app string agencyId now uses the key "Charge agency ID".

## [1.10.7] - 2026-11-06
- App text: the charge agency id label gets its own key "Charge agency ID" ("رقم الوكالة (ID)", ID stays English by the owner rule) instead of sharing "Agency ID" with AgencyApp, whose text has no ID; the app string agencyId in charge_agency_strings.dart must move to the new key. No behaviour change.

## [1.10.6] - 2026-11-06
- App texts: "Agency ID" and "Recharge record" had a second Arabic text in this feature (AppKeyOneValueRatchetTest). "Agency ID" now reads "معرّف الوكالة" and "Recharge record" reads "سجل إعادة الشحن", the same as AgencyApp and Wallet (the app shows one text per key). No behaviour change.

## [1.10.5] - 2026-11-05
- The charge agency app screens after the designer shots: on the info screen the country and payment pickers are bordered fields with a chevron (they read as plain text) and the name is no longer wrapped in quotation marks (they came out reversed in Arabic); the balance on the home screen has thousands separators and the coin; the empty history says what will be listed there and the failed history says the records could not be loaded (both repeated the title). New Arabic app texts for the two new sentences (the old empty sentence is replaced). "ID:" stays English in Arabic by the owner rule that technical terms are never translated (the base translation of "ID: {id}" is itself).

## [1.10.4] - 2026-11-05
- The country is a required field when the admin makes or edits a charge agency (panel /admin/charge-agency). The form had none, so every agency made there kept country_id NULL, and a country account sells coins only to an agency of its own country (ShippingScopeHelper::sellableAgency, charge_agency.sellable), so the chain admin -> country -> agency worked on no new agency. The field lists the active countries (inside the admin's region when he has one); an unknown or blank country is refused on create and on edit. The test makes the agency through the form and then a country account really sells coins to it.
- An agency owner sending coins to himself (POST /api/agencies/charge_co_for_users with his own users.id) is refused first, before any lookup or lock: the cut and the credit landed on one row, yet a recharge commission and a charge medal were booked and the answer showed a wrong balance.

## [1.10.3] - 2026-11-05
- Merge fix: the migration inventory held an old hash of migration 2026_11_05_300000 (the file was edited after the inventory was written); the inventory is regenerated and the module re-signed. No behaviour change.

## [1.10.2] - 2026-11-05
- The agent's home screen in the app can charge (owner: "put the ID, put the number of coins, charge"): the app now fills its own `charge.target` place (search by the shown number, pick the person, a whole coin count, confirm, send). The call is unchanged (POST agencies/charge-agency with users.id and the count as text); a test now sends exactly what the app sends. New Arabic app texts for those screens (Modules/PaymentGateways/Resources/i18n/app/ar.json): User ID, Agency ID, No results, Confirm the transfer, Amount, Done, Record and the rest.

## [1.10.1] - 2026-11-05
- The charge agency install is proved in every order on a clean database: gateways then agencies, agencies then gateways, both in one run, and an upgrade on a server that already has agencies rows (no row lost or doubled, no duplicate column). Migration 2026_11_05_300000 now stops, naming the file, when the agencies feature is on the server and one of the migrations it records as applied is no longer one of its files (renamed or merged), instead of letting the later agencies install fail on a duplicate column.
- Found by reading the app's charge agency screens against the answers (a server with the gateways alone): GET /api/agencies/get-info (the owner's screen) answered five plain fields: no `coins` (the balance), no phone, no gateways or countries, and `image` where the app reads `img`; with no countries feature it answered 500 (the eager load of a table that is not there). The card is now this feature's own (ChargeAgencyCardResource: the owner gets balance, phone, notice, url, gateways, countries; a visitor gets image, name, id, owner, status and description only). update-info no longer syncs countries on a server that has no countries feature.
- The panel screen /admin/charge-agency: the mark reads "Verified" in English and «موثّقة» in Arabic and its help says it is an internal mark of the control panel (no badge is drawn anywhere).

## [1.10.0] - 2026-11-05
- The charge agency works with the payment gateways alone (owner 2026-11-03/05: the charge agency lives inside the gateways; found on appgo-test, a build without the agencies feature had no agencies table, so the pages and the agent API answered 404 and nobody could create or use one). Migration 2026_11_05_300000 creates agencies (only the columns a charge agency uses) when the server has none; a server that has the table is not touched (no row moves, no table doubles). When the table is made here, the agencies feature migrations whose whole effect it already has are recorded as ran, so installing that feature later does not stop on a duplicate column; every other migration of theirs still runs on the same table. Decision and reasons: _ops/certificate/charge-agency-standalone-plan-2026-11-05.md.
- New panel screen /admin/charge-agency (menu Charging > Charge agencies; permissions browse/create/edit/show-charge-agency): list, create/edit an agency (owner picked by the small ID users.id, one agency per owner), the trusted mark (a mark only, never a condition of selling), the coin charge (ChargeAction2). An agency is never deleted from it.
- The agents' pages no longer sit behind the agencies feature (web-agency-feature, and its stand-in, are gone) and the agent API (charge a user / an agency, history, rates) is behind this feature's own switch payment_gateways instead of the agencies switch: with the agencies feature installed and its switch off, the agents can now charge (the charge agency is this feature's).
- my_data carries charge_agency ({id, name, image, is_frozen}) for the owner of a charge agency, so the app shows the door without user_types (which only the agencies feature sends). ShippingAgency forces type 2 on create.
- The charge form of the panel (agency and user) reads in clear words: the direction (Add coins / Deduct coins, was the raw increment / decrement), the amount (Number of coins, was the wallet's coins label that reads points in Arabic) and its hint.

## [1.9.0] - 2026-11-05
- Charging takes a COIN COUNT, never dollars (owner 2026-11-05: "مفيش حاجة اسمها سعر"; found on appgo-test, where the admin could not give a user a single coin because the dollars were converted with withdrawal_rate_user_to_user, a setting whose only page lives in salary_withdrawal). The panel's charge of a user (UsersChargeAction) and of a charge agency (ChargeAction2) now type a whole number of coins (1 to 1,000,000,000, same ceiling as a balance correction): no rate is read, so it works on a build with no withdrawal settings. The charges row keeps the coins in `amount` and writes usd 0 (old rows with dollars still render, nothing is rewritten). The ledger line, the row locks, the `coin_balance >= n` guard in the UPDATE, the charge total and the notification are unchanged. The "please set user coins in configs" / "set the conversion rate" refusals are gone with the rate.
- A charge agency's transfer to a user or to another agency, and an agency owner's send to a user, are coin counts too: the charges row no longer back-fills usd from a rate (it writes 0). The agency list no longer shows a dollar-value column computed from the agency rate.
- chargeAgencyNew (the earnings -> agency leg) refuses a missing dollar figure instead of guessing it from a rate.
- Still reading the withdrawal rate, on purpose: the app's "send my earnings to a user / an agency" endpoints (Api/V1 ChargeController chargeRates, chargeToUser, chargeToAgency) and the host-agency wallet paths (chargeDollarForOwner, chargeDollarForOwner_to_agency, agencyCoinsForUsd). They turn a person's dollar earnings into coins, which is the salary-withdrawal conversion, not charging; a test pins them by file so nothing else can start reading the rate. Recommended: move them to salary_withdrawal.
- Display names: the permissions browse/edit/delete-agency-manger-setting (the key keeps its typo so grants on old installs stay) read "... Shipping Agency Payment Methods" (they guard the payment-methods page of charge agencies); browse-agent-request-history reads "Browse Agent Earnings Withdrawal History" (it lists host-agency earnings withdrawal requests, not charge agencies).

## [1.8.4] - 2026-11-05
- Migration 2026_11_05_200000: the cancelled shipping super admin position leaves no permission rows (*-shipping-super-admin*), no menu rows and no role on an old install; a role an account still holds is kept (logged). No balance or account is touched; a fresh install never creates them.

## [1.8.3] - 2026-11-05
- Review fixes: the engine step that writes an agency balance for other flows (adjustAgencyCoinsInTransaction) only finds a live shipping agency (type 2, not deleted), as the purchase credit does; the country sale re-checks the agency freeze on the locked row, not only in the controller before the lock.

## [1.8.2] - 2026-11-05
- Trust is a mark, not a condition (owner 2026-11-05): charging an agency (user and owner), the country sale and the sellable list no longer refuse an agency without the charge_agencies grant; the reliable-agencies setting row stays untouched, nothing reads it. The grant stays (admin only: a country or region account can neither create a charge agency nor grant the mark); not_verified_agency is gone.

## [1.8.1] - 2026-11-05
- The app side of the feature draws its own 3D icon (app kit); no server behaviour change.

## [1.8.0] - 2026-11-05
- The position "shipping super admin" is cancelled (owner, 2026-11-05: "ملوش لازمه، الغيه تماما"). Removed: the role and its seeder (ShippingSuperAdminRoleSeeder), the entity (ShippingSuperAdmin) and its FeatureModels/morph keys, the wallet contract (ShippingSuperAdminWallet), the portal /shippingAdmin (login, home, wallet, settings, its views, config, menu json, URL helper, sidebar slot, panel screens in feature.json, provides.portals/positions), the permissions it owned (browse/create-shipping-super-admin-wallet), the kill switch constant shipping_super_admin_stop_charge, and the ledger delete permission of the old table. 2026_10_01_110000 (the accounts screen permissions of that position) plants nothing on a fresh install; down() still removes them.
- The chain is admin -> region -> country -> charge agency -> user. A COUNTRY now sells coins straight to a charge agency of its own country: POST /country/shipping-agency/sell (route country.shipping.sell, CountrySellsToAgencyController) -> ShippingAgencyCoinsEngine::sellToAgency, one locked idempotent movement countries.coins -> agencies.coins with two ledger legs (shipping_sale_out / shipping_sale_in, operation "sale"), with the protections the funding had: the country stop switch (fail-closed, in the transaction), the seller's wallet freeze under row lock, lock order countries -> admin_users -> agencies, sufficiency and the BIGINT ceiling on the locked reads, integer coins, an operation key that belongs to its seller, refusal of an account that is not a country account, and now refusal of a host agency, a deleted one or one of another country on the locked read itself. The route also holds the capability add-switch-coin-recharge.
- ShippingSuperAdminWalletService is now ShippingAgencyCoinsEngine (it keeps every agencies.coins writer: ownerAdjustAgency, panelChargeAgency, adjustAgencyCoinsInTransaction, creditShippingAgencyCoinsInTransaction, moveCoinsLocked); fundFromCountryManager, chargeAgency and the admin_users.di helpers are gone. ShippingScopeHelper::sellableAgency replaces fundableShippingSuperAdmin and chargeableAgency.
- Without the Regions feature the agency is charged by the admin alone (panel ChargeAction2 -> panelChargeAgency, and the owner top-up): neither names a position.
- Data is untouched: no table, column or balance is dropped, moved or rewritten. admin_users rows of type shipping_super_admin (with their di balance), the shipping_admin_transactions ledger (FUND_* and CHARGE_* legs) and the role row stay on servers that have them; the old legs are still listed in the coin-movement feed (type country_to_shipping_admin / shipping_admin_to_agency) and need no model. New feed type: country_to_shipping_agency.
- Translations: the keys only the removed screens used are gone from en/ar (Fund (out), Funded (in), Charge (in), Charged agency (out), This sub admin not found under your account., Coins Balance, Receiver Id, Balance After, dashboard login_shipping/login_portal); country_to_shipping_agency is new.
- Tests: ShippingAgencyCoinsEngineTest, ShippingLayerWalletEngineTest, ShippingLayerChargeRaceTest (two real processes), CountrySaleFreezeTest, ShippingSaleRefusesANonCountryAccountTest, EntityStopSwitchMissingMeansFrozenTest, M1ShippingCoinMovementsTest (the cancelled position's rows still render), CountrySellsToAgencyRouteTest, AdminChargesAnAgencyWithoutRegionsTest; removed with the position: ShippingPositionTest, ShippingWalletRolesAreNotInterchangeableTest, SettingsCurrentPasswordThrottleTest (its only form was the shipping portal), the shipping home test of ChargingAgentsAbsentTest.

## [1.7.9] - 2026-11-05
- A transfer to a user names him by users.id and nothing else (owner rule 2026-11-05: the number on a card, uid or a worn special id, is for finding a person; every act goes by the id that never changes and never repeats). agencies/charge_co_for_users reads `to_user_id` (it was `user_id`, matched against the shown number first, so a user wearing another one's id as his number got the coins), ChargeRepoService::sendMoney and chargeDollarForOwner look the receiver up with User::find; charge_to (user), charge_dollar_for_owner (user) and charge-agency (user) refuse a value that is not a whole id (digits only, no sign, fraction, exponent or text after the number) with 422 and move nothing. The panel report filters by uid are searches and stay.
- Tests: ChargeNamesTheReceiverByIdOnlyTest (A wears B's id as his number: B gets the coins, A nothing; eleven non-id values refused on two doors); the transfer tests name their receiver by id.

## [1.7.8] - 2026-11-05
- The app texts of the coins-sent success screen (Transfer Successful!, Transfer Amount, the transfer-success hint) are in the feature's own Resources/i18n/app/ar.json, with the text the agencies feature gives the same keys: a server without the agencies feature read them in English. PaymentGatewaysAppTextsFileTest lists them.

## [1.7.7] - 2026-11-05
- A server with no charging agents (no agencies table: the agencies feature is not installed) runs the whole feature without a 500. New `charging-agents` middleware (Http/Middleware/RequireChargingAgents) and Support/ChargingAgents::available(): the agents pages (agency-country, charge-country, agent-earning-withdrawal-requests, agent-requests-history, the agents list admin/charges) and the agent API (agencies/get-info, update-info, search-agent, charge-agent-history, the agent charging routes, search-user-agency, salary-transaction-agent and earning-withdrawal-agent add-request) answer the clean 404 of a route that is not there (JSON 404 for the API); the flag is_show_shipping_agencies the app reads is false, so the app does not draw the agents doors.
- What works without agents works: coins/shipping-agency-report answers an empty list, search/charges type=agency an empty page, the region charge report drops its Agency filter, the coin log report names no agent, the Shipping Super Admin portal home counts 0 agencies, GET agencies/get-info/{agency} reads the agency of its uri after the gate (the router bound it first, on the missing table), and the User.shippingAgency relation is left to the base twin (NullRelations) instead of a hasOne on the missing table.
- Panel: user-charges no longer selects users.diamond_balance (a column of the agencies feature the grid never read); charges-settings draws its coin exchange tab only when the diamond exchange route of the agencies feature exists (it was a 500: Route [admin.exchange-coins] not defined); user-charges reads the profile and levels columns and relations of users only where those features put them.
- Tests: ChargingAgentsAbsentTest (the pages and calls above and the flag, on a server with no agencies table and on one that has it).

## [1.7.6] - 2026-11-05
- Merge of fady/no-fixed-colors (5ca286a49) into the final batch: that line's release 1.7.5 (gateway names in English, ID labels, Android in the listing, the toasts and the accent ink of the app, GatewayTextsKeepProductNamesTest) and the batch's own 1.7.5 (the merge of 485d2056b below) carried the same number with other content; the batch's comes in under this release, on top of the highest release of that line, whose block stays as it was; version = the higher plus a patch, re-sign pending.
- (the batch's 1.7.5) Merge of fady/no-fixed-colors (485d2056b) into the final batch: that line's releases (1.7.2 to 1.7.4) and the batch's own 1.7.2 and 1.7.3 carried the same numbers; the batch's come in under this release, on top of the highest release of that line, whose blocks stay as they were; version = the higher plus a patch, re-sign pending.
- (the batch's 1.7.3) Fix: the dollar charge-agency line asks `mall.has_in_pack` (the bag was merged into mall; the call named the retired inventory feature).
- (the batch's 1.7.2) The install on a server that never had the feature passes the installer destructive-migration check: 2026_10_30_100000 (MODIFY of agencies.coins) and 2026_11_03_150000 (dropUnique of the old operation key index) are listed in slots.data.legacy_migrations like the other migrations that moved here (the signed build only)
- (the batch's 1.7.2) 2024_07_15 and 2025_05_13 skip when there is no agencies table (a server without the agencies feature failed the install with a missing table); a server that has the table and the column is untouched
- (the batch's 1.7.2) Tests: PaymentGatewaysInstallOnAnEmptyServerTest (the real feature:install of the feature and of every gateway add-on on an empty server: exit 0, the tables, every migration Ran, switches CLOSED, and no users.phone); three tests no longer insert users.phone (a column of login_phone)

## [1.7.5] - 2026-11-04
- The gateway names in the Arabic files are the English names (Stripe, OPay, PayPal, Cashfree, CodaPay, Google Pay): the card titles of the payment settings (lang/ar/admin.php) and the JSON file. A company writes its name one way in every language (owner, 11-02)
- The ID labels of the Arabic JSON file (agency, agent, owner, receiver, charger, payment, transaction, box, parent, custom) are written ID, not the Arabic word for it, and the two labels whose English source says UID keep UID (also in the English file); the label URL is URL
- market/listing.json says Android as it is written
- App (payment_gateways): the three "Please Enter ..." toasts of the withdrawal request screen are errors (they were drawn as successes, the green bar and the tick over a refusal); no screen draws a line or an ink with the raw accent any more: the radios, the ring of the refresh, the borders and the icons use the edge role of the accent, the title of the chat button and the icon of the popup menu use a readable ink, the buttons that are filled with the accent name the on-accent ink. 17 places, measured on 22 looks (11 identities, light and dark): every line 3:1, every ink 4.5:1
- Tests: GatewayTextsKeepProductNamesTest (Unit, no application) holds the language files, the FEATURE.md files and the market listings of the parent and its seven add-ons to the rule: a text whose English source holds a kept term or a product name holds it too, no text spells one in Arabic letters, and the label of a provider field is the English text. It found 48 language texts and 9 doc lines; there are none now

## [1.7.4] - 2026-11-04
- Resources/i18n/app/ar.json carries the Arabic of every text the charge screens of the app read. Five had none: "Shipping Agents", "The Amount Of Coins", the toasts "Add Some Data" and "you can't charge to your agency", and "Loading..." (only the store carried it). Eleven more (Chat, Transfer, Received, Select country, Available Balance, Balance Transfer, Agency Owner, Enter amount you want to transfer, Please Enter Quantity, No owner has been appointed yet, no Countries now. try again!) were given only by the agencies, chat, profile, gifts and chat-groups features, so the feature installed without them read English. Each is the text those features already give the key: no key gets a second text
- App (payment_gateways): the three toasts are translated where they are shown; the gateway company names (Stripe, OPay, PayPal, NowPayments, Google Pay) are drawn as they are in every language and are not keys of the translation system (GatewayCompanyNames); the ID lines of the shipping agency screen read in the secondary text (4.5:1 on every identity) instead of the text colour at 40% and 70%
- Tests: PaymentGatewaysAppTextsFileTest (the sixteen texts have Arabic in the file; the file keeps to the glossary) and PaymentGatewaysAppTextsBundleTest (they reach the bundle the importer builds)

## [1.7.3] - 2026-11-04
- The Arabic of the app text "Type: " is "نوع: " (it was "النوع: "): the wallet's file and the app's payment_gateways file already say it, so the key has one value (the one-term list of keys with two values)
- .env.example drops the WHATSAPP_* lines: they are the settings of WhatsApp sign-in, never this feature's, and the relay they point at is retired by the phone OTP providers change

## [1.7.2] - 2026-11-04
- The app kit of the feature (agency charge, withdrawal, packages, shipping agency screens) paints with the panel roles only: no fixed colour left (app payment_gateways 47 lines to 0); no server change

## [1.7.1] - 2026-11-04
- The receiver check of the agency charge (ChargeRepoService) reads the transfer flag the way the charge API does (EarningsTransfer::blocked: no column, blocked; a text value counts); blocked[]=1 on the row button is a 422 (it was a 500)
- Tests: one per place of the charge API that reads the flag (a user row without the column is refused in each of the five)

## [1.7.0] - 2026-11-04
- The feature makes sure users.earnings_transfer_enabled exists (migration 2026_11_04_110000, users-columns.json, alters) even without the agencies feature; a server that has the column keeps it as it is
- The charge API reads a user row without that column as blocked (ChargeController::transferBlocked, five checks): no column, no transfer (it read as not blocked)
- The profile POST users/{id}/toggle-earnings-transfer is the dollar wallet's again (a build without this feature keeps a way to stop one user's transfers); this feature keeps the row button and the grants. The row button asks for an explicit value (blocked=0|1) and writes it in one UPDATE, and answers the stored state after the save (ChargeSwitchAction::set; flip() is gone)
- Tests: records of the grants move and survive, the column migration, fail-closed without the column, the stale view cannot open what another admin blocked

## [1.6.0] - 2026-11-04
- The earnings-transfer switch (users.earnings_transfer_enabled) is this feature's: the row button of the user lists (ChargeSwitchAction, key charge-switch, screens users and hosts), the profile POST users/{id}/toggle-earnings-transfer (EarningsTransferSwitchController, same uri, name, gate and answer) and the grants charge-switch-users and charge-switch-hosts, because this feature's API enforces it (a transfer is refused while it is on). Both entry points write the column through ChargeSwitchAction::flip. Without the feature there is no button and no route
- The profile POST now answers with the button's wording: the column is 1 while transfers are blocked, so setting it says "Disabled Transfer Earnings!" (it said the opposite)
- Migration 2026_11_04_100000 re-records the two grants under this feature (no grant changes); the six texts of the button moved here from the wallet
- Tests: ChargeSwitchTest (button with the screen grant only, 403 without, no button when the feature is off, one write path)

## [1.5.1] - 2026-11-04
- The fallback agency card (no agencies feature) no longer publishes phone and phone_code
- Migration 2026_11_03_150000 keeps every row when old data repeats an operation key of one actor (later rows take a #id suffix) instead of stopping the deploy

## [1.5.0] - 2026-11-03
- coins/shipping-agency-report answers the caller's own shipping agency only (the id in the query is ignored)
- The money writes asked of other features fail closed: the host agency wallet's reserve, settle and adjust and the earnings cut throw when nobody answers, so coins are never given with the debit skipped; accepting or refusing a withdrawal request with the wallet feature closed changes nothing
- get-info answers a card of the row's own fields when the agencies feature is absent (it was a 500)
- The shipping layer operation key belongs to the actor that debits (unique on operation_key, type, sender_id; migration 2026_11_03_150000); an agency cannot transfer coins to itself; the shipping portal money forms never toast SQL or model names
- Tests: owner-only report, fail-closed money writes, the shipping layer wallet engine (stop switch, ceiling, no leg on failure, a two-process charge race), agency self transfer, safe toasts
- optional: agencies@^1.6

## [1.4.2] - 2026-11-03
- The paying country is asked of the profile by the key "country" (FeatureModels), not by the profile's class: the charge-country, shipping agency, shipping super admin and agent withdrawal relations, the agent transaction country check, and the charge-country screens. The chargeCountry relation of a country is registered once every provider booted; without the profile the charge-country screens answer 404 instead of listing nothing
- Tests: the transfer and charge tests name their receiver by users.uid, the user-grid keys test counts reserved keys, the unrestricted-admin fixture is a platform account

## [1.4.1] - 2026-11-03
- Tests only: the host-to-agent rate test and the country funding freeze test follow the renamed columns (agency_earning_usd, di); the signed build of the feature carries them

## [1.4.0] - 2026-11-03
- Code only for the separation: ShippingAgency names no agencies class (its form, freeze history, and traits are the feature's own; the dead target/salary/join-request relations and ShippingAgencyRepository::report are removed)
- The shipping super admin ledger table (shipping_admin_transactions), its coin-movement source and its delete permission belong to this feature (the agencies no longer declare them); the table is created here only when missing
- The milestone of a charge agency owner goes through the milestones feature calls; the frozen funding refusal is the feature's own exception (ShippingWalletFrozenException)

## [1.3.0] - 2026-11-03
- The old unregistered ChargeAgencyServiceProvider is deleted; ChargingAgentsServiceProvider is the single provider
- The charge values screen no longer offers the silver coin: an old silver row still lists and saves as it was, a new one is refused
- FEATURE.md: the Stripe browser return writes the ledger line (GW-D3 fixed in payment_stripe)

## [1.2.1] - 2026-11-03
- Code only: the class names and docs that named the charge agency module (Modules\ChargeAgency, the charge_agency feature) now name payment_gateways, where it was merged (renamed, same behaviour)

## [1.2.0] - 2026-11-03
- The charge agency is part of this feature (it was the add-on charge_agency): its files, routes, screens, permissions, texts, tables and tests live in Modules/PaymentGateways; the old class names keep answering through Support/MovedClasses
- agencies, wallet_dollars and profile are optional for the feature (the agency part needs them)

## [1.1.76] - 2026-10-31
- A posted gateway switch value (on/off/true/false/1/0) is stored as 0 or 1; a value that is not a switch changes nothing
- The settings page runs the gateway switch hook after its plain-value check, so a refused page does not flip a gateway

## [1.1.75] - 2026-10-31
- Saving the settings page with a non-scalar value (an array) as a gateway switch is ignored instead of a QueryException and a 500

## [1.1.74] - 2026-10-31
- The seeder knows the payment_nowpayments row (closed); its two keys are listed secrets

## [1.1.73] - 2026-10-31
- Switching a gateway on/off from the settings page reads the saved values the controller judged, not the global request; the charging agency's ChargeAction2 is listed in its panel actions only where that class exists; the admin coin charge raises the gift badge only where the gifts column exists
- The package list sells only packs that are switched on: a coin pack with status 0 is no longer returned under its gateway

## [1.1.72] - 2026-10-30
- Review fixes: buyCoins refuses a gateway that is not offered, a gateway or package switched off, and leaves no order when a gateway starts nothing; a receipt pack must be a user pack of the verifying gateway (makePayment packOf); the finance total counts completed purchases of users only (user_type + user_id); gateway.offered middleware

## [1.1.71] - 2026-10-30
- `users.charge_level` and `users.sub_charger_level` moved to levels_charge (owner decision): the column list, the 2022_11_18 migration and the guarded 2025_03_16 migration no longer add them, and the charge level field of the shared user form is drawn by levels_charge. The module is not re-signed here (its owner signs it).

## [1.1.70] - 2026-10-30
- The market listing names only the gateways that are sold from the app (Stripe, Google Play, Codapay) and the charging agencies

## [1.1.69] - 2026-10-30
- The package list offers only a gateway that has an installed driver (a removed gateway's row is no longer offered); buying a package type the account cannot buy answers 404 and leaves no order; the finance cards read the purchases through payments.purchased_coins_total / payments.recent_purchases and show the gateway name from payment_coins (it was read from the wrong table)

## [1.1.68] - 2026-10-30
- Contract: the feature name and description have texts; the invoice toggle script of the user charge form and the retired card-style call are gone; "ID" wording
- A gateway whose add-on is not installed has no card in the settings Payment tab; the dead PayTabs, PaySky, ZiniPay and Apple Pay settings fields, seeded rows, images and unused texts are removed (rows already on a server are kept)
- ChargeAction2 (the agency USD charge) moves to charge_agency
- Answers payments.purchased_coins_total and payments.recent_purchases (plain numbers and arrays) for the dashboard finance cards

## [1.1.67] - 2026-10-30
- Answers the withdraw_methods.list and withdraw_methods.find calls with the payout methods and their fields, for the dollar wallet withdrawal (which no longer requires this feature)

## [1.1.66] - 2026-10-30
- Tests follow the move of the dollar classes to wallet_dollars

## [1.1.65] - 2026-10-30
- Panel preview removed: tests follow it (no is_preview fixtures, no preview-surface tests)

## [1.1.64] - 2026-10-30
- Panel accounts have no username: the tests sign in and post an e-mail

## [1.1.63] - 2026-10-29
- Language keys usd/withdrawal owned by the module; neutral comments and wording; no behaviour change.

## [1.1.62] - 2026-10-29
- Neutral wording and comment cleanup from the final base review; no behaviour change.

## [1.1.61] - 2026-10-29
- Laravel 13: migrations and builders no longer use the removed Doctrine schema manager, unsignedDecimal or the old firstOrCreate signature

## [1.1.60] - 2026-10-28
- Base-clean: the admin_users / user_settings columns this feature owns are added by its own guarded migration; base text and lang cleanups

## [1.1.59] - 2026-10-28
- Base-clean: feature texts moved out of the base language files, small provider registrations

## [1.1.58] - 2026-10-27
- Base-clean round 5: schema baseline, replays, converge migrations, install fixes

## [1.1.57] - 2026-10-27
- Base-clean round 3: lang, scheduled commands, supervisor files, test names and base-only wording follow the features

## [1.1.56] - 2026-10-27
- Base-clean final pass: feature code and words that lived in the base moved to the features; lang, docs and fixtures follow

## [1.1.55] - 2026-10-27
- Base-clean integration: lang groups, users columns, portal vocabulary and config seams moved into the features

## [1.1.54] - 2026-10-27
- Base clean final: public files, lang keys and helpers of the feature moved here from the base (no behaviour change).

## [1.1.53] - 2026-10-27
- Base clean final merge: the feature calls, slots and moved classes of the base clean-up waves (no behaviour change).

## [1.1.52] - 2026-10-27
- Reads the base-clean ports from their owning features (new namespaces, optional link declared, inert stand-ins from the owner's Ports::fallbacks()); no behaviour change.
- Base clean: declares its protected settings keys (MoneyKeyGuardService::protect), owns the transfer floor, target rate key and withdrawal rate it used to read from Common; places region and country senders of official messages; room members scope
- User hub cleanup 10-27: macros, statistics, rooms tab and list slots moved to their features; call sites and tests follow
- Base clean wave A: ports, helpers and exceptions that only this feature used moved here from the base (namespaces and references updated).

## [1.1.48] - 2026-10-27
- Tests follow CustomNotification::charges being renamed sendTranslated.

## [1.1.47] - 2026-10-27
- Calls the charged-total writer of the wallet instead of the base helper; the translated notification keeps its push under a neutral name.

## [1.1.46] - 2026-10-27
- The secrets test calls the renamed third-party settings saver.

## [1.1.45] - 2026-10-27
- The charges ledger (Charge, ChargeInvoice) and the coin-movement code that read it (CoinMovement*, ChargePartyPresenter, ChargeActors, ProfileChargeTab, the charge portal traits and screen, the actor show pages) live in Wallet; the base names none of them (FeatureModels 'charge', the User charges relation).

## [1.1.44] - 2026-10-27
- VIP card questions via MembershipCard; DayCount/PackDuration/VipDuration split; messages of this feature moved out of the base CustomNotification (no behaviour change)

## [1.1.43] - 2026-10-27
- The charge switch of the panel user answer is registered from here.

## [1.1.42] - 2026-10-27
- The charge_status cast of a user row is registered from here; User.php no longer declares it.

## [1.1.41] - 2026-10-27
- The charge switch and charge level of the shared user form are drawn from here (users.form_field), moved from the base's form.

## [1.1.40] - 2026-10-27
- Installs on a fresh base through the installer: the 2026-10-29 menu repair (or the guarded rename) of this module is listed in slots.data.legacy_migrations, so the destructive-migration check no longer stops the install.

## [1.1.39] - 2026-10-30
- The feature's tests moved from tests/ into Modules/PaymentGateways/Tests (file names and test names identical; only the namespace and paths changed).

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
- Answers whether a gateway secret is stored (the panel secret box asks).

## [1.1.32] - 2026-10-30
- Charge invoices are stored under invoices/ (they shared the pictures folder).

## [1.1.31] - 2026-10-30
- clearAgencyCache is asked through the agencies feature call.

## [1.1.30] - 2026-10-25
- The grid test counts the charge cell by the kit button class.

## [1.1.29] - 2026-10-25
- The two charge row buttons (ChargeAction2, UsersChargeAction) use the kit's button classes instead of inline styles and bootstrap buttons.

## [1.1.28] - 2026-10-25
- Its tests and race workers live under the module's Tests folder (moved as they were: namespace and path only).

## [1.1.27] - 2026-10-27
- Reads the wallet's classes from their new home (Wallet module) and keeps its tests in its own Tests folder: same code, new namespaces.

## [1.1.26] - 2026-10-27
- Panel on the kit: the gateways credentials page is kit cards (switch saves the card), the charges settings are kit tabs and form sections, the charge history tabs and bootstrap buttons are kit; the legacy settings stylesheet and radio script are gone.

## [1.1.25] - 2026-10-30
- A new pending coin log names its owner by the morph key (getMorphClass), so a shipping agency log is stored as shipping_agency.

## [1.1.24] - 2026-10-27
- Merge of parallel releases of this feature; the notes below are kept as written.

## [1.1.23] - 2026-10-27
- Merge of parallel releases of this feature; the notes below are kept as written.

## [1.1.22] - 2026-10-27
- The coin_logs.user_type column check is this feature's own migration (it was part of the base 2026_10_21_100000); the replay wrapper is gone.

## [1.1.21] - 2026-10-27
- The seeder block that dropped the payment gateway leaves of the old Charging section is this feature migration now: 2026_10_29_100500.
- Owns the user's charge history (service, three endpoints and their resources) that the charging controller carried.

## [1.1.20] - 2026-10-27
- The public number of a user is uid (users.uuid renamed by the rollout migration 2026_10_28_000000); names, keys and texts that said uuid follow; no other change.

## [1.1.19] - 2026-10-26
- Its own texts (Arabic and English) now live in this feature's lang files instead of the base's.

## [1.1.18] - 2026-10-27
- Merge of two parallel releases (the move of base files into this feature and a second change); the notes below are kept as written.

## [1.1.17] - 2026-10-25
- The user's purchase transactions (GET trxs, trxLog) are served by the wallet's coin-report controller; TrxResource moved in from the base.

## [1.1.16] - 2026-10-25
- Reads the coin-log, exchange-log and coin-report classes from the wallet (moved in from the base, same code).
- The clean-up of the retired paymob gateway row (payment_coins.photo = images/paymob.png and its settings) is this feature's seeder now (DeadGatewayAssetFixSeeder, in slots.data.seeders), no longer a part of the base's CatalogAssetFixSeeder.

## [1.1.15] - 2026-10-25
- The payment-gateway model moved in from the base (same code, namespace Modules\PaymentGateways\Entities).

## [1.1.14] - 2026-10-27
- The clean-up of the retired paymob gateway row (payment_coins.photo = images/paymob.png and its settings) is this feature's seeder now (DeadGatewayAssetFixSeeder, in slots.data.seeders), no longer a part of the base's CatalogAssetFixSeeder.
- The coin-log pre-flight command coinlogs:check-trx-duplicates moved in from the base (same code, registered by the provider).

## [1.1.13] - 2026-10-26
- The texts only this feature uses live in its own language files (moved from the base language files, wording unchanged).

## [1.1.12] - 2026-10-26
- Re-signed after the base batches were merged together (the moved views, tests and places of this release); no behaviour change of its own.

## [1.1.11] - 2026-10-25
- The withdraw methods a user connected are answered through UserPayload 'connected_withdraw_methods' instead of a FeatureCalls name the base asked.

## [1.1.10] - 2026-10-24
- The delete rules of the charge, coin-log and exchange-log screens and the relations `Charge::returnCharge` and `CoinLog::coin` are registered here instead of being named by the base; same behaviour.

## [1.1.9] - 2026-10-23
- The coin-log (charge) report draws who bought and the status as kit badges (KitCell); the owner's names are escaped. Same data.

## [1.1.8] - 2026-10-23
- Translation keys only this feature uses (some newly, as classes moved out of the base) moved here from the base's resources/lang/<code>.json; same texts.

## [1.1.7] - 2026-10-23
- Classes of this feature that lived in the base's app/ moved here (same behaviour; references updated).

## [1.1.6] - 2026-10-23
- Its replay wrappers load the replay helper from database/migrations/support/ by path (it ships with the migrations; a migration names no app code).
- `PaymentGatewaysSeeder` is declared in `slots.data.seeders`: feature:install runs it, and the base `DatabaseSeeder` runs it while the feature is on instead of naming it.

## [1.1.5] - 2026-10-23
- The translation keys only this feature's code uses moved from the base's resources/lang/<code>.json into this module's Resources/lang/<code>.json (same texts, every language): the translator reads them while the feature is enabled, and a base installed alone carries none of them.

## [1.1.4] - 2026-10-23
- Replays, on this feature's tables only, the base migrations of after its first create that touched those tables on a build with every module on (index fixes, user id widenings, double-to-decimal/bigint conversions, dead schema drops): a feature installed later on a base installed alone gets the same schema. A no-op on every server that already had the feature and on a build with every module on.

## [1.1.3] - 2026-10-23
- The coin log screens (`trxs`, `coin-logs-reports`, legacy: their controllers still live in app/) and the user's charge API (`api/charge_history`, `api/user-charge-coins`, `api/user-charge-coinsII`, `api/trxs`) are registered by this feature instead of the base route files; same uris, names, verbs and middleware (the full route table of a build with every module on is unchanged). A base without the feature has none of them.
- Requires `wallet@^1`: the coin ledger (`user_coin_logs`, the company wallets, the credit/debit services) is the wallet feature's since 2026-10-23 (owner decision: the wallet is not the base); a base installed alone has no ledger.
- The payment and coin log tables left the base (owner decision 2026-10-23): the migrations of `coin_logs`, `payment_gateways`, `user_payment_gateways`, `payment_withdraw_fields`, `user_payment_withdraw_fields`, `payment_withdraw_types`, `user_payment_withdraws` and `payment_method_histories` moved in with the same names and bytes (`legacy_migrations`): a base installed alone has none of them and this feature creates them when installed. The cross-cutting base migrations that also touch them are replayed on such a base right after the creates (`BaseMigrationReplay`). Requires `wallet@^1` (it sells coins: the ledger is the wallet's); its own `2025_08_13_105827` adds `user_coin_logs.user_type` only when the wallet has not already.
- The migration `2024_07_10_161227_add_agency_id_to_user_payment_get_ways` moved in from the charge agency feature (it alters this feature's `user_payment_gateways`); same name and bytes, nothing runs again.

## [1.1.2] - 2026-10-23
- The routes of its panel screens (user charge history, charges details, charge values, charges settings, user charges, and their preview copies) are registered from `feature.json` (`panel_screens`) instead of the base registry `config/portal_screens.php`: a base without the feature has none of them. Same uris, names, verbs and middleware.

## [1.1.1] - 2026-10-23
- The base migrations of this feature's tables moved in (same names and bytes, so the `migrations` rows stay Ran): `charge_values`, `charge_invoices` and `return_charges`; listed in `tables` and `legacy_migrations`. `payment_gateways` and `user_payment_gateways` stay in the base: the salary withdrawal feature's `salary_requests` has a foreign key to `payment_gateways`. Behaviour is unchanged.

## [1.1.0] - 2026-10-22
- The feature's files left the base: the charging screens (`ChargesDetailsController`, `ChargeValueController`, `ChargesSettingController`, `UsersChargeController`, `UserChargeHistoryController`), the two manual charge buttons (`ChargeAction2`, `UsersChargeAction`) and the charge-settings view are in `Modules/PaymentGateways/Admin` now (old class names keep answering through `Support/MovedClasses`). The settings tab «Payment» (`payment_credential`) and the settings partials of the gateways that have no add-on (apple_pay, paytabs, sky_pay, zinipay) moved in; the tab is drawn through the base slot `settings.section` (key `payment`). The `charge system` permissions of this feature (browse/create/edit/delete/show-charge, charge-settings, charge-to-user) are declared in feature.json (`panel_permissions`), so the base seeder no longer plants them. A dead user-grid search box view (`userChargeView`) went with its never-called method. Behaviour is unchanged.

## [1.0.2] - 2026-10-21
- One copy of the recharge-gateway admin screen: `PaymentCoinController` (the users' recharge centre) and `ShippingAgencyPaymentCoinController` (the charging agents') were the same code method for method; both run `Admin/Controllers/Concerns/PaymentCoinPackageScreen` now and keep only their permission, title and package type (the users' page still lists only the enabled gateways by default, the agents' page all of them). Behaviour is unchanged.

- Dead code out: the coin-package admin screen lost its three unused App Store Connect stubs (and the keys they carried), the package API controller its seven unrouted methods with the service and repository methods behind them, the registry its unused methodsOf, the drivers their unused methods() (nothing ever read it; the callbacks name their own method), the unused seeder of agency gateways, and every unused import. Also out: config/liap.php (a package config nobody loads). The coin package answers the same six keys with a fixed null / 0 (first_charge_coin, discount_code, discount_code_expire_in, extra_value, extra_value_end_in, sort): the columns behind them were dropped (base migration 2026_10_21_300100, with a backup and a down). Behaviour is unchanged.

## [1.0.1] - 2026-10-21
- Migrations that altered this module's tables moved in from the base (same names, same bytes, listed in `legacy_migrations`): a base-only migrate stopped on them. The base columns they also added are back in the base as one guarded migration. Behaviour is unchanged.

## [1.0.0] - 2026-10-20
First version as a separated module (it was part of the base before): routes, webhooks, config, panel rows, tables (migrations) and the app switch (`payment_gateways`) are the module's own; `feature:install` / `feature:remove` put it in and take it out in one step. See FEATURE.md.
- Settlement goes through the one coin writer: `CoinCredit::credit(PAYMENT, "gateway:<order id>")` (atomic increment, one ledger line per order, `CoinsRecharged` after the commit) instead of `increment('di')` plus a separate ledger write.
- `POST coins/buyCoins` asks `GatewayRegistry` for the driver of the chosen gateway (the add-ons register theirs) instead of naming Stripe and Codapay; a gateway with no driver, or whose switch is closed, writes no order.
- The seeder of the gateway rows (`PaymentGatewaysSeeder`) runs only while this module is on.
