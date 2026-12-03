# Changelog: music

## [1.0.21] - 2026-12-01
- App: the song name in the player dialog is white (it sits on a dark picture that does not change with the look); it was black unless the panel body theme and its dark flag were both on, so a client with the defaults could not read it. No server change.

## [1.0.20] - 2026-11-21
- The word ID is not translated in the Arabic text (owner rule 11-08): the texts that said "معرّف" now say ID. The shared keys `Room ID` and `room_id` keep their old text until all modules change together.

## [1.0.19] - 2026-11-10
- Tests only: GET api/music/user and DELETE api/music/{id}/user are answered over HTTP in MusicUserRoutesTest (his own tracks only; another person track is never removed)

## [1.0.18] - 2026-11-10
- The app text Click to add music

## [1.0.17] - 2026-11-10
- The Arabic description of the feature is in plain standard Arabic (no dialect verbs)

## [1.0.16] - 2026-10-31
- The app screens carry their Arabic here (i18n/app/ar.json) and use the UI kit; no raw texts left in the app.

## [1.0.15] - 2026-10-31
- Name and description texts (en, ar); terminology: ID.

## [1.0.14] - 2026-10-30
- Panel accounts have no username: the tests sign in and post an e-mail

## [1.0.13] - 2026-10-28
- Base-clean: remaining feature texts moved out of the base language files

## [1.0.12] - 2026-10-28
- Base-clean: feature texts moved out of the base language files, small provider registrations

## [1.0.11] - 2026-10-27
- Base-clean round 5: schema baseline, replays, converge migrations, install fixes

## [1.0.10] - 2026-10-27
- Base-clean integration: lang groups, users columns, portal vocabulary and config seams moved into the features

## [1.0.9] - 2026-10-27
- The Hindi, Indonesian, Turkish and Urdu language files and texts were removed; the base ships Arabic and English only.

## [1.0.8] - 2026-10-26
- The feature's tests moved from tests/ into Modules/Music/Tests (file names and test names identical; only the namespace and paths changed).

## [1.0.7] - 2026-10-26
- The API replies carry uid and id only (public_id / base_id are gone); the draw of the UID belongs to the UID add-on.

## [1.0.6] - 2026-10-27
- The public number of a user is uid (users.uuid renamed by the rollout migration 2026_10_28_000000); names, keys and texts that said uuid follow; no other change.

## [1.0.5] - 2026-10-26
- Its own texts (Arabic and English) now live in this feature's lang files instead of the base's.

## [1.0.4] - 2026-10-25
- Its tests moved into the module (Modules/Music/Tests) from the base's tests/ folder; same tests, no code change.

## [1.0.3] - 2026-10-23
- Its replay wrappers load the replay helper from database/migrations/support/ by path (it ships with the migrations; a migration names no app code).

## [1.0.2] - 2026-10-23
- The translation keys only this feature's code uses moved from the base's resources/lang/<code>.json into this module's Resources/lang/<code>.json (same texts, every language): the translator reads them while the feature is enabled, and a base installed alone carries none of them.

## [1.0.1] - 2026-10-23
- Replays, on this feature's tables only, the base migrations of after its first create that touched those tables on a build with every module on (index fixes, user id widenings, double-to-decimal/bigint conversions, dead schema drops): a feature installed later on a base installed alone gets the same schema. A no-op on every server that already had the feature and on a build with every module on.

## [1.0.0] - 2026-10-20
First version as an add-on of `voice_rooms` (it was a module of the base before).
- The `music` table's four migrations and the moderation page's migration moved into the module (same name, same bytes).
- The panel (moderation screen, menu section, two permissions) is declared in `feature.json`; the base seeders no longer plant it. A migration records the rows a server already has.
- The API routes sit behind `appFeatureEnable:music`; the switch row opens on a server that already runs rooms.
- Behaviour with the add-on installed is unchanged.
