# Voice Rooms

A user opens a voice room, people come in, sit on the mics, talk, chat and send gifts. The admin sees every room, sets the rules and the prices, and rewards the room levels.

Slug `voice_rooms` · server `Modules/VoiceRooms` · app `lib/src/features/room` · needs `base:users@1`, `base:stream_engine@1` (base 1.1.4 or newer), `wallet@^1`, `profile@^2`, `animated_media@^1` · works better with `gifts`, `lucky_box`, `vip`

## What it does
- Each user may own one voice room: name, cover, announcement, category, password, seats on the mic, and a level that grows.
- The owner names room admins and picks what each may do: kick, ban, mute, take off the mic, lock seats, music, mic requests, the chat, invite to the mic.
- The home has the rooms by tab (popular, new, followed, mine) and by country, with search and banners.
- Charisma: what each member received on the mic, shown on the seat. The room can switch it off and reset it.
- Special message: a paid line that flies over every room. In a room with a password, or one its owner hides, it stays inside that room.
- Quick games in the chat: dice, rock paper scissors, lucky number.
- The admin gives rewards for room levels: coins, a VIP level, a store item or a medal, once for each level.
- Music, emoji, room boom, cinema, PK, room target, store backgrounds and the extra seat modes are add-ons, each with its own guide.

## Settings
**Open or close it:** panel > App Features > Voice Rooms, or `php artisan feature:open voice_rooms` / `feature:close voice_rooms`. While it is closed its routes answer 404, its menu rows and app screens disappear, its jobs and schedules do not run, and its data stays. Charisma (`charizma`) and the special message (`special_message`) have a switch of their own on the same page and in Room Settings; closed, their requests answer 403.

**The charisma ladder** (the Charisma Level page and `GET charisma-levels`) follows the setting `charisma_badge`, not that switch. The install sets it to `1`, and an update never changes the value a server has. It has no field in the panel.

| Panel page | Address | Permission | What you do there |
|---|---|---|---|
| Rooms | `rooms` | `browse-rooms` | see, edit, pin or close a room |
| Room Categories | `categories` | `browse-categories` | the categories a room is filed under |
| Room Settings | `room-settings` | `browse-room-settings` | the settings below |
| Room Levels | `room-levels` | `browse-room-vip` | the level ladder of the rooms |
| Room Level Gifts | `room-level-intervals` | `voice_rooms.browse-level-intervals` | ranges of levels and the rewards of each |
| Room Level History | `room-level-winners` | `voice_rooms.browse-level-winners` | who won what |
| Banned Rooms | `bans-rooms` | `browse-close-room` | the rooms that are closed by a ban |
| Room Reports | `room-reports` | `voice_rooms.browse-room-reports` | what users reported |
| Charisma Level | `charisma-levels` | `browse-charisma-levels` | the charisma ladder and its pictures |

| Room Settings | What it is |
|---|---|
| `paid_room`, `paid_room_amount` | opening a room costs coins, and how many |
| `room_rule` | the rules text every room shows. Other languages: panel > Translations |
| `private_comment_price` | price of a private comment, 1 or more |
| `special_message_coin` | price of a special message. Empty is 50, 0 is free |
| `new_room_days` | how many days a room counts as new, 1 to 30. Empty is 7 |
| `max_room_admin` | admins a room may have, 1 to 100 |
| `show_room` | the home shows the rooms as a grid |
| Microphone settings | the pictures of an open and a closed seat. Reset brings back the shipped ones |
| Room background | the picture behind a room that has none of its own |
| Engine (UTD Stream) | the address, the app id and the keys of the voice engine, and the Webhook URL to copy into the engine's panel |
| Room Modes | open or close each seat layout, its name and picture. One layout always stays open |

## Server
**API** (under `api/`, for a signed-in user)

| Route | What it does |
|---|---|
| `GET rooms`, `rooms/{id}`, `rooms/mine`, `rooms/user/{id}`, `room-countries`, `room_category/types` | lists and one room |
| `POST rooms/create`, `rooms/{id}/edit`, `rooms/remove_pass`, `change_room_mode`, `rooms/change-mic-mode`, `change-room-effect` | open and change a room |
| `POST rooms/enter_room`, `rooms/quit_room`, `rooms/getRoomUsers`, `stream/token` | enter, leave, who is inside, the voice token |
| `POST rooms/up-microphone`, `leave-microphone`, `kick_microphone`, `mute_microphone`, `unmute_microphone`, `lock_microphone_place`, `unlock_microphone_place` | the seats |
| `POST rooms/add_admin_to_room`, `remove_admin`, `update_admin_permissions`, `admins` | room admins |
| `POST rooms/kick_out_of_room`, `add-block`, `remove-block`, `black-list`, `rooms/{Room}/comment_status`, `rooms/{Room}/chat_tabs` | moderation |
| `POST rooms/report-user` | a report, 10 a minute |
| `POST rooms/{owner_id}/send-private-comment`, `special-message` | paid lines. `special-message` takes an optional `Idempotency-Key` header: the same key is charged once |
| `POST charisma/change-status`, `charisma/reset`, `GET charisma-levels` | charisma |
| `POST gifts/send` | a gift inside a room |
| `POST utd-stream-webhook` | the voice engine calls it; the signature is checked |

**Tables:** `rooms`, `entered_rooms`, `room_visitors`, `room_administrators`, `room_blacklist`, `bans_rooms`, `room_categories`, `live_times`, `charisma_levels`, `f_voice_rooms__reports`, `f_voice_rooms__room_rules`, `f_voice_rooms__level_intervals`, `f_voice_rooms__level_rewards`, `f_voice_rooms__level_winners`. The full list is in `feature.json` under `slots.data`. The level ladder is in the shared table `level_tiers`.
**Schedules:** `rooms:sync-occupancy` (every minute), `update-room-ban` and `rooms:probe-seat-mirror` (every 5 minutes), `voice_rooms:room-rank-reconcile` (hourly), `app:reset-top-room-rank` (midnight).
**Queues:** `room_frames` (what the room shows live) and `room_level_rewards` (the level rewards). Each has a worker file in `deploy/supervisor/jobs/`, and `stream-handling.conf` runs `app:handling-room-stream-requests`. The news to the followers goes on the base's `notification_heavy`. **Notifications:** `voice_rooms.owner_opened` tells the followers of an owner that he opened his audio room (a push, no inbox row), at most once an hour for each room (`ROOMS_OWNER_OPENED_QUIET_MINUTES`, 15 at least).
**Commands:** `room:backfill-administrators`, `room:backfill-blacklist`, `room:cleanup-expired-bans`, `voice-rooms:end-stale-mic-timers`, `rooms:optimize-image`, `rooms:letter-avatar-backfill`.

## App
| Screen | Route | File |
|---|---|---|
| The room | `/room_screen` (`RoomParameter`) | `presentation/room_screen.dart` |
| Open a room by its id | `/room_handler_screen` (the id) | `presentation/room_handler/room_handler_screen.dart` |
| Create a room | `/create_room_page` | `presentation/create_room/view/create_room_page.dart` |
| Room settings | `/settingScreen` (`EnterRoomModel`) | `presentation/setting/view/setting_page.dart` |
| Share with friends | `/shareRoomScreenInternal` (`EnterRoomModel`) | `presentation/share/share_room_internal_screen.dart` |
| Rooms home | a tab of the main page | `presentation/home/view/home_page.dart` |

**Shows inside other screens:** the rooms tab of the home, rooms in the search, a shared room in the chat, and where a user is now on his profile.
**Places others can fill:** import `package:general/src/features/room/api.dart` only. Each entry takes `id`, `order` and `feature` (its switch). A feature that imports nothing of the room registers the same through `Places` under the `room.scene.*` key written beside it (the names and values are listed above `_sceneMap` in `room_scene.dart`).

| Place | Where it shows |
|---|---|
| `roomOverlays`, `roomSceneModes` (`room.scene.mode`) | over the room screen, and a mode of the room another feature brings: the owner or an admin starts it, and the room draws its seats (1 to N, seat 0 stays the owner's) and its view |
| `roomTools` | a button in the bar or in the tools sheet |
| `roomHeaderItems` | the header of the room |
| `roomChatLines`, `roomMessageHandlers`, `roomWireHandlers`, `roomOutgoingMessageListeners` (`room.scene.outgoing_message`) | a line of your own in the chat, the messages that bring it, and a text the user sent, as it was sent |
| `roomSessionListeners`, `roomEnterListeners` | when the user enters and leaves |
| `roomSeatDecorations`, `roomSeatOverlaySlot`, `roomSeatBadgeSlot`, `roomEmptySeatFaceSlot`, `roomSeatChangeListeners` (`room.scene.seat_change`) | around a seat, and a mic seat somebody took or left (the room, the seat, who sat there, who sits now) |
| `roomSeatModeSlot` | a seat layout |
| `roomBackdropSlot`, `roomForegroundSlot`, `roomSeatTopSlot` | behind and above the seats |
| `homeRoomsHeaderCards`, `roomCardBadges`, `roomSettingsSections` | the rooms home, a room card, the room settings |

**Pictures and icons:** `lib/src/features/room/assets/`, and the three icons below.
**Words:** `room_strings.dart`, `charisma/charizma_strings.dart`, `interactions/room_interactions_strings.dart`. The English text is the key; translations come from the server (`Modules/VoiceRooms/Resources/i18n/app/ar.json`).

## Change the look
Files under `Modules/VoiceRooms` are signed: if you edit one, the server stops loading the feature. You do not need to edit them.

| You want | Do this |
|---|---|
| Colours of the home and the cards | Settings > App colors. Inside the room the colours are fixed, because the picture behind it is the owner's choice |
| Icon | Settings > App icons, keys `voice_rooms.card.visitors`, `voice_rooms.bar.games`, `voice_rooms.home.open_room` (192 px, webp or png, up to 64 KB) |
| Words, any language | panel > Translations. Your edits survive updates |
| The seats and the room background | Room Settings > Microphone settings and Room background |
| Another home, card, header, controls, visitors, room layout or header picture | with the Themes feature: pick a look for `voice_rooms.home`, `voice_rooms.card`, `voice_rooms.header`, `voice_rooms.controls`, `voice_rooms.visitors`, `voice_rooms.room_layout`, `voice_rooms.header_image` |
| Another top bar, comments or bottom bar in the room | they come with a ready theme: `voice_rooms.top_bar`, `voice_rooms.comments`, `voice_rooms.bottom_bar` |
| A button, an overlay or a seat layout of your own | register it in one of the places above, from your own app feature folder |
| A whole screen of your own | your own app feature folder with a `FeatureModule` that answers the same route and an `order` lower than 520 in its `feature.yaml`. The first module that answers a route wins |

Keep your code in a folder of your own (`lib/src/features/<yours>/`), never inside this feature's folder: an update replaces it.

```dart
// in registerDependencies() of your own FeatureModule
roomTools.register(RoomTool(
  id: 'my_tool', order: 40, feature: 'my_addon', placement: RoomToolPlacement.sheet,
  builder: (context, room) => room.isHost ? MyToolTile(roomId: room.roomId) : const SizedBox.shrink(),
));
```

## Common problems
| What you see | Why, and what to do |
|---|---|
| A room opens and nobody hears anybody | the app id or a key in Room Settings > Engine is wrong, or the engine account is closed |
| People are counted in a room they left | the Webhook URL is not in the engine's panel, or the schedules do not run |
| A level reward is not paid | no worker listens to `room_level_rewards`. Restart the jobs container after the install |
| A seat layout is missing from the list | its add-on is not installed, or it is closed in Room Settings > Room Modes |
| `feature:install` or `feature:upgrade` refuses the rooms | the base is older than 1.1.4: update the base first |
| The app does not build and names `charizma` or `special_message` twice | delete the old folders `features/charizma` and `features/special_message`: both are inside the rooms now |
| The charisma levels page left the panel menu | somebody tried to install the old Charizma add-on: the install is refused, but it hides the page. The schedules bring it back within the hour |
| `feature:validate` says the charisma page is declared twice | the old Charizma add-on is still on. The rooms' upgrade switches it off; run `php artisan feature:upgrade voice_rooms --apply` |

## For developers
Never write in the rooms' tables from outside. Ask the container; without the rooms every answer is empty:

| Interface | Methods | Answer |
|---|---|---|
| `Modules\VoiceRooms\Support\Rooms\RoomPresence` | `roomIdsOf`, `seatRoomIds`, `visitingRoomIds`, `currentRoomId`, `userIdsIn` | who is where |
| `Modules\VoiceRooms\Support\Rooms\RoomDirectory` | `openRoomOwnerIds`, `shareCard`, `activePkStatus`, `searchRooms` | open rooms, the share card, search |
| `Modules\VoiceRooms\Contracts\RoomSeatSource` | `current`, `currentMany` | the seat pictures of a room; bind your own to sell seats |
| `Modules\VoiceRooms\Ports\RoomSeats` | `seated`, `isInRoom`, `isManager` | who sits on the mic seats of a room (id, name, picture, seat), whether a user is inside it, and whether he is its owner or an admin; check `app()->bound()` first |

Calls other features make with `FeatureCalls::call`: `rooms.audio_room_id`, `rooms.member_room`, `rooms.set_room_status`, `rooms.banner_room_cards`, `rooms.send_share_push`, `rooms.earnings_open`, `rooms.earnings_cut`, `rooms.gift_totals`, `special_message.price`.

**User payload keys it answers** (`UserPayload`; the asker keeps its own default without the rooms): `owner_room_pk`, `owner_room_locked`, `owners_rooms`, `room_pk_status`, `room_share_card`, `chat_room_header`, `open_room_owner_ids`, `user_room_eager`. It also adds `room` and `now_room` to the user answers.
**Events:** `rooms.level_up` (room id, owner id, level), `voice_rooms.mic.seated` (user, room id, seat, neighbours), `voice_rooms.mic.seat_left` (user id), `voice_rooms.mic.left` (user, room id), `voice_rooms.room.left` (user, queued).
**Moderation:** every check goes through `RoomHelper::can($roomId, '<power>')` for the signed-in user: `kick_from_room`, `ban_users`, `mute_users`, `remove_from_mic`, `lock_seats`, `music`, `manage_requests`, `manage_chat`, `invite_to_mic`.
**An add-on of the rooms:** in its `feature.json` put `"kind": "addon"`, `"parent": "voice_rooms"` and `"voice_rooms@^1"` in `requires`; in the app's `feature.yaml` put `of: room`. Put its routes behind `appFeatureEnable:voice_rooms` and its own switch. A seat layout calls `RoomModeService::register('<id>')` in its provider; a tab in Room Settings is a `PanelSlots` entry of `room_settings.section`.

```php
use Modules\VoiceRooms\Support\Rooms\RoomPresence;
$ids = app(RoomPresence::class)->userIdsIn($roomId);
```

## Install, update, remove
- Install: `php artisan feature:install voice_rooms` shows the plan, `--apply` installs it closed, then `feature:open voice_rooms`. Fill Room Settings > Engine before the first room.
- Update: replace the module and the app folder, then `php artisan feature:upgrade voice_rooms` (shows the plan) and again with `--apply`. From a version before 1.5.245 it also switches off the old Charizma and Special Message add-ons and keeps their data, prices and switches.
- Remove: `php artisan feature:remove voice_rooms --apply`. It is refused while an add-on of the rooms is installed; `--cascade` closes the add-ons first. Rooms, levels and reports stay in the database.
- App: run `python3 tools/apply_features.py` after adding or removing the app folder, then build a new version.
