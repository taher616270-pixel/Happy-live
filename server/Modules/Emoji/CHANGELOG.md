# Changelog: emoji

## [1.1.38] - 2026-11-21
- The word ID is not translated in the Arabic text (owner rule 11-08): the texts that said "معرّف" now say ID. The shared keys `Room ID` and `room_id` keep their old text until all modules change together.

## [1.1.37] - 2026-11-13
- `ClearTheUntouchedSeedEmojis` is no longer an upgrade task (owner decision 2026-11-13: the default emojis of a Meow Live server stay, all 629 of them). The class stays for a test server that wants the clean-up by hand; no install or upgrade runs it.

## [1.1.36] - 2026-11-11
- The animation-type select of the emoji form comes from AnimatedMedia::formOptions() instead of a list of its own. Same options and stored values.

## [1.1.35] - 2026-11-11
- The two app texts of the emoji panel (Emojis, Most Used) are in its own Arabic file; no code change

## [1.1.34] - 2026-11-10
- The migration that creates the two seed-backup tables uses CREATE TABLE IF NOT EXISTS (the install guard refused the unguarded raw create); the existing hasTable guards stay

## [1.1.33] - 2026-11-10
- The dead EmojiRepository::all() and findById() are removed (nothing reads them: the app list is index(); grep over Modules, app and tests finds no caller); EmojiCachePerfTest proves the cached list through index() and that the two methods are gone

## [1.1.32] - 2026-11-10
- Tests only: EmojiCachePerfTest (moved in from the gifts tests, where it ran on sqlite only and so was skipped on MySQL) proves the emoji list is cached under the emojis tag: the second call reads no table, a flush of the tag reads it again

## [1.1.31] - 2026-11-10
- The contract gap uploads is closed: slots.data.upload_scopes declares emoji_media (the panel emoji file). No behaviour change

## [1.1.30] - 2026-11-10
- Tests only: api/v2/emojis and api/v2/emojis/categories (the two routes the app dials) are answered over HTTP in EmojiAppApiTest

## [1.1.29] - 2026-11-10
- The v1 emoji routes are removed (GET api/emojis, api/emojis/categories, api/emojis/v2, api/emojis/{id}): the app asks for api/v2/emojis and api/v2/emojis/categories only, and nothing else on the server used them; the send-to-the-stream branch of api/emojis/{id} goes with them; the module no longer requires room_data (nothing reads it)

## [1.1.28] - 2026-11-10
- The seed cleanup task takes the seed folder as an optional argument, so a test can prove the default category is kept even when it equals a seed row

## [1.1.27] - 2026-11-10
- The emojis are not seeded any more except one default category and two examples with their pictures inside the feature; an upgrade task (ClearTheUntouchedSeedEmojis) takes away, after a copy to f_emoji__*_seed_backup, the rows of the old 631-emoji seed that an admin never touched (and the seeded categories left empty)

## [1.1.26] - 2026-11-10
- The emoji views are registered (the category add and edit pages died with No hint path defined for [emoji])

## [1.1.25] - 2026-11-10
- Shared keys: the text 'pid' leaves ar.json and en.json; the module takes it from the base, which defines it once (and spells the hamza right)

## [1.1.24] - 2026-11-10
- The Arabic description of the feature is in plain standard Arabic (no dialect verbs)

## [1.1.23] - 2026-11-10
- Spelling: «الأب» (the hamza) in the Arabic of `pid`

## [1.1.22] - 2026-10-31
- The app screens carry their Arabic here (i18n/app/ar.json) and use the UI kit; no raw texts left in the app.

## [1.1.21] - 2026-10-31
- Name and description texts (en, ar).

## [1.1.20] - 2026-10-30
- Panel preview removed: tests follow it (no is_preview fixtures, no preview-surface tests)

## [1.1.19] - 2026-10-30
- Panel accounts have no username: the tests sign in and post an e-mail

## [1.1.18] - 2026-10-29
- Base clean-up round 9: animation formats moved to animated_media, guarded-key registry renamed, ledger settlement slots moved to wallet, dead base code removed

## [1.1.17] - 2026-10-28
- Base-clean: feature texts moved out of the base language files, small provider registrations

## [1.1.16] - 2026-10-27
- Base-clean round 5: schema baseline, replays, converge migrations, install fixes

## [1.1.15] - 2026-10-27
- Base-clean round 3: lang, scheduled commands, supervisor files, test names and base-only wording follow the features

## [1.1.14] - 2026-10-27
- Base-clean final pass: feature code and words that lived in the base moved to the features; lang, docs and fixtures follow

## [1.1.13] - 2026-10-27
- Base clean final: public files, lang keys and helpers of the feature moved here from the base (no behaviour change).

## [1.1.12] - 2026-10-27
- The base installs no longer carry this feature: its config (queue, log, disk, gateway keys, sidebar entries), its migrations and its language texts moved in from the base (same migration names and bytes, texts copied as they were).

## [1.1.11] - 2026-10-27
- Calls the in-room data channel through the new room_data feature (Modules/RoomData) instead of the base's Common::sendToStream*; requires room_data.

## [1.1.10] - 2026-10-27
- The Hindi, Indonesian, Turkish and Urdu language files and texts were removed; the base ships Arabic and English only.

## [1.1.9] - 2026-10-27
- Its words (lang keys) moved here from the base language files.

## [1.1.8] - 2026-10-27
- Registers its category reorder in SortableModels and its app-check flag cache_update.emoji itself; the animated-webp media context is a generic name (CONTEXT_ANIMATED_WEBP).

## [1.1.7] - 2026-10-26
- Its own texts (Arabic and English) now live in this feature's lang files instead of the base's.

## [1.1.6] - 2026-10-26
- Re-signed after the base batches were merged together (the moved views, tests and places of this release); no behaviour change of its own.

## [1.1.5] - 2026-10-25
- Its tests moved into the module (Modules/Emoji/Tests) from the base's tests/ folder; same tests, no code change.

## [1.1.4] - 2026-10-23
- Its replay wrappers load the replay helper from database/migrations/support/ by path (it ships with the migrations; a migration names no app code).
- The emoji catalogue (`cats.json`, `emojis.json`) moved here from the base's CatalogSeeder: `EmojiCatalogSeeder`, declared in `slots.data.seeders`. `EmojiCategorySeeder` moved here from the base's database/seeders.

## [1.1.3] - 2026-10-23
- The translation keys only this feature's code uses moved from the base's resources/lang/<code>.json into this module's Resources/lang/<code>.json (same texts, every language): the translator reads them while the feature is enabled, and a base installed alone carries none of them.

## [1.1.2] - 2026-10-21
- The emoji categories answer in the add-on's own `EmojiCategoryResource` (same keys: `id`, `title` in the request language or English, `type`); the controller no longer borrows the gifts' `GiftCategoryResource`.
- Behaviour is unchanged.

## [1.1.1] - 2026-10-21
- Round 2 gate: the changelog listed a 1.0.0 that was never signed or released (the first release is 1.1.0); its notes are kept below and the entry is gone. Behaviour is unchanged.
- First version as an add-on of `voice_rooms` (it was a module of the base before).
- The six migrations of `emojis` and `emoji_categories` moved into the module (same name, same bytes).
- The panel (two screens, the Emojis menu section, the permissions) is declared in `feature.json`; the base seeders, the portal screen registry and the core screens list no longer carry it. A migration records the rows a server already has.
- The API routes sit behind `appFeatureEnable:emoji`; the switch row opens on a server that already runs rooms.
- Behaviour with the add-on installed is unchanged.

## [1.1.0] - 2026-10-20
- App: `features/room_emoji`, an add-on of the room (seat overlay, bar button, tool, wire route, session hooks).
- Behaviour with the feature installed is unchanged.
