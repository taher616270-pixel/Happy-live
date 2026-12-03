import 'package:general/src/core/base/look.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/room/home_looks/home_looks.dart';

/// How the "me" tab of the rooms home is drawn besides the colours (those come from the roles of the design in force): the corner of the hero
/// card and of the room rows, and the weight of the section title. The structure is one for the four designs; a look only registers what
/// differs. `voice_rooms.home_me` is the rooms' own point: it is not chosen by the server, it follows the look chosen for `voice_rooms.home`
/// (same id), and the default is the kit's value.
const String roomsMeLookPoint = 'voice_rooms.home_me';

@immutable
class RoomsMeLook {
  const RoomsMeLook({this.heroRadius = 24, this.rowRadius = AppRadius.lg, this.sectionWeight = FontWeight.w600});

  final double heroRadius;
  final double rowRadius;
  final FontWeight sectionWeight;

  /// The look of the design in force: the one registered under the id chosen for `voice_rooms.home`, else the default.
  static RoomsMeLook current() {
    final id = Look.idOf(roomsHomePoint);
    if (id != null) {
      for (final e in lookRegistry.all) {
        if (e.point == roomsMeLookPoint && e.look == id && e.value is RoomsMeLook) return e.value as RoomsMeLook;
      }
    }
    return const RoomsMeLook();
  }
}

/// Registers the "me" tab look for each look of the rooms home. Idempotent.
void registerRoomsMeLooks() {
  for (final id in const [roomsHomeStickyTabs, roomsHomeHeaderTabs, roomsHomeChipFilters, roomsHomeMico]) {
    lookRegistry.register(LookRegistration<RoomsMeLook>(point: roomsMeLookPoint, look: id, value: const RoomsMeLook()));
  }
}
