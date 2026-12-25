import 'package:general/src/features/room/room_routes.dart';
import 'dart:convert';

import 'package:general/src/core/base/deep_link_handler.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/core/index.dart';

/// `room_<base64url(json(roomId))>` - opens a room (the link a room share writes). Moved verbatim out of
/// `core/services/dynamic_link_handler.dart`.
class RoomPrefixLinkHandler implements DeepLinkHandler {
  const RoomPrefixLinkHandler();

  static const String _prefix = 'room_';

  /// The room whose entry screen this handler pushed and that screen has not left yet. The OS can hand the same link twice (the cold start's replay
  /// and the stream's own delivery): each delivery pushed its own entry screen, so the room was entered twice (two enter-room calls, two answers
  /// pushing the room, one closing the other) and the join with the engine, which fills the people count, never finished. A link for the room that
  /// is already being opened is that second delivery; once the entry screen is gone, the same link opens the room again.
  static String? _opening;

  /// Called by the entry screen when it leaves.
  static void entryScreenGone(String roomId) {
    if (_opening == roomId) _opening = null;
  }

  @override
  bool canHandle(DeepLink link) => link.hasPrefix(_prefix);

  @override
  Future<void> handle(BuildContext context, DeepLink link) async {
    final String decodedRoomId = utf8.decode(base64Url.decode(link.stripPrefix(_prefix)));
    final String roomId = jsonDecode(decodedRoomId); // roomId is encoded as JSON string

    if (_opening == roomId) return;
    _opening = roomId;
    var pushed = false;
    try {
      if (Places.flag('room.stage', 'inRoom')) {
        if (Places.read<bool Function(String)>('room.stage', 'isCurrent')?.call(roomId) ?? false) {
          Places.call('room.reopen', {'context': context});
        } else {
          await Places.call('room.exit', {
            'context': context,
            'callback': () {
              final cbContext = SafeNavigator.context;
              if (cbContext == null) return;
              if (RoomRoutes.isStageRoute(NavObserver.currentRoute.value)) {
                Navigator.popUntil(cbContext, (route) => route.settings.name == Routes.layout);
              }
              Navigator.pushNamed(cbContext, RoomRoutes.roomHandlerScreen, arguments: roomId);
              pushed = true;
            },
          });
        }
      } else {
        Navigator.pushNamed(context, RoomRoutes.roomHandlerScreen, arguments: roomId);
        pushed = true;
      }
    } finally {
      if (!pushed) entryScreenGone(roomId);
    }
  }
}
