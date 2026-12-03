import 'package:general/src/features/room/room_routes.dart';
import 'package:general/src/features/room/room_state_manager.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/room/room.dart';
import 'package:general/src/features/room/room_strings.dart';

/// Opens a room/live shared into a chat (the `share_room:` card tap), handling
/// every in-room case: restore the same room if minimized, no-op if already
/// inside it, or exit the current room first and then enter the shared one.
/// RoomHandlerScreen resolves the room and routes live vs audio by streamType.
///
/// Single source of truth for both the DM share card and the group-chat live
/// card.
Future<void> openSharedRoomFromChat(String id) async {
  final navContext = SafeNavigator.context;
  if (navContext == null) return;
  if (di<RoomStateManager>().isInRoom) {
    if (RoomData.instance.room.id.toString() == id) {
      // Restoring the room we are already in is the manager's job — this was
      // one of three hand-rolled copies of it, and they sent a minimized LIVE
      // room to the AUDIO route.
      di<RoomStateManager>().reopenCurrentRoom(navContext);
      return;
    }
    await di<RoomStateManager>().exitRoomBounded(
      navContext,
      callback: () {
        final cbContext = SafeNavigator.context;
        if (cbContext == null) return;
        if (RoomRoutes.isStageRoute(NavObserver.currentRoute.value)) {
          Navigator.popUntil(
            cbContext,
            (route) => route.settings.name == Routes.layout,
          );
        }
        Navigator.pushNamed(
          cbContext,
          RoomRoutes.roomHandlerScreen,
          arguments: id,
        );
      },
    );
    return;
  }
  Navigator.pushNamed(
    navContext,
    RoomRoutes.roomHandlerScreen,
    arguments: id,
  );
}

/// One instance for the whole run: registering a second, different object under
/// the same id (a container rebuild runs the module again) is refused.
final PlaceEntry roomSharedItemOpener = PlaceEntry(
  id: 'Room',
  feature: 'voice_rooms',
  data: {
    'prefix': 'share_room:',
    'label': () => RoomStrings.room.tr(),
    'open': (BuildContext _, String id) async => openSharedRoomFromChat(id),
  },
);
