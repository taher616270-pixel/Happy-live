import 'package:flutter/widgets.dart';
import 'package:general/src/features/live/engine/models/stream_model.dart';

/// The person panel and the role change of the room the viewer is in, audio or
/// live, without the caller naming the room feature. The room feature provides
/// it; with no room build the panel is empty and a role change does nothing.
abstract interface class LiveUserProfiles {
  /// The panel for [userId] in the room [roomData] describes (mute, kick, roles
  /// and the person's details).
  Widget profile({required String userId, required StreamModel roomData});

  /// Sets [id]'s engine role in the current room: `admin` promotes, `audience`
  /// demotes. Updates the room's admin list and tells the chat.
  Future<void> changeRole({
    required String id,
    required String name,
    required String role,
  });
}

class _NoProfiles implements LiveUserProfiles {
  const _NoProfiles();

  @override
  Widget profile({required String userId, required StreamModel roomData}) =>
      const SizedBox.shrink();

  @override
  Future<void> changeRole({
    required String id,
    required String name,
    required String role,
  }) async {}
}

abstract final class LiveUserProfilePort {
  const LiveUserProfilePort._();

  static const LiveUserProfiles none = _NoProfiles();

  static LiveUserProfiles _current = none;

  static bool get available => !identical(_current, none);

  static LiveUserProfiles get current => _current;

  /// Registering again (a container rebuild runs the modules again) replaces it.
  static void provide(LiveUserProfiles profiles) => _current = profiles;

  static void clear() => _current = none;
}

/// The two role changes a room manager makes, named so a caller cannot pass the
/// wrong engine role string.
extension LiveUserRoles on LiveUserProfiles {
  /// Makes [id] an admin of the current room.
  Future<void> promote(String id, String name) =>
      changeRole(id: id, name: name, role: 'admin');

  /// Takes admin away from [id]: back to audience.
  Future<void> demote(String id, String name) =>
      changeRole(id: id, name: name, role: 'audience');
}
