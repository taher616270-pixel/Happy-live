import 'package:flutter/widgets.dart';
import 'package:general/src/features/room/room_scene.dart';

/// The [RoomSceneContext.extras] key under which the caller hands the row the
/// user to draw: a `UserInRoomModel`.
const String roomUserRowUserExtra = 'user';

/// One person as a row of a room's lists (the mention sheet, the visitors), drawn
/// by whoever knows how a room shows a person (frame, VIP, levels, id). The
/// audio room registers its row; the live stream registers its own or leaves it
/// empty, and then the row is nothing.
abstract final class RoomUserRows {
  const RoomUserRows._();

  static RoomSceneBuilder? _builder;

  /// Registering again (a container rebuild runs the modules again) replaces it.
  static void provide(RoomSceneBuilder builder) => _builder = builder;

  static void clear() => _builder = null;

  static bool get available => _builder != null;

  /// The row for the person in [scene]'s extras, or nothing when no builder.
  static Widget build(BuildContext context, RoomSceneContext scene) =>
      _builder?.call(context, scene) ?? const SizedBox.shrink();
}
