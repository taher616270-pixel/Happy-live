# Changelog: targets

## [1.4.13] - 2026-12-17
### Update notes
- Needs base 1.1.3 or newer. New app build: no. Migrations: none.
- The units card of the host shows, for one unit, the amount the unit system pays him. After the coin price changed it showed another amount, worked out from the new price.
- A version of the unit settings without dollar amounts pays nothing for a unit, and the card now shows 0 for it.
- Nothing to do by hand.

### For developers
- Fixed: `UnitTargetStats::hostAmountPerUnit()` (`host_amount_per_unit`) reads the stored `unit_amount` of the version in force, as `UnitTargetSalaryRows::perUnitAmounts()` pays it, and `0.0000` for a version without amounts.
- Fixed: it no longer prices a `host_percent` version from the coin price of today, and no longer shows `unit_amount` for a version that pays nothing.

## [1.4.12] - 2026-12-17
### Update notes
- Needs base 1.1.3 or newer. New app build: no. Migrations: none.
- The description of the add-on and the name of its panel permission start with its one name, "Unit Target". They said "the agency targets".
- The Arabic messages of the unit system in the control panel are in standard Arabic.
- Nothing changes in how it works, and there is nothing to do by hand.

### For developers
- Changed: `Resources/lang/*/feature.php`: the description starts with "Unit Target:", and `browse_target_settings` names the permission with the add-on's name in English and Arabic. The value of the key `Browse agency target settings` in `ar.json` and `en.json` says the same; the key is kept.
- Changed: 38 values of `Resources/lang/ar.json` are rewritten in standard Arabic; their keys and placeholders are unchanged. `unit_target_percent_scale` no longer says "two decimals" next to `:scale`.
- Removed: the text key `Targets` from `ar.json` and `en.json`. Nothing of the add-on reads it, and its Arabic was a third name; the Agencies feature keeps its own copy of the key.

## [1.4.11] - 2026-12-16
### Update notes
- Needs base 1.1.3 or newer. New app build: yes. Migrations: none.
- Every Arabic text of the panel and the app names the add-on by its one name, and the units card of the app is titled "Unit Target".

### For developers
- Fixed: `Resources/lang/ar.json` translates `Unit Target`, `Unit target` and `Unit Target Policy` with the add-on's Arabic name (they said the plural).
- Changed: the app text `Units Target` is `Unit Target` (`TargetsStrings.unitTarget`, `Resources/i18n/app/ar.json`), with the Arabic name.

## [1.4.10] - 2026-12-16
### Update notes
- Needs base 1.1.3 or newer. New app build: no. Migrations: none.
- The add-on is named "Unit Target" everywhere, and its market page is in English and Arabic.
- New guide in English: what it does, its settings, and how to install and remove it.
- The word "Today" on the host's units card is shown in Arabic too.
- Nothing changes in how it works, and there is nothing to do by hand.

### For developers
- Changed: the add-on's name is "Unit Target" in `Resources/lang/*/feature.php` (Arabic too) and on the market page; the market slug `agency-unit-target` is kept.
- Changed: `UnitTargetLedger` is split into `UnitTargetProgress` (reads), `UnitTargetCarryReturn` (returns a carry on a switch) and `UnitTargetSalaryRows` (the earnings rows and the amounts per unit). Its public methods stay and call them. No change in what is paid.
- Changed: `appgo:backfill-target-app-share` writes its messages in English. The comments of `UnitTargetPolicy` are shorter; its code is unchanged.
- Changed: the data steps this package takes over from the base are recorded in `Database/migrations.inventory.json`; nothing runs again. Old notes that changed are in `CHANGELOG.amendments.json`.
- Added: the app text `Today` in `Resources/i18n/app/ar.json`. The card reads the base's `StringManager.today`, whose Arabic the base does not send to the app.
- Removed: `server/LISTING.md`, an old text of the market page. The market page is `server/market/listing.json`.

## [1.4.9] - 2026-12-06
- The target settings page shows the excess-diamonds switch and mode, the achieved-day hours and the weights from the settings table, where their writers store them and the excess-diamonds run, the mic-day timer and the payout read them. It read them from `settings.json`, which never held them on a client server, so a switch saved on showed off and a saved mode showed "do nothing". Test: `TargetSettingsShowWhatWasSavedTest`.

## [1.4.7] - 2026-12-03
- The days, weeks and months it counts come from `App\Support\Boundaries` (00:00 GMT, Sunday); it needs `base:boundaries@1`.

## [1.4.6] - 2026-11-30
- The language files `Resources/lang/ar.json` and `en.json` no longer hold the entry `" ": " "` (a blank key and a blank value: the translations importer refuses an empty one). Test: `TargetsLangFilesHaveNoEmptyEntryTest` fails on any blank key or blank value in any file of `Resources/lang`.

## [1.4.4] - 2026-11-26
- `UnitTargetStats`: its docblock no longer names the retired week settings (the week is Sunday to Saturday). No code change.

## [1.4.3] - 2026-11-21
- The ladder port no longer answers a level of any generation (`levelAboveInAnyGeneration`, `lastUnderUsdInAnyGeneration` removed with the agencies' last readers of them, agencies 1.8.24): every read of a level is of the ladder in force.

## [1.4.2] - 2026-11-18
- Fixes on the target pages:
- A level or the unit that pays the host $0.00 at the coin price (few diamonds, a high price) is refused, in words, on the host's percentage (agency_target_host_amount_zero, agency_target_unit_host_amount_zero, en and ar); one cent is a price.
- unit_target_payouts.target_rate_diamonds_per_usd records the coin's price the version was split at (its coin_rate), the coin's price now for a version typed in dollars; it read the old target rate nothing writes any more. A record only: the amounts are the version's.
- The roles that held the retired unit-target permissions (browse/create/edit-unit-target) without agencies.browse-target-settings / agencies.edit-target-settings lost the unit price with the old screen. Upgrade task ReportTheRolesThatHeldOnlyTheOldUnitPermissions writes them to the log (each role, what it held, what it lacks; a role holding '*' is not listed) and changes nothing: granting would widen them (the new ones open the levels, the system and the settings, edit is the ladder), so the admin decides each role.
- The ladder's export (PDF, Excel) names each level's value at the coin price its generation was split at and the host's, the agency's, the BD's (with the add-on) and the app's dollars (EXPORT_COLUMNS: value, host_usd, agency_usd, bd_usd, app_usd; the app's is the value less the three; a ladder typed in dollars has no value and no app share: a dash), escaped, in the pages' words.
- Tests: AgencyTargetSettingsPageTest::test_a_level_or_a_unit_that_pays_the_host_nothing_is_refused; UnitTargetGiftPathTest (a completed unit records the coin price its version was split at / the coin price now); ReportTheRolesThatHeldOnlyTheOldUnitPermissionsTest; TargetExportReadsCurrentLadderOnlyTest (the value and the four amounts, escaped).

## [1.4.1] - 2026-11-18
- The ladder's export (PDF and Excel) reads columns[] as a whitelist (AgencyTargetSettingsController::EXPORT_COLUMNS: target_no, diamonds, hours, days): an unknown name is dropped, each once, in the order asked, none known gives the four.
- The PDF is a response (response($pdf->output()), application/pdf, an attachment named target_data_<date>.pdf); it was mPDF's own download, header() and echo past Laravel (no middleware on it, no test could read its headers). A failure is reported to the log and the admin reads agency_target_export_failed (en, ar; SafeRefusal for our own words), not the engine's message with its paths. The view prints the four columns only, escaped (it reads EXPORT_COLUMNS itself, whoever renders it); the percentage columns (usd, agency_share, db_percentage priced a percentage at the old target rate, wrong for the dollar amounts the engine pays) and the raw `echo $target->$column` are gone, with the reel/moment parts nothing read.
- Tests: TargetExportReadsCurrentLadderOnlyTest::test_the_export_reads_the_known_columns_only_in_the_order_asked, test_the_pdf_is_a_response_named_as_a_download_with_the_four_columns, test_a_pdf_that_fails_is_logged_and_says_so_in_our_words, test_the_pdf_view_renders_the_known_columns_only; TargetPdfPaintsWithThePanelColoursTest paints the four.
## [1.4.0] - 2026-11-18
- The target pages ("choose the system in one place, set each system inside its own"): three pages under Agencies - Target System (the levels or the units, nothing else; the switch keeps its confirmation and carry, and refuses a system that cannot pay: no ladder, no unit price), Target Levels (the ladder only) and Target Units (the unit price only). Target Settings keeps what the target is measured with, last in the section.
- The owner's pricing (11-11 evening, confirmed 11-18): a level or a unit is its diamonds, their dollar value at THE coin price (CoinRate - a gift's coin is a host's diamond, 1:1) and the host's, the agency's, the BD's (with the add-on) and the app's percentages of it, together 100. The dollars are worked out on save (Support\TargetSplit) at the price of that moment, kept with what was saved (target_generations.coin_rate, unit_target_policies.coin_rate; migration 2026_11_18_200000), and written into the amounts the engine already pays from: one way money is paid, no price read when it is. The host in whole cents, the agency and the BD at four decimals, each cut down; what the cuts leave is the app's (recorded with the level or unit, paid to nobody). No coin price: nothing is priced, the pages say so and refuse to save.
- A ladder or unit price saved in dollars before keeps paying as saved; its page reads its percentages off its amounts and says so (saving converts it). A unit version of the percentage shapes before 11-11 still prices no unit: the units page says there is no unit price in force and shows what it held, for reading. Nothing is converted by itself.
- The target's own diamonds-per-dollar rate is gone from the panel (the tab and its writer: there is one price). Its readers stay for what was recorded under it.
- The old unit screen's URL lands on the units page, its switch on the system page; the old target page's URL on the levels page.
- Tests: AgencyTargetSettingsPageTest (the pages, rewritten), UsdModelReviewProbesTest, UnitSwitchConfirmedClosesOpenRowsTest, AgencyTargetTabConsolidationTest, UnitTargetPolicyTest moved onto them.
- The old unit screen (admin/unit-target) is retired: it was a second writer next to the pages - a unit price in dollars with no 100% rule, and a system switch. Its URLs stay and write nothing: a visit lands on the units page, a post to its form is refused there, a post to its switch on the system page. Its three gates (browse/create/edit-unit-target) are retired; the old screens' sidebar rows (unit-target, targets) leave an old server's menu with their role bindings (migration 2026_11_18_210000; a row the owner arranged stays).
- Tests: AgencyTargetTabConsolidationTest (the old URLs, the refused posts, the old rows leave), UnitTargetPolicyTest (the model cases kept, written through the model; the old form's and switch's own cases gone), PanelUserModelIsNotGuaranteedTest (the pages under a vendor-model session), UnitTargetPolicyTruncateTest.

## [1.3.7] - 2026-11-18
- With the unit system live, a save of the target page that carried an empty level table read as a ladder change - an empty generation started, the ladder in force was wiped and its open windows closed. A ladder in force is never emptied from the page: refused on the levels, in words (agency_target_settings_ladder_cannot_be_emptied, en and ar), and nothing is written.
- Tests: AgencyTargetSettingsPageTest::test_an_empty_level_table_never_wipes_the_ladder_in_force.

## [1.3.6] - 2026-11-18
- The target page's permission (agencies.browse-target-settings, the Targets' own) names itself in the Targets' own words (targets::feature.permissions.browse_target_settings, en and ar): its name resolved in the agencies' words, which the feature permissions ratchet refuses for a Targets permission (r8, 11-18).
- Tests: TargetSettingsPageIsTheTargetsTest reads the route's controller without its leading backslash.

## [1.3.5] - 2026-11-18
- Requires agencies@^1.7.96 (the agencies' TargetLadder port), not ^1.

## [1.3.4] - 2026-11-18
- `delete-target` (a level's generic delete) is declared here, the same name, legacy; a migration moves its ownership record from the agencies with the page's two (one transaction, a third owner stops it, down gives it back).
- Tests: TargetSettingsPageIsTheTargetsTest checks delete-target here, the four retired names gone and retired, the migration's three records; the permissions baseline counts 4 unnamed legacy permissions here (was 3).

## [1.3.3] - 2026-11-18
- GET admin/targets (the old target page's URL, embedded or not) lands on the target page (oldTargetPage) now that the agencies' TargetController is gone.
- Tests: TargetSettingsPageIsTheTargetsTest +1 (the controller and its routes are gone, the old URL lands here); AgencyTargetTabConsolidationTest follows (the embedded URL lands here too; the embedded grid's refusal test is gone with the grid).

## [1.3.2] - 2026-11-18
- On a phone "add level" keeps its own row and the two exports sit side by side under it - they wrap together in one kit container (pnl-actions), PDF first in the reading direction. The desktop is as it was.

## [1.3.1] - 2026-11-18
- The target page has "Export PDF" and "Export Excel" (kit buttons beside "add level", shown once a ladder is saved): the ladder in force with the columns that still read right under the dollar amounts (level, diamonds, hours, days). The downloads, Exports\TargetsExport and the pdf view moved here from the agencies' TargetController with the same URLs and route names; they ask the page's own guard (a platform admin with agencies.browse-target-settings). Words: agency_target_settings_export_pdf / _excel (en, ar).
- Known, not changed: the export's percentage columns (usd, agency_share, db_percentage) still price by the retired percentage model; the buttons do not ask for them.

## [1.3.0] - 2026-11-18
- The target settings page is this feature's - Http\Controllers\Admin\AgencyTargetSettingsController, its views (targets::agency_target_settings and two partials), its words (agency_target_settings_*, en/ar), its screen (admin-agency-target-settings), its menu row (Agencies > Target Settings) and its permission (agencies.browse-target-settings: the same name, so the roles' grants still name it - declared legacy, it is not targets.-prefixed). Migration 2026_11_18_100000 moves the agencies' records of the row and the permission in feature_panel_rows to Targets (a record of a third feature stops it; down gives them back). The page still writes the agencies' settings of the measure tabs (hours_days...) and settles the open windows through the agencies' LadderChangeSettlement.
- Tests: TargetSettingsPageIsTheTargetsTest (the route's controller, the views and words, the manifests; the migration moves the records, twice is once, down gives them back; a third owner stops it). Bd's BdListInTheAgenciesMenuTest applies the Targets manifest too.

## [1.2.0] - 2026-11-18
- The ladder of levels moves here from the agencies - Entities\Target, Entities\TargetGeneration, Entities\TargetEdit, Console\BackfillTargetAppShare, Console\BackfillTargetGeneration, Console\ConvertTargetsToUsdAmounts (registered by this provider), and Services\EloquentTargetLadder, bound here to the agencies' port Modules\AgencyApp\Contracts\TargetLadder. The tables stay the agencies' (their migrations are the agencies'). Old names (the agencies' and the older app's) are aliases in Support\MovedClasses. A level's delete permission ('target') is registered here.

## [1.1.3] - 2026-11-16
- The target is one page (agencies' `agency-target-settings`). `admin/unit-target` (no `embed`) and the old switch writer (`unit-target/switch`, which no page posts to any more: the agency settings card is gone) answer with that page. Tests: AgencyTargetTabConsolidationTest keeps the URL and writer cases (the page cases of the removed card are gone); UnitSwitchConfirmedClosesOpenRowsTest walks the confirmed switch with an open row on the target page's own form; UnitTargetPolicyTest follows the redirect.

## [1.1.2] - 2026-11-15
- `UnitTargetLedger::isEligible` reads the membership only (`agency_id != 0`), the same gate as the tiered pass since agencies 1.7.66: a member labelled 3 was paid by the tiered system and refused by the units. UnitTargetEligibilityFollowsTheMembershipTest (in the agencies' tests).

## [1.1.1] - 2026-11-11
- The switch carry: (A) the settlement of one host takes the counter's lock as its FIRST read (right after the queue row is claimed), and an accrual asks "was this gift carried already?" under that same lock, inside its transaction - a gift that committed between the settlement's window read and its seed counted twice (45,000 sent, 50,000 counted; sixteen workers 58,000 -> 73,500). (B) two switches at once: the setting row is materialised and locked inside the switch's transaction, the live system re-read under the lock; a switch that another one already made is a no-op, one that finds the system moved elsewhere is refused (`unit_target_switch_moved_meanwhile`). Two tests with worker processes join the module; SwitchCarryConcurrentGiftsTest releases its gifts on both sides of the switch instant and refuses a run with no gift on either side. The counter lock is the settlement's FIRST read: a plain read before it fixed the snapshot before the lock and the window read could not see an accrual that committed while the lock waited (+7,000 measured).
- A percent-shaped policy version derives its amounts only at a rate an admin actually set: with the 1.0 fallback live nothing is derived, the version carries no amounts and cannot be switched to.

## [1.1.0] - 2026-11-11
- The owner's pricing model: a unit pays the host, the agency and the BD absolute dollar amounts (unit_amount, agency_amount, bd_amount; additive columns), no percentages and no app share. A version written in a percent shape has its amounts derived once when it is saved; a stored version without amounts cannot be switched on and prices no unit. The BD amount is owed only where the BD add-on is installed and the agency has a BD.

## [1.0.39] - 2026-11-11
- Money review fixes: a host whose returned carry no sweep has scored yet is queued and settled on a switch back to units (his window is opened under the tiered rules first); without the BD add-on a unit books no BD commission; the unit policy is read under the counter lock (a snapshot taken before it left the wallet row of a parallel gift unseen); a gift sent in the second of a reconciliation seed is treated as carried. Real-process race test of six gifts against the switch.

## [1.0.38] - 2026-11-11
- A gift accrual that arrives after the switch reconciliation already carried its diamonds (a redelivered or retried job) is dropped, not counted twice; SettleTargetSystemSwitch and ReconcileTargetSystemSwitchCarry are kept in failed_jobs for replay. App kit re-signed on the current app tree.

## [1.0.37] - 2026-11-11
- A switch of the target system loses no diamonds: tiered -> unit carries each host's unachieved window diamonds into the unit counter and pays the units they complete at once, at the policy in force at the switch; unit -> tiered returns the unpaid remainder to the window open at the switch. New table f_targets__switch_hosts: one row per host per switch (pending/done/failed/superseded), a failed host goes to the unsettled-hosts review list; a reconciliation pass (ReconcileTargetSystemSwitchCarry) tops up diamonds still queued at the switch. No API change.

## [1.0.36] - 2026-11-10
- Texts only: the keys that several features carried with the same text (and the same spelling mistakes) are defined once, right, in the base (resources/lang); this feature drops its copy of earnings_transfer_enabled. The panel and the API read the same texts from the base. No behaviour change

## [1.0.35] - 2026-11-04
- Code only: no colour-like text left in the views (numbers in a comment read as a hex colour).

## [1.0.34] - 2026-10-30
- No injected style or script on the unit target pages (?embed=1 is the kit's); the app's Arabic texts are in Resources/i18n/app/ar.json
- Follows the move of the wallet helpers (namespace of the dollar classes)

## [1.0.33] - 2026-10-30
- Panel preview removed: tests follow it (no is_preview fixtures, no preview-surface tests)

## [1.0.32] - 2026-10-30
- Panel accounts have no username: the tests sign in and post an e-mail

## [1.0.31] - 2026-10-29
- Clean-up: animation formats moved to animated_media, guarded-key registry renamed, ledger settlement slots moved to wallet, dead base code removed

## [1.0.30] - 2026-10-28
- Base-clean: remaining feature texts moved out of the base language files

## [1.0.29] - 2026-10-28
- Base-clean: feature texts moved out of the base language files, small provider registrations

## [1.0.28] - 2026-10-27
- Clean-up: schema baseline, replays, converge migrations, install fixes

## [1.0.27] - 2026-10-27
- Clean-up: lang, scheduled commands, supervisor files, test names and base-only wording follow the features

## [1.0.26] - 2026-10-27
- Base-clean final pass: feature code and words that lived in the base moved to the features; lang, docs and fixtures follow

## [1.0.25] - 2026-10-27
- Base clean final: public files, lang keys and helpers of the feature moved here from the base (no behaviour change).

## [1.0.24] - 2026-10-27
- Base clean final merge: the feature calls, slots and moved classes of the base clean-up waves (no behaviour change).

## [1.0.23] - 2026-10-27
- Base clean-up (group B): the ports, events and resources of this feature that sat in the base now live here, and the features that read them take their inert stand-ins from this feature's Ports::fallbacks(); no behaviour change.
- Base clean: declares its protected settings keys (MoneyKeyGuardService::protect), owns the transfer floor, target rate key and withdrawal rate it used to read from Common; places region and country senders of official messages; room members scope

## [1.0.21] - 2026-10-27
- Reads the target diamonds-per-USD rate from the agencies feature's TargetDiamondsRateService instead of the base helper that forwarded to it. Same number.

## [1.0.20] - 2026-10-27
- Tests that named this feature moved in from tests/ (namespaces and paths only).

## [1.0.19] - 2026-10-27
- The Hindi, Indonesian, Turkish and Urdu language files and texts were removed; the base ships Arabic and English only.

## [1.0.18] - 2026-10-27
- Its words (lang keys) moved here from the base language files.

## [1.0.17] - 2026-10-26
- The race-test worker scripts and fixtures of this feature moved from tests/ into Modules/Targets/Tests (same file names; only the paths changed).

## [1.0.16] - 2026-10-26
- queue:retry messages say <uuid> again: failed_jobs.uuid is Laravel's column and keeps its name.

## [1.0.15] - 2026-10-27
- Merge of parallel releases of this feature; the notes below are kept as written.

## [1.0.14] - 2026-10-27
- The policy form note is a kit notice.

## [1.0.13] - 2026-10-27
- The repeated inline looks use the kit's helper classes.

## [1.0.12] - 2026-10-27
- The unit system switch notice is a kit card with kit alerts; inline styles left the policy screen.
- Holds the old names of its moved classes.

## [1.0.11] - 2026-10-27
- The public number of a user is uid (users.uuid renamed by the rollout migration 2026_10_28_000000); names, keys and texts that said uuid follow; no other change.

## [1.0.10] - 2026-10-26
- Its own texts (Arabic and English) now live in this feature's lang files instead of the base's.

## [1.0.9] - 2026-10-26
- The texts only this feature uses live in its own language files (moved from the base language files, wording unchanged).

## [1.0.8] - 2026-10-26
- Re-signed after the base batches were merged together (the moved views, tests and places of this release); no behaviour change of its own.

## [1.0.7] - 2026-10-24
- The artisan commands and comments say appgo: now (backfill and config-check commands, docs); same behaviour.

## [1.0.6] - 2026-10-23
- Its replay wrappers load the replay helper from database/migrations/support/ by path (it ships with the migrations; a migration names no app code).

## [1.0.5] - 2026-10-23
- The translation keys only this feature's code uses moved from the base's resources/lang/<code>.json into this module's Resources/lang/<code>.json (same texts, every language): the translator reads them while the feature is enabled, and a base installed alone carries none of them.

## [1.0.4] - 2026-10-23
- Replays, on this feature's tables only, the base migrations of after its first create that touched those tables on a build with every module on (index fixes, user id widenings, double-to-decimal/bigint conversions, dead schema drops): a feature installed later on a base installed alone gets the same schema. A no-op on every server that already had the feature and on a build with every module on.

## [1.0.3] - 2026-10-23
- Requires `wallet@^1`: the coin ledger (`user_coin_logs`, the company wallets, the credit/debit services) is the wallet feature's; a base installed alone has no ledger.

## [1.0.2] - 2026-10-22
- The unit-target system switch page (`targets::unit_target_system_switch`) moved here from the base's views; only `UnitTargetPolicyController` draws it.

## [1.0.1] - 2026-10-21
- Clean separation: unused imports and the scaffolding (`package.json`, `webpack.mix.js`) removed; the module names only the core (pinned by `AgenciesFamilyBoundaryTest`). Behaviour is unchanged.

## [1.0.0] - 2026-10-20
First version as an add-on of `agencies` (the unit target system lived in `app/`).
- Entities, services, jobs, observer, commands, admin controllers and the unit target API route moved from the base into `Modules/Targets`.
- New port `App\Contracts\UnitTargets` (+ `NullUnitTargets`): the agencies feature and the gifts ask it instead of naming the unit target classes. Without the add-on the system is always `tiered`.
- `GET agencies/unit-target` moved to `Modules/Targets/Routes/api.php` (same uri, same middleware; plus the new `appFeatureEnable:targets` switch).
- `unit-target:prune-accruals` and its schedule are registered by the add-on's provider (the Kernel no longer lists them); the observer of `UnitTargetSystemChange` is registered by the provider (no row in `config/feature_observers.php`).
- 12 migrations moved into the module with the same names and bytes.
- Panel: the `unit-target` screen (admin and preview rows) moved from `config/portal_screens.php` into `slots.panel_screens`; their paths left `core_screens`. 3 permissions (browse/create/edit-unit-target) are in `panel_permissions` / `panel_menu`, with a record migration for servers that already have them and a switch row (`app_features.targets`) that takes the status of agencies on a server that already ran the add-on.
- The command `targets:close-window` is now `agencies:close-target-window` (the slug `targets` owns the artisan namespace `targets:`; the command is the agencies engine's, in the agencies module); the old name stays as an alias (cron lines and runbooks keep working).
- App: the unit card moved to `features/targets`.
