# Changelog

## [1.1.128] - 2026-12-19

### Update notes
- Needs base 1.1.3 or newer. New app build: no. Migrations: none.
- An update from an old version removes unused family columns from the database only after every row has its copy in a backup table. If the copy stops half way, the next run completes it first.
- Two older database updates of Families were reviewed by hand and are now marked as reviewed, so the installer does not check them again.
- A server that already has these two updates does not run them again. There is nothing to do by hand.

### For developers
- Fixed: `2026_10_21_090000_drop_the_dead_family_columns` took an existing backup table as a finished copy, so a run after a failed copy dropped the columns with no copy of their values.
- Changed: it copies every row that has no copy yet, and stops before the drop while one is missing.
- Changed: `2026_10_21_090000_drop_the_dead_family_columns` and `2026_11_16_100000_drop_the_family_level_name_en_twin_column` are listed in `slots.data.legacy_migrations`.

## [1.1.127] - 2026-12-17

### Update notes
- Needs base 1.1.3 or newer. New app build: no. Migrations: none.
- The server's texts update accepts every text file of Families: one unused text, whose key was in Arabic, is removed.
- There is nothing to do by hand.

### For developers
- Removed: an unused text with an Arabic key from `Resources/lang/ar.json` and `en.json`. The texts update of the server refused it (`key_not_english`).

## [1.1.126] - 2026-12-15

### Update notes
- Needs base 1.1.3 or newer. New app build: no. Migrations: none.
- The Families list in the panel shows the level each family reached and the experience of that level. Both were empty.
- The admins column of that list shows the number of admins of a family out of the most its level allows. It showed the first number only.

### For developers
- Fixed: the grid of `web\FamilyController` reads `max_level`, `max_exp` and `num_admins` from the `Family` accessors in `display`. They are not columns and not in `$appends`, so the grid row had no value for them; the level name is escaped.

## [1.1.125] - 2026-12-14

### Update notes
- Needs base 1.1.3 or newer. New app build: yes. Migrations: none.
- The Family Reports page opens for an employee who has the permission `families.browse-reports`. It used to answer 403 to everyone but the platform administrator.
- The app build brings what is fixed in the app: the warning of the word filter, the errors and the retry. The server part works without it.
- Two notifications are added: `families.request_refused` and `families.deleted`. The update adds their templates; the words an admin already edited in the other templates stay.
- With the Word Filter feature installed, the name, the introduction and the notice of a family refuse a listed word. Without it nothing changes.

### For developers
- Fixed: `FamilyReportController::index` returns its content itself. `MainController::index` asked again for `browse-families-report`, a permission that does not exist. Test: `FamilyReportsPageOpensForItsPermissionTest`.
- Added: the three texts are declared in the slot `text.fields`, for `POST families/create` and `POST families/edit/{id}`. A listed word answers 422 `word_filter.banned_word`.
- Added: the app asks the filter before it sends the name and the introduction. Tests: `FamilyTextIsFilteredTest`, `FamilyTextFieldsForTheWordFilterTest`, `family_forbidden_words_test.dart`.
- Changed: the market page says that the gifts the members receive raise a family, as the code counts them; it said the gifts they send.
- Fixed: an answer the server refuses (a join request, the removal of a member) shows an error in the app. It showed the sign of a success. Test: `family_refusal_is_an_error_toast_test.dart`.
- Fixed: the page of a family and its members page offer a retry when the request fails. They showed the error alone. Test: `family_error_offers_a_retry_test.dart`.
- Added: `families.request_refused` tells the user whose join request is refused. `families.deleted` tells every member but the owner that the owner deleted the family in the app, after the delete is committed. A delete from the panel sends none.
- Changed: the type `families.membership` covers the two new messages, so the user's switch for it silences them. Test: `FamilyRefusedAndDeletedAreToldTest`.
- Fixed: creating a family, asking to join, accepting, removing a member and making an admin answer success when their message cannot be sent; the failure is logged. A paid family, a join request, a removal and a promotion were saved but answered an error; an accept was undone.
- Changed: the refusal and the delete messages are sent the same way. Test: `FamilyDecisionsGoThroughWhenTheMessageFailsTest`.
- Fixed: the family form shows an error when the edit is refused, when no picture is chosen, and when a picture cannot be opened. It showed the sign of a success, or nothing. A cancelled or failed pick keeps the picture already chosen. Test: `family_picture_and_edit_errors_test.dart`.
- Changed: the build function of the family page is split into smaller ones. Nothing changes on the screen.
- Fixed: the number on the join requests row and the camera on the picture of a family sit on the right side in Arabic too.
- Fixed: four words of the ranking rows (`Top 1`, `To pass above`, `My total`, `Not ranked yet`) have their Arabic. They showed in English unless another feature brought it.
- Removed: a few texts in 14 other languages. The feature ships in English and Arabic, and Translations in the panel adds any other.
- Changed: the guide is in English, and `migrations.inventory.json` records the replays. No migration runs differently.

## [1.1.124] - 2026-12-02
- Market page: the owner of a family earns «Role Earnings» / «مكتسبات المناصب» (the listing text only). No code, no migration.

## [1.1.123] - 2026-11-26
- Accepting a request re-checks that the caller is an admin of the family with a locking read (`FamilyUserRepository::checkIsAdminLocked`), inside the transaction: a plain read there answers from the transaction's old snapshot and misses an admin removed while the accept waited for the family row
- Tests: an admin demoted while his accept waits is refused (red with the plain read); the race tests now treat a worker as standing on a lock when its `inflight` file (written before a locking read or UPDATE, removed when it returns) stays for half a second in every worker

## [1.1.122] - 2026-11-26
- Accepting a join request decides everything with locking reads, inside the transaction: who may decide (the owner or an admin of the family) is checked with plain reads before any lock and again under the family lock, so a user who is neither takes no lock; then the applicant's `users` row (the money order, users before families), then the family row, then the request row (it must still be pending), the applicant's accepted rows (one family only: an applicant who asked two families is accepted into one; this comes from the still-pending request row and the accepted rows, not from the `users` lock), and the seats counted with `FOR UPDATE` (the family row comes before any `family_user` row, because the seat count locks the pending requests too and two accepts holding their own request row would deadlock). The request's own transaction is opened by the controller before its first read, so under REPEATABLE READ a plain `COUNT` after the lock still saw the members as they were then (19 of 20 and two accepts gave 21)
- Deleting a family locks the `families` row first (before its member rows), the same order as an accept, so the two cannot deadlock
- Changing a member's role counts members and admins the same way (`FamilyUserRepository::lockedMembersNum` / `lockedAdminsNum`)
- Tests: real processes (`Tests/Feature/Concurrency/FamilyRaceProcessesTest.php`, worker in `Tests/Support/family_race_worker.php`): two creates of one buyer (one family, one charge), two accepts for the last seat, one applicant accepted by two families. The test holds the row lock itself until every worker is blocked behind it, so the result does not depend on timing; each test goes red when its lock is taken out. Replaces the 1.1.120 single-process test, which committed the rival family before the transaction began and so stayed green without the lock

## [1.1.120] - 2026-11-25
- Create: "the user already has a family" is decided again INSIDE the transaction, under a `lockForUpdate` on the buyer's `users` row (the read before it stays only as an early refusal before the upload). Two concurrent `POST families/create` used to both pass the read, both charge and make two families; the second now stops before it charges. No unique key on `families.user_id`: a server holding the duplicates this race made would fail that migration
- Accepting a join request counts the seats under a `lockForUpdate` on the family row, in one transaction with the status change, so two accepts cannot both take the last seat
- `feature.json` declares the `f_families__levels_backup_20261116` table (made by the 11-16 migration) in `slots.data.tables`
- `FEATURE.md`: no export (removed in 1.1.62), the report route and screen and table, the `families.browse-reports` permission, the app's named routes (`FamilyRoutes`) and its `FEATURE.md`, `wallet` as a requirement, and the identity card shows for anyone who opens a member's profile
- Tests: a family committed on another connection right after the early read stops the create before the charge (balance untouched, no ledger row, one family)

## [1.1.119] - 2026-11-18
- A member of the members list (owner, admins, members) carries the VIP icon the user wears and the shape of its picture (`vip_level_img` and `vip_aspect`, width / height, as the ranking rows and `GET vip/identity` have them; an empty text and null when none is worn), so the app draws the badge in its own shape and never stretched. The whole page is read from the store (`mall.vip_icons_media`) in one call (`Support/FamilyVipIcons`), not one per row; a server without the store sends neither key
- Tests: every row carries the icon and the shape (wide, square, unreadable, none, admin, owner), and the page is one ask of the store

## [1.1.118] - 2026-11-17
- A family create or edit with an image over the upload limit answers 422 with the words of the refusal (the size), not the generic "something went wrong": the failure words come from `SafeRefusal::message` (a plain `Exception` or a `ValidationException` first error; any other throwable still answers the generic words and is logged). Nothing is created, charged or changed
- Tests: create and edit with an image one byte over 10MB (the size is named, no family, no charge, name and image unchanged), an internal failure still answers the generic words

## [1.1.117] - 2026-11-16
- The level-background migration no longer widens `exp` (it was a BIGINT UNSIGNED from the table's first migration, so that step never ran) and the 1.1.116 note about widening it is void; it only backs up the level rows and adds `bg_img`
- Tests: the migration run twice (backup made once, no duplicate row, the first copy kept, a later level copied by the second run, `down()` takes only the column); the cost test compares two families that both have a next level; the card test says what it proves (anyone who opens a member's profile sees the family; a user with no family has none)

## [1.1.116] - 2026-11-16
- Family levels get a background picture (`family_levels.bg_img`, migration `2026_11_16_120000` copies every level row to `f_families__levels_backup_20261116` first and only adds the column; `exp` is widened to BIGINT UNSIGNED where a server still has a narrower one). The family's `level` block (the profile, `my_data` and `family.card` answers) carries it as `level_bg` (an empty text when the level has none), read with the level row the answer already reads (no extra query)
- The level form has no ID box (the number is made by the database). It asks: level name (default language only), level picture, level background, experience to reach the level (a whole number, 0 to 9 x 10^15), number of people, number of admins, each with a line of help; the levels grid shows the background
- Tests: the form's fields and order, the experience bounds and column, the background saved and returned for a member and not for a stranger, no extra query for it
## [1.1.115] - 2026-11-16
- Tests only: the `is_family_admin` flag is true only for an active (status 1) admin row (a status 0 row, a plain member and the owner row are not admins), and a relation asked with a `:columns` tail is kept by the members-list read and comes back with those columns (a missing one is still left out)

## [1.1.114] - 2026-11-15
- The members list (owner, admins, members) answers when a feature that adds to the user (picture, VIP row, membership rows) asked for a relation the user model does not have: that relation is left out of the read and the list comes back without that data (it answered 400 `RelationNotFoundException`). The users are read by `Support/FamilyUserReads`
- The members list reads what other features add once for the page: the `is_family_admin` flag (one `family_user` read per member) comes from the new `activeFamilyUser` relation loaded for the page, and the VIP level is read from the `UserVip` relation the list already loaded (it asked the `userVip` key and read the VIP once per member)
- Tests: the members list answers without the country, profile and sender-level relations (red on 1.1.113), and its query count does not grow with the number of members

## [1.1.113] - 2026-11-15
- Permission `families.browse-reports`: its English text is a key of the feature `ar.json` with the Arabic name (the roles screen showed it in English)
- The refusals of joining, of the pending-requests list and of the members list no longer call `DB::rollBack()` (they open no transaction, so it ended the caller's own one: flaky tests)
- Tests: a refused join or members list leaves the open transaction as it was; a delete that fails half way (`Family::deleting` throws) gives back the family, its members and their `users.family_id`

## [1.1.112] - 2026-11-15
- Deleting a family: the refusals (family not found, not the owner) are answered before a transaction is opened, so the refusal is a clean 400 (it could answer 500 when the transaction savepoint did not exist at the rollback); the delete itself is unchanged
- Tests: a refused delete opens no transaction

## [1.1.111] - 2026-11-15
- Correction to 1.1.110: the notification type names showed raw because the `notification_types.*` keys were missing from the feature's translation files (they are added); the provider already loaded its JSON translations, so the extra `loadJsonTranslationsFrom` line is removed again
- The push title of a family notification is now the family's name (join request: the asker's name; level up: «Family level up») instead of the app name
- The level-up text shows the number of the level reached (the family's level rank by experience); it printed 0 every time because it read a `level` column that does not exist
- Tests: the accepted request carries `family_id`, the join request carries the asker as sender and `family_id`, the level-up text shows the level number

## [1.1.110] - 2026-11-15
- Notifications: the six family messages (created, request accepted, removed, made admin, join request, level up) are templates of the feature (`slots.notification_types`), so they show in the notification templates screen and the admin edits their words (English and Arabic planted); they are sent through `Notifier::send` (inbox row + push in one door). A user who switched a family type off now gets neither the push nor the inbox row (before, the row was written anyway)
- Notification types: the three types (family membership, join requests, level up) have a translated name and description in English and Arabic (they showed as the raw `notification_types.families_*` key in the notification settings screen); the feature's provider now loads its JSON translations
- Permission `families.browse-reports` has a translated name (`families::feature.permissions.browse_reports`)

## [1.1.109] - 2026-11-14
- The `name_en` drop: when the column's English text differs from an English translation value that already exists, the column text wins; the value that was there is copied to `f_families__level_names_twin_conflicts_20261116` first (the whole twin row is in the `..._twin_backup_20261116` table), so both texts are kept

## [1.1.108] - 2026-11-14
- The `name_en` drop migration loses nothing now: every row with an English text is copied whole to `f_families__level_names_twin_backup_20261116` first, and a text the fold never reached is moved into the translation system by the migration itself (default language English: the column text wins and the old name becomes the ar value; otherwise it becomes the en value when there is none; no English language: it stays in the backup). It no longer ends silently without dropping: the one stop (translation tables missing) is an exception, so it runs again

## [1.1.107] - 2026-11-13
- The family level name has one language: the old `name_en` twin column and its English mirror writer are gone (the English name is a translation value, edited from the translation screen). A migration drops the column only after checking every English text is already a translation value (or the default-language name), keeps the column and logs the step otherwise, and is safe to run again

## [1.1.106] - 2026-11-12
- The families row of the profile menu declares its icon (`families.menu.icon`, `slots.app_icons`): the admin can swap it from Settings > App icons; the picture bundled in the app stays the default (same file published as `app-icons/families/menu_icon.webp`).

## [1.1.105] - 2026-11-11
- Notifications: whoever creates a family is told "Congrats! Family X has been created" (new text, English and Arabic) instead of the text of an accepted join request; members who join later still get the join text
- Notifications: the Arabic of every family notification is plain, correct Arabic (the accepted-join, removed, made-admin and join-request texts were rewritten; the slang is gone)

## [1.1.104] - 2026-11-11
- App texts: the family level sentence (current level and next level, the next level alone, the current level alone, the top level) and the "More options" label of the family page menu have their Arabic in the feature's own app texts; the old "The Current Level Is ... And The Next Level Is ..." text is replaced

## [1.1.103] - 2026-11-11
- App texts: the "View All" link beside the family members title has its Arabic in the feature's own app texts

## [1.1.102] - 2026-11-11
- App texts: the empty state under the families podium (No other families yet) has its Arabic in the feature's own app texts (the app shows it when nobody is ranked below the first three)

## [1.1.101] - 2026-11-10
- App texts: the question asked before a member is removed (Are you sure you want to remove this member?) has its Arabic in the feature's own app texts, so it no longer depends on another feature's file being installed

## [1.1.100] - 2026-11-10
- Finish-up: the panel pieces that were HTML built in PHP are Blade views (family cell, family link, tab heading) and the reports filter uses the kit button; no behaviour change

## [1.1.99] - 2026-11-10
- Migration 2026_11_08_200000: the default-language lookup ignores deleted languages (the Language model soft-deletes), as the registry always did; a permanent test runs the migration as it was before the 11-10 edit (kept as a fixture) and the current one on the same data and requires identical rows, including a deleted Arabic language. No behaviour change

## [1.1.98] - 2026-11-10
- Migration 2026_11_08_200000: when the languages table cannot be read, the default language is the app locale (as the language registry always answered), not a fixed Arabic; two guard tests added (a twin text that is not Unicode-normalised, and a database without the languages table). No behaviour change

## [1.1.97] - 2026-11-10
- Migration 2026_11_08_200000 (family level names into translations) no longer calls application code (a model constant, the content-key and text helpers, the language registry): the same values are written out inside the migration, the rows it writes are byte-identical to before (checked old file against new on the same seeded data, both default languages, run twice); migrations must run with nothing but the database. No behaviour change

## [1.1.96] - 2026-11-10
- Texts only: the keys the base defines in resources/lang and this feature carried again with another text: the base text is the one shown now; this feature drops its copy of Id. The panel and the API read the same texts from the base. No behaviour change

## [1.1.95] - 2026-11-10
- Texts only: the keys the base defines in resources/lang and this feature carried again with the very same text; this feature drops its legacy copies, identical to the base text, of Next, Owner, Member, Phone, Level, Reason, Details, All, Search, Reset, Id, Fraud, Other. The panel and the API read the same texts from the base. No behaviour change

## [1.1.94] - 2026-11-10
- Texts only: the keys that several features carried with the same text (and the same spelling mistakes) are defined once, right, in the base (resources/lang); this feature drops its copy of user days, total_days, members, earnings_transfer_enabled, img1. The panel and the API read the same texts from the base. No behaviour change

## [1.1.93] - 2026-11-09
- The family levels page title reads «مستويات العائلات», the same as its menu entry (was «مستوى العائلات»); guard test FamilyLevelsTitleMatchesMenuTest

## [1.1.92] - 2026-11-08
- A family level's name is ONE box in the panel's default language (the other languages come from the translation page; the old `name_en` column stays as a legacy mirror of the English translation, nothing dropped); a migration folds the existing English names into the translations with a backup table, never over an admin edit; the level screens read the name in the reader's language; the level form and grid labels are the feature's own proper Arabic («عدد الأشخاص»، «عدد المسؤولين»، «اسم المستوى»); the family form's «number of people» is optional (blank = 20)

## [1.1.90] - 2026-11-08
- Arabic “My Coins” follows the wallet text (one key, one text): «الكوينز» (was «العملات المعدنية»)

## [1.1.89] - 2026-11-06
- No rooms: the family page lists members and requests only; removed the rooms list call (POST families/getFamilyRooms), the room card and profile-rooms answers, their Arabic texts and docs; guard test FamilyKnowsNoRoomTest

## [1.1.88] - 2026-11-06
- Tests adopted from the base: the family-owner milestone, the profile-rooms answer, the paid family (refused on a stale balance, created and charged once) and the family create that dies midway leaves nothing; the family_users case dropped (FamilyUsersAreItsMembersTest covers it)

## [1.1.87] - 2026-11-06
- Arabic one key, one text: Admin «مشرف» (was «مسؤول»), Add Admin «تعيين مشرف» (was «تعيين مسؤول»), Remove Admin «إزالة من المشرفين» (was «إزالة من المسؤولين»), Edit «تعديل» (was «تحرير»)

## [1.1.86] - 2026-11-06
- Arabic “My Coins” follows the wallet text (one key, one text): «العملات المعدنية»

## [1.1.85] - 2026-11-05
- Night fix: the report-a-family call and the form-opens-empty case are tested on the app; the ranking, intro, requests and home screens use panel colours and no static pictures; the accept and decline buttons are kit buttons; the level names are isolated in the sentence; Arabic “My Coins” reads “كوينز”; the install makes no empty backup tables for the dead-column drop; no skipped test on the families install (the cross-feature live-bug cases moved to their owners)

## [1.1.84] - 2026-11-05
- Fix a stray line left in the level-up sender

## [1.1.83] - 2026-11-05
- Real-screen pass: level-up message in each member's language, the permission message translated, no names of other features in the null relations or the reserved user columns, the member list no longer sends another feature's figure, dead commented code removed

## [1.1.82] - 2026-11-05
- Signed against the app commit with the shots tool

## [1.1.81] - 2026-11-05
- Report sheet from the kit

## [1.1.80] - 2026-11-05
- App texts of the report sheet in Arabic

## [1.1.79] - 2026-11-05
- Tests: cases of other features moved out; module green on base + families + wallet

## [1.1.78] - 2026-11-05
- vip_level appears only when the VIP feature answers (fix)

## [1.1.77] - 2026-11-05
- vip_level appears only when the VIP feature answers

## [1.1.76] - 2026-11-05
- Migrations inventory regenerated before signing

## [1.1.75] - 2026-11-05
- API inventory tests; vip and frame keys of the member answers appear only when those features answer

## [1.1.74] - 2026-11-05
- Report: users report a family (POST families/report), a Family Reports screen in the panel, table f_families__reports

## [1.1.73] - 2026-11-05
- Close: events and upload scope declared in feature.json; tests limited to what the feature owns

## [1.1.70] - 2026-11-05
- Close: panel price notice and level cell from the kit components; the dead profile_v2 relation registration removed

## [1.1.69] - 2026-11-03
- Code only: the class names, calls and feature names that pointed at the inventory feature now point at mall, where the bag was merged (renamed, same behaviour)

## [1.1.68] - 2026-10-30
- App: the room card row is an entry of the room.profile_row place (no import of the room feature)

## [1.1.67] - 2026-10-30
- Tests: the family journey over HTTP, the panel member forms and the family filter

## [1.1.66] - 2026-10-30
- Family users screen filter by family works; panel owner check; Arabic app texts (Resources/i18n/app/ar.json) ship with the feature; listing and doc follow the changes

## [1.1.65] - 2026-10-30
- Panel family form: introduce and notice are optional, one family per owner

## [1.1.64] - 2026-10-30
- Spreadsheet exports removed (exports belong to invoices and logs only); no Arabic-only headings

## [1.1.63] - 2026-10-30
- Relations of other features are optional on every read; a non-owner delete and an owner exit are refused; a member cannot join a second family; the listing shows the owner

## [1.1.62] - 2026-10-30
- Feature name and description have English and Arabic text; glossary terms (ID, panel user) in the texts
- Kick and make/remove admin on the family page are kit forms with the panel confirm (no jQuery or Swal in the view); the lists draw their user and family cells from the kit
- The family users screen no longer uses the agencies trait: no device accounts, reels, targets or user form of another feature; it is the list of members and a page of one member (the other features add their tabs); the page no longer writes the user
- The three legacy create migrations are guarded with Schema::hasTable

## [1.1.61] - 2026-10-30
- Panel preview removed: tests follow it (no is_preview fixtures, no preview-surface tests)

## [1.1.60] - 2026-10-30
- The nickname (a copy of the name) is gone from the panel screens and searches; the gender is read from the user, not the profile row; no other change.
- Panel accounts have no username: the tests sign in and post an e-mail

## [1.1.59] - 2026-10-30
- The user-status gate (edit-user-status) is declared by this module, not the base; no behaviour change.

## [1.1.58] - 2026-10-29
- Clean-up: single-feature helpers and statistics sections moved in from the base, neutral language keys and comments; no behaviour change.

## [1.1.57] - 2026-10-29
- Language keys usd/withdrawal owned by the module; neutral comments and wording; no behaviour change.

## [1.1.56] - 2026-10-29
- Clean-up: wording, helpers and wire keys the base owned, moved into the features

## [1.1.55] - 2026-10-28
- Laravel 13: the User/Room scope withoutAppends is now withoutProfileAppends (Eloquent Model gained its own withoutAppends); no behaviour change

## [1.1.54] - 2026-10-28
- Clean-up: the users.family_id index is created by this feature (the base no longer carries a migration history to wait for)

## [1.1.53] - 2026-10-28
- Clean-up: the base lists no reward type or retired gate of its own (registered here), generic panel class names, tests moved in

## [1.1.52] - 2026-10-28
- Clean-up: feature texts moved out of the base language files, small provider registrations

## [1.1.51] - 2026-10-27
- Clean-up: schema baseline, replays, converge migrations, install fixes

## [1.1.50] - 2026-10-27
- Clean-up: dead code, files, dependencies and tables follow the features

## [1.1.49] - 2026-10-27
- Clean-up: lang, scheduled commands, supervisor files, test names and base-only wording follow the features

## [1.1.48] - 2026-10-27
- Clean-up: feature code and words that lived in the base moved to the features; lang, docs and fixtures follow

## [1.1.47] - 2026-10-27
- Clean-up: lang groups, users columns, portal vocabulary and config seams moved into the features

## [1.1.46] - 2026-10-27
- Clean-up: public files, lang keys and helpers of the feature moved here from the base (no behaviour change).

## [1.1.45] - 2026-10-27
- Clean-up: feature calls, slots and moved classes (no behaviour change).

## [1.1.44] - 2026-10-27
- Names the classes at their new homes (ports moved from the base into their owner features); declares the features it now reads in requires (no behaviour change).
- Clean-up: rooms card, hidden columns, membership rows, room card and ware reads registered by their features
- Clean-up: public calls and slots in place of base-owned user-hub code (badge.grant, balance column and card, events winner card, no-family filter, level image)
- Clean-up of the user page: macros, statistics, rooms tab and list slots moved to their features; call sites and tests follow
- Registers the family relation for the user screens.
- Clean-up: ports, helpers and exceptions that only this feature used moved here from the base (namespaces and references updated).
- The family parts of the user answers register as screen extras under their own keys (family_id, family_data, family_price), not as base-named payload keys.

## [1.1.37] - 2026-10-27
- The level card, the level-up message, the target message, the VIP grant message, the room-boom prize step and the UserCommon forwarders moved to their owners (no behaviour change)

## [1.1.36] - 2026-10-27
- The configs saver the family settings post to is admin/update-configs (slot config.writable_key); the my-store load in the section test.

## [1.1.35] - 2026-10-27
- The VIP card is asked as FeatureCalls vip.card (no behaviour change)

## [1.1.34] - 2026-10-27
- VIP card questions via MembershipCard; DayCount/PackDuration/VipDuration split; messages of this feature moved out of the base CustomNotification (no behaviour change)

## [1.1.33] - 2026-10-27
- family-users registers its path with the account-deletion guard (user_account.path) instead of the base listing it.

## [1.1.32] - 2026-10-27
- The Hindi, Indonesian, Turkish and Urdu language files and texts were removed; the base ships Arabic and English only.

## [1.1.31] - 2026-10-27
- Its users columns now live in its own Database/users-columns.json.

## [1.1.30] - 2026-10-27
- Users balances renamed with no alias: users.di is users.coin_balance, users.coins is users.diamond_balance.

## [1.1.29] - 2026-10-27
- Registers the price key the shared group-chat settings saver may write.

## [1.1.28] - 2026-10-27
- Registers its upload folder for the media commands.

## [1.1.27] - 2026-10-27
- Reads the wallet's classes from their new home (Wallet module) and keeps its tests in its own Tests folder: same code, new namespaces.

## [1.1.26] - 2026-10-27
- Merge of parallel releases of this feature; the notes below are kept as written.

## [1.1.25] - 2026-10-27
- The same-device window script opens the kit's modal (window.adminModal).

## [1.1.24] - 2026-10-27
- The family level-up message is this feature's own job (SendFamilyLevelUpNotification); the base job and NotificationType no longer have a family case. Its test moved here.
- References follow the moved charging classes to their new namespaces; no behaviour change.

## [1.1.23] - 2026-10-26
- Settings and profile screens are kit components: form section, profile header, tabs, tables with row menus and pagination; no style block, inline style or box left.

## [1.1.22] - 2026-10-27
- The public number of a user is uid (users.uuid renamed by the rollout migration 2026_10_28_000000); names, keys and texts that said uuid follow; no other change.

## [1.1.21] - 2026-10-26
- Its own texts (Arabic and English) now live in this feature's lang files instead of the base's.

## [1.1.20] - 2026-10-27
- Merge of two parallel releases (the move of base files into this feature and a second change); the notes below are kept as written.

## [1.1.19] - 2026-10-27
- Merge of two parallel releases (the move of base files into this feature and a second change); the notes below are kept as written.

## [1.1.18] - 2026-10-26
- The gender, date of birth and personal fields are read from the personal data add-on (user payload parts), not from the profile columns by name; the profile keeps the picture and the bio.
- Merge of two parallel releases (the move of base files into this feature and a second change); the notes below are kept as written.

## [1.1.17] - 2026-10-26
- More readers of the user's picture (nullsafe chains) ask the avatar place (App\Support\Avatar::of).

## [1.1.16] - 2026-10-25
- Reads the coin-log, exchange-log and coin-report classes from the wallet (moved in from the base, same code).
- A typed push test no longer asks whether a notification type is mandatory: no type is hidden or mandatory any more (the base's notification types); no code change.
- The picture of a user is asked of the avatar place (App\Support\Avatar::of) instead of reading the profile row; same picture when the profile feature is installed.

## [1.1.15] - 2026-10-25
- Its users list no longer draws the achievements column itself: the achievements feature adds it through UserGridColumns when installed.

## [1.1.14] - 2026-10-26
- The texts only this feature uses live in its own language files (moved from the base language files, wording unchanged).

## [1.1.13] - 2026-10-26
- The official message form draws this feature's own audiences in the places the base leaves (moved from the base form as they were).
- Its tests moved into the module (Modules/Family/Tests) from the base's tests/ folder; same tests, no code change.

## [1.1.11] - 2026-10-25
- Its user-grid family box is filled into the place PanelSlots 'users.filter', its dropdown (FamilyFilterOptions) is its own, and its profile rooms are a UserPayload extension instead of a feature call the base asked.

## [1.1.10] - 2026-10-24
- Translation keys only this feature uses moved here from the base's resources/lang/<code>.json; same texts.

## [1.1.9] - 2026-10-23
- Its replay wrappers load the replay helper from database/migrations/support/ by path (it ships with the migrations; a migration names no app code).

## [1.1.8] - 2026-10-23
- The translation keys only this feature's code uses moved from the base's resources/lang/<code>.json into this module's Resources/lang/<code>.json (same texts, every language): the translator reads them while the feature is enabled, and a base installed alone carries none of them.

## [1.1.7] - 2026-10-23
- Replays, on this feature's tables only, the base migrations of after its first create that touched those tables on a build with every module on (index fixes, user id widenings, double-to-decimal/bigint conversions, dead schema drops): a feature installed later on a base installed alone gets the same schema. A no-op on every server that already had the feature and on a build with every module on.

## [1.1.6] - 2026-10-23
- New migration `2026_10_23_100000` adds the families page's index `family_user (family_id, status, user_type)` when it is missing: the rooms feature used to add it, so a families feature installed after the rooms had none. A no-op where it is there.

## [1.1.5] - 2026-10-23
- Requires `wallet@^1`: the coin ledger (`user_coin_logs`, the company wallets, the credit/debit services) is the wallet feature's (the wallet is not the base); a base installed alone has no ledger.
- The permission `kick-family-switch-users` is declared by this feature (`panel_permissions`) instead of being seeded by the base.

## [1.1.4] - 2026-10-22
- The weekly family ranking is always Sunday to Saturday (it does not follow the process-wide week setting).

## [1.1.3] - 2026-10-22
- The family users list shows only the user id in the id column (the second «special id» line was dropped).

## [1.1.2] - 2026-10-22
- The family users screen no longer shows the base «Actions» box (charge stop, gifts and similar switches: each switch now lives with its own feature), and its balance boxes show the title above the number again (the two values were passed in the wrong order).

## [1.1.1] - 2026-10-21
- The member card counts the user's live frames, entrances and bubbles through the bag's `inventory.pack_query` call (the base's `User` no longer has `frames_count` / `intros_count` / `bubble_count`). Behaviour is unchanged.
- Reads the items catalogue through the `\App\Contracts\WareCatalog` port (typed questions) instead of naming the bag's classes: nothing outside the bag names `Ware`, its repository or its pickers any more. Behaviour is unchanged.
- The module names no rooms class at all: the `Room::family` relation is no longer registered, and the room card in the enter-room answer (`family.room_card`) finds the family by the room owner's `uid` (same answer; one query for the one room being entered).
- The module no longer names another feature: the voice-rooms `Room::family` relation is added only when that feature is installed and on; the panel screens read the agencies' `targets` / `liveTime` and the special-id relation through `KnownRelations` (the Targets tab and column simply do not appear without them); the top supporters on the Targets tab come from the `gifts.family_supporters` call (empty without the gifts feature).
- Removed as dead: `FamilyLevelRepository`, two unused `FamilyUserRepository` methods, `ShortFamilyUserResource::handelStatics`, the private `updateUsersFamily`, the `Family::levelMax` relation and the rank accessors, commented-out code and every unused `use`.
- New migration `2026_10_21_090000_drop_the_dead_family_columns` drops 15 columns nobody read or wrote (`families`: is_success, speakswitch, update_user_id, suctime, start_time, hot, today_rank, week_rank, month_rank; `family_user`: type, ope_user_id, ope_time, closeswitch; `family_levels`: type, sort). Their values are copied first into `<table>_dead_columns_backup_20261021`; `down()` restores them.
- Fix: the family levels are no longer kept in a `static` inside the worker (they stayed stale after a level was edited).

## [1.0.1] - 2026-10-21
- Names the classes it uses by their new place (the agencies, inventory and rooms classes moved out of `app/`; the old names still resolve through an alias, but a type-hint, a `use` or a `::class` is read as written). Behaviour is unchanged.

## [1.0.0] - 2026-10-20
First version as a module: the families were spread over `app/` and `routes/` before.
- Everything moved into `Modules/Family` (models, repositories, service, API and panel controllers, resources, jobs, observers, exports, views, factories, migrations, routes), with `feature.json` (slug `families`, switch `families`) and the panel menu, permissions and screens declared there; the feature's own migrations record the existing panel rows and seed the switch row (closed on a fresh install).
- The base reaches it only through ports: user payload keys (`family_my_data`, `family_profile`, `family_user_v1`, `family_user_v2`), `FeatureCalls` (`family.filter_options`, `family.gifts_received`, `family.owners`, `family.room_card`, `family.profile_rooms`, `family.card`), the relations the provider registers on `User` and `Room` (read through `KnownRelations`), the user-row buttons and the official-message audiences. Without the module the keys are left out and the calls answer their defaults.
- Gifts tell the families through `family.gifts_received` (the job, `UpdateFamilyLevelJob`, kept its old name as a class alias for queued jobs). The family-owner milestone goes through `milestones.grant` / `milestones.revoke`; the family rooms through `RoomDirectory::ownersRooms`.
- `GET search/users4` moved into the module. Removed as dead: `POST families/top-ranking`, `FamilyUserResource`, the two dev seeders, `GiftLogController::updateFamilyLevelForSender` and `addFamilyCoins`, `UserService::kickFamily`, `UserController::kickFamily`, `UserHandling::checkIfUserOwnerOfFamily`.
- Behaviour with the module installed is unchanged, except: the "kick from family" button on the hosts screen now comes before the "kick from agency" one.
