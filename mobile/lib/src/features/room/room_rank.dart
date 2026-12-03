import 'package:flutter/foundation.dart';
import 'package:general/src/features/room/room_scene.dart';
import 'package:general/src/features/room/room_stage_places.dart';

/// Room Rank: the number beside the cup in the room header. The room owns it: it starts from the figure the
/// room was entered with and takes the one every gift frame (lucky ones too) brings, whether or not the
/// gift animation plays. The server computes it (what was sent in the room this month); nothing here adds.
final ValueNotifier<String?> roomRank = ValueNotifier<String?>(null);

/// A room is entered: its own figure replaces whatever the room before it left (none until it has one).
void startRoomRank(Object? enteredWith) {
  final value = '${enteredWith ?? ''}'.trim();
  roomRank.value = value.isEmpty ? null : value;
}

/// The figure lives as long as the room's session: entering sets it, leaving clears it.
final RoomSessionListener roomRankSession = RoomSessionListener(
  id: 'room_rank',
  feature: roomFeatureSlug,
  onEnter: (room) => startRoomRank(room.extras['gift_price']),
  onExit: () => roomRank.value = null,
);
