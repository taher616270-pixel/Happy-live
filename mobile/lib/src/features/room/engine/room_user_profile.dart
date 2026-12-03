import 'package:flutter/widgets.dart';
import 'package:general/src/features/room/engine/models/enter_room_model.dart';

/// The person panel and the role change of the room the viewer is in, audio or
/// live, without the caller naming the room feature. The room feature provides
/// it; with no room build the panel is empty and a role change does nothing.
abstract interface class RoomUserProfiles {
  /// The panel for [userId] in the room [roomData] describes (mute, kick, roles
  /// and the person's details).
  Widget profile({required String userId, required EnterRoomModel roomData});

  /// Sets [id]'s engine role in the current room: `admin` promotes, `audience`
  /// demotes. Updates the room's admin list and tells the chat.
  Future<void> changeRole({
    required String id,
    required String name,
    required String role,
  });
}

class _NoProfiles implements RoomUserProfiles {
  const _NoProfiles();

  @override
  Widget profile({required String userId, required EnterRoomModel roomData}) =>
      const SizedBox.shrink();

  @override
  Future<void> changeRole({
    required String id,
    required String name,
    required String role,
  }) async {}
}

abstract final class RoomUserProfilePort {
  const RoomUserProfilePort._();

  static const RoomUserProfiles none = _NoProfiles();

  static RoomUserProfiles _current = none;

  static bool get available => !identical(_current, none);

  static RoomUserProfiles get current => _current;

  /// Registering again (a container rebuild runs the modules again) replaces it.
  static void provide(RoomUserProfiles profiles) => _current = profiles;

  static void clear() => _current = none;
}

/// The two role changes a room manager makes, named so a caller cannot pass the
/// wrong engine role string.
extension RoomUserRoles on RoomUserProfiles {
  /// Makes [id] an admin of the current room.
  Future<void> promote(String id, String name) =>
      changeRole(id: id, name: name, role: 'admin');

  /// Takes admin away from [id]: back to audience.
  Future<void> demote(String id, String name) =>
      changeRole(id: id, name: name, role: 'audience');
}
