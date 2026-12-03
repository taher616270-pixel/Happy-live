# Gifts (app)

Owner: nabil-gifts.

## For developers: using it from your feature
Public API: `import 'package:general/src/features/gift/api.dart'`. Import nothing else under `features/gift/`.

- `bool get giftsInstalled`: true while the gifts feature is installed. Draw a gift button only when true.
- `ResultFuture<GiftSendReceipt> sendGift({required String contextId, required GiftSendRequest request})`
  - In: `contextId` is the id of the place the gift is charged to (the id the server takes as `room_id`); `request` carries gift id, count, recipients, bag flag.
  - Out: `Right(GiftSendReceipt)` with the server message, `frameId` and `roomGiftPrice`.
  - Errors: never throws. `Left(NetworkExceptions())` when gifts are not installed (nothing is charged), or the send endpoint is not registered; otherwise the server's own failure.
- `GiftSurfaces` (`current`, `available`, `provide`, `clear`; `none` = no gifts, every call below is a no-op): what a place that is not the gift box itself uses.
  - `host({child, onSent})` -> Widget: `child` with send feedback and the gift animation layer on top; `onSent(message)` runs per confirmed send (null = silent).
  - `listenSends({child, onSent(GiftSentEvent), onFailed(error)})` -> Widget: listener only, no animation layer (for a place that has its own). `GiftSentEvent{message, wasBag}`; `wasBag` true = the bag changed.
  - `openSheet(context, {target: GiftTarget, transport: GiftTransport})` -> Future<void>: opens the gift box for one recipient (`GiftTarget{userId, userName, userImage}`) and sends through your `GiftTransport`. Errors come back through the transport's `Left`.
  - `refreshBag()` -> Future<void>: reloads the viewer's bag; completes when up to date.
- Slots you fill: `luckySentListeners` (`LuckySentListener{id, onSent(LuckySendOutcome)}`; one that throws is reported, the rest still run; `runLuckySentListeners` is the gift feature's to call) and `giftCategoryHeaders` (`GiftCategoryHeader{id = category type, image, text key, actionColor}`; read with `giftCategoryHeaderFor`).
- `core/base/gift_surface.dart` still holds the definitions; this api re-exports them under the same names. Import from the api; when the last importer has moved the definitions move here and that file is deleted.
- Same names, re-exported from the api (definitions still in core/ until the last importer moves): `GiftSendRequest`, `GiftSendReceipt`, `GiftSender`, `GiftTransport` (gift_contract); `GiftChatLine` (the chat line a send produces); `GiftRecipient`; `GiftsEntity`; `ClipOutcomeSignal`/`ClipOutcomeHandler` (the animation player reports playback through it).
- Lucky gifts (add-on) place `lucky.seats` (`Places.register('lucky.seats', PlaceEntry(id: ..., data: {...}))`, no import of lucky_gift): where the people sit on screen, so the lucky animation can fly to a seat. A room or a live broadcast fills it for itself, once in `registerDependencies`. Entry `data` (all functions): `active() -> bool` (true while your place is open), `avatarKey(String userId) -> GlobalKey?`, `occupiedSeats() -> List<({int index, String occupant})>`, `gridFor(double screenWidth) -> ({List<List<int>> rows, double seatSize})?`, `hostAvatarKey() -> GlobalKey?`, `visitorsBarKey() -> GlobalKey?`. With no active entry the animation has no seat to aim at and nothing breaks.
