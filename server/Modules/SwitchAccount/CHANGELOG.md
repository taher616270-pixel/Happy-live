# Changelog

## [1.1.20] - 2026-11-29
- Arabic app texts: the Switch Account screen read English in an Arabic app because the feature shipped no Resources/i18n/app/ar.json. Added it (12 keys) and a test that every key the screen reads has Arabic.

## [1.1.19] - 2026-11-23
- Arabic: `e_name` reads `الاسم بالإنجليزية` (it read `الاسم الإلكتروني`, the electronic name). Added `lang/ar/feature.php` and `lang/en/feature.php` (`name`, `description`): the feature contract names them and they were missing.

## [1.1.18] - 2026-10-30
- Panel accounts have no username: the tests sign in and post an e-mail

## [1.1.17] - 2026-10-28
- Base-clean: feature texts moved out of the base language files, small provider registrations

## [1.1.16] - 2026-10-27
- Base-clean round 5: schema baseline, replays, converge migrations, install fixes

## [1.1.15] - 2026-10-27
- Base-clean integration: lang groups, users columns, portal vocabulary and config seams moved into the features

## [1.1.14] - 2026-10-27
- Base clean final merge: the feature calls, slots and moved classes of the base clean-up waves (no behaviour change).

## [1.1.13] - 2026-10-27
- Follows the base clean merge: class and namespace moves of the base ports, declared optional features, user-answer parts under their own keys (no behaviour change).

## [1.1.12] - 2026-10-27
- The VIP card is asked as FeatureCalls vip.card (no behaviour change)

## [1.1.11] - 2026-10-27
- VIP card questions via MembershipCard; DayCount/PackDuration/VipDuration split; messages of this feature moved out of the base CustomNotification (no behaviour change)

## [1.1.10] - 2026-10-30
- The feature's tests moved from tests/ into Modules/SwitchAccount/Tests (file names and test names identical; only the namespace and paths changed).

## [1.1.9] - 2026-10-27
- The Hindi, Indonesian, Turkish and Urdu language files and texts were removed; the base ships Arabic and English only.

Every released version of this module, newest first. The date is the day the version was released; the notes are what a buyer reads.

## [1.1.8] - 2026-10-26
- The admin screens, registrations and commands of this feature follow the panel kit and the nav_tab / observer / command moves (re-signed after the uid rename).

## [1.1.7] - 2026-10-27
- The public number of a user is uid (users.uuid renamed by the rollout migration 2026_10_28_000000); names, keys and texts that said uuid follow; no other change.

## [1.1.6] - 2026-10-26
- Its own texts (Arabic and English) now live in this feature's lang files instead of the base's.

## [1.1.5] - 2026-10-26
- The picture of a user is asked of the avatar place (App\Support\Avatar::of) instead of reading the profile row; same picture when the profile feature is installed.

## [1.1.4] - 2026-10-26
- Re-signed after the base batches were merged together (the moved views, tests and places of this release); no behaviour change of its own.

## [1.1.3] - 2026-10-26
- Its tests moved into the module (Modules/SwitchAccount/Tests) from the base's tests/ folder; same tests, no code change.

## [1.1.2] - 2026-10-25
- The other accounts of one phone are loaded with the columns the user grids' peers table asks for (UserPeerCells) instead of naming the number.

## [1.1.1] - 2026-10-23
- The translation keys only this feature's code uses moved from the base's resources/lang/<code>.json into this module's Resources/lang/<code>.json (same texts, every language): the translator reads them while the feature is enabled, and a base installed alone carries none of them.

## [1.1.0] - 2026-10-21
- Clean separation: the module reaches no other feature (the level badges are simply empty when the levels feature is not installed), and its dead code is gone: the unrouted add_account0, the unused imports and helper, the module-maker scaffold (webpack, package.json, composer.json, assets, seeder, config, empty folders) and the unused model factory.
- The never-used user_accounts.is_change column is dropped (its values are kept in user_accounts_is_change_backup_20261021).
- The two copies of the country and level-badge blocks in the account list are one.

## [1.0.0] - 2026-10-20
- First release as a module of its own: one person switches between linked accounts on a device; a session that was logged out or expired is refused.
