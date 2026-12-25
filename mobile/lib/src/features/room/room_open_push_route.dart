import 'package:general/src/core/base/active_sessions.dart';
import 'package:general/src/core/base/slots.dart';
import 'package:general/src/features/room/presentation/share/open_shared_room.dart';
import 'package:general/src/features/room/room_stage_places.dart' show roomFeatureSlug;

/// The room a push is about, or null when it names none.
String? roomIdOfPush(Map<String, dynamic> data) {
  final id = data['room_id']?.toString().trim() ?? '';
  return int.tryParse(id) == null ? null : id;
}

/// "The room of somebody you follow is open" (server: `TellFollowersRoomIsOpen`): a tap enters the room. Not shown to somebody who is in a room.
final NotificationRoute roomOpenPushRoute = NotificationRoute(
  id: 'enter-room',
  feature: roomFeatureSlug,
  open: (nav, data) {
    final id = roomIdOfPush(data);
    if (id != null) openSharedRoomFromChat(id);
  },
  alreadyOnScreen: (data) => ActiveSessions.any,
);
