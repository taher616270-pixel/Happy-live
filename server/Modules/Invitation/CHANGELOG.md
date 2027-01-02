# Changelog

## [1.4.4] - 2026-11-18
- The invitation row of the profile menu declares its icon (`invite_code.menu.icon`, `slots.app_icons`): the admin can swap it from Settings > App icons; the picture bundled in the app stays the default (same file published as `app-icons/invite_code/menu_icon.webp`).

## [1.4.3] - 2026-11-17
- **An extract that would take the inviter's balance past 9e15 coins answers 422 with a sentence (`extract_ceiling`, ar/en) and status `ceiling`.** The wallet refuses the credit (`BalanceCeilingExceeded`); the transaction rolls back, so the rows stay unclaimed and nothing is lost. It was an unhandled error before. Tests: the reply test builds a balance 10 below the ceiling and asks for 40, both languages. The module no longer names the word of a room in its texts, comments or test names (the open-features ceiling counts 1 for it, the base's `SOURCE_ROOM_EARNINGS`). Re-signed.

## [1.4.2] - 2026-11-16
- **A shipping agency's owner who sells coins to his own invitee earns no commission on that sale (salim's decision).** `InvitationCommission::book` skips an `agency_sale` when the signed-in user of the request (the seller) is the inviter; a sale to the invitee of anybody else, and any gateway payment, pay as before. Requires `wallet@^1.23.2` (the version that carries the source argument; it was `^1`). Tests: the gateway webhook delivered twice through the real `PaymentTrait` books one 10% row; the old `first_join_reward_*` rows are neither paid, counted nor summed; the agency-sale rule both ways. FEATURE.md no longer names the word of a room (the no-room test of the module had been red since 1.4.0). Re-signed.

## [1.4.1] - 2026-11-16
- Test only: the test of a job queued before the source existed builds its old-shape payload from the real serialized header. No behaviour change. Re-signed.

## [1.4.0] - 2026-11-16
- **The commission is paid on real money only (owner 11-16).** `RechargeCommission::book()` / `dispatchForCharge()` take a `source` (the base's `SOURCE_*` names) and `InvitationCommission` pays by an explicit allowlist, `PAID_SOURCES`: a payment gateway (`gateway`) and a purchase from a shipping agency (`agency_sale`). Everything else earns nothing and is refused before a row or a job is made: admin coins, dollars of earnings turned into coins, a room's earnings turned into coins, coins a user already holds, dollars sent to a user, a caller that names no source and any source nobody listed (fail closed). The queued job carries the source (a job queued before this release is revived with an empty source and books nothing instead of failing).
- Callers now name their source: the gateway payment (`PaymentTrait`, new: a gateway charge had earned nothing before), the agency sale, the admin charge, the earnings conversion, the room earnings and the two agency-app transfers. The port interface and `NullRechargeCommission` gained the optional argument (the base's, told to its owner).
- `extract` still ignores the old join-reward rows (they stay in the table as history). Tests: every source is tried through the allowlist (pays / does not), and the callers' sources are pinned through the real code paths with a spy in the port's place. Re-signed.

## [1.3.3] - 2026-11-16
- The two backup tables of 1.3.0 / 1.3.1 are made with CREATE TABLE IF NOT EXISTS (the installer's guard wants it even behind a hasTable check). No behaviour change. Re-signed.

## [1.3.2] - 2026-11-16
- Manifest text only: the reason of the `configs` dml entry no longer names the two removed settings (a test pins that the feature names no removed reward). No behaviour change. Re-signed.

## [1.3.1] - 2026-11-16
- Big numbers (owner rule 11-16: a coin figure holds up to 9e15; a customer sets  = 50 million coins). `user_code_invitations.invited_charge` and `.user_percentage` (the running totals, were `double`) are BIGINT, and `user_earn_invitations.amount` (a commission row, was decimal(12,2): a row past 9,999,999,999.99 failed the booking) is DECIMAL(20,2), the same scale, so no stored value changes. Migration `2026_11_16_110000` copies the two totals to `user_code_invitations_totals_backup_20261116` first; down() puts the old types back. The withdrawal limit of the settings form (`InvitationEarningHelper::MAX_SETTING`) is 9e15 (was 1e9). Test: a charge of 100,000,000,000 coins is booked, read by the API and extracted whole. Re-signed.

## [1.3.0] - 2026-11-16
- **The two fixed rewards are gone (owner 11-16).** Entering a friend's code writes the link and pays nobody: no inviter reward, no invited-user reward, no earning row, no coin. Fake accounts made with a code were minting 200 + 200 coins each, sending them as gifts to a host and withdrawing them. The inviter's commission on what the invitee charges stays as it was (percentage, days, withdrawal limit), and so do the device check and the link.
- Removed: the two fields of the settings page (host_reward, invitee_reward) and their writes; `InvitationRedeemer` returns nothing and reads no setting; `InvitationEarnings::claimInviteeBonus` and the route `POST invitations/bonus/claim` (the app has 5 URLs now); `extract` pays `charge_percentage` rows only, so a join-reward row an old server left unclaimed is never paid and `summary` drops `invitee_bonus` / `has_invitee_bonus` and does not count it in `total_earned` / `day_earned`; the push `invite_code.code_accepted` (it announced the reward; the type `invitation_rewards` stays for the commission notice); the texts (the settings labels, `success_with_reward`, the bonus replies, the feature and market descriptions in every language) and the app texts about a reward.
- Migration `2026_11_16_100000`: copies the two settings rows (`invitation_host_reward`, `invitation_invitee_reward`) whole to `configs_invitation_rewards_backup_20261116` and deletes them (nothing when the server has none); down() puts them back. The rows of `user_earn_invitations` are history and are not touched (an unclaimed reward row stays, unpayable). Re-signed.

## [1.2.63] - 2026-11-15
- Test only (review of 1.2.62), no behaviour change. The anonymous notifier in the refusal-order test now declares `: void` like its parent (it was a fatal that stopped the whole run). New tests pin the money numbers the notices carry: the commission notice is handed the exact coins booked (not the charge), the join notice is handed exactly the reward the answer carries to exactly the inviter and the invitee, each notice hands the Notifier exactly its event, recipient, variables and push data, and both notices swallow a sender that throws (the booked commission and the made link stay). Re-signed.

## [1.2.62] - 2026-11-15
- The two messages of the feature (a friend used the inviter's code; a commission was added) are events of slots.notification_types (`invite_code.code_accepted`, `invite_code.commission_earned`) with en/ar texts, the app's message type and one user type `invitation_rewards` named in both languages: the admin edits the texts on the templates page, the user switches the type off on the notifications page, and the base Notifier is the only sender (the recipient's own language). The raw send is gone from InvitationNotifier; the two api texts moved into the templates (same wording, coins as before). Requires base:notifier@1. The settings screen was already gated by browse/edit-invitation-code-setting (the guard reads the composed names); no change there.

## [1.2.61] - 2026-11-14
- The manifest no longer lists the old core wallets table in its alters: nothing in the module names it any more. The already-run migration 2026_11_05_100000 stays untouched as history (it is guarded by hasTable). Re-signed.

## [1.2.60] - 2026-11-14
- The migration `2026_11_13_100000_create_the_invitation_rules_table` is recorded in the module's migration inventory (carried from 1.2.57 of int/final-srv over the drop-core-wallets 1.2.59); re-signed.

## [1.2.59] - 2026-11-14
- Test and comment only: the card test checks the id sits inside the ID: row itself (and is named for that); a stale comment in the redeemer no longer mentions the company wallet. No behaviour change

## [1.2.58] - 2026-11-14
- The migration 2026_11_05_100000 (already run on servers) is back, untouched: migrations are history. It skips itself when the old wallet table is not there, so a new install after the wallet drops the table is fine. Test only: the invited user's card test no longer says the page has no UID row (the profile head draws it while the uid add-on is on).

## [1.2.57] - 2026-11-14
- The invitation no longer books its coins on a company wallet (the old core wallets table and its model are being removed by the wallet): InvitationWalletHelper, the panel card slot, and the code that wrote the wallet are gone. Nothing else changes in the money path: a commission or a join reward is still a user_earn_invitations row when it is booked, and the coins reach the user when the row is claimed (extract / invitee bonus), each one a coin ledger line (f_wallet__coin_ledger) written by the wallet's CoinCredit. Tests read the ledger instead of the wallet row.

## [1.2.56] - 2026-11-14
- Test only: InvitationInstallRemoveTest reads what feature:remove really does (it removes the panel the feature planted: menu rows, permissions, their ownership records; a reinstall plants them again with the same counts) and takes the migration and panel counts from the module instead of typed numbers. No behaviour change

## [1.2.54] - 2026-11-14
- The migration that creates the rules table writes the row, its translation key and the other language's translation in ONE transaction (a failure in the middle leaves none of them); running it again completes a row that was left without its key or translation, and never touches a row the admin edited since. No behaviour change otherwise.

## [1.2.53] - 2026-11-13
- The invitation rules text is ONE box in the panel's default language (was one box for Arabic and one for English); the other languages come from the translation page. New table f_invite_code__rules holds the one text; the migration folds the two old settings rows into it (the default language's text becomes the column, the other language's becomes its translation; the old rows are kept, nothing reads them). GET explain-invitation returns the text in the reader's language, falling back to the default language's. The parent-users list names a country with the catalogue's own name (no e_name column read)

## [1.2.52] - 2026-11-10
- Texts only: the keys the base defines in resources/lang and this feature carried again with the very same text (cleanup J-1110); this feature drops its legacy copies, identical to the base text, of Copy. The panel and the API read the same texts from the base. No behaviour change

## [1.2.51] - 2026-11-09
- The remaining «عملة» texts say «كوينز»: the five server replies (accepted-code notification, accepted with reward, extract, extract over limit, welcome bonus) and the app line «coins per request.». No behaviour change.

## [1.2.50] - 2026-11-09
- The three app texts that said «عملات» (coins charged, extract coins, the commission hint) say «كوينز», the product's one word. No behaviour change.

## [1.2.49] - 2026-11-09
- The three money labels of the settings page (inviter reward, invited user reward, withdrawal limit) say «كوينز» in Arabic, the product's one word, not «عملات». No behaviour change.

## [1.2.48] - 2026-11-06
- Nothing the feature runs, says or documents names a room, a broadcast, a PK, a mic or a seat (owner decision); a unit test (InvitationKnowsNoRoomTest) holds it. No behaviour change.

## [1.2.47] - 2026-11-06
- The Arabic of the app key `User ID` is «رقم المستخدم (ID)», the one value the key has in every feature (was «ID المستخدم»)

## [1.2.46] - 2026-11-05
- The feature adds its own company wallet: it registers the `invitation_code_wallet` card (payout wallet) with the wallet page while it is installed, and creates the row below zero (is_negative = 1) on install when the server has none. The wallet no longer plants it. A row a server already has, with its balance and flag, is never touched

## [1.2.45] - 2026-11-05
- The app side of the feature draws its own 3D icon (app kit); no server behaviour change.

## [1.2.44] - 2026-11-05
- The settings form takes at most 1,000,000,000 coins in a reward or the withdrawal limit and at most 36,500 days: a bigger number was more than the amount column holds and made every redeem a server error. A reward already stored above that pays nothing (the redeem works), and a number past what a whole count holds can no longer come out of wholeCoins as a negative one
- The screen offers what one press of the button pays: extractable_now walks the open rows under the withdrawal limit the way extract does (two rows of 60 under a limit of 100 offered 100 and paid 60); the lifetime and today totals count each row's whole coins like every other number
- extract and the welcome-bonus claim are retried up to three times when MySQL ends one of them with a deadlock (1213) because the inviter's extract and an invitee's claim take the shared index the other way round; nothing was paid by the one that lost
- Tests: the range of the form and of a stored setting, wholeCoins at the edges, the offered amount against the paid one, the totals, and an extract against a welcome-bonus claim in two real processes

## [1.2.43] - 2026-11-04
- Every coin the feature writes, credits, logs or says is a whole number: the panel form refuses a fraction in the two join rewards, the withdrawal limit and the days (half a day read as no expiry at all) and takes a commission rate of at most two decimals; a setting an older form left with a fraction (0.5, 2.5) writes whole rows and is shown as what it pays; extract and the welcome bonus pay each row's whole coins and mark a row claimed even when it pays nothing (a lone 0.5 row threw "user N not found" and stayed open); the ledger line says what the balance got; the screen offers what the button pays. Open rows an older form wrote with a fraction are paid by the same rule; an optional one-off cleanup is described in FEATURE.md
- The reply to a redeem says the reward the redeem wrote; a request without a usable code (none, empty, code[]) is user_not_found instead of a server error; a push that fails after the link is made no longer turns the answer into an error
- Tests: a deleted inviter, the lock of extract against a commission booking and the welcome bonus pressed twice at once (two real processes), the welcome bonus asked for by somebody else, the company wallet lines and the amounts of the two reward rows

## [1.2.42] - 2026-11-04
- The flat `invitation.*` copies of the group file's texts (19 in each of lang/ar.json and lang/en.json) are gone: nothing read them, the code reads invitation::invitation.*; a test holds the flat files to no such copy and the two languages to the same keys

## [1.2.41] - 2026-11-04
- The panel's invitation pages find a person by the number the base shows (the ID; with the public-number add-on its number too), in the inviters' list and in the invitees' list; the card of an invited user draws his ID with the kit instead of a literal "UID: "
- The code has one name in Arabic, «كود الدعوة»: the app bundle, the confirmation texts and the permission and menu texts no longer say «رمز»; the inviter is «الداعي» in the earning columns; the panel's English column headers read as English; misspelt Arabic panel texts fixed
- The app bundle (Resources/i18n/app) follows the app: the English labels read as English (Coins charged, Percentage, Profit operation, Earned today, Invited today), the two texts of the empty earnings list, «كود», and the seven entries nothing looks up are gone; a test holds the feature's Arabic to one name for the code

## [1.2.40] - 2026-11-04
- A typed invitation code finds its owner through the base's number lookup (the ID; with the public-number add-on its number too): on a server without that add-on every code answered user_not_found
- The app Arabic bundle (Resources/i18n/app) is the app's own file again, in the words the screens use today; the redeem prompt key lost its typo
- The sentences of extract and the welcome-bonus claim say coins in both languages and use the app's verbs; their tests ask for Arabic through X-localization
- The panel's invitation pages ask for the country only where the Countries feature gives User one (the operations page of an invited user answered 500 without it)
- The module's tests follow the base: the stop switch test reads the kit's switch markup and takes the permission an installed server has, the switch guard test expects the 404 a closed feature's routes answer, the redeem unit test reads the module's lang folder and only addCode's body, the credit test checks new_gift only where the Gifts column exists, the edge scan lets the required features through; FEATURE.md describes the reply of extract and bonus claim

## [1.2.39] - 2026-10-31
- Extract and the welcome-bonus claim answer with a sentence (coins paid, or why nothing was: 422); the app Arabic bundle (Resources/i18n/app); the panel screens drop their injected styles and jQuery; feature name and description texts; ID in place of UID

## [1.2.38] - 2026-10-30
- Panel preview removed: tests follow it (no is_preview fixtures, no preview-surface tests)

## [1.2.37] - 2026-10-30
- Panel accounts have no username: the tests sign in and post an e-mail

## [1.2.36] - 2026-10-29
- The custom-settings screen is gone: this feature's code-expiry field lived there, and its own settings screen already has it

## [1.2.35] - 2026-10-29
- Neutral wording and comment cleanup from the final base review; no behaviour change.

## [1.2.34] - 2026-10-29
- Base clean-up round 9: animation formats moved to animated_media, guarded-key registry renamed, ledger settlement slots moved to wallet, dead base code removed

## [1.2.33] - 2026-10-29
- Base clean-up round 7: wording, helpers and wire keys the base owned, moved into the features

## [1.2.32] - 2026-10-28
- Base-clean: the admin_users / user_settings columns this feature owns are added by its own guarded migration; base text and lang cleanups

## [1.2.31] - 2026-10-28
- Base-clean: feature texts moved out of the base language files, small provider registrations

## [1.2.30] - 2026-10-27
- Base-clean round 5: schema baseline, replays, converge migrations, install fixes

## [1.2.29] - 2026-10-27
- Base-clean round 3: lang, scheduled commands, supervisor files, test names and base-only wording follow the features

## [1.2.28] - 2026-10-27
- Base-clean final pass: feature code and words that lived in the base moved to the features; lang, docs and fixtures follow

## [1.2.27] - 2026-10-27
- Base-clean integration: lang groups, users columns, portal vocabulary and config seams moved into the features

## [1.2.26] - 2026-10-27
- Base clean final merge: the feature calls, slots and moved classes of the base clean-up waves (no behaviour change).

## [1.2.25] - 2026-10-27
- Base clean: declares its protected settings keys (MoneyKeyGuardService::protect), owns the transfer floor, target rate key and withdrawal rate it used to read from Common; places region and country senders of official messages; room members scope
- User hub cleanup 10-27: macros, statistics, rooms tab and list slots moved to their features; call sites and tests follow
- Base clean wave A: ports, helpers and exceptions that only this feature used moved here from the base (namespaces and references updated).

## [1.2.21] - 2026-10-27
- The level card, the level-up message, the target message, the VIP grant message, the room-boom prize step and the UserCommon forwarders moved to their owners (no behaviour change)

## [1.2.20] - 2026-10-27
- The user_settings switches belong to their features: each declares its column (Database/user-settings-columns.json, UserSettingColumns), starts a new row at its default and answers its own key; the base keeps the row only.

## [1.2.19] - 2026-10-27
- VIP card questions via MembershipCard; DayCount/PackDuration/VipDuration split; messages of this feature moved out of the base CustomNotification (no behaviour change)

## [1.2.18] - 2026-10-27
- The invite-code switch of the me answer and the panel user answer is registered from here.

## [1.2.17] - 2026-10-27
- Models of this feature moved in from app/Models (namespaces only); the in-room data channel is carried here (RoomDataChannels).

## [1.2.16] - 2026-10-27
- The show-invite-code switch of the shared user form is drawn from here (users.form_field); parent-users registers its path with the account-deletion guard (user_account.path).

## [1.2.15] - 2026-10-27
- The Hindi, Indonesian, Turkish and Urdu language files and texts were removed; the base ships Arabic and English only.

## [1.2.14] - 2026-10-27
- Users balances renamed with no alias: users.di is users.coin_balance, users.coins is users.diamond_balance.

## [1.2.13] - 2026-10-27
- Answers the setting that hides the invitation code.

## [1.2.12] - 2026-10-26
- The race-test worker scripts and fixtures of this feature moved from tests/ into Modules/Invitation/Tests (same file names; only the paths changed).

## [1.2.11] - 2026-10-27
- Reads the wallet's classes from their new home (Wallet module) and keeps its tests in its own Tests folder: same code, new namespaces.

## [1.2.10] - 2026-10-26
- queue:retry messages say <uuid> again: failed_jobs.uuid is Laravel's column and keeps its name.

Every released version of this module, newest first. The date is the day the version was released; the notes are what a buyer reads.

## [1.2.9] - 2026-10-26
- Parent user card is the kit's profile header, the operation and user links are kit buttons, the stop switch has no box; no custom style left.

## [1.2.8] - 2026-10-27
- The public number of a user is uid (users.uuid renamed by the rollout migration 2026_10_28_000000); names, keys and texts that said uuid follow; no other change.

## [1.2.7] - 2026-10-26
- Its own texts (Arabic and English) now live in this feature's lang files instead of the base's.

## [1.2.6] - 2026-10-26
- The picture of a user is asked of the avatar place (App\Support\Avatar::of) instead of reading the profile row; same picture when the profile feature is installed.

## [1.2.5] - 2026-10-26
- The texts only this feature uses live in its own language files (moved from the base language files, wording unchanged).

## [1.2.4] - 2026-10-25
- Its tests moved into the module (Modules/Invitation/Tests) from the base's tests/ folder; same tests, no code change.

## [1.2.3] - 2026-10-26
- Re-signed after the base batches were merged together (the moved views, tests and places of this release); no behaviour change of its own.

## [1.2.2] - 2026-10-23
- The translation keys only this feature's code uses moved from the base's resources/lang/<code>.json into this module's Resources/lang/<code>.json (same texts, every language): the translator reads them while the feature is enabled, and a base installed alone carries none of them.

## [1.2.1] - 2026-10-23
- The user profile's invite code switch (`users/{id}/toggle-invite-code`, gate `invite-switch-users`) is this feature's own controller (`InviteCodeSwitchController`), registered by the feature instead of the base users screen; same uri, name, gate and answer.
- Requires `wallet@^1`: the coin ledger (`user_coin_logs`, the company wallets, the credit/debit services) is the wallet feature's since 2026-10-23 (owner decision: the wallet is not the base); a base installed alone has no ledger.

## [1.2.0] - 2026-10-22
- The "close the invitation code for all" switch (`stop_invite_code`) now sits on the invitation settings page (platform admins only), same URL and same stored key; it is gone from the base's user-settings screen. A fresh install seeds the key open (migration `2026_10_22_100000`), so the feature does not start with every invitation silently stopped.

## [1.1.0] - 2026-10-21
- Files of this module were changed by another feature's clean-r3 patch (a dashboard card, a port rename); re-signed. Behaviour is unchanged.
- Clean separation: nothing in the module is dead or borrowed any more.
- Five routes no app, panel or script ever called are gone: `parent-statistic`, `parent-user`, `create-code-invitation`, `invitations/earnings` and `invitations/earnings/{id}/claim` (the invitation screen uses the other six; extracting the commission is the one way to be paid it). Their controller methods, the claim logic behind them and `InvitationEarningResource` went with them.
- The old settings address `invitation-code` forwards (301) to `invitation-code/settings`; its own form wrote to the wrong store and is deleted.
- The invited user's card in the panel no longer shows level badges: the module touches no other feature now.
- Two columns nothing reads or writes are dropped, with a backup of any value they held: `user_code_invitations.code` and `user_earn_invitations.meta` (migration `2026_10_21_100000`, `down()` puts them back).
- Smaller: the redeem checks ask the database once instead of twice, unused imports and dead relations/traits are removed.

## [1.0.0] - 2026-10-18
- First release as a module of its own: the invitation code. A new user can enter a friend's code within 48 hours of signing up; the inviter earns a commission on that user's charges and both receive a join reward.
- Installs and removes with one command on an empty server; the panel pages (invitations log and settings) appear only while it is installed.
