import 'package:general/src/features/room/room_state_manager.dart';
import 'package:general/src/features/room/room_strings.dart';
import 'package:flutter/foundation.dart';
import 'package:flutter/material.dart';
import 'package:general/src/core/realtime/realtime_event_handlers.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/room/presentation/room_controller.dart' show messageContent;

/// The outside-room realtime events the room owns, registered by the room
/// module so the base dispatcher names none of them. The handlers do exactly
/// what the my-data bloc's switch does for the same event names.
final List<RealtimeEventHandler> roomRealtimeEvents = [
  RealtimeEventHandler(
    id: 'zego_feature',
    feature: 'voice_rooms',
    handle: _handleCloseStreamFeature,
  ),
];

Future<void> _handleCloseStreamFeature(dynamic decoded) async {
  if (decoded is! Map) return;
  final data = Map<String, dynamic>.from(decoded);
  if (kDebugMode) Methods.printLog('close stream feature =====> $data');
  if (data.isEmpty) return;

  final manager = di<RoomStateManager>();
  if (manager.isInRoom && !manager.isMinimized) {
    final navContext = SafeNavigator.context;
    if (navContext == null) return;
    await manager.exitRoomBounded(
      navContext,
      callback: () {
        final cbContext = SafeNavigator.context;
        if (cbContext == null) return;
        Navigator.popUntil(
          cbContext,
          (route) => route.settings.name == Routes.layout,
        );
        AppToast.error(navKey.currentContext, RoomStrings.roomNotAvailable.tr());
      },
    );
  } else if (manager.isMinimized) {
    final navContext = SafeNavigator.context;
    if (navContext == null) return;
    await manager.exitRoomBounded(navContext);
    AppToast.error(navKey.currentContext, RoomStrings.roomNotAvailable.tr());
  }
}
