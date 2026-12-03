import 'package:flutter/widgets.dart';

import 'package:general/src/core/base/look.dart';

/// The visitors counter of the room card and the room header. The rooms own the point and every way of drawing it;
/// `Modules/VoiceRooms/feature.json` declares the same text with the ways it can look (slot `theme_looks`), and the themes feature only
/// picks one of them by name. `classic` (the sound-wave icon, no background) is the default and is never registered.
const String roomsVisitorsPoint = 'voice_rooms.visitors';

/// The id the server declares for [roomsVisitorsPoint] besides `classic`: a dark translucent pill with the live icon before the number.
const String roomsVisitorsPill = 'pill';

/// What the pill look draws with: nothing to carry, the counter reads whether it is chosen.
@immutable
class RoomVisitorsLook {
  const RoomVisitorsLook();
}

/// Puts the rooms' own looks of the visitors counter into the base's look registry. Idempotent: a logout re-registers the modules.
void registerRoomVisitorsLooks() {
  lookRegistry.register(const LookRegistration<RoomVisitorsLook>(point: roomsVisitorsPoint, look: roomsVisitorsPill, value: RoomVisitorsLook()));
}

/// Whether the pill look is chosen now. Read where the widget builds, never in an initState or a static.
bool get roomVisitorsPill => Look.of<RoomVisitorsLook>(roomsVisitorsPoint) != null;
