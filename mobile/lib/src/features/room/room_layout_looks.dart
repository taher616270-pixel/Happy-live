import 'package:general/src/core/base/look.dart';
import 'package:general/src/features/room/app_room_spec.dart';

/// The layout and the seat size of the voice room page (the visitors strip, the seat name under the avatar, the seat scale). The rooms own
/// the point and every way of drawing it; `Modules/VoiceRooms/feature.json` declares the same text with the ways it can look (slot
/// `theme_looks`), and the themes feature only picks one of them by name. `classic` (the base [AppRoomSpec]) is the default and is never
/// registered. This is the layout and size of the seats on the page, not the picture of the seat a room wears (the seat product).
const String roomsLayoutPoint = 'voice_rooms.room_layout';

/// The id the server declares for [roomsLayoutPoint] besides `classic`.
const String roomsLayoutMico = 'mico';

/// The mico look: the visitors sit on small chairs in the header strip, the seat reads avatar then name then charisma, the faces are three quarters of
/// the slot (the slot itself, and so every seat centre other features aim at, is unchanged), the name one step above the metrics' size.
const AppRoomSpec micoRoomSpec = AppRoomSpec(
  visitorsOnChairs: true,
  seatNameThenCharisma: true,
  seatScale: 0.75,
  seatNameFontStep: 1,
);

/// The party room as every client has it by default (no look chosen): the seat reads avatar, name, charisma, with the owner's house and the admin's person
/// beside the name, «Host» on the owner's empty chair, and the numbers of the empty seats under them. The mico look keeps its own seat ([micoRoomSpec]).
const AppRoomSpec partyRoomSpec = AppRoomSpec(seatNameThenCharisma: true, seatRoles: true);

/// Puts the rooms' own looks of the room layout into the base's look registry. Idempotent: a logout re-registers the modules.
void registerRoomLayoutLooks() {
  lookRegistry.register(const LookRegistration<AppRoomSpec>(point: roomsLayoutPoint, look: roomsLayoutMico, value: micoRoomSpec));
}

/// The room spec of the look chosen now, or the base one. Read where the widget builds, never in an initState or a static.
AppRoomSpec roomLayoutSpec() => Look.of<AppRoomSpec>(roomsLayoutPoint) ?? partyRoomSpec;
