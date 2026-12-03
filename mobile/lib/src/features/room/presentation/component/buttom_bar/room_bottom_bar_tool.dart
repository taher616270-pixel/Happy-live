import 'package:flutter/widgets.dart';
import 'package:general/src/features/room/room_scene.dart';

/// The tool registered for the audio room's bottom bar (the gift button), drawn
/// with the room it sits in and the transport its gifts travel through; nothing
/// when no feature registered one.
Widget roomBottomBarTool(
  BuildContext context, {
  required String roomId,
  required String ownerId,
  required bool isHost,
  required Map<String, Object?> transport,
}) {
  for (final tool in roomTools.visible()) {
    if (tool.placement != RoomToolPlacement.bottomBar) continue;
    return tool.builder(
      context,
      RoomSceneContext(
        roomId: roomId,
        ownerId: ownerId,
        isHost: isHost,
        extras: {roomGiftTransportExtra: transport},
      ),
    );
  }
  return const SizedBox.shrink();
}
