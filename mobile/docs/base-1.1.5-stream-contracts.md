# Base 1.1.5: what moved out of the shared stream components folder

The folder `lib/src/components/utd_stream` is dissolved. What more than one feature needs, and carries no engine code, lives in the base. Every
name below is under `lib/src/core/`. A feature changes its imports and deletes its copy; nothing else about the call changes unless the last column says so.

| Old (`package:general/src/components/...`) | New (`package:general/src/core/...`) | Change in use |
|---|---|---|
| `utd_stream/early_stream_token.dart` | `base/early_stream_token.dart` | the first argument is a key (positional, same call) |
| `utd_stream/join_timeline.dart` | `base/join_timeline.dart` | `JoinStage.enterRoomReq/enterRoomResp` are `enterReq/enterResp`; the log line says `enterReq=` / `enterResp=` (literals like `mark('enterRoomResp')` still work and print as written) |
| `utd_stream/stream_engine_errors.dart` | `base/stream_engine_errors.dart` | `KnownErrors` knows the engine errors from the start: delete the `registerStreamEngineErrors()` call in the room module and the live module (it is `@Deprecated`, harmless until then) |
| `utd_stream/user_avatars.dart` | `base/user_avatars.dart` | none (the same file) |
| `utd_stream/participant_avatar.dart` (feature-live) | `base/user_avatars.dart` | `participantAvatar(attributes, userId)` reads `UserAvatarSources.current` instead of `UsersCache`; the room module already provides `RoomUserAvatars` |
| `utd_stream/catalog_lookup.dart` | `base/catalog_lookup.dart` | none |
| `utd_stream/message_skin.dart` | `base/message_skin.dart` | none |
| `utd_stream/received_item_model.dart` | `model/received_item_model.dart` | none |
| `utd_stream/user_entry_effect.dart` | `base/user_entry_effect.dart` | none |
| `utd_stream/special_message.dart` | `base/special_message.dart` | `send({roomId})` is `send({sessionId})` |
| `utd_stream/broadcast_feed.dart` | `base/broadcast_feed.dart` | none |
| `utd_stream/viewer_effects.dart` | `base/viewer_effects.dart` | now a port: the feature that owns the settings calls `ViewerEffects.provide(showGift: ..., showAnnouncement: ...)` (the room module, from `MyDataModel...roomEffects`); with none provided both are on |
| `utd_stream/room_cover_placeholder.dart` | `widgets/cover_placeholder.dart` | `RoomCoverPlaceholder` is `CoverPlaceholder` |
| `spend_price/price_parse.dart` | `utils/price_parse.dart` | none |
| `utd_stream/system_lines.dart` | `base/system_lines.dart` | none |
| `utd_stream/stream_composer_gate.dart` | `base/stream_composer_gate.dart` | the write restriction is registered: `StreamComposerLocks.provide(writeLocked: PartialBan.writeLocked)` by the partial-ban module; with none provided nothing is write-locked |

Not moved: `board_standing` (it stays the ranking's component), `forced_exit_dialog` (the base `BanNotice`/`BanService` read a ban answer and show the account's banned page; this is a per-screen
"the engine refused you" dialog with the screen's own teardown, a different thing, so it stays with the rooms), `male_female_icon` (use
`IdentityChip.genderMark`), `start_live_port`, `user_in_room_model`, `users_cache`, `room_hive`.

## Why each one is in the base

- `early_stream_token`, `join_timeline`: real code (a request started at the tap and the entry timeline) that the rooms and the live screen both run, and neither requires the other's code; they import only base files.
- `stream_engine_errors`: real code, the engine's recoverable error signatures; both features run on the engine, so the error handler (base) must know them once.
- `user_avatars` / `participantAvatar`: one file read by gifts, rooms and live, none of which requires the others.
- The rest are empty ports: they answer "nothing there" until a feature provides them.
