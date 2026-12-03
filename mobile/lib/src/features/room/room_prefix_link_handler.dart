import 'package:general/src/features/room/room_routes.dart';
import 'dart:convert';

import 'package:flutter/widgets.dart';
import 'package:general/src/core/base/deep_link_handler.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/core/index.dart';

/// `room_<base64url(json(roomId))>` - opens a room (the link a room share writes). Moved verbatim out of
/// `core/services/dynamic_link_handler.dart`.
class RoomPrefixLinkHandler implements DeepLinkHandler {
  const RoomPrefixLinkHandler();

  static const String _prefix = 'room_';

  @override
  bool canHandle(DeepLink link) => link.hasPrefix(_prefix);

  @override
  Future<void> handle(BuildContext context, DeepLink link) async {
    final String decodedRoomId = utf8.decode(base64Url.decode(link.stripPrefix(_prefix)));
    final String roomId = jsonDecode(decodedRoomId); // roomId is encoded as JSON string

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
          },
        });
      }
    } else {
      Navigator.pushNamed(context, RoomRoutes.roomHandlerScreen, arguments: roomId);
    }
  }
}
