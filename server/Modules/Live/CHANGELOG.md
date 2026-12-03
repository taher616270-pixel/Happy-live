# Changelog: live

## [1.0.112] - 2026-12-01
- A panel switch for the broadcast page: "Show the live voice rooms on the broadcast page" (Settings > Third Party > the broadcast tab, section Live page), off by default so no server changes by itself. `GET live/streams/options` answers `show_voice_rooms` (false by itself while the voice rooms are closed); the app lists the voice rooms that are on beside the streams, on a card like a stream card, and a tap opens the room. The voice rooms page is not changed. The on-air gate test reads the shared on-air query where the gate lives.

## [1.0.111] - 2026-12-01
- The engine sends every event of a project to one url, the rooms' `/api/utd-stream-webhook`, and the broadcast only told its on-air listener of them by a direct call: the PK add-on (it listens to the broadcast's own event) never heard `pk_started` / `pk_ended`, so no battle was written or closed in `pk_battles`. The rooms' url now raises the broadcast's own event, so the on-air listener and the PK add-on hear it as they do on the broadcast's own url, once each

## [1.0.110] - 2026-11-30
- Tests only, nothing the server runs changed. The install/remove trial's empty-server clone no longer copies the "Live Broadcast" section row of the donor database (the first install then found a section nobody had recorded, and the second one, after the remove deleted the emptied section, planted and recorded it: 8 panel records, then 9). The gateway-secrets guard renders each gateway form with a real gateway row (`PaymentCoin`) as the real edit page does, so the Google Play form, which builds its packages link from the row, no longer throws and the forms after it are checked again.
## [1.0.109] - 2026-11-29
- The fifth review of the kick and ban: the host's ban is written in `f_live__stream_bans` BEFORE the engine is asked (a lift of the account or of the panel's ban that lands in the middle finds it and puts it back), and the row goes back as it was when the engine refuses it (`StreamBanLedger::restore`); the panel's lift of its bans runs under the pair's lock too. The broadcast's hook of the account's lift is registered after every provider has booted, so it runs after the rooms' hook of the same event (which sends the account-wide engine unban that clears every ban row of the identity, the broadcast's ones too): the ban the broadcast puts back was being erased by it. The order is this feature's to keep: `BanHooks` runs hooks in registration order and is the base's, which must not learn which feature re-sends what, so the broadcast registers last (`booted`) instead of the base ordering them. Tests only for the races (a lift between the engine's ban and its record, two kicks at once, a held lock, the engine refusing).
- The fourth review of the kick and ban: the host lifting his ban no longer sends the engine a lift and then the ban that still runs: with a ban of the panel or of the account still on that stream the engine is sent THAT ban in place of his (it keeps one ban for the pair and replaces it), so there is never a moment he is free; with nothing else holding him the engine lifts the pair. The engine refusing it answers 502 and nothing is changed (his ban is still his, he tries again), so there is no flag nobody reads. The engine's ban of a pair is written, lifted and recorded under one lock per (stream, user) (`StreamBanLedger::exclusive`): a lift that arrives while a ban is on its way waits, then answers 409 if it cannot get the pair. The table is the one of the first version again (no `resend` column, so no second migration to run). Tests: the lift sends no DELETE while another ban holds him, the refusal changes nothing, a lift and a ban never run together (the lock held while the engine is called), the list after the lift; four mutants killed
- The third review of the kick and ban: the host lifting his ban answers 502 when the engine refuses the ban of the panel or the account that still runs on that stream (the engine had forgotten the pair), the row is marked `resend` and the next sweep of that ban sends it again (before, it answered 200 and he could walk back in); the routes test lists `kick`, `bans` (GET) and `bans/{user_id}` (DELETE). Tests: that case through the real panel ban with the engine refusing the ban, a short kick after a 1440 minute kick leaves the list and the next reban on the long one; four mutants killed
- The second review of the kick and ban (G1-G3): the engine keeps one ban per (person, stream), so the broadcast now keeps who asked for it in `f_live__stream_bans` (host, panel, account). "Watching live streams" bans him per stream with its `room_name` and never account-wide (an account-wide engine ban also refused him his own stream); a kick is cut to 1440 minutes (as the rooms) and is never turned into a ban; a shorter kick or ban never goes over a longer one on the same (person, stream); lifting the panel's ban unbans only the streams the panel banned and puts the host's ban back, lifting the account ban puts back the host's and the panel's bans that still run, and the host lifting his ban puts back the panel's. `GET live/streams/{stream_id}/bans` (`[{user_id, name, expires_at}]`) for the host and an admin with `ban_users`, 403 for anybody else; nine Arabic app texts for the kick/ban screens. Tests: every case, and ten mutants of the three fixes killed
- Kick and ban in a broadcast. The host (and an admin of the stream with the power: `kick_from_room` for a kick, `ban_users` for a ban) puts a person out with `POST live/streams/{stream_id}/kick` (`user_id`, `type` kick|ban, `minutes`, 5 by default): a kick is out at once and not back for those minutes (the engine bans him from the stream for that many seconds), a ban is out at once and not back until it is lifted (the same engine ban with no duration; `DELETE live/streams/{stream_id}/bans/{user_id}` lifts it). The engine does the keeping out (a new token for that stream is refused); "remove participant" is no kick. VIP protection as in the rooms: privilege 9 refuses a kick (and a ban), 15 a ban, asked with `vip.privilege_has`; the owner cannot be kicked. The privileges 9 and 15 are registered by the voice rooms, so a server with the broadcast and no voice rooms has no 9 and 15 (nobody is protected there); not solved here. The panel's ban still puts out a VIP: it asks nobody
- The panel's bans in a broadcast, after the review: "watching live streams" now bans the person at the engine from every stream he watches, for the length of the ban, and lifting it lifts the engine ban (before, he was only removed and his token still got him back); a person is out of a stream by that engine ban, never by "remove participant"; the viewer row is kept until the engine confirms, so the sweep asks again after a failure (it was deleted first); a host's stream stays a running stream until the engine confirms its close (it leaves the on-air lists at once) and the sweep closes it again. Tests: every case through the real panel ban, the sweep after an engine failure, the duration in the body, a restriction of another kind that evicts nobody, a stream that is over that is not closed again, the kick/ban endpoints with the VIP, power and owner cases
## [1.0.108] - 2026-11-29
- A ban takes effect inside a broadcast, not only at the next entry (`StreamBanEnforcement`, the broadcast's own `BanHooks` over its own engine keys, never the rooms'): an account / device ban (`full_ban`, `full_ban_sweep`) kicks the user from the engine (`kickUser`) out of every stream he watches, takes him off `live_session_viewers`, closes the stream he hosts (engine close, then off air) and bans him at the broadcast's engine (lifted with the ban: `account_lifted`); the panel's "watching live streams" (`enter_streams`) kicks him from the streams he watches at once and answers a warning for a kick that could not be done now. "Starting a stream" (`open_stream`) leaves a running stream alone, like the rooms. `LiveStreamEngine::closeRoom` can hand back its outcome. Tests: the five cases through the real panel ban, built so the old code (no hooks) fails four of them
## [1.0.107] - 2026-11-27
- The broadcast's tab of the bottom bar (a look that gives it an icon of its own) can have its pictures swapped from the panel: `live.nav.live.active` and `live.nav.live.inactive` (Settings > App icons, webp or png, square, 64 KB); the camera the app ships is the default of both, and the bar keeps it while none is uploaded. No behaviour change otherwise

## [1.0.106] - 2026-11-27
- `GET live/streams/countries`: the countries that have a stream on air now, with how many (`[{country_id, streams}]`, the one with most first), for the home's "Global" list; one grouped query whatever the number of streams. A host with no country, a deleted host (soft delete: the list of streams does not show him either) and a stream that is not on air are not counted

## [1.0.105] - 2026-11-27
- The "go live" icon of the home header can be swapped from the panel (Settings > App icons: `live.home.start_live_broadcast`, webp or png, square, 64 KB); the camera the app ships is its default picture, and the header keeps its own camera while none is uploaded. No behaviour change otherwise

## [1.0.104] - 2026-11-24
- Tests only: a broadcast copied from rooms shares its id with its source live row (one entity) and never with a voice room, and a stream made after the copy starts above every room. Built the shape the gap prevents (a stream on a voice room's id) to show the rooms' webhook would reach it, so the gap is the guard; no code changed

## [1.0.103] - 2026-11-24
- `GET live/streams/followed` reads the ids `social.followed_of` answers (a list, the Profile feature's real answer) with `whereIn('owner_id', ids)`; the old `->select('users.id')` of a query answered 500 on the real graph. No ids, or no answer, is an empty page. Tests: a reader who follows hosts gets their streams through the real graph, a reader who follows nobody gets none, and the page's query count is flat with 30 follows

## [1.0.102] - 2026-11-24
- The home's slices of the on-air list: `GET live/streams/followed` (the streams of the people the reader follows, read from the ids `social.followed_of` answers (a list of ids, not a query); empty when it answers none or is not there, never the friends instead), `GET live/streams?sort=trend` (the most watched now), `?per_page=` (15 by default, 30 at most), and `owner_country_id` on each stream (the country slice is `?country_id=`, the host's country). The broadcast also hears the rooms' webhook (`UtdStreamWebhookReceived`, one url per project on a server with voice rooms): the owner's VIDEO track puts it on air or off air, the host leaving takes it off air, `room_finished` and `live_ended` end it; a room name that is not one of its stream ids is ignored, and the same event on both urls changes nothing twice. Tests: the slices and their query counts, the three end events and the voice room that touches nothing

## [1.0.101] - 2026-11-18
- When the engine will not give a token, the failure is logged with what it answered (`status`, `reason`, and its error `code`, e.g. `room_type_disabled`), so a refusal no longer reads like an outage. The response to the app is unchanged. Test: a 403 with a code, a 503 with none, and a minted token that logs nothing

## [1.0.100] - 2026-11-17
- The token asks again without the identity attributes only when the engine's 422 names `attributes` as the param (any other 422 is answered as it is, one call). The broadcast's receiver is enabled only while the broadcast has engine keys of its own (a switch on with no keys sent nothing and made the push job retry for every receiver). Tests: the refusal over another param, the switch with no keys, and the user id is url-encoded in the engine path

## [1.0.99] - 2026-11-17
- The broadcast token carries the identity of the user (`attributes`: levels, badges, frame...) through the base's one reader (`IdentityAttributes::forToken`), only while the base switch and the broadcast's own send switch (`live.utd_stream.identity_attributes_send`, a switch on the engine settings tab, off by default) are both on. The broadcast has its own receiver (`LiveIdentitySink`, over the broadcast's engine keys only, never the rooms') and `LiveStreamEngine::putUserAttributes`. When the engine refuses the token over them (422) it is asked for again without them, so the user still gets his token

## [1.0.98] - 2026-11-14
- Tests only: the streams list's query-count test counts the timed-cache reads (`translation_versions`, `settings`) apart from the other queries and holds them to a bound of their own, so a query on those tables per row no longer passes unseen

## [1.0.97] - 2026-11-14
- Tests only: the streams list's query-count test leaves the timed-cache reads (`translation_versions`, `settings`) out of its count, so it holds on a loaded machine; any other query that grows with the rows still fails it

## [1.0.96] - 2026-11-14
- Tests only: the streams list's query-count test warms the page again before it measures the thirty-row page (the translation-version cache the country names read lives 10 seconds), and a test keeps the country filter's names in the reader's language from the country catalog

## [1.0.95] - 2026-11-14
- The streams list of the panel no longer reads the rooms' `make_rooms_top` setting (the owner took it out of the rooms: they always show): the order is pin, viewers now, hour_hot, id, exactly as with the setting off. The streams still drop out of the list when nobody is in them. The country filter takes the names from the country catalog (`Country::options()`), in the reader's language. A test keeps the order with the old setting on

## [1.0.94] - 2026-11-12
- Texts: the keys `From` and `To` leave the feature's language files (the base defines them), the Arabic of `Number` is `رقم` like the other features, and the two tiles of the streams on air and off air get keys of their own (`Live Stream (On air)`, `Live Stream (Off air)`) because the voice rooms use `Live Rooms (Active)` and `Live Rooms (Inactive)` with other texts

## [1.0.92] - 2026-11-12
- The profile, the edit form and the update of a stream take one whole positive number (`7,9` or `7abc` is a 404; a batch is for the delete only). The owner of a stream links to the users page of the panel that shows the list (the admin's, the country's or the region's) and is shown without a link when the panel has none. A test keeps the gap between the streams' ids and the rooms' ids in force on the server (`gift_logs.room_id` holds a stream's id or a room's id with no column that tells which, so a stream sharing an id with a room would mix their gifts): the next stream id is above every room id and no stream sits on the id of a room that is not a live room

## [1.0.91] - 2026-11-12
- Texts of the three tiles the feature adds to the rooms' stats card: the tile of the streams with viewers now says so (`Live Rooms (With viewers)`: Live Broadcast (With viewers), البث المباشر (بزوار)) instead of the bare name, the Arabic of the on-air tile is `(نشط)` (the colloquial `(شغال)` is gone) and the off-air one stays `(متوقف)`. A test keeps the tiles by these texts
- The three figures the live feature adds to the rooms' stats card carry the label and the icon of the old dashboard's tiles: `Live Rooms` (microphone), `Live Rooms (Active)` (microphone) and `Live Rooms (Inactive)` (microphone with a slash), as translation keys in the feature's language files (Arabic and English; the other languages from the translation page). No link: the live-rooms list still reads the rooms table and cannot show these streams, so a link would open a different list than the figure counts; a test keeps the tiles, their order and the absence of a link
- The live feature adds its figures to the rooms' cards of the dashboards through the panel slots the voice rooms offer, so the old dashboard's numbers of the broadcast stay: the row `Live Rooms` of the distribution card (`dashboard.distribution_row`, after Audio Rooms; the number of its streams whose owner the dashboard may see), and `live`, `active` and `inactive` in the answer of the stats card (`dashboard.room_stat`: the streams with viewers now, on air, off air). `live` is the streams with viewers right now (the old dashboard counted the rooms anyone ever visited; nothing keeps that history for a stream), documented in FEATURE.md. Two tests keep them: the figures show with the feature and are gone without it

## [1.0.90] - 2026-11-12
- The profile of a stream lists the gifts sent to it, 15 to a page (the rows of `gift_logs` whose `room_id` is the stream's id: a stream's id starts above every room's, so the number names one place). Deleting a stream, alone or in a batch, deletes its rows of `live_session_viewers` too (the table has no foreign key): no viewer row outlives its stream. The language files lose the keys nothing reads any more (`Stream password`, `Stream type`, `Stream welcome`, `live stream`, `live stream owner`: the room-only form fields and the old grid headings) and gain the profile's gift texts. Tests: the popular tab by `hot`, the new tab within three days, the country and hidden tabs, the gifts page by page and the delete leaving no viewer rows

## [1.0.89] - 2026-11-12
- The live-rooms list of the admin, region and country panels reads the feature's own streams (`f_live__streams`), no longer the rooms table (it showed the old live rooms only, and only the ones on air). It is a kit page: the streams 30 to a page with their owner and the number of viewers in the page's own queries, the filters User, Country, `is_live` and `online`, and the tabs All, Popular (by `hot`), New (three days), Hidden and Country. The profile of a stream is a read-only page of the feature (what it is, its admins, its seats, its viewers, the gifts total) and links nowhere outside the feature. The form keeps what a stream has (owner, number, status, top, pin, title, cover, intro); the room-only fields (password, welcome, class, type, sort number, max admins) and the room-only tabs (closed rooms, PK) are gone. The three dashboard tiles open the list with the filter that shows exactly the streams they count (`online=1`, `is_live=1`, `is_live=0`): the card and the list read one class (`Support/PanelStreams`). Tests: the list in the three panels, the territory (a region does not see another region's stream, a batch delete is checked id by id), the card number equals the rows of the list, and the queries of a page do not grow with its rows

## [1.0.88] - 2026-11-12
- Tests only: the install/remove trial expects the 12 region and country live-rooms routes on top of the 9 admin ones when the portals feature (AdminPositions) is on (it mounts them), and the gateway-secrets guard names two settings it must not read as secrets: `pusher_key` (the public Pusher app key) and `firebase_token_max_age` (a duration in seconds)

## [1.0.87] - 2026-11-12
- The list of broadcasts (the body of the Live tab) is a look of the broadcast (`live.list`: classic, list, grid): the side padding and the panel shown when nobody is on air; the card still comes from the page that hosts the tab

## [1.0.86] - 2026-11-12
- The feature declares its looks for the themes (`slots.theme_looks`): `live.controls` (classic, side tools, picture icons) and `live.profile_card` (classic, picture icons), with their names as translation keys. The look is drawn by the app from the active theme

## [1.0.85] - 2026-11-10
- The feature declares its secrets in `slots.data.secrets` (`live.utd_stream.server_secret` and `live.utd_stream.callback_secret`: what the broadcast reads from the settings for UTD Stream; the app id and the app key are public identifiers), so the vault encrypts them and `secrets:encrypt --apply` no longer refuses on this feature. A test keeps the declaration

## [1.0.84] - 2026-11-10
- The two bans of the live broadcast (watching streams, starting a stream) have a label and an Arabic help of their own, so the ban form and its messages no longer show the keys `enter_streams` and `open_stream` or an English line

## [1.0.83] - 2026-11-10
- Dead code: the host card of a stream no longer asks for `mic_wave_fields` (the mic wave left the store, Mall 2.1.43, and nothing answers it); a test keeps the name out of this feature

## [1.0.82] - 2026-11-10
- The migration that moves live-rooms and live-reports into the Live section uses no application code, moves only the rows that sit under the old `Rooms & Live` section, and removes that section (after a copy of it and of its role grants) when nothing is left under it; one that still holds a row stays

## [1.0.81] - 2026-11-10
- The panel's live-streams grids and the reports page are drawn with the kit: the stream cell is the kit avatar with a plain link and the id (`StreamCell`), the pin column is the kit's yes/no badge, and the reports toolbar uses the kit button; no inline style or hand-made badge is left. A stream of the admin grid links to the live-rooms resource (it went to the rooms one). The unused text key `live rooms` is gone

## [1.0.80] - 2026-11-10
- Texts only: the panel's live-streams grid and form say broadcast, not room (`Stream name`, `Stream status`, `Stream owner`, `Stream cover`, `Stream type`, `Stream description`, `Stream welcome`, `Stream password`, `Top stream (API sort)`, `Stream not found`, `Streams`, `Stream`) with their own Arabic, in place of the room keys it shared with the voice rooms; the Arabic of the permission names `Edit live rooms` and `Delete live rooms` says broadcast (the keys and the slug live-rooms are the same); the two unused capitalised duplicates `Room status` and `Room name` are gone. The voice rooms' texts are not touched

## [1.0.79] - 2026-11-10
- The engine settings tab: the Base URL box holds the address the server uses (the saved one, or the default) instead of asking the admin to type it, and the Webhook URL is the kit's copy field with a hint to put it in the UTD Stream console; the tab's name `Live Broadcast Settings` has its Arabic. The name UTD Stream is written as it is in every text (the Arabic `بث UTD` and the spelling `UTD-STREAM` are gone), and a test keeps the UTD names untranslated in this feature and its add-ons

## [1.0.78] - 2026-11-10
- The panel pages of Live sit in a section of their own, `Live Broadcast` (Arabic البث المباشر), no longer inside `Rooms & Live` with the rooms: slots.panel_menu names the new section, and a migration moves live-rooms and live-reports of an installed server into it by uri, after a copy (admin_menu_backup_live_20261110), safe to run again; nothing is deleted or renamed. The Live copy of the key `Rooms & Live` is gone from this feature's texts

## [1.0.77] - 2026-11-10
- Texts only: the empty list of broadcasts says the rooms' words, `No live broadcast right now` and `When someone starts broadcasting it will appear here`, in place of the two older texts (the app changed the keys with them)

## [1.0.76] - 2026-11-10
- Texts only: the keys the base defines in resources/lang and this feature carried again with another text: the base text is the one shown now (cleanup K-1110); this feature drops its copy of Webhook URL, App ID. The panel and the API read the same texts from the base. No behaviour change

## [1.0.75] - 2026-11-10
- Texts only: the keys the base defines in resources/lang and this feature carried again with the very same text (cleanup J-1110); this feature drops its legacy copies, identical to the base text, of Live, Gifts, View, Webhook URL, App ID. The panel and the API read the same texts from the base. No behaviour change

## [1.0.74] - 2026-11-10
- The app text `Live` has its Arabic (`مباشر`) in the app bundle; texts only

## [1.0.73] - 2026-11-10
- Texts only: the keys that several features carried with the same text (and the same spelling mistakes) are defined once, right, in the base (resources/lang); this feature drops its copy of get_type. The panel and the API read the same texts from the base. No behaviour change

## [1.0.72] - 2026-11-10
- The app texts of the live feature that had no Arabic get it: the Live tab's tag and title (`New`, `✨ Stream`) and the chooser's `My Room`

## [1.0.71] - 2026-11-10
- The feature announces the place of a banner strip, `live_list` (the list of broadcasts), to the banners feature (StripPlaces); nothing here draws or stores a banner

## [1.0.70] - 2026-11-10
- FEATURE.md says why the engine settings screen has no menu row (a POST save of the Third Party tab); no behaviour change

## [1.0.69] - 2026-11-10
- The contract is complete: slots.events lists the webhook event the feature listens to; no behaviour change

## [1.0.68] - 2026-11-10
- The gifts' port the live feature wraps (GiftRooms) is the one of the voice rooms' gifts now; a guard test that the broadcast and its add-ons open no Pusher channel but the two private team-PK invitations

## [1.0.67] - 2026-11-03
- Fix: The migrations inventory (`Database/migrations.inventory.json`) is regenerated after the build 9 merge; no behaviour change.

## [1.0.66] - 2026-11-03
- The report route counts its five a minute on a limiter of its own (live-report), so the tap hearts no longer use them up

## [1.0.65] - 2026-11-03
- A person reports another person inside a broadcast (POST api/live/reports, five a minute, never himself) on the feature's own table f_live__reports; the panel gets a Live Reports page (permission live.browse-reports); the report dialog of the app is the feature's own

## [1.0.64] - 2026-10-31
- Declares its stream cover upload (live_cover: image, up to 5 MB)

## [1.0.63] - 2026-10-31
- The friends on air and the team PK friends list ask the social add-on by its own name (social.friends_of) and answer empty when it is not installed; the live feature no longer answers for the social graph (live.friends_of is gone); the install test counts the routes the feature really mounts

## [1.0.62] - 2026-10-31
- Answers two calls for the team PK (live.friends_of, live.send_command); tests that read other features run only when those are installed

## [1.0.61] - 2026-10-31
- Feature name and description in English and Arabic; the app texts have their Arabic (Resources/i18n/app); the grids no longer inject styles from PHP

## [1.0.60] - 2026-10-30
- Panel accounts have no username: the tests sign in and post an e-mail

## [1.0.59] - 2026-10-29
- The unnamed-user fallback is the base's one (UserName), so the panel and the API read the same

## [1.0.58] - 2026-10-29
- Base-clean round 11: single-feature helpers and statistics sections moved in from the base, neutral language keys and comments; no behaviour change.

## [1.0.57] - 2026-10-28
- Base-clean: test helpers only this feature's tests use live in its Tests/Support

## [1.0.56] - 2026-10-28
- Base-clean: feature texts moved out of the base language files, small provider registrations

## [1.0.55] - 2026-10-27
- Base-clean round 5: schema baseline, replays, converge migrations, install fixes

## [1.0.54] - 2026-10-27
- Base-clean round 4: dead code, files, dependencies and tables follow the features

## [1.0.53] - 2026-10-27
- Base-clean round 3: lang, scheduled commands, supervisor files, test names and base-only wording follow the features

## [1.0.52] - 2026-10-27
- Base-clean final pass: feature code and words that lived in the base moved to the features; lang, docs and fixtures follow

## [1.0.51] - 2026-10-27
- Base clean final: public files, lang keys and helpers of the feature moved here from the base (no behaviour change).

## [1.0.50] - 2026-10-27
- Base clean final merge: the feature calls, slots and moved classes of the base clean-up waves (no behaviour change).

## [1.0.49] - 2026-10-27
- Names the classes at their new homes (ports moved from the base into their owner features); declares the features it now reads in requires (no behaviour change).
- The room scope hooks come from the rooms feature (regions.constrain_rooms feature calls).
- No longer requires realtime_server (the realtime channel is the base hosted Pusher channel).
- Reads the base-clean ports from their owning features (new namespaces, optional link declared, inert stand-ins from the owner's Ports::fallbacks()); no behaviour change.
- The stream-owner picker moved here from the base user controller.

## [1.0.45] - 2026-10-27
- The social graph is asked by its new class name (Modules\Social\Api\SocialGraph).

## [1.0.44] - 2026-10-27
- Calls the in-room data channel through the new room_data feature (Modules/RoomData) instead of the base's Common::sendToStream*; requires room_data.

## [1.0.43] - 2026-10-27
- The Hindi, Indonesian, Turkish and Urdu language files and texts were removed; the base ships Arabic and English only.

## [1.0.42] - 2026-10-27
- Users balances renamed with no alias: users.di is users.coin_balance, users.coins is users.diamond_balance.

## [1.0.41] - 2026-10-30
- The live stream forms and the copy command read rooms.room_description (it was room_intro).

## [1.0.40] - 2026-10-26
- The feature's tests moved from tests/ into Modules/Live/Tests (file names and test names identical; only the namespace and paths changed).

## [1.0.39] - 2026-10-27
- Merge of parallel releases of this feature; the notes below are kept as written.

## [1.0.38] - 2026-10-26
- The admin screens, registrations and commands of this feature follow the panel kit and the nav_tab / observer / command moves (re-signed after the uid rename).
- Re-signed after merging the uid codemod with the panel-on-the-kit views of this release (the views of this feature that moved onto the kit keep the uid wording); no behaviour change of its own.

## [1.0.37] - 2026-10-27
- The public number of a user is uid (users.uuid renamed by the rollout migration 2026_10_28_000000); names, keys and texts that said uuid follow; no other change.

## [1.0.36] - 2026-10-26
- Its own texts (Arabic and English) now live in this feature's lang files instead of the base's.

## [1.0.35] - 2026-10-26
- More readers of the user's picture (nullsafe chains) ask the avatar place (App\Support\Avatar::of).

## [1.0.34] - 2026-10-26
- The picture of a user is asked of the avatar place (App\Support\Avatar::of) instead of reading the profile row; same picture when the profile feature is installed.

## [1.0.33] - 2026-10-27
- Step E2/E3 of the live/rooms split: the rooms no longer know the broadcast, so the `LiveBroadcast` port is gone (the base's Null one, this feature's `EloquentLiveBroadcast` and their tests): taps, viewers and the end of a broadcast are this feature's own (`StreamLifecycle`). The stream's own lists, its enter and its gifts do not touch `rooms`.
- A gift to a stream carries its target kind (money review): the gifts feature asks the GiftRooms port with `target` = `stream` (the request field of a gift or a lucky gift; default `room`), `LiveGiftRooms` answers a stream only for the kind 'live' and leaves every call of kind 'room' to the rooms, so a room and a stream that share an id, or a user who hosts both, are never mixed up. The writes by id (session, top users, level) carry the kind too and, for a stream, only while it is on air.

## [1.0.32] - 2026-10-27
- The language files no longer carry the keys "UTD-STREAM" and "Streaming & media service": the settings tab stopped printing them; no code change.

## [1.0.31] - 2026-10-27
- A new migration (`2026_10_27_150000`) starts the next stream id a million above the highest id of the rooms and the streams (only ever raised), so a stream and a room never share an id even on a server that never ran `live:copy-streams`.
- Admin `permissions` are at most 20 keys of `[a-z0-9_.-]`.

## [1.0.30] - 2026-10-27
- `session` and `diamonds` (the stream's gift counters) come in their own migration (`2026_10_27_140000`) instead of the create migration, which has already run on servers that carry `f_live__streams`; no change for a server that already has the columns.

## [1.0.29] - 2026-10-27
- Step E of the live/rooms split (the voice rooms no longer know the broadcast):
  - A gift can be sent to a running stream: the feature wraps the GiftRooms port (`Services/LiveGiftRooms`, kind 'live') and answers for the ids of `f_live__streams`; every other id goes to the binding it wraps. A stream's `session` (this broadcast's gifts, starts over when it ends) and `diamonds` (lifetime) grow with one atomic UPDATE; both columns are new on the table (copied from rooms.session and rooms.target_lifetime_diamonds by `live:copy-streams`). The frames of a gift go out through the feature's own job (`Jobs/SendStreamDataJob`) on the live engine. The list and the stream payload carry `session`, `diamonds` and `diamonds_text`.
  - `GET api/live/streams/friends`: the reader's friends who are on air (the ids come from the base's SocialGraph, the filter is the feature's table). It replaces the base's `GET api/v1/users/friends`, which is gone with no alias.
  - It tells the others through `FeatureCalls` `live.stream_of` / `live.streams` (the team PK asks these now, not `rooms.live_room_of` / `rooms.live_rooms`) and gives users the `ownerLiveStream` relation.

## [1.0.28] - 2026-10-27
- The stream's guest seats get their own table, `f_live__stream_seats` (stream_id, position, user_id NULL = empty, status; one row per position). `POST live/streams/{stream_id}/enter` answers `microphones` from it (`[{position, user_id (0 = empty), status}]`); the stream neither reads nor writes `room_microphones`. `live:copy-streams` copies the old seats of the copied streams (dry run / apply / undo with the stream; a repeated position keeps the first row).

## [1.0.27] - 2026-10-27
- The owner edits his stream (`PATCH live/streams/{stream_id}`: title, intro, cover, chat_tabs_enabled) and manages its admins (`GET/POST live/streams/{stream_id}/admins`, `PATCH/DELETE live/streams/{stream_id}/admins/{user_id}`) on the new table `f_live__stream_admins` (permissions NULL = every power, capped by the `max_room_admin` setting, owner only). `live:copy-streams` brings the old `room_administrators` rows of the copied streams. No alias of the old room paths.
- `POST live/streams/{stream_id}/enter` also answers `admins`, `admin_permissions`, `session_diamonds`, `chat_tabs_enabled`, an `owner` card (id shown, VIP badge, mic wave) and whatever the features add to the empty place `live.stream.extras`. New column `f_live__streams.chat_tabs_enabled`.
- Titles and intros typed for a stream go through the word filter (slot `text_fields`).

## [1.0.26] - 2026-10-27
- Step C2 of the live/rooms split: the host opens his stream (`POST live/streams`), a viewer enters it (`POST live/streams/{stream_id}/enter`, counted once per broadcast) and the engine token is minted for the stream's own name (`POST live/streams/{stream_id}/token`, host/audience from the row), all on `f_live__streams` and the feature's own engine client. The panel bans `open_stream` and `enter_streams` are registered by the feature (Support/StreamBans); LiveStreamEngine is no longer final (the token path is tested with a replaced engine).

## [1.0.25] - 2026-10-27
- The live API moves to `/api/live/streams/*` keyed by `stream_id` (step C of the live/rooms split, no old routes, no alias): `GET live/streams` (on air), `POST live/streams/end`, `POST live/streams/taps`. LiveRoomsController and LiveRoomList are gone; StreamsController, StreamQuery, StreamLifecycle and StreamResource read and write `f_live__streams` only.
- The feature's webhook also takes `participant_left` (the host), `room_finished` and `live_ended` and names the stream by its id (step D).

## [1.0.24] - 2026-10-27
- Internal names say stream, not room (live/rooms split, step A): LiveStreamController, LiveStreamsPortalTrait, PortalLiveStreamsController, CountryLiveStreamController, RegionLiveStreamController (and their tests). Same uris, names, permissions, verbs and middleware; only class names changed.

## [1.0.23] - 2026-10-27
- The broadcast gets its own table, `f_live__streams` (voice-room/meow-live-backend: live/rooms split, step B). A live stream stops being a row of `rooms` with type 'live'; this release only creates the table and the copy command, nothing reads it yet (the new /live/streams routes and the clean-up of the voice rooms are the next steps).
- Columns (the ones the broadcast used on `rooms`, same meaning): `id` (the id the stream's room had: the engine knows the broadcast by it; ids created later start a million above every room), `owner_id` (rooms.uid), `numid`, `title` (room_name), `cover` (room_cover), `intro` (room_intro), `status` (room_status, 1 open .. 4), `is_live`, `is_broadcasting` (the host is publishing video), `live_viewers_total` (unique viewers of the running broadcast), `pin`, `is_top`, `hot`, `hour_hot` (what the lives list orders by), `is_comment_closed`, `created_at`, `updated_at`. Indexes: `owner_id`, and (`status`, `is_live`, `is_broadcasting`) for the on-air list.
- `Modules\Live\Models\LiveStream` is its model (`owner()` is the host).
- `php artisan live:copy-streams` copies the live rows of rooms into f_live__streams with the same id: a dry run by default, `--apply` writes (and a file of the ids it inserted, storage/app/live-copy), `--undo` removes exactly those ids. It never touches rooms, skips ids already present, and sets the next stream id a million above both tables.

## [1.0.22] - 2026-10-26
- The texts only this feature uses live in its own language files (moved from the base language files, wording unchanged).

## [1.0.21] - 2026-10-26
- Re-signed after the base batches were merged together (the moved views, tests and places of this release); no behaviour change of its own.

## [1.0.20] - 2026-10-25
- Its tests moved into the module (Modules/Live/Tests) from the base's tests/ folder; same tests, no code change.

## [1.0.19] - 2026-10-24
- Requires the realtime server feature (`realtime_server@^1`): the Third Party tab that chooses who gets the chat messages and the gift/game banners over the realtime server left the base for that small shared feature (owner 2026-10-23), so installing this feature installs it first. Behaviour is unchanged.

## [1.0.18] - 2026-10-23
- The panel's Default App Screen Settings offer this feature's tab through PanelSlots 'default_screen.option' (registered here) instead of the base naming it; translation keys only this feature uses moved here from the base's resources/lang.

## [1.0.17] - 2026-10-23
- Its replay wrappers load the replay helper from database/migrations/support/ by path (it ships with the migrations; a migration names no app code).

## [1.0.16] - 2026-10-23
- The translation keys only this feature's code uses moved from the base's resources/lang/<code>.json into this module's Resources/lang/<code>.json (same texts, every language): the translator reads them while the feature is enabled, and a base installed alone carries none of them.

## [1.0.15] - 2026-10-23
- Replays, on this feature's tables only, the base migrations of after its first create that touched those tables on a build with every module on (index fixes, user id widenings, double-to-decimal/bigint conversions, dead schema drops): a feature installed later on a base installed alone gets the same schema. A no-op on every server that already had the feature and on a build with every module on.

## [1.0.14] - 2026-10-23
- Requires `voice_rooms@^1`: a live room is a row of the rooms' tables (`rooms`, its live columns, the live room screens and services read them), so a live feature without the rooms could not install.

## [1.0.13] - 2026-10-23
- The panel's live-room picker (`api/search/users8`) are registered by this feature instead of the base route files; same uris, names, verbs and middleware (the full route table of a build with every module on is unchanged). A base without the feature has none of them.
- The live rooms list asks the default room background through `FeatureCalls::call('store.default_background')` (the store answers it) instead of reading the store's `backgrounds` table, which left the base: without the store the list carries no default background instead of failing.

## [1.0.12] - 2026-10-23
- The engine settings tab is built from the panel kit (`x-panel.form-section`, field and save bar) with no local style block, and the save logic lives once in `LiveStreamSettings::saveAll` (a blank secret keeps the stored one; the url and the app id may be cleared). Behaviour is unchanged.

## [1.0.11] - 2026-10-23
- The settings guard `live_engine` is the base's one rule class `SecretSettingsRule` over the three live secret keys (the feature's own copy of the rule is gone). Behaviour is unchanged. FEATURE.md names the feature's own webhook event.

## [1.0.10] - 2026-10-23
- The broadcast has its own webhook event, `Modulesive\Events\LiveStreamWebhookReceived` (same fields: name, data, trackType, participantId, roomName), fired by `POST /api/live-utd-stream-webhook` for track_published, track_unpublished, pk_started and pk_ended; the on-air listener and the PK add-on listen to it, not to the base event.
- The engine settings tab prints its texts from the feature's own `Resources/lang/<locale>.json` (ar, en, hi, id, tr, ur), with a parity test.
- A comment of the engine client names the live feature's own config (`live.stream.base_url`) and setting (`live.utd_stream.base_url`).
- A broadcast whose own engine keys are empty says so: `LiveStreamEngine` sends nothing and answers `reason: not_configured` (logged as an error), and the live webhook answers 503 "Live engine is not configured". It never falls back to the rooms' keys. The token mint is the rooms' (a known limit).
- CUSTOMER ROLLOUT IS ON HOLD for any customer that has the live broadcast until the owner approves a separate Live project on the engine (the migration copies the credentials to the rooms only; `live.utd_stream.*` stay empty until then).
- DEPLOY PROCEDURE (per customer that has Live, before the rooms stop firing the old event): the engine keeps ONE callback_url per project and event type. The migration that moves the credentials copies the old app id to both the rooms and the live keys, so the two start EQUAL. Compare `voice_rooms.utd_stream.app_id` with `live.utd_stream.app_id`: if they differ, point the Live project's callback_url at `/api/live-utd-stream-webhook`; if they are equal, STOP and go back to the coordinator (a track_* event reaches only one of the two routes; Live would stop going on air). Live reads only its own `live.utd_stream.*` keys, never the rooms'. Whoever deploys it is Samy, on the owner's word.

## [1.0.9] - 2026-10-23
- The broadcast has its own engine client config (`Config/stream.php`, merged under `live.stream`: base_url, timeouts, retries; same env names the rooms use) instead of the base `utd_stream` / `services.utd_stream` configs, and registers its own settings guard `live_engine` for its three secrets (a blank write never wipes a stored one; a generic writer never writes them).
- Known limit: the broadcast alone has no token mint; `POST stream/token` is still the voice rooms' (a design decision, not a bug).

## [1.0.8] - 2026-10-23
- The broadcast runs on its own engine (UTD Stream) credentials, `live.utd_stream.*` (until a value is moved there it still answers from its old `utd_stream_*` config row): its own client `LiveStreamEngine`, its own settings `LiveStreamSettings`, its own signed webhook `POST /api/live-utd-stream-webhook` (the video track and the PK battles) and its own tab saving through `live-engine-settings`. The secrets are never sent back to the page; a blank secret keeps the stored one.
- Not moved yet: the token mint (`POST stream/token`) is still the voice rooms'.

## [1.0.7] - 2026-10-22
- The broadcast owns its settings tab again: `Resources/views/settings/utd_stream.blade.php` registered in the `settings.third_party` slot under the key `live_engine` (label «Live Broadcast Settings»). The engine keys serve the rooms too, so the key is the feature's own name and does not collide with the rooms. Replaces the 1.0.6 removal.

## [1.0.6] - 2026-10-22
- The UTD Stream settings tab goes back to the base (the engine keys serve the voice rooms too, so the tab is base infrastructure). This module no longer registers the `settings.third_party` slot nor carries the view. Reverts the move of 1.0.5.

## [1.0.5] - 2026-10-22
- The UTD Stream settings tab (credentials, webhook link) moved out of the base into this module (`Resources/views/settings/utd_stream.blade.php`, view `live::settings.utd_stream`); it registers itself in the Third Party settings page through the `settings.third_party` panel slot. Same form, same fields, same save route. A server without this feature does not show the tab.

## [1.0.4] - 2026-10-21
- Files of this module were changed by another feature's clean-r3 patch (a dashboard card, a port rename); re-signed. Behaviour is unchanged.
- App: a new place for add-ons, `liveMessageLayerSlot` (a layer over the live chat). The live foreground no longer listens for a refused paid-message send itself; the add-on that owns the message registers its own listener in that layer. No server change.

## [1.0.2] - 2026-10-21
- Names the classes it uses by their new place (the agencies, inventory and rooms classes moved out of `app/`; the old names still resolve through an alias, but a type-hint, a `use` or a `::class` is read as written). Behaviour is unchanged.

## [1.0.1] - 2026-10-20
- Names the rooms' classes by their new place (the rooms feature moved them from `app/` into its modules; the old names still resolve, but a type-hint or a container key is read as written).
- Behaviour is unchanged.

## [1.0.0] - 2026-10-20
First version as a feature (it was part of the base before).
- Moved into the module: the three API routes (`rooms/live-rooms`, `rooms/end-live`, `rooms/taps`) behind `appFeatureEnable:live`, the live list (was `RoomRepository::liveRooms`), the tap-hearts controller, the unique-viewers count, the live-rooms panel screens (admin, country, region) with their menu row and permissions, and the three migrations (`live_tap_totals`, `live_session_viewers`, `rooms.live_viewers_total`; same names, same bytes).
- New ports in the base: `App\Contracts\LiveBroadcast` (+ `NullLiveBroadcast`) for what the room entry and the room lifecycle ask a broadcast; `App\Events\Stream\UtdStreamWebhookReceived` for the engine's track and PK webhooks.
- The owner's video track (webhook) now flips `is_broadcasting` through a listener of the feature, not inside the webhook controller.
- Removed as dead code: `EnterRoomLiveCollection` (nothing instantiated it).
- Without the feature the rooms' lists and search leave the live rows out (`LiveBroadcast::isInstalled()`): the `live` key of `rooms/mine` and `rooms/user/{id}` stays, empty; `rooms/room-user` answers the audio room only (it could answer a live row).
- Behaviour with the feature installed is unchanged: same routes, same answers, same payload keys.
