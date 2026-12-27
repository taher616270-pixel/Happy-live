# Changelog: agencies

## [1.8.52] - 2026-12-03
- The week of the agencies' target is the week of `Boundaries` less the days already inside a weekly window that was closed and paid (`TargetPeriod::weeklyBounds`): a day is paid once whatever order the code and the cutover reached a server in. Tests: the Thursday timeline of a Saturday server, a window closed by two processes, and the weekly window asked only from `TargetPeriod`.

## [1.8.51] - 2026-12-03
- Every day, week and month this feature counts comes from `App\Support\Boundaries` (00:00 GMT, Sunday, the 1st), the one definition the ranking and the host level read too (owner: one time for everything; the XD report: the target and the ranking started the week on two different days). `TargetPeriod::bounds` asks it; 107 hand-made `startOfWeek()` / `startOfDay()` / `Carbon::today()` / `toDateString()` lines in 33 files moved; the 5 crons say `->atUtcDay()`. Requires `base:boundaries@1`.
  - The floor of the settled weekly windows (`target_earning_window_closes`) and the four `target_week_*` keys are no longer read: the week that was open when the Sunday week shipped is the one `week_cutover` setting the upgrade writes (it ends on its own old edge, and the first new week takes the days up to a Saturday: 8 days on a Saturday-to-Friday server). Nobody's shown number moves.
  - `salary:freeze-legacy-week` is gone (its keys are read by nothing, and `RetireWeekSettings` no longer waits for its mark). The entries below that name it describe the releases that shipped it.
  - Tests: the weekly windows of a Monday and a Saturday server, no gap and no overlap, the target and the host level take the week `Boundaries` gives; the engine pays the open Monday week once and the settled days of Nuo's week are not counted again.

## [1.8.50] - 2026-12-02
- The name a user reads for the position rewards is "Role Earnings" / «مكتسبات المناصب» (grid button, labels); the market listing holds it as a setting line of the agencies page (the Milestones and Role Rewards add-on lines are gone from the add-ons). Refs voice-room/meow-live-backend#1345.

## [1.8.49] - 2026-12-01
- The host's own centre (`POST /api/agencies/host-reports`, the "Agency Center" page of a host) said "Could not load" on a client's server (Snapy) and left nothing in the log to explain it:
  - A failure inside the report (a missing table or column, a module that is not installed) was a bare 500 with no log line of its own. It is now logged whole (class, file, trace, user and agency) and answers `407` with the generic message (the exception's words never reach the host), like `agency_data`. The `422` for salary distribution ratio settings that do not add up to 100 (`earnings_distribution_ratio_misconfigured`) still answers with its own words, also when it is raised by the report itself.
  - The app sends the month it builds from "2026 / 12" as " 12": checked, the global `TrimStrings` middleware already takes the space off before the month is checked, so this was not the cause and no code was added; a test now pins it (a month with spaces is taken, a real bad month like 13 or `1 OR 1=1` is still refused).
  - The report of the current month ran to the month's last day (zero rows for the days to come): month and year are text in the request and the clock's are numbers, and the compare was strict. It now stops at today. A past month still runs to its last day. The pin `host_reports_monthly.json` is recorded again for it (15 days of the world's 2026-10-15, no longer 31).
  - Tests: `HostReportsFailureMonthAndLastDayTest` (6): a failing ladder is logged whole and answers 407 with none of its words; the ratio refusal raised by the report itself keeps its 422; a month with spaces is taken; a bad month with spaces is still refused; the current month stops at today; a past month runs to its end. (The month-with-spaces tests pass on the old code too: they pin what the middleware already did.)
  - `FEATURE.md` (the text the market shows under "Use this feature inside yours") is now in English, with the same sections.

## [1.8.48] - 2026-12-01
- App: the stars and heroes lists of an agency and the visitor's agency page show the name, the id and the place, no longer each person's diamonds (rank without other people's numbers). (1.8.47 is the handover build's number, not ours.) / قوائم نجوم وأبطال الوكالة وصفحة الزائر بتعرض الاسم والآيدي والمركز من غير رقم الماس لكل شخص.

## [1.8.46] - 2026-11-29
- Adam's second review of the visitor's page: `is_join_request` is true only for a request still waiting (`status = 0`), in `agencies/show` and in `agencies/filter` alike. A request that was answered, or that ran out (status 2 after 24 hours), no longer hides the join button while the server accepts a new one.
  - Tests: `AgencyPublicShowTest` +3 (a log of another month of this year, worth more, is no star: the mutant that dropped `whereMonth` had lived; a ran-out, an accepted and a waiting request in `show`; the same in the list).

## [1.8.45] - 2026-11-29
- Adam's review of 1.8.44 (the visitor's agency page):
  - `agencies/show` built `star` from every gift log of the agency since its first day, and read each log's receiver by itself (3 logs: 30 queries, 43: 66). It now asks the month of the list (`TargetMonth::ofRequestOrNow`, the same month `agencies/filter` shows) and groups it in SQL (`GROUP BY receiver_id ORDER BY SUM(giftPrice) DESC LIMIT 5`), the five receivers loaded together: the number of queries no longer grows with the logs, and the page and the list show the same stars.
  - `is_join_request` is asked for the viewer in the query when the requests were not loaded (`AgencyRosterFields::joinRequested`), the list keeps its loaded relation; a request of somebody else is not the viewer's (a test covers it: the mutant that dropped the `user_id` condition had lived).
  - `agencies/filter` and the agency read (`findById`) load `country` with the page, no longer one query for each agency of it (up to 50).
  - Tests: `AgencyPublicShowTest` +5 (last years logs are no stars, the five best receivers of the month in order, the queries do not grow with the logs, a join request of somebody else, one read of the countries for the list).

## [1.8.44] - 2026-11-29
- The visitor's agency page (owner 11-27 design, item 56): `GET api/agencies/show?id=` for a user who is no member of the agency (the page opened from a profile) now answers `country: {name, flag}`, `admins`, `star` and `is_join_request`, and `agencies/filter` answers `country` too. `star` and `admins` are visible to the visitor on this path because they already are visible to every user in `agencies/filter` (and in `agencies/admins|stars`, `agencyRosterIsPublic`): the visitor's page and the list now show the same. The agency's phone, its month's target, its members, the owner's phone and every earning stay out (the answer is still a whitelist). The `star` list and the country are built in one place (`AgencyRosterFields`) for the two answers.
  - The app's texts of the page (`Resources/i18n/app/ar.json`): About this agency, Agency management, Agency members, Agency managers, Agency country, Waiting for a star, View all stars, Hosts agency, Shipping agency.
  - Tests: `AgencyPublicShowTest` (the whitelist gains the four keys; +2: country, admins and the join state with nothing private riding along, and no country answers null; the key list that must stay out grows by `total_members`, `leave_mode`, `earning_usd`, `achieved_diamond`).

## [1.8.43] - 2026-11-29
- The Reports page sits before "Agency Settings" in the Agencies section (owner rule 11-05: a section ends with its settings page; Gamal's review of 1.8.42). The manifest lists `reports` before `agency-settings`, and the upgrade task `MoveTheReportsPageIntoAgencies` applies `PanelSettingsLast` after the move, so a server that already has the page after the settings gets it before them (the rows the admin arranged stay).
  - Tests: MoveTheReportsPageIntoAgenciesTest +3 (the settings page is the last one in the section after the move, a role that sees the section and the page is linked once and one that sees only the section is not given the page, the manifest lists the settings page last).

## [1.8.42] - 2026-11-29
- The Reports page (`reports`: the host report and the agencies report with their Excel exports) is an agencies page (owner 11-29): its menu row sits at the end of the Agencies section as `Agencies & Hosts Reports` (`تقارير الوكالات والمضيفين`), and the section Reports, which held only it, is gone from the manifest. The route, the permission `browse-reports` and the page are unchanged; no data or table is touched.
  - Upgrade task `MoveTheReportsPageIntoAgencies`: on a server that has the old menu the same row moves (same id, so role links and the panel record stay), takes the new title only while it still reads `Reports`, the roles that see it are linked to the Agencies section too, a row the admin arranged (`arranged = 1`) is left, and the old section is removed only when empty.
  - Tests: MoveTheReportsPageIntoAgenciesTest (7).

## [1.8.41] - 2026-11-28
- `WhatsApp Number` reads `رقم WhatsApp` in Arabic, as the base text (Ammar 37cefcf3a0: `GlossaryTest` keeps `WhatsApp` in English; `ServerOnlyAppTextsTest` wants the module text to equal the base). No code change.

## [1.8.40] - 2026-11-27
- Arabic for five keys the app reads and the server had none for: `Daily Data`, `Weekly Data`, `15 Days Data`, `chart`, `WhatsApp Number` (app `i18n_coverage_test`, agency count 0). No code change. `BD` and `BD ID: {id}` already have their lines in Bd (English by design, technical terms).

## [1.8.39] - 2026-11-26
- The week is Sunday to Saturday on every server (owner 11-26, #1314), and the week that is open at the switch is paid once. `TargetPeriod` weekly is `Carbon::SUNDAY`..`Carbon::SATURDAY` and reads no setting. Two guards for the switch:
  - the cutover: the one-off `salary:freeze-legacy-week` (dry run unless `--apply`) reads the old week start through `App\Support\LegacyWeekSetting` and writes `target_week_legacy_start`, `target_week_open_start` and `target_week_cutover`: the window open at the switch keeps its old start (the salary row is keyed by its window start) and runs on to the Saturday before the first Sunday (7 to 13 days, paid once); before it the old weeks are what they were;
  - the floor (Mariam 11-26): a day inside a weekly window already settled (`target_earning_window_closes`, status closed) is in that window, and no weekly window starts before the day after it. So the code going live before the freeze ran pays no settled day again (Nuo: 11-21..11-27 settled on 11-28; the Sunday week of 11-28 would have started on 11-22). The ledger is read at most once a minute per application and forgotten when a window closes.
  - The old week start: the backup of the retired settings, else the live row; with nothing stored the salaries' old week was Sunday (the old TimeHelper's default, not LegacyWeekSetting's Monday, which is the ranking's: Mariam 11-26), so there is nothing to freeze. On a weekly agency target the old window before the open one must be settled (`target_earning_window_closes`), or the freeze refuses and writes nothing (run `agencies:close-target-window` first).
  - Late, nothing moves (Mariam 11-26, P1): a cutover is written only while the open old window began after the code reached the server (the modified time of `App/Support/FixedWeek.php`, or `--deployed-at`) and, on a weekly agency target, only while `TargetPeriod` serves that same window start; otherwise the Sunday weeks and their floor already govern and the mark is written alone (a freeze run a week late on a Monday server would have moved the key of 11-29 to 11-30 and paid two days twice).
  - The host level's old week was Monday on every server: the freeze writes its own `target_week_host_level_open_start` (the Monday of the week open at the freeze, not when late), whatever the salaries' week was (P2).
  - A second run finds the mark and writes nothing, not even a new time (P3).
  - The freeze mark `week_freeze_done_at.salary` (RetireWeekSettings waits for it and the ranking's) is written with `--apply` only, inside `SensitiveKeyGuard::withGuardedKeyWrite`, in the same transaction as the three keys (alone on a server with nothing to freeze), as the UTC time `Y-m-d H:i:s`. The three keys are protected (`SensitiveKeyGuard::protect`): only the command writes them.
  - The settings defaults seeder no longer plants `week_start` / `week_end`, and no file of the feature names them.
  Order on a server: deploy, `salary:freeze-legacy-week` (dry run, then `--apply`), the ranking's freeze, then `deploy/oneoff/retire-week-settings.php`. Tests: `AgencyTargetPeriodWindowsTest` (Sunday week, Monday and Saturday servers, every day in one window, the floor with and without the freeze), `AgencyTargetPeriodEngineTest` (the open Monday window is one row; the days of a settled week are not counted again by the next window, with and without the freeze), `FreezeLegacyWeekCommandTest` (the keys, the mark, dry run, a Sunday server, one transaction), and the tests that wrote `week_start` run on the fixed week.

## [1.8.38] - 2026-11-26
- A charge agency is the payment gateways' to settle, not this feature's (Fady's three red PG tests; Youssef 11-26). `AgencySettler` and the gateways' `ChargeAgencyAccountSettler` both settle the subject `agency` on the one `agencies` table; the agencies' ran first, recorded a charge agency's coins under its own key (`forfeit:agency:<id>:1:agencies:agency_coins_<id>`) and zeroed them, so the gateways' settler found nothing and its line (`forfeit:agency:<id>:1:payment_gateways:charge_agency_<id>_coins`) was never written. Nothing was paid twice or lost: one of the two lines was written, under the agencies' name. Now `AgencySettler` reads `type` and leaves a charge agency (`type = 2`) alone; every other type (an odd one too) is settled here as before. `AgencySettler::gone()` answers false for a charge agency (a late settling of the agencies never opens on one); a row removed for good is still gone. The user of `wallet.record_forfeit` is null in the agency's settling and its late credit (the line is the agency's own account; the wallet does not read it). The lines already written stay as they are. Test: `AgencySettlerLeavesChargeAgenciesToTheGatewaysTest` (both settlers registered, the real ledger, either order); the agency's stand-in tests and the `settler` pin name the user null.

## [1.8.37] - 2026-11-26
- No agency without a BD, and no default BD (owner 11-24): with the BD add-on the agency's BD box is required on the platform admin's form and on the portals' twin, and a save that would leave the agency without one (an empty box, or a posted-but-empty one on edit) is refused on the box with `agencyapp::dashboard.an_agency_needs_a_bd` ("make the BD first"), ar and en. Nothing falls back to a default BD any more: `defaultFallbackBd()`, the `AssignsTheDefaultBd` trait on `Agency` (it handed every agency saved with no BD to the default one) and `AgencyBdAnswers::theDefault()`/`assignDefault()` are gone, and so are the help that named the default BD (`agency_form_bd_optional`) and the "no default BD" sentence (`agencyapp::dashboard.no_default_bd_to_transfer_agencies`, and its lang-moves entry). Without the BD add-on there is no box and the agency is saved with no BD, as before (`AgencyNeedsABd`). Test: `AgencyFormBdPickerTest` (an empty box refused even with a row still marked default; clearing the BD of an agency refused, it keeps its BD).

## [1.8.36] - 2026-11-24
- Owner 11-24: the agency prizes are the ranking's (the Agency board of 1.8.35), with no copy left. The old tribe rewards add-on (`tribe_reward`, Modules/TribeReward) is removed with its code: its periods, places and prizes, its own agency ranking, `AgencyTribeRewardJob`, `TribeService`'s distribution, its API (`tribes/general`, `tribes/ranking`, `tribes/rewards`), the members' send button (`agencies/rewards/{id}/send`) and its three panel screens. Its tables stay as they are (no DROP; they were empty on every client). Its nine migrations moved, same names and bytes, to `database/migrations/retired/tribe_reward/` (inventoried, never run). Its 15 gates are retired from this feature (`RETIRED_TRIBE_REWARD_PERMISSIONS`). The upgrade task `RetireTheTribeRewardAddOn` closes its switch row (never deletes it), turns TribeReward off in modules_statuses.json, and removes its menu row (Tribe Periods) with its role links and the add-on's panel records; the section Other stays. `HostGiftReads::totals` / `totalsPage` (read only by the add-on) are gone. The slug stays reserved. Tests: `TribeRewardIsGoneTest`, `TribeRewardGatesAreRetiredTest`, `RetireTheTribeRewardAddOnTest`.

## [1.8.35] - 2026-11-24
- The Agency board of the ranking prizes (owner 11-24: the agency prizes are the ranking's, paid by the one prize engine, with no copy of their own). The feature registers the board only: `RewardBoards::register('agency', …)` from the provider (`AgencyAppServiceProvider::registerRewardBoard`, nothing and no error on a server without the ranking prizes; `Support/AgencyRewardBoard`), and pays nothing itself. The order is the agency board's on the screen (`RankingRepository::rewardBoard('agency')`: the gifts the agency received in the period, ties ordered like the screen), with a deleted agency left out. A row names the agency's owner (`app_owner_id`) as `user_id` and nothing else, so the prize goes to the owner's bag. An agency with no owner, or whose owner is gone, keeps its place and nobody is paid for it. `optional`: `ranking@^1.5.3` (the first Ranking whose rewardBoard serves the agency section), `ranking_rewards`. Test: `AgencyRewardBoardTest`.

## [1.8.33] - 2026-11-23
- Arabic: the key `Agency name` said "اسم الوكيل" (the agent) and now says "اسم الوكالة" (the agency). The rest of the module's Arabic (`lang/ar.json` and `lang/ar/*.php`) was read through: spelling (ة for ه, hamza, "الفيديو", "المضيفين", "وجه البطاقة", "مصيفين"), the panel's Egyptian sentences (the pending-edits, negative-balance, target-share and unit-target texts) written in standard Arabic, doubled and stray spaces, and the API messages' hamza and ة. Values only: no key was added, removed or renamed.

## [1.8.32] - 2026-11-23
- Yousef's review (515): the owner's top-up of a shipping agency from this panel (`ShippingAgencyChargeAction`) asked the amount typed again above the wallet's figure (1e12) while every other admin charge asks above `AdminChargeConfirm::CONFIRM_ABOVE` (1e9): one coin above 1e9 got no question here and the engine refused it a step later with a bare "not allowed". The door reads `AdminChargeConfirm` now (422 on `confirm_amount`; with the same amount typed again it goes through). Test: `ShippingAgencyChargeActionAsksAboveOneBillionTest`.

## [1.8.31] - 2026-11-22
- Hind's review: the platform agency profile no longer computes a `$tab` it never read (the page reads `request('tab')` itself and passes no `tab` to the view); `?tab=` (empty) and `?tab[]=x` open the first tab. Test: `AgencyPanelMonthGuardsTest` (`?tab=` added). No behaviour change.

## [1.8.30] - 2026-11-22
- Mariam's review of 1.8.28: the agency profile (platform and portals) reads `tab` as a name only: `tab[]=x` opens the first tab, not a 500 (the portal put the array in its list of tabs to load). Tests: `PortalAgencyProfileMonthTest`, `AgencyPanelMonthGuardsTest`. The screens' fixture records the region over two countries on a real page 2 (two a page; its page 2 of three a page was an error page naming the machine's path, Hind).

## [1.8.29] - 2026-11-22
- The app's Agency Center, for an owner whose agency has no picture or no bio yet, says so in the server's words ("Your agency information is missing", "Add your agency's picture and bio to open the Agency Center") with a button that opens the window again; the page was a blank surface (Dina 11-21, v71). Texts only.

## [1.8.28] - 2026-11-22
- Mariam's review of 1.8.27: the panel filter removes a year or month that is not one from the request (query, form and JSON bodies) instead of setting it to null, so `request('month', now()->month)` reads this month: the reports show this month's rows for `month=13`, not month 0 / `month IS NULL` under the error. The agency profile's target rows read the checked month. The agency profile (platform and portals) drops a `uid`, a page or a gift-tab day that is not one from the request (`uid[]=`, `start_at=zzz` were a 500); the agency search refuses `keyword[]` with 422 (it was a 500); the app's `details`, `admins`, `target-details`, `stars`, `heroes` and `history/{id}` routes take a plain number only (`011`, `11.0` are no route). `AgencyPanelMonthGuardsTest` pins the report rows and the platform profile's cache keys, `PortalAgencyProfileMonthTest` the portals' profile.

## [1.8.27] - 2026-11-21
- Mariam's review of 1.8.26: the users salary export (`custom-export-users`) goes back with the word for a bad year or month as its three siblings do; the agency profile (platform and portals) reads a checked month (`TargetMonth`), drops a bad one with a word to the admin instead of a 500, and keys its caches with the checked numbers; the panel filter drops only the value that is not one (a real year stays when the month is bad, and the other way round). `AgencyPanelMonthGuardsTest` pins the four exports and the five screens.

## [1.8.26] - 2026-11-21
- Mariam's reviews of 1.8.23: every reader of `year` / `month` (and `page`) in the agencies checks them with `TargetMonth`. The agency page (`show`), its details, history, stars and heroes and the target screen read them through `TargetMonth::of` from the query or the body alike and answer 422 for a value that is not one (it was a TypeError, a 500, or raw text in Carbon and the cache keys); the cache keys and the screens' resources get the checked numbers (`AgencyUsersTargetResource`, `HistoryAgencyResource` no longer read `request()`); `page` is a whole number from 1 (`page=1'` / `0` are 422). The host centre (`host-reports`), agency search (`filter`), month histories (`history-data-agency`, `history-agency`) and agency card (`user-agency-information`) answer 422 for a sent value that is not one, keeping what their "no month" means; what the app sends ("2026 ", " 4", "", no page) answers as before. A user's salary row and days of the month and the agency search's month read `TargetMonth::ofRequestOrNow`. The panel's agencies wallet, reports, user report and target earnings drop a bad value with a word to the admin instead of a 500; the three exports go back with it; the report's two JSON cells answer 422. `agencyTarget` no longer takes the request.
- The agency search by id (`filterAgency`) and by name take a `%` or `_` as a character, not a LIKE wildcard.

## [1.8.24] - 2026-11-21
- The level a host is measured against in the app reads the ladder in force, as the admin has set it (backlog 151): the next level of the host's earnings (`host_earnings`) and the agency's share on the target screen (`agencyTarget`) read every generation the ladder ever had (TargetRepository's reads, kept verbatim through the agencies split), so a replaced ladder still showed its old levels. The port's two reads of every generation (`levelAboveInAnyGeneration`, `lastUnderUsdInAnyGeneration`) are gone with their last callers. Display only: a salary row keeps the level it was priced on, the engine is unchanged.
- The agency's month history (`historySearch`) computed a level's share of the hosts' dollars and threw it away (the owner's total is the agency's closed salary row): the dead read and its sum query are gone.

## [1.8.23] - 2026-11-21
- Security: `GET /api/agencies/target-details/{id}?year=&month=` put the two values into a raw SQL string as the request wrote them (`UserEarningsRepository::newUserSalary`): an agency manager could write SQL into his query string. A year is a four-digit whole number and a month 1 to 12 (`TargetMonth`), or the request is refused with 422 before any query; the month reaches the database as a bound value, and the 10-minute cache key is built of the checked numbers. The same `CONCAT(...) != CONCAT('$y', ...)` shape in `Agency::getOldAgency` and the users' `old` / `getOld` (the server's own date there) binds its month too.

## [1.8.22] - 2026-11-21
- The app's search for an agency by its ID says what happened when nothing matches: "No agency with this ID" («لم نجد وكالة بهذا الـID») and "Check the ID and try again." («تأكد من الـID وحاول مرة أخرى»), in place of the old "No Agency Data Now." (Loay 11-21). ID stays ID in Arabic (owner).

## [1.8.21] - 2026-11-21
- The app's three confirmations of a dollar send have Arabic: to oneself («سيتم خصم {amount} من رصيدك وإضافة {coins} كوين إلى محفظتك. تأكيد؟»), to a user and to a shipping agency, and the amount field's label above them, "Amount in dollars" («المبلغ بالدولار», the text Bd and PaymentGateways give the same key). The Arabic page showed them in English, in the host's dollars and now in the agency wallet, which sends to its owner too (owner 11-21). The app's keys carry no dollar sign of their own: the app passes "$40" as {amount}, the sign before the figure in both directions (Khaled 11-21). The app's i18n coverage of the agencies feature goes 8 -> 4.

## [1.8.20] - 2026-11-21
- ID is ID in the Arabic panel texts (owner 11-08; «آيدي» too): 30 keys of `lang/ar.json` and `agency_id` of `lang/ar/dashboard.php` say ID instead of معرّف / معرف / الآيدي (Google ID, Huawei ID and Facebook ID keep the company names in English). The owner's one exception stays: the special ID («معرف مميز», "You cannot use this special ID").
- Left as it is: `host_level_id` («معرّف مستوى المضيف»), which Achievement, HostLevel and Mall write with the same text; changed here alone it would be a new key collision.
- Ten keys now have one text in every module and leave tests/baselines/module-json-key-collisions.json with Bd's `Charger id` (117 -> 106).

## [1.8.19] - 2026-11-21
- The panel's "Agency id" says ID in English in Arabic ("ID الوكالة", owner rule, Hind 11-21), one text with Bd, PaymentGateways and Wallet.

## [1.8.18] - 2026-11-21
- The app's agency list with no agency in it (Dina 11-18: a user with no agency saw an empty page) says so in the server's words: "No agencies yet", "Find an agency by its ID to join it, or create your own." and the button "Find an agency" (to the existing search by ID; Create Agency stays the page's own button). Arabic only here, the English is the key. No server behaviour changes.
- ID stays in English in the Arabic texts (owner rule, Hind 11-21): the hint of the empty list, "Agency ID" and "Search for agency ID" said it as معرّف.

## [1.8.17] - 2026-11-20
- The page of an agency (`GET api/agencies/show?id=`) is open to every user (owner 11-20: a user who tapped a host's agency card got "something went wrong", a 403 for anyone who is not a member or a manager). A visitor gets the public page: id, name, notice, bio, logo, type, how many members, and the owner's id, uid, name and picture, written as a list of what is in (`PublicAgencyResource`), so the agency's phone, its month's target, its gift logs, its admins and members and the owner's phone and diamonds are not there, and a field added to the full page later is not public by default. Members, managers and the BD of this very agency (agencies.bd_id is his; a suspended BD is a visitor, owner 11-13) get the full page as before; the other screens (details, heroes, history, target-details) stay closed to a visitor. An agency that is not there is still a 400.
- Tests: AgencyPublicShowTest (new), AgencyReadAuthorizationTest (the foreign-agency case).

## [1.8.16] - 2026-11-20
- A host's achieved target (user_target, what his salary is worked from) is deleted by the platform admin only (Salim 11-20): the generic delete named 'achieved-Target' as its owner, a permission no screen carries (the screen that lists the rows is user-agent-target), so an account given it by hand could delete salary rows. It is a platform-only model now; nobody else is opened.
- Tests: AchievedTargetIsDeletedByThePlatformAdminOnlyTest (the holder of user-agent-target, with its delete and the old phantom owner, is refused and the row stays; the platform admin deletes it).

## [1.8.15] - 2026-11-20
- The coin wave: the agencies screens draw the coin picture the admin set, through the wallet's wallet.coin_image_url, not a fixed images/coin.* of their own - the exchanges grid, the remaining diamonds grid (a coins row), the hosts screen's coins (?have_coins=1) and the charge agency profile (its wallet card and each charge). No wallet answers no picture, never a broken one. The upload-names ratchet (coin_path) goes down by these four: 79 -> 75.
- The handle-action allow list names DeleteAgencyAction (the platform admin's deletion of an agency, owner 11-13, aab8396ea8): its grid model is the agency, its own authorize() holds it to the admin panel and agencies.delete-agency. The allow-list tests (every action a screen renders is listed) were red on it since that card.
- Tests: AgencyScreensDrawTheWalletsCoinTest (the wallet's answer pinned to an address no file holds, found on each of the four screens); AdamGridNameDispatchAllowlistTest: an installed event feature registers its report tab (Hind 11-20, the other half of the skip of a tab whose feature is not installed).

## [1.8.14] - 2026-11-20
- The host centre report (POST api/agencies/host-reports) ships its diamonds as whole numbers too: `diamonds_raw` (the month), `window_diamonds_raw` (the card's window: the month under monthly, else achieved_diamonds) and each day's `daly_reports[].diamonds_raw`. `diamonds`, `window_diamonds` and the day's `diamonds` are text the server shortened (numToStringNew / numToString: "400.1K", or the language's word for a million), which the app cannot read back as a number (owner 11-19: the app writes every figure through its one formatter, AppNum; it read the text as 0). Appended after every old key, in the report and in each day; the text keys keep name, value and place for the builds already on clients, until the minimum app version moves.
- Tests: AgencyHostCenterWindowPayloadTest (the raw month, window and days under a daily window, the old text unchanged, the new keys last; under monthly the raw window is the raw month); the host_reports_monthly pin re-recorded for the three keys.

## [1.8.13] - 2026-11-19
- The host centre's card for the old apps (is_current_achieved, percentage_achieved, current_target.dollar_value): 19aa7df262 (1.7.86, 11-17) priced the current level by TierAmounts only, so a level with no amounts - a level of the percentage model, or one no ladder holds any more (a client's rows from before the unit switch) - was worth $0, and a host paid it in full read 0%, "not achieved". Such a level is priced as it was priced then (Salim 11-19, the exact price): the row's own diamonds and host percentage (target_diamonds, target_usd) at the rate the window's salary row recorded (target_rate_diamonds_per_usd); achieved when what the row paid is at least that, a host paid 75% reads 75%. No rate on the salary row: what the row paid (user_obtain), the last resort. A level with amounts is priced by them, as the engine pays; the next level's price is untouched.
- Tests: AgencyHostCenterUnitStatsTest (the client's unit hosts read achieved again; an old level at its rate: paid in full / 75% / nothing; no rate: what was paid, and 0% for nothing; a level with amounts priced by them).

## [1.8.12] - 2026-11-18
- Adam's P3 on the target pages (11-18), on top of the leftovers card's 1.8.11 (merged in): the host's salary row (user_target_earnings.target_rate_diamonds_per_usd) records the coin's price (TargetDiamondsRateService::recordedRate, CoinRate; null - no snapshot - without one), not the old target rate nothing writes any more. A record only: the amounts are the level's (TierAmounts).
- Tests: SettlementAndReportsPinTest pins the coin at 1,000 and the old key at 412.5: the rows still record 1,000.

## [1.8.11] - 2026-11-18
- The leftovers card (item 1): the manifest's GET ag/charges named AgencyControllers\ChargeController, which 1.7.70 deleted ("no route": it had this one). The registrar skipped the row as a feature not installed, so the URL was a 404 and PortalScreensRegistryTest (every class exists, no row skipped on the full tree) was red on int. The route is gone; ag/users, ag/host-diamonds and ag/target stay. (On top of the target pages card's 1.8.9, merged into this branch.)
- Tests: AgencyPanelLeftoversGoneTest (ag/charges is no route and a GET is 404); PortalScreensRegistryTest green again.
## [1.8.9] - 2026-11-18
- The target's own diamonds-per-dollar rate (agency_target_diamonds_per_usd) is no longer stored from a panel post: dropped with the other dead keys (owner 11-11: one price, the coin's; the target pages value levels and units at it since 11-18). Read only for what was recorded under it.
- "Target Settings" reads "Target settings" / "إعدادات التارجت": the page keeps the measuring settings, beside the new system, levels and units pages.
- Tests: SavesTheLadderOnTheTargetPage saves on the levels page, in percentages at a pinned coin price (1,000 coins = $1).
- The app's target_diamonds_per_usd is the coin's price (owner 11-11: one price; a gift's coin is a host's diamond, 1:1): the key keeps its name for the apps already installed; the old target rate answers only while no coin price is set (Salim 11-18). Tests: AgencyMembershipRealRowsTest.

## [1.8.8] - 2026-11-18
- The target page permission's name is read in the Targets' words (its manifest is the Targets'); the agencies keep their copy of the key for NameTheAgencyPermissions, the upgrade that names a row an old installer planted.
- Tests (r8, 11-18): AgencyTargetSettingsPageTest reaches the page controller in Targets (card 5 left one reference) and reads the PDF the export writes straight to the output (mPDF Output 'D', as the old target page's - backlog); TargetEditGeneratesNewGenerationTest purges the insert-only ladder in a transaction of its own (a committing test before it left a paid ladder); AgencyPermissionNamesTest names the Targets' key.

## [1.8.7] - 2026-11-18
- Mariam's review of cards 0-4 and 10-11 (11-18): when the Targets feature is open and the ladder the agencies resolve is the null one (Targets' provider never bound it), one warning a process says so - no level and no salary would otherwise be silent (P3).
- Tests: NullLadderPaysNoSalaryTest (D2: on the null ladder calculateTarget, ProcessTargetDiamonds, the host centre, the list of levels and the agency's reports pay nothing and answer; the control pays a row on the real ladder; the warning once) - Mariam's probe made permanent (P2).

## [1.8.6] - 2026-11-18
- The agencies split, card 9b (Salim 11-18): the old target page's permissions. Checked by nothing since TargetController left: browse-target, create-target, edit-target, show-target - retired (FeatureRegistrations::retiredPermissions: the permission seeder deletes their rows and grants, a reseed cannot bring them back) and out of the manifest. delete-target is checked (a level's generic delete, HandleActionRegistry 'target', registered by Targets since card 4): it moves to the Targets manifest with the same name, legacy.
- Tests: the feature permissions baseline counts 96 unnamed legacy permissions here (was 101).

## [1.8.5] - 2026-11-18
- The agencies split, card 9: the panel's AgencyController (1,141 lines) is one class in five files - the controller (its portal hooks, profile, update/store and the suspend switch; 368 lines) and four traits of it: AgencyGridBuilder (grid, balance_details, detail), AgencyFormBuilder (form, addHiddenFields, addMainFields, addBdField, addPhoneFields), AgencySaveRules (addSavingLogic, addSavedLogic, isInlineEdit, recordFreezeHistoryIfChanged, inlineEditTouchesOnlyGridColumns), AgencyMembershipActions (acceptJoin, adminAgency, kickFromAgency, rejectJoin). Every method moved verbatim. Five of them carry a name AgencyPortalTrait also has (grid, form, addMainFields, addPhoneFields, addSavingLogic): the class's own copies won before, the traits' copies win now by insteadof - the same methods run (checked by reflection); AgencyPortalTrait (shared with the BD, country and region portals) is untouched.
- Tests: AgencyIdWritersRatchetTest counts the panel's two agency_id writes in AgencySaveRules.php, where they moved.

## [1.8.4] - 2026-11-18
- The agencies split, card 8: AgencyService (1,404 lines) is one class in six files - the class (its constructor and repositories; 75 lines) and five traits of it, each one job: AgencyCommands (create, createInOneUnit, update, editAgency, destroy), AgencyJoinRequests (joinAgency, showRequests, requestAction, userHandlingRequest, actionRequestAgency, announceAgencyDecision, allRequest, handlingRequest), AgencyLeaveAndKick (leaveAgency, kickAgency, kickAgencyLocked), AgencyHostReports (dailyReport and its helpers hostAmountOf, formatLiveHours, windowLiveHours, getReportDateRange; hostReport, hostDailyReport, agencyReport, historyLastThirtyDays, details), AgencyReads (find, gitOldAgencies, agencyTarget, stars, heroes, agencyMembers, listOption, historySearch, filter, allTargets, dataAgency, allAgencyCharged, get_user, show). Every method moved verbatim (the old file's lines are all in the six files). leaveAgency/kickAgency stay this class's (a trait of it), not merged into AgencyMembershipService: merging two classes' members is a behaviour question for its own card.
- Tests: AgencyPastMonthHistoryReadsTheClosedEarningsRowsTest reads every file of the class for HistoryRepository; the notifications baseline names announceAgencyDecision in AgencyJoinRequests.php.

## [1.8.3] - 2026-11-18
- The agencies split, card 7: HostEarningsService (1,185 lines) is one class in five files - the coordinator (the window's state, the constructor, calculateTarget, the carry, the accrual instant; 197 lines) and four traits of it, each one job: HostDiamondWindow (the diamonds a window counts: diamondsInPeriod, rawDiamondsInPeriod, rawReceivedForWindow, netDiamondsForWindow), HostTargetCalculator (the level and its price: daysInPeriod, getHostingHours, resolveRateAndWeights, isSnapshotValid, pricing, calculateRegularTarget), HostSalaryRowWriter (the salary row: upsertUserTarget, findOpenSalaryRowForSnapshot, updateProgressOnly, updateSalaries, lockSalaryRowForWindow, reopenableClosedRow, lockOpenSalaryRow), PaidFloorGuard (neverBelowWhatWasAlreadyPaid, floorUnlessDiamondsFell, diamondsGenuinelyFell). Every method moved verbatim (the lines of the five files are the old file's, plus the trait headers); same class, same instance, same state - every lock, every return inside a transaction and every floor where it was. Traits, not separate classes: the methods share the window's state ($user, the period, its dates, the carry), and passing it around would change money code that only the pins guard.

## [1.8.2] - 2026-11-18
- The agencies split, card 6 (D1): TargetController is gone (1,218 lines) - its grid (reachable only by ?embed=1 since 11-16), its tier form (percentage model), its pending edits with Confirm and Discard, its destroy refusal. The ladder changes on the Targets target page only, through LadderChangeSettlement (the sweep under the old ladder, the open windows closed in one transaction with the write, the counter reset, one lock). Its screen (admin-target: the targets resource, targets-confirm, targets-discard-pending-edits) and its MovedClasses alias leave the manifest; GET admin/targets lands on the target page (Targets 1.3.3). Its tests moved to the page or went with it (the table is in the commit).

## [1.8.1] - 2026-11-18
- The agencies split, card 6 (first commit, Salim 11-18): the ladder's PDF and Excel export leave TargetController for the Targets target page - downloadTargetPdf, downloadTargetExcel, Exports\TargetsExport and the pdf view (targets::pdf.target_pdf), with the same URLs and route names (/admin/download-target-pdf, download.target.pdf; /admin/download-target-excel). Their buttons had been unreachable since the old grid's iframe left the agency settings page (11-16, a regression of that change).
- Tests: AgencyTargetSettingsPageTest +1 (no button without a ladder; the two buttons with a saved ladder, and each answers its file).

## [1.8.0] - 2026-11-18
- The agencies split, card 5: the target settings page (admin/agency-target-settings) is the Targets feature's - AgencyTargetSettingsController, its views (agency_target_settings, partials/agency_target_level_row, partials/agency_target_measure_tabs) and the 52 words only it says (agency_target_settings_*, en/ar; agency_target_settings_title stays, the old target page and a middleware say it); its screen, its menu row (Agencies > Target Settings) and its permission (agencies.browse-target-settings, the same name) leave this manifest for Targets'. Targets' migration moves the agencies' records of the row and the permission in feature_panel_rows.
- Tests: AgencyPermissionNamesTest: the permission is declared by Targets with the same name.

## [1.7.99] - 2026-11-18
- The agencies split, card 4 (the move): the ladder's model and commands are the Targets feature's now - Target, TargetGeneration, TargetEdit, the commands BackfillTargetAppShare, BackfillTargetGeneration and ConvertTargetsToUsdAmounts, and EloquentTargetLadder, which answers the agencies' TargetLadder port from Targets. Without Targets the agencies bind NullTargetLadder (D2: no ladder, no salary). The agencies keep the engine's rules (TierAmounts, TargetLadderCounterReset, LadderChangeSettlement, LadderChangeBusy, TargetLadderDiamondOffset) and the ladder's tables and migrations (FeatureContract; a removed Targets must not drop the history the salary rows point at). The old class names (Modules\AgencyApp\Entities\Target...) are aliases Targets keeps (Support\MovedClasses); TargetController and AgencyTargetSettingsController read through them until cards 5-6 move them. A level's delete permission ('target') is registered by Targets.
- Tests: TargetLadderPortTest: Targets binds the ladder, the old names are the moved classes, the delete permission moved; without Targets the ladder is empty and the engine prices no level.

## [1.7.98] - 2026-11-17
- The agencies split, card 4 (second commit): TargetRepository is gone (with its alias). Its two reads ask the TargetLadder port - getByUsd (AgencyService::agencyTarget and the agency's month report: the agency share of the percentage model) and getByDiamonds (the host earnings payload's next level). Both read EVERY generation, not the ladder in force, and are kept so (levelAboveInAnyGeneration, lastUnderUsdInAnyGeneration): a defect written down, not fixed in a move. The demo seeder (CoherentDemoEconomySeeder) reads the targets table, not the model.
- Tests: TargetLadderPortTest +1 (the reads of every generation against a newer ladder).

## [1.7.97] - 2026-11-17
- The agencies split, card 4 (first commit, before the ladder moves): the level a row names is a relation the TargetLadder port gives, levelOf(owner, foreign key) - UserTargetEarning::target (target_id), the wallet log's and the agency wallet log's target (related_id). ProcessTargetDiamonds takes the level as the model the port gives (Model, was Target). The Eloquent ladder answers belongsTo(Target) as before. No behaviour moves.
- Tests: TargetLadderPortTest +4 assertions (a salary row and an agency wallet line name their level; a ladder bound in the port's place is the one they read).

## [1.7.96] - 2026-11-17
- The agencies split, card 3: the ladder of levels is read through a port, Contracts\TargetLadder (levels(at), level(id), levelAbove(diamonds), lastUnderUsd(usd)), bound to Services\Earnings\EloquentTargetLadder, whose answers are the queries the readers made, word for word. The readers ask it: the salary engine (HostEarningsService's next level, RegularTarget::getTarget), the transfer carry (HostTransferCarry), the host centre and the list of levels (AgencyService), the agency directory's next level, and the four readers of the percentage model's agency share (AgencyMembershipService, NewAgencyRankingResource, the API AgencyController, AgencyPortalTrait). Card 4 moves the ladder to the Targets feature, which then answers the port. No behaviour moves.
- Tests: TargetLadderPortTest (the binding, the answers against the old queries, and a ladder bound in the port's place is the one the engine, the list of levels and the directory read).

## [1.7.95] - 2026-11-17
- The agencies split, card 2 (dead code): Http/Controllers/Admin/UserTargetController (205 lines) is gone with its alias in Support/MovedClasses (App\Admin\Controllers\UserTargetController). It had no route, no feature.json entry and no caller. The five private methods of AgencyService the plan listed are not dead (each has a caller in AgencyService); AddTargetToJson stays (Salim's decision). The route list is the same before and after.
- Tests: AgencyPanelLeftoversGoneTest asserts the file, the class and the alias are gone.

## [1.7.94] - 2026-11-17
- The old exchange door (`wallets/exchange/v2/make`, `exchange/v2/make`) answers 422 with the wallet's translated message when the conversion would take the coin balance past 9e15 (`BalanceCeilingExceeded`, Wallet 1.24.3), instead of a bare 400 (Walid's patch, 11-17).
- Requires wallet ^1.24.3: the door names UserDiamondExchange::COIN_CEILING, and on an older wallet the switch would stop on that undefined constant for every status after HOST (a low balance included).
- Tests: ExchangeLegacyDoorTest - a host converts his own diamonds like anyone (owner 11-14: the code never read type_user; the test that refused him was red, Walid's bf3d2d90ae), a member of an agency converts and the agency is not touched, a conversion past the ceiling is 422 translated and writes nothing on both doors.

## [1.7.93] - 2026-11-17
- The agency API shows the words of a refusal through SafeRefusal::message (Salim 11-17): a plain \Exception's message as before, and now a ValidationException's first error. Since 725129b108 the media service refuses an upload over the size limit with a ValidationException, and POST create-agency answered "something went wrong" (407) for an image over 10 MB; it answers the size (407, unchanged). The same in the invitations' failure message (AgencyHostInviteController). CValidationException and AgencyMembershipRefused keep their words.
- Tests: AgencyRequestImageOverTheLimitTest.

## [1.7.92] - 2026-11-17
- The comment of formatLiveHours is back on formatLiveHours (1.7.86 put hostAmountOf between them). Nothing else in the code.
- Tests, Mariam's review of the host centre fixes (11-17): the earnings money pins seed 20 days of 6 hours on the mic (the engine counts the days from the mic log since 1.7.75: three 40-hour sessions on one day were one day of the 20 asked, and EarningsEngineMoneyPinTest was red on money); a level without a host amount shows 0 in the list of levels; 1.99996 hours is a day of 2 and 1.99994 is not; the panel's owner change holds the agency row (a second connection waits).

## [1.7.91] - 2026-11-17
- A level's host amount is typed in cents on the levels page (agency-target-settings): two decimals at most, with its own message (Salim 11-17, Mariam's P3). The engine pays the host in cents (user_target.user_obtain is DECIMAL(15,2)): a level of 33.3333 was paid 33.33. The agency and BD amounts keep their four decimals.
- The host centre's percentage_achieved and is_current_achieved compare in cents: a level typed with four decimals before this version (33.3333) and paid 33.33 read 99.99% and "not achieved"; it reads 100% and achieved. It is a comparison in cents, not a tolerance.
- Tests: HostCentreSubCentLevelTest, AgencyTargetSettingsPageTest +1.

## [1.7.90] - 2026-11-17
- The member stay the panel opens for an owner it replaces (1.7.89) carries the join_date of the owner stay it closes, not the moment of the change (Mariam 11-17, P2). The host centre (dailyReport), the targets list (AgencyUsersTargetResource) and the close ledger (agencyMismatch) read a host's time in the agency from his latest stay: after the change the old owner's centre read his month from that moment and showed 150,000 diamonds and 3 hours on the 10th as 0, 00:00:00 and 0 days, while the engine still paid the level.
- The centre and the targets list pick the latest stay by join_date then id: the closed owner stay and the open member stay share a join_date now, and the open one is his stay.
- Tests: OldOwnerHostCentreAfterTransferTest (the centre before and after the change, the stay's join_date, the ledger, and work after the change).

## [1.7.89] - 2026-11-17
- An owner the panel replaces stays a host of the agency with a stay of his own (Salim's decision 11-17): his owner stay is closed as before and a member stay is opened now, unless he already has an open one. Before, his stays were all closed while users.agency_id still named the agency and is_host was 1 (defect 4 of the card 0 pins).
- Tests: the panel pin re-recorded for the reason (the transfer and the freeze after it: the old owner has a closed owner stay and an open member stay).

## [1.7.88] - 2026-11-17
- The owner's report of one host (GET host-report/{id}, AgencyService::hostReport) counts a day the way the target pays on it: that day alone reaches the hours the agency settings ask (AchievedDay::hours(), card C). It was a fixed 2 hours, and the hours of quiet days were added together until they made a "day" (1 hour on one day and 1 on the next counted as one day) (Salim 11-17, defect 3 of the card 0 pins).
- Its total_hours is every hour of the month on the mic; it added the counted days' hours only (3 where 4 were made, Mariam 11-17).
- Correction to 1.7.87: EarningsEngineMoneyPinTest is not green - its levels carry no host amounts (the percentage model retired 11-11), so it is red on money, unrelated to the hours label.
- Tests: the pins world gains a quiet hour on the 13th (two quiet days, the 12th and the 13th, make no day); both report pins re-recorded for the reason; HostReportsPinTest +1 (the hours setting decides the day, one day at a time).

## [1.7.87] - 2026-11-17
- The salary row's hours label is written with two decimals ('120.00 / 100'): it is SUM(live_times.hours), which comes back with five since the rooms widened the column, and the label read '120.00000 / 100' (Salim 11-17, defect 2 of the card 0 pins). The figures (achieved_hours, user_hours) are unchanged.
- Tests: SalaryEngineCharacterizationTest back to the hand-written label; EarningsEngineMoneyPinTest (red since the column changed) green again.

## [1.7.86] - 2026-11-17
- The host centre and the list of levels show what a level pays the host (owner 11-11, one pricing path): `dollar_value` of the current and the next level and of every level in agencies/all-targets is the level's host amount (TierAmounts), and `percentage_achieved` is measured against it. The old percentage arithmetic (diamonds / rate x the level's `usd` %) priced the next level of a $150 host at $300 (Salim 11-17, a defect the card 0 pins showed). A level written under the percentage model says 0, as the engine pays nothing for it.
- Tests: the host-centre pin re-recorded (the next level $300 -> $150, nothing else moved); HostReportsPinTest +1 (the list of levels: 100,000 = $70, 200,000 = $150).

## [1.7.85] - 2026-11-17
- Migration inventory: the migrations of 1.7.74 to 1.7.81 are recorded in `Database/migrations.inventory.json` (no code change).

## [1.7.84] - 2026-11-17
- Adam's review of the big numbers: the agency application's expected earnings (`salary`, additional_infos.salary INT) is refused above 2,147,483,647 by the validation (422, naming the field); a figure of 3e9 used to pass it and fail the insert (500).
- The targets.usd migration (1.7.82) takes the table it widens, so it is tested on a copy of the old shape (a level cannot be deleted from the real table); it does the same on `targets`.
- Tests: CreateAgencySalaryLimitTest 2; UserTargetHoldsBigNumbersTest +1 (NOT NULL DEFAULT 7, NOT NULL with no default, DEFAULT 0.5 kept through up and down; a row written after the upgrade gets the defaults); LevelDollarsMigrationOnACopyTest (NOT NULL DEFAULT 12.50 kept, every figure kept and copied once, down() narrows only when every figure fits).

## [1.7.83] - 2026-11-17
- Big numbers (Salim 11-17): the admin's exchange pair "X diamonds = Y coins" reaches 9e15 on both sides (ExchangePairHelper::MAX_PAIR_VALUE, was 1e9) and is judged in whole numbers only - 100 x Y = P x X for a whole percent P - never through the float (P / 100) x X, which stops being exact there. A figure sent as a float or as decimal text is taken only when it is whole (wholeNumber(): "100000000000.00" yes, "1.5", "1e5", a sign or past the limit no); the save uses it.
- Tests: ExchangePairBigNumbersTest (the limit on both sides, a percent whose float is not exact, past the limit refused; whole-number parsing; the admin saves a pair at 9e15 and a pair past it, or a fraction, is not stored).

## [1.7.82] - 2026-11-17
- Big numbers (Salim 11-17): targets.usd, the old dollar figure of a level, goes from DECIMAL(8,2) ($999,999.99 at most) to DECIMAL(12,2), a dollar column of the big-number guard. Widening loses nothing; the rows that hold a figure are copied first into `f_agencies__level_dollars_backup_20261117`; the column keeps its NULL / DEFAULT; down() narrows back only when every figure still fits.
- Tests: LevelDollarsHoldBigNumbersTest (the type; $1,234,567,890.12 on a level stored and read back).

## [1.7.81] - 2026-11-17
- **Deploy notes (Adam 11-17):**
  - Before the upgrade, run on the server (it must answer 0 - a dollar figure that rounds past 9,999,999,999,999.99 does not fit; otherwise the ALTER stops on that row and the table stays as it was, all DOUBLE):
    `SELECT /*+ MAX_EXECUTION_TIME(10000) */ COUNT(*) FROM user_target WHERE ABS(target_usd) >= 9999999999999.995 OR ABS(user_obtain) >= 9999999999999.995 OR ABS(agency_obtain) >= 9999999999999.995 OR ABS(target_diamonds) > 9223372036854775807 OR ABS(user_diamonds) > 9223372036854775807 OR ABS(next_diamond) > 9223372036854775807;`
    (on MariaDB: `SET SESSION max_statement_time=10;` first, without the hint).
  - down() gives every row back the value it had before the upgrade, from the backup, over anything written after it: it is a rollback for the hour of the deploy, never days later.
- Big numbers (owner 11-16, Salim's decisions 11-17), user_target: target_diamonds, user_diamonds and next_diamond become BIGINT; target_usd, user_obtain and agency_obtain DECIMAL(15,2) (an old fraction rounded to the nearest cent); target_agency_share is a percent and stays. Every row that held a value is copied first, as it was, into `f_agencies__big_numbers_backup_20261117`; each column keeps its own NULL / DEFAULT (read from the server, not from the old migrations); down() puts the DOUBLEs back with the original values. UserTarget casts the six so its readers get the numbers they got before.
- The big-number guard: the three dollar columns are dollars, target_agency_share a percent; their rows leave the ratchet.
- Tests: UserTargetHoldsBigNumbersTest (the types; 100,000,000,001 diamonds and $98,765,432,109.87 stored and read back exactly; the migration on a copy of the old shape: rounding to the cent, NULL and DEFAULT kept, the original kept once, a second run does nothing, down() gives the originals back).

## [1.7.80] - 2026-11-17
- The host's diamond has a picture of its own (cleanup-1116): the agencies register the kind `host` with DiamondIcon (setting `host_diamond_image`, `Support/HostDiamondImage`), and the agency settings page has a tab to upload it. A save that types a path in place of the file is refused (AgencySettingsRule); a save with no new file keeps the picture.
- The agency screens draw it where a host's diamonds show, the stock gem until one is uploaded: the hosts' diamonds tile of the dashboard, the diamonds tiles of the earnings and the wallet statistics, the agency page's monthly diamonds, target, target diamonds and windows header, the hosts' total diamonds column and the targets' diamonds column. A gift's price (coins) and the text exports keep their marks.
- Tests: HostDiamondImageTest (the kind and its setting; the tile with and without a picture; the upload tab with the current picture, translated; an upload stored and drawn; a typed path stores nothing; a save without a file keeps the picture). DiamondIconGuardTest's counts lowered, and the excess-diamonds section's icon counted where it moved (the target page partial).

## [1.7.79] - 2026-11-16
- Youssef's review of the excess diamonds (1.7.76/1.7.78), with the wallet's real ports:
  - The monthly path of `remaining-diamonds` takes each host in a try of his own, as the windows' path does: one host that throws (his transaction rolls back, the log says who and why) no longer leaves every host after him unpaid; the next run takes him again.
  - A price is set but the excess buys no coin (Salim's call): the diamonds are carried into the period open now - still the host's. The app's profit is only the case of no price at all.
- Tests: ExcessDiamondsAtPeriodEndTest (a failing host does not stop the month; an excess too small for a coin is carried; with the guard rows gone the wallet's key pays nothing twice; the guard read under the user's lock stops what another process committed - coins and profit, deterministic; the switch off or an unknown mode is "do nothing"; Youssef's uneven numbers - no coin worth more than its diamonds, every diamond paid for or carried), AchievedDayFromMicHoursTest (an unset or a wrong hours setting reads as 2; the days are exactly those that reach the hours).

## [1.7.78] - 2026-11-16
- Youssef's note on 1.7.76: the coins of the excess cost only the diamonds the wallet's quote says (`cost`, the fewest diamonds that buy those coins); the rest is still the host's and is carried into the period that is open now (the month's counter, the gift ledger's carry and a guard row of type "diamonds"), never lost. The carry is one helper for both paths (`carry`). The coins row keeps the diamonds they cost.
- Tests: ExcessDiamondsAtPeriodEndTest +1 (an excess of 50,001: 40,000 coins cost 50,000 and the one diamond left is carried; a second run moves nothing).

## [1.7.77] - 2026-11-16
- Mariam's review of 1.7.74 (leaving is a transfer):
  - `kickUserFromAgency` opens its own transaction and reads the user again under his lock, whoever calls it: the panel's three callers (UserAgencyActionsController::kickAgency, AgencyController::kickFromAgency, KickOfAgencyAction) locked him outside any transaction, so the settlement of the agency he leaves was not ordered with ProcessTargetDiamonds.
  - A host moved meanwhile to another agency is not taken out of THAT one: the agency the exit names (the host's own on a leave, the owner's own agency on a removal, the caller's on the panel) must still be his under the lock, else AgencyMembershipRefused ("the user must be in the agency") and nothing moves. The leave's own guard in AgencyService::leaveAgency is a real one now.
  - The panel takes a host out within its reach only (Salim's call): `Support\Agencies\PanelHostRemoval::assertInReach` - the platform admin and his staff any agency, a country or region manager the agencies of his countries (PortalScope), an account of no country none - on the three panel paths (403 / the action's error).
- Tests: MariamLeaveAttackTest (the IDORs of the removal; self mode; the panel locks inside a transaction; a stale copy of the host is refused and he stays in B; a country manager removes the hosts of his countries only, the staff anyone).

## [1.7.76] - 2026-11-16
- Owner 11-16, the diamonds above the last level a host reached when his period ends (month, fifteen days, week or day) - his example: levels at 100,000 and 200,000, 150,000 made, 100,000 reached and paid, so 50,000 over. The admin's three choices, none lost (`remaining-diamonds`, RemainingDiamondUsersCommand::mode):
  - "do nothing" (and the switch off): the app's profit - a burn of the agencies' `pool:excess_diamonds` in the coin ledger (`wallet.record_feature_movement`, burn_final to `burn:excess_diamonds`, reason `agencies-excess-diamonds`) at the user-diamond price, under the one key `host-excess-diamonds:<agency>:<period>:<host>`. It wrote nothing before.
  - "coins": the host's coins at the wallet's user-diamond price (`wallet.diamond_quote`, the wallet's convert_pct_diamond) credited through the wallet (`wallet.credit_coins`, reason `agencies-excess-diamonds` registered as the `remaining_diamonds` coin type, listed in slots.wallet_credit_types, under the same key). It was priced by the agencies' old `exchange_coin_percentage` and wrote the wallet's balance and log itself. With no price set the conversion is not made: the excess is the app's profit and the log says why.
  - "diamonds": carried into the next period as they are (unchanged): a first level of 50,000 there is reached at once.
  - Each period of a host is handled once: the guard row (remaining_diamonds) under the user's lock, plus the wallet's key. The row keeps the diamonds, the coins and the price they were valued at (new `rate_n`, `convert_bp`, migration 2026_11_16_300000; amounts are bigint). A unit row is never touched (its remainder is the live carry toward the next unit).
- `requires` names `wallet@^1.24.0` (the wallet that answers `wallet.diamond_quote`).
- The agencies answer `agencies.achieved_day_hours` (AchievedDay::hours) so the rooms read the one definition of an achieved day.
- The target page's excess tab always offers the three choices (it hid "do nothing" unless it was the stored one), named for what they do.
- Tests: ExcessDiamondsAtPeriodEndTest (the owner's numbers for each choice: the profit line and its key, 40,000 coins to the host, the carry paid at October's 50,000 level; no price = profit; the switch off = do nothing; a second run moves nothing), RemainingDiamondsCreditAtomicityTest and RemainingDiamondsRespectsTargetPeriodTest priced by a faked wallet.diamond_quote. The wallet's price is faked until wallet 1.24.0 answers it.

## [1.7.75] - 2026-11-16
- Owner 11-16, the achieved day: a day counts when the host was on a mic, in any voice room (his own or another one), for the hours the admin set, in one sitting or several. `Support\AchievedDay` is the one definition: the setting `hours_days` (default 2), more than zero and twelve at most - the target page's field says so ("the hours on the mic in the voice rooms that count a day", with a line under it, max 12) and the settings writer refuses anything else (AgencySettingsRule); a stored value outside the range reads as the default. The host center report, the hosts' day counts (UserHostingSurface) and the target read it.
- The days of a target come from the same source as its hours: `HostEarningsService::daysInPeriod` counts the days of the period whose mic hours (the rooms' log, `MicHours::dailyHours`) reach AchievedDay. It read `users.monthly_days` for a month - a counter the rooms bump when a sitting reaches a fixed hour (1, whatever the setting; and on `rooms/liveTime` from a time the app sends) - and, for a shorter window, COUNT(days) of the log rows (rows, not days).
- Tests: AchievedDayFromMicHoursTest (two hours in two sittings is a day; 1h59 is not, and 1.5 makes it one; the setting refuses 0, 12.5, 13, -1, text; a stored 20 reads as 2; the target's days are the log's at the admin's hours - not the counter, not the rows).

## [1.7.74] - 2026-11-16
- Owner 11-16, leaving an agency ("leaving is exactly like a transfer"): the switch `host_can_leave_agency` and the day window `leave_from_day` / `leave_to_day` are gone. One setting, `host_leave_mode` (AgencyLeaveSettings::mode), on the agency settings page as three cards: `self` (the default: the host leaves by himself from the app, whenever he likes; the owner cannot remove him), `owner` (the agency owner removes the host, whenever he likes; the host cannot leave by himself) and `admin` (neither; only the platform admin, from the panel). The platform admin may take a host out in every mode. The settings writer refuses any other value (AgencySettingsRule).
- The host's leave (`api/agencies/request-leave-agency`) takes him out at once (AgencyService::leaveAgency -> the membership's exit). It filed a leave request nothing ever answered: the join row said he had left while he stayed a member. Refused where the mode is not `self` (`host_leaves_through_the_owner` in owner mode, `host_cannot_leave_agency` in admin mode); answered with status 1 and `left_the_agency`. The owner's removal (`kick-of-agency`) is refused unless the mode is `owner` (`owner_cannot_remove_host`). `leave_window_closed` is gone (and from lang-moves.json).
- Every way out is a transfer: `kickUserFromAgency` (the host's leave, the owner's removal, the panel's removal) and a move to no agency close the window as `transferred` (it was `agency_change`, Youssef's rule before the owner's): the agency he leaves is settled for what he reached there and keeps what it was paid; a tier he had not reached pays it nothing; his progress goes with him (HostTransferCarry) to the agency he joins next, which pays what comes after. Back in the same agency, the row he left stays closed and a new one reads the agency's counter again (no reopening). The deletion of a whole agency (`kickOfAllUsersFromAgency`) is unchanged.
- The app: `leave_mode` (self | owner | admin) is appended to the host center report and to the agency's data; `host_can_leave_agency` (true only in self mode) and `leave_window` (always open, 1 to 31) stay for the builds that read them.
- Migration `2026_11_16_200000_the_host_leave_mode_replaces_the_switch_and_the_day_window`: the three old rows are kept in one JSON settings row (`host_leave_settings_backup_20261116`), `host_leave_mode` is written when there is none (a closed switch, 0, becomes `owner`: no host left by himself while the owner's removal always worked; anything else `self`), then the three rows are deleted; down() gives them back. Declared under slots.data.alters (settings, dml).
- Tests: HostLeaveModeTest (the three modes through the API and the panel's removal; every way out closes the window as transferred; the app's keys; the writer's refusal; the migration both ways), HostTransferCarryTest (leaving closes as transferred in the four ways; the owner's example - A paid 100k, the host left, B pays the rest to 200k; a tier not reached pays the agency he left nothing; back in the same agency nothing is paid twice), AgencyHostCenterUnitStatsTest follows the appended key.

## [1.7.73] - 2026-11-16
- Owner 11-16: the target is a page of its own, and the agency settings page is the agency's settings only. The target page (`agency-target-settings`, menu "التارجت" / "Target": the stored title `Target Settings` is translated) has tabs: the system and its amounts (the levels, the units and the host / agency / BD dollars, as before), the period (while the levels system is live), the conversion rate, the achieved day, the diamonds/hours/days weights and the excess diamonds. The five measuring tabs moved over from the agency settings page as they were (`partials/agency_target_measure_tabs`): each still posts to the writer it always posted to (`admin.app.settings.update`, `admin.target-percentage`), which keeps its own permission check and answers back() to the tab (`?firsttab=`). The page title is "التارجت" / "Target".
- The system choice of the target page was never drawn: the two option cards sat in `<x-panel.choices>`'s slot, which the kit component drops (it draws its `options` prop only), so the page had no levels / units radio and the type could only be switched from the old card on the agency settings page. The cards sit in the kit's card grid (`pnl-choices--cards`) directly.
- The agency settings page keeps the application forms and the host leaving the agency. Gone from it: the target-settings link card and the old system switch card (the radio with the agency and BD percentages posting to `unit-target/switch`, the percentage model the owner replaced on 11-11) and the old Targets grid iframe; the controller reads only what the page draws (`getSettings()` and twelve unused values gone).
- The old URLs land on the target page: `admin/targets` (no `embed`), `admin/unit-target`, the rate link of the old Targets form and the excess-diamonds notice (`?firsttab=remaining_diamonds`).
- The platform admin's agency form: the BD box is "الـBD" / "BD", a pick list of the BDs that exist (select2, listed as soon as it opens, searched by the BD's name, his user ID or the BD number through `bd.picker_page`), never "BD ID". A posted BD that does not exist (or an account of another kind) is refused on `bd_id`. With a default BD the box may stay empty and its help names the default BD the agency goes to; with none it is required and says so. Without the BD add-on there is no box and the agency is saved with no BD (the save threw "no default BD" on create and on an edit with an empty box).
- Tests: AgencyTargetSettingsPageTest (the page holds every target setting in its tabs with no language box; a moved tab opens on its pane and its save comes back to it; the agency settings page has none of them, no switch and no grid; the old URLs land on the target page), AgencyFormBdPickerTest (the box is a select on the BD search with its help; a missing BD and a country account are refused and nothing is made; the picked BD is the agency's; with a default BD an empty box gives it; the list finds a BD by name and by user ID and shows that ID). AgencyUserScreenSideRealRowsTest: the BD picker finds a BD by name too.

## [1.7.72] - 2026-11-15
- Owner 11-15: a feature's notifications are on the notifications page, their texts on the templates page and its permissions on the permissions page, by name. The ten messages of the agencies are events of the feature now (`slots.notification_types`): `agencies.creation_accepted`, `creation_rejected`, `join_request`, `join_accepted`, `join_rejected`, `admin_added`, `admin_removed`, `remaining_diamonds`, `remaining_coins`, `target_achieved`, each with its English and Arabic text, its message type (the ones the app already reads, unchanged) and one of three types the user switches in his notification settings: `agencies_requests`, `agencies_admins`, `agencies_earnings` (names and descriptions in en.json/ar.json). AgencyNotifier and AgencyAdminNotifications send through `Notifier::sendSafely` only (no Common::send_firebase_notification / sendOfficialMessage left): the admin edits or switches an event off on the templates page, a signed-out user gets the inbox row and no push, a failing notice is logged and never undoes the decision or the carry that sent it. `requires` names `base:notifier@1`. A server that has the feature gets the ten templates from `feature:upgrade --apply` (insert-if-missing).
- Behaviour that changes with the move: the inbox row's text is the message (its title is the app name, as the push's), not the agency name; a join request is written in the agency owner's language and counted on the owner's unread badge (it used the asker's language, the asker's signed-out state and the asker's badge); a text an admin edited on the translations page for the old `agencyapp::api.*` lines is not carried to the template (the template starts from the declared text). The thirteen `agencyapp::api` lines of these messages are gone (and from lang-moves.json), and `AgencyNotifier::remainingDiamondsCompensation` (no caller) with them.
- The four permissions declared with no name are named by one translation key each (`agencies::feature.permissions.*`, en/ar): browse and edit the agency target settings, suspend and resume agencies, delete agencies. The role screen draws `__($permission->name)`, so the English names are keys of ar.json too. A server that planted them before holds the name derived from the slug and no Arabic: the upgrade task `NameTheAgencyPermissions` writes the two texts once, only on a row that still carries the derived name and no Arabic and only when the name is free (the column is unique).
- Two panel pages any employee could read are gated: the agencies statistics (`GET admin/agency-statistic`, refused 403 without `agencies.browse-statistics`, before anything is read) and the list of the recommendation agencies (`GET admin/recommendation-agencies`, `agencies.browse-recommendation-agencies`; its middleware gated only the national-id pages, and now refuses an action it does not name). Both new permissions are named by a key, offered to the admin position and granted to no existing role on upgrade.
- Three panel controllers with no route are gone with what only they used: AgencyControllers\ChargeController (a charges grid), AgencySettingController (the `agency-settings` screen is AgencySettingsController) and TargetPercentageController, the views `targets/targets` and `target_percentage`, and their three moved-class aliases. AdamChargeGridIdentitySpaceTest runs every case on the charger portal's grid.
- Tests: AgencyNotificationsThroughNotifierTest (the ten templates with their types and message types; the three types with names in both languages; each sender writes one inbox row and one push in the recipient's language; the owner of the agency gets the join request; an event switched off sends nothing; a token scan finds no raw send), AgencyPermissionNamesTest (each own permission is one key that reads in both languages, and the role screen shows it in Arabic; the upgrade task names the planted rows once and keeps an admin's name and a taken name), AgencyPanelPagesNeedTheirPermissionTest (403 without the permission, open with it and for the platform admin, both declared).
- A new agency request tells the staff on their bell, not by a mail: the staff event `agencies.creation_request` (slots.notification_types, audience admin, panel + browser push, type `agencies_creation_requests` named in en/ar) is sent by `Notifier::sendSafely` from `AgencyAppController::notifyStaffOfAgencyRequest` (it was `Mail::to(gmail setting)->queue(SendAgencyEmail)`). The row names the applicant and the agency and opens the requests screen on it (`preview_url` = `agency_request`, registered by the provider: `admin/request-agencies?id=<agency>`); the push is queued on 'notification'; a failure is logged and never decides the request. The mail is gone with what only it used: `Emails\SendAgencyEmail`, the view `emails/gmail` and its eight words in the sixteen language files. The employees switch the type on and off in their notification settings; nobody gets a mail at the `gmail` setting any more.
- Tests: AgencyRequestSurvivesNotificationFailureTest follows the bell (a failing notifier still answers the applicant 200 and leaves him able to retry; the staff row and its push on a consumed queue), AgencyNotificationsThroughNotifierTest (the one staff event and its type names), AgencyRequestEmailAdditionalInfoScopeTest is gone with the mail. Omar's P3 of the roles card: ChangeAgencyActionRaceTest (two processes: a move committed while the panel's move waits for the user's row is the agency the panel closes the gift rows and the join row of; the race worker gets `panel-move`), and the two writers ratchets see `setAttribute`, an `array_merge` array of a write and `increment`/`decrement` (the column or an extra column), each with its shape test. Old reds: ChangeAgencySharedModalTest writes every column gift_logs requires (giftName, receiver_obtain); UserListAgencySlotsTest reads the agency column of the portals' users list (a configure per screen: the card or nothing there, sorted).
- Ziad's review of the second card: the staff bell row of a new agency request (`agency_request`, `admin/request-agencies?id=<agency>`) opened the whole list: the panel turns the library's default id filter off for every grid, and the requests grid had none. It has an `id` filter now, so the link opens that request alone (within the actor's countries, as before).
- Owner 11-15 (fady's admin note, payment_gateways 1.10.112): the owner's top-up of a charge agency (`ShippingAgencyChargeAction`) asks for no reason. The form's `reason` box is the one optional "Admin note" (`admin_note`, `agencyapp::admin.admin_note` in en/ar), trimmed and cut at 255, kept on the ledger row and its invoice, read by panel users only (`Charge` and `ChargeInvoice` hide it from every app answer). A deduction still says why in it, 10 characters at least, refused on `admin_note` before a coin moves. The old `reason` field is not read.
- `agencyapp::api.agencyOwner` ("your user name and your password ... to sign in to the website", with `:Password`) had no caller: gone from en/ar and from lang-moves.json.
- Tests: AgencyRequestBellLinkOpensThatRequestTest (the link the agencies register opens the request it names and not another pending one, for an employee with the screen's permission only), ShippingAgencyChargeAdminNoteTest (a top-up with no note and with the old `reason` keeps no note; a note trimmed, cut at 255, not text = none; a deduction refused with no, short, non-text or `reason`-only reasons and nothing moved, then taken with one; the note in no app answer; the form's field and words), AgencyTextsInOneLanguageTest and AdminAdjustmentConfirmAmountTest follow `admin_note`.

## [1.7.70] - 2026-11-15
- The charge agency's top-up/deduction writes its one reason into `charge_invoices.admin_note` (wallet 1.22.60 merged `reason_en` / `reason_ar`; the action wrote the same text to both). Tests follow the column.

## [1.7.69] - 2026-11-15
- The panel's "change agency" (`ChangeAgencyAction::handle`) moves a host through the membership (`AgencyMembership::changeUserAgency`: the owner's rule, the month closed as moved, the label written by `UserRoles::sync`) instead of writing users.agency_id itself. The user's row is read under its lock. A user in no agency is refused on the server (`agencyapp::api.user_must_be_in_agency`): the button is drawn for members only, the endpoint took any row and put him in an agency with no label. Only the owner of a live host agency is refused (`HostAgencyRules`, with the rule's words); the old check refused the owner of any agency row it found and compared a user id with `owner_id`. A host who owns a charge agency moves like any other host (owner 11-14: roles are separate). The destination is a live host agency whoever the actor is (an unrestricted actor could name any id). The gift rows, the jobs and the old history row are closed and the new history row written as before.
- An accepted invitation writes the joined host's history row (`users_joined_agencies`: member, `Joined`, open), as an accepted join request does (`AgencyService::actionRequestAgency`).
- Not done, on purpose: the invitation's acceptance does not grant the host milestone (`milestones.grant('host')`, as the join request does). The milestones feature is not signed yet and stays untouched until the owner decides.
- AgencyIdWritersRatchetTest: the agencies' own writers are 10 in 6 files (the panel's move no longer writes agency_id).
- Tests: ChangeAgencyActionRulesTest (a forged request for a user in no agency refused over the panel's endpoint and nobody moved; the owner of a host agency refused with the rule's words; a host who owns a charge agency moves labelled a host; the label follows the roles; the destination is a live host agency); HostInviteAcceptRulesTest (the history row of a join); HostAgencyRulesRaceTest (two processes: two invitations accepted at once put him in one agency with one open history row, the second invitation stays open; his own agency and an acceptance at once, both orders: he ends a host in his own agency only, or a host in the inviting one who owns none). The race worker gets `accept <userId> <inviteId>`.

## [1.7.68] - 2026-11-15
- Omar's review of 1.7.67 (P2, owner 11-14: the owner of a host agency is a host in his own and in no other). An agency's invitation accepted in the app (`POST action-invite-agency`, `AgencyHostInviteService::inviteAction`) wrote users.agency_id straight (`AgencyUsers::updateAgencyId`): the owner of a host agency who stood in none became a host in the inviting agency, and a user who joined kept his old label (type_user 0). The acceptance is a join now: it goes through the membership (`AgencyMembership::changeUserAgency`: the owner's rule, the month, the label written by `UserRoles::sync`), in one transaction with the user's row read again under its lock (a join committed meanwhile is refused, not overwritten). The owner is refused with `agencyapp::api.owner_stays_host_in_his_agency` (the invitation controller passes the rule's words to the app), he is not moved and the invitation stays open. `AgencyUsers::updateAgencyId` is gone (no caller).
- AgencyIdWritersRatchetTest sees every shape of a write of agency_id: a model's property on any variable, `SET agency_id` in raw SQL before any WHERE, an update or a forceFill with the key on any variable, an insert or a create on users; a shape test lists them and the reads it must not count. Outside the agencies it counts 6 files (CountryAccount 2, RegionAccount 1; charges.agency_id in EntityWalletService, UsersChargeAction and ShippingAgencyCoinsEngine 2; target_system_switch_hosts.agency_id in SettleTargetSystemSwitch). The agencies' own writers are counted too, 11 in 7 files (the membership, the null membership, the agency's observer, the admin's agency form, the panel's move, the profile's move, the members' move).
- `AgencyMembersMove::moveAll` says why it has no owner rule (the agency's owner is not moved; anyone else is a host and stays one).
- Tests: HostInviteAcceptRulesTest (the owner refused and not moved, the invitation open; a user joins labelled a host; a refused invitation moves nobody), RolesKeyAnswersTest (my-data carries `roles`; UserPayload answers `roles` preloaded, no further statement), SyncRoleLabelsCommandTest (`--chunk`: read that many at a time, the count and the writes span every chunk).

## [1.7.67] - 2026-11-15
- Adam's review of 1.7.66. The port `agencies.release_member($userId)` (ReleaseMember): another feature that lets a user go from one of its seats (the BD's, a country's or a region's account) sends him here instead of writing `agency_id = 0, type_user = 0` itself. Anyone else leaves his agency through the membership (his month closed, gift rows and job finished, history row stamped, label written); the owner of a live host agency stays a host in it (owner 11-14) and only his label is written. AgencyIdWritersRatchetTest counts every write of users.agency_id outside the agencies (CountryAccount 2, RegionAccount 1 left, Hesham's patch FOR-AdminPositions-release-member-1115).
- The rules and the label read under locks: `UserRoles::forIds($ids, locked: true)` reads each user's row FOR UPDATE in id order, then the agencies he owns under a shared lock, one id at a time, inside a transaction; HostAgencyRules and `sync` use it. A host agency written for a user and his move into another agency at once: the second waits for the first and is refused (HostAgencyRulesRaceTest, two processes, both orders). `AgencyService::create` is one transaction of its own.
- Tests: DailyReportProgressOnlyTest (a member labelled 3 gets his progress row), TargetLadderChangeCounterResetTest (the ladder offset reaches a member labelled 3), HostAgencyOwnerRulesTest (a member still pointing at a deleted agency is taken out and labelled), UnitTargetEligibilityFollowsTheMembershipTest; the race worker gets `own-agency` and `move` waits for `--start`.

## [1.7.66] - 2026-11-14
- Roles are independent (owner 11-14; plan roles-independent-plan-1114, card 1). `UserRoles` (Support/Roles) reads each role where it is true: a host is in an agency now (`users.agency_id > 0`), a host agency's owner and a charge agency's owner own a live agencies row of type 1 / type 2, a BD carries `users.is_bd`. `of()`, `forIds()` (two statements for any number of users), `ofModel()` (the preloaded relations). `users.type_user` is a label computed from the roles (`legacyTypeUser`: 4, 2, 1, 3, 0 in that order, a host before a charge agency so the readers still on the number keep him a host; a stored 5 stays and is no role) and `UserRoles::sync` is its one writer (with is_host); the membership, the agency's observer, the admin's agency form and the profile actions call it. Every other write of type_user in this feature is gone, and TypeUserWritersRatchetTest counts the writers left in the other features (Bd, AdminPositions, Form, Wallet).
- The owner of a host agency is a host in it, compulsory (`HostAgencyRules::assertMayBeHostIn`): the membership (move, kick, leave; the deletion's last step excepted, the agency is gone then), the app's join and leave requests, the panel's kick and the profile's kick and move refuse him with `agencyapp::api.owner_stays_host_in_his_agency`. A host in another agency may not own one (`assertMayOwnHostAgency`): the app's agency request (before any upload), the admin's agency form (it moved him out of his agency before; now refused, nobody is moved) and the agency's observer (creating, a new owner) refuse with `agencyapp::api.host_in_another_agency_cannot_own`. The agencies API passes that refusal's words to the app. The rule reads the user's row under a lock inside a transaction.
- Readers: `user_types` is each role (1 host, 2 host agency owner, 3 charge agency owner, 4 BD), not a ladder on type_user (a stored 3 or 5 came out "host agent"); a new `roles` key (names) in my-data and as a preloadable UserPayload key (the preload reads ownAgency and shippingAgency). `ChargeAgents` has no type_user 3/4 (the agency row only). `DiamondCredit`: user diamonds for anyone in no agency (`agency_id = 0`), whatever his label. The `!= 0` / `!= 3` / `= 1` filters (salary pass and sweep, settle, ladder reset, members, the host earnings screens, free users, the card's diamonds) read the membership: an agency's owner is listed among the hosts, and a member labelled 3 is priced as a host.
- The user forms show the roles read only (the type select and its rules are gone; a posted type_user is ignored on every users form). The report form shows agency_id, is_host and type_user read only (they changed with no membership: no salary closed, no owner rule).
- `agencies:sync-role-labels` (dry run by default, `--apply`): writes every user's label from his roles once, for the coordinator to run per client with the owner's word.
- Tests: UserRolesTest, HostAgencyOwnerRulesTest, UserFormRolesReadOnlyTest, SyncRoleLabelsCommandTest, TypeUserWritersRatchetTest, AgencyOwnerVacancyTest (a host of another agency as the new owner); DiamondCreditTest, EarningsPagesTest, PortalHostTargetsTest, EarningsEngineMoneyPinTest, SalarySweepSkipsHostsAfterFirstChunkTest, AgencyMembershipRealRowsTest, ReportUserFormDrawsOnlyThisServersColumnsTest, UserTypesPreloadTest and HostTransferCarryTest follow the rule.
- Version note: 1.7.65 is left for elshamy/tests-off-users-settings-1114, whose 1.7.64 collides with the 1.7.64 already on int/final-srv.

## [1.7.65] - 2026-11-14
- Tests only (owner 11-14: the wallet's Balance Correction screen, `admin/users-settings` / `UserSettingController`, goes; "Deduct balance" on the user's profile takes its place, on walid's branch). No test of this feature reaches that screen any more, and every one passes with and without it.
- UserSettingDiamondWriteTest is deleted: each of its ten cases drove the screen's edit form (its rendered payload and its PUT), so none has a meaning without it. What it protected stays protected at the doors that remain: a deduction is taken off the live balance and never off the figure the page showed, only a positive whole number is taken, a reason is required, nothing goes below zero and nothing ever rises (the wallet's DeductBalanceTest); an absolute balance posted to the user report is discarded and a raise is refused (ReportUserFormWriteTest, ReportUserCoinsOnlyGoDownTest, ReportUserRefusesDiamondAndDollarIncreasesTest).
- SubAccountPasswordChangeTest: the "no show page prints the password hash" guard scans every show page of `app/` and `Modules/` in place of a list of four files, one of them the removed screen (a path list breaks on a deleted file and misses a new one).
- UserFormSalaryPhantomColumnTest: `UserSettingController` leaves the list of user forms that must not bind the dropped `salary` column, and its "edit screen renders" case goes; the user report case stays. Two cases were already red on int and are fixed: the source reader also reads the user report's own field helpers (`self::field($form, type, column)` and `balanceField($form, column)`; it read none of them and said the form proved nothing), the family members controller has no `form()` any more and is checked only if one comes back, and the user report render looks for `agency_id` (this feature's column) in place of `vip` (the VIP feature's, not drawn without it).
- AdminAdjustmentConfirmAmountTest: the ceiling's second typing is tested on the user report door only; the deduct door's ceiling is the wallet's (DeductBalanceTest). Version note: 1.7.59 to 1.7.63 are on other branches of mine (not merged yet); whichever merges second orders this file and signs again.

## [1.7.64] - 2026-11-14
- Tests only (Adam's review of 1.7.57). AgencyDeletionTest::test_the_coins_line_is_given_the_agency_not_its_owner: with the fake ledger, the coins' line is given the agency's id (`[agency, 'coins', 5000, 'account_deleted_agency_coins_<id>', 'forfeit:agency:<id>:1:agencies:agency_coins_<id>']`), the owner is given no line, and the agency's coins are 0 after. AgencyForfeitAdamReviewTest (Adam's tests, on the real wallet): a second deletion and a second settling write nothing more and charge no member (A1); late commissions: one credit with no operation delivered twice is one line, two operations of the same amount are two lines and a repeat of the first is not a third, a different related id is another credit (A2); the same operation on two deleted agencies is one line each (A3).
- Version note: 1.7.58 to 1.7.62 are held by elshamy/withdraw-kind-shows-earnings-1114 and elshamy/agency-delete-lock-feed-n1-1114; the merge order is lock-feed, withdraw-kind, then this one.
- No change of behaviour. Mariam's finding (11-14, red on 1feaed8dff): the deletion sent the owner to `wallet.record_forfeit` as the user, and the real wallet refused him ("this account is not being deleted now"). That was fixed by 1.7.44 (6b item 2: `AgencySettler` through `AccountForfeiters`, the line on the agency's own account), merged into int/final-srv at 7536cfa253; branches made before that merge still have it.
- Tests on the REAL wallet (no fake ledger): AgencyDeletionTest::test_the_real_ledger_takes_the_coins_and_the_dollars_of_an_agency_whose_members_move (members move, the dollars and coins lines on the agency's account, nothing on the owner's) and ::test_a_late_commission_on_the_real_ledger_is_one_line_however_often_it_is_delivered (one line for one credit delivered twice). test_the_real_ledger_writes_the_profit_line no longer skips when the wallet does not answer: this feature requires it, so that fails.
- CHANGELOG: akram's two unsigned "Tests only" entries (1.7.42, 1.7.41) are folded into 1.7.43, the signed release that shipped them on int/final-srv; with them, 1.7.41 and 1.7.42 appeared twice and the agencies feature could not be signed again.
- Merge of int/final-srv (7a82bb5ff1): its 1.7.53 (admin-no-increase-and-language-1113) sits under this one; one signature for both. Version note: 1.7.54 to 1.7.56 are held by elshamy/report-user-no-increase-1114 and elshamy/drop-core-wallets-1114, so this is 1.7.57.
- Shipped with this version on int/final-srv (they were 1.7.42 and 1.7.41 of akram/charge-king-tiers-1113, never signed; the 6b branch had its own 1.7.41/1.7.42 below, and the two headers twice made every later signing refuse): tests only: the charge agency case of ChargeKingApiTest uses the real charge agency (agencies.type 2) instead of type_user 3.

## [1.7.63] - 2026-11-14
- The host's withdrawal kind is for a user who is a host in an agency NOW, whatever else he is: `HostWithdrawerKind` reads his membership (`users.agency_id > 0`, read again from the database, a deleted user has none) and no longer `type_user` (owner 11-14: "a charge agent is one thing and a host another; a host may own a charge agency, and an owner may be a host in his own agency; each is separate"). `type_user` holds one role only (0 user, 1 host, 2 host agent, 3 charging agent, 4 host agent and charging agent, 5 admin), so 1.7.59's `type_user = 1` left out a host who owns a charge agency (3 or 4) and an owner who is a host in his own agency (2). Now: a host who owns a charge agency has `host`; an owner in his own agency has `host` and `host_agency`; a charge agency's owner in no agency has no `host`; a host who left has none until he joins another agency, as before.
- The hold reads the host again under his row's lock (`reserve`): the add-on finds him (`seat`) before its transaction, so a host who left his agency in between was given a request with his dollars held (Adam 11-14). Now that request is refused with `not_allowed` and nothing is held. A request made while he was a host and still pending when he leaves is decided as before, once.
- FEATURE.md no longer lists `shows_earnings` among the my-data keys (it left my-data in 1.7.59).
- Correction of 1.7.58: its rule (`User::showsEarnings` for a former host who still holds dollars, and the host kind asking it) did not reach a merge as written; 1.7.59 replaced it before int, and `showsEarnings` is gone. The rule in force is the one above.
- Tests: HostKindIsForAHostInAnAgencyNowTest (an owner who is a host in his own agency is offered `host` and `host_agency`; a host who owns a charge agency, type_user 3 and 4, is offered `host`; a charge agency's owner in no agency is not); HostWithdrawerKindTest's pot cases follow the membership (an owner in his own agency, type_user 0, 3, 4, 5 in an agency: a pot; a charge agency's owner in no agency: none); HostKindAdamReviewTest (Adam's review: a former host gets 403 on quote, request and methods and no kind over HTTP; a request pending when its host left is decided once either way; a host who leaves between the seat and the hold is refused and holds nothing; every type_user in an agency is a host and none in no agency; my-data has no `shows_earnings`); HostWithdrawalLeaveRaceTest (a committing race: he leaves from another connection after the request's transaction has read him once, and the hold, a current read under the lock, refuses).
- Version note: 1.7.60 and 1.7.61 are held by elshamy/agency-delete-lock-feed-n1-1114.
- The host's withdrawal kind is for a host in an agency NOW (Salim, after the app moved the dollars to the agency page for the host only, app a930e96f4): `HostWithdrawerKind::requesterSourceId` answers a live user with `type_user = 1` (`UserHostType::HOST`) and `agency_id > 0`, read again from the database. A host who left has no kind (his dollars stay in his wallet) until he joins another agency; an agency's owner (type_user 2) and a BD keep their own kinds; a balance alone is no host. This replaces 1.7.58's rule (former hosts holding dollars counted).
- `shows_earnings` leaves my-data and `User::showsEarnings` is gone: the app no longer reads it (grep of the app at a930e96f4 and of the server: no other reader). my-data keeps `user_jobs`.
- Tests: HostKindIsForAHostInAnAgencyNowTest (was EarningsTabVisibilityTest, black box through GET withdrawal/kinds: never in an agency `kinds: []` and no `shows_earnings` in my-data; a host; a host who left with dollars, then joins another agency; dollars alone; an agency owner keeps `host_agency`; a BD keeps `bd`; a BD who is also a host gets both). HostWithdrawerKindTest: a host in an agency now has a pot and nobody else (left with dollars, owner, dollars alone, type_user 1 with no agency, agency_id with type_user 0, deleted), and a host who left gets the kind back in another agency with his dollars.
- App strings (`Resources/i18n/app/ar.json`) for the app's agency page (app 4bad10309): "Dollars balance" (رصيد الدولارات) and "Monthly Data" (البيانات الشهرية); the other languages come from the translation system.
- Merge of int/final-srv (cdb8233faa): its 1.7.57 sits under this one; one signature for both.
- The wallet's dollars tab and the host's withdrawal follow ONE rule (owner 11-14: "the withdrawal does not show for whoever has dollars; the BD and the host agency have their own wallet in their pages"): `User::showsEarnings` is a host only, a host now (a member of a host agency who is not its owner: the owner sits in his own agency too) or a former host who still holds host dollars (a join log row as a member, and `users_wallets` balance - cut_amount > 0, a held request included). A balance alone, an agency's owner, a BD: false. Before, it was "ever in an agency, or owns one" (#359), true for every agency owner.
- `HostWithdrawerKind::requesterSourceId` asks `showsEarnings` on the user read again from the database (a deleted user has none), instead of `is_host` or any dollar balance: GET withdrawal/kinds offers `host` exactly when my-data says `shows_earnings: true`. The host agency's and the BD's kinds are unchanged (their own pages).
- Inventory on appgo-test before the change (Samy, read only): 0 live users with a dollar balance; the agencies feature is not installed there.
- Tests: EarningsTabVisibilityTest rewritten to the rule, black box through my-data and GET withdrawal/kinds (never in an agency with nothing: `kinds: []` and false; a host; a former host holding dollars and one paid out; dollars alone; an agency owner; a BD; a BD who is also a host); HostWithdrawerKindTest's host is a member of an agency, and its pot cases follow the same rule (owner, is_host with no agency, dollars alone: no pot), plus the kind reads the membership as it is now.
- Version note: 1.7.55 to 1.7.57 are held by elshamy/report-user-no-increase-1114, elshamy/drop-core-wallets-1114 and elshamy/agency-deletion-forfeit-entity-1114, so this is 1.7.58.
- Merge of int/final-srv (7caf4e9e1d): its 1.7.56 (report-user-no-increase-1114, over 1.7.54/1.7.55) sits under this one; one signature for both.

## [1.7.62] - 2026-11-14
- The agencies install no longer stops on a server whose `users` already carry the agencies' columns from the old single app with no line of the migrations that add them (appgo-test 11-14: 1060 Duplicate column 'exchange_diamonds'; Meow Live and the clients have the same columns). The four migrations that added a users column with no guard skip a column that is already there, as 2024_02_21_081523 has done since 1.6.17: 2023_01_03_103516 (agency_id), 2023_10_03_072351 (today_days, monthly_days, total_days, each on its own), 2024_05_13_140807 (join_agency_date) and 2025_01_26_151717 (exchange_diamonds). On a server where the column is missing they do what they did; where they already ran they do not run again; the only change is where they used to fail. The column keeps what it holds, and 2026_10_29_200000 still converges exchange_diamonds to BIGINT. Every other users column of the feature is added through the guarded `AddsUsersColumns`, and the index migrations already check. The migration inventory is written again for these four.
- Tests: AgenciesInstallOnAnEmptyServerTest::test_agencies_install_on_a_server_whose_users_already_carry_the_columns (the six columns in their old shapes, with a user's figures, before the real `feature:install agencies --apply`: exit 0, every migration Ran, the figures kept, exchange_diamonds a BIGINT).
- An agency's deletion locks its people one row at a time, in id order, each by its id alone (`where id = ?`), in place of one `where id in (...)` statement forced through the primary key. That statement is the optimizer's choice: on the test server's small table (4 users, MySQL 8.0.46) its plan was a scan of the whole primary key, with the hint or without it, and it held every user it passed, so a member joining at that moment waited 50 s for a row that is not the agency's (`test_a_member_row_locked_elsewhere_is_a_change_answered_at_once`: 1205 there). A lookup of one primary key holds exactly that row on any statistics. The family order (users, then the BD, then the agency) and the NOWAIT read again once the agency is held are as before.
- Tests: AgencyDeletionReadsItsPeopleWithoutWaitingTest's lock test now checks what is held, not the hint: when the agency is about to be locked, another connection finds the owner and the member held and the user between them and the one after them free, and the locks of users came in id order.
- A new UserPayload key `user_types` (owner `agencies_user`): its value is the user's `user_types`, and its preload loads the charge agency of every user of the query at once (`with('shippingAgency')`). A list of users that adds the key to its `UserPayload::preload` reads the agencies once for the page; the moments' feed read them once for each author (`MomentFeedQueryCountTest`: 9 cards, 9 statements of agencies). The feed takes it once it adds `'user_types'` to its `Moment::authorWith()` preload (the moments' owner). FEATURE.md lists the key.
- Tests: UserTypesPreloadTest (5 users preloaded by the key answer their types with no statement, each the same as the user read alone; without the preload each one costs a statement of agencies).

## [1.7.58] - 2026-11-14
- Tests only (owner 11-14: `core_wallets`, `core_wallet_transactions` and `CoreWallet` go): ChargeInvitationCommissionNeverFailsTheChargeTest no longer needs `core_wallets` and no longer compares the `invitation_code_wallet` balance. It still proves that an invitation commission never fails a committed charge, and that a failed, retried or replayed commission is booked once (one `user_earn_invitations` row per charge and the inviter's percentage moved once). Its three dollar-charge cases price the dollar the way the wallet does since Wallet 1.19.0 (100% of a coin price pinned to 50 coins per dollar, in place of the retired `withdrawal_rate_user_to_user`), and its queue-down case's stand-in dispatcher implements the whole Dispatcher contract (`dispatchAfterResponse`, `chain`). The file was skipped whole on a server without the invite code (`user_code_invitations` missing), which hid both. The migrations 2026_09_17_230000, 2026_09_24_130000 and 2026_09_28_100300 name `core_wallets` in their comments only and read no such table. Version note: 1.7.53 to 1.7.55 are on the report user branch (not merged yet); whichever merges second orders this file and signs again.
- Integration: carries the 1.7.56 test change of the drop-core-wallets branch over 1.7.57; re-signed.

## [1.7.57] - 2026-11-14
- Integration of the report-user merge: the coin box of the user report takes the wallet's deduction label and help (`wallet::wallet.coin_deduction`, `coin_deduction_help`), the deduct-only help is the one of every balance outside the coin box that only goes down (the wallet's `NO_INCREASE_COLUMNS` and `room_coins`), and a raise of `room_coins` stays refused with `balance_increase_refused` (the test that said it lands is now the one that says it is refused).

## [1.7.56] - 2026-11-14
- The user report's coin box is the wallet's DEDUCTION field, the same as the Balance Correction screen (owner 11-12: an admin charges or deducts coins, never raises the number; coins come in through the admin charge on the ledger): its label is "Deduction" and its help `wallet::wallet.coin_deduction_help`, the admin types how many coins to take, read by `AdminBalanceAdjustment::deductionDelta`, and its confirmation above the ceiling is that same number typed again. A negative number (a raise typed the old way), zero or a fraction is refused with the wallet's 422 `coin_deduction_invalid` before anything is read or written. Before, a raise reached `AdminBalanceAdjustment::record` inside the transaction and ended as a 500.
- The points only go down from here too (owner 11-14), through the wallet's list (1.22.47 adds `points` and `total_points` to `NO_INCREASE_COLUMNS`; merged from walid's branch): a raise is the wallet's 422 `admin_increase_forbidden`, and the points box carries the deduct-only help.
- The deduct-only help is one key with a wording for any balance, `report_user_deduct_only_help` (ar, en), in place of `report_user_diamond_dollar_deduct_only_help`, whose text named only diamonds and dollars and said "admins add coins" (both wrong now).
- Tests: ReportUserRefusesDiamondAndDollarIncreasesTest (a points raise refused, a points deduction lands, room_coins outside the list still lands, the coin box refuses -250, 0 and -1 with 422 and no ledger line and takes 250 typed as 250, the help of points and coins); ReportUserDeletedAccountCorrectionTest and ReportUserFormDrawsOnlyThisServersColumnsTest correct by deduction; the wallet's door baseline counts 16 doors in ReportUserController (points: its list entry and its field, all behind refuseIncreases).
- The flowers are gone from the user report (owner 11-14: "flowers and flowers_value, clean them out of the code"): no box (value or correction) on the edit form, no row on the detail page, and `flowers` / `flowers_value` are out of the balances `applyBalanceAdjustments` corrects, so a hand-made PUT that names them (absolute or `_adjustment`) moves nothing. The keys "Flowers" and "Flowers value" leave ar.json and en.json. The columns stay on `users` (the Gifts feature adds them; their drop is another card), and the executed migration 2026_09_28_100300 is not edited.
- Tests: ReportUserRefusesDiamondAndDollarIncreasesTest (no flowers box or row; a hand-made PUT of both columns moves neither); UserSettingDiamondWriteTest no longer lists the flowers among the balances it expects a correction box for.
- The user report's balance correction refuses a JSON `true` on a whole diamond column (diamond_balance, monthly_diamond_send, total_diamond_send, total_diamond_received) with the wallet's 422 `admin_increase_forbidden`, and the column does not move (Adam 11-14). Before, `true` passed the field's `integer` rule and `refuseIncreases` (`is_numeric(true)` is false), and the writer's `(int)` made it +1 on every request. The refusal is the wallet's (1.22.46, `AdminBalanceAdjustment::refuseIncreases` refuses any value that is not a number), merged here from `walid/admin-coins-only-1113`; no code of this feature changes.
- Tests: ReportUserRefusesDiamondAndDollarIncreasesTest, a JSON `true` on each of the four columns (422, unchanged; red without the wallet's 1.22.46), and `false`, an array and non-numeric text on each (the `integer` rule sends the admin back with the box's error; unchanged).
- Version note: 1.7.52 is held by another open branch of this feature.
- The user report's diamond and dollar boxes (every column of `AdminBalanceAdjustment::NO_INCREASE_COLUMNS` the form draws) carry a deduct-only help, `report_user_diamond_dollar_deduct_only_help` (ar, en; one key, the other languages from the translation page), instead of "Amount to add, or a negative amount to deduct": since 1.7.50 a raise of them is refused. The other balances keep the add-or-deduct help.
- Tests: ReportUserRefusesDiamondAndDollarIncreasesTest (the key in both language files; the edit page draws it under diamond_balance and old_usd, and the add-or-deduct help under points).
- The user report's balance correction (PUT `admin/report_user/{id}`, `ReportUserController::applyBalanceAdjustments`) refuses a raise of any column of `AdminBalanceAdjustment::NO_INCREASE_COLUMNS` (every diamond and dollar figure of a user) with the wallet's 422 `admin_increase_forbidden`, before anything is read or written, through `AdminBalanceAdjustment::refuseIncreases` (the same check as the wallet's `UserSettingController`). Before, the saved hook raised diamond_balance, old_usd, target_usd, target_token_usd and total_diamond_received with a raw update the wallet's form guard never sees (owner 11-13: an admin adds coins only; Adam 11-14). A deduction of those columns still lands, and a balance outside the list (points) is not judged.
- Tests: ReportUserRefusesDiamondAndDollarIncreasesTest (each column of the list refused and unchanged, a raise beside another correction refuses both, a deduction of each drawn column lands, a raise of points outside the list lands); ReportUserFormDrawsOnlyThisServersColumnsTest posts a deduction of the absent column (a raise is refused first now).
- Version note: on the base of `walid/admin-coins-only-1113` (1.7.41 there); the other open branches of this feature hold up to 1.7.49, so this is 1.7.50.

## [1.7.54] - 2026-11-14
- The "Negative Balance Fix" screen (`reset-balance`) is gone, with its action `ResetUserEarnings` and its controller (owner decision 11-13: a negative balance stays until the coming earnings cover it; nothing zeroes it by hand). The route entry, the action registration and the old `reset-salary` redirect go with it. The permission keys `*-reset-user-earnings` stay declared (rows already on servers).

## [1.7.53] - 2026-11-14
- The agency settings screen no longer reads `make_rooms_top` (owner 11-14: the setting is off the agency settings). It read the rooms feature's setting and handed it to `agencyapp::agency_settings`, which never drew it. The setting itself stays the rooms feature's (`/admin/rooms/make-top`). Test: AgencySettingsReadNoRoomsTopTest.
- One field per text, not one per language (owner 11-13, the translation system): the owner's coin correction of a shipping agency takes ONE `reason` (it is a note on the correction, written in whatever language the admin types it, stored in both columns of the invoice as the region's correction does), not `reason_en` / `reason_ar`; the "reason ar" / "reason en" labels are gone. The agency page reads a country's name through `Country::transName()` and a gift's through `LocalizedText`, not `e_name` by the panel language. Ratchet lines removed from tests/baselines/per-language-fields/AgencyApp.json (the `name_ar` of the app-feature row stays: the base's AppFeatureSeeder reads it).
- Version note: this card's two blocks were numbered 1.7.41 and 1.7.42 on its branch; int/final-srv has its own 1.7.41 and 1.7.42 (tests only) and the old salary withdrawal's removal (6b) holds 1.7.44 and 1.7.45, so they are 1.7.46 and 1.7.47 (merge of int/final-srv ebbc2cd47b, 2026-11-14).
- The administrator adds coins only (owner 11-13): no diamonds field on the users forms. The platform's hosts form (`ag/users`) and the shared users form (free and family users) drew `user_diamond` for an account holding `edit-user-balance-fields`: on a host it ADDED the typed number to this month's diamonds (the target, then the pay in dollars) and to `total_diamond_received`, on a plain user it set `total_diamond_received` up or down, with no ledger line. Its guard compared the hidden `oldDiamondValue` the browser itself posts, so it guarded nothing. The field, the hidden copy, the guard and the `user_diamond` mutator are gone; both forms ignore a posted `user_diamond` / `oldDiamondValue`. The card's `user_diamond` stays readable. AdminUserFormsWriteNoDiamondsTest (red on 33784511a2: 87654 -> 88654 diamonds of the month, 123456 -> 212110 received; a plain user's 123456 -> 1000).

## [1.7.52] - 2026-11-14
- `AgencySettler` holds the agency first, then reads its people as they are now WITHOUT waiting (`for update nowait`): a person locked elsewhere is a change, refused at once in the admin's words (`delete_agency_members_changed`). Inside the agency's deletion the people are that transaction's own locks already. 1.7.49 read them first and waited, which deadlocked with the deletion of the same agency (the settler's lock on the agency's index met the deletion's move of its members); holding the agency and then waiting deadlocked too (the deletion holds the people, then waits for the agency). Found by a two-process race written for Mariam's R3b (a settler that held the agency before its people lived): HostTransferCarryTest::test_race_an_agencys_settling_and_its_deletion_never_deadlock (the race worker has a `settle` side, `AccountForfeiters::run('agency')` on its own, and prints the cause a settling wraps, a deadlock among them).
- Mariam's R3c (a soft-deleted user counted as a member lived): AgencySettlerCountsMembersNowTest::test_a_soft_deleted_user_of_the_agency_is_no_member_and_the_agency_is_settled.
- Version note: `elshamy/report-user-no-increase-1114` holds 1.7.50 and 1.7.51, so this is 1.7.52.

## [1.7.49] - 2026-11-14
- `AgencySettler` counts the agency's members as they are now: its people are locked first (users, then the agency) through the agency's index alone, and the count is of what that locking read returns (live users, the owner excepted, as `AgencyMembersMove::count`). Before, the count was a plain read, which in the caller's REPEATABLE READ transaction is the snapshot of its first read: a settler run on its own could give up the balances of an agency a member had joined since (the coordinator 11-14, after the BD's settler in bd 1.2.115). Test: AgencySettlerCountsMembersNowTest (a host joins from another connection after the first read: refused, nothing given up).
- Version note: the one-language card (`elshamy/admin-no-increase-and-language-1113`) holds 1.7.46 to 1.7.48, so this is 1.7.49.

## [1.7.45] - 2026-11-14
- Merge of int/final-srv (59a135e276): this file now holds the report screen's 1.7.43 (int) under 1.7.44 (6b item 2), in version order; one signature for both.
- `requires` names `wallet@^1.22.45`: the settler records through `FeatureCalls::require` on the agency's own account (`account_kind` / `account_ref`), which `wallet.record_forfeit` accepts from 1.22.43 on (an entity inside a settling of `agency` or `late`), and 1.22.45 is the wallet this branch was measured with (Mariam's review of 6b item 2). An older wallet would refuse every deletion of an agency that still holds dollars or coins.
- The tests that read the real ledger (AgencyDeletionTest::test_the_real_ledger_writes_the_profit_line, and the race tests of HostTransferCarryTest) run against that wallet.

## [1.7.44] - 2026-11-13
- A deleted agency gives up what it holds through the base's port (6b item 2): `AgencySettler` is this feature's settler of `AccountForfeiters` for the subject `agency` (registered from the provider, with `gone()`: an agency is gone once its row is deleted), and `feature.json` declares `"account_settlers": ["agency"]`. `AgencyDeletion` moves the members, then runs `AccountForfeiters::run('agency')`; a refusal of the settler (members left, dollars held for a withdrawal, no `wallet.record_forfeit`) is the deletion's refusal in the admin's words, and nothing of it stays.
- The dollars and coins are recorded through `FeatureCalls::require` on the agency's own account (Walid's entity shape, `walid/wallet-settlers-1113`): key `forfeit:agency:<id>:1:agencies:<thing>`, things `agency_<id>` and `agency_coins_<id>` (coins as a whole number). No owner is needed any more: an agency whose owner left or whose owner's user is gone is deleted and recorded like any other (the refusals `delete_agency_no_owner_for_its_dollars` and `delete_agency_no_owner_for_its_coins` are gone, ar and en).
- A commission that lands after the deletion (`forfeitLateCredit`) is a late settling of the agency (`AccountForfeiters::late('agencies', 'agency', ...)`, refused for a live agency), keyed by the credit as before; it no longer needs an owner either.
- Tests: AgencyDeletionTest (the port and the declaration, the settler's own refusal of members, a second settling writes nothing, the entity keys), AgencyDeletionReviewTest (no owner is recorded on the agency, a late credit of a live agency is refused), RetireTheOldSalaryWithdrawalAddOnTest (the live withdrawal screens in the same section stay: withdrawal-requests, withdrawal-requests-log, withdrawals-log, reset-balance). The tests that read the real ledger stay red until Walid's Wallet change is merged. Version note: 1.7.43 is the report screen's card (not merged yet); whichever merges second orders this file and signs again.

## [1.7.43] - 2026-11-13
- The user report screen (PUT `admin/report_user/{id}`) reads the coin field as the wallet's deduction (`AdminBalanceAdjustment::deductionDelta`, the same reader as the users-settings screen since Wallet 1.22.8): a positive whole number N takes N coins, with its coin history line, its coin ledger leg and its `charges` row. Before, the screen read the field with a sign, so every positive number reached the ledger's refusal of an increase (HTTP 500, nothing moved) and a negative one still deducted. Zero, a negative or a signed number is now a 422 `coin_deduction_invalid` that writes nothing (Mariam and Walid 11-13).
- `room_coins` only goes down from this screen (owner 11-12: an admin takes coins, coins come in through a charge): an increase is a 422 `balance_increase_refused` (`report_user_increase_refused`, ar/en) refused before anything is read or written, also when a valid coin deduction is posted beside it; a negative amount still deducts. The coin field and room coins have their own help texts (`report_user_coin_deduction`, `report_user_coin_deduction_help`, `report_user_deduct_only_help`, ar/en).
- `gold` is not a balance of this screen (it was already out of the form and of the adjustable list): a `gold` or `gold_adjustment` posted by hand is not written, tested.
- Tests: ReportUserCoinsOnlyGoDownTest (new); ReportUserDeletedAccountCorrectionTest's live control and ReportUserFormDrawsOnlyThisServersColumnsTest's absent-balance case deduct 250; the Wallet's ReportUserFormWriteTest loses its `gold` cases (the fractional case moves to `old_usd`), types the coin field as a deduction, and pays the coins that land while the page is open straight into the column (the package purchase it went through is retired and refuses every id). Version note: 1.7.41 and 1.7.42 are on the branch of the old salary withdrawal's removal (not merged yet); whichever merges second orders this file and signs again (the coordinator, 11-13).

## [1.7.42] - 2026-11-13
- Tests only: the charge agency case of ChargeKingApiTest uses the real charge agency (agencies.type 2) instead of type_user 3.
- Tests only: ChargeKingApiTest no longer tests a leaderboard, a won-event card and previous winners (those routes and the charge-king-winner command are gone with the ranking, owner 2026-11-13); the tier claim tests stay.
- The deletion locks its people with `FORCE INDEX (PRIMARY)`: a server's statistics made MySQL lock them through `users_id_country_id_lat_long_index` (its first column is the id too), another index than every other lock of users in the family (John's gate on 5db5fab955). Same rows, same order.

## [1.7.41] - 2026-11-13
- Tests only: ChargeKingApiTest no longer tests a leaderboard, a won-event card and previous winners (those routes and the charge-king-winner command are gone with the ranking, owner 2026-11-13); the tier claim tests stay.
- The old salary withdrawal add-on (`salary_withdrawal`, a child of this feature) is removed (owner 11-13: the old system goes with its code, the host-to-agency earnings transfer goes with it, no replacement; its requests were moved to the withdrawal feature's requests). What this feature took from it:
  - The relation `User::userSalary` (the host's earnings row of the asked month in his agency) and the attribute `month_diamond` are registered here (`AgencyUserSurface`), under the same owner `agencies` they always had. The add-on used to register them; without it the agency owner's host report (`history-data-agency`) would answer `total_used` 0 and `diamonds` null for every host. HostReportReadsTheMonthRowWithoutTheOldWithdrawalTest.
  - The gates of its screens and the write gates it planted are retired from here (`RETIRED_SALARY_WITHDRAWAL_PERMISSIONS`, through `FeatureRegistrations::retiredPermissions`): earning withdrawal requests, transaction request problems, withdraw types, get salary requests, and create/edit/delete of internal sales system report. The user-withdrawal gates are not retired (the wallet's withdrawal queue checks them).
  - The upgrade task `RetireTheOldSalaryWithdrawalAddOn` closes the add-on's `app_features` row (never deletes it) and switches `SalaryWithdrawal` off in modules_statuses.json, once. It is refused (not recorded, tried again on the next upgrade) while the withdrawal feature does not answer `withdrawal.old_move_blockers` or answers an old request still open (an open dispute or an anomaly of the move). A server that never had the add-on has nothing to close.
  - The null relation `Agency::salaryRequests` is gone (nothing asks it); `User::userSalary` is listed as this feature's.
- The add-on's 15 migrations keep their names and bytes in `database/migrations/retired/salary_withdrawal/` (in the migrations inventory, never run); its tables are kept for the history.
- `RetireTheOldSalaryWithdrawalAddOn` asks `withdrawal.old_move_blockers` only before it closes an OPEN `salary_withdrawal` row (what the apps read). A `SalaryWithdrawal=true` entry in modules_statuses.json with no open row (a folder that is gone, e.g. a development copy of the switch file on a fresh install) is put off without asking: 1.7.29 refused such an install of the agencies feature when the withdrawal feature was not there (AgenciesInstallOnAnEmptyServerTest, BdInstallRemoveTest).
- `RetireTheOldSalaryWithdrawalAddOn` also takes the add-on's two menu rows off a server that had it (`withdrawal-settings`, `withdraw-types`: pages no longer there), with the roles' links to them and the add-on's menu records, and their section `Withdrawals` when nothing of another feature is left in it (a section they were never in stays). A refusal (an old request still open) leaves them as they were (Hind's review of 6b).

## [1.7.40] - 2026-11-13
- Documentation only (Adam 11-13), `AgencyDeletion::forfeitLateCredit`: a late commission with no operation is keyed by what it is, so two such credits the same in every field are one profit line (the second taken as the first delivered again, the choice the BD's line makes too); a credit that may truly come twice carries its operation. Tests W2 (a wallet write for an agency that is not there is refused in the wallet's words, AgencyDeletionReviewTest) and the race 9f made to meet where the deadlock was, both ways. No behaviour change.

## [1.7.39] - 2026-11-13
- The deletion's second read of its people (FOR UPDATE NOWAIT, once the agency is held) takes only a lock it cannot get for a change of its people (MySQL 3572, MariaDB 1205): any other error of the database is thrown as it is, never turned into "the members changed" and a retry (Adam 11-13). AgencyDeletionReadsItsPeopleWithoutWaitingTest (committing, a second connection): a member's row locked elsewhere is refused at once in the admin's words, far within one lock wait; another error of the database reaches the caller; the people are locked by their primary key in id order. That lock is now taken on the table alone (`users where id in (...) order by id`): through the model it carried the soft delete's `deleted_at is null`, and MySQL read it through `idx_users_deleted_at` (EXPLAIN on the test database), which locks every live user it passes.

## [1.7.38] - 2026-11-13
- The second half of the deadlock between deleting an agency and deleting its BD (Adam 11-13), found by the two-process race of 1.7.37's fix: moving the members locked them with `agency_id = ? and id != <owner>`, which MySQL read through the users' primary key (EXPLAIN: range on PRIMARY), locking every user it passed, the BD's app user among them, which the BD's deletion held while it waited for the BD. `AgencyMembersMove::moveAll` locks through the agency's index alone (`agency_id = ?`, EXPLAIN: ref on idx_users_agency_id) and takes the owner out after. HostTransferCarryTest (9f, two processes).

## [1.7.37] - 2026-11-13
- A deadlock between deleting an agency and deleting its BD (Adam 11-13): the agency's deletion held the agency, then the salary pass it runs for each member who moves wrote the BD's line (`bd.record_host_earning` locks the BD), while a BD's deletion held his user, then the BD, and waited for his agencies. The agency's deletion now reads its BD before the transaction and locks it after its people and before the agency (users, a BD, an agency: the family's order), then reads the agency's BD again under the agency's lock. A BD that changed in between (his deletion moved the agency) starts the deletion over once, with the new BD, then refuses it: `delete_agency_bd_changed` (ar, en). An agency with no BD locks none. AgencyDeletionReviewTest.

## [1.7.36] - 2026-11-13
- One lock order for the whole family: users, then a BD, then an agency (the coordinator 11-13). The deletion of an agency locks its members' and its owner's user rows first, ordered by id, and only then the agency; a salary pass holds the user, then writes the BD's line (the BD, then the agency). A deletion and a member's pass no longer deadlock (1213): the deletion waits. The members are read again once the agency is held, without waiting. If one joined or left in between, the deletion starts over once, and is then refused (`delete_agency_members_changed`).

## [1.7.35] - 2026-11-13
- Adam's review of 1.7.33: a late commission of a deleted agency that has no operation id is keyed by what it is (the agency, its owner, the amount, the line's type, related id and host), no longer by a random key. A job delivered twice writes one profit line; another amount or another source line writes another.

## [1.7.34] - 2026-11-13
- Youssef's review of the transfer (1.7.32), R1: a move first runs a salary pass of the agency the host leaves, under his lock and before his rows there are closed as transferred. The diamonds that agency counted since its last pass (or with no pass at all) are in his row, so that agency is paid its share of what came down while he was there, and the whole of his progress goes with him. Before, 100k counted in A with no pass, then 100k in B, paid the 100k tier instead of the 200k one. The carry still reads the closed rows only, never another agency's counter.

## [1.7.33] - 2026-11-13
- Youssef's review of the deletion (1.7.30):
  - A commission credit (`agency.credit_commission`) locks the agency's row first and reads it under that lock, then the wallet: the order the deletion locks in. A credit and a deletion never cross. Either the deletion waits and finds the credit in the wallet, or it ran first and the credit finds the agency deleted and writes it as the app's profit in the same transaction.
  - The wallet of a deleted agency takes no write at all (credit, cut, hold).
  - A late credit with no operation id has a line key of its own: two such credits of the same amount are two lines, not one.
  - The agency's coins are the app's profit too:
    - They are written in coins (`wallet.record_forfeit`, reason `account_deleted_agency_coins_<id>`) and then set to 0, in the deletion's transaction.
    - The deletion is refused when the wallet cannot write them or the agency has no owner.
    - Every refusal is checked before anything is written.

## [1.7.32] - 2026-11-13
- A host moved to another agency inside a month carries his progress (owner 11-13; Youssef's review): the move closes his open rows of the month in the agency he leaves as `transferred` (every one of them, locked; such a row is never reopened), and the new agency's row counts the window's diamonds of the other agencies (HostTransferCarry: each agency's own diamonds once, read again under the lock at every write) and pays each party - host, agency, BD - what the tier of the whole window owes it less what the window's transferred rows already paid it, never below 0. A BD-less agency's row counts the BD amount its tier would have owed, so a new BD is paid only for what came after. A ladder change turns the window's transferred rows into ladder_changed ones: one cut for the pay and the diamonds, so moving never changes what is paid against staying put. The confirm (ProcessTargetDiamonds) locks the user before the row, skips a host who moved meanwhile, takes a tier from the carried diamonds first and then from the agency's counter (a carry that does not reach the tier with the counter consumes nothing), and records the carried pay that went with the consumed tier, so the next tier is earned again from new diamonds as for a host who never moved. The days are personal (an admin move never zeroes them): the new agency reads them as if he had been there all month. Every admin move is a transfer (ChangeAgencyAction, the members' move, the panel's user move, changeUserAgency to another agency); leaving keeps agency_change. Migration `2026_11_13_300000` adds the carry's audit columns to user_target_earnings.

## [1.7.31] - 2026-11-13
- Adam's review of the suspension (1.7.29): the legacy withdrawal door (POST wallets/withdraw, source agency) is closed to a suspended agency's owner and managers too (AgencyWithdrawalSource: no withdrawer, and its hold refused); a request held before the suspension is not approved while it lasts (`WithdrawalRefused('suspended')`; the legacy door in the words `agency_suspended_lift_first`), rejecting it always goes. Every agencies route carries agency.owner.active but the routes of a user's own (his wallet log, diamonds, exchange, host center, joining, leaving, applying, the app admin's request screens, the pickers): the owner of a suspended agency reads none of it either (owner: he cannot get in). Suspending is its own permission, `agencies.suspend-agency` (editing agencies is not enough: the grid's switch, its inline PUT and the full form's field).

## [1.7.30] - 2026-11-13
- A host agency may be deleted again (owner 11-13): the row action "Delete agency" (permission `agencies.delete-agency`, the platform panel only). In one transaction (AgencyDeletion): the agency and its wallet locked; refused while dollars are held for a withdrawal or a job of the wallet queue still waits; its members (the owner is not one) move to the agency the admin picks or writes (refused with their count when none is picked); the dollars its wallet can still pay are written as the app's profit (`wallet.record_forfeit`, reason `account_deleted_agency_<id>`, under its owner; refused when the wallet does not answer it or it has no owner) and then cut with a wallet log line; then it is deleted. A commission that arrives after the deletion is the app's profit too (`account_deleted_agency_<id>_late_<op>`), never a credit nobody can reach (it used to be dropped silently).
- The admin's "move the members" and the deletion move them one way (AgencyMembersMove): only the moved members' join records are closed (the owner's used to be closed too), and an agency with no owner can move its members (`id != NULL` used to match nobody).

## [1.7.29] - 2026-11-13
- A suspended host agency is closed to its owner and its managers (owner 11-13): the platform admin's frozen switch (agencies.is_frozen) now also closes the owner's and managers' screens - its page, reports, wallet log, requests, operators, invitations, kick and edit - with a 403 in the words `agencyapp::api_responses.agency_suspended` (middleware `agency.owner.active`, on those routes only), and the withdrawer kind `host_agency` refuses its hold. Its hosts work on as before, and the agency keeps earning its share. Lifted, everything opens again.

## [1.7.28] - 2026-11-13
- Migrations `2026_11_12_230000_a_country_decides_no_agency_application` and `2026_11_12_250000_the_agency_panel_leftovers_are_gone` no longer reach application code: the panel's cached permission sets of an account are forgotten with the same four cache keys written out (no `App\Models\Admin::forgetCachedPermissionsFor`): a migration runs with nothing but the database (MigrationsDoNotDependOnApplicationCodeTest, red on int/final-srv). Same rows, same values, same keys forgotten; the migrations inventory is rewritten.

## [1.7.27] - 2026-11-13
- The agency card reads the wallet without a lock (Adam's review of 1.7.26): `DollarPots::available` reads with FOR UPDATE, so the owner's card waited while a withdrawal or a charge held the wallet row (3.7 s measured, a 500 at the default lock wait). The card and the withdrawal kind `host_agency` read the same plain answer, `AgencyWalletHelper::availableUsd` (balance - cut - held, never below zero, to the cent): one computation, no copy. Every payment still judges the dollars on the row it locks. AgencyBalanceIsItsWalletTest pins no locking read on the card and an answer that does not wait on a held row; AgencyCardShowsNoBalanceToOthersTest (Adam's) pins that a member, a stranger and another agency's owner get no balance from update-info or get-info.

## [1.7.26] - 2026-11-13
- The balance an agency's owner sees on its card (`salaryTransfer`, the app's `usd`, and `earning_transfer_balance_usd`) is the agency's wallet: what the wallet's own `agency` pot can pay now (`DollarPots::available('agency', id)`: balance - cut - held for withdrawals not yet decided). It was the earnings hosts transferred to the agency (agency_earning_transfers, read through the old withdrawal system's `HasAgencyTransferBalance`); owner 11-13: the old salary withdrawal system is removed, and the host-to-agency transfer goes with it, no replacement. `Agency` no longer uses that trait (nothing of the agencies feature reads `transfer_salary` / `pending_salary` of an agency any more), so the model loads where the old module is gone. AgencyBalanceIsItsWalletTest; AgencyCardMoneyTest and EarningNamesAliasContractTest pin the wallet; AgencyGetInfoTransferBalanceTest is gone (it pinned the transfer balance on the charge agency's card, which is the payment gateways' own card and carries 0).

## [1.7.25] - 2026-11-13
- Acceptance goes one way (the coordinator, 11-13): the admin's create form offers no status and writes a pending request whatever the post says (the request is accepted by an edit, like any other); a request any other code writes accepted makes its user a member exactly as an acceptance does (`AgencyJoinRequestObserver::created` moves him, as `updating`), so a membership row never stands with no users.agency_id. AgencyJoinRequestAcceptanceTest.

## [1.7.24] - 2026-11-13
- A join request written accepted from the start (the admin's create form offers the status) is refused like an acceptance when its user is a member of another agency (`AgencyJoinRequestObserver::creating`, Youssef's review of 1.7.23): nothing is written. No code accepts requests with a query-builder update (which would skip the observer) - pinned on the source by AgencyJoinRequestAcceptanceTest.

## [1.7.23] - 2026-11-13
- An accepted join request never moves a member between agencies (Youssef's review of B5): the admin's join request form judged the status the request HAD (`$form->model()->status`), so a PUT accepting a pending request of a user already in agency A answered 200 and moved him to B; the observer every acceptance goes through (`AgencyJoinRequestObserver::updating`) moved him unchecked. The form now judges the posted status, user and agency, and refuses a user who is gone or a member of another agency (the same agency is no move); the observer refuses the same acceptance on any path (a ValidationException, nothing written) - moving a member is ChangeUsersAgencyAction's. AgencyJoinRequestAcceptanceTest goes through the real screen (PUT) and the observer.
- Migration `2026_11_12_250000` down() puts a row back only where it still fits: a slug made again meanwhile under another id keeps its new row (the old one and what hangs on it stay in the backup), and a grant goes back only to a role or an account that still exists. AgencyPanelLeftoversGoneTest also pins that look-alike slugs of other screens (browse-agent-request-history, browse-agent-homes, edit-agent-home-x) stay.

## [1.7.22] - 2026-11-12
- The leftovers of the old agency owner's panel under the platform admin's prefix are gone (owner 11-12: the agency has no panel, cleaned not hidden; B5): `admin/ag` (HomeController::infoBox, the counts of the agency whose owner_id is the signed-in panel account) and `admin/ag/ag-req` (the join requests of the agency the signed-in account owns) - both answered nothing but zeros and an empty grid to any staff account; the admin's own join requests are `agency_join_requests`. Their controllers, the dead `AgencyControllers\UserTargetController` (no route: `ag/userTarget` redirects to host-earnings) and their `MovedClasses` lines go; the screen `admin-agencys-home` keeps `ag/users` (the Hosts menu), `ag/host-diamonds`, `ag/target` and `ag/charges`. The permissions only they checked go too: the `agent-request` write gate and its three `panel_permissions`; migration `2026_11_12_250000_the_agency_panel_leftovers_are_gone` takes the permission rows of agent-request and agent-home (every verb), their grants to roles and accounts, their types and the add-on's record of them, each kept first in a backup table; down() puts them back. The admin's join request form keeps the guard of the removed copy: a request whose user is gone is refused like one already in an agency (`if (!$user || $user->agency_id)`, it was a 500); AgencyJoinRequestAcceptanceTest reads that controller now. AgencyPanelLeftoversGoneTest.

## [1.7.21] - 2026-11-12
- A country account decides no agency application (owner 11-12: an application is approved or refused by the platform admin from the panel; a host's request to join is the agency's own, in the app; a BD approves nothing). The country portal's request screen is gone (`country/request-agencies`, `CountryPortalRequestAgencyController`: it listed the pending applications whose bd_id was the signed-in country account, in any country), and the country portal no longer runs AcceptAgencyAction / RefuseAgencyAction. ScopesAgencyActions drops the "bd_id = the signed-in account" half: a country account's agencies are its own country's only, and an application is decided by an account of the platform panel only. The three slugs of the screen (browse-request-agencies, accept-agency-request-agencies, refuse-agency-request-agencies) are no country position's; migration `2026_11_12_230000_a_country_decides_no_agency_application` takes their country `permission_types` rows and their grants to the country role and to the roles country accounts made, each kept first in a backup table, down() puts them back. The applications that waited for a country account are on the admin's request grid.

## [1.7.20] - 2026-11-12
- The agencies screens of the portals are the country's and the region's only: the BD panel's arm of PortalAgenciesController (its owner-scoped list, its own form and save) and of PortalHostTargetsController is gone with that panel (bd 1.2.86, B4), and the agency actions know no BD actor (an account of that type falls to the closed end). The agency profile of a country or region portal links into that portal: its Go Back and its charge agency's owner named the BD panel's routes (`route('bd.agencies.index')`, `bd_url('/charges')`, `bd/users/profile/...`); the views are `portal_agency_profile` and `portal_shipping_agency_profile`.

## [1.7.19] - 2026-11-12
- The agencies picker of a country portal (`Selectables\Agencies`) reads the signed-in account's countries with `AdminRecordScope::accountScope()`: the contract keeps the lookup of an account for a picker asked about another one, and a source ratchet (LookupAccountAndPickersTest) refuses it anywhere else. Same countries (an assistant still works in its manager's, none when the manager is gone, Ziad's R5).
- The free users' and the family users' edit form (`AgencyUserFormFields`, screen shared-users) saves again on a server without the levels feature: its diamonds field, the field's hidden copy and the copy's saving check wrote `total_diamond_received` (a 500, Unknown column). They are drawn only where the column is there, as the portal's hosts form since 1.7.16.
- Tests brought back to what the code is: the user pickers' calls name the classes they moved to (a codemod of 4853912b8a had left `$c::class` on null); the BD picker labels an account by its name (AccountName); ProfileTabData takes any well-formed key; the admin's profile opens on its overview; AdminFormDiWriteTest signs in with one e-mail (the session binding signs out another) and measures admin/family-users only where the family feature is installed.

## [1.7.18] - 2026-11-12
- A country's assistant works in its manager's country (Ziad's R5): the hosts form stamped the assistant's own `country_id` - kept from the day it was made - on every save, and the agencies picker listed the agencies of that column. Both read the scope now (`PortalScope::pinnedAreaId()` / `AdminRecordScope::lookupAccount()`): an assistant whose manager moved saves hosts in the manager's country, one whose manager is gone saves none and picks no agency.

## [1.7.17] - 2026-11-12
- The agency profile of a country or region portal carries no gift value (the coordinator's decision on Karam's crawl of 1.7.16): the stars and heroes boards and the stars card above every tab showed each member's EXP - the coin value of the gifts received or sent - and the header the agency's month total of it ("diamonds"). They are the platform admin's alone, like the gift log: a portal keeps the boards ranked (#1, #2 ...) with no number, no header total, and does not read that total.

## [1.7.16] - 2026-11-12
- The platform's hosts form saves again on a base without the login-by-phone or the levels feature: it drew fields of their columns - `phone`, required and unique (empty on the page and "The Phone field is required" on every save), and `total_sender_level` / `total_received_level` and the diamonds, which write `total_diamond_received` (a 500, Unknown column). Each is drawn, and the diamonds' hidden copy and its saving check run, only where its column is there (`UserColumns`, as report_user). The portal money probe (`ProbesPortalMoney::opened()`) refuses a 200 page that is an exception Encore drew.

## [1.7.15] - 2026-11-12
- A host's stored e-mail and phone are off the country and region hosts screens (Karam's second crawl): the show page (`country|region/ag/users/{id}`) names no e-mail and the edit form draws neither field (their values were in the markup) and ignores both when posted. A portal's create form still asks for them, empty. The platform's hosts screen (`hostScreenShowsContact()` true) keeps them. On a portal this also lifts the phone rule from the edit form, which refused every save on a base whose users table has no phone column.

## [1.7.14] - 2026-11-12
- The hosts list (admin/ag/users, country/ag/users, region/ag/users) drew a BadMethodCallException in the place of the whole grid on a server without the levels feature: the name column called the levels' `getImageReceiverOrSender` unguarded. The level frames are drawn only when the levels feature registered the method (the Ranking feature's guard). Found by the A10 test: its 200 page with the host's name on it was the exception's trace.

## [1.7.13] - 2026-11-12
- The hosts screen and the user profile of a country or region portal carry no money of the app (Karam's second crawl, A10 to A12): the hosts list draws no coin column whatever `?have_coins` says; the hosts edit form has no hidden `oldCoinBalance` / `oldDiamondValue` (the balances in the page's markup, read by nothing: UserHostingSurface takes both phantom attributes off every save) and no diamond field, and a posted `user_diamond` is ignored; the profile's earnings tab (a host's USD earnings, withdrawals and net) is gone with its view, its `portal.earnings` loader, the `salary` alias and its `prof_reports` label. The platform's hosts screen (`hostScreenShowsMoney()` true) keeps the coin column and the diamond field.

## [1.7.12] - 2026-11-12
- A charge agency on a country or region portal prints none of its money (Karam's second crawl, A8 and A9): the show page names its fields (an empty `Show` printed every column of the row - the coins, the old USD columns and the password hash); the profile, through its own route or through the portal's agency profile, draws no sent / received / coin log tab and reads none of those lists (each row was an amount). The platform admin's show keeps the wallet and loses the password hash and the old USD columns; its profile is unchanged.

## [1.7.11] - 2026-11-12
- The agency profile of a portal opens for an account that may open none of its tabs (browse and show only, or only the money tabs that 1.7.7 took from the portals): it answered 500 (no visible tab, `$visibleTabs[0]`); it now draws the header and the cards with no tab. The portal money probe requires a 200 page (a 500 page carried no money word and passed for clean).

## [1.7.10] - 2026-11-12
- The agencies tab and its three cards name the dashboards that draw them: `portals` admin, country, region (S1, caf812af67: an entry that names none is the platform admin's only). Safe for the portals: the cards answer a non-admin portal without a key of money.

## [1.7.9] - 2026-11-12
- The host form (the country and region portals' ag/users, and the platform's ag/users) takes no coins: no `coin_balance` field on a create or an edit, and a posted value is ignored (a create used to mint coins with no ledger line - Karam, 11-12). Coins enter a balance only through the charging path. HostFormOfAPortalTakesNoCoinsTest.

## [1.7.8] - 2026-11-12
- The charge agency profile of a country or region portal shows none of its money (Karam's review, 11-12): no coin wallet, no sent / received totals (not even summed: AppearChargerAgencyPortalTrait::shippingAgencyShowsMoney(), false for PortalShippingAgenciesController), no Export to Excel; the charge agencies grid of a portal draws no export button (the export routes already refuse a portal account, pinned). ChargeAgencyProfileOfAPortalShowsNoMoneyTest.

## [1.7.7] - 2026-11-12
- The agency profile of a country, region or BD portal shows none of the agency's money, whatever permission the account holds (Karam's review, 11-12; owner 2026-11-05): no earnings in the header, no Earnings column of the members (not even read: AgencyProfileMemberRows::forMembers(withMoney: false)), no charges and earnings tabs (not loaded, whatever ?tab= names), no dollar target and agency rate on the targets tab. The includer says which page it is (`showsMoney`, a missing flag is a portal); the platform admin's page keeps all of it. AgencyProfileOfAPortalShowsNoMoneyTest.

## [1.7.6] - 2026-11-12
- The hosts' targets of the country and region portals (Hesham's regions spec 1112, section 3; owner 2026-11-11: the country and the BD see the target and the statistics, no wallet): `country/host-targets` and `region/host-targets` (PortalHostTargetsController, one class with the portal key) list the targets of a month booked under the portal's own agencies (AgencyDirectory::ownedAgencyIdsQuery: the country's, the region's countries', the BD's) - the host, the agency, the hours, the days, the achieved diamonds and the level, and no amount of money (not even selected). The hosts screen's permission (`browse-host`), a sidebar entry after Agencies. `ScopedModels` knows 'agency' (by its own country) for the one panel. PortalHostTargetsTest.

## [1.7.5] - 2026-11-12
- A charge agency is the platform admin's alone (owner 2026-11-05; Hesham's regions spec 1112, section 2): the country and the region portals list it and open it (`charge-agencies` only index/show, plus the shipping profile); create, store, edit, update and the inline switches are no routes there and the controller refuses them with 403 whatever the permissions (PortalShippingAgenciesController is read-only for both portals, store() is a 403); the show page draws no edit or delete button; `create-shipping-agency` and `edit-shipping-agency` are no longer default permissions of the country position (the migration that takes them from the existing country/region roles is the payment gateways' side). ShippingAgenciesAreTheAdminsAloneTest; the five tests that pinned the country's writes now pin the refusal.

## [1.7.4] - 2026-11-12
- A region, a country or a BD portal sees no money of the app (owner 2026-11-05, #334; Hesham's regions spec 1112, section 1): the portals' host-agencies grid has no «Agency wallet» column and reads no agency coins; the agencies card of their dashboards answers and draws the counts only (no agency/host dollars, no average wallet - the sums are not read there); the country pages get neither the 'earnings_usd' figure nor the 'topChargeAgencies' board (AgenciesAreaSources registers the agencies count and the agencies by members only). The platform admin keeps all of it. PortalsShowNoAgencyMoneyTest.

## [1.7.3] - 2026-11-12
- The user report's form and detail page draw, show and write a `users` column only where this server has it: phone and the login ids, vip, is_gold_id, the levels, online_time, unread_count_message and the diamond counters are other features' columns (their guarded migrations and users-columns.json), and an unmodified repost on a server without them died on "Unknown column 'phone'" (HTTP 500). A hand-posted correction of an absent balance is dropped instead of spliced into the row-lock read. ReportUserFormDrawsOnlyThisServersColumnsTest.

## [1.7.2] - 2026-11-11
- The finishing of the feature (merged with the dollars model, 1.7.1): the host and the host agency take their dollars out through the withdrawal add-on (HostWithdrawerKind / HostAgencyWithdrawerKind); the seven fixed colours are panel roles; six commented-out debug lines are gone; Agency loses the salary setter and the hidden salary (no such column); the user report's pages drop the family and chat columns and no longer clear the rooms' cache key.
- The user report's balance correction refuses an account deleted after its form was opened: the row lock reads deleted_at and the UPDATE carries `AND deleted_at IS NULL`, the admin reads `report_user_account_deleted_no_correction` (Yousef; the rule of the user settings screen). ReportUserDeletedAccountCorrectionTest.
- The coherent demo economy seeder prices its charges by the one coin price (App\Contracts\CoinRate) instead of the withdrawal settings' host->user rate, and seeds nothing without it.

## [1.7.1] - 2026-11-11
- Karam's review of the target settings page: a save with nothing changed writes no generation and closes no window (the stored BD amount is compared as the page shows it while the BD add-on is absent); a switch of the target system never shares a save with a ladder change (the ladder change would close the open windows before the switch could queue them and the hosts' diamonds would never carry - `agency_target_settings_switch_alone`; a unit version closes no window and may go with the switch); the x5 unit-price jump needs the same confirmation the old unit writer asks for (`confirm_big_change`); a percent-shaped tier written with no rate configured lands with no amounts instead of dollars frozen at the 1.0 fallback; the confirmation message reads its own key. The six tests of the percentage model's pricing (InvalidEarningsSnapshotIsNotFrozenTest removed whole - drifted split under and over 100 refuses, fixing the split prices, zero rate, unconfigured-rate derivation - and ExchangeRateFrozenAtAccrualTest's live-rate backfill case) are gone with a written reason; Karam's probes and the five mutation killers join the module (UsdModelReviewProbesTest, UsdModelReviewKillersTest).

## [1.7.0] - 2026-11-11
- The owner's pricing model: a tier pays the host, the agency and the BD absolute dollar amounts (targets.host_usd/agency_usd/bd_usd; additive columns), no percentages and no app share; the tier's hours and days are conditions of achievement, not a multiplier. A tier written in the percentage shape has its amounts derived once when it is saved; a stored tier without amounts prices nothing until the ladder is re-entered (targets:usd-amounts). The BD amount is owed only where the BD add-on is installed and the agency has a BD.
- The tier grid renders its USD cells again: the two cell helpers are static (laravel-admin binds a display closure to the row, so $this was the Target, not the controller - every USD cell showed BadMethodCallException).

## [1.6.18] - 2026-11-11
- The old exchange uris (`exchange/list`, `v2/list`, `make`, `v2/make`; the published apps still call them) now go through the wallet's user diamond exchange: one price (diamonds per coin), one ledger (`f_wallet__diamond_logs`), the same host rule. The fixed packages are gone (the list is empty, a package purchase is refused) and the settings answer carries the wallet's price in the old fields.

## [1.6.17] - 2026-11-11
- 2026_11_11_110000 is additive, as the feature installer requires: bd_commission_usd is added when missing, the figures of the old `db`/`dB` column are copied into it, and the old column is kept with a default so no INSERT fails on it (no column is renamed, retyped or dropped). A clean server installs agencies and targets again.

## [1.6.16] - 2026-11-11
- The 2026_11_11_110000 repair also covers a schema that carries both `db` and bd_commission_usd (the dead column gets its default and its figures are copied across); migration inventory recorded.

## [1.6.15] - 2026-11-11
- Schema repair, additive: user_target_earnings/agency_target_earnings get back the DEFAULT 0 that 2025_06_11_115631 ->change() dropped on MySQL 8, and the `db` column is renamed to bd_commission_usd where the phase-4 rename (case-sensitive) had not done it. A frozen agency (status != 1) still receives its share in agency_target_earnings and on the BD ledger (owner 11-11: freezing stops withdrawal, not entitlement). No API change.

## [1.6.14] - 2026-11-10
- The dollar wallet became part of the wallet (1.15.0): this feature requires `wallet@^1` instead of the retired add-on `wallet_dollars@^1`, and its code, tests and fixtures name the classes `Modules\Wallet\...` instead of `Modules\WalletDollars\...`. No behaviour change. The Arabic text of `Coins` is «الكوينز» (owner 11-08, the signing check refused the old one).

## [1.6.13] - 2026-11-08
- The diamonds, coins and level fields of the users forms were shown to the administrators numbered 1 and 2 only; they follow a declared permission now (edit-user-balance-fields, granted to no position by default; a platform administrator holds every permission), so no access depends on an account number.

## [1.6.12] - 2026-11-06
- Two Arabic texts of the app say what the one-term table settled, so a key the app shows from two files has one value: User ID (رقم المستخدم (ID)) and Diamond (الماسات). Texts only, no behaviour change.

## [1.6.11] - 2026-11-05
- The "earnings to a verified agency" switch of the charger agencies screen, its route and its unused helpers are gone (trust is a mark only); the charge agency create and the charge_agency switch are refused to the country and region portals. Registry data untouched.

## [1.6.10] - 2026-11-05
- The position "shipping super admin" is cancelled (owner order 11-05, payment_gateways 1.8.0 removed its class, entity and portal): the owner top-up of a shipping agency and the purchase credit of an agency call ShippingAgencyCoinsEngine (the same methods, the same arguments, no change of behaviour); the admin screen of the position's accounts (shipping-super-admins) and its controller and trait are deleted; the entity is no longer listed as platform-only; the settings guard no longer names shipping_super_admin_stop_charge (nothing reads it; the row stays in settings, no migration deletes anything). Old migrations and ledger labels stay as history

## [1.6.9] - 2026-11-04
- Merge of elshamy/host-level-colors-srv (17c7ca1cc) into the final batch: the Arabic texts of that line come in under one release on top of 1.6.8 (that line numbered it 1.6.5, a number the batch had spent); version = the higher plus a patch, re-sign pending.
- (that line's 1.6.5) Five Arabic texts of the app say what the one-term table settled, so a key the app shows from two files has one value: Add Admin (تعيين مشرف), Bio (النبذة), Moment (لحظة), the empty hour of the ranking, and the form refused for missing data (يرجى إدخال جميع البيانات)

## [1.6.8] - 2026-11-04
- Merge of elshamy/panel-colors (cf7080ebe) into the final batch: the colour work of that line (numbered 1.6.5 to 1.6.7 there, the same numbers the batch spent on its own releases) comes in under one release, on top of 1.6.7 here; version = the higher plus a patch, re-sign pending.
- (that line's 1.6.7) The target ladder's PDF is painted with the admin's six as the engine can read them. mPDF paints a literal colour and nothing for a CSS variable, so the view that wrote var(--primary-color) from config/themes.php gave a PDF with no colour at all (the orange header never showed): the page is the admin's page colour, the header cells his primary with the text the palette made for it (on-primary), the cells his card colour, the text his text colour, the title's frame the success ink. No hex, no var() and no read of the fixed theme file is left in the view; the helper that only the old view called (Support/ColorShades) is gone. The Excel export reads the same view and is unchanged. Test: TargetPdfPaintsWithThePanelColoursTest reads the colours back out of the PDF mPDF writes (PDF::loadView(...)->output(), the controller's own call) for five sixes.
- (that line's 1.6.6) The mail's button is the success ink with the card colour on it (4.5:1 for any six; it was on-primary on the success fill, 3.0:1 on the shipped six and unreadable on many others), and the PDF's title rule is the palette's success ink, not the word green.
- (that line's 1.6.5) No colour is written into the mail and the PDF: they read the app's palette (PanelColors) in PHP. The module no longer ships its own copy of bootstrap (public/vendor/bootstrap4 of the panel is the one the Excel views link; the files were identical).

## [1.6.7] - 2026-11-04
- Merge of the build 10 base, the VIP release (Mokalled) and the store batch: the module takes the merged files; no behaviour change of its own.

## [1.6.6] - 2026-11-04
- `agencies.coins` is ensured by the feature itself (2026_11_04_120000, a no-op where the column exists): payment_gateways' add_coins_to_agencies now skips a server without the agencies table, so with the gateways installed first the table was created without the column and the 2026_08_10_130000 conversion returned silently; the install test covers both orders

## [1.6.5] - 2026-11-04
- A first install on a server that never had the feature no longer stops at the installer's destructive-migration check: 2026_11_03_120000_drop_the_silver_column_of_the_targets (it drops the dead `targets.gold`, after copying it to a backup table) is listed in `legacy_migrations` like the other migrations that create then reshape the feature's own tables; real install test on an empty server added; the BD-card profile test names the modules it needs (admin_positions, bd, payment_gateways) and skips without them

## [1.6.4] - 2026-11-04
- The official message form no longer calls __() while the provider boots: the translator was loaded before the base added the features' JSON folders, so the texts of every other feature (banner_request_message) came back as their keys; the member titles are read when the form is drawn

## [1.6.3] - 2026-11-04
- The grant charge-switch-hosts moved to payment_gateways 1.6.0 with the earnings-transfer button it gates (the hosts roster still shows the button when that feature is on)

## [1.6.2] - 2026-11-04
- Re-signed after the int/base-1030 merge (its seeder and two partial views came from the base); no code change of the feature

## [1.6.1] - 2026-11-03
- Migrations inventory regenerated on purpose: the edited 2026_08_10_120000 (it no longer creates shipping_admin_transactions) and the new 2026_11_03_120000 are recorded (no code change)

## [1.6.0] - 2026-11-03
- Answers what payment_gateways asks (feature calls host_agency_wallet.available/reserve/settle_reservation/adjust_paid, host_agencies.search/find/find_active/card/average_coins, user_earnings.has_row/cut; the model key exchange_log; the delete permission of ExchangeLog; the paymentGateways and AgencypaymentGateways relations of its Agency when payment_gateways is installed; the admins relation of the shipping agency)
- The silver currency is removed (owner decision 2026-11-03): a diamond exchange pays coins only (a leftover package of type 1 is refused), the user report screens and the free users list no longer carry the gold column, targets.gold is dropped (migration 2026_11_03_120000, its values kept in targets_dead_columns_backup_20261103 and put back by down())
- The table shipping_admin_transactions, its entity, its coin-movement source and its delete permission belong to payment_gateways now (this feature's migration 2026_08_10_120000 no longer creates it)

## [1.5.8] - 2026-11-03
- Merge of the store batch with the version 10 base releases of this module; no behaviour change.

## [1.5.7] - 2026-11-03
- Code only: the class names, calls and feature names that pointed at the inventory feature now point at mall, where the bag was merged (renamed, same behaviour); merged with the build 9 releases of this module.

## [1.5.6] - 2026-11-03
- Code only: the class names and docs that named the charge agency module (Modules\ChargeAgency, the charge_agency feature) now name payment_gateways, where it was merged (renamed, same behaviour)

## [1.5.5] - 2026-11-01
- Tests only: the stranger message cap of the chat for an agency owner is tested here.

## [1.5.4] - 2026-11-01
- Code only: the follow, UID and country classes it names moved into the profile module (renamed namespaces, same behaviour). It requires profile@^2 (the profile 2.0.0 holds personal data, follow and the UID).

## [1.5.3] - 2026-10-31
- Answers agency.count_hosting_day for the voice rooms: the host's first hour of the day sets users.today_days (one UPDATE ... WHERE today_days = 0); the rooms no longer write that column themselves and answer 500 on a server without the agencies

## [1.5.2] - 2026-10-31
- Answers agency.record_audio_usage and agency.forget_time_log for the voice rooms (the rooms no longer write the agency tables themselves)

## [1.5.1] - 2026-10-30
- Panel screens on the kit only: no injected style or script (targets embed pages use ?embed=1, confirm/discard are kit forms, one phone country-code partial, kit copy button, host diamond cell on pnl-ucell); owns the class_alias of Modules\Wallet\Jobs\IncreaseDiamondJob (jobs queued under the wallet name still unserialize); the app's Arabic texts are in Resources/i18n/app/ar.json
- Takes users.exchange_diamonds (column and its migrations 2025_01_26_151717 and 2026_10_29_200000, same names and bytes) from the wallet; the wallet app tab and the exchange of diamonds for coins are the agencies tab in the app

## [1.5.0] - 2026-10-30
- Takes the diamonds from the wallet: user_diamond_logs, monthly_diamond_receives, increase_diamond_dispatch_claims, exchanges and exchange_logs with their migrations, the exchange screens and API (exchange/*, wallets/exchange/*, wallets/diamonds-statistic), the diamond ledger helpers and the IncreaseDiamondJob. Answers the agency.credit_commission, diamonds.exchange_report and diamonds.log_admin_adjustment questions. Requires wallet_dollars

## [1.4.127] - 2026-10-30
- Panel preview removed: tests follow it (no is_preview fixtures, no preview-surface tests)

## [1.4.126] - 2026-10-30
- The nickname (a copy of the name) is gone from the panel screens and searches; the gender is read from the user, not the profile row; no other change.
- Panel accounts have no username: the tests sign in and post an e-mail

## [1.4.125] - 2026-10-30
- The demo-economy seed switch is the module's own config (agencyapp.allow_demo_economy_seed); no behaviour change.

## [1.4.124] - 2026-10-29
- A test follows the profile/update route to the base (no behaviour change)

## [1.4.123] - 2026-10-29
- Round 13: portal roles registered again, login/UrlValidator/array-input hardening, generic naming

## [1.4.122] - 2026-10-29
- The "You cannot use this special ID" message now ships in the module language files and the base no longer carries the Arabic-named key; no behaviour change.

## [1.4.121] - 2026-10-29
- Base-clean round 11: single-feature helpers and statistics sections moved in from the base, neutral language keys and comments; no behaviour change.

## [1.4.120] - 2026-10-29
- Language keys usd/withdrawal owned by the module; neutral comments and wording; no behaviour change.

## [1.4.119] - 2026-10-29
- Neutral wording and comment cleanup from the final base review; no behaviour change.

## [1.4.118] - 2026-10-29
- Base clean-up round 9: animation formats moved to animated_media, guarded-key registry renamed, ledger settlement slots moved to wallet, dead base code removed

## [1.4.117] - 2026-10-29
- Round 8 clean-up: wire keys and the all-users notification job moved to their features, panel room widgets moved to VoiceRooms, generic wording, unused imports removed

## [1.4.116] - 2026-10-29
- Base clean-up round 7: wording, helpers and wire keys the base owned, moved into the features

## [1.4.115] - 2026-10-29
- Laravel 13: migrations and builders no longer use the removed Doctrine schema manager, unsignedDecimal or the old firstOrCreate signature

## [1.4.114] - 2026-10-28
- Laravel 13: the User/Room scope withoutAppends is now withoutProfileAppends (Eloquent Model gained its own withoutAppends); no behaviour change

## [1.4.113] - 2026-10-28
- Base-clean: the admin_users / user_settings columns this feature owns are added by its own guarded migration; base text and lang cleanups

## [1.4.112] - 2026-10-28
- Base-clean: the base lists no reward type or retired gate of its own (registered here), generic panel class names, tests moved in

## [1.4.111] - 2026-10-28
- Base-clean: feature texts moved out of the base language files, small provider registrations

## [1.4.110] - 2026-10-27
- Converge migrations of 2026-10-29 are declared legacy so the feature installs on its own

## [1.4.109] - 2026-10-27
- Base-clean round 5: schema baseline, replays, converge migrations, install fixes

## [1.4.108] - 2026-10-27
- Base-clean round 4: dead code, files, dependencies and tables follow the features

## [1.4.107] - 2026-10-27
- Base-clean round 3: lang, scheduled commands, supervisor files, test names and base-only wording follow the features

## [1.4.106] - 2026-10-28
- Stop registering the is_host save hook twice (UserHostingSurface keeps the one); add a test that the agency role is refused on the platform panel

## [1.4.105] - 2026-10-27
- Base-clean final pass: feature code and words that lived in the base moved to the features; lang, docs and fixtures follow

## [1.4.104] - 2026-10-27
- Base-clean integration: lang groups, users columns, portal vocabulary and config seams moved into the features

## [1.4.103] - 2026-10-27
- Base clean final: public files, lang keys and helpers of the feature moved here from the base (no behaviour change).

## [1.4.102] - 2026-10-27
- Base clean final merge: the feature calls, slots and moved classes of the base clean-up waves (no behaviour change).

## [1.4.101] - 2026-10-27
- Names the classes at their new homes (ports moved from the base into their owner features); declares the features it now reads in requires (no behaviour change).
- Base clean: rooms card, hidden columns, membership rows, room card and ware reads registered by their features
- Base clean: declares its protected settings keys (MoneyKeyGuardService::protect), owns the transfer floor, target rate key and withdrawal rate it used to read from Common; places region and country senders of official messages; room members scope
- Base clean: public calls and slots in place of base-owned user-hub code (badge.grant, balance column and card, events winner card, no-family filter, level image)
- Owns the AgencyDirectory contract and registry (no Null); answers the agency.* feature calls for the optional features; draws the agency column and the owner-type guard of the portals users list and form from slots.
- Reads the base-clean ports from their owning features (new namespaces, optional link declared, inert stand-ins from the owner's Ports::fallbacks()); no behaviour change.
- Base cleanup: BD questions are feature calls, positions part of the panel-account screen, portal registry (login gate and sidebar), regions asked as feature calls
- User hub cleanup 10-27: macros, statistics, rooms tab and list slots moved to their features; call sites and tests follow
- The agency pickers, the agency user queries and the user-handling membership methods moved here as they were from the base; the user screens' agency relations are registered here.
- Base clean wave A: ports, helpers and exceptions that only this feature used moved here from the base (namespaces and references updated).
- The agency card of the V2 user answer registers as a user_v2 extra (key agency); an agency owner blocks account deletion with his own message and translation.

## [1.4.91] - 2026-10-27
- Tests and notes follow the charged-total writer moving to the wallet.

## [1.4.90] - 2026-10-27
- The level card, the level-up message, the target message, the VIP grant message, the room-boom prize step and the UserCommon forwarders moved to their owners (no behaviour change)

## [1.4.89] - 2026-10-27
- The install/remove trial reads the modules statuses of the run (a suite scratch install).

## [1.4.88] - 2026-10-27
- Tests follow the my-store load (now the shared user-info section my_store) and the ChargeAgentResource/GeneralAgencyResource move to charge_agency.

## [1.4.87] - 2026-10-27
- The charges ledger (Charge, ChargeInvoice) and the coin-movement code that read it (CoinMovement*, ChargePartyPresenter, ChargeActors, ProfileChargeTab, the charge portal traits and screen, the actor show pages) live in Wallet; the base names none of them (FeatureModels 'charge', the User charges relation).

## [1.4.86] - 2026-10-27
- The user_settings switches belong to their features: each declares its column (Database/user-settings-columns.json, UserSettingColumns), starts a new row at its default and answers its own key; the base keeps the row only.

## [1.4.85] - 2026-10-27
- The VIP card is asked as FeatureCalls vip.card (no behaviour change)

## [1.4.84] - 2026-10-27
- VIP card questions via MembershipCard; DayCount/PackDuration/VipDuration split; messages of this feature moved out of the base CustomNotification (no behaviour change)

## [1.4.83] - 2026-10-27
- The agency keys of the me answer and the user cards (agency, shipping agency, is_agent, user types), the earnings and diamonds of the panel user answer and the diamonds figure of the portal profile are registered from here.

## [1.4.82] - 2026-10-27
- The User Reports page and the report API moved out to the new user_safety feature (Modules/UserSafety).

## [1.4.81] - 2026-10-27
- Requires the gifts feature (the host earnings read the gifts ledger); the council 10-12 test that the diamond reads equal the ledger moved in from the gifts tests.

## [1.4.80] - 2026-10-27
- Reads the target diamonds-per-USD rate straight from TargetDiamondsRateService (the base helper that only forwarded to it is gone). Same number, same memo.

## [1.4.79] - 2026-10-27
- DiamondReadService moved in from the base (Services/Diamonds), verbatim; its only consumer is HostEarningsService.

## [1.4.78] - 2026-10-27
- ResetUserEarnings grid: the historical earnings sum is named earnings_total (it was aliased salary, which User now resolves to the wallet balance).

## [1.4.77] - 2026-10-27
- The monthly and user diamonds (reading and assigning) and the earnings/target/usd casts of a user row are registered from here; User.php no longer defines them.

## [1.4.76] - 2026-10-27
- Review fixes: the salary phantom-column test reads the UserExtensions registration; note: a query selecting 'salary' as an alias on User now shows the raw alias (ResetUserEarningsController), not the wallet balance.

## [1.4.75] - 2026-10-27
- The hosting / agency numbers of a user row, the cache clearing on a member save and the me answer shows_earnings are registered from here; the free users grid test moved in.

## [1.4.74] - 2026-10-27
- The free users screen (/admin/free-users) moved in from the base with its permissions; agencies' fields are drawn on the user forms from here (users.form_field).

## [1.4.73] - 2026-10-27
- Tests that named this feature moved in from tests/ (namespaces and paths only).

## [1.4.72] - 2026-10-27
- Tests that named this feature moved in from tests/ (namespaces and paths only).

## [1.4.71] - 2026-10-27
- Tests moved in from tests/; two unused test imports removed (namespaces and paths only).

## [1.4.70] - 2026-10-27
- Tests that named this feature moved in from tests/ (namespaces and paths only).

## [1.4.69] - 2026-10-27
- Tests that named this feature moved in from tests/ (namespaces and paths only).

## [1.4.68] - 2026-10-27
- Tests of this feature moved in from tests/ (names unchanged)

## [1.4.67] - 2026-10-27
- The Hindi, Indonesian, Turkish and Urdu language files and texts were removed; the base ships Arabic and English only.

## [1.4.66] - 2026-10-27
- Its users columns now live in its own Database/users-columns.json. Its dashboard card URLs are registered here.

## [1.4.65] - 2026-10-27
- The coin-balance label reads 'Coin balance' (the old Di key and its texts are gone).

## [1.4.64] - 2026-10-27
- Users balances renamed with no alias: users.di is users.coin_balance, users.coins is users.diamond_balance.

## [1.4.63] - 2026-10-27
- Registers its own feature switch row for the seeder.

## [1.4.62] - 2026-10-30
- Its words (lang keys) moved here from the base language files.

## [1.4.61] - 2026-10-30
- Charge invoices are stored under invoices/ (they shared the pictures folder).

## [1.4.60] - 2026-10-30
- Moved from the base: the admin users repository, the agencies' letter-avatar backfill command (agency:letter-avatar-backfill), clearAgencyCache and the agencies-of-countries sub-select; registers its upload folder and the portals' landing screen.

## [1.4.59] - 2026-10-30
- Tests helpers that named this feature moved into Modules/AgencyApp/Tests (names identical; namespace and paths only).

## [1.4.58] - 2026-10-30
- Tests helpers that named this feature moved into Modules/AgencyApp/Tests (names identical; namespace and paths only).

## [1.4.57] - 2026-10-30
- Tests helpers that named this feature moved into Modules/AgencyApp/Tests (names identical; namespace and paths only). The same-device count button is a kit button; the dead info-box CSS of the agency stats card is gone.

## [1.4.56] - 2026-10-27
- Reads the wallet's classes from their new home (Wallet module) and keeps its tests in its own Tests folder: same code, new namespaces.

## [1.4.55] - 2026-10-26
- Its tests moved from the base tests folder into this feature's Tests folder; no code change.

## [1.4.54] - 2026-10-30
- Targets, target percentage and shipping super admin screens, and the agency and owner cells of the portals, are drawn by the kit components (no inline style, no bootstrap buttons).

## [1.4.52] - 2026-10-27
- Shipping-agency profiles (admin and BD) are one kit page, and the settings page is built from kit tabs, form sections, fields and switches; agency-profile-styles is gone.

## [1.4.51] - 2026-10-30
- The agency profile page is drawn by the kit (header, tabs by link, tables, buttons); stars/admins/heroes are one partial.

## [1.4.48] - 2026-10-30
- Panel on the kit: export and history buttons, the user cell, the No Data note, the moments/reels list, the reset-earnings notice and empty state are drawn by the kit components.

## [1.4.47] - 2026-10-27
- Merge of parallel releases of this feature; the notes below are kept as written.

## [1.4.46] - 2026-10-26
- The API replies carry uid and id only (public_id / base_id are gone); the draw of the UID belongs to the UID add-on.

## [1.4.45] - 2026-10-27
- Merge of parallel releases of this feature; the notes below are kept as written.

## [1.4.44] - 2026-10-27
- The shipping agency profile pickers are the kit's remote-select; the same-device window opens through window.adminModal (the kit's modal).
- Merge of parallel releases of this feature; the notes below are kept as written.

## [1.4.43] - 2026-10-27
- user_sallaries is declared once, under grandfathered tables (it was also listed among the f_ tables by mistake).

## [1.4.42] - 2026-10-27
- user_sallaries is registered as a table of this feature (data.tables); no schema change.

## [1.4.41] - 2026-10-27
- The open salary row guard (user_sallaries) is this feature's own migration (it was half of the base 2026_09_17_230000); the agencies.salary drop no longer fails where the column was never added; the replay wrapper is gone.

## [1.4.40] - 2026-10-27
- The texts only this feature uses moved here from the base language files (tools/i18n/move-feature-lang-keys.php); same texts.

## [1.4.39] - 2026-10-27
- Five old base migrations of the agencies (the earnings pages split 2026_08_15_170000, the manager id width 2026_09_18_050000, the fractional usd balances 2026_09_28_100300, the target trigger 2026_10_01_030000 and 2026_10_01_090000) moved here, same names and bytes.

## [1.4.38] - 2026-10-27
- The agencies entry of config/feature_screens.php is declared here (panel_screens: the request and recommendation screens, the guard paths, the actions, the models and the two portal controllers); the config entry is gone.
- Owns the host agency wallet helper and the shipping super admin portal trait; its references follow the charging chain to the charge agency feature.

## [1.4.37] - 2026-10-27
- The agencies entry of config/feature_screens.php is declared here (panel_screens: the request and recommendation screens, the guard paths, the actions, the models and the two portal controllers); the config entry is gone.
- Observes its own models (earnings, agency, shipping agency, join request) from its provider, holds the read-access trait and the agency selector the base used to carry, and the old names of its moved classes (the base's alias registry is split into each feature's own).

## [1.4.36] - 2026-10-27
- The block of the base AdminMenuRebuildSeeder that settled the agencies leaves of an old menu (Charge Agencies, the retired Agency Manager rows, Host Agencies) is this feature migration now: 2026_10_29_100000, run once.
- Wallet and earnings fields, report tabs, join-log and earnings tabs, targets table, moments card and many grid cells use the kit components; the user-profile style partial is gone.

## [1.4.35] - 2026-10-27
- The public number of a user is uid (users.uuid renamed by the rollout migration 2026_10_28_000000); names, keys and texts that said uuid follow; no other change.

## [1.4.34] - 2026-10-26
- Its own texts (Arabic and English) now live in this feature's lang files instead of the base's.

## [1.4.33] - 2026-10-27
- Merge of two parallel releases (the move of base files into this feature and a second change); the notes below are kept as written.

## [1.4.32] - 2026-10-27
- Merge of two parallel releases (the move of base files into this feature and a second change); the notes below are kept as written.

## [1.4.31] - 2026-10-27
- Merge of two parallel releases (the move of base files into this feature and a second change); the notes below are kept as written.

## [1.4.30] - 2026-10-27
- The coherent demo economy seeder (charges, gifts and the salary engine driven end to end for the demo hosts) moved here from the base's database/seeders, unchanged; run it with db:seed --class=Modules/AgencyApp/Database/Seeders/CoherentDemoEconomySeeder.
- The old-salary-fields and agency-join-requests seeders live in this feature's folder (the base's DatabaseSeeder never called them); no behaviour change.

## [1.4.29] - 2026-10-27
- Merge of two parallel releases (the move of base files into this feature and a second change); the notes below are kept as written.
- The gender, date of birth and personal fields are read from the personal data add-on (user payload parts), not from the profile columns by name; the profile keeps the picture and the bio.
- Merge of two parallel releases (the move of base files into this feature and a second change); the notes below are kept as written.

## [1.4.28] - 2026-10-26
- The country card of the user answers is the user_country_card part of this add-on (the base no longer reads the Country model for it).
- Merge of two parallel releases (the move of base files into this feature and a second change); the notes below are kept as written.

## [1.4.27] - 2026-10-26
- More readers of the user's picture (nullsafe chains) ask the avatar place (App\Support\Avatar::of).

## [1.4.26] - 2026-10-26
- The picture of a user is asked of the avatar place (App\Support\Avatar::of) instead of reading the profile row; same picture when the profile feature is installed.

## [1.4.25] - 2026-10-25
- Reads the coin-log, exchange-log and coin-report classes from the wallet (moved in from the base, same code).
- Re-applied on the current base: the follow and visit interfaces live in the social add-on (Modules\Social\Api); the numbers ask Social::graph() and Social::visits(); the social feature is an add-on of the profile.

## [1.4.24] - 2026-10-27
- The coherent demo economy seeder (charges, gifts and the salary engine driven end to end for the demo hosts) moved here from the base's database/seeders, unchanged; run it with db:seed --class=Modules/AgencyApp/Database/Seeders/CoherentDemoEconomySeeder.
- The agency card presenter and the targets export live in this feature's folder (they were in the base's app/ and only this feature used them); no behaviour change.
- Re-applied on the current base: the follow and visit interfaces live in the social add-on (Modules\Social\Api); the numbers ask Social::graph() and Social::visits().
- The agency model no longer uses the base payment-methods trait (the charging feature registers the relations).

## [1.4.23] - 2026-10-26
- The generic Delete of a shipping agency is owned by the screen that builds its grid (coin-recharge, registered by the charge agency feature); the entry leaves this feature's list.

## [1.4.22] - 2026-10-25
- The base no longer asks the games through the GamesAccess and UserGameStats contracts: the games add game_available / can_play (UserPayload), the can-play switch of the user forms (users.form_field) and their numbers on the user statistics (user.statistic.row / card) themselves; the contracts, their Null and the UserHandling methods left the base.

## [1.4.21] - 2026-10-26
- Re-signed after the base batches were merged together (the moved views, tests and places of this release); no behaviour change of its own.

## [1.4.20] - 2026-10-26
- The texts only this feature uses live in its own language files (moved from the base language files, wording unchanged).
- Tests of this feature that failed on a base installed alone moved into the module (Modules/AgencyApp/Tests) and follow the code where it is now; no code change.

## [1.4.19] - 2026-10-25
- Tests of this feature that failed on a base installed alone moved into the module (Modules/AgencyApp/Tests) and follow the code where it is now; no code change.

## [1.4.18] - 2026-10-25
- The official message form draws this feature's own audiences in the places the base leaves (moved from the base form as they were).

## [1.4.17] - 2026-10-26
- Re-signed after the base batches were merged together (the moved views, tests and places of this release); no behaviour change of its own.

## [1.4.16] - 2026-10-25
- Its host card statistics (HostCardStatistics), its filter dropdowns (AgencyFilterOptions) and the admin-added notifications (AgencyAdminNotifications) moved here from the base; the parts it adds to the wallet message, the host earnings, the organisation owner check and the target rate are registered as UserPayload parts under the base's own names.

## [1.4.15] - 2026-10-26
- The salary sweep's heartbeat and the hosts the salary retry gave up on are now agencies' own lines of the appgo:watch-disk report (a WatchChecks entry); the base's UnsettledHostsReport contract and its Null left the base.

## [1.4.14] - 2026-10-25
- Its owner card in the me answer (UserPayload 'agency_owner_card') is registered here instead of a FeatureCalls name the base asked.

## [1.4.13] - 2026-10-24
- The operator message of the targets insert-only migration names appgo:backfill-target-generation (the command was renamed); same behaviour.

## [1.4.12] - 2026-10-24
- The artisan commands and comments that named the product prefix (meow:) say appgo: now (backfill and config-check commands, docs); same behaviour.

## [1.4.11] - 2026-10-24
- The label of an app user's type in the join-requests screen is built here (`userTypeLabel`) instead of the base's global `userType()` helper, which is removed; it also shows the type name now (the old helper returned nothing, so every row said "Unknown Type").

## [1.4.10] - 2026-10-24
- The hosts roster no longer adds the games' "can play" button itself: the games feature adds it through UserRowActions when it is installed (owner 10-24 item 16). Behaviour with games installed is unchanged.

## [1.4.9] - 2026-10-23
- The identity-photo label (`image Id`) moved here from the base's resources/lang/<code>.json; same texts.

## [1.4.8] - 2026-10-23
- Translation keys only this feature uses moved here from the base's resources/lang/<code>.json; same texts.
- The charge agency a user owns (`User::shippingAgency` / `hasShippingAgencyV2`, a row of this feature's `agencies` table) is registered by this feature instead of declared on the base's `User` model; a base installed alone answers "none" (its profile endpoints no longer fail on the missing table).

## [1.4.7] - 2026-10-23
- Classes of this feature that lived in the base's app/ moved here (same behaviour; references updated).

## [1.4.6] - 2026-10-23
- Translation keys only this feature uses (some newly, as classes moved out of the base) moved here from the base's resources/lang/<code>.json; same texts.

## [1.4.5] - 2026-10-23
- Classes of this feature that lived in the base's app/ moved here (same behaviour; references updated).

## [1.4.4] - 2026-10-23
- Its replay wrappers load the replay helper from database/migrations/support/ by path (it ships with the migrations; a migration names no app code).
- The agency demo seeders (`AgencyDataSeeder`, `DemoEarningsScenariosSeeder`, `UserJoinAgency`) moved here from the base's database/seeders (namespace `Modules\AgencyApp\Database\Seeders`; run them with that class name). The base `DatabaseSeeder` runs this feature's declared seeders instead of naming them.

## [1.4.3] - 2026-10-23
- The translation keys only this feature's code uses moved from the base's resources/lang/<code>.json into this module's Resources/lang/<code>.json (same texts, every language): the translator reads them while the feature is enabled, and a base installed alone carries none of them.

## [1.4.2] - 2026-10-23
- Replays, on this feature's tables only, the base migrations of after its first create that touched those tables on a build with every module on (index fixes, user id widenings, double-to-decimal/bigint conversions, dead schema drops): a feature installed later on a base installed alone gets the same schema. A no-op on every server that already had the feature and on a build with every module on.

## [1.4.1] - 2026-10-23
- The host-agency picker of the panel (`search/host-agency`), `targe-percentage`, the shipping super admins screen, the agency exports (`custom-export-users`, `agency-export-report`, `charge-agency-export-report`, `download-charge-agency*`), the shipping agency earnings transfer and its aliases, the agency pickers (`api/search/users3`, `users5`, `app-manger`, `app-manager`, `agencies`, `country-agencies`, `host-agency`) and the legacy salary aliases (`reset-salary`, `userTarget`, `sallaries*`, `salaries-v2`, `remaining-diamond-settings`, `ag/userTarget`) are registered by this feature instead of the base route files; same uris, names, verbs and middleware (the full route table of a build with every module on is unchanged). A base without the feature has none of them. Rows whose controller still lives in app/ are marked legacy.
- Requires `wallet@^1`: the coin ledger (`user_coin_logs`, the company wallets, the credit/debit services) is the wallet feature's since 2026-10-23 (owner decision: the wallet is not the base); a base installed alone has no ledger.
- The agencies' tables left the base (owner decision 2026-10-23): the 89 migrations of `agencies`, `agency_freeze_histories`, `agency_join_requests`, `agency_manger_deleteds`, `agency_target_earnings`, `agency_wallets`, `agency_wallet_logs`, `earning_payout_transactions`, `realtime_projects`, `remaining_diamonds`, `shipping_admin_transactions`, `targets` and the target/earning tables (`target_*`, `time_logs`, `user_target`, `user_target_earnings`, `users_joined_agencies`) moved in from database/migrations with the same names and bytes (`legacy_migrations`): a server that ran them does not run them again; a base installed alone has none of these tables and this feature creates them when it is installed. The cross-cutting base migrations that also touch them (the phase 4 money renames, the index fixes, the user id widening, the decimal conversions, the target triggers, the dead agency columns) are replayed right after the creates on such a base (`BaseMigrationReplay`: a no-op on every server that already had the tables and on a build with every module on); the agencies half of `2023_06_03_211311_add_salary_to_users` is replayed by `2023_06_03_211312`.
- The operating settings of the agencies (`diamonds`, `hours`, `days`, `hours_days`: the target ratio; `week_start`, `week_end`: the weekly target windows) are planted by this feature (`AgencySettingsDefaultsSeeder`, `slots.data.seeders`) and the `shipping_super_admin_stop_charge` row by its migration `2026_08_11_000000` (moved in from the base, same name and bytes), instead of the base seeders: a base installed alone has none of them.
- `App\Models\RealtimeProject` is `Modules\AgencyApp\Entities\RealtimeProject` (its only user is this feature's `RealTimeProjectMonthlyCommand`).
- The permissions `chang-agency-switch-users`, `kick-agency-switch-users` and the admin users screen's `browse/create/edit/delete/show-admin-users` are declared by this feature (`panel_permissions`) instead of being seeded by the base.

## [1.4.0] - 2026-10-23
- The routes of its panel screens (reset balance, charge agencies and the shipping agency profile, targets, filter agencies, reports, agency wallets, host earnings, withdrawals log, the agency portal `ag/*`, target earnings, admin users, remaining diamonds, percentage target, user target, and their preview copies) are registered from `feature.json` (`panel_screens`) instead of the base registry `config/portal_screens.php`: a base without the feature has none of them. Same uris, names, verbs and middleware.
- The Reports page (`reports`, `ReportController`) is planted by this feature (`panel_menu`, section Reports) instead of the base menu tree.

## [1.3.3] - 2026-10-22
- The history page answers an empty response (no members, 0 usd, 0 owner usd) for an agency id of 0 or less: the earnings rows stamped with agency 0 are other people's and are no longer summed into it (review fix).

## [1.3.2] - 2026-10-22
- The history page of a past month (review fix): one line per member (the sum of his closed rows of the month: a window closes when the tier, the system or the agency changes), the total is the sum of the listed members (a deleted member is in neither), and an agency id of 0 or less answers an empty list.

## [1.3.1] - 2026-10-22
- The agency history page (`history-agency`) answers a past month from the closed earnings rows of that month (the diamonds each member achieved in it, biggest first) instead of the `history` table, which nothing wrote: the list was always empty. `AgencyService` no longer takes a `HistoryRepository` (Refs #1314 batch).

## [1.3.0] - 2026-10-22
- **User Reports** (`report_users`, the complaints list of users reported in the app) and the **host reports form** (`report_user`) are this feature's: `ReportFromUsersController` and `ReportUserController` moved in from the core (`slots.panel_screens`, `admin-report-from-users`, `admin-report-user` and their preview twins), the User Reports menu row is planted by this feature under Support (`slots.panel_menu`), and the delete permission of the reports (`Report_user` => `report-users`) is registered here. A server without the agencies has neither screen. The routes, permissions and behaviour are the same.
- **Shipping agency top-up:** `ShippingAgencyChargeAction` (the owner's add-coins button on the charge agencies grid) moved in from the core; it is listed for the shared `_handle_action_` executor by this feature.
- **Earnings-transfer switch:** the global switch `transfer_salary` (route `send-request-transfer-earnings`, handler `AgencySettingsController::transferSalary`, default `1`) is this feature's: the core's users screen no longer holds its handler or its button; the agency settings page is its one home. The stored key keeps its name (rows exist in every database).
- Every country list and country name of these screens (host and agency forms, the BD and shipping super admin forms, the flag titles) asks the one `CountryCatalog`; none reads the countries table itself.
- The words of the two report screens are this feature's own (`Resources/lang/<locale>.json`, loaded by the provider).

## [1.2.2] - 2026-10-22
- The agencies card of the owner's dashboard counts `newAgenciesToday` from midnight with no upper bound again (as before the move); the region and country cards keep the one-day window.

## [1.2.1] - 2026-10-22
- The agency-stats dashboard card casts the earnings sums to float before rounding (a null average wallet answered 500 under strict types).

## [1.2.0] - 2026-10-22
- The Agencies tab of the dashboards is this feature's (`dashboard.tab` `agencies`, view `agencyapp::dashboard.agencies_tab`) and so are its three data endpoints (`agencyTarget`, `comparisonAgencyTarget`, `getStats` as `dashboard.card` slots, `AgencyDashboardCards`). They moved here from the base's dashboard controllers; the numbers are the same. A server without the agencies has no tab and the endpoints answer 404.
- Declares the sixteen role-editor permissions of the Agencies and Host Agencies categories that the base's `PermissionTypeSeeder` used to plant (`slots.panel_permissions`); they are planted on install and the categories go with the feature.

## [1.1.1] - 2026-10-22
- Reads the items catalogue through the `\App\Contracts\WareCatalog` port (typed questions: find, exists, picker, hasOne, the stored reward type) instead of naming the bag's `Ware`, its repository or its pickers: nothing outside the bag names them any more. No behaviour change.
- Files of this module were changed by another feature's clean-r3 patch (a dashboard card, a port rename); re-signed. Behaviour is unchanged.
- Answers `earnings.target_totals` (the sums of the targets of a window, for the users a dashboard scope keeps) for the wallet's money cards; the dashboard used to read `user_target_earnings` itself.
- The agencies screens that the country and region portals show now belong to this feature: `CountryPortalAgencyController`, `CountryPortalAgencyUserController`, `CountryPortalAppearChargerAgencyController`, `CountryPortalRequestAgencyController` and the region copies (declared in this `feature.json`), with the shared `PortalShippingAgenciesController`. They moved here from the administrative positions; the routes, the permissions and the behaviour are the same.
- Answers two more questions of the base: `AgencyDirectory::installed()` and `pageInCountries()` (the agencies tab of a country or a region account).
- Registers what the country page shows of the agencies (`AreaSources`): the number of host agencies, the earnings of the month, the best host agencies and the best recharge agencies. Lists the accept, refuse and change-agency buttons for the country portal's `_handle_action_` (`PortalHandleActions`).
- Reads the items catalogue through the `\App\Contracts\WareCatalog` port (typed questions) instead of naming the bag's classes: nothing outside the bag names `Ware`, its repository or its pickers any more. Behaviour is unchanged.
- The charger-agency screen is one copy: `AppearChargerAgencyController` (the platform's, 557 lines) was a second copy of `AppearChargerAgencyPortalTrait` (the country and region portals'); it runs the trait now and keeps only what is its own (the earnings-transfer box, its agency and owner cells, the freeze-history and wallet-charge columns, a status switch). What the two copies did differently is now one behaviour on all three screens: the profile page loads its three lists on every request (a tab click does not ask the server, so the portals showed an empty tab until a reload), the coin-log list reads both owner types and pages with `coins_page`, a freeze from a portal writes the `agency_freeze_histories` row, the platform's owner field refuses a taken or missing user with a message (it was a database error), the platform's show page reads the agency (it read a user with the agency's id), and the switch columns are sortable only where the table has the column. The portals' copy of `transferSalary` (no route, no permission check) is deleted.
- `ChargeAgentResource` (an identical copy lived in this feature and in the charge agency add-on) is one class in the base (`AppHttpResourcesApiV1`); `GeneralAgencyResource` uses it.
- `AgencyDirectory` answers three more questions for the charge agency add-on, which may not name the agencies classes: `hostAgencyById`, `agencyCardResource` and `averageHostAgencyCoins` (the Null port: nothing / an empty card / null).
- Clean separation: the core names no add-on and no other feature (pinned by `tests/Feature/Agencies/AgenciesFamilyBoundaryTest`).
- **Gifts:** every read of the gifts a host agency's members received (stars and heroes boards, month totals, supporters, the host-diamonds report, the stars/heroes lists of the app) goes through `Modules\AgencyApp\Services\Agencies\HostGiftReads`, which asks the gifts' `GiftLedger` port only for its read-only query (`logs()`) and its typed questions (`agencyBoard`, `receivedObtainToday`, `receivedPriceOnDay`, `receivedPriceThisMonth`, `receivedPerDay`, `receivedOnDay`); the two writes (finish a host's rows when he leaves, carry diamonds over) are `closeAgencyLogs` and `recordCarry`. The core adds nothing to the port. Without the gifts feature every sum is 0, every list is empty and the host-diamonds report answers 404.
- **Dissolved `SalaryTransaction`:** `FilterAgencyResource`, `FilterAgencyManagerResource` and `AgencyMemberResource` are the core's now; the `agencyFeature` middleware alias (nothing used it) is gone; `Agency::salaryRequests` and the transfer balance (`App\Traits\HasAgencyTransferBalance`, was `SalaryTransferTrait`) come from `salary_withdrawal` and answer none / 0 without it.
- **Add-ons not named:** the BD report tab only asks `BdDirectory` (a dead inline copy of the BD report grid, with an unreachable `return`, is deleted); the application forms tab of the agency settings page is `FeatureCalls` `forms.submission_templates`; the frame an agency card draws is the bag's `UserPayload` `frame_card`.
- **Position rewards:** the milestone for a host, an agency owner, a BD or a charge agent is granted and taken back through `FeatureCalls` (`milestones.grant`, `milestones.revoke`: 18 call sites in the core, the bd add-on and the forms), and `MilestoneJob` moved to `Modules/Milestones/Jobs` (the milestones dispatch it; its old name still resolves through `MovedClasses`). The core names the wallet (`UsersWallet`) and nothing else.
- **Other features:** `NewAgencyRankingResource` moved in from the ranking feature (it only serves the agency board, and asks the `ScoreVisibility` port); the `CharismaLevel` delete permission left this provider for its own feature; the dead `LiveTime::room()` relation is gone.
- **Duplicates removed:** `HostTermCloser` is the one place that ends a host's term (this month's earnings row, the gift rows and jobs, the join record): it was copied in `ChangeAgencyAction`, `ChangeUsersAgencyAction`, `EloquentAgencyMembership`, `UserAgencyActionsController` and `AgencyObserver`. `AgencyFailureMessage` (three copies) and `AgencyRequestScreen` (`detail()` and `form()` of the pending list and its history) are traits now; `monthBoard()` replaces `giftLogByAgency()` (and its column whitelist: the side picks the column inside the gifts feature).
- **Dead code deleted:** 5 classes nothing used (`UserTargetRepository`, `AdminUsersResource`, `RoleResource`, `UserTargetResource`, `CountryCategoryResource`, `TransactionResource`), the empty module seeder, 20 methods nothing called, 140+ unused imports, and the scaffolding (`package.json`, `webpack.mix.js`, empty assets, `.gitkeep`).
- **Core now:** `UserHistoryReward` is the core's entity (it was in `RoleRewards`; the old name resolves through `MovedClasses`). The two `profile()` copies are one (`loadAgencyProfileTabs`, the web screen loads every tab, the portal trait loads the picked one). `milestones`, `role_rewards` and `tribe_reward` are add-ons of this feature (own `feature.json`, they read the VIP tier through `VipCatalog` and the agency ranking through `GiftLedger::agencyTotals`).
- The host salary reads the mic hours through the base port `HostingHours` and the transfer balance of an agency is credited by the one writer `AgencyEarningTransfer::credit` (the panel's Accept and the host's confirmation both use it).
- `ChangeAgencyAction` keeps its shared modal (`initInteractor`) and is pinned by a test that its move finishes the old agency's gift rows only.
- The dead agency tables are dropped by `database/migrations/2026_10_21_130100_drop_the_dead_agency_tables` (rows exported first).
- `daysInPeriod` takes the plain window totals object. Behaviour is unchanged.
- The salary window totals of a host are a plain object (`hnum`, `dnum`) read through `HostingHours::windowTotals`. Behaviour is unchanged.
- The member rows, the host cards, the daily lists and the earnings windows read the mic hours through `HostingHours` only (typed calls, no `LiveTimeRepository`, no `live_times` join); the `liveTime` / `liveTimes` / `UserliveTime` user relations moved to the voice rooms.
- The mic hours (`live_times`, `LiveTime`) belong to the voice rooms now: the salary window totals, the monthly hours of a member, the host daily report and the agency summary read them through the base port `HostingHours` (zero without the rooms); the `agency.close_live_time` and `agency.remove_monthly_live_times` calls are gone (the base closes the timer and clears the month through the same port). Behaviour with the rooms installed is unchanged.
- The charge-history resource (ChargeResourceforAgencyCharge, a resource of the charges ledger that no agencies code used) goes back to the base where the charge screens and the charge agency use it. Behaviour is unchanged.
- Three feature calls for the monthly charge events: `agency.is_charge_agent`, `agency.exclude_charge_agents` (the charge king's ranking) and `agency.next_target_diamonds` (the next tier of the diamonds ladder). They answer from the same `ChargeAgents` rule and ladder as before. Nothing else changes.
- Answers which agencies a user manages (for who may see agency scores in the ranking) and owns the agency ranking response resource. Behaviour is unchanged.

## [1.0.1] - 2026-10-21
- Round 2 gate: stale class names fixed.

## [1.0.0] - 2026-10-20
First version as a declared feature (`feature.json`, slug `agencies`, signed in the first-party catalogue). The module already carried the agency API and the registrations the base asks for; this version names it.
- `feature.json`: identity, the API routes file, the module's own tables and migrations (9, listed as legacy), `namespace` `Modules\AgencyApp`.
- `agencies:backfill-country-id` moved from `app/Console/Commands` into the module (a feature owns the artisan namespace of its slug, and `feature:install` refuses a slug whose namespace holds a command the module does not define).
- The `host.level` and `host.level.action` middleware aliases left this provider for the `host_level` add-on that owns the classes (the parent no longer names an add-on).
- The agency code left `app/` for the module (models, services, repositories, resources, observers, panel actions, artisan commands, admin controllers); every reference in the base and in the other features was rewritten, and the old names are kept in `Support/AdminSurface.php`.
- The add-ons `bd`, `targets`, `salary_withdrawal` and `application_forms` were declared next to `host_level` (each with its own `feature.json`).
- Not done yet (see `FEATURE.md`, "اللي لسه"): the API routes still in `routes/api.php`, the panel screens, menu and permissions, and the migrations of the agency tables.
- Panel: 13 screens (agencies, join requests, settings, user job, statistics, host agency earnings, their preview rows) moved into `slots.panel_screens`; 51 permissions and 6 menu leaves are in `panel_permissions` / `panel_menu` (record migration for servers that have them). Screens that are `core_screens` by earlier owner decision, and permissions with capital letters, stay in the base.
- The BD is behind the `BdDirectory` port; the agency model no longer carries `bd()` or `DefaultBdAssignmentTrait`.
- `targets:close-window` renamed `agencies:close-target-window` (schedule and tests follow).
