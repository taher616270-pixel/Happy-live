import 'package:flutter/widgets.dart';
import 'package:general/src/features/room/room_scene.dart';

/// The [RoomSceneContext.extras] key of the room a panel is drawn for: the room's
/// enter-room model, handed through as it is.
const String roomPanelRoomExtra = 'room';

/// The [RoomSceneContext.extras] key of the user ids in the room now (a
/// `List<String>`), for the visitors panel.
const String roomPanelVisitorIdsExtra = 'visitor_ids';

/// The two panels a room's header opens - who is in the room and the room's
/// ranking - drawn by whoever knows how a room shows them. The audio room
/// registers both; the live stream builds them through here. With none registered
/// a panel is nothing.
abstract final class RoomPanels {
  const RoomPanels._();

  static RoomSceneBuilder? _visitors;
  static RoomSceneBuilder? _rank;

  /// Registering again (a container rebuild runs the modules again) replaces it.
  static void provideVisitors(RoomSceneBuilder builder) => _visitors = builder;

  static void provideRank(RoomSceneBuilder builder) => _rank = builder;

  static void clear() {
    _visitors = null;
    _rank = null;
  }

  static bool get visitorsAvailable => _visitors != null;

  static bool get rankAvailable => _rank != null;

  static Widget visitors(BuildContext context, RoomSceneContext scene) =>
      _visitors?.call(context, scene) ?? const SizedBox.shrink();

  static Widget rank(BuildContext context, RoomSceneContext scene) =>
      _rank?.call(context, scene) ?? const SizedBox.shrink();
}
