# Voice Rooms, the app side

The full guide (settings, server, look, common problems) is `server/FEATURE.md` of this package. This page is for a developer who adds to the room from another app feature.

Folder `lib/src/features/room` · id `room` in `feature.yaml` · needs `animated_media`, `profile`

## The one import
Import `package:general/src/features/room/api.dart` only, never a file of `engine/` or `presentation/`. An add-on may import the rooms (`of: room` in its `feature.yaml`); the rooms never import an add-on.

## Places to fill
- `room_scene.dart`: `roomOverlays`, `roomTools`, `roomHeaderItems`, `roomMessageHandlers`, `roomWireHandlers`, `roomChatLines`, `roomSessionListeners`, `roomSeatDecorations`, `roomEnterListeners`, `roomSeatChangeListeners`, `roomOutgoingMessageListeners`, `roomSceneModes`.
- `api.dart`: `roomSeatModeSlot`, `roomSeatOverlaySlot`, `roomSeatBadgeSlot`, `roomEmptySeatFaceSlot`, `roomSeatTopSlot`, `roomBackdropSlot`, `roomForegroundSlot`, `roomChatFrameSlot`, `roomBarButtonSlot`, `roomActivitySlot`, `roomModeCardSlot`, `roomGiftScorerSlot`, `roomParticipantJoinedSlot`, `roomEnteredSlot`, `roomBackgroundsSlot`, `roomSeatsSlot`.
- `room_slots.dart`: `homeRoomsHeaderCards`, `roomCardBadges`, `roomSettingsSections`.
- `engine/`: `roomWireRoutes` (one route for each kind of message), `roomExtraDataListeners`.

Each entry names its `feature`, so it disappears when that feature is closed.

## What you can call
| Call | What it does |
|---|---|
| `RoomChannels.current.sendChat(message, userData: ...)` | a line in the chat of the open room |
| `RoomChannels.current.showSystemLine(text)` | a line only this user sees |
| `RoomChannels.current.sendRoomData(data)` | data to everybody in the room |
| `roomSetMyCoins(coins)` | tells the room the sender's new balance |

Outside a room `RoomChannels.available` is false and these calls do nothing. The app never charges coins for the room: the server does.

## Remove
Remove the folders of its add-ons and then this folder, run `python3 tools/apply_features.py`, and build a new version.
