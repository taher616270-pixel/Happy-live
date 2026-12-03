# Live broadcast (app)

Owner: marwan-live. Server side: `Modules/Live`.

The live broadcast owns its whole engine (`engine/`: the entered-broadcast model, the session, the realtime message processor, the wire routes, the users cache, the composer, the profile data). It imports nothing from the audio rooms and nothing from `room_core`.

## For developers: using it from your feature
Public API: `import 'package:general/src/features/live/api.dart'`. Import nothing else under `features/live/`.

### Places you fill (empty places; fill yours when your feature is installed)
Every place is a registry. `visible()` hides what the server closed; an empty place draws nothing. A handler that throws is reported and the rest still run.

- `liveOverlays` (`LiveOverlay{id, order, builder(context, LiveSceneContext)}`): a layer drawn over the open broadcast (gift animations, a win banner).
- `liveTools` (`LiveStageTool{id, order, placement, builder}`): a button of the broadcast. `placement`: `bar` (the side column), `sheet` (a row of the "more" sheet), `floating` (a floating icon in the side column).
- `liveHeaderItems` (`LiveHeaderItem{id, order, builder}`): extra content in the broadcast header (gift totals, ranking).
- `liveMessageHandlers` (`LiveMessageHandler{id = message type, handle(LiveMessage, BuildContext?)}`): handles one message type features use among themselves.
- `liveWireHandlers` (`LiveWireHandler{id = wire message name, handle(LiveMessage)}`): handles one type of the realtime wire. It is reached by whatever a viewer publishes: check your own payload.
- Place `live.chat_lines` (generic `Places`, no import of live): an entry `id` = message type, `data['builder']` = `Widget? Function(BuildContext, Map<String, dynamic> data, double fontSize)` (null = skip the line), `data['inGiftsTab']` = bool. `data` is the message attributes plus `senderName` (a game line: also `text`, `messageID`). Same effect as `liveChatLines` below, for features that must not import the live api.
- `liveChatLines` (`LiveChatLine{id = message type, builder(context, LiveMessage, fontSize), inGiftsTab}`): draws one message type as a chat line; null = skip. `inGiftsTab` files it under the gifts tab.
- `liveSessionListeners` (`LiveSessionListener{id, onEnter(LiveSceneContext), onExit, onMinimize, onScreenClosed, endSession, onLeaveForGood, cleanup}`): hooks for the session moments. Run through `runLiveSessionListeners`, `runLiveSessionCleanups`, `runLiveSessionEnds`, `runLiveLeaveForGood`.
- `liveProfileRows` (`LiveProfileRow{id, order, builder(context, LiveProfileSubject{userId, data})}`): a row at the end of a person's card; `data` is the raw "extra profile data" answer.
- `Places` key `live.wire` (generic registry): an entry with `types` (`Set<String>`) and `handle` (`void Function(PlaceMessage, BuildContext?)`) for wire messages of a feature that is not an add-on of live.
- Add-ons of live only (`of: live`, `InternalSlotPlace`): `liveControlSlot` (a button of the bottom bar), `liveToolSlot` (a camera tool), `liveVideoProcessorSlot` (the camera processor), `livePkConfigSlot` (the kit's PK), `liveSessionEndSlot`, `liveMessageLayerSlot`.

### What you can read
- `LiveSceneContext{streamId, ownerId, isHost, isLive, extras}`: what a place is told about the open broadcast.
- `LiveTargets.hostAvatarKey` / `LiveTargets.visitorsBarKey`: where the host's avatar and the visitors bar are on screen, to aim an animation. Null when no broadcast is open or the target is not drawn.
- `LiveUserProfilePort.current` (`LiveUserProfiles`): `profile({userId, roomData: StreamModel})` -> Widget (the person panel with follow, gift, mention, message, mute, ban, roles); `changeRole({id, name, role})` -> Future<void>, `promote(id, name)`, `demote(id, name)`. Errors are shown as a toast, never thrown. Empty (`SizedBox`) while live is not installed.

### What live uses from others
- Gifts: `features/gift/api.dart` - `sendGift(contextId: <broadcast id>, request: ...)` and `giftsInstalled`. Without gifts the gift button is not drawn and nothing is charged.
- Lucky gifts: live fills the `lucky.seats` place (generic `Places`, entry id `live`) once at install. Data keys: `active` (a broadcast is open), `avatarKey(userId)`, `occupiedSeats()` (always empty), `gridFor(width)` (always null), `hostAvatarKey()`, `visitorsBarKey()`. Composer: `liveComposerSlot` (`LiveComposerExtra`) is the place of the paid-message switch.
- Base ports: `LiveSessions` (`core/base/live_session.dart`, live provides it), `GiftSurfaces`, `ShareTargets`/`ShareDestinations`, `ChatOpeners`, `SystemLines`, `StartLivePort`.

### The broadcast's tab of the bottom bar
The live feature registers `liveNavTab` (id `live`, order 2) in `navTabs`: in every look the bar has an icon for the broadcast, and its page ([LivePage]) has the Follow, Trend and Global tabs. The icon is the panel's (`live.nav.live.active` / `.inactive`, with the bundled camera under it). While the bar the shell DRAWS has it the home's strip has no Live tab: `liveHomeTab` is unavailable when `NavBarNow.shows('live')` (`core/base/nav_bar_now.dart`; the shell gives it the ids of its drawn tabs, after a look's `hiddenTabs`, so a look that hides the live tab keeps the strip's Live tab; with no shell to ask the strip keeps it too).

### The "Global" list (countries on air now)
The place `live.countries` (entry id `live`): `builder` = `Widget Function(BuildContext, Map args)` draws the list of the countries that have a stream on air now (flag, name, how many; the server's `GET live/streams/countries`), for a sheet. A tap closes it and opens that country's streams (`LiveCountryPage`, the country slice in the live card). Nothing is drawn while live is closed; a country the `country.picker` list does not know is left out.

### Slices of the live list (for a home that draws its own tabs)
`LiveSlices` (from `api.dart`): `LiveSlices.body(LiveSlice.follow|trend|country, args, countryId:)` -> a two-column grid Widget of the live card (the host's name, the viewers, the host's country flag; `args` = `HomeTabBodyArgs`: only its padding and empty state are used, the card of `args` is not), or null while live is closed; `LiveSlices.of(slice, countryId:)` -> a fresh paged `LiveStreamList` (`state`, `refresh()`, `loadMore()`; cards in the room-card shape) that you own. 30 to a page. Server: `GET live/streams/followed`, `?sort=trend`, `?country_id=` (the country of the host).
- WAITING (marked 2026-11-24): `follow` is empty until the Profile feature registers `social.followed_of` (Menna); the broadcast's end through the rooms' webhook waits for the rooms to announce `participant_left`, `room_finished` and `live_ended` (Abdallah).

## Copies kept on purpose
The audio rooms and the broadcast are two products. The engine, the composer, the person panel (`presentation/profile/`) and the web-view of events are copies owned by live; the strings and the icons the panel needs are live's own (`LiveStrings`, `LiveAssets`).

## Still (base files with room in their name that live reads)
Not room_core and not features/room, but they sit in the base today and leave it for the rooms in the next batch; live then takes its own copy of each: `core/base/room_media_sync.dart`, `core/base/room_extra_data_listeners.dart`, `core/services/room_state_manager.dart`, `core/widgets/room_banned_dialog.dart`, `core/entities/room_entity.dart`, `features/room/data/model/my_rooms_model.dart`, and `features/home/domain/home_use_case/create_room_use_case.dart` (live registers it itself when the rooms do not).

## Changelog
- engine and profile copied from the audio room's engine: live imports nothing from `room_core` or `features/room`.
- slices of the live list (follow, trend, country): `LiveSlice`, `LiveSlices`, `GET live/streams/followed`.
