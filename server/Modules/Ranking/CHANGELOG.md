# Changelog

## [1.8.0] - 2026-11-29
- New panel page Ranking > Ranking board (`ranking-board`, permission `ranking.board.view`, read only): the app's boards (wealth, charm, games, lucky, and agencies where that feature serves them) for the hour, day, week and month, 10, 30 or 50 rows. The rows come from `RankingService::panelBoard`, the same top-N read, hydration and row building the API answers with (the two now share one `boardTopN`), so the figures are the app's; the panel shows every total (`RankingVisibility::seesEverything()`), the public number of the person (not users.id), the levels and VIP, the first three medals, the total in full and short, and the gap to the row above. Existing servers get the menu row and the permission with `feature:upgrade ranking --apply` (the permission is given to no existing role; an administrator holds all). No change in what the API answers. The ranking page also declares a third look, `naddy` (slots.theme_looks, point `ranking.board`, names `ranking::looks.board_naddy` in Arabic and English), for the Naddy Star theme; the default stays `classic`

## [1.7.2] - 2026-11-27
- The background behind the podium is a picture again (webp or png, at most 256 KB, as before 1.7.0): a video is refused like any other file of a kind the board does not take (owner decision: no video in the ranking). The base no longer reads an mp4 as an icon. An mp4 already uploaded as a board background is not deleted by this release: the app draws the bundled stage for a link it cannot show as a picture, and the panel's reset brings the default back. No change in what the ranking answers

## [1.7.1] - 2026-11-26
- The week is Sunday to Saturday, fixed, and no code reads the retired `week_start` / `week_end` settings any more (the fallback to Monday when the setting was removed is gone; the settings seeder is gone with it, and so is its entry in `slots.data`). The week that is open when this ships keeps its bounds and the days after it up to the first Sunday are one short week of their own (`RankingScoreService::weekWindowAt`). New one-off `ranking:freeze-legacy-week` (dry run unless `--apply`): records the open week and, as the last step of the same transaction, the mark `week_freeze_done_at.ranking` the retiring of the settings waits for. The market listing says the week is fixed, in the 12 languages. The one-off refuses (and writes nothing) while the weekly prize of the week before the open one is unpaid, asking the prize feature through the new port `WeeklyPrizeLedgers` (`--prize-checked` says it had nothing to pay). No other change in what the ranking answers

## [1.7.0] - 2026-11-26
- The background behind the podium of each board can be an MP4 video as well as a picture (`ranking.background.<board>`: webp, png or mp4; the video is at most 1228 KB, 240 to 1920 pixels on each side, H.264 `isom` family; a picture stays at 256 KB). The base reads the file's own bytes, never its name or the claimed type: the box structure must tile the whole file (nothing hidden after it) and the video track must state its size. The panel page shows an uploaded video and says the limits. The app plays it in a loop without sound and keeps the picture until it has loaded. No change in what the ranking answers

## [1.6.4] - 2026-11-26
- The name of the permission `ranking.frames.manage` now has its text in the feature's `en.json` and `ar.json` (the role screen shows the Arabic text of the key). No change in what the ranking answers

## [1.6.3] - 2026-11-26
- Docs only: the market listing says the week follows the panel setting until #1314 lands (then: from Sunday), and that the agencies tab comes from the agencies feature (no couples tab); it adds the podium frames and the prize cup, in all 12 languages. `FEATURE.md` is checked against the code: the boards, the 2 API and 3 admin routes, the frames screen and its permission, the slots the feature declares, the four FeatureCalls, and the new `## للمطورين` section. No change in what the ranking answers

## [1.6.2] - 2026-11-24
- The couples (CP) board is no part of the ranking (owner decision: the couples have their event): its mentions are gone from the feature's description, its market listing, its notes and a comment; a tab a feature registers is still shown. No change in what the ranking answers

## [1.6.1] - 2026-11-24
- The lucky and agency boards can be paid a ranking prize: `RankingRepository::rewardBoard` answers for them (it answered only wealth, charm and games), so the ranking prizes feature serves a lucky board and the agency's feature can serve its own. The prize button of the ranking page is an icon the panel can swap (slots.app_icons, `ranking.header.prizes`, a one-colour picture); the three texts of its sheet have their Arabic lines. No change in what the ranking answers

## [1.6.0] - 2026-11-24
- The three frames of the podium are pictures the admin can swap from the panel (slots.app_icons): twelve keys, `ranking.frame.<wealth|charm|games|lucky>.<first|second|third>`, each a webp or png with the ratio of the frame that ships with the app (750:400 for the first place, 450:400 for the second and third; width inside a stated range, at most 192 KB), shown in one row per board. The app is told the uploaded ones only (`app_icons` of the settings answer) and draws its bundled frame for the rest; the ranking's own answer does not change. The panel's default picture of each place is the bundled frame. The frames have their own page, Ranking > Podium frames (one row for each board, three slots; permission `ranking.frames.manage`), and are not listed in Settings > App icons. Each board also has one background behind the podium (`ranking.background.<board>`, a portrait picture 6:13, 540 to 1290 pixels wide, at most 256 KB; the same in every period); the bundled stage is the default

## [1.5.2] - 2026-11-20
- FEATURE.md no longer says the feature fires `AchievementGranted` (it does not; the custom medals are gone).

## [1.5.1] - 2026-11-17
- The cards of the board no longer read the VIP level row (OVip) for each user: the plate comes from the store call and nothing on the board reads it. No change in what the board answers

## [1.5.0] - 2026-11-17
- The VIP plate of a row (the rows, the requester's own card, and the empty places) is the icon the user wears, the same picture the identity row draws, with the shape of its picture: `vip_level_img` and a new `vip_aspect` (width / height, null when it cannot be read; '' and null for who wears none). They come from the store's `mall.vip_icons_media` for the ids of the page in one call (50 ids at most per call), so a page costs the same reads for one row and for ten. Before, `vip_level_img` was the picture of the VIP level and the app could not know its shape. A server without the store answers '' and null

## [1.4.1] - 2026-11-14
- Tests only: a lucky send (to someone or to yourself) is on the wealth, charm and lucky boards as the producers report it (the ScoreHistory port), the live side of a finished round feeds the same numbers, and the page reads the users of its rows in one batch. No behaviour change in this feature

## [1.4.0] - 2026-11-12
- The trophy button of the home header is an icon the admin can swap from the panel (slots.app_icons, key `ranking.header.ranking`, a one-colour picture the app paints in the colour of the header; the default is the trophy the app already draws). The two other home blocks of the ranking (the wealth and charm cards, the stars strip) draw no picture of their own, so they declare none

## [1.3.7] - 2026-11-12
- The ranking page is a look of the themes (slots.theme_looks, point `ranking.board`): `classic` (the first design, the default of an install) and `unified` (one design for every board). Names are `ranking::looks.*` lines in Arabic and English; the three "will update" messages the classic page shows get their Arabic lines back (same words the CP and VoiceRooms modules carry). No behaviour change on the API

## [1.3.6] - 2026-11-12
- Texts only: the Arabic line of "The hourly leaderboard will update shortly!" is kept (the agency ranking tab still reads that key and its only translation was here). No behaviour change

## [1.3.5] - 2026-11-12
- Texts only: the Arabic wording of "Hourly", "Monthly", "Top 1", "To pass above" and "My total" for the unified ranking page, and two new keys ("No one else yet", "Names will appear here as soon as the competition starts."); the four per-period update messages are replaced by the one new message. No behaviour change

## [1.3.4] - 2026-11-10
- Fixes: POST ranking with a class or type nobody defined answers 422 (it was wrapped as a 200 success with an empty body); a board with rows no longer fails with 407 where the levels feature is not installed (the level image of the own card is left blank). New tests for both routes

## [1.3.3] - 2026-11-10
- Dead payload: GET ranking/top_user_ranking no longer carries `top_cp` (the app reads sender, receiver and top_gamer only; the couples call it cost is no longer made for it). New test of both routes (token, envelope, 422, the keys of the home pictures)

## [1.3.2] - 2026-11-10
- Texts only: the keys that several features carried with the same text (and the same spelling mistakes) are defined once, right, in the base (resources/lang); this feature drops its copy of img1. The panel and the API read the same texts from the base. No behaviour change

## [1.3.1] - 2026-11-08
- Arabic texts: `Coin` and `Coins` are no longer defined here; the wallet owns the two shared keys (the term is «كوينز»). No screen of the app reads them from this feature; no behaviour change.

## [1.3.0] - 2026-11-06
- The ranking knows no room (owner 2026-11-06): the room board and the one-room board (`POST ranking/room`, `POST ranking/one-room`), the room section of the scores and the backfill, the room star of the home strip, the room texts and the room words of the listing are gone. The boards are wealth, charm, lucky, games, agency. Texts: Wealth is «الثراء» and the ids read as in the other features.

## [1.2.36] - 2026-11-06
- Arabic texts: Diamond is «الماسات», the one value the product uses for this key in every feature; no behaviour change.

## [1.2.35] - 2026-11-05
- The app side: a figure on a podium place is followed by the mark of its board in both skins; the standing label is measured after its figure (the kit's label, "To pass above" is no longer cut); the period pills take the kit's accent role. No server behaviour change.

## [1.2.34] - 2026-11-04
- The app side of the home page: the stars carousel writes its four titles in the dark ink over its fixed pictures in both looks (in the dark look they were in the page's light ink, 1.4 to 2.6:1 on the pictures), and the captions of the two ranking cards sit on a plate of the scrim colour (white straight on the blue and purple pictures was 3.1 to 4:1 around the letters). No server behaviour change.

## [1.2.33] - 2026-11-04
- Arabic texts: the wealth board and its star say «تصنيفات الثراء» and «ثراء ستار» (the product's one term for Wealth is «ثراء», as the board's own tab already said); no behaviour change.

## [1.2.32] - 2026-11-04
- Arabic texts: Diamond is «ماس» and the three "no leading users" lines say «لا يوجد مستخدمون متصدرون», the one wording the product uses (the one-term table of 2026-11-04); no behaviour change.

## [1.2.31] - 2026-11-03
- Code only: the class names, calls and feature names that pointed at the inventory feature now point at mall, where the bag was merged (renamed, same behaviour)

## [1.2.30] - 2026-10-31
- Re-signed under the rotated key; no behaviour change.

## [1.2.29] - 2026-10-31
- The home top gamers come from FeatureCalls games.top_gamers (no class of the games feature named)

## [1.2.28] - 2026-10-31
- The board no longer fatals: the level images come from the levels feature (`levels.card`), the vip, country and medals decorations are read only when the install has them (UserRelations), the ports tests follow FeatureCalls, the agency tests need the agencies feature

## [1.2.27] - 2026-10-31
- Close wave: the feature owns its app texts (Resources/i18n/app/ar.json), feature name and description in ar/en, the backfill schedule declared in slots.schedules

## [1.2.26] - 2026-10-29
- Base clean-up round 9: animation formats moved to animated_media, guarded-key registry renamed, ledger settlement slots moved to wallet, dead base code removed

## [1.2.25] - 2026-10-28
- Base-clean: feature texts moved out of the base language files, small provider registrations

## [1.2.24] - 2026-10-27
- Base-clean round 5: schema baseline, replays, converge migrations, install fixes

## [1.2.23] - 2026-10-27
- Base-clean round 3: lang, scheduled commands, supervisor files, test names and base-only wording follow the features

## [1.2.22] - 2026-10-27
- Base-clean final pass: feature code and words that lived in the base moved to the features; lang, docs and fixtures follow

## [1.2.21] - 2026-10-27
- Base-clean integration: lang groups, users columns, portal vocabulary and config seams moved into the features

## [1.2.20] - 2026-10-27
- Base clean final: public files, lang keys and helpers of the feature moved here from the base (no behaviour change).

## [1.2.19] - 2026-10-27
- Base clean final merge: the feature calls, slots and moved classes of the base clean-up waves (no behaviour change).

## [1.2.18] - 2026-10-27
- Names the classes at their new homes (ports moved from the base into their owner features); declares the features it now reads in requires (no behaviour change).
- Base clean-up (group B): the ports, events and resources of this feature that sat in the base now live here, and the features that read them take their inert stand-ins from this feature's Ports::fallbacks(); no behaviour change.

## [1.2.16] - 2026-10-27
- The VIP card is asked as FeatureCalls vip.card (no behaviour change)

## [1.2.15] - 2026-10-27
- VIP card questions via MembershipCard; DayCount/PackDuration/VipDuration split; messages of this feature moved out of the base CustomNotification (no behaviour change)

## [1.2.14] - 2026-10-27
- The Hindi, Indonesian, Turkish and Urdu language files and texts were removed; the base ships Arabic and English only.

## [1.2.13] - 2026-10-27
- Its words (lang keys) moved here from the base language files.

## [1.2.12] - 2026-10-30
- receiver_level and receiver_level_img replace the misspelt reciver_ keys in the ranking boards.

Every released version of this module, newest first. The date is the day the version was released; the notes are what a buyer reads.

## [1.2.11] - 2026-10-26
- The API replies carry uid and id only (public_id / base_id are gone); the draw of the UID belongs to the UID add-on.

## [1.2.10] - 2026-10-26
- The API replies no longer carry public_id / base_id: a person's number is uid (the UID add-on's) and id; the draw of the UID moved to the UID add-on.

## [1.2.9] - 2026-10-27
- The public number of a user is uid (users.uuid renamed by the rollout migration 2026_10_28_000000); names, keys and texts that said uuid follow; no other change.

## [1.2.8] - 2026-10-26
- Its own texts (Arabic and English) now live in this feature's lang files instead of the base's.

## [1.2.7] - 2026-10-26
- The picture of a user is asked of the avatar place (App\Support\Avatar::of) instead of reading the profile row; same picture when the profile feature is installed.

## [1.2.6] - 2026-10-26
- The texts only this feature uses live in its own language files (moved from the base language files, wording unchanged).

## [1.2.5] - 2026-10-25
- Two of its tests no longer name the medals' classes: they reach the medals through the place the ranking asks (UserPayload user_achievement_levels) and the medals' table; same checks.

## [1.2.4] - 2026-10-25
- Its tests moved into the module (Modules/Ranking/Tests) from the base's tests/ folder; same tests, no code change.

## [1.2.3] - 2026-10-25
- The home top-couples strip asks couples.top_today (FeatureCalls) instead of the base's TopCoupleBoard contract, which left the base; same behaviour.

## [1.2.2] - 2026-10-23
- The translation keys only this feature's code uses moved from the base's resources/lang/<code>.json into this module's Resources/lang/<code>.json (same texts, every language): the translator reads them while the feature is enabled, and a base installed alone carries none of them.

## [1.2.1] - 2026-10-23
- The week of the weekly boards (`week_start` sunday, `week_end` saturday) is planted by this feature (`RankingSettingsDefaultsSeeder`, `slots.data.seeders`, insert-if-missing) instead of the base's `OperatingSettingsDefaultsSeeder` (owner decision 2026-10-23: the week is not the base's; the base falls back to its own default when no feature set it).

## [1.2.0] - 2026-10-21
- Files of this module were changed by another feature's clean-r3 patch (a dashboard card, a port rename); re-signed. Behaviour is unchanged.
- Reads the items catalogue through the `\App\Contracts\WareCatalog` port (typed questions) instead of naming the bag's classes: nothing outside the bag names `Ware`, its repository or its pickers any more. Behaviour is unchanged.
- Stands on its own: it reads no table and names no class of another feature. The points of a board are asked of the features that produce them (gifts, the lucky box, games) through a history port when a board is rebuilt, so a server without one of them simply has an empty section and nothing fails. Who may see an agency's scores is asked of the agencies feature.
- The games board is rebuilt like every other board (the live bucket's own window, a watermark and a gap tail), not by a separate pass.
- Removed what nothing used: the old `gift_rankings` table (its rows, if any, are copied first to `gift_rankings_backup_20261021`) and its model, a response resource nobody drew, and a cache-clearing hook for keys nothing wrote. The games and agencies response resources moved to the features that draw them.


## [1.1.1] - 2026-10-21
- Names the classes it uses by their new place (the agencies, inventory and rooms classes moved out of `app/`; the old names still resolve through an alias, but a type-hint, a `use` or a `::class` is read as written). Behaviour is unchanged.

## [1.1.0] - 2026-10-20
- A prize can no longer be paid twice: the win row is claimed inside the payout transaction and is unique per winner, reward, type and day. The medal guard now runs on every save path.
