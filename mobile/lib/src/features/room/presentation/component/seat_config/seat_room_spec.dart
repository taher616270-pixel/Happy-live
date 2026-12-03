import 'package:general/src/features/room/api.dart';
import 'package:general/src/features/room/room.dart';
import 'package:general/src/features/room/app_room_spec.dart';
import 'package:general/src/features/room/room_layout_looks.dart';

/// Modes that draw their own seat art (cinema, date, majlis, couples). Their
/// seats are sized and placed against that art, so a variant's room spec does
/// not re-skin them.
const Set<String> _artModeIds = {'5', '6', '8', '9'};

/// The cinema's seats are one small row under the screen: no name under a face (tap the seat for who it is).
const AppRoomSpec _cinemaSpec = AppRoomSpec(showSeatNames: false);

/// The look of the mode the room is in now, when that mode draws its own seats (a Star mode); `null` for every other mode.
RoomSeatLook? roomSeatLookNow() {
  final modeId = RoomData.instance.utdController?.currentMode.value.id;
  return modeId == null ? null : roomSeatLooks[modeId];
}

/// The room spec for the seat being drawn now: the one of the layout look chosen for `voice_rooms.room_layout`, or the base one while the
/// room is in an art mode.
AppRoomSpec seatRoomSpec() {
  final modeId = RoomData.instance.utdController?.currentMode.value.id;
  if (modeId == '5') return _cinemaSpec;
  return _artModeIds.contains(modeId) ? const AppRoomSpec() : roomLayoutSpec();
}
